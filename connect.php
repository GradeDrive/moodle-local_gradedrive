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
 * Teacher consent page: connects the signed-in teacher's Moodle account to GradeDrive.
 *
 * GradeDrive sends the browser here with redirect_uri, state and a PKCE S256
 * code_challenge. After Allow, the browser goes back to redirect_uri with a
 * one-time code that GradeDrive's server exchanges at token.php.
 *
 * @package    local_gradedrive
 * @copyright  2026 Grade Drive Ltd
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use local_gradedrive\connect;
use local_gradedrive\setup;

$redirecturi = optional_param('redirect_uri', '', PARAM_RAW);
$state = optional_param('state', '', PARAM_RAW);
$challenge = optional_param('code_challenge', '', PARAM_RAW);
$method = optional_param('code_challenge_method', '', PARAM_RAW);
$action = optional_param('action', '', PARAM_ALPHA);

$requestparams = [
    'redirect_uri' => $redirecturi,
    'state' => $state,
    'code_challenge' => $challenge,
    'code_challenge_method' => $method,
];
// The consent page must never be framed (clickjacking the Allow button). Moodle's own
// send_headers() sends "X-Frame-Options: sameorigin" later, so these are (re)sent
// just before the headers go out.
$noframing = function (): void {
    header('X-Frame-Options: DENY');
    header("Content-Security-Policy: frame-ancestors 'none'");
};
$noframing();
header_register_callback($noframing);

$PAGE->set_url(new moodle_url('/local/gradedrive/connect.php', $requestparams));
$PAGE->set_context(context_system::instance());
$PAGE->set_pagelayout('login');
$PAGE->set_title(get_string('connecttitle', 'local_gradedrive'));
$PAGE->set_heading(format_string($SITE->fullname));

// Never redirect to an address that is not the configured GradeDrive URL.
if (!connect::is_allowed_redirect_uri($redirecturi)) {
    throw new moodle_exception('invalidredirecturi', 'local_gradedrive');
}

// Sends the browser back to GradeDrive with the given parameters (and state).
$back = function (array $params) use ($redirecturi, $state): void {
    $url = new moodle_url($redirecturi, $params + ['state' => $state]);
    redirect($url);
};

if (core_text::strlen($state) > 1024 || !connect::is_valid_challenge($challenge) || $method !== 'S256') {
    $back(['error' => 'invalid_request']);
}

require_login(null, false);

// Shows a full page message with a button back to GradeDrive.
$stop = function (string $message, string $error) use ($redirecturi, $state, $OUTPUT): void {
    echo $OUTPUT->header();
    echo $OUTPUT->heading(get_string('connecttitle', 'local_gradedrive'));
    echo $OUTPUT->notification($message, 'error', false);
    echo $OUTPUT->single_button(
        new moodle_url($redirecturi, ['error' => $error, 'state' => $state]),
        get_string('backtogradedrive', 'local_gradedrive'),
        'get'
    );
    echo $OUTPUT->footer();
    exit;
};

if ($refusal = connect::refusal_for_current_user()) {
    $stop(get_string($refusal, 'local_gradedrive'), 'access_denied');
}
if (!setup::is_complete()) {
    $stop(get_string('notsetup', 'local_gradedrive'), 'temporarily_unavailable');
}
if (!setup::teachers_can_connect()) {
    $stop(get_string('notregistered', 'local_gradedrive'), 'temporarily_unavailable');
}

if ($action === 'cancel' || $action === 'allow') {
    require_sesskey();
    if ($action === 'cancel') {
        $back(['error' => 'access_denied']);
    }
    setup::grant_connection_role($USER->id);
    $token = connect::issue_token($USER);
    $code = connect::issue_code($USER->id, $token->id, $redirecturi, $challenge);
    $back(['code' => $code]);
}

$gradedrivehost = parse_url($redirecturi, PHP_URL_HOST) . (parse_url($redirecturi, PHP_URL_PORT)
    ? ':' . parse_url($redirecturi, PHP_URL_PORT) : '');

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('connecttitle', 'local_gradedrive'));
echo html_writer::tag('p', get_string('connectsignedinas', 'local_gradedrive', (object) [
    'fullname' => s(fullname($USER)),
    'username' => s($USER->username),
]) . ' ' . html_writer::link(
    new moodle_url('/login/logout.php', ['sesskey' => sesskey()]),
    get_string('connectnotyou', 'local_gradedrive')
));
if (connect::has_site_wide_reach($USER->id)) {
    echo $OUTPUT->notification(get_string('connectsitewide', 'local_gradedrive'), 'warning', false);
}
if (setup::user_is_connected($USER->id)) {
    echo $OUTPUT->notification(get_string('connectalready', 'local_gradedrive'), 'info', false);
}
echo html_writer::tag('p', get_string('connectintro', 'local_gradedrive', s($gradedrivehost)));
echo html_writer::alist([
    get_string('connectcan_courses', 'local_gradedrive'),
    get_string('connectcan_submissions', 'local_gradedrive'),
    get_string('connectcan_grades', 'local_gradedrive'),
]);
echo html_writer::tag('p', get_string('connectlimits', 'local_gradedrive'));

echo html_writer::start_tag('form', ['method' => 'post', 'action' => (new moodle_url('/local/gradedrive/connect.php'))->out(false),
    'id' => 'local-gradedrive-consent']);
foreach ($requestparams + ['sesskey' => sesskey()] as $name => $value) {
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => $name, 'value' => $value]);
}
echo html_writer::start_div('d-flex gap-2 mt-3');
echo html_writer::tag(
    'button',
    get_string('allow', 'local_gradedrive'),
    ['type' => 'submit', 'name' => 'action', 'value' => 'allow', 'class' => 'btn btn-primary']
);
echo html_writer::tag(
    'button',
    get_string('cancel'),
    ['type' => 'submit', 'name' => 'action', 'value' => 'cancel', 'class' => 'btn btn-secondary']
);
echo html_writer::end_div();
echo html_writer::end_tag('form');

echo $OUTPUT->footer();
