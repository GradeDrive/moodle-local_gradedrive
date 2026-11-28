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

use core_external\external_api;

/**
 * Which courses and Assignments GradeDrive shows a teacher.
 *
 * The rules are copied from mod_assign_get_assignments called with
 * capabilities = [mod/assign:grade], which GradeDrive used before 0.4.1, so the
 * lean functions list exactly the same courses and Assignments:
 *
 * - courses: the caller's active enrolments (hidden courses only with
 *   moodle/course:viewhiddencourses), where they can open the course and hold
 *   mod/assign:grade in the course context;
 * - Assignments: every Assignment in such a course the caller can see
 *   (uservisible), open, and holds mod/assign:view on.
 *
 * @package    local_gradedrive
 * @copyright  2026 Grade Drive Ltd
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class course_catalog {
    /** @var string Course fields mod_assign_get_assignments reads (on top of enrol's own). */
    private const COURSE_FIELDS = 'sortorder,shortname,fullname,timemodified';

    /**
     * The caller's courses with grading rights, keyed by course id.
     *
     * @param int[]|null $courseids Only these courses; null for every enrolled course.
     * @return array<int, array{course: \stdClass, context: \context_course}>
     */
    public static function gradable_courses(?array $courseids = null): array {
        global $USER;

        $mycourses = enrol_get_users_courses($USER->id, true, self::COURSE_FIELDS);
        if ($courseids !== null) {
            $wanted = array_flip(array_map('intval', $courseids));
            $mycourses = array_filter($mycourses, fn($course) => isset($wanted[(int) $course->id]));
        }

        $courses = [];
        foreach ($mycourses as $course) {
            try {
                $context = \context_course::instance($course->id);
                external_api::validate_context($context);
            } catch (\Exception $e) {
                continue;
            }
            if (!has_capability('mod/assign:grade', $context)) {
                continue;
            }
            $courses[(int) $course->id] = ['course' => $course, 'context' => $context];
        }
        return $courses;
    }

    /**
     * The Assignments in a course the caller can see and open, in course module id order.
     *
     * @param \stdClass $course A course record (from gradable_courses).
     * @return \cm_info[]
     */
    public static function visible_assignments(\stdClass $course): array {
        $cms = [];
        foreach (get_fast_modinfo($course)->get_instances_of('assign') as $cm) {
            if (!$cm->uservisible) {
                continue;
            }
            $context = \context_module::instance($cm->id);
            try {
                external_api::validate_context($context);
            } catch (\Exception $e) {
                continue;
            }
            if (!has_capability('mod/assign:view', $context)) {
                continue;
            }
            $cms[(int) $cm->id] = $cm;
        }
        ksort($cms);
        return array_values($cms);
    }

    /**
     * How many hand-ins each Assignment has with status "submitted", counted the
     * way mod_assign_get_submissions lists them: the latest attempt of each
     * student (or group), only students the caller may see the submission of,
     * and 0 when the caller can't view grades on that Assignment.
     *
     * @param \context_course $coursecontext The course all the Assignments are in.
     * @param \assign[] $assigns
     * @return array<int, int> Assignment id => count.
     */
    public static function submitted_counts(\context_course $coursecontext, array $assigns): array {
        global $DB;

        $counts = [];
        // Individual Assignments, split by whether the caller sees suspended students.
        $byactive = [0 => [], 1 => []];
        foreach ($assigns as $assign) {
            $id = (int) $assign->get_instance()->id;
            $counts[$id] = 0;
            if (!$assign->can_view_grades()) {
                continue;
            }
            if ($assign->get_instance()->teamsubmission) {
                $counts[$id] = self::count_team_submitted($assign);
                continue;
            }
            $onlyactive = has_capability('moodle/course:viewsuspendedusers', $assign->get_context()) ? 0 : 1;
            $byactive[$onlyactive][] = $id;
        }

        foreach ($byactive as $onlyactive => $assignids) {
            if (!$assignids) {
                continue;
            }
            [$enrolsql, $enrolparams] = get_enrolled_sql($coursecontext, '', 0, (bool) $onlyactive);
            [$insql, $inparams] = $DB->get_in_or_equal($assignids, SQL_PARAMS_NAMED, 'gdassign');
            $sql = "SELECT s.assignment, COUNT(s.id) AS submitted
                      FROM {assign_submission} s
                      JOIN (SELECT mxs.assignment, mxs.userid, mxs.groupid, MAX(mxs.attemptnumber) AS maxattempt
                              FROM {assign_submission} mxs
                             WHERE mxs.assignment $insql
                          GROUP BY mxs.assignment, mxs.userid, mxs.groupid) smx
                        ON smx.assignment = s.assignment AND smx.userid = s.userid
                           AND smx.groupid = s.groupid AND smx.maxattempt = s.attemptnumber
                      JOIN ($enrolsql) eu ON eu.id = s.userid
                     WHERE s.status = :gdstatus
                  GROUP BY s.assignment";
            $params = $inparams + $enrolparams + ['gdstatus' => ASSIGN_SUBMISSION_STATUS_SUBMITTED];
            foreach ($DB->get_records_sql($sql, $params) as $row) {
                $counts[(int) $row->assignment] = (int) $row->submitted;
            }
        }
        return $counts;
    }

    /**
     * Group Assignments: latest submitted attempts whose group the caller may see.
     *
     * @param \assign $assign
     * @return int
     */
    private static function count_team_submitted(\assign $assign): int {
        global $DB;

        $sql = "SELECT s.id, s.groupid
                  FROM {assign_submission} s
                  JOIN (SELECT mxs.userid, mxs.groupid, MAX(mxs.attemptnumber) AS maxattempt
                          FROM {assign_submission} mxs
                         WHERE mxs.assignment = :assignid1
                      GROUP BY mxs.userid, mxs.groupid) smx
                    ON smx.userid = s.userid AND smx.groupid = s.groupid AND smx.maxattempt = s.attemptnumber
                 WHERE s.assignment = :assignid2 AND s.status = :status";
        $id = (int) $assign->get_instance()->id;
        $records = $DB->get_records_sql(
            $sql,
            ['assignid1' => $id, 'assignid2' => $id, 'status' => ASSIGN_SUBMISSION_STATUS_SUBMITTED]
        );
        $count = 0;
        foreach ($records as $record) {
            if ($assign->can_view_group_submission($record->groupid)) {
                $count++;
            }
        }
        return $count;
    }
}
