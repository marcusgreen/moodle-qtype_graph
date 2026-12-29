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
 * SVG renderer for graph questions.
 *
 * Framework agnostic like the engine. Every renderer implements:
 * constructor(container, model, options), render(), and destroy().
 *
 * @module     qtype_graph/renderer/svg
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

const NS = 'http://www.w3.org/2000/svg';

/** Drawing size of the plot area in SVG units. */
const SIZE = 500;

/** Margin round the plot area for tick labels. */
const MARGIN = 30;

/** Height of the plot area of a number line. */
const NUMBERLINE_HEIGHT = 80;

/** Height of the tray for unplaced points. */
const TRAY = 50;

/** Space between a movable bar's top and its height label, clear of the handle. */
const BAR_VALUE_GAP = 18;

/** How far, in pixels, the pointer must move before a press becomes a drag. */
const DRAG_THRESHOLD = 5;

/**
 * Create an SVG element.
 *
 * @param {string} tag
 * @param {object} attrs
 * @param {Element} [parent]
 * @returns {SVGElement}
 */
const el = (tag, attrs = {}, parent = null) => {
    const node = document.createElementNS(NS, tag);
    Object.entries(attrs).forEach(([k, v]) => node.setAttribute(k, v));
    if (parent) {
        parent.appendChild(node);
    }
    return node;
};

/** Marker colours, chosen to show clearly on white and differ in lightness. */
export const COLOURS = {
    red: '#c7254e',
    blue: '#0f6cbf',
    green: '#357a32',
    purple: '#6f42c1',
    orange: '#b35900',
    black: '#343a40',
};

/** Marker radius for each size. */
const SIZES = {small: 4, medium: 6, large: 9};

/**
 * Draw a marker of a given shape centred on (cx, cy).
 *
 * @param {SVGElement} parent
 * @param {string} shape circle|square|triangle|diamond|star|cross
 * @param {number} cx
 * @param {number} cy
 * @param {number} r radius: the shapes are sized to look about as big as a circle of this radius
 * @param {string} cls class
 * @returns {SVGElement}
 */
export const marker = (parent, shape, cx, cy, r, cls) => {
    const poly = (points) => el('path', {
        d: 'M' + points.map(([x, y]) => `${(cx + x).toFixed(2)},${(cy + y).toFixed(2)}`).join(' L') + ' Z',
        'class': cls,
    }, parent);
    switch (shape) {
        case 'square':
            return el('rect', {x: cx - r * 0.9, y: cy - r * 0.9, width: r * 1.8, height: r * 1.8, 'class': cls}, parent);
        case 'diamond':
            return poly([[0, -r * 1.3], [r * 1.3, 0], [0, r * 1.3], [-r * 1.3, 0]]);
        case 'triangle':
            return poly([[0, -r * 1.3], [r * 1.2, r * 0.85], [-r * 1.2, r * 0.85]]);
        case 'star': {
            const points = [];
            for (let i = 0; i < 10; i++) {
                const radius = i % 2 ? r * 0.65 : r * 1.45;
                const angle = Math.PI * i / 5 - Math.PI / 2;
                points.push([radius * Math.cos(angle), radius * Math.sin(angle)]);
            }
            return poly(points);
        }
        case 'infleft':
        case 'infright': {
            // An interval end that goes on forever: an arrowhead pointing off the board.
            const d = shape === 'infleft' ? -1 : 1;
            return poly([[d * r * 1.6, 0], [-d * r * 0.6, -r * 1.3], [-d * r * 0.6, r * 1.3]]);
        }
        case 'cross':
            return el('path', {
                d: `M${cx - r},${cy - r} L${cx + r},${cy + r} M${cx + r},${cy - r} L${cx - r},${cy + r}`,
                'class': `${cls} qtype_graph-shape-cross`,
                'stroke-width': Math.max(2, r * 0.6),
            }, parent);
        default:
            return el('circle', {cx, cy, r, 'class': cls}, parent);
    }
};

/**
 * Apply an element's colour to a marker or line. Inline style, so it wins over the stylesheet.
 *
 * @param {SVGElement} node
 * @param {string|undefined} colour key of COLOURS
 * @param {string} part fill or stroke
 */
const colourise = (node, colour, part) => {
    if (colour && COLOURS[colour]) {
        node.style[part] = COLOURS[colour];
    }
};

/**
 * Format a number for labels.
 *
 * @param {number} n
 * @returns {string}
 */
const fmt = (n) => String(parseFloat(n.toFixed(6)));

