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

namespace local_gradedrive\admin;

/**
 * The GradeDrive URL setting: empty (not configured) or an https URL. Plain http
 * is accepted only for local development hosts (localhost, 127.0.0.1,
 * host.docker.internal, gradedrive).
 *
 * @package    local_gradedrive
 * @copyright  2026 Grade Drive Ltd
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class setting_gradedrive_url extends \admin_setting_configtext {
    /**
     * Validates the URL.
     *
     * @param string $data
     * @return true|string true, or an error message
     */
    public function validate($data) {
        $data = trim((string) $data);
        if ($data === '') {
            return true;
        }
        $parent = parent::validate($data);
        if ($parent !== true) {
            return $parent;
        }
        return \local_gradedrive\setup::is_valid_base_url($data) ? true
            : get_string('gradedriveurl_invalid', 'local_gradedrive');
    }

    /**
     * Stores the trimmed URL without a trailing slash.
     *
     * @param string $data
     * @return string empty on success, else an error message
     */
    public function write_setting($data) {
        $data = trim((string) $data);
        $validated = $this->validate($data);
        if ($validated !== true) {
            return $validated;
        }
        return $this->config_write($this->name, rtrim($data, '/')) ? '' : get_string('errorsetting', 'admin');
    }
}
