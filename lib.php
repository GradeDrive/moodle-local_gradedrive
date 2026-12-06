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
 * Callbacks: "GradeDrive" in courses and "Mark with GradeDrive" in Assignments,
 * a mark scheme field in Assignment settings, and serving that mark scheme.
 *
 * Uses the lib.php callbacks, which Moodle 4.5 and 5.x both call. The links
 * land in the course and activity "More" menus.
 *
 * @package    local_gradedrive
 * @copyright  2026 Grade Drive Ltd
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Whether the links should show at all: GradeDrive URL set and the service enabled.
 *
 * @return bool
 */
function local_gradedrive_links_enabled(): bool {
    static $enabled = null;
    if ($enabled === null) {
        $service = \local_gradedrive\setup::get_service();
        $enabled = \local_gradedrive\setup::get_gradedrive_url() !== '' && $service && !empty($service->enabled);
    }
    return $enabled;
}

/**
 * Builds a link to GradeDrive's Moodle entry point.
 *
 * @param array $params course, and for an Assignment also assign and cmid
 * @return moodle_url
 */
function local_gradedrive_open_url(array $params): moodle_url {
    global $CFG;
    return new moodle_url(
        \local_gradedrive\setup::get_gradedrive_url() . '/integrations/moodle/open',
        ['site' => $CFG->wwwroot] + $params
    );
}

/**
 * Where a GradeDrive link in Moodle points: launch.php, which signs a
 * connected teacher in to GradeDrive, or GradeDrive's plain Moodle link when
 * launch sign-in is switched off on this site.
 *
 * @param array $params course, and for an Assignment also assign and cmid
 * @return moodle_url
 */
function local_gradedrive_link_url(array $params): moodle_url {
    if (!\local_gradedrive\launch::is_enabled()) {
        return local_gradedrive_open_url($params);
    }
    return new moodle_url('/local/gradedrive/launch.php', $params + ['sesskey' => sesskey()]);
}

/**
 * Adds "GradeDrive" to the course navigation for users who can connect.
 *
 * @param navigation_node $parentnode
 * @param stdClass $course
 * @param context_course $context
 */
function local_gradedrive_extend_navigation_course(navigation_node $parentnode, stdClass $course, context_course $context): void {
    if (!local_gradedrive_links_enabled() || !has_capability('local/gradedrive:connect', $context)) {
        return;
    }
    $parentnode->add(
        get_string('courselink', 'local_gradedrive'),
        local_gradedrive_link_url(['course' => $course->id]),
        navigation_node::TYPE_CUSTOM,
        null,
        'local_gradedrive_course',
        new pix_icon('i/externallink', '')
    );
}

/**
 * Adds "Mark with GradeDrive" to Assignment activity navigation for users who can connect.
 *
 * @param settings_navigation $settingsnav
 * @param context $context
 */
function local_gradedrive_extend_settings_navigation(settings_navigation $settingsnav, context $context): void {
    if ($context->contextlevel != CONTEXT_MODULE) {
        return;
    }
    $cm = $settingsnav->get_page()->cm;
    if (!$cm || $cm->modname !== 'assign') {
        return;
    }
    if (!local_gradedrive_links_enabled() || !has_capability('local/gradedrive:connect', $context)) {
        return;
    }
    $modulenode = $settingsnav->find('modulesettings', navigation_node::TYPE_SETTING);
    if (!$modulenode) {
        return;
    }
    $modulenode->add(
        get_string('assignlink', 'local_gradedrive'),
        local_gradedrive_link_url(['course' => $cm->course, 'assign' => $cm->instance, 'cmid' => $cm->id]),
        navigation_node::TYPE_SETTING,
        null,
        'local_gradedrive_assign',
        new pix_icon('i/externallink', '')
    );
}

/**
 * File options for an Assignment's GradeDrive mark scheme: one PDF.
 *
 * @return array
 */
function local_gradedrive_markscheme_options(): array {
    return ['subdirs' => 0, 'maxfiles' => 1, 'accepted_types' => ['.pdf'], 'maxbytes' => 0];
}

/**
 * Adds a "GradeDrive" section with a mark scheme file to Assignment settings.
 *
 * The file lives in this plugin's own file area on the Assignment, so students
 * never see it, and GradeDrive picks it without guessing.
 *
 * @param moodleform_mod $formwrapper
 * @param MoodleQuickForm $mform
 */
