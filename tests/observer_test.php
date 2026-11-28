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
 * Tests for the local_gradedrive event observers.
 *
 * @package    local_gradedrive
 * @copyright  2026 Grade Drive Ltd
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_gradedrive\observer
 */
final class observer_test extends \advanced_testcase {
    /**
     * A GradeDrive token sent by login/token.php is revoked; other services' tokens are left alone.
     */
    public function test_token_sent_outside_connect_flow_is_revoked(): void {
        global $DB;
        $this->resetAfterTest();
        set_config('gradedriveurl', 'https://gradedrive.example', 'local_gradedrive');
        setup::enable();
        $teacher = $this->getDataGenerator()->create_user();
        $token = connect::issue_token($teacher);
        setup::grant_connection_role($teacher->id);

        $otherservice = $DB->get_record('external_services', ['shortname' => MOODLE_OFFICIAL_MOBILE_SERVICE]);
        $othertoken = \core_external\util::generate_token(
            EXTERNAL_TOKEN_PERMANENT,
            $otherservice,
            $teacher->id,
            \context_system::instance()
        );
        $otherrecord = $DB->get_record('external_tokens', ['token' => $othertoken]);
        $this->setUser($teacher);
        \core_external\util::log_token_request($otherrecord);
        $this->assertTrue(setup::user_is_connected($teacher->id), 'Another service\'s token changes nothing');

        // What login/token.php does with the teacher's username and password.
        \core_external\util::log_token_request($token);
        $this->assertFalse($DB->record_exists('external_tokens', ['id' => $token->id]));
        $this->assertFalse(setup::user_is_connected($teacher->id));
        $this->assertFalse(user_has_role_assignment($teacher->id, setup::get_role()->id, \context_system::instance()->id));
        $this->assertTrue($DB->record_exists('external_tokens', ['id' => $otherrecord->id]));
    }
}
