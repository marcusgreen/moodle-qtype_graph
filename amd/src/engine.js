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
 * Board state for graph questions.
 *
 * Framework agnostic: no Moodle imports, so the same code can be bundled
 * for the Moodle App. Field names must match the PHP element classes.
 *
 * @module     qtype_graph/engine
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Round to a multiple of step, avoiding float noise.
 *
 * @param {number} value
 * @param {number} step 0 for no snapping
 * @returns {number}
 */
export const snap = (value, step) => {
    if (!step) {
        return Math.round(value * 1e6) / 1e6;
    }
    return parseFloat((Math.round(value / step) * step).toFixed(10));
};

/**
 * Parse a field value.
 *
 * @param {string|undefined} value
 * @returns {number|null}
 */
const num = (value) => {
    if (value === undefined || value === null || String(value).trim() === '') {
        return null;
    }
    const n = Number(value);
    return Number.isFinite(n) ? n : null;
};

/**
 * One interactive element's state.
 *
 * points holds [x, y] or null (in the tray) for each handle.
 */
class Item {
    /**
     * @param {object} def element definition from the server
     */
    constructor(def) {
        this.def = def;
        this.touched = false;
        if (def.kind === 'point') {
            this.points = [def.start ? [...def.start] : null];
        } else if (def.kind === 'line') {
            this.points = def.start ? def.start.map((p) => [...p]) : [null, null];
        } else if (def.kind === 'bars') {
            // Bar i stands at x = i + 1; only its height moves. Fixed bars do not move at all.
            this.points = (def.start || def.categories.map(() => 0)).map((h, i) => [i + 1, h]);
            this.fixed = new Set(def.fixed || []);
        } else if (def.kind === 'interval') {
            // Ends are [x, type]; type is closed, open or inf. Positions are [x, 0].
            this.points = def.start ? def.start.map(([x]) => [x, 0]) : [null, null];
            this.ends = def.start ? def.start.map(([, end]) => end) : ['closed', 'closed'];
        } else {
            this.points = (def.start || []).map((p) => [...p]);
        }
    }

    /**
     * Response field names for handle i.
     *
     * @param {number} i
     * @returns {string[]} [xfield, yfield]
     */
    fieldNames(i) {
        if (this.def.kind === 'point') {
            return [`${this.def.id}_x`, `${this.def.id}_y`];
        }
        return [`${this.def.id}_x${i}`, `${this.def.id}_y${i}`];
    }

    /**
     * Load state from response fields. Untouched fields keep start positions.
     *
     * @param {object} fields field => value
     */
    load(fields) {
        if (this.def.kind === 'bars') {
            this.points.forEach((p, i) => {
                const h = this.fixed.has(i) ? null : num(fields[`${this.def.id}_y${i}`]);
                if (h !== null) {
                    this.points[i] = [i + 1, h];
                    this.touched = true;
                }
            });
            return;
        }
        if (this.def.kind === 'interval') {
            const ends = [0, 1].map((i) => fields[`${this.def.id}_e${i}`]);
            const xs = [0, 1].map((i) => num(fields[`${this.def.id}_x${i}`]));
            if (xs.every((x) => x !== null) && ends.every((e) => ['closed', 'open', 'inf'].includes(e))) {
                this.points = xs.map((x) => [x, 0]);
                this.ends = ends;
                this.touched = true;
            }
            return;
        }
        if (this.def.kind === 'pointset') {
            const n = num(fields[`${this.def.id}_n`]);
            if (n === null) {
                return;
            }
            this.points = [];
            for (let i = 0; i < Math.min(n, this.def.max); i++) {
                const [xf, yf] = this.fieldNames(i);
                const x = num(fields[xf]);
                const y = num(fields[yf]);
                if (x !== null && y !== null) {
                    this.points.push([x, y]);
                }
            }
            this.touched = true;
            return;
        }
        const loaded = this.points.map((p, i) => {
            const [xf, yf] = this.fieldNames(i);
            const x = num(fields[xf]);
            const y = num(fields[yf]);
            return x === null || y === null ? null : [x, y];
        });
        if (loaded.some((p) => p !== null)) {
            this.points = loaded.map((p, i) => p || this.points[i]);
            this.touched = true;
        }
    }

    /**
     * Response fields for the current state. Blank until touched.
     *
     * @returns {object} field => string
     */
    toFields() {
        const fields = {};
        if (this.def.kind === 'bars') {
            this.points.forEach((p, i) => {
                if (!this.fixed.has(i)) {
                    fields[`${this.def.id}_y${i}`] = this.touched ? String(p[1]) : '';
                }
            });
            return fields;
        }
        if (this.def.kind === 'interval') {
            this.points.forEach((p, i) => {
                fields[`${this.def.id}_x${i}`] = this.touched && p ? String(p[0]) : '';
                fields[`${this.def.id}_e${i}`] = this.touched && p ? this.ends[i] : '';
            });
            return fields;
        }
        if (this.def.kind === 'pointset') {
            fields[`${this.def.id}_n`] = this.touched ? String(this.points.length) : '';
            for (let i = 0; i < this.def.max; i++) {
                const [xf, yf] = this.fieldNames(i);
                const p = this.touched ? this.points[i] : null;
                fields[xf] = p ? String(p[0]) : '';
                fields[yf] = p ? String(p[1]) : '';
            }
            return fields;
        }
        this.points.forEach((p, i) => {
            const [xf, yf] = this.fieldNames(i);
            fields[xf] = this.touched && p ? String(p[0]) : '';
            fields[yf] = this.touched && p ? String(p[1]) : '';
        });
        return fields;
    }
}

/**
 * The board model.
 */
