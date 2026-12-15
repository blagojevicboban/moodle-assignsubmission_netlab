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
 * NetLab assignment submission editor and runnable read-only viewer.
 *
 * @module     assignsubmission_netlab/editor
 * @copyright  2026 Boban Blagojević
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
import {NetLabWorkspace} from 'filter_netlab/ui/workspace';
import {load as loadStrings} from 'filter_netlab/langload';

/**
 * Parse a NetLab topology JSON string or return null.
 *
 * @param {string} raw
 * @returns {Object|null}
 */
const parseTopology = (raw) => {
    if (!raw) {
        return null;
    }
    try {
        const obj = JSON.parse(raw);
        return obj && Array.isArray(obj.devices) ? obj : null;
    } catch (e) {
        return null;
    }
};

/**
 * Mount the interactive NetLab workspace inside the submission form.
 *
 * @param {string} hostId
 * @param {string} fieldName
 * @param {string} presetId
 * @param {boolean} showPresets
 */
export const initEditor = async(hostId, fieldName, presetId = 'basic_lan', showPresets = false) => {
    await loadStrings();
    const host = document.getElementById(hostId);
    const input = document.querySelector(`input[name="${fieldName}"]`);
    if (!host || !input) {
        return;
    }
    const saved = parseTopology(input.value);
    const opts = {
        readOnly: false,
        showPresets: Boolean(showPresets),
        onChange: (topology) => {
            input.value = JSON.stringify(topology);
        },
    };
    if (saved) {
        opts.topology = saved;
    } else {
        opts.preset = presetId || 'basic_lan';
    }
    const ws = new NetLabWorkspace(host, opts);
    if (!input.value && typeof ws.getTopologyJSON === 'function') {
        const json = ws.getTopologyJSON();
        input.value = typeof json === 'string' ? json : JSON.stringify(json);
    }
};

/**
 * Mount the runnable read-only NetLab viewer for grading and review.
 *
 * @param {string} hostId
 * @param {string} payload
 */
export const initViewer = async(hostId, payload) => {
    await loadStrings();
    const host = document.getElementById(hostId);
    const topology = parseTopology(payload);
    if (!host || !topology) {
        return;
    }
    new NetLabWorkspace(host, {
        topology,
        readOnly: true,
        showPresets: false,
    });
};