export default class SvgRenderer {
    /**
     * @param {HTMLElement} container where to draw
     * @param {Model} model board model
     * @param {object} options
     * @param {boolean} options.readonly
     * @param {Function} options.onChange called with an item id after a change
     * @param {Function} options.announce called with text for screen readers
     * @param {Function} options.describe (label, x, y) => accessible name
     * @param {Function} [options.describeValue] (category, height) => accessible name of a bar
     * @param {object} options.strings addpoint, removepoint
     * @param {Array} options.models element definitions with model answers, for review
     * @param {Array} [options.ghosts] element definitions with model positions, drawn faintly (editor)
     * @param {Function} [options.onBoardClick] (x, y) called for a click on empty board (editor)
     * @param {Function} [options.onSelect] (id, i) called when a handle is pressed or focused (editor)
     * @param {string} [options.selected] id of the selected item, highlighted (editor)
     */
    constructor(container, model, options) {
        this.container = container;
        this.model = model;
        this.options = options;
        this.drag = null;
        this.focusKey = null;
        const b = model.board;
        this.oned = b.type === 'numberline';
        this.bar = b.type === 'bar';
        /** Bar rectangles and value labels by handle key, so a drag can resize them as it goes. */
        this.barParts = {};
        this.plotH = this.oned ? NUMBERLINE_HEIGHT : SIZE;
        this.scaleX = SIZE / (b.xmax - b.xmin);
        this.scaleY = this.plotH / (b.ymax - b.ymin);
        this.hasTray = !options.readonly && [...model.items.values()].some((item) => item.points.some((p) => p === null));
        const height = this.plotH + 2 * MARGIN + (this.hasTray ? TRAY : 0);
        this.svg = el('svg', {
            viewBox: `0 0 ${SIZE + 2 * MARGIN} ${height}`,
            'class': 'qtype_graph-svg',
            role: 'group',
        });
        this.static = el('g', {'class': 'qtype_graph-static'}, this.svg);
        this.dynamic = el('g', {'class': 'qtype_graph-dynamic'}, this.svg);
        container.appendChild(this.svg);
        if (options.onBoardClick) {
            // Choose then click: a click on empty board, or Enter on the focused board, places at that point.
            this.svg.setAttribute('tabindex', '0');
            this.svg.setAttribute('aria-label', options.strings.board || '');
            this.svg.addEventListener('click', (e) => {
                if (this.justDragged || e.target.closest('.qtype_graph-handle')) {
                    this.justDragged = false;
                    return;
                }
                options.onBoardClick(...this.toWorld(e));
            });
            this.svg.addEventListener('keydown', (e) => {
                if (e.target === this.svg && e.key === 'Enter') {
                    e.preventDefault();
                    options.onBoardClick(...this.model.centre());
                }
            });
        }
        if (!options.readonly) {
            this.svg.addEventListener('pointermove', (e) => this.pointerMove(e));
            this.svg.addEventListener('pointerup', (e) => this.pointerUp(e));
            this.svg.addEventListener('pointercancel', (e) => this.pointerUp(e));
            this.addButtons();
        }
    }

    /**
     * World to SVG coordinates.
     *
     * @param {number[]} p [x, y]
     * @returns {number[]}
     */
    toPx([x, y]) {
        const b = this.model.board;
        return [MARGIN + (x - b.xmin) * this.scaleX, MARGIN + (b.ymax - y) * this.scaleY];
    }

    /**
     * Pointer event to world coordinates.
     *
     * @param {PointerEvent} e
     * @returns {number[]}
     */
    toWorld(e) {
        const pt = this.svg.createSVGPoint();
        pt.x = e.clientX;
        pt.y = e.clientY;
        const p = pt.matrixTransform(this.svg.getScreenCTM().inverse());
        const b = this.model.board;
        return [b.xmin + (p.x - MARGIN) / this.scaleX, b.ymax - (p.y - MARGIN) / this.scaleY];
    }

    /**
     * Draw everything.
     */
    render() {
        this.renderStatic();
        this.renderDynamic();
    }

