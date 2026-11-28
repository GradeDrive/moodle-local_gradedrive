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

/**
 * local_gradedrive_get_course_files: the PDFs in a course's activities and
 * resources that a teacher could pick as a mark scheme (0.4.1+).
 *
 * The same files core_course_get_contents lists with type "file" (each
 * activity's own export, with the same course, section and activity
 * visibility rules), PDFs only. Without the rest of that answer: section
 * summaries, activity descriptions and labels, completion data and every
 * other file, which on a content-heavy course can be many megabytes.
 *
 * @package    local_gradedrive
 * @copyright  2026 Grade Drive Ltd
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_course_files extends external_api {
    /**
     * The course to look in.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course id'),
        ]);
    }

    /**
     * Returns one entry per PDF, in course order.
     *
     * @param int $courseid
     * @return array
     */
    public static function execute(int $courseid): array {
        global $CFG;
        require_once($CFG->dirroot . '/course/lib.php');

        ['courseid' => $courseid] = self::validate_parameters(self::execute_parameters(), ['courseid' => $courseid]);
        $course = get_course($courseid);
        $context = \context_course::instance($course->id);
        try {
            self::validate_context($context);
        } catch (\Exception $e) {
            throw new \moodle_exception(
                'errorcoursecontextnotvalid',
                'webservice',
                '',
                (object) ['message' => $e->getMessage(), 'courseid' => $course->id]
            );
        }

        $files = [];
        if (
            !$course->visible && !has_capability('moodle/course:update', $context)
                && !has_capability('moodle/course:viewhiddencourses', $context)
        ) {
            return ['files' => $files];
        }

        $modinfo = get_fast_modinfo($course);
        $format = course_get_format($course);
        $cmsbysection = $modinfo->get_sections();
        foreach ($modinfo->get_section_info_all() as $section) {
            // Activities in a section the user can't see are left out, as core does.
            if (!$format->is_section_visible($section) || !$section->uservisible) {
                continue;
            }
            $sectionname = get_section_name($course, $section);
            foreach ($cmsbysection[$section->section] ?? [] as $cmid) {
                $cm = $modinfo->cms[$cmid];
                // Core only exports the contents of activities the user can open.
                if (!$cm->uservisible) {
                    continue;
                }
                $exportfunction = $cm->modname . '_export_contents';
                require_once($CFG->dirroot . '/mod/' . $cm->modname . '/lib.php');
                if (!function_exists($exportfunction)) {
                    continue;
                }
                $modcontext = \context_module::instance($cm->id);
                $parentname = null;
                foreach ($exportfunction($cm, 'webservice/pluginfile.php') as $content) {
                    if (($content['type'] ?? '') !== 'file' || !self::is_pdf($content)) {
                        continue;
                    }
                    $parentname ??= \core_external\util::format_string($cm->name, $modcontext);
                    $file = [
                        'cmid' => (int) $cm->id,
                        'modname' => (string) $cm->modname,
                        'parentname' => $parentname,
                        'sectionname' => (string) $sectionname,
                        'visible' => (bool) $cm->visible,
                        'filename' => (string) $content['filename'],
                        'filesize' => (int) ($content['filesize'] ?? 0),
                        'fileurl' => (string) $content['fileurl'],
                    ];
                    if (isset($content['mimetype'])) {
                        $file['mimetype'] = (string) $content['mimetype'];
                    }
                    if (isset($content['timemodified'])) {
                        $file['timemodified'] = (int) $content['timemodified'];
                    }
                    $files[] = $file;
                }
            }
        }
        return ['files' => $files];
    }

    /**
     * A PDF by MIME type or name, as GradeDrive decides it.
     *
     * @param array $content One entry of an activity's export.
     * @return bool
     */
    private static function is_pdf(array $content): bool {
        return ($content['mimetype'] ?? '') === 'application/pdf'
            || str_ends_with(\core_text::strtolower((string) ($content['filename'] ?? '')), '.pdf');
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'files' => new external_multiple_structure(new external_single_structure([
                'cmid' => new external_value(PARAM_INT, 'Course module id of the resource, folder or activity'),
                'modname' => new external_value(PARAM_PLUGIN, 'Activity type, such as resource or folder'),
                'parentname' => new external_value(PARAM_RAW, 'Activity name, formatted'),
                'sectionname' => new external_value(PARAM_RAW, 'Section name'),
                'visible' => new external_value(PARAM_BOOL, 'Whether the activity is shown to students'),
                'filename' => new external_value(PARAM_FILE, 'File name'),
                'filesize' => new external_value(PARAM_INT, 'Size in bytes'),
                'fileurl' => new external_value(PARAM_URL, 'Download URL; send the token to fetch it'),
                'mimetype' => new external_value(PARAM_RAW, 'MIME type', VALUE_OPTIONAL),
                'timemodified' => new external_value(PARAM_INT, 'When the file was last changed', VALUE_OPTIONAL),
            ])),
        ]);
    }
}
