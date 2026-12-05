<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * This file contains the class for backup of this submission plugin
 * 
 * @package assignsubmission_random
 * @copyright 2012 Paul Nicholls
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

/**
 * Provides the information to backup submission files
 *
 * This just adds its filearea to the annotations and records the number of files
 *
 * @package assignsubmission_random
 * @copyright 2012 Paul Nicholls
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backup_assignsubmission_random_subplugin extends backup_subplugin {

    /**
     * 
     * Returns the subplugin information to attach to submission element
     * @return backup_subplugin_element
     */
    protected function define_submission_subplugin_structure() {

        // Create XML elements.
        $subplugin = $this->get_subplugin_element(); // Virtual optigroup element.
        $subpluginwrapper = new backup_nested_element($this->get_recommended_name());
        $subpluginelement = new backup_nested_element('submission_random', null,
            array('userid', 'groupid', 'file_assignment', 'date_save'));

        // Connect XML elements into the tree.
        $subplugin->add_child($subpluginwrapper);
        $subpluginwrapper->add_child($subpluginelement);

        // Individual records belong to the user's submission, team records
        // (userid = 0) to the group submission (userid = 0, groupid > 0).
        $sql = "SELECT ar.*
                  FROM {assignsubmission_random} ar
                  JOIN {assign_submission} asub ON asub.assignment = ar.assignment
                 WHERE ar.assignment = ? AND asub.id = ?
                   AND ((COALESCE(ar.groupid, 0) = 0 AND ar.userid > 0 AND ar.userid = asub.userid)
                     OR (ar.groupid > 0 AND asub.userid = 0 AND ar.groupid = asub.groupid))";
        $subpluginelement->set_source_sql($sql, array(backup::VAR_ACTIVITYID, backup::VAR_PARENTID));

        $subpluginelement->annotate_ids('user', 'userid');
        $subpluginelement->annotate_ids('group', 'groupid');

        // The assignment and solution files are config file areas
        // (get_config_file_areas()), backed up by mod_assign itself.

        return $subplugin;
    }
    
}