    /**
     * Grid, axes and fixed elements.
     */
    renderStatic() {
        const g = this.static;
        g.replaceChildren();
        if (this.oned) {
            this.renderNumberLine(g);
        } else if (this.bar) {
            this.renderBarAxes(g);
        } else {
            this.renderAxes(g);
        }

        this.model.fixed.forEach((def) => {
            if (def.kind === 'bars' && def.heights) {
                // Editor only: bars whose heights use variables, drawn but not draggable.
                def.heights.forEach((h, i) => this.drawBar(def, i, h, g, 'qtype_graph-bar qtype_graph-locked'));
            } else if (def.kind === 'function' && def.points) {
                colourise(this.drawCurve(def.points, g), def.colour, 'stroke');
            } else if (def.kind === 'fixedline' && def.points) {
                // Editor only: a line whose ends use variables, drawn but not draggable.
                this.drawLine(def.style, def.points[0], def.points[1], g, 'qtype_graph-line qtype_graph-locked');
            } else if (def.kind === 'fixedpoint' && def.at) {
                const [px, py] = this.toPx(def.at);
                const r = def.locked ? 6 : SIZES[def.size] || SIZES.small;
                const m = marker(g, def.shape, px, py, r,
                    'qtype_graph-fixedpoint' + (def.locked ? ' qtype_graph-locked' : ''));
                if (!def.locked) {
                    colourise(m, def.colour, def.shape === 'cross' ? 'stroke' : 'fill');
                }
                if (def.label) {
                    el('text', {x: px + r + 2, y: py - r - 2, 'class': 'qtype_graph-label'}, g).textContent = def.label;
                }
            }
        });

        (this.options.ghosts || []).forEach((def) => this.drawModel(def, g, 'qtype_graph-ghost'));
        (this.options.models || []).forEach((def) => this.drawModel(def, g));
    }

    /**
     * Grid and axes of a cartesian board.
     *
     * @param {SVGElement} g
     */
    renderAxes(g) {
        const b = this.model.board;
        const [left, top] = this.toPx([b.xmin, b.ymax]);
        const [right, bottom] = this.toPx([b.xmax, b.ymin]);
        el('rect', {x: left, y: top, width: right - left, height: bottom - top, 'class': 'qtype_graph-plot'}, g);

        const xticks = [];
        for (let x = Math.ceil(b.xmin / b.xstep) * b.xstep; x <= b.xmax + 1e-9; x += b.xstep) {
            xticks.push(x);
        }
        const yticks = [];
        for (let y = Math.ceil(b.ymin / b.ystep) * b.ystep; y <= b.ymax + 1e-9; y += b.ystep) {
            yticks.push(y);
        }
        if (b.grid) {
            xticks.forEach((x) => {
                const [px] = this.toPx([x, 0]);
                el('line', {x1: px, y1: top, x2: px, y2: bottom, 'class': 'qtype_graph-grid'}, g);
            });
            yticks.forEach((y) => {
                const [, py] = this.toPx([0, y]);
                el('line', {x1: left, y1: py, x2: right, y2: py, 'class': 'qtype_graph-grid'}, g);
            });
        }
        // Axes sit at zero when it is on the board, otherwise along the edge.
        const ax = Math.min(b.xmax, Math.max(b.xmin, 0));
        const ay = Math.min(b.ymax, Math.max(b.ymin, 0));
        const [axpx, aypx] = this.toPx([ax, ay]);
        el('line', {x1: left, y1: aypx, x2: right, y2: aypx, 'class': 'qtype_graph-axis'}, g);
        el('line', {x1: axpx, y1: top, x2: axpx, y2: bottom, 'class': 'qtype_graph-axis'}, g);
        xticks.filter((x) => Math.abs(x) > 1e-9).forEach((x) => {
            const [px] = this.toPx([x, ay]);
            el('text', {x: px, y: aypx + 14, 'class': 'qtype_graph-tick', 'text-anchor': 'middle'}, g).textContent = fmt(x);
        });
        yticks.filter((y) => Math.abs(y) > 1e-9).forEach((y) => {
            const [, py] = this.toPx([ax, y]);
            el('text', {x: axpx - 4, y: py + 4, 'class': 'qtype_graph-tick', 'text-anchor': 'end'}, g).textContent = fmt(y);
        });
        // One 0 where the axes cross, when both axes are at zero.
        if (ax === 0 && ay === 0) {
            el('text', {x: axpx - 4, y: aypx + 14, 'class': 'qtype_graph-tick', 'text-anchor': 'end'}, g).textContent = '0';
        }
        el('text', {x: right, y: aypx - 6, 'class': 'qtype_graph-axislabel', 'text-anchor': 'end'}, g).textContent = b.xlabel;
        el('text', {x: axpx + 6, y: top + 12, 'class': 'qtype_graph-axislabel'}, g).textContent = b.ylabel;
    }

