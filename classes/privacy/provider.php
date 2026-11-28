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

use context;
use context_user;
use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/**
 * Privacy provider for local_gradedrive.
 *
 * The plugin itself only keeps short-lived one-time codes (5 minutes). Tokens
 * and role assignments live in core tables and are covered by core. Data a
 * connected teacher can reach through the web service is sent to GradeDrive,
 * which is declared as an external location.
 *
 * @package    local_gradedrive
 * @copyright  2026 Grade Drive Ltd
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /**
     * Describes the data stored and sent.
     *
     * @param collection $collection
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('local_gradedrive_codes', [
            'userid' => 'privacy:metadata:codes:userid',
            'tokenid' => 'privacy:metadata:codes:tokenid',
            'redirecturi' => 'privacy:metadata:codes:redirecturi',
            'codechallenge' => 'privacy:metadata:codes:codechallenge',
            'timecreated' => 'privacy:metadata:codes:timecreated',
            'timeexpires' => 'privacy:metadata:codes:timeexpires',
        ], 'privacy:metadata:codes');

        $collection->add_external_location_link('gradedrive', [
            'userid' => 'privacy:metadata:gradedrive:userid',
            'username' => 'privacy:metadata:gradedrive:username',
            'fullname' => 'privacy:metadata:gradedrive:fullname',
            'email' => 'privacy:metadata:gradedrive:email',
            'courses' => 'privacy:metadata:gradedrive:courses',
            'submissions' => 'privacy:metadata:gradedrive:submissions',
            'grades' => 'privacy:metadata:gradedrive:grades',
        ], 'privacy:metadata:gradedrive');

        $collection->add_subsystem_link('core_webservice', [], 'privacy:metadata:core_webservice');
        $collection->add_subsystem_link('core_role', [], 'privacy:metadata:core_role');
        $collection->add_subsystem_link('core_files', [], 'privacy:metadata:core_files');
        return $collection;
    }

    /**
     * Contexts holding data for a user: their user context, if they have a pending code.
     *
     * @param int $userid
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $contextlist = new contextlist();
        $contextlist->add_from_sql(
            'SELECT ctx.id FROM {context} ctx
               JOIN {local_gradedrive_codes} c ON c.userid = ctx.instanceid AND ctx.contextlevel = :level
              WHERE c.userid = :userid',
            ['level' => CONTEXT_USER, 'userid' => $userid]
        );
        return $contextlist;
    }

    /**
     * Users with data in a context.
     *
     * @param userlist $userlist
     */
    public static function get_users_in_context(userlist $userlist): void {
        $context = $userlist->get_context();
        if ($context instanceof context_user) {
            $userlist->add_from_sql(
                'userid',
                'SELECT userid FROM {local_gradedrive_codes} WHERE userid = ?',
                [$context->instanceid]
            );
        }
    }

    /**
     * Exports pending codes (never the code itself).
     *
     * @param approved_contextlist $contextlist
     */
    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;
        foreach ($contextlist->get_contexts() as $context) {
            if (!$context instanceof context_user || $context->instanceid != $contextlist->get_user()->id) {
                continue;
            }
            $rows = $DB->get_records('local_gradedrive_codes', ['userid' => $context->instanceid], 'timecreated');
            $data = array_values(array_map(fn($r) => (object) [
                'redirecturi' => $r->redirecturi,
                'timecreated' => transform::datetime($r->timecreated),
                'timeexpires' => transform::datetime($r->timeexpires),
            ], $rows));
            if ($data) {
                writer::with_context($context)->export_data(
                    [get_string('pluginname', 'local_gradedrive')],
                    (object) ['codes' => $data]
                );
            }
        }
    }

    /**
     * Deletes data in a context.
     *
     * @param context $context
     */
    public static function delete_data_for_all_users_in_context(context $context): void {
        global $DB;
        if ($context instanceof context_user) {
            $DB->delete_records('local_gradedrive_codes', ['userid' => $context->instanceid]);
        }
    }

    /**
     * Deletes a user's data.
     *
     * @param approved_contextlist $contextlist
     */
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        global $DB;
        $DB->delete_records('local_gradedrive_codes', ['userid' => $contextlist->get_user()->id]);
    }

    /**
     * Deletes data for a list of users in a context.
     *
     * @param approved_userlist $userlist
     */
    public static function delete_data_for_users(approved_userlist $userlist): void {
        global $DB;
        $context = $userlist->get_context();
        if ($context instanceof context_user && in_array($context->instanceid, $userlist->get_userids())) {
            $DB->delete_records('local_gradedrive_codes', ['userid' => $context->instanceid]);
        }
    }
}
