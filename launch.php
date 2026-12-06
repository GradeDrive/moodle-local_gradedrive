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
 * Opens GradeDrive from a Moodle link, signed in.
 *
 * "Mark with GradeDrive" and the course's "GradeDrive" link come here. For a
 * connected teacher this page signs a short-lived launch token and posts it
 * to GradeDrive, which signs them in with no login screen. Otherwise (launch
 * sign-in switched off, not connected yet) it sends them on to GradeDrive's
 * usual Moodle link, which asks them to sign in.
 *
 * @package    local_gradedrive
 * @copyright  2026 Grade Drive Ltd
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

$courseid = required_param('course', PARAM_INT);
$assignid = optional_param('assign', 0, PARAM_INT);
$cmid = optional_param('cmid', 0, PARAM_INT);

$course = get_course($courseid);
require_login($course, false);
$context = context_course::instance($course->id);
require_capability('local/gradedrive:connect', $context);
// The links carry the sesskey, so another site can't start a launch.
require_sesskey();

$link = ['course' => $course->id];
if ($assignid && $cmid) {
    // Only an Assignment in this course.
    $cm = get_coursemodule_from_id('assign', $cmid, $course->id, false, MUST_EXIST);
    if ((int) $cm->instance !== $assignid) {
        throw new moodle_exception('invalidcoursemodule');
    }
    $link += ['assign' => $assignid, 'cmid' => $cmid];
}

if (!local_gradedrive_links_enabled()) {
    throw new moodle_exception('linksdisabled', 'local_gradedrive');
}

$token = \local_gradedrive\launch::may_sign(\core\session\manager::is_loggedinas(), $_SERVER)
    ? \local_gradedrive\launch::create_token($USER, $link)
    : null;
if ($token === null) {
    redirect(local_gradedrive_open_url($link));
}

$PAGE->set_url(new moodle_url('/local/gradedrive/launch.php', $link));
$PAGE->set_context($context);
$PAGE->set_pagelayout('redirect');
$PAGE->set_title(get_string('launchtitle', 'local_gradedrive'));
// The page holds a live token: never cache it.
$PAGE->set_cacheable(false);
// GradeDrive checks the post's Origin, which a site-wide "no-referrer" policy
// would blank out. Moodle sends its own Referrer-Policy header, so this
// page's policy goes in a meta tag, which applies to the form post.
$CFG->additionalhtmlhead = ($CFG->additionalhtmlhead ?? '')
    . html_writer::empty_tag('meta', ['name' => 'referrer', 'content' => 'strict-origin-when-cross-origin']);

$PAGE->requires->js_init_code("document.getElementById('local_gradedrive_launch').submit();");

echo $OUTPUT->header();
echo html_writer::tag('p', get_string('launchopening', 'local_gradedrive'));
echo html_writer::start_tag('form', [
    'id' => 'local_gradedrive_launch',
    'method' => 'post',
    'action' => \local_gradedrive\launch::get_endpoint(),
]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'launch', 'value' => $token]);
echo html_writer::tag('button', get_string('launchcontinue', 'local_gradedrive'), [
    'type' => 'submit',
    'class' => 'btn btn-primary',
]);
echo html_writer::end_tag('form');
echo $OUTPUT->footer();
