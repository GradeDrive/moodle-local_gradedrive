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
 * Backs up an Assignment's GradeDrive mark scheme with the activity.
 *
 * @package    local_gradedrive
 * @copyright  2026 Grade Drive Ltd
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Adds the "markscheme" file area to every activity backup.
 *
 * Moodle duplicates an activity, imports it into another course and copies a
 * course by backing up and restoring, so this one hook covers all of them. The
 * mark scheme is teacher content, not user data, so it goes into every backup
 * that includes files. Nothing else travels: GradeDrive tokens and connection
 * codes belong to a teacher, not to an Assignment, and which GradeDrive
 * assessment an Assignment is linked to is kept in GradeDrive, so a copy starts
 * unlinked.
 *
 * @package    local_gradedrive
 * @copyright  2026 Grade Drive Ltd
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backup_local_gradedrive_plugin extends backup_local_plugin {
    /**
     * Annotates the mark scheme file at activity level.
     *
     * Only Assignments ever have one; for other activities the area is empty and
     * the backup gets an empty element.
     *
     * @return backup_plugin_element
     */
    protected function define_module_plugin_structure() {
        $plugin = $this->get_plugin_element();
        $markscheme = new backup_nested_element($this->get_recommended_name());
        $plugin->add_child($markscheme);
        $markscheme->annotate_files('local_gradedrive', 'markscheme', null);
        return $plugin;
    }
}
