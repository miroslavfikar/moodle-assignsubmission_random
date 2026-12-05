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
 * This file contains the definition for the library class for random assignment plugin
 *
 * This class provides all the functionality for the new assign module.
 *
 * @package   assignsubmission_random
 * @copyright 2012 KIRP FCHPT STU in Bratislava {@link http://kirp.chtf.stuba.sk}
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/mod/assign/submissionplugin.php');

/**
 * Maximum number of files and the file areas for assignments and solutions.
 */
define('ASSIGNSUBMISSION_RANDOM_MAXFILES', 400);
define('ASSIGNSUBMISSION_RANDOM_FILEAREA_IN', 'inputfiles');
define('ASSIGNSUBMISSION_RANDOM_FILEAREA_OUT', 'outputfiles');

/**
 * library class for random assignment submission plugin extending submission plugin base class
 *
 * @package   assignsubmission_random
 * @copyright 2012 KIRP FCHPT STU in Bratislava {@link http://kirp.chtf.stuba.sk}
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class assign_submission_random extends assign_submission_plugin {
    /**
     * get the name of the random assignment plugin
     * @return string
     */
    public function get_name() {
        return get_string('pluginname', 'assignsubmission_random');
    }

    /**
     * Get the default setting for random assignment plugin
     *
     * @param MoodleQuickForm $mform The form to add elements to
     * @return void
     */
    public function get_settings(MoodleQuickForm $mform) {
        global $COURSE;

        $fileoptions = ['subdirs' => 0, 'maxbytes' => $COURSE->maxbytes, 'maxfiles' => ASSIGNSUBMISSION_RANDOM_MAXFILES];

        $label = get_string('inputfiles', 'assignsubmission_random');
        $mform->addElement('filemanager', 'inputfiles', $label, null, $fileoptions);
        $mform->addHelpButton('inputfiles', 'inputfiles', 'assignsubmission_random');
        $mform->hideIf('inputfiles', 'assignsubmission_random_enabled', 'notchecked');

        $label = get_string('outputfiles', 'assignsubmission_random');
        $mform->addElement('filemanager', 'outputfiles', $label, null, $fileoptions);
        $mform->addHelpButton('outputfiles', 'outputfiles', 'assignsubmission_random');
        $mform->hideIf('outputfiles', 'assignsubmission_random_enabled', 'notchecked');
    }

    /**
     * Set up the draft file areas before displaying the settings form
     * @param array $defaultvalues the values to be passed in to the form
     */
    public function data_preprocessing(&$defaultvalues) {
        $context = $this->assignment->get_context();
        $options = ['subdirs' => 0, 'maxfiles' => ASSIGNSUBMISSION_RANDOM_MAXFILES];

        foreach ([ASSIGNSUBMISSION_RANDOM_FILEAREA_IN, ASSIGNSUBMISSION_RANDOM_FILEAREA_OUT] as $filearea) {
            $draftitemid = file_get_submitted_draft_itemid($filearea);
            if ($context) {
                file_prepare_draft_area($draftitemid, $context->id, 'assignsubmission_random', $filearea, 0, $options);
            }
            $defaultvalues[$filearea] = $draftitemid;
        }
    }

    /**
     * Save the settings for random assignment plugin
     *
     * @param stdClass $data
     * @return bool
     */
    public function save_settings(stdClass $data) {
        $context = $this->assignment->get_context();
        $options = ['subdirs' => false, 'maxfiles' => ASSIGNSUBMISSION_RANDOM_MAXFILES];

        foreach ([ASSIGNSUBMISSION_RANDOM_FILEAREA_IN, ASSIGNSUBMISSION_RANDOM_FILEAREA_OUT] as $filearea) {
            if (!empty($data->$filearea)) {
                file_save_draft_area_files($data->$filearea, $context->id, 'assignsubmission_random', $filearea, 0, $options);
            }
        }

        return true;
    }

    /**
     * Return the URL of a file in one of the plugin file areas.
     *
     * @param string $filearea inputfiles or outputfiles
     * @param string $filename
     * @return string
     */
    protected function get_file_url($filearea, $filename) {
        global $CFG;
        $path = '/' . $this->assignment->get_context()->id . '/assignsubmission_random/' . $filearea . '/' . $filename;
        return file_encode_url($CFG->wwwroot . '/pluginfile.php', $path);
    }

    /**
     * Return the names of all files in one of the plugin file areas.
     *
     * @param string $filearea inputfiles or outputfiles
     * @return string[]
     */
    protected function get_area_filenames($filearea) {
        $fs = get_file_storage();
        $contextid = $this->assignment->get_context()->id;
        $files = $fs->get_area_files($contextid, 'assignsubmission_random', $filearea, false, '', false);
        $names = [];
        foreach ($files as $file) {
            $names[] = $file->get_filename();
        }
        return $names;
    }

    /**
     * Insert random header if needed (replace the renderer.php hack)
     *
     * @return string output generated
     */
    public function view_header() {
        global $DB, $USER;

        if (!$this->is_enabled()) {
            return '';
        }

        $instance = $this->assignment->get_instance();
        $cangrade = has_capability('mod/assign:grade', $this->assignment->get_context());

        // Find the group of the student in team mode: it must be exactly one group.
        $groupid = 0;
        if (!$cangrade && $instance->teamsubmission) {
            $courseid = $this->assignment->get_course()->id;
            $groups = groups_get_all_groups($courseid, $USER->id, $instance->teamsubmissiongroupingid);
            if (count($groups) != 1) {
                $message = get_string('multipleteams_desc', 'assignsubmission_random');
                $notification = new \core\output\notification($message, 'error');
                $notification->set_show_closebutton(false);
                return $this->assignment->get_renderer()->render($notification);
            }
            $groupid = reset($groups)->id;
        }

        if (!$cangrade) {
            // Assign a file to the student or team if not done yet (teachers get no file).
            $this->assign_file($USER->id, $groupid);
        }

        $o = "<div class='box generalbox boxaligncenter boxwidthnormal' id='random_assignment_list'>\n";
        if ($cangrade) {
            $o .= $this->render_teacher_file_list();
        } else {
            if ($instance->teamsubmission) {
                $conditions = ['assignment' => $instance->id, 'groupid' => $groupid];
            } else {
                $conditions = ['assignment' => $instance->id, 'userid' => $USER->id];
            }
            $filename = $DB->get_field('assignsubmission_random', 'file_assignment', $conditions);
            if ($filename) {
                $url = $this->get_file_url(ASSIGNSUBMISSION_RANDOM_FILEAREA_IN, $filename);
                $link = '<a href="' . s($url) . '" target="_blank">' .
                    get_string('getassignmenttext', 'assignsubmission_random') . '</a>';
                $o .= get_string('getassignment', 'assignsubmission_random', $link);
            }
        }
        $o .= "\n</div>";

        return $o;
    }

    /**
     * Assign an assignment file to a student or team if none is assigned yet.
     *
     * Files not assigned to anybody are used first; when all files are taken,
     * a random file is chosen.
     *
     * @param int $userid the student
     * @param int $groupid the team in team mode, 0 otherwise
     * @return void
     */
    protected function assign_file($userid, $groupid) {
        global $DB;

        $instance = $this->assignment->get_instance();
        $filenames = $this->get_area_filenames(ASSIGNSUBMISSION_RANDOM_FILEAREA_IN);
        if (!$filenames) {
            return;
        }

        if ($instance->teamsubmission) {
            $conditions = ['assignment' => $instance->id, 'groupid' => $groupid];
        } else {
            $conditions = ['assignment' => $instance->id, 'userid' => $userid];
        }
        if ($DB->record_exists('assignsubmission_random', $conditions)) {
            return;
        }

        // Files already assigned to someone.
        $assigned = [];
        foreach ($DB->get_records('assignsubmission_random', ['assignment' => $instance->id]) as $record) {
            if ($record->file_assignment) {
                $assigned[] = $record->file_assignment;
            }
        }

        $free = array_values(array_diff($filenames, $assigned));
        if ($free) {
            $selected = $free[0];
        } else {
            $selected = $filenames[rand(0, count($filenames) - 1)];
        }

        $record = new stdClass();
        $record->assignment = $instance->id;
        $record->userid = $instance->teamsubmission ? 0 : $userid;
        $record->groupid = $instance->teamsubmission ? $groupid : 0;
        $record->file_assignment = $selected;
        $record->date_save = time();
        $DB->insert_record('assignsubmission_random', $record);
    }

    /**
     * Render the collapsible list of all assignment and solution files for teachers.
     *
     * @return string HTML
     */
    protected function render_teacher_file_list() {
        $lists = [];
        $areas = [
            ASSIGNSUBMISSION_RANDOM_FILEAREA_IN => 'assignments',
            ASSIGNSUBMISSION_RANDOM_FILEAREA_OUT => 'solutions',
        ];
        foreach ($areas as $filearea => $title) {
            $items = [];
            foreach ($this->get_area_filenames($filearea) as $filename) {
                $url = $this->get_file_url($filearea, $filename);
                $items[] = '<li><a href="' . s($url) . '">' . s($filename) . '</a></li>';
            }
            if ($items) {
                asort($items);
                $lists[] = "<td>\n<p>" . get_string($title, 'assignsubmission_random') . ":</p>\n<ol>" .
                    implode('', $items) . "</ol>\n</td>\n";
            }
        }
        if (!$lists) {
            return '';
        }

        $o = "<script type='text/javascript'>\n";
        $o .= "function cca_show_hide() {\n";
        $o .= "  if(document.getElementById('cca_show_hide').checked)\n";
        $o .= "    document.getElementById('id_cca_show_hide').style.display = 'block';\n";
        $o .= "  else\n";
        $o .= "    document.getElementById('id_cca_show_hide').style.display = 'none';\n";
        $o .= "}\n";
        $o .= "</script>\n";
        $o .= "<div><input type='checkbox' id='cca_show_hide' value='1' onclick='cca_show_hide()' /> " .
            get_string('show_hide', 'assignsubmission_random') . "</div>\n";
        $o .= "<div id='id_cca_show_hide' style='display: none'>\n";
        $o .= "<table class='boxaligncenter'>\n<tr>\n";
        $o .= implode('', $lists);
        $o .= "</tr></table></div>";
        return $o;
    }

    /**
     * Show the assigned file (and for teachers the solution) in the submission status table
     *
     * @param stdClass $submission
     * @param bool $showviewlink - If the comments are long this is set to true so they can be shown in a separate page
     * @return string
     */
    public function view_summary(stdClass $submission, &$showviewlink) {
        global $DB;

        $showviewlink = false;
        $instance = $this->assignment->get_instance();
        if ($instance->teamsubmission) {
            $conditions = ['assignment' => $instance->id, 'groupid' => $submission->groupid];
        } else {
            $conditions = ['assignment' => $submission->assignment, 'userid' => $submission->userid];
        }
        $filename = $DB->get_field('assignsubmission_random', 'file_assignment', $conditions);
        if (!$filename) {
            return '';
        }

        $urlassignment = $this->get_file_url(ASSIGNSUBMISSION_RANDOM_FILEAREA_IN, $filename);
        $context = $this->assignment->get_context();
        if (!has_capability('mod/assign:grade', $context)) {
            return '<a href="' . s($urlassignment) . '">' . s($filename) . '</a>';
        }

        $link = '<ul><li>' . get_string('responsefilesassignment', 'assignsubmission_random') .
            '<a href="' . s($urlassignment) . '" target="_blank">' . s($filename) . '</a></li>';
        // Show the solution if a solution file with the same name exists.
        $fs = get_file_storage();
        if ($fs->file_exists($context->id, 'assignsubmission_random', ASSIGNSUBMISSION_RANDOM_FILEAREA_OUT, 0, '/', $filename)) {
            $urlsolution = $this->get_file_url(ASSIGNSUBMISSION_RANDOM_FILEAREA_OUT, $filename);
            $link .= '<li>' . get_string('responsefilessolution', 'assignsubmission_random') .
                '<a href="' . s($urlsolution) . '" target="_blank">' . s($filename) . '</a></li>';
        }
        $link .= '</ul>';
        return $link;
    }

    /**
     * The assignment has been deleted - cleanup
     *
     * @return bool
     */
    public function delete_instance() {
        global $DB;
        // Throws an exception on failure.
        $DB->delete_records('assignsubmission_random', ['assignment' => $this->assignment->get_instance()->id]);

        return true;
    }

    /**
     * Always return false because only active if exist submission
     * @param stdClass $submission
     * @return bool
     */
    public function is_empty(stdClass $submission) {
        return false;
    }

    /**
     * The submission view xxx plugin has no submission component per se so should not be counted
     * when determining whether to show the edit submission link.
     * @return boolean
     */
    public function allow_submissions() {
        return false;
    }

    /**
     * Check if the submission plugin is open for submissions by a user
     * @param int $userid user ID
     * @return bool|string 'true' if OK to proceed with submission, otherwise a
     *                        a message to display to the user
     */
    public function is_open($userid = 0) {
        return true;
    }

    /**
     * Get a list of file areas associated with the plugin configuration.
     * This is used for backup/restore.
     *
     * @return array names of the fileareas, can be an empty array
     */
    public function get_config_file_areas() {
        return ['outputfiles', 'inputfiles'];
    }
}
