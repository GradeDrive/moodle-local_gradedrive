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

/**
 * Upgrade steps for local_gradedrive.
 *
 * The service's function list is refreshed from db/services.php by core on
 * every upgrade (functions no longer listed are removed from the service).
 *
 * @package    local_gradedrive
 * @copyright  2026 Grade Drive Ltd
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Runs the upgrade steps.
 *
 * @param int $oldversion
 * @return bool
 */
function xmldb_local_gradedrive_upgrade($oldversion) {
    global $DB;

    if ($oldversion < 2026110300) {
        // 0.3.0: tokens expire after a year, and core_webservice_get_site_info left the
        // service. Give existing tokens the same expiry as new ones, and delete the
        // permanent core_files user keys that site info created for connected teachers.
        if ($service = $DB->get_record('external_services', ['shortname' => 'local_gradedrive'])) {
            $userids = $DB->get_fieldset_select('external_tokens', 'DISTINCT userid', 'externalserviceid = ?', [$service->id]);
            foreach ($userids as $userid) {
                delete_user_key('core_files', (int) $userid);
            }
            $DB->set_field_select(
                'external_tokens',
                'validuntil',
                time() + 365 * DAYSECS,
                'externalserviceid = ? AND (validuntil IS NULL OR validuntil = 0)',
                [$service->id]
            );
        }
        upgrade_plugin_savepoint(true, 2026110300, 'local', 'gradedrive');
    }

    if ($oldversion < 2026112800) {
        // 0.6.0: the connection role's shortname gets the plugin's frankenstyle prefix.
        // Renaming keeps the role id, so assignments and capabilities stay as they are.
        $old = $DB->get_record('role', ['shortname' => 'gradedriveconnection']);
        if ($old && !$DB->record_exists('role', ['shortname' => 'local_gradedrive_connection'])) {
            $DB->set_field('role', 'shortname', 'local_gradedrive_connection', ['id' => $old->id]);
            accesslib_clear_all_caches(true);
        } else if ($old) {
            // Both exist (the new one was made by hand): drop the old role and its
            // assignments; Enable gives connected teachers the new one again.
            delete_role($old->id);
        }
        upgrade_plugin_savepoint(true, 2026112800, 'local', 'gradedrive');
    }

    return true;
}
