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
 * This file contains the class for restore of this submission plugin
 * 
 * @package assignsubmission_random
 * @copyright 2012 Paul Nicholls
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * restore subplugin class that provides the necessary information needed to restore one assign_submission subplugin.
 *
 * @package assignsubmission_random
 * @copyright 2012 Paul Nicholls
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_assignsubmission_random_subplugin extends restore_subplugin {

    ////////////////////////////////////////////////////////////////////////////
    // mappings of XML paths to the processable methods
    ////////////////////////////////////////////////////////////////////////////

    /**
     * Returns the paths to be handled by the subplugin at workshop level
     * @return array
     */
    protected function define_submission_subplugin_structure() {

        $paths = array();

        $elename = $this->get_namefor('submission');
        $elepath = $this->get_pathfor('/submission_random'); // we used get_recommended_name() so this works
        $paths[] = new restore_path_element($elename, $elepath);

        return $paths; // And we return the interesting paths
    }

    ////////////////////////////////////////////////////////////////////////////
    // defined path elements are dispatched to the following methods
    ////////////////////////////////////////////////////////////////////////////

    /**
     * Processes one submission_file element
     * @global moodle_database $DB
     * @param mixed $data
     * @return void
     */
    public function process_assignsubmission_random_submission($data) {
        global $DB;

        $data = (object)$data;
        $data->assignment = $this->get_new_parentid('assign');

        $userid = empty($data->userid) ? 0 : (int)$data->userid;
        $groupid = empty($data->groupid) ? 0 : (int)$data->groupid;
        if ($groupid) {
            // Team record: map the group, skip if groups were not restored.
            $data->groupid = $this->get_mappingid('group', $groupid);
            $data->userid = 0;
            if (!$data->groupid) {
                return;
            }
        } else if ($userid) {
            // Individual record: map the user, skip if users were not restored.
            $data->userid = $this->get_mappingid('user', $userid);
            $data->groupid = 0;
            if (!$data->userid) {
                return;
            }
        } else {
            // Legacy team record without group information: unusable.
            return;
        }

        $exist = $DB->record_exists('assignsubmission_random', array('assignment' => $data->assignment,
            'userid' => $data->userid, 'groupid' => $data->groupid));
        if (!$exist) {
            unset($data->id);
            $DB->insert_record('assignsubmission_random', $data);
        }
        // The assignment and solution files are config file areas, restored by mod_assign itself.
    }

}
