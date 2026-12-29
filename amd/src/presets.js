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
 * Starting templates for the board editor (step E4).
 *
 * Each sets the board type (and ranges where it needs them), the elements,
 * the marking rules and, where it uses them, the variables. Names and
 * descriptions are the strings preset_{key} and preset_{key}_desc. Every
 * template's model answer scores 100%.
 *
 * @module     qtype_graph/presets
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

export default [
    {
        key: 'barchart',
        board: {type: 'bar', ymin: 0, ymax: 10, ystep: 1, snap: 1, xlabel: 'Pet', ylabel: 'Number of pupils'},
        elements: [
            {kind: 'bars', id: 'b', label: '', categories: ['Cat', 'Dog', 'Fish', 'Rabbit'], start: [0, 0, 0, 0],
                answer: [6, 8, 3, 5]},
        ],
        rules: [
            {type: 'bar_heights', config: {element: 'b', heights: [6, null, null, null]}},
            {type: 'bar_heights', config: {element: 'b', heights: [null, 8, null, null]}},
            {type: 'bar_heights', config: {element: 'b', heights: [null, null, 3, null]}},
            {type: 'bar_heights', config: {element: 'b', heights: [null, null, null, 5]}},
        ],
    },
    {
        key: 'completebars',
        board: {type: 'bar', ymin: 0, ymax: 20, ystep: 2, snap: 1, xlabel: 'Day', ylabel: 'Books borrowed'},
        elements: [
            {kind: 'bars', id: 'b', label: '', categories: ['Mon', 'Tue', 'Wed', 'Thu', 'Fri'], start: [12, 7, 0, 0, 0],
                fixed: [0, 1], answer: [12, 7, 15, 9, 4]},
        ],
        rules: [
            {type: 'bar_heights', config: {element: 'b', heights: [null, null, 15, null, null]}},
            {type: 'bar_heights', config: {element: 'b', heights: [null, null, null, 9, null]}},
            {type: 'bar_heights', config: {element: 'b', heights: [null, null, null, null, 4]}},
        ],
    },
    {
        key: 'markvalue',
        board: {type: 'numberline', xmin: -5, xmax: 5, xstep: 1, snap: 0.5, xlabel: ''},
        elements: [
            {kind: 'point', id: 'a', label: 'A', answer: [2.5, 0]},
        ],
        rules: [
            {type: 'value_at', config: {element: 'a', value: 2.5}},
        ],
    },
    {
        key: 'inequality',
        board: {type: 'numberline', xmin: -5, xmax: 5, xstep: 1, snap: 1, xlabel: 'x'},
        elements: [
            {kind: 'interval', id: 'i', label: 'I', start: [[0, 'closed'], [1, 'closed']], answer: [[-2, 'open'], [3, 'closed']]},
        ],
        rules: [
            {type: 'interval_matches', config: {element: 'i', from: -2, from_closed: false, to: 3, to_closed: true}},
        ],
    },
    {
        key: 'plotline',
        elements: [
            {kind: 'point', id: 'a', label: 'A', answer: [0, -3]},
            {kind: 'point', id: 'b', label: 'B', answer: [2, 1]},
        ],
        rules: [
            {type: 'point_on_function', config: {element: 'a', expr: '2*x - 3'}},
            {type: 'point_on_function', config: {element: 'b', expr: '2*x - 3'}},
        ],
    },
    {
        key: 'drawline',
        elements: [
            {kind: 'line', id: 'l', label: 'L', style: 'line', start: [[-2, -2], [2, -2]], answer: [[0, 1], [1, 3]]},
        ],
        rules: [
            {type: 'line_matches', config: {element: 'l', slope: 2, intercept: 1}},
        ],
    },
    {
        key: 'roots',
        elements: [
            {kind: 'function', id: 'f', expr: 'x^2 - 4'},
            {kind: 'pointset', id: 's', label: 'R', min: 0, max: 4, answer: [[-2, 0], [2, 0]]},
        ],
        rules: [
            {type: 'points_unordered', config: {element: 's', targets: [[-2, 0], [2, 0]]}},
        ],
    },
    {
        key: 'vertex',
        elements: [
            {kind: 'function', id: 'f', expr: '(x - 1)^2 + 2'},
            {kind: 'point', id: 'v', label: 'V', answer: [1, 2]},
        ],
        rules: [
            {type: 'point_at', config: {element: 'v', x: 1, y: 2}},
        ],
    },
    {
        key: 'bestfit',
        elements: [
            {kind: 'fixedpoint', id: 'q1', at: [-6, -4]},
            {kind: 'fixedpoint', id: 'q2', at: [-4, -3]},
            {kind: 'fixedpoint', id: 'q3', at: [-2, -1]},
            {kind: 'fixedpoint', id: 'q4', at: [0, 0]},
            {kind: 'fixedpoint', id: 'q5', at: [2, 2]},
            {kind: 'fixedpoint', id: 'q6', at: [4, 2]},
            {kind: 'fixedpoint', id: 'q7', at: [6, 4]},
            {kind: 'line', id: 'l', label: 'L', style: 'line', start: [[-4, 6], [4, 6]], answer: [[0, 0], [5, 3.5]]},
        ],
        rules: [
            {type: 'line_matches', config: {element: 'l', slope: 0.7, intercept: 0, tol: 0.5}},
        ],
    },
    {
        key: 'randomline',
        variables: 'm = {-2, -1, 1, 2}\nc = [-4, 4]',
        numvariants: 10,
        elements: [
            {kind: 'point', id: 'a', label: 'A', answer: [0, 'c']},
            {kind: 'point', id: 'b', label: 'B', answer: [1, 'm + c']},
        ],
        rules: [
            {type: 'point_on_function', config: {element: 'a', expr: 'm*x + c'}},
            {type: 'point_on_function', config: {element: 'b', expr: 'm*x + c'}},
            {type: 'expression', config: {expr: 'a_x != b_x', elements: ['a', 'b']}},
        ],
    },
];
