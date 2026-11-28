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
use invalid_parameter_exception;
use local_gradedrive\local\grading_form;
use moodle_exception;

/**
 * local_gradedrive_save_feedback: saves one student's grade, feedback comment and
 * feedback file on an Assignment, as the connected teacher.
 *
 * A narrow wrapper around the same code path as mod_assign_save_grade (which the
 * GradeDrive service no longer lists). Always the student's latest attempt
 * (attemptnumber -1), never adds an attempt (no reopening) and never applies the
 * grade to a whole group. Outcomes are not accepted.
 * Marking workflow states are limited to the ones GradeDrive sets; Moodle still
 * checks the teacher may set them (releasing needs mod/assign:releasegrades).
 *
 * From 0.5.0, an Assignment graded with a ready marking guide or rubric takes
 * the marks per criterion in advancedgrading (Moodle ignores the plain grade
 * then). Moodle checks none of it on this path and drops marks silently in
 * several cases, so this function checks first and refuses with a
 * moodle_exception instead (errorcodes advancedgradingrequired,
 * advancedgradingnotactive, gradingformchanged, invalidadvancedgrading,
 * gradelocked, workflowlocked, gradenotrecorded). Everything runs in one
 * transaction: a refused save changes nothing, feedback comment included.
 *
 * @package    local_gradedrive
 * @copyright  2026 Grade Drive Ltd
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class save_feedback extends external_api {
    /** @var string[] Marking workflow states GradeDrive may ask for ('' when the Assignment has no marking workflow). */
    public const WORKFLOW_STATES = ['', 'inreview', 'readyforreview', 'readyforrelease', 'released'];

    /** @var int[] Accepted feedback text formats: FORMAT_MOODLE, FORMAT_HTML, FORMAT_PLAIN, FORMAT_MARKDOWN. */
    public const TEXT_FORMATS = [0, 1, 2, 4];

    /** @var float Grades closer than this are the same (assign_grades.grade keeps 5 decimals). */
    private const SAME_GRADE = 0.000005;

    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'assignmentid' => new external_value(PARAM_INT, 'Assignment instance id'),
            'userid' => new external_value(PARAM_INT, 'The student to grade'),
            'grade' => new external_value(
                PARAM_FLOAT,
                'The grade, from 0 to the Assignment\'s maximum grade; ignored when advancedgrading is used'
            ),
            'feedbacktext' => new external_value(
                PARAM_RAW,
                'Feedback comment; empty leaves the existing comment as it is',
                VALUE_DEFAULT,
                ''
            ),
            'feedbackformat' => new external_value(PARAM_INT, 'Feedback comment format (1 = HTML)', VALUE_DEFAULT, 1),
            'feedbackfileitemid' => new external_value(
                PARAM_INT,
                'Draft itemid from webservice/upload.php with the feedback file(s); 0 leaves feedback files as they are',
                VALUE_DEFAULT,
                0
            ),
            'workflowstate' => new external_value(
                PARAM_ALPHA,
                'Marking workflow state: one of inreview, readyforreview, readyforrelease, released, or empty',
                VALUE_DEFAULT,
                ''
            ),
            'advancedgrading' => new external_single_structure(
                [
                'formmodified' => new external_value(
                    PARAM_INT,
                    'The timemodified of the grading form the marks were made against (local_gradedrive_get_grading_form)'
                ),
                'criteria' => new external_multiple_structure(new external_single_structure([
                    'criterionid' => new external_value(PARAM_INT, 'Criterion id'),
                    'score' => new external_value(
                        PARAM_FLOAT,
                        'Marking guide: the score, 0 to the criterion\'s maximum',
                        VALUE_OPTIONAL
                    ),
                    'levelid' => new external_value(PARAM_INT, 'Rubric: the chosen level of this criterion', VALUE_OPTIONAL),
                    'remark' => new external_value(
                        PARAM_RAW,
                        'Remark, plain text (Moodle shows it as typed); ignored by a rubric with remarks off',
                        VALUE_DEFAULT,
                        ''
                    ),
                ]), 'Exactly one entry per criterion of the form'),
                ],
                'Marks per criterion, required when the Assignment uses a ready marking guide or rubric (0.5.0+)',
                VALUE_OPTIONAL
            ),
        ]);
    }

    /**
     * Saves the grade and feedback.
     *
     * @param int $assignmentid
     * @param int $userid
     * @param float $grade
     * @param string $feedbacktext
     * @param int $feedbackformat
     * @param int $feedbackfileitemid
     * @param string $workflowstate
     * @param array|null $advancedgrading ['formmodified' => int, 'criteria' => [[criterionid, score?, levelid?, remark]]]
     * @return array
     */
    public static function execute(
        int $assignmentid,
        int $userid,
        float $grade,
        string $feedbacktext = '',
        int $feedbackformat = 1,
        int $feedbackfileitemid = 0,
        string $workflowstate = '',
        ?array $advancedgrading = null
    ): array {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/assign/locallib.php');

        $raw = [
            'assignmentid' => $assignmentid,
            'userid' => $userid,
            'grade' => $grade,
            'feedbacktext' => $feedbacktext,
            'feedbackformat' => $feedbackformat,
            'feedbackfileitemid' => $feedbackfileitemid,
            'workflowstate' => $workflowstate,
        ];
        if ($advancedgrading !== null) {
            $raw['advancedgrading'] = $advancedgrading;
        }
        $params = self::validate_parameters(self::execute_parameters(), $raw);

        $instance = $DB->get_record('assign', ['id' => $params['assignmentid']], 'id', MUST_EXIST);
        [$course, $cm] = get_course_and_cm_from_instance($instance, 'assign');
        $context = \context_module::instance($cm->id);
        self::validate_context($context);
        require_capability('mod/assign:grade', $context);

        $assign = new \assign($context, $cm, $course);

        if (!in_array($params['workflowstate'], self::WORKFLOW_STATES, true)) {
            throw new invalid_parameter_exception('workflowstate must be one of: ' . implode(', ', self::WORKFLOW_STATES));
        }
        if (!in_array((int) $params['feedbackformat'], self::TEXT_FORMATS, true)) {
            throw new invalid_parameter_exception('feedbackformat is not a known text format');
        }
        if ($params['feedbackfileitemid'] < 0) {
            throw new invalid_parameter_exception('feedbackfileitemid must be a draft itemid or 0');
        }
        // Points only: scales (negative grade) and "no grade" (0) are not supported.
        $maxgrade = (float) $assign->get_instance()->grade;
        if ($maxgrade <= 0) {
            throw new invalid_parameter_exception('This Assignment is not graded with points');
        }
        if (!is_finite($params['grade']) || $params['grade'] < 0 || $params['grade'] > $maxgrade) {
            throw new invalid_parameter_exception('grade must be between 0 and ' . $maxgrade);
        }
        // The student must be a participant of this Assignment (enrolled, and able to submit
        // or already submitted) and, with separate groups, in one of the teacher's groups.
        if (
            $params['userid'] <= 0 || !$assign->get_participant($params['userid'])
                || !groups_user_groups_visible($course, $params['userid'], $cm)
        ) {
            throw new invalid_parameter_exception('userid is not a participant of this Assignment');
        }

        // From here on everything is undone if a check refuses the save.
        $transaction = $DB->start_delegated_transaction();
        try {
            $result = self::save($assign, $params);
            $transaction->allow_commit();
        } catch (\Throwable $e) {
            $transaction->rollback($e);
        }
        return $result;
    }

    /**
     * Checks the grading method, the marks and the locks, then saves.
     *
     * @param \assign $assign
     * @param array $params Validated parameters.
     * @return array The return structure.
     */
    protected static function save(\assign $assign, array $params): array {
        global $USER;

        $context = $assign->get_context();
        ['method' => $method, 'controller' => $controller] = grading_form::active($context);
        $criteria = $params['advancedgrading']['criteria'] ?? [];
        $advanced = $method !== 'simple';

        $advancedgrading = null;
        if ($advanced) {
            if (!$criteria) {
                throw new moodle_exception(
                    'advancedgradingrequired',
                    'local_gradedrive',
                    '',
                    grading_form::method_name($method)
                );
            }
            if (!$controller || !in_array($method, grading_form::SUPPORTED, true)) {
                self::refuse_marks($method, get_string('invalid_methodunsupported', 'local_gradedrive'));
            }
            $definition = $controller->get_definition();
            if ((int) $params['advancedgrading']['formmodified'] !== (int) $definition->timemodified) {
                throw new moodle_exception('gradingformchanged', 'local_gradedrive', '', grading_form::method_name($method));
            }
            $advancedgrading = self::advanced_grading_data(
                $controller,
                $method,
                $criteria,
                (float) $assign->get_instance()->grade
            );
        } else if ($criteria) {
            throw new moodle_exception('advancedgradingnotactive', 'local_gradedrive');
        }

        // Moodle keeps the stored value, without an error, when the gradebook grade is locked or
        // overridden (any grading method), and when the marking workflow state locks the marks.
        $userid = $params['userid'];
        if ($assign->grading_disabled($userid, false)) {
            throw new moodle_exception('gradelocked', 'local_gradedrive');
        }
        if ($lockedstate = self::workflow_lock($assign, $userid)) {
            $current = $assign->get_user_grade($userid, false);
            $unchanged = !$advanced && $current && $current->grade !== null
                && abs((float) $current->grade - $params['grade']) < self::SAME_GRADE;
            // A plain grade equal to the stored one loses nothing (the comment and state still save).
            if (!$unchanged) {
                throw new moodle_exception('workflowlocked', 'local_gradedrive', '', $lockedstate);
            }
        }

        $data = new \stdClass();
        $data->grade = $params['grade'];
        if ($advancedgrading !== null) {
            $data->advancedgrading = $advancedgrading;
        }
        $data->attemptnumber = -1;
        $data->addattempt = 0;
        $data->applytoall = 0;
        $data->workflowstate = $params['workflowstate'];
        if ($params['feedbacktext'] !== '') {
            $data->assignfeedbackcomments_editor = [
                'text' => $params['feedbacktext'],
                'format' => $params['feedbackformat'],
            ];
        } else if ($existing = self::existing_comment($assign, $params['userid'])) {
            // The comments plugin treats a missing comment as "changed to nothing" (and
            // fails to save it), so hand it back the stored comment to leave it as it is.
            $data->assignfeedbackcomments_editor = $existing;
        }
        if ($params['feedbackfileitemid'] > 0) {
            // Draft areas belong to the calling user, so only their own uploads can be used.
            $data->files_filemanager = $params['feedbackfileitemid'];
        }

        $assign->save_grade($params['userid'], $data);

        $flags = $assign->get_user_flags($params['userid'], false);
        $saved = $assign->get_user_grade($params['userid'], false);
        $recorded = ($saved && $saved->grade !== null && (float) $saved->grade >= 0) ? (float) $saved->grade : -1.0;
        $instancemodified = 0;
        if ($advanced) {
            $gradinginstance = $saved ? $controller->get_current_instance($USER->id, $saved->id) : null;
            if ($recorded < 0 || !$gradinginstance) {
                throw new moodle_exception('gradenotrecorded', 'local_gradedrive', '', grading_form::method_name($method));
            }
            $instancemodified = (int) $gradinginstance->get_data('timemodified');
        }
        return [
            'saved' => true,
            'workflowstate' => (string) ($flags->workflowstate ?? ''),
            'grade' => $recorded,
            'instancetimemodified' => $instancemodified,
        ];
    }

    /**
     * Checks the marks against the form and builds what mod_assign hands the form
     * ($data->advancedgrading), so nothing Moodle would drop or mis-grade gets through.
     *
     * @param \gradingform_controller $controller The active, ready guide or rubric.
     * @param string $method 'guide' or 'rubric'
     * @param array $criteria The advancedgrading criteria sent.
     * @param float $grademax The Assignment's maximum grade.
     * @return array ['criteria' => [criterionid => ['criterionid', 'score'|'levelid', 'remark', 'remarkformat']]]
     */
    protected static function advanced_grading_data(
        \gradingform_controller $controller,
        string $method,
        array $criteria,
        float $grademax
    ): array {
        $context = $controller->get_context();
        $formcriteria = grading_form::criteria($controller);
        $label = fn(int $id) => grading_form::criterion_label($method, $formcriteria[$id], $context);
        $remarks = $method === 'guide' || !empty($controller->get_options()['enableremarks']);

        $filled = [];
        $total = 0.0;
        foreach ($criteria as $entry) {
            $id = (int) $entry['criterionid'];
            if (!isset($formcriteria[$id])) {
                self::refuse_marks($method, get_string('invalid_criterionunknown', 'local_gradedrive', $id));
            }
            if (isset($filled[$id])) {
                self::refuse_marks($method, get_string('invalid_criterionduplicate', 'local_gradedrive', $label($id)));
            }
            $filling = ['criterionid' => $id];
            if ($method === 'guide') {
                if (!isset($entry['score']) || !is_finite((float) $entry['score'])) {
                    self::refuse_marks($method, get_string('invalid_scoremissing', 'local_gradedrive', $label($id)));
                }
                $score = (float) $entry['score'];
                $max = (float) $formcriteria[$id]['maxscore'];
                if ($score < 0 || $score > $max) {
                    self::refuse_marks($method, get_string('invalid_scorerange', 'local_gradedrive', (object) [
                        'criterion' => $label($id),
                        'score' => format_float($score, -1),
                        'max' => format_float($max, -1),
                    ]));
                }
                $filling['score'] = $score;
                $total += $score;
            } else {
                $levelid = (int) ($entry['levelid'] ?? 0);
                if ($levelid <= 0) {
                    self::refuse_marks($method, get_string('invalid_levelmissing', 'local_gradedrive', $label($id)));
                }
                if (!isset($formcriteria[$id]['levels'][$levelid])) {
                    self::refuse_marks($method, get_string('invalid_levelunknown', 'local_gradedrive', $label($id)));
                }
                $filling['levelid'] = $levelid;
                $total += (float) $formcriteria[$id]['levels'][$levelid]['score'];
            }
            if ($remarks) {
                // Plain text: the guide and rubric show remarks escaped, exactly as typed.
                $filling['remark'] = (string) $entry['remark'];
                $filling['remarkformat'] = FORMAT_HTML;
            }
            $filled[$id] = $filling;
        }
        foreach ($formcriteria as $id => $criterion) {
            if (!isset($filled[$id])) {
                self::refuse_marks($method, get_string('invalid_criterionmissing', 'local_gradedrive', $label((int) $id)));
            }
        }
        $expected = grading_form::expected_grade($controller, $total, $grademax);
        if ($expected > $grademax + self::SAME_GRADE) {
            self::refuse_marks($method, get_string('invalid_totaltoohigh', 'local_gradedrive', (object) [
                'grade' => format_float($expected, 2),
                'max' => format_float($grademax, -1),
            ]));
        }
        return ['criteria' => $filled];
    }

    /**
     * The marking workflow state that stops Moodle saving marks for this student, if any.
     *
     * Moodle 5.x keeps the marks when the stored state is "Ready for release" or
     * "Released" (assign::grading_locked); every supported version keeps them
     * when the stored state is one the caller may not set (assign::grading_disabled).
     *
     * @param \assign $assign
     * @param int $userid
     * @return string|null The state's name as Moodle shows it, or null when not locked.
     */
    protected static function workflow_lock(\assign $assign, int $userid): ?string {
        if (!$assign->get_instance()->markingworkflow) {
            return null;
        }
        $locked = $assign->grading_disabled($userid, true)
            || (method_exists($assign, 'grading_locked') && $assign->grading_locked($userid));
        if (!$locked) {
            return null;
        }
        $state = (string) ($assign->get_user_flags($userid, false)->workflowstate ?? '');
        $key = 'markingworkflowstate' . $state;
        return ($state !== '' && get_string_manager()->string_exists($key, 'assign')) ? get_string($key, 'assign') : $state;
    }

    /**
     * Refuses marks that don't fit the form.
     *
     * @param string $method
     * @param string $detail What is wrong, naming the criterion.
     * @throws moodle_exception invalidadvancedgrading
     */
    protected static function refuse_marks(string $method, string $detail): void {
        throw new moodle_exception('invalidadvancedgrading', 'local_gradedrive', '', (object) [
            'method' => grading_form::method_name($method),
            'detail' => $detail,
        ]);
    }

    /**
     * The student's stored feedback comment as editor data, when the comments
     * feedback plugin is on for this Assignment.
     *
     * @param \assign $assign
     * @param int $userid
     * @return array|null ['text' => string, 'format' => int], or null when the plugin is off
     */
    protected static function existing_comment(\assign $assign, int $userid): ?array {
        global $USER;
        $plugin = $assign->get_feedback_plugin_by_type('comments');
        if (!$plugin || !$plugin->is_enabled() || !$plugin->is_visible()) {
            return null;
        }
        $comment = null;
        $grade = $assign->get_user_grade($userid, false, -1);
        if ($grade) {
            // Newer Moodle versions can keep one comment per marker; the plugin compares against the caller's.
            if (method_exists($assign, 'is_marking') && $assign->is_marking()) {
                $mark = $assign->get_mark((int) $grade->id, (int) $USER->id);
                $comment = $mark ? $plugin->get_feedback_comments($grade->id, (int) $mark->id) : null;
            } else {
                $comment = $plugin->get_feedback_comments($grade->id);
            }
        }
        return [
            'text' => (string) ($comment->commenttext ?? ''),
            'format' => (int) ($comment->commentformat ?? FORMAT_HTML),
        ];
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'saved' => new external_value(PARAM_BOOL, 'Always true; failures raise an exception'),
            'workflowstate' => new external_value(
                PARAM_ALPHA,
                'The stored marking workflow state after saving (Moodle ignores a state the teacher may not set)'
            ),
            'grade' => new external_value(
                PARAM_FLOAT,
                'The grade Moodle recorded (with advanced grading, worked out from the marks), -1 for none (0.5.0+)'
            ),
            'instancetimemodified' => new external_value(
                PARAM_INT,
                'When the marking guide or rubric filling was saved, 0 for simple grading (0.5.0+)'
            ),
        ]);
    }
}
