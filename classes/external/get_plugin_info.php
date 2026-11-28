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

namespace local_gradedrive\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use local_gradedrive\setup;

/**
 * local_gradedrive_get_plugin_info: lets GradeDrive check the plugin version and setup state,
 * and which Moodle user and site the token belongs to.
 *
 * It replaces core_webservice_get_site_info in the GradeDrive service, which
 * also creates a permanent core_files user key ("userprivateaccesskey") that
 * outlives the token. This returns only the fields GradeDrive read from it.
 *
 * From 0.4.0 it also returns `siteidentifier`: a SHA-256 hash of Moodle's own
 * site identifier ($CFG->siteidentifier), which is made once at install and
 * stays the same when the site's address (wwwroot) changes. GradeDrive uses
 * it to recognise the same Moodle at a new address. Only the hash leaves
 * Moodle. It is not a secret and proves nothing on its own: a copy of the
 * site (for example a test copy) has the same one.
 *
 * @package    local_gradedrive
 * @copyright  2026 Grade Drive Ltd
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_plugin_info extends external_api {
    /**
     * No parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([]);
    }

    /**
     * Returns the plugin version, release, GradeDrive URL, whether setup is complete,
     * the token's user and site, and the hashed site identifier.
     *
     * @return array
     */
    public static function execute(): array {
        global $CFG, $SITE, $USER;
        self::validate_parameters(self::execute_parameters(), []);
        $context = \context_system::instance();
        self::validate_context($context);

        $plugin = \core_plugin_manager::instance()->get_plugin_info('local_gradedrive');
        return [
            'version' => (int) get_config('local_gradedrive', 'version'),
            'release' => (string) ($plugin->release ?? ''),
            'gradedriveurl' => setup::get_gradedrive_url(),
            'setupcomplete' => setup::is_complete(),
            'userid' => (int) $USER->id,
            'fullname' => fullname($USER),
            'sitename' => \core_external\util::format_string($SITE->fullname, $context),
            'siteurl' => $CFG->wwwroot,
            'moodlerelease' => (string) $CFG->release,
            'siteidentifier' => hash('sha256', get_site_identifier()),
        ];
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'version' => new external_value(PARAM_INT, 'Plugin version number, for example 2026103000'),
            'release' => new external_value(PARAM_TEXT, 'Plugin release name'),
            'gradedriveurl' => new external_value(PARAM_RAW, 'Configured GradeDrive URL, empty if not set'),
            'setupcomplete' => new external_value(PARAM_BOOL, 'Whether every setup checklist item is done'),
            'userid' => new external_value(PARAM_INT, 'Moodle user id of the token\'s user'),
            'fullname' => new external_value(PARAM_TEXT, 'Full name of the token\'s user'),
            'sitename' => new external_value(PARAM_RAW, 'Site full name'),
            'siteurl' => new external_value(PARAM_RAW, 'Site wwwroot, without trailing slash'),
            'moodlerelease' => new external_value(PARAM_TEXT, 'Moodle release, for example "5.0 (Build: 20250414)"'),
            'siteidentifier' => new external_value(
                PARAM_ALPHANUM,
                'SHA-256 (hex) of the site identifier, which stays the same when the site address changes'
            ),
        ]);
    }
}
