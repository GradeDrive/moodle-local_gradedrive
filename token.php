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
 * Code exchange: GradeDrive's server swaps a one-time code for the teacher's token.
 *
 * POST, form-encoded: code, code_verifier, redirect_uri and client_secret, the
 * secret the site gave GradeDrive when it registered (see
 * \local_gradedrive\client_check). No cookies, no login.
 * 200 {"token","userid","fullname","siteurl","sitename","moodlerelease","pluginversion"}
 * 400 {"error":"invalid_request"} or {"error":"invalid_grant"}.
 * 401 {"error":"invalid_client"}: the site hasn't registered, or the secret is missing or wrong.
 *
 * @package    local_gradedrive
 * @copyright  2026 Grade Drive Ltd
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('NO_MOODLE_COOKIES', true);
define('NO_DEBUG_DISPLAY', true);

require(__DIR__ . '/../../config.php');

use local_gradedrive\client_check;
use local_gradedrive\connect;

$PAGE->set_context(context_system::instance());
$PAGE->set_url(new moodle_url('/local/gradedrive/token.php'));

$respond = function (int $status, array $body): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('Pragma: no-cache');
    echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
};

try {
    // A token request is a server-to-server POST (RFC 6749 section 4.1.3); there is no
    // Moodle session, so no sesskey. The code, PKCE verifier and redirect_uri prove the caller.
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        $respond(400, ['error' => 'invalid_request']);
    }
    // Only the POST body counts, so codes never end up in URLs or access logs.
    $post = data_submitted() ?: new stdClass();
    $rawcode = $post->code ?? '';
    $verifier = $post->code_verifier ?? '';
    $redirecturi = $post->redirect_uri ?? '';
    if (!is_string($rawcode) || !is_string($verifier) || !is_string($redirecturi)) {
        $respond(400, ['error' => 'invalid_request']);
    }
    // The client check comes first, so without the site's secret a code is never
    // looked at, let alone spent. RFC 6749 section 5.2 answers it with a 401.
    if (!client_check::verify($post->client_secret ?? null)) {
        $respond(401, ['error' => 'invalid_client']);
    }
    $code = clean_param($rawcode, PARAM_ALPHANUMEXT);
    if ($code === '' || $code !== $rawcode || !connect::is_valid_verifier($verifier) || $redirecturi === '') {
        $respond(400, ['error' => 'invalid_request']);
    }

    $result = connect::redeem_code($code, $verifier, $redirecturi);
    if (!$result) {
        $respond(400, ['error' => 'invalid_grant']);
    }
    [$token, $user] = $result;

    $respond(200, [
        'token' => $token->token,
        'userid' => (int) $user->id,
        'fullname' => fullname($user),
        'siteurl' => $CFG->wwwroot,
        'sitename' => format_string($SITE->fullname, true, ['context' => context_system::instance()]),
        'moodlerelease' => $CFG->release,
        'pluginversion' => (int) get_config('local_gradedrive', 'version'),
    ]);
} catch (Throwable $e) {
    debugging('local_gradedrive token.php: ' . $e->getMessage(), DEBUG_DEVELOPER);
    $respond(500, ['error' => 'server_error']);
}
