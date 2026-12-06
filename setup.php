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
 * Site setup for GradeDrive: shows what is needed, the current state, and applies it.
 *
 * @package    local_gradedrive
 * @copyright  2026 Grade Drive Ltd
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use local_gradedrive\client_check;
use local_gradedrive\setup;

admin_externalpage_setup('local_gradedrive_setup');
$PAGE->set_url(new moodle_url('/local/gradedrive/setup.php'));

$action = optional_param('action', '', PARAM_ALPHA);
// Set by GradeDrive when it sends the admin back after registering: only picks the message.
$registration = optional_param('registration', '', PARAM_ALPHA);

// Registers the site with GradeDrive: posts a one-time code from the admin's browser
// to GradeDrive, whose server swaps it for the client secret at register.php.
$register = function () use ($PAGE, $OUTPUT, $CFG): void {
    $code = client_check::create_registration_code();
    $PAGE->set_pagelayout('redirect');
    $PAGE->set_title(get_string('registertitle', 'local_gradedrive'));
    $PAGE->set_cacheable(false);
    // GradeDrive checks the post's Origin, which a site-wide "no-referrer" policy would blank out.
    $CFG->additionalhtmlhead = ($CFG->additionalhtmlhead ?? '')
        . html_writer::empty_tag('meta', ['name' => 'referrer', 'content' => 'strict-origin-when-cross-origin']);
    $PAGE->requires->js_init_code("document.getElementById('local_gradedrive_register').submit();");
    echo $OUTPUT->header();
    echo html_writer::tag('p', get_string('registeropening', 'local_gradedrive'));
    echo html_writer::start_tag('form', [
        'id' => 'local_gradedrive_register',
        'method' => 'post',
        'action' => client_check::get_endpoint(),
    ]);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'site', 'value' => $CFG->wwwroot]);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'code', 'value' => $code]);
    echo html_writer::tag('button', get_string('launchcontinue', 'local_gradedrive'), [
        'type' => 'submit',
        'class' => 'btn btn-primary',
    ]);
    echo html_writer::end_tag('form');
    echo $OUTPUT->footer();
    exit;
};

if ($action === 'register') {
    require_sesskey();
    if (!setup::is_complete()) {
        redirect(
            $PAGE->url,
            get_string('registernotready', 'local_gradedrive'),
            null,
            \core\output\notification::NOTIFY_WARNING
        );
    }
    $register();
}
if ($action === 'enable' || $action === 'disable') {
    require_sesskey();
    if ($action === 'enable') {
        setup::enable();
        // Enabling also registers the site for the client check (a new secret each time), so a
        // newly enabled site is protected from the start and Enable is the one fix for every setup problem.
        if (setup::is_complete()) {
            $register();
        }
        $message = setup::is_complete() ? get_string('enabled', 'local_gradedrive')
            : get_string('enabledincomplete', 'local_gradedrive');
    } else {
        setup::disable();
        $message = get_string('disabled', 'local_gradedrive');
    }
    redirect($PAGE->url, $message, null, \core\output\notification::NOTIFY_SUCCESS);
}

$checklist = setup::get_checklist();
$complete = setup::is_complete();

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('setup', 'local_gradedrive'));
echo html_writer::tag('p', get_string('setupintro', 'local_gradedrive'));

$table = new html_table();
$table->head = [
    get_string('checkitem', 'local_gradedrive'),
    get_string('checkstate', 'local_gradedrive'),
    get_string('checkchange', 'local_gradedrive'),
];
$table->attributes['class'] = 'generaltable local-gradedrive-checklist';
foreach ($checklist as $key => $item) {
    $state = $item->done
        ? $OUTPUT->pix_icon('i/valid', '') . get_string('statedone', 'local_gradedrive')
        : $OUTPUT->pix_icon('i/invalid', '') . get_string('statenotdone', 'local_gradedrive');
    $change = $item->change;
    if ($key === 'url') {
        $change .= ' ' . html_writer::link(
            new moodle_url('/admin/settings.php', ['section' => 'local_gradedrive']),
            get_string('changeurl', 'local_gradedrive')
        );
    }
    $row = new html_table_row([$item->name, $state, $change]);
    $row->attributes['data-check'] = $key;
    $row->attributes['data-done'] = $item->done ? '1' : '0';
    $table->data[] = $row;
}
echo html_writer::table($table);

echo html_writer::tag('p', get_string('setupnotchanged', 'local_gradedrive'));

$service = setup::get_service();
if (setup::teachers_can_connect()) {
    echo $OUTPUT->notification(
        get_string('statusready', 'local_gradedrive', setup::count_connected_users()),
        'success',
        false
    );
} else if ($complete) {
    echo $OUTPUT->notification(get_string('statusregister', 'local_gradedrive'), 'warning', false);
} else {
    echo $OUTPUT->notification(get_string('statusnotready', 'local_gradedrive'), 'info', false);
}

echo html_writer::start_div('d-flex flex-wrap gap-2 mb-3');
echo $OUTPUT->single_button(
    new moodle_url($PAGE->url, ['action' => 'enable']),
    get_string('enable', 'local_gradedrive'),
    'post',
    ['type' => 'primary']
);
if ($service && !empty($service->enabled)) {
    $disable = new single_button(
        new moodle_url($PAGE->url, ['action' => 'disable']),
        get_string('disable', 'local_gradedrive'),
        'post'
    );
    $disable->add_confirm_action(get_string('disableconfirm', 'local_gradedrive'));
    echo $OUTPUT->render($disable);
}
echo html_writer::end_div();
echo html_writer::tag('p', get_string('disableexplain', 'local_gradedrive'), ['class' => 'text-muted']);

echo $OUTPUT->heading(get_string('clientcheck', 'local_gradedrive'), 3);
echo html_writer::tag('p', get_string('clientcheck_desc', 'local_gradedrive'));
$registered = client_check::registered_time();
if ($registration === 'done' && $registered) {
    echo $OUTPUT->notification(get_string('registerdone', 'local_gradedrive'), 'success', false);
} else if ($registration === 'failed') {
    echo $OUTPUT->notification(get_string('registerfailed', 'local_gradedrive'), 'error', false);
}
echo html_writer::tag(
    'p',
    $registered ? get_string('clientcheckon', 'local_gradedrive', userdate($registered))
        : get_string('clientcheckoff', 'local_gradedrive'),
    ['data-client-check' => $registered ? 'on' : 'off']
);
if ($complete) {
    echo $OUTPUT->single_button(
        new moodle_url($PAGE->url, ['action' => 'register']),
        get_string($registered ? 'registeragain' : 'register', 'local_gradedrive'),
        'post',
        $registered ? [] : ['type' => 'primary']
    );
}

echo $OUTPUT->footer();
