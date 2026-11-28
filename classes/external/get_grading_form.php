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
 * local_gradedrive_get_grading_form: the marking guide or rubric an Assignment
 * is graded with, as plain text (0.5.0+).
 *
 * Read through the grading manager, so anyone who can grade the Assignment
 * (mod/assign:grade, including non-editing teachers) can read it, unlike
 * core_grading_get_definitions, which hides drafts and some guides from them.
 * method is "simple" when Moodle grades with a plain grade (no advanced
 * method, or its form is a draft); the lists are then empty.
 *
 * @package    local_gradedrive
 * @copyright  2026 Grade Drive Ltd
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_grading_form extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'assignmentid' => new external_value(PARAM_INT, 'Assignment instance id'),
        ]);
    }

    /**
     * Returns the Assignment's grading form.
     *
     * @param int $assignmentid
     * @return array
     */
    public static function execute(int $assignmentid): array {
        global $DB;

        ['assignmentid' => $assignmentid] = self::validate_parameters(
            self::execute_parameters(),
            ['assignmentid' => $assignmentid]
        );
        $instance = $DB->get_record('assign', ['id' => $assignmentid], 'id, grade', MUST_EXIST);
        [, $cm] = get_course_and_cm_from_instance($assignmentid, 'assign');
        $context = \context_module::instance($cm->id);
        self::validate_context($context);
        require_capability('mod/assign:grade', $context);

        $result = [
            'method' => 'simple',
            'grademax' => (float) $instance->grade,
            'definitionid' => 0,
            'name' => '',
            'timemodified' => 0,
            'guidecriteria' => [],
            'guidecomments' => [],
            'rubriccriteria' => [],
            'rubricoptions' => ['lockzeropoints' => false, 'enableremarks' => false, 'showremarksstudent' => false],
        ];

        ['method' => $method, 'controller' => $controller] = grading_form::active($context);
        $result['method'] = $method;
        if (!$controller) {
            return $result;
        }
        $definition = $controller->get_definition();
        $result['definitionid'] = (int) $definition->id;
        $result['name'] = grading_form::plain_text($definition->name, FORMAT_PLAIN, $context);
        $result['timemodified'] = (int) $definition->timemodified;

        if ($method === 'guide') {
            foreach ($definition->guide_criteria ?? [] as $criterion) {
                $result['guidecriteria'][] = [
                    'id' => (int) $criterion['id'],
                    'sortorder' => (int) $criterion['sortorder'],
                    'shortname' => grading_form::plain_text($criterion['shortname'], FORMAT_PLAIN, $context),
                    'description' => grading_form::plain_text(
                        $criterion['description'],
                        $criterion['descriptionformat'],
                        $context
                    ),
                    'descriptionmarkers' => grading_form::plain_text(
                        $criterion['descriptionmarkers'],
                        $criterion['descriptionmarkersformat'],
                        $context
                    ),
                    'maxscore' => (float) $criterion['maxscore'],
                ];
            }
            foreach ($definition->guide_comments ?? [] as $comment) {
                $result['guidecomments'][] = [
                    'description' => grading_form::plain_text(
                        $comment['description'],
                        $comment['descriptionformat'],
                        $context
                    ),
                ];
            }
        } else if ($method === 'rubric') {
            foreach ($definition->rubric_criteria ?? [] as $criterion) {
                $levels = [];
                foreach ($criterion['levels'] ?? [] as $level) {
                    $levels[] = [
                        'id' => (int) $level['id'],
                        'score' => (float) $level['score'],
                        'definition' => grading_form::plain_text(
                            $level['definition'],
                            $level['definitionformat'],
                            $context
                        ),
                    ];
                }
                // Lowest score first, whatever order the rubric shows its levels in.
                usort($levels, fn($a, $b) => [$a['score'], $a['id']] <=> [$b['score'], $b['id']]);
                $result['rubriccriteria'][] = [
                    'id' => (int) $criterion['id'],
                    'sortorder' => (int) $criterion['sortorder'],
                    'description' => grading_form::plain_text(
                        $criterion['description'],
                        $criterion['descriptionformat'],
                        $context
                    ),
                    'levels' => $levels,
                ];
            }
            $options = $controller->get_options();
            $result['rubricoptions'] = [
                'lockzeropoints' => !empty($options['lockzeropoints']),
                'enableremarks' => !empty($options['enableremarks']),
                'showremarksstudent' => !empty($options['showremarksstudent']),
            ];
        }
        return $result;
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'method' => new external_value(
                PARAM_ALPHANUMEXT,
                'simple, guide, rubric, or another grading method\'s name (its form is not listed)'
            ),
            'grademax' => new external_value(PARAM_FLOAT, 'The Assignment\'s maximum grade (negative for a scale)'),
            'definitionid' => new external_value(PARAM_INT, 'Grading form definition id, 0 for simple grading'),
            'name' => new external_value(PARAM_RAW, 'Form name, plain text'),
            'timemodified' => new external_value(
                PARAM_INT,
                'When the form was last changed, 0 for simple grading; send it back as formmodified'
            ),
            'guidecriteria' => new external_multiple_structure(new external_single_structure([
                'id' => new external_value(PARAM_INT, 'Criterion id'),
                'sortorder' => new external_value(PARAM_INT, 'Position on the form'),
                'shortname' => new external_value(PARAM_RAW, 'Criterion name, plain text'),
                'description' => new external_value(PARAM_RAW, 'Description for students, plain text'),
                'descriptionmarkers' => new external_value(PARAM_RAW, 'Description for markers, plain text'),
                'maxscore' => new external_value(PARAM_FLOAT, 'Maximum score'),
            ]), 'Marking guide criteria in form order; empty for other methods'),
            'guidecomments' => new external_multiple_structure(new external_single_structure([
                'description' => new external_value(PARAM_RAW, 'Frequently used comment, plain text'),
            ]), 'Marking guide frequently used comments; empty for other methods'),
            'rubriccriteria' => new external_multiple_structure(new external_single_structure([
                'id' => new external_value(PARAM_INT, 'Criterion id'),
                'sortorder' => new external_value(PARAM_INT, 'Position on the form'),
                'description' => new external_value(PARAM_RAW, 'Criterion, plain text'),
                'levels' => new external_multiple_structure(new external_single_structure([
                    'id' => new external_value(PARAM_INT, 'Level id'),
                    'score' => new external_value(PARAM_FLOAT, 'Points for this level'),
                    'definition' => new external_value(PARAM_RAW, 'Level definition, plain text'),
                ]), 'Levels, lowest score first'),
            ]), 'Rubric criteria in form order; empty for other methods'),
            'rubricoptions' => new external_single_structure([
                'lockzeropoints' => new external_value(
                    PARAM_BOOL,
                    'Rubric: grade = total / highest total (on), or scaled from the lowest total (off)'
                ),
                'enableremarks' => new external_value(PARAM_BOOL, 'Rubric: markers can add a remark per criterion'),
                'showremarksstudent' => new external_value(PARAM_BOOL, 'Rubric: students see the remarks'),
            ], 'Rubric options; all false for other methods'),
        ]);
    }
}
