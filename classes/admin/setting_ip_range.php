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
 * The optional IP restriction for GradeDrive tokens: IPv4 or IPv6 addresses and
 * ranges (CIDR such as 203.0.113.0/24, or last-group such as 203.0.113.10-20),
 * separated by commas. Empty means no restriction.
 *
 * @package    local_gradedrive
 * @copyright  2026 Grade Drive Ltd
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class setting_ip_range extends \admin_setting_configtext {
    /**
     * Validates every entry.
     *
     * @param string $data
     * @return true|string true, or an error message
     */
    public function validate($data) {
        $entries = array_filter(array_map('trim', preg_split('/[\s,]+/', (string) $data)), 'strlen');
        if (strlen(implode(',', $entries)) > 255) {
            return get_string('allowediprange_toolong', 'local_gradedrive');
        }
        foreach ($entries as $entry) {
            if (
                !\core\ip_utils::is_ip_address($entry) && !\core\ip_utils::is_ipv4_range($entry)
                    && !\core\ip_utils::is_ipv6_range($entry)
            ) {
                return get_string('allowediprange_invalid', 'local_gradedrive', s($entry));
            }
        }
        return true;
    }

    /**
     * Stores the entries comma-separated, as Moodle stores a token's IP restriction.
     *
     * @param string $data
     * @return string empty on success, else an error message
     */
    public function write_setting($data) {
        $validated = $this->validate($data);
        if ($validated !== true) {
            return $validated;
        }
        $entries = array_filter(array_map('trim', preg_split('/[\s,]+/', (string) $data)), 'strlen');
        return $this->config_write($this->name, implode(',', $entries)) ? '' : get_string('errorsetting', 'admin');
    }
}