    /**
     * A number line: one axis with arrows at both ends and numbered ticks.
     *
     * @param {SVGElement} g
     */
    renderNumberLine(g) {
        const b = this.model.board;
        const [left, y0] = this.toPx([b.xmin, 0]);
        const [right] = this.toPx([b.xmax, 0]);
        el('line', {x1: left - 14, y1: y0, x2: right + 14, y2: y0, 'class': 'qtype_graph-axis'}, g);
        el('path', {d: `M${left - 22},${y0} l10,-6 l0,12 Z`, 'class': 'qtype_graph-arrow'}, g);
        el('path', {d: `M${right + 22},${y0} l-10,-6 l0,12 Z`, 'class': 'qtype_graph-arrow'}, g);
        for (let x = Math.ceil(b.xmin / b.xstep) * b.xstep; x <= b.xmax + 1e-9; x += b.xstep) {
            const [px] = this.toPx([x, 0]);
            el('line', {x1: px, y1: y0 - 7, x2: px, y2: y0 + 7, 'class': 'qtype_graph-axis'}, g);
            el('text', {x: px, y: y0 + 24, 'class': 'qtype_graph-tick', 'text-anchor': 'middle'}, g)
                .textContent = fmt(Math.abs(x) < 1e-9 ? 0 : x);
        }
        if (b.xlabel) {
            el('text', {x: right + 20, y: y0 - 12, 'class': 'qtype_graph-axislabel', 'text-anchor': 'end'}, g)
                .textContent = b.xlabel;
        }
    }

    /**
     * The bars element on this board, interactive or fixed (it carries the categories).
     *
     * @returns {object|null} its definition
     */
    barsDef() {
        const item = [...this.model.items.values()].find((it) => it.def.kind === 'bars');
        return item ? item.def : this.model.fixed.find((d) => d.kind === 'bars') || null;
    }

    /**
     * Height bars grow from: 0, or the nearest edge of the board if 0 is off it.
     *
     * @returns {number}
     */
    barBase() {
        const b = this.model.board;
        return Math.min(b.ymax, Math.max(b.ymin, 0));
    }

    /**
     * Axes of a bar chart: a numbered y axis with grid lines, and the category names along x.
     *
     * @param {SVGElement} g
     */
    renderBarAxes(g) {
        const b = this.model.board;
        const [left, top] = this.toPx([b.xmin, b.ymax]);
        const [right, bottom] = this.toPx([b.xmax, b.ymin]);
        el('rect', {x: left, y: top, width: right - left, height: bottom - top, 'class': 'qtype_graph-plot'}, g);
        for (let y = Math.ceil(b.ymin / b.ystep) * b.ystep; y <= b.ymax + 1e-9; y += b.ystep) {
            const [, py] = this.toPx([b.xmin, y]);
            if (b.grid) {
                el('line', {x1: left, y1: py, x2: right, y2: py, 'class': 'qtype_graph-grid'}, g);
            }
            el('text', {x: left - 4, y: py + 4, 'class': 'qtype_graph-tick', 'text-anchor': 'end'}, g)
                .textContent = fmt(Math.abs(y) < 1e-9 ? 0 : y);
        }
        const [, basepx] = this.toPx([b.xmin, this.barBase()]);
        el('line', {x1: left, y1: basepx, x2: right, y2: basepx, 'class': 'qtype_graph-axis'}, g);
        el('line', {x1: left, y1: top, x2: left, y2: bottom, 'class': 'qtype_graph-axis'}, g);
        const def = this.barsDef();
        (def ? def.categories : []).forEach((name, i) => {
            const [px] = this.toPx([i + 1, 0]);
            el('text', {x: px, y: bottom + 14, 'class': 'qtype_graph-tick', 'text-anchor': 'middle'}, g).textContent = name;
        });
        if (b.xlabel) {
            el('text', {x: (left + right) / 2, y: bottom + 28, 'class': 'qtype_graph-axislabel', 'text-anchor': 'middle'}, g)
                .textContent = b.xlabel;
        }
        if (b.ylabel) {
            el('text', {x: left, y: top - 8, 'class': 'qtype_graph-axislabel'}, g).textContent = b.ylabel;
        }
    }

    /**
     * Position of bar i at height h, in SVG units.
     *
     * @param {object} def bars definition
     * @param {number} i
     * @param {number} h
     * @returns {object} x, y, width, height
     */
    barBox(def, i, h) {
        const width = this.scaleX * (def.touching ? 1 : 0.6);
        const [cx, py] = this.toPx([i + 1, h]);
        const [, basepx] = this.toPx([i + 1, this.barBase()]);
        return {x: cx - width / 2, y: Math.min(py, basepx), width, height: Math.abs(basepx - py)};
    }