export default class Model {
    /**
     * @param {object} config from qtype_graph_question::export_board()
     */
    constructor(config) {
        this.board = config.board;
        this.oned = (config.board.type || config.type) === 'numberline';
        this.bar = (config.board.type || config.type) === 'bar';
        if (this.bar) {
            // One unit of x per category, from the bars (as board::normalise() leaves x unused).
            const bars = config.elements.find((e) => e.kind === 'bars');
            const n = bars ? bars.categories.length : 1;
            this.board = {...config.board, xmin: 0.5, xmax: n + 0.5, xstep: 1};
        }
        this.fixed = config.elements.filter((e) => !e.interactive);
        this.items = new Map();
        config.elements.filter((e) => e.interactive).forEach((e) => this.items.set(e.id, new Item(e)));
    }

    /**
     * Load all items from response fields.
     *
     * @param {object} fields field => value
     */
    load(fields) {
        this.items.forEach((item) => item.load(fields));
    }

    /**
     * Fields for one item.
     *
     * @param {string} id
     * @returns {object}
     */
    fieldsFor(id) {
        return this.items.get(id).toFields();
    }

    /**
     * Snap and clamp a position to the board.
     *
     * @param {number} x
     * @param {number} y
     * @returns {number[]}
     */
    constrain(x, y) {
        const b = this.board;
        x = Math.min(b.xmax, Math.max(b.xmin, snap(x, b.snap)));
        // A number line has one dimension.
        y = this.oned ? 0 : Math.min(b.ymax, Math.max(b.ymin, snap(y, b.snap)));
        return [x, y];
    }

    /**
     * Move handle i of an item.
     *
     * @param {string} id
     * @param {number} i
     * @param {number} x
     * @param {number} y
     * @returns {boolean} whether anything changed
     */
    move(id, i, x, y) {
        const item = this.items.get(id);
        if (item.fixed && item.fixed.has(i)) {
            return false;
        }
        const p = this.constrain(x, y);
        if (item.def.kind === 'bars') {
            p[0] = i + 1;
        }
        // An axis can be held at a fixed value (editor: a coordinate set by a variable).
        const lock = item.def.lock;
        if (lock && lock.x !== null && lock.x !== undefined) {
            p[0] = lock.x;
        }
        if (lock && lock.y !== null && lock.y !== undefined) {
            p[1] = lock.y;
        }
        const old = item.points[i];
        if (old && old[0] === p[0] && old[1] === p[1] && item.touched) {
            return false;
        }
        item.points[i] = p;
        if (item.ends && item.ends[i] === 'inf') {
            // Dragging an end that went on forever gives it a place again.
            item.ends[i] = 'closed';
        }
        if (item.def.kind === 'line' || item.def.kind === 'interval') {
            // Both handles must be on the board once the line is used.
            const other = 1 - i;
            if (!item.points[other]) {
                const b = this.board;
                const step = b.snap || b.xstep;
                item.points[other] = this.constrain(p[0] + step, p[1]);
            }
        }
        item.touched = true;
        return true;
    }

    /**
     * Move handle i by a number of grid steps.
     *
     * @param {string} id
     * @param {number} i
     * @param {number} dx steps in x
     * @param {number} dy steps in y
     * @returns {boolean}
     */
    nudge(id, i, dx, dy) {
        const item = this.items.get(id);
        const b = this.board;
        const p = item.points[i] || this.centre();
        return this.move(id, i, p[0] + dx * (b.snap || b.xstep), p[1] + dy * (b.snap || b.ystep));
    }

    /**
     * Centre of the board, snapped.
     *
     * @returns {number[]}
     */
    centre() {
        const b = this.board;
        return this.constrain((b.xmin + b.xmax) / 2, (b.ymin + b.ymax) / 2);
    }

    /**
     * Change an interval end to the next type: closed, open, goes on forever.
     * An end that goes on forever moves to the edge of the board on its side.
     *
     * @param {string} id
     * @param {number} i
     * @returns {string|null} the new end type, or null if not an interval end
     */
    cycleEnd(id, i) {
        const item = this.items.get(id);
        if (!item.ends || !item.points[i]) {
            return null;
        }
        const order = ['closed', 'open', 'inf'];
        item.ends[i] = order[(order.indexOf(item.ends[i]) + 1) % order.length];
        if (item.ends[i] === 'inf') {
            const other = item.points[1 - i];
            const left = other ? item.points[i][0] <= other[0] : true;
            item.points[i] = [left ? this.board.xmin : this.board.xmax, 0];
        }
        item.touched = true;
        return item.ends[i];
    }

    /**
     * Can a point be added to this set?
     *
     * @param {string} id
     * @returns {boolean}
     */
    canAdd(id) {
        const item = this.items.get(id);
        return item.def.kind === 'pointset' && item.points.length < item.def.max;
    }

    /**
     * Can point i be removed from this set?
     *
     * @param {string} id
     * @returns {boolean}
     */
    canRemove(id) {
        const item = this.items.get(id);
        return item.def.kind === 'pointset' && item.def.min < item.def.max && item.points.length > item.def.min;
    }

    /**
     * Add a point to a set.
     *
     * @param {string} id
     * @param {number} x
     * @param {number} y
     * @returns {number} index of the new point, or -1
     */
    add(id, x, y) {
        if (!this.canAdd(id)) {
            return -1;
        }
        const item = this.items.get(id);
        item.points.push(this.constrain(x, y));
        item.touched = true;
        return item.points.length - 1;
    }

    /**
     * Remove point i from a set.
     *
     * @param {string} id
     * @param {number} i
     * @returns {boolean}
     */
    remove(id, i) {
        if (!this.canRemove(id)) {
            return false;
        }
        const item = this.items.get(id);
        item.points.splice(i, 1);
        item.touched = true;
        return true;
    }
}
