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
 * Attach the interactive board to a graph question.
 *
 * The coordinate inputs rendered by PHP are the response fields. This module
 * keeps them and the drawing in sync both ways.
 *
 * @module     qtype_graph/question
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Model from 'qtype_graph/engine';
import SvgRenderer from 'qtype_graph/renderer/svg';
import {getStrings} from 'core/str';

/**
 * Pick the renderer class. JSXGraph arrives in phase 2; until then SVG is used.
 *
 * @param {string} name
 * @returns {Function}
 */
const rendererFor = (name) => {
    if (name !== 'svg') {
        window.console.info(`qtype_graph: renderer "${name}" not available yet, using SVG.`);
    }
    return SvgRenderer;
};

/**
 * Initialise one question.
 *
 * @param {string} containerid id of the .qtype_graph div
 */
export const init = async(containerid) => {
    const container = document.getElementById(containerid);
    if (!container || container.dataset.initialised) {
        return;
    }
    container.dataset.initialised = '1';
    const config = JSON.parse(container.dataset.config);
    const inputs = {};
    container.querySelectorAll('[data-field]').forEach((input) => {
        inputs[input.dataset.field] = input;
    });
    const readValues = () => Object.fromEntries(Object.entries(inputs).map(([k, input]) => [k, input.value]));

    const [addpoint, removepoint, pointat, draggable, closed, open, inf, barvalue] = await getStrings([
        {key: 'addpoint', component: 'qtype_graph'},
        {key: 'removepoint', component: 'qtype_graph'},
        {key: 'pointat', component: 'qtype_graph', param: {label: '%L', x: '%X', y: '%Y'}},
        {key: 'draggablepoint', component: 'qtype_graph'},
        {key: 'intervalend_closed', component: 'qtype_graph'},
        {key: 'intervalend_open', component: 'qtype_graph'},
        {key: 'intervalend_inf', component: 'qtype_graph'},
        {key: 'barvalue', component: 'qtype_graph', param: {label: '%L', value: '%V'}},
    ]);

    const model = new Model(config);
    model.load(readValues());
    const announcer = container.querySelector('[data-region="announce"]');
    const Renderer = rendererFor(config.renderer);
    const renderer = new Renderer(container.querySelector('[data-region="board"]'), model, {
        readonly: config.readonly,
        models: config.elements.filter((e) => e.interactive && e.model),
        strings: {addpoint, removepoint, draggable, ends: {closed, open, inf}},
        describe: (label, x, y) => pointat.replace('%L', label).replace('%X', x).replace('%Y', y),
        describeValue: (label, value) => barvalue.replace('%L', label).replace('%V', value),
        announce: (text) => {
            announcer.textContent = text;
        },
        onChange: (id) => {
            Object.entries(model.fieldsFor(id)).forEach(([field, value]) => {
                if (inputs[field] && inputs[field].value !== value) {
                    inputs[field].value = value;
                    inputs[field].dispatchEvent(new Event('change', {bubbles: true}));
                }
            });
        },
    });
    renderer.render();

    if (!config.readonly) {
        // Typing in the coordinate table moves the drawing.
        container.querySelector('[data-region="coords"]').addEventListener('input', () => {
            model.load(readValues());
            renderer.renderDynamic();
        });
    }
};
