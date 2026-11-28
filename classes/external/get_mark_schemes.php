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
 * local_gradedrive_get_mark_schemes: the mark schemes teachers set in the
 * GradeDrive section of Assignment settings, for the Assignments in a course
 * the caller can grade.
 *
 * @package    local_gradedrive
 * @copyright  2026 Grade Drive Ltd
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_mark_schemes extends external_api {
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
     * Returns one entry per mark scheme file, with a token-downloadable URL.
     *
     * @param int $courseid
     * @return array
     */
    public static function execute(int $courseid): array {
        ['courseid' => $courseid] = self::validate_parameters(self::execute_parameters(), ['courseid' => $courseid]);
        $course = get_course($courseid);
        self::validate_context(\context_course::instance($course->id));

        $fs = get_file_storage();
        $markschemes = [];
        foreach (get_fast_modinfo($course)->get_instances_of('assign') as $cm) {
            $context = \context_module::instance($cm->id);
            if (!has_capability('mod/assign:grade', $context)) {
                continue;
            }
            $files = $fs->get_area_files($context->id, 'local_gradedrive', 'markscheme', 0, 'filename', false);
            foreach ($files as $file) {
                $markschemes[] = [
                    'assignid' => (int) $cm->instance,
                    'cmid' => (int) $cm->id,
                    'filename' => $file->get_filename(),
                    'filesize' => (int) $file->get_filesize(),
                    'mimetype' => (string) $file->get_mimetype(),
                    'fileurl' => \moodle_url::make_webservice_pluginfile_url(
                        $context->id,
                        'local_gradedrive',
                        'markscheme',
                        0,
                        $file->get_filepath(),
                        $file->get_filename()
                    )->out(false),
                    'timemodified' => (int) $file->get_timemodified(),
                ];
            }
        }
        return ['markschemes' => $markschemes];
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'markschemes' => new external_multiple_structure(new external_single_structure([
                'assignid' => new external_value(PARAM_INT, 'Assignment instance id'),
                'cmid' => new external_value(PARAM_INT, 'Course module id'),
                'filename' => new external_value(PARAM_FILE, 'File name'),
                'filesize' => new external_value(PARAM_INT, 'Size in bytes'),
                'mimetype' => new external_value(PARAM_RAW, 'MIME type'),
                'fileurl' => new external_value(PARAM_URL, 'Download URL; send the token to fetch it'),
                'timemodified' => new external_value(PARAM_INT, 'When the file was last changed'),
            ])),
        ]);
    }
}