    /**
     * Draw bar i.
     *
     * @param {object} def bars definition
     * @param {number} i
     * @param {number} h height
     * @param {SVGElement} g
     * @param {string} cls
     * @returns {SVGElement} the rectangle
     */
    drawBar(def, i, h, g, cls) {
        const rect = el('rect', {...this.barBox(def, i, h), 'class': cls}, g);
        return rect;
    }

    /**
     * Move a bar's rectangle and value label to a new height during a drag.
     *
     * @param {string} key handle key
     * @param {object} def bars definition
     * @param {number} i
     * @param {number} h
     */
    resizeBar(key, def, i, h) {
        const parts = this.barParts[key];
        if (!parts) {
            return;
        }
        const box = this.barBox(def, i, h);
        Object.entries(box).forEach(([k, v]) => parts.rect.setAttribute(k, v));
        parts.text.setAttribute('y', box.y - BAR_VALUE_GAP);
        parts.text.textContent = fmt(h);
    }

    /**
     * Accessible name of a handle at a position.
     *
     * @param {object} item engine item
     * @param {number} i handle index
     * @param {number[]} p position
     * @returns {string}
     */
    describeHandle(item, i, p) {
        const def = item.def;
        if (def.kind === 'bars') {
            const name = def.categories[i];
            return this.options.describeValue ? this.options.describeValue(name, p[1]) : `${name}: ${fmt(p[1])}`;
        }
        const label = def.kind === 'point' ? (def.label || def.id) : `${def.label || def.id}${i + 1}`;
        return this.options.describe(label, p[0], p[1]);
    }

    /**
     * The bar of an interval, with arrows for ends that go on forever.
     *
     * @param {Array} ends [[x, type], [x, type]]
     * @param {SVGElement} g
     * @param {string} cls
     * @returns {SVGElement} the bar
     */
    drawIntervalBar(ends, g, cls) {
        const b = this.model.board;
        const [lo, hi] = [...ends].sort((a, c) => a[0] - c[0]);
        const from = lo[1] === 'inf' ? b.xmin : lo[0];
        const to = hi[1] === 'inf' ? b.xmax : hi[0];
        const [x1, y] = this.toPx([from, 0]);
        const [x2] = this.toPx([to, 0]);
        const bar = el('line', {x1, y1: y, x2, y2: y, 'class': cls}, g);
        if (lo[1] === 'inf') {
            marker(g, 'infleft', x1, y, 6, cls + ' qtype_graph-intervalarrow');
        }
        if (hi[1] === 'inf') {
            marker(g, 'infright', x2, y, 6, cls + ' qtype_graph-intervalarrow');
        }
        return bar;
    }

    /**
     * Draw a sampled curve, breaking at gaps and off-board values.
     *
     * @param {Array} points [x, y] or null
     * @param {SVGElement} g
     * @returns {SVGElement} the path
     */
    drawCurve(points, g) {
        const b = this.model.board;
        const span = b.ymax - b.ymin;
        let d = '';
        let pen = false;
        points.forEach((p) => {
            if (!p || p[1] > b.ymax + span || p[1] < b.ymin - span) {
                pen = false;
                return;
            }
            const [px, py] = this.toPx(p);
            d += `${pen ? 'L' : 'M'}${px.toFixed(2)},${py.toFixed(2)} `;
            pen = true;
        });
        return el('path', {d, 'class': 'qtype_graph-curve', 'clip-path': `url(#${this.clipId()})`}, g);
    }

    /**
     * Draw a model answer for review, as hollow dashed marks.
     *
     * @param {object} def element with model value
     * @param {SVGElement} g
     * @param {string} cls class for the marks
     */
    drawModel(def, g, cls = 'qtype_graph-model') {
        if (!def.model) {
            return;
        }
        if (def.kind === 'bars') {
            def.model.forEach((h, i) => this.drawBar(def, i, h, g, cls));
            return;
        }
        if (def.kind === 'interval') {
            const ends = def.model.ends || def.model;
            this.drawIntervalBar(ends, g, cls);
            ends.filter(([, end]) => end !== 'inf').forEach(([x]) => {
                const [px, py] = this.toPx([x, 0]);
                marker(g, 'circle', px, py, 8, cls);
            });
            return;
        }
        const points = (def.kind === 'point' ? [def.model] : def.model).filter((p) => p);
        if (def.kind === 'line' && points.length === 2) {
            this.drawLine(def.style, points[0], points[1], g, cls);
        }
        const r = (SIZES[def.size] || SIZES.medium) + 2;
        points.forEach((p) => {
            const [px, py] = this.toPx(p);
            marker(g, def.shape, px, py, r, cls);
        });
    }

