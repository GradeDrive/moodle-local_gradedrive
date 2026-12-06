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
 * Admin settings for local_gradedrive.
 *
 * @package    local_gradedrive
 * @copyright  2026 Grade Drive Ltd
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($hassiteconfig) {
    $ADMIN->add('localplugins', new admin_category(
        'local_gradedrive_category',
        new lang_string('pluginname', 'local_gradedrive')
    ));

    $settings = new admin_settingpage('local_gradedrive', new lang_string('settings', 'local_gradedrive'));
    if ($ADMIN->fulltree) {
        $settings->add(new admin_setting_heading(
            'local_gradedrive/setuplink',
            '',
            new lang_string('setuplink', 'local_gradedrive', (new moodle_url('/local/gradedrive/setup.php'))->out())
        ));
        // Empty until an admin sets it: the setup page shows it as not done.
        $settings->add(new \local_gradedrive\admin\setting_gradedrive_url(
            'local_gradedrive/gradedriveurl',
            new lang_string('gradedriveurl', 'local_gradedrive'),
            new lang_string('gradedriveurl_desc', 'local_gradedrive'),
            '',
            PARAM_RAW_TRIMMED,
            60
        ));
        $settings->add(new admin_setting_configcheckbox(
            'local_gradedrive/launchsignin',
            new lang_string('launchsignin', 'local_gradedrive'),
            new lang_string('launchsignin_desc', 'local_gradedrive'),
            1
        ));
        $settings->add(new \local_gradedrive\admin\setting_ip_range(
            'local_gradedrive/allowediprange',
            new lang_string('allowediprange', 'local_gradedrive'),
            new lang_string('allowediprange_desc', 'local_gradedrive'),
            '',
            PARAM_RAW_TRIMMED,
            60
        ));
    }
    $ADMIN->add('local_gradedrive_category', $settings);

    $ADMIN->add('local_gradedrive_category', new admin_externalpage(
        'local_gradedrive_setup',
        new lang_string('setup', 'local_gradedrive'),
        new moodle_url('/local/gradedrive/setup.php')
    ));
}
