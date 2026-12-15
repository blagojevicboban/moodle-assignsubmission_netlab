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
 * NetLab submission plugin for Moodle Assignments.
 *
 * @package    assignsubmission_netlab
 * @copyright  2026 Boban Blagojević
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */


/**
 * Library class for the NetLab submission plugin.
 *
 * @package    assignsubmission_netlab
 * @copyright  2026 Boban Blagojević
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class assign_submission_netlab extends assign_submission_plugin {
    /** @var string Name of the form field holding the serialized submission payload. */
    const FIELD = 'assignsubmission_netlab_data';

    /** @var int Maximum serialized submission size in bytes. */
    const MAX_BYTES = 524288;

    /**
     * Get the name of the submission plugin.
     *
     * @return string
     */
    public function get_name() {
        return get_string('pluginname', 'assignsubmission_netlab');
    }

    /**
     * Fetch the submission record from assignsubmission_netlab.
     *
     * @param int $submissionid
     * @return stdClass|false
     */
    private function get_record(int $submissionid) {
        global $DB;
        return $DB->get_record('assignsubmission_netlab', ['submission' => $submissionid]);
    }

    /**
     * Validate and count items in the submitted payload.
     *
     * @param string $raw
     * @return array [string $cleanpayload, int $count]
     */
    protected function parse_payload(string $raw): array {
        $trimmed = trim($raw);
        if ($trimmed === '' || strlen($trimmed) > self::MAX_BYTES) {
            return ['', 0];
        }
        $decoded = json_decode($trimmed, true);
        if (!is_array($decoded) || !is_array($decoded['devices'] ?? null)) {
            return ['', 0];
        }
        $count = count($decoded['devices']);
        return $count > 0 ? [$trimmed, $count] : ['', 0];
    }

    /**
     * Settings for this submission plugin in the assignment form.
     *
     * @param MoodleQuickForm $mform
     * @return void
     */
    public function get_settings(MoodleQuickForm $mform) {
        $mform->addElement(
            'text',
            'assignsubmission_netlab_preset',
            get_string('preset', 'assignsubmission_netlab'),
            ['size' => 30]
        );
        $mform->setType('assignsubmission_netlab_preset', PARAM_ALPHANUMEXT);
        $mform->addHelpButton('assignsubmission_netlab_preset', 'preset', 'assignsubmission_netlab');
        $mform->setDefault('assignsubmission_netlab_preset', (string) ($this->get_config('preset') ?: 'basic_lan'));
        $mform->hideIf('assignsubmission_netlab_preset', 'assignsubmission_netlab_enabled', 'notchecked');

        $mform->addElement(
            'advcheckbox',
            'assignsubmission_netlab_showpresets',
            get_string('showpresets', 'assignsubmission_netlab')
        );
        $mform->addHelpButton('assignsubmission_netlab_showpresets', 'showpresets', 'assignsubmission_netlab');
        $mform->setDefault('assignsubmission_netlab_showpresets', (int) $this->get_config('showpresets'));
        $mform->hideIf('assignsubmission_netlab_showpresets', 'assignsubmission_netlab_enabled', 'notchecked');
    }

    /**
     * Save the settings for the NetLab submission plugin.
     *
     * @param stdClass $data
     * @return bool
     */
    public function save_settings(stdClass $data) {
        $this->set_config('preset', trim((string) ($data->assignsubmission_netlab_preset ?? 'basic_lan')));
        $this->set_config('showpresets', empty($data->assignsubmission_netlab_showpresets) ? 0 : 1);
        return true;
    }

    /**
     * Add form elements for the student submission editor.
     *
     * @param mixed $submission
     * @param MoodleQuickForm $mform
     * @param stdClass $data
     * @return bool
     */
    public function get_form_elements($submission, MoodleQuickForm $mform, stdClass $data) {
        global $PAGE;
        $stored = '';
        if ($submission) {
            $rec = $this->get_record((int) $submission->id);
            if ($rec && !empty($rec->payload)) {
                $stored = (string) $rec->payload;
            }
        }
        $mform->addElement('hidden', self::FIELD, $stored);
        $mform->setType(self::FIELD, PARAM_RAW);
        $hostid = 'assignsubmission_netlab_editor_' . ($submission ? (int) $submission->id : 0);
        $mform->addElement(
            'static',
            'assignsubmission_netlab_host',
            get_string('submissionlabel', 'assignsubmission_netlab'),
            html_writer::div('', 'assignsubmission_netlab_container', ['id' => $hostid])
        );
        $args = [
            $hostid,
            self::FIELD,
            (string) ($this->get_config('preset') ?: 'basic_lan'),
            !empty($this->get_config('showpresets')),
        ];
        $PAGE->requires->js_call_amd('assignsubmission_netlab/editor', 'initEditor', $args);
        return true;
    }

    /**
     * Save the student's submission.
     *
     * @param stdClass $submission
     * @param stdClass $data
     * @return bool
     */
    public function save(stdClass $submission, stdClass $data) {
        global $DB;
        $raw = (string) ($data->{self::FIELD} ?? '');
        [$payload, $count] = $this->parse_payload($raw);
        $existing = $this->get_record((int) $submission->id);
        if ($existing) {
            $existing->payload = $payload;
            $existing->summarycount = $count;
            return $DB->update_record('assignsubmission_netlab', $existing);
        }
        $rec = (object) [
            'assignment' => (int) $this->assignment->get_instance()->id,
            'submission' => (int) $submission->id,
            'payload' => $payload,
            'summarycount' => $count,
        ];
        return $DB->insert_record('assignsubmission_netlab', $rec) > 0;
    }

    /**
     * Short summary in the grading table (links to the full interactive view).
     *
     * @param stdClass $submission
     * @param bool $showviewlink
     * @return string
     */
    public function view_summary(stdClass $submission, &$showviewlink) {
        $rec = $this->get_record((int) $submission->id);
        if (!$rec || empty($rec->payload) || (int) $rec->summarycount === 0) {
            return '';
        }
        $showviewlink = true;
        return get_string('summarycount', 'assignsubmission_netlab', (int) $rec->summarycount);
    }

    /**
     * Full interactive view for the teacher (in Grader) and the student.
     *
     * @param stdClass $submission
     * @return string
     */
    public function view(stdClass $submission) {
        global $PAGE;
        $rec = $this->get_record((int) $submission->id);
        if (!$rec || empty($rec->payload)) {
            return '';
        }
        $hostid = 'assignsubmission_netlab_view_' . (int) $submission->id;
        $args = [
            $hostid,
            (string) $rec->payload,
        ];
        $PAGE->requires->js_call_amd('assignsubmission_netlab/editor', 'initViewer', $args);
        return html_writer::div('', 'assignsubmission_netlab_container', ['id' => $hostid]);
    }

    /**
     * Whether the submission is empty.
     *
     * @param stdClass $submission
     * @return bool
     */
    public function is_empty(stdClass $submission) {
        $rec = $this->get_record((int) $submission->id);
        return !$rec || empty($rec->payload) || (int) $rec->summarycount === 0;
    }

    /**
     * Copy submission data to a new attempt.
     *
     * @param stdClass $sourcesubmission
     * @param stdClass $destsubmission
     * @return bool
     */
    public function copy_submission(stdClass $sourcesubmission, stdClass $destsubmission) {
        global $DB;
        $rec = $this->get_record((int) $sourcesubmission->id);
        if ($rec) {
            unset($rec->id);
            $rec->submission = (int) $destsubmission->id;
            $DB->insert_record('assignsubmission_netlab', $rec);
        }
        return true;
    }

    /**
     * Remove a single submission record.
     *
     * @param stdClass $submission
     * @return bool
     */
    public function remove(stdClass $submission) {
        global $DB;
        $DB->delete_records('assignsubmission_netlab', ['submission' => (int) $submission->id]);
        return true;
    }

    /**
     * Delete all records when the assignment instance is deleted.
     *
     * @return bool
     */
    public function delete_instance() {
        global $DB;
        $DB->delete_records('assignsubmission_netlab', ['assignment' => (int) $this->assignment->get_instance()->id]);
        return true;
    }
}