    /**
     * Draw a line, segment or ray through two points, clipped to the board.
     *
     * @param {string} style line|segment|ray
     * @param {number[]} p0
     * @param {number[]} p1
     * @param {SVGElement} g
     * @param {string} cls
     * @returns {SVGElement} the line
     */
    drawLine(style, p0, p1, g, cls) {
        const b = this.model.board;
        let a = p0;
        let z = p1;
        if (style !== 'segment') {
            const big = 4 * Math.max(b.xmax - b.xmin, b.ymax - b.ymin);
            const dx = p1[0] - p0[0];
            const dy = p1[1] - p0[1];
            const len = Math.hypot(dx, dy) || 1;
            z = [p0[0] + dx / len * big, p0[1] + dy / len * big];
            if (style === 'line') {
                a = [p0[0] - dx / len * big, p0[1] - dy / len * big];
            }
        }
        const [x1, y1] = this.toPx(a);
        const [x2, y2] = this.toPx(z);
        return el('line', {x1, y1, x2, y2, 'class': cls, 'clip-path': `url(#${this.clipId()})`}, g);
    }

    /**
     * Id of the clip path for the plot area, created on first use.
     *
     * @returns {string}
     */
    clipId() {
        if (!this.clip) {
            this.clip = `qtype_graph-clip-${Math.random().toString(36).slice(2)}`;
            const defs = el('defs', {}, this.svg);
            const cp = el('clipPath', {id: this.clip}, defs);
            el('rect', {x: MARGIN, y: MARGIN, width: SIZE, height: this.plotH}, cp);
        }
        return this.clip;
    }

    /**
     * Interactive elements.
     */
    renderDynamic() {
        const g = this.dynamic;
        g.replaceChildren();
        this.barParts = {};
        let trayx = MARGIN + 20;
        const trayy = this.plotH + 2 * MARGIN + TRAY / 2;
        this.model.items.forEach((item, id) => {
            const def = item.def;
            if (def.kind === 'line' && item.points[0] && item.points[1]) {
                colourise(this.drawLine(def.style, item.points[0], item.points[1], g, 'qtype_graph-line'), def.colour, 'stroke');
            }
            if (def.kind === 'bars') {
                item.points.forEach(([, h], i) => {
                    const fixed = item.fixed.has(i);
                    const rect = this.drawBar(def, i, h, g, 'qtype_graph-bar' + (fixed ? ' qtype_graph-barfixed' : ''));
                    if (!fixed) {
                        colourise(rect, def.colour, 'fill');
                    }
                    const box = this.barBox(def, i, h);
                    // The height above each bar, clear of the handle on bars that move.
                    const text = el('text', {x: box.x + box.width / 2, y: box.y - (fixed ? 6 : BAR_VALUE_GAP),
                        'class': 'qtype_graph-barvalue', 'text-anchor': 'middle'}, g);
                    text.textContent = fmt(h);
                    this.barParts[`${id}:${i}`] = {rect, text};
                });
                // Handles only for the bars students can move.
                item.points.forEach((p, i) => {
                    if (!item.fixed.has(i)) {
                        const [px, py] = this.toPx(p);
                        this.drawHandle(item, id, i, px, py, p, g);
                    }
                });
                return;
            }
            if (def.kind === 'interval' && item.points[0] && item.points[1]) {
                const ends = item.points.map((p, i) => [p[0], item.ends[i]]);
                colourise(this.drawIntervalBar(ends, g, 'qtype_graph-interval'), def.colour, 'stroke');
            }
            if (def.lock && item.points[0]) {
                // Guide along the axis the point can still move on.
                const [x, y] = item.points[0];
                const b = this.model.board;
                if (def.lock.x !== null && def.lock.x !== undefined) {
                    this.drawLine('segment', [x, b.ymin], [x, b.ymax], g, 'qtype_graph-axislock');
                } else if (def.lock.y !== null && def.lock.y !== undefined) {
                    this.drawLine('segment', [b.xmin, y], [b.xmax, y], g, 'qtype_graph-axislock');
                }
            }
            item.points.forEach((p, i) => {
                let px;
                let py;
                if (p) {
                    [px, py] = this.toPx(p);
                } else {
                    px = trayx;
                    py = trayy;
                    trayx += 40;
                }
                this.drawHandle(item, id, i, px, py, p, g);
            });
        });
        if (this.focusKey) {
            const node = g.querySelector(`[data-key="${this.focusKey}"]`);
            if (node) {
                node.focus();
            }
        }
        this.updateButtons();
    }

