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

/**
 * Tests for the task that disconnects teachers who can no longer connect.
 *
 * @package    local_gradedrive
 * @copyright  2026 Grade Drive Ltd
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_gradedrive\task\revoke_lapsed_connections
 * @covers     \local_gradedrive\setup
 */
final class revoke_lapsed_connections_test extends \advanced_testcase {
    /**
     * A teacher in a new course who has connected GradeDrive.
     *
     * @param \stdClass $course
     * @param string $role
     * @return \stdClass the user
     */
    private function connected_teacher(\stdClass $course, string $role = 'editingteacher'): \stdClass {
        $user = $this->getDataGenerator()->create_and_enrol($course, $role);
        setup::grant_connection_role($user->id);
        connect::issue_token($user);
        return $user;
    }

    /**
     * Runs the scheduled task and returns its output.
     *
     * @return string
     */
    private function run_task(): string {
        $task = \core\task\manager::get_scheduled_task(task\revoke_lapsed_connections::class);
        $this->assertNotEmpty($task, 'db/tasks.php registers the task');
        ob_start();
        $task->execute();
        return ob_get_clean();
    }

    /**
     * Whether the user still holds the connection role at site level.
     *
     * @param int $userid
     * @return bool
     */
    private function has_role(int $userid): bool {
        return user_has_role_assignment($userid, setup::get_role()->id, \context_system::instance()->id);
    }

    /**
     * Teachers who lose the capability, are unenrolled, suspended or deleted are
     * disconnected; teachers who can still connect keep their connection.
     */
    public function test_disconnects_only_lapsed_users(): void {
        global $DB;
        $this->resetAfterTest();
        set_config('gradedriveurl', 'https://gradedrive.example', 'local_gradedrive');
        setup::enable();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $othercourse = $generator->create_course();

        $keeps = $this->connected_teacher($course);
        $nonediting = $this->connected_teacher($course, 'teacher');
        $lostcapability = $this->connected_teacher($course);
        $unenrolled = $this->connected_teacher($othercourse);
        $suspended = $this->connected_teacher($course);
        $nologin = $this->connected_teacher($course);
        $student = $generator->create_and_enrol($course, 'student');
        // A student who somehow holds a token (for example from before a role change).
        connect::issue_token($student);

        // Removing the capability from the user's only role in that course.
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        $othercontext = \context_course::instance($othercourse->id);
        role_change_permission($roleid, \context_course::instance($course->id), 'local/gradedrive:connect', CAP_PROHIBIT);
        // Undo for everyone but $lostcapability: give them back a role that has it.
        foreach ([$keeps, $suspended, $nologin] as $user) {
            $generator->enrol_user($user->id, $othercourse->id, 'editingteacher');
        }
        // The unenrolled teacher taught only in the other course, and loses their role there.
        role_unassign($roleid, $unenrolled->id, $othercontext->id);
        accesslib_clear_all_caches_for_unit_testing();

        $DB->set_field('user', 'suspended', 1, ['id' => $suspended->id]);
        $DB->set_field('user', 'auth', 'nologin', ['id' => $nologin->id]);

        $lapsed = array_map('intval', [$lostcapability->id, $unenrolled->id, $suspended->id, $nologin->id, $student->id]);
        sort($lapsed);
        $this->assertSame($lapsed, setup::get_lapsed_user_ids());

        $output = $this->run_task();
        $this->assertStringContainsString('disconnected 5 user(s)', $output);
        foreach ([$lostcapability, $unenrolled, $suspended, $nologin, $student] as $user) {
            $this->assertFalse(setup::user_is_connected($user->id), "user $user->id loses the token");
            $this->assertFalse($this->has_role($user->id), "user $user->id loses the role");
        }
        foreach ([$keeps, $nonediting] as $user) {
            $this->assertTrue(setup::user_is_connected($user->id), "user $user->id keeps the token");
            $this->assertTrue($this->has_role($user->id), "user $user->id keeps the role");
        }

        // Nothing more to do on the next run.
        $this->assertStringContainsString('disconnected 0 user(s)', $this->run_task());
        $this->assertSame([], setup::get_lapsed_user_ids());
    }

    /**
     * A deleted user's leftover role assignment is cleaned up, and a role holder
     * without a token who can no longer connect loses the role.
     */
    public function test_role_without_token(): void {
        $this->resetAfterTest();
        set_config('gradedriveurl', 'https://gradedrive.example', 'local_gradedrive');
        setup::enable();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $teacher = $this->connected_teacher($course);
        $former = $generator->create_user();
        setup::grant_connection_role($former->id);
        $deleted = $this->connected_teacher($course);
        delete_user($deleted);

        $lapsed = setup::get_lapsed_user_ids();
        $this->assertContains((int) $former->id, $lapsed);
        $this->assertNotContains((int) $teacher->id, $lapsed);
        setup::revoke_lapsed_users();
        $this->assertFalse($this->has_role($former->id));
        $this->assertFalse(setup::user_is_connected($deleted->id));
        $this->assertTrue(setup::user_is_connected($teacher->id));
    }

    /**
     * Nothing happens before GradeDrive is set up.
     */
    public function test_not_set_up(): void {
        $this->resetAfterTest();
        $this->assertSame([], setup::get_lapsed_user_ids());
        $this->assertStringContainsString('disconnected 0 user(s)', $this->run_task());
    }

    /**
     * The task also takes away capabilities added to the connection role by hand.
     */
    public function test_removes_extra_role_capabilities(): void {
        $this->resetAfterTest();
        set_config('gradedriveurl', 'https://gradedrive.example', 'local_gradedrive');
        setup::enable();
        assign_capability('mod/assign:grade', CAP_ALLOW, setup::get_role()->id, \context_system::instance()->id);
        $this->assertFalse(setup::is_complete());

        $output = $this->run_task();
        $this->assertStringContainsString(
            'removed capabilities added to the GradeDrive connection role: mod/assign:grade',
            $output
        );
        $this->assertTrue(setup::is_complete());
        $this->assertStringNotContainsString('removed capabilities', $this->run_task());
    }
}
