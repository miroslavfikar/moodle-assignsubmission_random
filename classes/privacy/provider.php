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
 * Privacy provider for the random assignment submission plugin.
 *
 * @package   assignsubmission_random
 * @copyright 2026 KIRP FCHPT STU in Bratislava {@link http://kirp.chtf.stuba.sk}
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace assignsubmission_random\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use mod_assign\privacy\assign_plugin_request_data;
use mod_assign\privacy\useridlist;

/**
 * Privacy provider for the random assignment submission plugin.
 *
 * The plugin stores which assignment file was given to a user (or to a group
 * in team submissions). The record is created when the student first views
 * the assignment, possibly before any submission exists.
 *
 * @package   assignsubmission_random
 * @copyright 2026 KIRP FCHPT STU in Bratislava {@link http://kirp.chtf.stuba.sk}
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
        \core_privacy\local\metadata\provider,
        \mod_assign\privacy\assignsubmission_provider,
        \mod_assign\privacy\assignsubmission_user_provider {

    /**
     * Return meta data about this plugin.
     *
     * @param collection $collection A list of information to add to.
     * @return collection Return the collection after adding to it.
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('assignsubmission_random', [
            'assignment' => 'privacy:metadata:assignment',
            'userid' => 'privacy:metadata:userid',
            'groupid' => 'privacy:metadata:groupid',
            'file_assignment' => 'privacy:metadata:file_assignment',
            'date_save' => 'privacy:metadata:date_save',
        ], 'privacy:metadata:tablesummary');
        return $collection;
    }

    /**
     * Add contexts where the user was assigned a file, even without a submission.
     *
     * @param int $userid The user ID that we are finding contexts for.
     * @param contextlist $contextlist A context list to add sql and params to for contexts.
     */
    public static function get_context_for_userid_within_submission(int $userid, contextlist $contextlist) {
        $sql = "SELECT ctx.id
                  FROM {course_modules} cm
                  JOIN {modules} m ON cm.module = m.id AND m.name = :modulename
                  JOIN {assign} a ON cm.instance = a.id
                  JOIN {context} ctx ON cm.id = ctx.instanceid AND ctx.contextlevel = :contextlevel
                  JOIN {assignsubmission_random} r ON r.assignment = a.id
                 WHERE r.userid = :userid";
        $params = [
            'modulename' => 'assign',
            'contextlevel' => CONTEXT_MODULE,
            'userid' => $userid,
        ];
        $contextlist->add_from_sql($sql, $params);
    }

    /**
     * The plugin stores no data about teachers.
     *
     * @param useridlist $useridlist An object for obtaining user IDs of students.
     */
    public static function get_student_user_ids(useridlist $useridlist) {
        // Nothing to add.
    }

    /**
     * Add users who were assigned a file in this context.
     *
     * @param userlist $userlist The userlist object.
     */
    public static function get_userids_from_context(userlist $userlist) {
        $context = $userlist->get_context();
        if ($context->contextlevel != CONTEXT_MODULE) {
            return;
        }
        $sql = "SELECT r.userid
                  FROM {course_modules} cm
                  JOIN {modules} m ON cm.module = m.id AND m.name = :modulename
                  JOIN {assignsubmission_random} r ON r.assignment = cm.instance
                 WHERE cm.id = :cmid AND r.userid > 0";
        $params = [
            'modulename' => 'assign',
            'cmid' => $context->instanceid,
        ];
        $userlist->add_from_sql('userid', $sql, $params);
    }

    /**
     * Export the assigned file name for a submission.
     *
     * @param assign_plugin_request_data $exportdata Data used to determine which context and user to export.
     */
    public static function export_submission_user_data(assign_plugin_request_data $exportdata) {
        global $DB;

        // Data is not exported for teachers.
        if ($exportdata->get_user() != null) {
            return;
        }

        $submission = $exportdata->get_pluginobject();
        $assign = $exportdata->get_assign();
        if ($assign->get_instance()->teamsubmission && !empty($submission->groupid)) {
            $conditions = ['assignment' => $exportdata->get_assignid(), 'groupid' => $submission->groupid];
        } else {
            $conditions = ['assignment' => $exportdata->get_assignid(), 'userid' => $submission->userid];
        }
        $record = $DB->get_record('assignsubmission_random', $conditions);
        if (!$record || empty($record->file_assignment)) {
            return;
        }

        $data = (object) [
            'file_assignment' => $record->file_assignment,
            'date_save' => transform::datetime($record->date_save),
        ];
        $path = array_merge($exportdata->get_subcontext(), [get_string('privacy:path', 'assignsubmission_random')]);
        writer::with_context($exportdata->get_context())->export_data($path, $data);
    }

    /**
     * Delete all data for the assignment in this context.
     *
     * @param assign_plugin_request_data $requestdata Information useful for deleting user data.
     */
    public static function delete_submission_for_context(assign_plugin_request_data $requestdata) {
        global $DB;
        $DB->delete_records('assignsubmission_random', ['assignment' => $requestdata->get_assign()->get_instance()->id]);
    }

    /**
     * Delete the record of the user. Group records (team submissions) are kept,
     * as they belong to the group, not to the individual user.
     *
     * @param assign_plugin_request_data $deletedata Details about the user and context to focus the deletion.
     */
    public static function delete_submission_for_userid(assign_plugin_request_data $deletedata) {
        global $DB;
        $DB->delete_records('assignsubmission_random', [
            'assignment' => $deletedata->get_assignid(),
            'userid' => $deletedata->get_user()->id,
        ]);
    }

    /**
     * Delete records of the given users in this context.
     *
     * @param assign_plugin_request_data $deletedata A class that contains the relevant information required for deletion.
     */
    public static function delete_submissions(assign_plugin_request_data $deletedata) {
        global $DB;

        $userids = $deletedata->get_userids();
        if (empty($userids)) {
            return;
        }
        [$sql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        $params['assignid'] = $deletedata->get_assignid();
        $DB->delete_records_select('assignsubmission_random', "assignment = :assignid AND userid $sql", $params);
    }
}
