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
 * External functions and the GradeDrive service.
 *
 * @package    local_gradedrive
 * @copyright  2026 Grade Drive Ltd
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'local_gradedrive_get_plugin_info' => [
        'classname' => 'local_gradedrive\external\get_plugin_info',
        'description' => 'Returns the GradeDrive plugin version, whether the site setup is complete, and who the token belongs to.',
        'type' => 'read',
        'ajax' => false,
        'loginrequired' => true,
    ],
    'local_gradedrive_get_mark_schemes' => [
        'classname' => 'local_gradedrive\external\get_mark_schemes',
        'description' => 'Returns the mark schemes set in GradeDrive settings on the assignments in a course '
            . 'that the user can grade.',
        'type' => 'read',
        'ajax' => false,
        'loginrequired' => true,
    ],
    'local_gradedrive_get_courses' => [
        'classname' => 'local_gradedrive\external\get_courses',
        'description' => 'Returns the courses the user can grade assignments in, with how many assignments each has.',
        'type' => 'read',
        'ajax' => false,
        'loginrequired' => true,
    ],
    'local_gradedrive_get_assignments' => [
        'classname' => 'local_gradedrive\external\get_assignments',
        'description' => 'Returns the assignments in courses the user can grade in, with only the settings GradeDrive '
            . 'reads and how many students have handed in.',
        'type' => 'read',
        'ajax' => false,
        'loginrequired' => true,
    ],
    'local_gradedrive_get_course_files' => [
        'classname' => 'local_gradedrive\external\get_course_files',
        'description' => 'Returns the PDF files in a course\'s resources, folders and other activities that the user can open.',
        'type' => 'read',
        'ajax' => false,
        'loginrequired' => true,
    ],
    'local_gradedrive_get_grading_form' => [
        'classname' => 'local_gradedrive\external\get_grading_form',
        'description' => 'Returns the marking guide or rubric an assignment the user can grade is graded with, as plain text.',
        'type' => 'read',
        'ajax' => false,
        'loginrequired' => true,
        'capabilities' => 'mod/assign:grade',
    ],
    'local_gradedrive_get_grading_fillings' => [
        'classname' => 'local_gradedrive\external\get_grading_fillings',
        'description' => 'Returns the marking guide or rubric marks saved for some students on an assignment the user can grade.',
        'type' => 'read',
        'ajax' => false,
        'loginrequired' => true,
        'capabilities' => 'mod/assign:grade',
    ],
    'local_gradedrive_save_feedback' => [
        'classname' => 'local_gradedrive\external\save_feedback',
        'description' => 'Saves one student\'s grade (or marking guide or rubric marks), feedback comment and feedback file '
            . 'on an assignment the user can grade.',
        'type' => 'write',
        'ajax' => false,
        'loginrequired' => true,
        'capabilities' => 'mod/assign:grade',
    ],
    'local_gradedrive_revoke_token' => [
        'classname' => 'local_gradedrive\external\revoke_token',
        'description' => 'Disconnects the calling user from GradeDrive: deletes their GradeDrive token and connection role.',
        'type' => 'write',
        'ajax' => false,
        'loginrequired' => true,
    ],
];

$services = [
    'GradeDrive' => [
        'shortname' => 'local_gradedrive',
        // Installed disabled; the setup page (/local/gradedrive/setup.php) turns it on.
        'enabled' => 0,
        'restrictedusers' => 0,
        'downloadfiles' => 1,
        'uploadfiles' => 1,
        'functions' => [
            // Deliberately not core_webservice_get_site_info: it creates a permanent
            // core_files user key that outlives the token. local_gradedrive_get_plugin_info
            // returns what GradeDrive needs from it.
            // Deliberately not mod_assign_save_grade: local_gradedrive_save_feedback
            // wraps it with a fixed attempt, no reopening and no group-wide apply.
            // core_course_get_contents and mod_assign_get_assignments stay for
            // GradeDrive versions that don't know the 0.4.1 functions
            // (local_gradedrive_get_courses, _get_assignments, _get_course_files),
            // which send the same lists without descriptions and other content.
            // Deliberately not core_grading_get_definitions or
            // core_grading_get_gradingform_instances: they hide forms from, or
            // refuse, non-editing teachers. The 0.5.0 functions
            // local_gradedrive_get_grading_form and _get_grading_fillings read
            // the same through the grading manager with mod/assign:grade.
            'core_course_get_contents',
            'mod_assign_get_assignments',
            'mod_assign_list_participants',
            'mod_assign_get_submissions',
            'mod_assign_get_grades',
            'mod_assign_get_submission_status',
            'local_gradedrive_get_plugin_info',
            'local_gradedrive_get_mark_schemes',
            'local_gradedrive_get_courses',
            'local_gradedrive_get_assignments',
            'local_gradedrive_get_course_files',
            'local_gradedrive_get_grading_form',
            'local_gradedrive_get_grading_fillings',
            'local_gradedrive_save_feedback',
            'local_gradedrive_revoke_token',
        ],
    ],
];
