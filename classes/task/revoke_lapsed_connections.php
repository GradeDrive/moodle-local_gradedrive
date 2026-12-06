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

namespace local_gradedrive\task;

use local_gradedrive\setup;

/**
 * Disconnects teachers who can no longer connect GradeDrive.
 *
 * A GradeDrive token lasts up to a year. When a teacher loses
 * local/gradedrive:connect in every course (for example they leave the school, or
 * their Teacher roles are removed), or their account is suspended, deleted or set
 * to "No login", this task deletes their GradeDrive token and removes their
 * connection role, so GradeDrive loses access at the next run.
 *
 * It also takes away any capability added by hand to the GradeDrive connection
 * role besides webservice/rest:use, since that role is held site-wide by every
 * connected teacher.
 *
 * @package    local_gradedrive
 * @copyright  2026 Grade Drive Ltd
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class revoke_lapsed_connections extends \core\task\scheduled_task {
    /**
     * Name shown on the Scheduled tasks page.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('taskrevokelapsed', 'local_gradedrive');
    }

    /**
     * Runs the task.
     */
    public function execute(): void {
        $userids = setup::revoke_lapsed_users();
        mtrace('GradeDrive: disconnected ' . count($userids) . ' user(s) who can no longer connect'
            . ($userids ? ' (ids ' . implode(', ', $userids) . ')' : '') . '.');
        $removed = setup::remove_extra_role_capabilities();
        if ($removed) {
            mtrace('GradeDrive: removed capabilities added to the GradeDrive connection role: ' . implode(', ', $removed) . '.');
        }
    }
}
