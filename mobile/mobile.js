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
 * Moodle App handler for qtype_graph.
 *
 * Runs in the app's plugin sandbox, where "this" is the question component.
 * Extracts the question text and the coordinate inputs so the app can save
 * them. Mounting the SVG board needs the bundled engine (TODO).
 *
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/* global result */

const that = this;

result = {
    componentInit: function() {
        if (!this.question) {
            return that.CoreQuestionHelperProvider.showComponentError(this.onAbort);
        }
        const div = document.createElement('div');
        div.innerHTML = this.question.html;

        // Keep the question text plus the board container and coordinate table.
        const qtext = div.querySelector('.qtext');
        const graph = div.querySelector('.qtype_graph');
        if (!graph) {
            return that.CoreQuestionHelperProvider.showComponentError(this.onAbort);
        }
        const coords = graph.querySelector('details');
        if (coords) {
            coords.setAttribute('open', 'open');
        }
        this.question.text = (qtext ? qtext.innerHTML : '') + graph.outerHTML;

        this.questionRendered = function() {
            // TODO: mount qtype_graph engine + SVG renderer on .qtype_graph [data-region="board"].
        };
        return true;
    },
};

result;
