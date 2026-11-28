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

/**
 * local_gradedrive_get_courses: the courses the caller can grade Assignments
 * in, with how many Assignments each has (0.4.1+).
 *
 * The same courses mod_assign_get_assignments lists with capabilities =
 * [mod/assign:grade], left out when they have no Assignments, but counted in
 * Moodle instead of sending every Assignment's full record (description,
 * files, settings) across the whole site. The answer stays a few KB however
 * much content the site has.
 *
 * @package    local_gradedrive
 * @copyright  2026 Grade Drive Ltd
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_courses extends external_api {
    /**
     * No parameters: always the calling user's courses.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([]);
    }

    /**
     * Returns one entry per course with at least one Assignment.
     *
     * @return array
     */
    public static function execute(): array {
        self::validate_parameters(self::execute_parameters(), []);

        $courses = [];
        foreach (course_catalog::gradable_courses() as ['course' => $course, 'context' => $context]) {
            $count = count(course_catalog::visible_assignments($course));
            if ($count === 0) {
                continue;
            }
            $courses[] = [
                'id' => (int) $course->id,
                'fullname' => \core_external\util::format_string($course->fullname, $context),
                'shortname' => \core_external\util::format_string($course->shortname, $context),
                'assignmentcount' => $count,
            ];
        }
        return ['courses' => $courses];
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
                'assignmentcount' => new external_value(PARAM_INT, 'Assignments in the course the user can see'),
            ])),
        ]);
    }
}