    /**
     * Draw one draggable handle.
     *
     * @param {object} item engine item
     * @param {string} id item id
     * @param {number} i handle index
     * @param {number} px
     * @param {number} py
     * @param {number[]|null} p world position, null when in the tray
     * @param {SVGElement} g
     */
    drawHandle(item, id, i, px, py, p, g) {
        const def = item.def;
        const label = def.kind === 'point' ? (def.label || def.id)
            : def.kind === 'bars' ? '' : `${def.label || def.id}${i + 1}`;
        const key = `${id}:${i}`;
        const h = el('g', {
            'class': 'qtype_graph-handle' + (p ? '' : ' qtype_graph-intray')
                + (this.options.selected === id ? ' qtype_graph-selected' : ''),
            'data-key': key,
            transform: `translate(${px},${py})`,
        }, g);
        const r = SIZES[def.size] || SIZES.medium;
        el('circle', {r: Math.max(14, r + 7), 'class': 'qtype_graph-hit'}, h);
        // Interval ends: filled (included), hollow (not included) or an arrow (goes on forever).
        const end = item.ends && p ? item.ends[i] : null;
        let shape = def.shape;
        let cls = 'qtype_graph-point';
        if (end === 'inf') {
            const other = item.points[1 - i];
            shape = other && p[0] > other[0] ? 'infright' : 'infleft';
        } else if (end === 'open') {
            shape = 'circle';
            cls += ' qtype_graph-open';
        } else if (end === 'closed') {
            shape = 'circle';
        }
        const m = marker(h, shape, 0, 0, r, cls);
        // The selected item keeps the stylesheet's highlight colour; tray points are hollow.
        if (this.options.selected !== id) {
            colourise(m, def.colour, shape === 'cross' || !p || end === 'open' ? 'stroke' : 'fill');
        }
        if (label) {
            el('text', {x: r + 3, y: -r - 3, 'class': 'qtype_graph-label'}, h).textContent = label;
        }
        const endText = end && this.options.strings.ends ? `, ${this.options.strings.ends[end]}` : '';
        h.setAttribute('aria-label', p ? this.describeHandle(item, i, p) + endText : label);
        if (this.options.readonly) {
            h.setAttribute('role', 'img');
            return;
        }
        h.setAttribute('tabindex', '0');
        h.setAttribute('role', 'button');
        h.setAttribute('aria-roledescription', this.options.strings.draggable || 'draggable point');
        h.addEventListener('pointerdown', (e) => {
            e.preventDefault();
            h.setPointerCapture(e.pointerId);
            this.drag = {id, i, node: h, key, x: e.clientX, y: e.clientY, started: false};
            this.focusKey = key;
            h.focus();
        });
        h.addEventListener('keydown', (e) => this.keyDown(e, id, i, key));
        h.addEventListener('focus', () => {
            this.focusKey = key;
            if (this.options.onSelect) {
                this.options.onSelect(id, i);
            }
        });
    }

    /**
     * Keyboard: arrows move a grid step (shift: 5), Enter places a tray point,
     * Delete removes a point from a variable set.
     *
     * @param {KeyboardEvent} e
     * @param {string} id
     * @param {number} i
     * @param {string} key
     */
    keyDown(e, id, i, key) {
        const step = e.shiftKey ? 5 : 1;
        const moves = {ArrowLeft: [-step, 0], ArrowRight: [step, 0], ArrowUp: [0, step], ArrowDown: [0, -step]};
        let changed = false;
        if (moves[e.key]) {
            changed = this.model.nudge(id, i, ...moves[e.key]);
        } else if (e.key === 'Enter' || e.key === ' ') {
            const item = this.model.items.get(id);
            if (!item.points[i]) {
                changed = this.model.move(id, i, ...this.model.centre());
            } else if (item.ends) {
                e.preventDefault();
                this.endChanged(id, i, this.model.cycleEnd(id, i));
                return;
            }
        } else if (e.key === 'Delete' || e.key === 'Backspace') {
            changed = this.model.remove(id, i);
            if (changed) {
                this.focusKey = null;
            }
        } else {
            return;
        }
        e.preventDefault();
        if (changed) {
            this.focusKey = this.focusKey ? key : null;
            this.changed(id, i);
        }
    }

