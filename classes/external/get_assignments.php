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

namespace local_gradedrive\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use local_gradedrive\local\course_catalog;
use local_gradedrive\local\grading_form;

/**
 * local_gradedrive_get_assignments: the Assignments in some courses, with only
 * the settings GradeDrive reads and each Assignment's hand-in count (0.4.1+).
 *
 * The same courses and Assignments as mod_assign_get_assignments with
 * capabilities = [mod/assign:grade], but without descriptions, activity
 * instructions or plugin settings, which on a content-heavy course are most
 * of that answer. Courses the caller isn't enrolled in or can't grade in are
 * left out, as there. `submittedcount` is what mod_assign_get_submissions
 * would list with status "submitted", counted in Moodle. From 0.5.0,
 * `gradingmethod` and `gradingformmodified` say how Moodle grades it (see
 * local_gradedrive_get_grading_form).
 *
 * @package    local_gradedrive
 * @copyright  2026 Grade Drive Ltd
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_assignments extends external_api {
    /**
     * The courses to look in.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseids' => new external_multiple_structure(new external_value(PARAM_INT, 'Course id'), 'Course ids'),
        ]);
    }

    /**
     * Returns the courses (of those asked for) the caller can grade in, each with its Assignments.
     *
     * @param int[] $courseids
     * @return array
     */
    public static function execute(array $courseids): array {
        global $CFG, $USER;
        require_once($CFG->dirroot . '/mod/assign/locallib.php');

        ['courseids' => $courseids] = self::validate_parameters(self::execute_parameters(), ['courseids' => $courseids]);
        if (!$courseids) {
            return ['courses' => []];
        }

        $courses = [];
        foreach (course_catalog::gradable_courses($courseids) as ['course' => $course, 'context' => $coursecontext]) {
            $fullcourse = get_course($course->id);
            $assigns = [];
            $assignments = [];
            foreach (course_catalog::visible_assignments($course) as $cm) {
                $context = \context_module::instance($cm->id);
                $assign = new \assign($context, $cm, $fullcourse);
                // Dates as this user sees them, like mod_assign_get_assignments.
                $assign->update_effective_access($USER->id);
                $instance = $assign->get_instance();

                $assignment = [
                    'id' => (int) $instance->id,
                    'cmid' => (int) $cm->id,
                    'course' => (int) $course->id,
                    'name' => \core_external\util::format_string($cm->name, $context),
                    'duedate' => (int) $instance->duedate,
                    'cutoffdate' => (int) $instance->cutoffdate,
                    'grade' => (int) $instance->grade,
                    'markingworkflow' => (int) $instance->markingworkflow,
                    'teamsubmission' => (int) $instance->teamsubmission,
                    'blindmarking' => (int) $instance->blindmarking,
                    'revealidentities' => (int) $instance->revealidentities,
                    'filesubmissions' => self::plugin_on($assign->get_submission_plugin_by_type('file')),
                    'feedbackcomments' => self::plugin_on($assign->get_feedback_plugin_by_type('comments')),
                    'feedbackfiles' => self::plugin_on($assign->get_feedback_plugin_by_type('file')),
                    'introattachments' => [],
                    'submittedcount' => 0,
                    'gradingmethod' => 'simple',
                    'gradingformmodified' => 0,
                    'contextid' => (int) $context->id,
                ];
                // Who sees visibility and description files: the same rules as mod_assign_get_assignments.
                if (has_capability('moodle/course:manageactivities', $context)) {
                    $assignment['visible'] = (bool) $cm->visible;
                }
                if ($assign->show_intro() && $assign->should_provide_intro_attachments($USER->id)) {
                    foreach (
                        \core_external\util::get_area_files(
                            $context->id,
                            'mod_assign',
                            ASSIGN_INTROATTACHMENT_FILEAREA,
                            0
                        ) as $file
                    ) {
                        $assignment['introattachments'][] = [
                            'filename' => $file['filename'],
                            'filepath' => $file['filepath'],
                            'filesize' => (int) $file['filesize'],
                            'fileurl' => $file['fileurl'],
                            'mimetype' => (string) $file['mimetype'],
                            'timemodified' => (int) $file['timemodified'],
                        ];
                    }
                }
                $assigns[] = $assign;
                $assignments[] = $assignment;
            }

            $counts = course_catalog::submitted_counts($coursecontext, $assigns);
            $methods = grading_form::methods_by_context(array_column($assignments, 'contextid'));
            foreach ($assignments as &$assignment) {
                $assignment['submittedcount'] = $counts[$assignment['id']] ?? 0;
                if (isset($methods[$assignment['contextid']])) {
                    $assignment['gradingmethod'] = $methods[$assignment['contextid']]['method'];
                    $assignment['gradingformmodified'] = $methods[$assignment['contextid']]['modified'];
                }
                unset($assignment['contextid']);
            }
            unset($assignment);

            $courses[] = [
                'id' => (int) $course->id,
                'fullname' => \core_external\util::format_string($course->fullname, $coursecontext),
                'shortname' => \core_external\util::format_string($course->shortname, $coursecontext),
                'assignments' => $assignments,
            ];
        }
        return ['courses' => $courses];
    }

    /**
     * Whether an Assignment plugin is on, as mod_assign_get_assignments reports it
     * (its settings, including enabled=1, are only listed when it is enabled and visible).
     *
     * @param \assign_plugin|null $plugin
     * @return bool
     */
    private static function plugin_on($plugin): bool {
        return $plugin && $plugin->is_enabled() && $plugin->is_visible();
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'courses' => new external_multiple_structure(new external_single_structure([
                'id' => new external_value(PARAM_INT, 'Course id'),
                'fullname' => new external_value(PARAM_RAW, 'Course full name, formatted'),
                'shortname' => new external_value(PARAM_RAW, 'Course short name, formatted'),
                'assignments' => new external_multiple_structure(new external_single_structure([
                    'id' => new external_value(PARAM_INT, 'Assignment instance id'),
                    'cmid' => new external_value(PARAM_INT, 'Course module id'),
                    'course' => new external_value(PARAM_INT, 'Course id'),
                    'name' => new external_value(PARAM_RAW, 'Assignment name, formatted'),
                    'duedate' => new external_value(PARAM_INT, 'Due date for this user, 0 for none'),
                    'cutoffdate' => new external_value(PARAM_INT, 'Cut-off date for this user, 0 for none'),
                    'grade' => new external_value(PARAM_INT, 'Maximum points, negative for a scale, 0 for no grade'),
                    'markingworkflow' => new external_value(PARAM_INT, 'Marking workflow on'),
                    'teamsubmission' => new external_value(PARAM_INT, 'Group submissions on'),
                    'blindmarking' => new external_value(PARAM_INT, 'Anonymous submissions on'),
                    'revealidentities' => new external_value(PARAM_INT, 'Student identities revealed'),
                    'visible' => new external_value(
                        PARAM_BOOL,
                        'Shown to students; only for users who can manage activities',
                        VALUE_OPTIONAL
                    ),
                    'filesubmissions' => new external_value(PARAM_BOOL, 'File submissions on'),
                    'feedbackcomments' => new external_value(PARAM_BOOL, 'Feedback comments on'),
                    'feedbackfiles' => new external_value(PARAM_BOOL, 'Feedback files on'),
                    'introattachments' => new external_multiple_structure(new external_single_structure([
                        'filename' => new external_value(PARAM_FILE, 'File name'),
                        'filepath' => new external_value(PARAM_PATH, 'File path'),
                        'filesize' => new external_value(PARAM_INT, 'Size in bytes'),
                        'fileurl' => new external_value(PARAM_URL, 'Download URL; send the token to fetch it'),
                        'mimetype' => new external_value(PARAM_RAW, 'MIME type'),
                        'timemodified' => new external_value(PARAM_INT, 'When the file was last changed'),
                    ]), 'Files attached to the description, when this user may see them'),
                    'submittedcount' => new external_value(
                        PARAM_INT,
                        'Latest attempts with status submitted that the user may see'
                    ),
                    'gradingmethod' => new external_value(
                        PARAM_ALPHANUMEXT,
                        'How Moodle grades it: simple, guide, rubric or another grading method\'s name; simple when '
                        . 'the method\'s form is not ready (0.5.0+)'
                    ),
                    'gradingformmodified' => new external_value(
                        PARAM_INT,
                        'When the marking guide or rubric was last changed, 0 for simple grading (0.5.0+)'
                    ),
                ])),
            ])),
        ]);
    }
}
