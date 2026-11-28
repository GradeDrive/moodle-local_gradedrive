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
 * Event observers for local_gradedrive.
 *
 * @package    local_gradedrive
 * @copyright  2026 Grade Drive Ltd
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class observer {
    /**
     * Revokes a GradeDrive token that Moodle handed out outside the connect flow.
     *
     * GradeDrive tokens are only ever given to GradeDrive through connect.php and
     * token.php, which never send this event. Moodle's login/token.php does: with a
     * teacher's username and password it returns the teacher's existing token for
     * any enabled service, without the consent page. If that happens for the
     * GradeDrive service, the token is deleted before it can be used and the
     * teacher is disconnected; they connect again from GradeDrive.
     *
     * @param \core\event\webservice_token_sent $event
     */
    public static function webservice_token_sent(\core\event\webservice_token_sent $event): void {
        global $DB;
        $service = setup::get_service();
        if (!$service) {
            return;
        }
        $token = $DB->get_record('external_tokens', ['id' => $event->objectid], 'id, userid, externalserviceid');
        if (!$token || (int) $token->externalserviceid !== (int) $service->id) {
            return;
        }
        setup::revoke_user((int) $token->userid);
    }
}