    /**
     * Pointer moved: drag the active handle.
     *
     * @param {PointerEvent} e
     */
    pointerMove(e) {
        if (!this.drag) {
            return;
        }
        if (!this.drag.started) {
            if (Math.hypot(e.clientX - this.drag.x, e.clientY - this.drag.y) < DRAG_THRESHOLD) {
                return;
            }
            this.drag.started = true;
        }
        const [x, y] = this.toWorld(e);
        // Points stay in the tray until dragged onto the plot.
        if (y < this.model.board.ymin - (TRAY / 2) / this.scaleY && !this.model.items.get(this.drag.id).points[this.drag.i]) {
            return;
        }
        if (this.model.move(this.drag.id, this.drag.i, x, y)) {
            const p = this.model.items.get(this.drag.id).points[this.drag.i];
            const [px, py] = this.toPx(p);
            this.drag.node.setAttribute('transform', `translate(${px},${py})`);
            const def = this.model.items.get(this.drag.id).def;
            if (def.kind === 'bars') {
                this.resizeBar(this.drag.key, def, this.drag.i, p[1]);
            }
            this.drag.moved = true;
        }
    }

    /**
     * Pointer released: commit the drag.
     */
    pointerUp() {
        if (!this.drag) {
            return;
        }
        const {id, i, moved} = this.drag;
        this.drag = null;
        const item = this.model.items.get(id);
        if (!moved && item.ends && item.points[i]) {
            this.endChanged(id, i, this.model.cycleEnd(id, i));
            return;
        }
        if (moved) {
            // Swallow the click that ends a drag, but only that one.
            this.justDragged = true;
            setTimeout(() => {
                this.justDragged = false;
            }, 0);
            this.changed(id, i);
        }
    }

    /**
     * Redraw and report a change.
     *
     * @param {string} id
     * @param {number} i
     */
    changed(id, i) {
        this.renderDynamic();
        this.options.onChange(id);
        const item = this.model.items.get(id);
        const p = item.points[i];
        if (p) {
            this.options.announce(this.describeHandle(item, i, p));
        }
    }

    /**
     * Redraw and report a changed interval end.
     *
     * @param {string} id
     * @param {number} i
     * @param {string|null} end the new end type
     */
    endChanged(id, i, end) {
        if (!end) {
            return;
        }
        this.focusKey = `${id}:${i}`;
        this.renderDynamic();
        this.options.onChange(id);
        const def = this.model.items.get(id).def;
        const names = this.options.strings.ends || {};
        this.options.announce(`${def.label || id}${i + 1}: ${names[end] || end}`);
    }

    /**
     * Add and remove buttons for variable point sets.
     */
    addButtons() {
        this.buttons = [];
        this.model.items.forEach((item, id) => {
            if (item.def.kind !== 'pointset' || item.def.min === item.def.max) {
                return;
            }
            const wrap = document.createElement('div');
            wrap.className = 'qtype_graph-setbuttons';
            const add = document.createElement('button');
            add.type = 'button';
            add.className = 'btn btn-secondary btn-sm me-1';
            add.textContent = `${this.options.strings.addpoint} (${item.def.label || id})`;
            add.addEventListener('click', () => {
                const i = this.model.add(id, ...this.model.centre());
                if (i >= 0) {
                    this.focusKey = `${id}:${i}`;
                    this.changed(id, i);
                }
            });
            const remove = document.createElement('button');
            remove.type = 'button';
            remove.className = 'btn btn-secondary btn-sm';
            remove.textContent = `${this.options.strings.removepoint} (${item.def.label || id})`;
            remove.addEventListener('click', () => {
                const n = this.model.items.get(id).points.length;
                if (this.model.remove(id, n - 1)) {
                    this.focusKey = null;
                    this.renderDynamic();
                    this.options.onChange(id);
                }
            });
            wrap.append(add, remove);
            this.container.appendChild(wrap);
            this.buttons.push({id, add, remove});
        });
    }

    /**
     * Enable or disable set buttons.
     */
    updateButtons() {
        (this.buttons || []).forEach(({id, add, remove}) => {
            add.disabled = !this.model.canAdd(id);
            remove.disabled = !this.model.canRemove(id);
        });
    }

    /**
     * Remove the drawing.
     */
    destroy() {
        this.svg.remove();
        (this.buttons || []).forEach(({add}) => add.parentNode.remove());
    }
}
