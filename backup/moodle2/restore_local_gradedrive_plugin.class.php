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
 * Restores an Assignment's GradeDrive mark scheme with the activity.
 *
 * @package    local_gradedrive
 * @copyright  2026 Grade Drive Ltd
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Puts the "markscheme" file area back on the restored activity.
 *
 * Covers restore, duplicate, import and course copy, which all restore a backup.
 *
 * @package    local_gradedrive
 * @copyright  2026 Grade Drive Ltd
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_local_gradedrive_plugin extends restore_local_plugin {
    /**
     * Registers the element the backup writes, so after_restore_module() runs.
     *
     * @return restore_path_element[]
     */
    protected function define_module_plugin_structure() {
        return [new restore_path_element('local_gradedrive_markscheme', $this->get_pathfor())];
    }

    /**
     * Nothing to read: the element only carries the file annotation.
     *
     * @param array|stdClass $data
     */
    public function process_local_gradedrive_markscheme($data) {
    }

    /**
     * Restores the mark scheme files into the new activity's context, then drops
     * anything that is not a PDF, as saving Assignment settings does.
     *
     * This runs once the whole restore is done, not after the module step: the
     * module step runs before the activity's own step maps its old context to
     * the new one, and the files can't be placed until that mapping exists.
     */
    protected function after_restore_module() {
        global $CFG;
        require_once($CFG->dirroot . '/local/gradedrive/lib.php');

        $this->add_related_files('local_gradedrive', 'markscheme', null);

        $contextid = $this->task->get_contextid();
        $files = get_file_storage()->get_area_files($contextid, 'local_gradedrive', 'markscheme', false, 'id', false);
        foreach ($files as $file) {
            if (!local_gradedrive_is_pdf($file)) {
                $file->delete();
            }
        }
    }
}
