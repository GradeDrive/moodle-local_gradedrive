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

namespace local_gradedrive\privacy;

/**
 * Tests for the local_gradedrive privacy provider.
 *
 * @package    local_gradedrive
 * @copyright  2026 Grade Drive Ltd
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_gradedrive\privacy\provider
 */
final class provider_test extends \core_privacy\tests\provider_testcase {
    /**
     * Creates a connected teacher with one pending code.
     *
     * @return \stdClass the user
     */
    private function teacher_with_code(): \stdClass {
        set_config('gradedriveurl', 'https://gradedrive.example', 'local_gradedrive');
        \local_gradedrive\setup::enable();
        $user = $this->getDataGenerator()->create_user();
        $token = \local_gradedrive\connect::issue_token($user);
        \local_gradedrive\connect::issue_code($user->id, $token->id, 'https://gradedrive.example/cb', str_repeat('a', 43));
        return $user;
    }

    /**
     * Every stored field and the external location are declared.
     */
    public function test_get_metadata(): void {
        $items = provider::get_metadata(new \core_privacy\local\metadata\collection('local_gradedrive'))->get_collection();
        $names = array_map(fn($item) => $item->get_name(), $items);
        $this->assertContains('local_gradedrive_codes', $names);
        $this->assertContains('gradedrive', $names);
        $this->assertContains('core_files', $names);
        foreach ($items as $item) {
            if ($item->get_name() === 'local_gradedrive_codes') {
                $fields = array_keys($item->get_privacy_fields());
                foreach (['userid', 'tokenid', 'redirecturi', 'codechallenge', 'timecreated', 'timeexpires'] as $field) {
                    $this->assertContains($field, $fields);
                }
            }
        }
    }

    /**
     * A teacher with a pending code has data in their user context, which is exported without the code.
     */
    public function test_contexts_and_export(): void {
        $this->resetAfterTest();
        $user = $this->teacher_with_code();
        $other = $this->getDataGenerator()->create_user();
        $context = \context_user::instance($user->id);

        $this->assertEquals([$context->id], provider::get_contexts_for_userid($user->id)->get_contextids());
        $this->assertEmpty(provider::get_contexts_for_userid($other->id)->get_contextids());

        $userlist = new \core_privacy\local\request\userlist($context, 'local_gradedrive');
        provider::get_users_in_context($userlist);
        $this->assertEquals([$user->id], $userlist->get_userids());

        $approved = new \core_privacy\local\request\approved_contextlist($user, 'local_gradedrive', [$context->id]);
        provider::export_user_data($approved);
        $writer = \core_privacy\local\request\writer::with_context($context);
        $data = $writer->get_data([get_string('pluginname', 'local_gradedrive')]);
        $this->assertCount(1, $data->codes);
        $this->assertSame('https://gradedrive.example/cb', $data->codes[0]->redirecturi);
    }

    /**
     * Deleting by context, by user and by user list removes the pending codes.
     */
    public function test_delete(): void {
        global $DB;
        $this->resetAfterTest();
        $user = $this->teacher_with_code();
        $context = \context_user::instance($user->id);

        provider::delete_data_for_all_users_in_context(\context_system::instance());
        $this->assertEquals(1, $DB->count_records('local_gradedrive_codes'));
        provider::delete_data_for_all_users_in_context($context);
        $this->assertEquals(0, $DB->count_records('local_gradedrive_codes'));

        $user2 = $this->teacher_with_code();
        $context2 = \context_user::instance($user2->id);
        $approved = new \core_privacy\local\request\approved_contextlist($user2, 'local_gradedrive', [$context2->id]);
        provider::delete_data_for_user($approved);
        $this->assertEquals(0, $DB->count_records('local_gradedrive_codes'));

        $user3 = $this->teacher_with_code();
        $context3 = \context_user::instance($user3->id);
        $approved = new \core_privacy\local\request\approved_userlist($context3, 'local_gradedrive', [$user3->id]);
        provider::delete_data_for_users($approved);
        $this->assertEquals(0, $DB->count_records('local_gradedrive_codes'));
    }
}
