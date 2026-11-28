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
use local_gradedrive\local\grading_form;

/**
 * local_gradedrive_get_grading_fillings: what is filled in on the marking guide
 * or rubric for some students (0.5.0+), so GradeDrive can tell when a teacher
 * changed the marks in Moodle after a send.
 *
 * One entry per asked-for student whose latest attempt has a grade with a
 * current (active or needs-update) grading instance; other students, students
 * who aren't participants the caller can see, and every student of an
 * Assignment graded simply, are left out. Read through the grading manager,
 * so mod/assign:grade is enough (core_grading_get_gradingform_instances needs
 * moodle/grade:managegradingforms).
 *
 * @package    local_gradedrive
 * @copyright  2026 Grade Drive Ltd
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_grading_fillings extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'assignmentid' => new external_value(PARAM_INT, 'Assignment instance id'),
            'userids' => new external_multiple_structure(
                new external_value(PARAM_INT, 'Student user id'),
                'The students to read'
            ),
        ]);
    }

    /**
     * Returns the students' fillings.
     *
     * @param int $assignmentid
     * @param int[] $userids
     * @return array
     */
    public static function execute(int $assignmentid, array $userids): array {
        global $CFG, $DB, $USER;
        require_once($CFG->dirroot . '/mod/assign/locallib.php');

        $params = self::validate_parameters(
            self::execute_parameters(),
            ['assignmentid' => $assignmentid, 'userids' => $userids]
        );
        $instance = $DB->get_record('assign', ['id' => $params['assignmentid']], 'id', MUST_EXIST);
        [$course, $cm] = get_course_and_cm_from_instance($instance, 'assign');
        $context = \context_module::instance($cm->id);
        self::validate_context($context);
        require_capability('mod/assign:grade', $context);

        ['method' => $method, 'controller' => $controller] = grading_form::active($context);
        if (!$controller) {
            return ['fillings' => []];
        }
        $assign = new \assign($context, $cm, $course);
        $criteria = grading_form::criteria($controller);

        $fillings = [];
        foreach (array_unique(array_map('intval', $params['userids'])) as $userid) {
            // The same students save_feedback accepts: participants, in the caller's groups.
            if ($userid <= 0 || !$assign->get_participant($userid) || !groups_user_groups_visible($course, $userid, $cm)) {
                continue;
            }
            $grade = $assign->get_user_grade($userid, false);
            if (!$grade) {
                continue;
            }
            $gradinginstance = $controller->get_current_instance($USER->id, $grade->id);
            if (!$gradinginstance) {
                continue;
            }
            $filled = [];
            if ($method === 'guide') {
                foreach ($gradinginstance->get_guide_filling()['criteria'] ?? [] as $criterionid => $filling) {
                    $filled[] = [
                        'criterionid' => (int) $criterionid,
                        'score' => (float) $filling['score'],
                        'levelid' => 0,
                        'remark' => (string) ($filling['remark'] ?? ''),
                    ];
                }
            } else if ($method === 'rubric') {
                foreach ($gradinginstance->get_rubric_filling()['criteria'] ?? [] as $criterionid => $filling) {
                    $levelid = (int) $filling['levelid'];
                    $filled[] = [
                        'criterionid' => (int) $criterionid,
                        'score' => (float) ($criteria[$criterionid]['levels'][$levelid]['score'] ?? 0),
                        'levelid' => $levelid,
                        'remark' => (string) ($filling['remark'] ?? ''),
                    ];
                }
            }
            $fillings[] = [
                'userid' => $userid,
                'grade' => ($grade->grade === null || (float) $grade->grade < 0) ? -1.0 : (float) $grade->grade,
                'instanceid' => (int) $gradinginstance->get_id(),
                'instancetimemodified' => (int) $gradinginstance->get_data('timemodified'),
                'instancestatus' => (int) $gradinginstance->get_status(),
                'raterid' => (int) $gradinginstance->get_data('raterid'),
                'criteria' => $filled,
            ];
        }
        return ['fillings' => $fillings];
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'fillings' => new external_multiple_structure(new external_single_structure([
                'userid' => new external_value(PARAM_INT, 'Student user id'),
                'grade' => new external_value(PARAM_FLOAT, 'The grade Moodle recorded, -1 when not graded'),
                'instanceid' => new external_value(PARAM_INT, 'Grading instance id'),
                'instancetimemodified' => new external_value(PARAM_INT, 'When the filling was last saved'),
                'instancestatus' => new external_value(
                    PARAM_INT,
                    'Instance status: 1 active, 2 needs updating (the form changed and was marked for regrading)'
                ),
                'raterid' => new external_value(PARAM_INT, 'Who saved it'),
                'criteria' => new external_multiple_structure(new external_single_structure([
                    'criterionid' => new external_value(PARAM_INT, 'Criterion id'),
                    'score' => new external_value(PARAM_FLOAT, 'Guide: the score; rubric: the chosen level\'s score'),
                    'levelid' => new external_value(PARAM_INT, 'Rubric: the chosen level id; 0 for a guide'),
                    'remark' => new external_value(PARAM_RAW, 'Remark, plain text as Moodle shows it'),
                ]), 'Filled criteria (a form filled in Moodle is complete; one saved through web services may not be)'),
            ])),
        ]);
    }
}
