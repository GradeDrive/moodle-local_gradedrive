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
 * Tests for the GradeDrive setup: URL validation, Enable and Disable.
 *
 * @package    local_gradedrive
 * @copyright  2026 Grade Drive Ltd
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_gradedrive\setup
 */
final class setup_test extends \advanced_testcase {
    /**
     * Only https addresses without query, fragment or credentials are accepted.
     */
    public function test_is_valid_base_url(): void {
        $this->resetAfterTest();
        $valid = ['https://gradedrive.com', 'https://gradedrive.com/', 'https://gradedrive.example:8443/path'];
        foreach ($valid as $url) {
            $this->assertTrue(setup::is_valid_base_url($url), $url);
        }
        $invalid = [
            '', 'gradedrive.com', 'ftp://gradedrive.com', 'http://gradedrive.com', 'https://gradedrive.com/?a=1',
            'https://gradedrive.com/#x', 'https://user@gradedrive.com', 'https://user:pass@gradedrive.com',
            'https://gradedrive.com/a b', 'javascript:alert(1)', 'https://gradedrive.com/<x>',
            'http://localhost:3001', 'http://host.docker.internal:3001',
        ];
        foreach ($invalid as $url) {
            $this->assertFalse(setup::is_valid_base_url($url), $url);
        }
    }

    /**
     * Plain http on the development hosts needs the config.php opt-in.
     */
    public function test_http_dev_hosts_need_opt_in(): void {
        global $CFG;
        $this->resetAfterTest();
        $this->assertFalse(setup::http_dev_hosts_allowed());
        $CFG->local_gradedrive_allowhttpdevhosts = true;
        $this->assertTrue(setup::is_valid_base_url('http://localhost:3001'));
        $this->assertTrue(setup::is_valid_base_url('http://host.docker.internal:3001'));
        $this->assertFalse(setup::is_valid_base_url('http://gradedrive.com'));
        $this->assertFalse(setup::is_valid_base_url('http://localhost.evil.test'));
    }

    /**
     * The stored URL is used only when valid, without a trailing slash.
     */
    public function test_get_gradedrive_url(): void {
        $this->resetAfterTest();
        $this->assertSame('', setup::get_gradedrive_url());
        set_config('gradedriveurl', 'https://gradedrive.com/', 'local_gradedrive');
        $this->assertSame('https://gradedrive.com', setup::get_gradedrive_url());
        set_config('gradedriveurl', 'http://gradedrive.com', 'local_gradedrive');
        $this->assertSame('', setup::get_gradedrive_url());
    }

    /**
     * Enable applies every checklist item, creates a role holding only REST use, and is idempotent.
     */
    public function test_enable(): void {
        global $DB;
        $this->resetAfterTest();
        $this->assertFalse(setup::is_complete());

        set_config('gradedriveurl', 'https://gradedrive.com', 'local_gradedrive');
        setup::enable();
        setup::enable();
        $this->assertTrue(setup::is_complete());

        $role = setup::get_role();
        $this->assertSame('local_gradedrive_connection', $role->shortname);
        $caps = $DB->get_fieldset_select('role_capabilities', 'capability', 'roleid = ?', [$role->id]);
        $this->assertSame(['webservice/rest:use'], array_values($caps));
        $this->assertEquals([CONTEXT_SYSTEM], array_values(get_role_contextlevels($role->id)));
        $this->assertEquals(1, $DB->count_records('role', ['shortname' => setup::ROLE]));
    }

    /**
     * A capability added to the connection role by hand, at site level or in a
     * course, makes setup incomplete until Enable (or the scheduled task) removes it.
     */
    public function test_extra_role_capabilities(): void {
        global $DB;
        $this->resetAfterTest();
        set_config('gradedriveurl', 'https://gradedrive.com', 'local_gradedrive');
        setup::enable();
        $role = setup::get_role();
        $syscontext = \context_system::instance();
        $coursecontext = \context_course::instance($this->getDataGenerator()->create_course()->id);

        assign_capability('mod/assign:grade', CAP_ALLOW, $role->id, $syscontext->id);
        $this->assertFalse(setup::is_complete());
        setup::enable();
        $this->assertTrue(setup::is_complete());

        assign_capability('moodle/course:update', CAP_ALLOW, $role->id, $coursecontext->id);
        assign_capability('webservice/rest:use', CAP_ALLOW, $role->id, $coursecontext->id);
        assign_capability('moodle/site:config', CAP_PROHIBIT, $role->id, $syscontext->id);
        $this->assertFalse(setup::is_complete());
        $removed = setup::remove_extra_role_capabilities();
        sort($removed);
        $this->assertSame(['moodle/course:update', 'webservice/rest:use'], $removed);
        $this->assertTrue(setup::is_complete());
        $this->assertFalse($DB->record_exists('role_capabilities', ['roleid' => $role->id, 'contextid' => $coursecontext->id]));
        $this->assertTrue($DB->record_exists('role_capabilities', [
            'roleid' => $role->id, 'capability' => 'moodle/site:config', 'permission' => CAP_PROHIBIT,
        ]), 'A prohibit takes nothing away from teachers, so it stays');
        $this->assertSame([], setup::remove_extra_role_capabilities());
    }

    /**
     * Disable turns the service off, deletes tokens and codes, and removes the role from teachers.
     */
    public function test_disable_and_revoke(): void {
        global $DB;
        $this->resetAfterTest();
        set_config('gradedriveurl', 'https://gradedrive.com', 'local_gradedrive');
        setup::enable();
        $teacher1 = $this->getDataGenerator()->create_user();
        $teacher2 = $this->getDataGenerator()->create_user();
        foreach ([$teacher1, $teacher2] as $teacher) {
            $token = connect::issue_token($teacher);
            setup::grant_connection_role($teacher->id);
            connect::issue_code($teacher->id, $token->id, 'https://gradedrive.com/cb', str_repeat('a', 43));
        }
        $this->assertEquals(2, setup::count_connected_users());

        $this->assertEquals(1, setup::revoke_user($teacher1->id));
        $this->assertFalse(setup::user_is_connected($teacher1->id));
        $this->assertFalse(user_has_role_assignment($teacher1->id, setup::get_role()->id, \context_system::instance()->id));
        $this->assertTrue(setup::user_is_connected($teacher2->id));

        setup::disable();
        $this->assertEmpty(setup::get_service()->enabled);
        $this->assertEquals(0, setup::count_connected_users());
        $this->assertEquals(0, $DB->count_records('local_gradedrive_codes'));
        $this->assertFalse(user_has_role_assignment($teacher2->id, setup::get_role()->id, \context_system::instance()->id));
    }
}
