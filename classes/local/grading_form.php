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

namespace local_gradedrive\local;

/**
 * Reads an Assignment's advanced grading (marking guide or rubric) the way
 * mod_assign uses it when it saves a grade (0.5.0+).
 *
 * Everything goes through the grading manager and the method's controller,
 * which need no capability of their own, so a non-editing teacher (who has
 * mod/assign:grade but not moodle/grade:managegradingforms) can read what
 * they grade with. The core_grading_* web service functions would refuse them.
 *
 * Moodle only uses a form when a method is active AND its definition is
 * ready; otherwise it grades simply, and so does GradeDrive ("simple").
 *
 * @package    local_gradedrive
 * @copyright  2026 Grade Drive Ltd
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class grading_form {
    /** @var string The grading area of Assignment submissions. */
    public const COMPONENT = 'mod_assign';

    /** @var string The grading area of Assignment submissions. */
    public const AREA = 'submissions';

    /** @var string[] Methods GradeDrive can read and fill in. */
    public const SUPPORTED = ['guide', 'rubric'];

    /**
     * The grading method Moodle uses for an Assignment right now.
     *
     * `method` is 'simple' when no advanced method is active or its form is not
     * ready (a draft), as Moodle then grades with a plain grade. `controller` is
     * set only when the form is in use. A method whose plugin is no longer
     * installed is reported by name with no controller (Moodle can't grade
     * with it either).
     *
     * @param \context_module $context The Assignment's context.
     * @return array{method: string, controller: \gradingform_controller|null}
     */
    public static function active(\context_module $context): array {
        global $CFG;
        require_once($CFG->dirroot . '/grade/grading/lib.php');

        $manager = get_grading_manager($context, self::COMPONENT, self::AREA);
        $method = $manager->get_active_method();
        if (empty($method)) {
            return ['method' => 'simple', 'controller' => null];
        }
        try {
            $controller = $manager->get_controller($method);
        } catch (\moodle_exception $e) {
            return ['method' => (string) $method, 'controller' => null];
        }
        if (!$controller->is_form_available()) {
            return ['method' => 'simple', 'controller' => null];
        }
        return ['method' => (string) $method, 'controller' => $controller];
    }

    /**
     * The method and definition time of many Assignments in one query, with the
     * same rule as active(): an active method with a ready definition, else simple.
     *
     * @param int[] $contextids Assignment (module) context ids.
     * @return array<int, array{method: string, modified: int}> Context id => method; missing ids are simple.
     */
    public static function methods_by_context(array $contextids): array {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/grade/grading/form/lib.php');

        if (!$contextids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($contextids, SQL_PARAMS_NAMED, 'gdctx');
        $sql = "SELECT ga.contextid, ga.activemethod, gd.status, gd.timemodified
                  FROM {grading_areas} ga
             LEFT JOIN {grading_definitions} gd ON gd.areaid = ga.id AND gd.method = ga.activemethod
                 WHERE ga.component = :component AND ga.areaname = :areaname AND ga.contextid $insql";
        $params += ['component' => self::COMPONENT, 'areaname' => self::AREA];
        $installed = \core_component::get_plugin_list('gradingform');

        $methods = [];
        foreach ($DB->get_records_sql($sql, $params) as $row) {
            $method = (string) $row->activemethod;
            if ($method === '') {
                continue;
            }
            if (!isset($installed[$method])) {
                // As active(): Moodle can't load it, so report the name for GradeDrive to refuse.
                $methods[(int) $row->contextid] = ['method' => $method, 'modified' => 0];
            } else if ((int) $row->status === \gradingform_controller::DEFINITION_STATUS_READY) {
                $methods[(int) $row->contextid] = ['method' => $method, 'modified' => (int) $row->timemodified];
            }
        }
        return $methods;
    }

    /**
     * Text from a definition as plain text, as a teacher reads it on the page:
     * filters applied, HTML turned into lines, no upper-casing of bold text.
     *
     * @param string|null $text
     * @param int|null $format
     * @param \context $context
     * @return string
     */
    public static function plain_text(?string $text, ?int $format, \context $context): string {
        if ($text === null || trim($text) === '') {
            return '';
        }
        $html = format_text($text, $format ?? FORMAT_HTML, ['context' => $context, 'para' => false]);
        // The html_to_text() function upper-cases bold text, headings and table headers; keep the words as written.
        $html = preg_replace('~</?(?:b|strong)\b[^>]*>~i', '', $html);
        $html = preg_replace('~<(/?)h[1-6]\b[^>]*>~i', '<$1p>', $html);
        $html = preg_replace('~<(/?)th\b~i', '<$1td', $html);
        return trim(html_to_text($html, 0, false));
    }

    /**
     * A short name for a criterion in error messages: the guide's short name, or the
     * start of the rubric criterion's description.
     *
     * @param string $method 'guide' or 'rubric'
     * @param array $criterion The criterion from the definition.
     * @param \context $context
     * @return string
     */
    public static function criterion_label(string $method, array $criterion, \context $context): string {
        if ($method === 'guide') {
            $label = trim((string) ($criterion['shortname'] ?? ''));
        } else {
            $label = self::plain_text(
                $criterion['description'] ?? '',
                $criterion['descriptionformat'] ?? FORMAT_HTML,
                $context
            );
            $label = shorten_text(preg_replace('/\s+/', ' ', $label), 60);
        }
        return $label !== '' ? $label : '#' . (int) $criterion['id'];
    }

    /**
     * The method's name for messages, in lower case ("marking guide", "rubric").
     *
     * @param string $method
     * @return string
     */
    public static function method_name(string $method): string {
        $component = 'gradingform_' . $method;
        if (get_string_manager()->string_exists('pluginname', $component)) {
            return \core_text::strtolower(get_string('pluginname', $component));
        }
        return $method;
    }

    /**
     * The criteria of a guide or rubric definition, in the order Moodle shows them.
     *
     * @param \gradingform_controller $controller
     * @return array<int, array> Criterion id => criterion, as the definition holds it.
     */
    public static function criteria(\gradingform_controller $controller): array {
        $definition = $controller->get_definition();
        if (self::method_of($controller) === 'guide') {
            return $definition->guide_criteria ?? [];
        }
        if (self::method_of($controller) === 'rubric') {
            return $definition->rubric_criteria ?? [];
        }
        return [];
    }

    /**
     * Which supported method a controller is for ('guide', 'rubric', or '' for any other).
     *
     * gradingform_controller::get_method_name() is protected, and the rubric's
     * definition record has no method field.
     *
     * @param \gradingform_controller $controller
     * @return string
     */
    public static function method_of(\gradingform_controller $controller): string {
        if ($controller instanceof \gradingform_guide_controller) {
            return 'guide';
        }
        if ($controller instanceof \gradingform_rubric_controller) {
            return 'rubric';
        }
        return '';
    }

    /**
     * The lowest and highest total a filled guide or rubric can reach (Moodle's get_min_max_score,
     * worked out from the definition so it holds on every supported Moodle version).
     *
     * @param \gradingform_controller $controller
     * @return array{min: float, max: float}
     */
    public static function min_max(\gradingform_controller $controller): array {
        $min = 0.0;
        $max = 0.0;
        foreach (self::criteria($controller) as $criterion) {
            if (self::method_of($controller) === 'guide') {
                $max += (float) $criterion['maxscore'];
            } else {
                $scores = array_map(fn($level) => (float) $level['score'], $criterion['levels'] ?? []);
                if ($scores) {
                    $min += min($scores);
                    $max += max($scores);
                }
            }
        }
        return ['min' => $min, 'max' => $max];
    }

    /**
     * The grade Moodle works out from a filled guide or rubric (guide and rubric get_grade),
     * for a points Assignment. -1 when Moodle can't work one out.
     *
     * @param \gradingform_controller $controller
     * @param float $total The sum of the criterion scores (guide) or chosen level scores (rubric).
     * @param float $grademax The Assignment's maximum grade.
     * @return float
     */
    public static function expected_grade(\gradingform_controller $controller, float $total, float $grademax): float {
        ['min' => $min, 'max' => $max] = self::min_max($controller);
        if ($max <= $min) {
            return -1;
        }
        if (self::method_of($controller) === 'rubric' && !empty($controller->get_options()['lockzeropoints'])) {
            return max(0, $total / $max * $grademax);
        }
        return ($total - $min) / ($max - $min) * $grademax;
    }
}
