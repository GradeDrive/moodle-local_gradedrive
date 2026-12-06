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
 * Site registration: GradeDrive's server swaps the admin's one-time code for the site's client secret.
 *
 * POST, form-encoded: code. No cookies, no login.
 * 200 {"client_secret","siteurl","pluginversion"}
 * 400 {"error":"invalid_request"} or {"error":"invalid_grant"}.
 *
 * See \local_gradedrive\client_check for the whole flow.
 *
 * @package    local_gradedrive
 * @copyright  2026 Grade Drive Ltd
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('NO_MOODLE_COOKIES', true);
define('NO_DEBUG_DISPLAY', true);

require(__DIR__ . '/../../config.php');

use local_gradedrive\client_check;

$PAGE->set_context(context_system::instance());
$PAGE->set_url(new moodle_url('/local/gradedrive/register.php'));

$respond = function (int $status, array $body): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('Pragma: no-cache');
    echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
};

try {
    // Server to server, like token.php: the one-time code proves the caller, and
    // only the POST body counts, so the code never ends up in a URL or access log.
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        $respond(400, ['error' => 'invalid_request']);
    }
    $post = data_submitted() ?: new stdClass();
    $rawcode = $post->code ?? '';
    if (!is_string($rawcode) || $rawcode === '' || clean_param($rawcode, PARAM_ALPHANUMEXT) !== $rawcode) {
        $respond(400, ['error' => 'invalid_request']);
    }

    $secret = client_check::redeem_registration_code($rawcode);
    if ($secret === null) {
        $respond(400, ['error' => 'invalid_grant']);
    }
    $respond(200, [
        'client_secret' => $secret,
        'siteurl' => $CFG->wwwroot,
        'pluginversion' => (int) get_config('local_gradedrive', 'version'),
    ]);
} catch (Throwable $e) {
    debugging('local_gradedrive register.php: ' . $e->getMessage(), DEBUG_DEVELOPER);
    $respond(500, ['error' => 'server_error']);
}
