<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace local_gradedrive;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
require_once($CFG->dirroot . '/course/lib.php');

/**
 * Tests that an Assignment's GradeDrive mark scheme travels with it when Moodle
 * duplicates, backs up and restores, imports or copies it.
 *
 * @package    local_gradedrive
 * @copyright  2026 Grade Drive Ltd
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \backup_local_gradedrive_plugin
 * @covers     \restore_local_gradedrive_plugin
 */
final class backup_test extends \advanced_testcase {
    /** @var string Content of the test mark scheme. */
    private const PDF = "%PDF-1.4\n% GradeDrive test mark scheme\n%%EOF\n";

    /**
     * Resets after each test and runs as admin, who can back up and restore.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
    }

    /**
     * Creates a course with one Assignment, and gives the Assignment a mark scheme.
     *
     * @param string $filename
     * @param string $content
     * @return array [course, cm_info]
     */
    private function assignment_with_mark_scheme(string $filename = 'markscheme.pdf', string $content = self::PDF): array {
        $course = $this->getDataGenerator()->create_course();
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $course->id, 'name' => 'Year 9 test']);
        $cm = get_fast_modinfo($course)->get_cm($assign->cmid);
        get_file_storage()->create_file_from_string([
            'contextid' => \context_module::instance($cm->id)->id,
            'component' => 'local_gradedrive',
            'filearea' => 'markscheme',
            'itemid' => 0,
            'filepath' => '/',
            'filename' => $filename,
        ], $content);
        return [$course, $cm];
    }

    /**
     * The mark scheme files on a course module, as filename => content.
     *
     * @param int $cmid
     * @return array
     */
    private function mark_schemes(int $cmid): array {
        $files = get_file_storage()->get_area_files(
            \context_module::instance($cmid)->id,
            'local_gradedrive',
            'markscheme',
            false,
            'filename',
            false
        );
        $result = [];
        foreach ($files as $file) {
            $result[$file->get_itemid() . $file->get_filepath() . $file->get_filename()] = $file->get_content();
        }
        return $result;
    }

    /**
     * The only Assignment in a course other than the one given.
     *
     * @param int $courseid
     * @param int $exceptcmid
     * @return \cm_info
     */
    private function other_assignment(int $courseid, int $exceptcmid = 0): \cm_info {
        get_fast_modinfo($courseid, 0, true);
        $cms = array_filter(
            get_fast_modinfo($courseid)->get_instances_of('assign'),
            fn(\cm_info $cm) => $cm->id != $exceptcmid
        );
        $this->assertCount(1, $cms);
        return reset($cms);
    }

    /**
     * Asserts the course module has the test mark scheme and GradeDrive's
     * local_gradedrive_get_mark_schemes lists it for that Assignment.
     *
     * @param \cm_info $cm
     */
    private function assert_gradedrive_finds_mark_scheme(\cm_info $cm): void {
        $this->assertSame(['0/markscheme.pdf' => self::PDF], $this->mark_schemes($cm->id));

        $result = \core_external\external_api::clean_returnvalue(
            external\get_mark_schemes::execute_returns(),
            external\get_mark_schemes::execute($cm->course)
        );
        $found = array_values(array_filter($result['markschemes'], fn($m) => $m['cmid'] == $cm->id));
        $this->assertCount(1, $found);
        $this->assertSame((int) $cm->instance, $found[0]['assignid']);
        $this->assertSame('markscheme.pdf', $found[0]['filename']);
    }

    /**
     * Backs up with the given controller settings and returns the backup id,
     * unpacked into the temp directory when it is a file.
     *
     * @param string $type backup::TYPE_1ACTIVITY or backup::TYPE_1COURSE
     * @param int $id course module or course id
     * @param int $mode backup::MODE_GENERAL or backup::MODE_IMPORT
     * @return string backup id to restore from
     */
    private function backup(string $type, int $id, int $mode): string {
        global $USER;
        $bc = new \backup_controller($type, $id, \backup::FORMAT_MOODLE, \backup::INTERACTIVE_NO, $mode, $USER->id);
        $bc->execute_plan();
        $backupid = $bc->get_backupid();
        if ($mode == \backup::MODE_GENERAL) {
            $file = $bc->get_results()['backup_destination'];
            $file->extract_to_pathname(get_file_packer('application/vnd.moodle.backup'), make_backup_temp_directory($backupid));
            $file->delete();
        }
        $bc->destroy();
        return $backupid;
    }

    /**
     * Restores a backup into an existing course.
     *
     * @param string $backupid
     * @param int $courseid
     * @param int $mode backup::MODE_GENERAL or backup::MODE_IMPORT
     */
    private function restore(string $backupid, int $courseid, int $mode): void {
        global $USER;
        $rc = new \restore_controller(
            $backupid,
            $courseid,
            \backup::INTERACTIVE_NO,
            $mode,
            $USER->id,
            \backup::TARGET_EXISTING_ADDING
        );
        $this->assertTrue($rc->execute_precheck());
        $rc->execute_plan();
        $rc->destroy();
    }

    /**
     * Duplicates an activity the way the course page does: through the course
     * format's actions from Moodle 5.2 (duplicate_module() is deprecated there),
     * and duplicate_module() before that.
     *
     * @param \stdClass $course
     * @param \cm_info $cm
     * @return \cm_info the copy
     */
    private function duplicate(\stdClass $course, \cm_info $cm): \cm_info {
        if (method_exists(\core_courseformat\local\cmactions::class, 'duplicate')) {
            $newcmid = \core_courseformat\formatactions::cm($course)->duplicate($cm->id)->id;
        } else {
            $newcmid = duplicate_module($course, $cm)->id;
        }
        get_fast_modinfo($course->id, 0, true);
        return get_fast_modinfo($course->id)->get_cm($newcmid);
    }

    /**
     * Duplicating an Assignment gives the copy its own copy of the mark scheme.
     */
    public function test_duplicate_copies_mark_scheme(): void {
        [$course, $cm] = $this->assignment_with_mark_scheme();

        $newcm = $this->duplicate($course, $cm);

        $this->assertNotEquals($cm->id, $newcm->id);
        $this->assert_gradedrive_finds_mark_scheme($newcm);
        // The original keeps its own file.
        $this->assertSame(['0/markscheme.pdf' => self::PDF], $this->mark_schemes($cm->id));
    }

    /**
     * Backing up an Assignment and restoring it into another course brings the mark scheme.
     */
    public function test_activity_backup_and_restore_copies_mark_scheme(): void {
        [, $cm] = $this->assignment_with_mark_scheme();
        $target = $this->getDataGenerator()->create_course();

        $this->restore($this->backup(\backup::TYPE_1ACTIVITY, $cm->id, \backup::MODE_GENERAL), $target->id, \backup::MODE_GENERAL);

        $this->assert_gradedrive_finds_mark_scheme($this->other_assignment($target->id));
    }

    /**
     * Backing up a whole course and restoring it as a new course brings the mark scheme.
     */
    public function test_course_backup_and_restore_to_new_course_copies_mark_scheme(): void {
        global $USER;
        [$course] = $this->assignment_with_mark_scheme();
        $backupid = $this->backup(\backup::TYPE_1COURSE, $course->id, \backup::MODE_GENERAL);

        $newcourseid = \restore_dbops::create_new_course('Restored', 'RESTORED', $course->category);
        $rc = new \restore_controller(
            $backupid,
            $newcourseid,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id,
            \backup::TARGET_NEW_COURSE
        );
        $this->assertTrue($rc->execute_precheck());
        $rc->execute_plan();
        $rc->destroy();

        $this->assert_gradedrive_finds_mark_scheme($this->other_assignment($newcourseid));
    }

    /**
     * Importing a course's activities into another course brings the mark scheme.
     */
    public function test_import_copies_mark_scheme(): void {
        [$course] = $this->assignment_with_mark_scheme();
        $target = $this->getDataGenerator()->create_course();

        $this->restore($this->backup(\backup::TYPE_1COURSE, $course->id, \backup::MODE_IMPORT), $target->id, \backup::MODE_IMPORT);

        $this->assert_gradedrive_finds_mark_scheme($this->other_assignment($target->id));
    }

    /**
     * Copying a course (Course reuse > Copy course) brings the mark scheme.
     */
    public function test_course_copy_copies_mark_scheme(): void {
        [$course] = $this->assignment_with_mark_scheme();

        $copydata = \copy_helper::process_formdata((object) [
            'courseid' => $course->id,
            'fullname' => 'Copy',
            'shortname' => 'COPY',
            'category' => $course->category,
            'visible' => 1,
            'startdate' => $course->startdate,
            'enddate' => 0,
            'idnumber' => '',
            'userdata' => 0,
        ]);
        $result = \copy_helper::create_copy($copydata);
        $newcourseid = \restore_controller::load_controller($result['restoreid'])->get_courseid();
        $task = \core\task\manager::get_next_adhoc_task(time());
        $this->assertInstanceOf(\core\task\asynchronous_copy_task::class, $task);
        ob_start();
        $task->execute();
        ob_end_clean();
        \core\task\manager::adhoc_task_complete($task);

        $this->assert_gradedrive_finds_mark_scheme($this->other_assignment($newcourseid));
    }

    /**
     * An Assignment without a mark scheme is copied without one, and other
     * activities are unaffected.
     */
    public function test_duplicate_without_mark_scheme(): void {
        $course = $this->getDataGenerator()->create_course();
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $course->id]);
        $page = $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        $modinfo = get_fast_modinfo($course);

        $newassign = $this->duplicate($course, $modinfo->get_cm($assign->cmid));
        $newpage = $this->duplicate($course, $modinfo->get_cm($page->cmid));

        $this->assertSame([], $this->mark_schemes($newassign->id));
        $this->assertSame([], $this->mark_schemes($newpage->id));
    }

    /**
     * A file in the area that is not a PDF (only possible in a hand-made backup)
     * is dropped on restore, as saving Assignment settings would.
     */
    public function test_restore_drops_non_pdf(): void {
        [$course, $cm] = $this->assignment_with_mark_scheme('notes.html', '<script>alert(1)</script>');

        $newcm = $this->duplicate($course, $cm);

        $this->assertSame([], $this->mark_schemes($newcm->id));
    }
}