function local_gradedrive_coursemodule_standard_elements(moodleform_mod $formwrapper, MoodleQuickForm $mform): void {
    if (
        !$formwrapper instanceof mod_assign_mod_form || !local_gradedrive_links_enabled()
            || !has_capability('local/gradedrive:connect', $formwrapper->get_context())
    ) {
        return;
    }
    $mform->addElement('header', 'local_gradedrive_header', get_string('pluginname', 'local_gradedrive'));
    $mform->addElement(
        'filemanager',
        'local_gradedrive_markscheme',
        get_string('markscheme', 'local_gradedrive'),
        null,
        local_gradedrive_markscheme_options()
    );
    $mform->addHelpButton('local_gradedrive_markscheme', 'markscheme', 'local_gradedrive');

    $cm = $formwrapper->get_coursemodule();
    $draftitemid = file_get_submitted_draft_itemid('local_gradedrive_markscheme');
    file_prepare_draft_area(
        $draftitemid,
        $cm ? context_module::instance($cm->id)->id : null,
        'local_gradedrive',
        'markscheme',
        0,
        local_gradedrive_markscheme_options()
    );
    $mform->setDefault('local_gradedrive_markscheme', $draftitemid);
}

/**
 * Whether a stored file is a PDF: PDF MIME type and PDF content.
 *
 * @param stored_file $file
 * @return bool
 */
function local_gradedrive_is_pdf(stored_file $file): bool {
    if ($file->is_directory() || $file->get_mimetype() !== 'application/pdf') {
        return false;
    }
    $handle = $file->get_content_file_handle();
    $head = $handle ? fread($handle, 5) : '';
    if ($handle) {
        fclose($handle);
    }
    return $head === '%PDF-';
}

/**
 * Rejects a mark scheme that is not a PDF when Assignment settings are saved.
 *
 * @param moodleform_mod $formwrapper
 * @param array|stdClass $data submitted form data
 * @return array errors keyed by element name
 */
function local_gradedrive_coursemodule_validation(moodleform_mod $formwrapper, $data): array {
    global $USER;
    $data = (array) $data;
    if (!$formwrapper instanceof mod_assign_mod_form || empty($data['local_gradedrive_markscheme'])) {
        return [];
    }
    $files = get_file_storage()->get_area_files(
        context_user::instance($USER->id)->id,
        'user',
        'draft',
        (int) $data['local_gradedrive_markscheme'],
        'id',
        false
    );
    foreach ($files as $file) {
        if (!local_gradedrive_is_pdf($file)) {
            return ['local_gradedrive_markscheme' => get_string('markscheme_notpdf', 'local_gradedrive')];
        }
    }
    return [];
}

/**
 * Saves the mark scheme from Assignment settings, keeping PDFs only.
 *
 * @param stdClass $data
 * @param stdClass $course
 * @return stdClass
 */
function local_gradedrive_coursemodule_edit_post_actions(stdClass $data, stdClass $course): stdClass {
    if (($data->modulename ?? '') !== 'assign' || !isset($data->local_gradedrive_markscheme)) {
        return $data;
    }
    $contextid = context_module::instance($data->coursemodule)->id;
    file_save_draft_area_files(
        $data->local_gradedrive_markscheme,
        $contextid,
        'local_gradedrive',
        'markscheme',
        0,
        local_gradedrive_markscheme_options()
    );
    // Validation already rejects non-PDFs; this also covers saves that skip the form.
    foreach (get_file_storage()->get_area_files($contextid, 'local_gradedrive', 'markscheme', 0, 'id', false) as $file) {
        if (!local_gradedrive_is_pdf($file)) {
            $file->delete();
        }
    }
    return $data;
}

/**
 * Serves an Assignment's mark scheme to people who can grade it (teachers in
 * Moodle, and GradeDrive through a teacher's token). Always as a download, so a
 * file is never rendered in the browser on the Moodle site's origin.
 *
 * @param stdClass $course
 * @param stdClass|cm_info|null $cm
 * @param context $context
 * @param string $filearea
 * @param array $args
 * @param bool $forcedownload
 * @param array $options
 * @return bool false if the file was not found
 */
function local_gradedrive_pluginfile(
    $course,
    $cm,
    $context,
    string $filearea,
    array $args,
    bool $forcedownload,
    array $options = []
): bool {
    if ($context->contextlevel != CONTEXT_MODULE || $filearea !== 'markscheme') {
        return false;
    }
    require_login($course, false, $cm);
    require_capability('mod/assign:grade', $context);

    $itemid = (int) array_shift($args);
    $filename = array_pop($args);
    $filepath = $args ? '/' . implode('/', $args) . '/' : '/';
    $file = get_file_storage()->get_file($context->id, 'local_gradedrive', 'markscheme', $itemid, $filepath, $filename);
    if (!$file || $file->is_directory()) {
        return false;
    }
    send_stored_file($file, 0, 0, true, $options);
}
