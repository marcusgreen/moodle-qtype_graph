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
 * Visual element editor on the graph question form (step E1).
 *
 * Teachers place and drag elements on the same board students use, in
 * author mode, as in qtype_brickbuild. Tools work by choose then click:
 * pick a tool, then click the board (or press Enter on the focused board to
 * place at the centre). Start mode sets where things begin; Answer mode sets
 * the model answer. The other mode's positions are shown faintly.
 *
 * The elementsjson field stays the single source of truth: every change is
 * written to it at once, and typing in it updates the editor. Values that
 * are expressions are kept as typed; elements that use them in the current
 * mode are listed but not drawn until the server preview (step E3).
 *
 * @module     qtype_graph/editor
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Model from 'qtype_graph/engine';
import SvgRenderer from 'qtype_graph/renderer/svg';
import {sample} from 'qtype_graph/expression';
import {plainCurves, suggestRules} from 'qtype_graph/suggest';
import RuleRows from 'qtype_graph/rulerows';
import Templates from 'core/templates';
import {getStrings} from 'core/str';

const BOARD_FIELDS = ['xmin', 'xmax', 'ymin', 'ymax', 'xstep', 'ystep', 'snap'];
const TOOLS = ['select', 'point', 'pointset', 'line', 'segment', 'ray', 'fixedpoint'];
const KINDS = ['point', 'pointset', 'line', 'fixedpoint', 'function'];
const STYLES = ['line', 'segment', 'ray'];
const ID_PATTERN = /^[a-z][a-z0-9]{0,15}$/;

/** Strings, with {name} where a value goes. */
let strings = {};

/**
 * Load the strings the editor uses.
 *
 * @returns {Promise}
 */
const loadStrings = async() => {
    const keys = [
        ...TOOLS.map((t) => `tool_${t}`), 'mode_start', 'mode_answer',
        ...KINDS.map((k) => `kind_${k}`), ...STYLES.map((s) => `style_${s}`),
        'editorhelp_select', 'editorhelp_tool', 'editorlinesecond', 'editoradded', 'editordeleted',
        'editorinvalidjson', 'editorusesvariables', 'editoriderror', 'editoradvanced', 'editorboard',
        'addpoint', 'removepoint', 'draggablepoint', 'editormodeis',
        'suggestnone', 'suggestmissing', 'suggestadd', 'suggestadded', 'suggestnorows', 'suggestalready',
        'ruletotal', 'shareevenly',
    ];
    // Strings with several values get {name} placeholders.
    const objectkeys = [
        'suggest_point_on_function', 'suggest_point_at', 'suggest_line_matches', 'suggest_line_vertical',
        'suggest_points_unordered', 'suggest_point_count', 'suggest_points_all_on',
    ];
    const names = ['label', 'expr', 'x', 'y', 'm', 'c', 'points', 'n'];
    const param = Object.fromEntries(names.map((n) => [n, `{${n}}`]));
    const values = await getStrings([
        ...keys.map((key) => ({key, component: 'qtype_graph', param: '{a}'})),
        ...objectkeys.map((key) => ({key, component: 'qtype_graph', param})),
    ]);
    strings = Object.fromEntries([...keys, ...objectkeys].map((key, i) => [key, values[i]]));
};

/**
 * Fill in a loaded string.
 *
 * @param {string} key
 * @param {string|object} [a] value for {a}, or name => value for {name}
 * @returns {string}
 */
const str = (key, a = '') => {
    let text = strings[key] || key;
    if (a !== null && typeof a === 'object') {
        Object.entries(a).forEach(([name, value]) => {
            text = text.split(`{${name}}`).join(String(value));
        });
        return text;
    }
    return text.replace('{a}', a);
};

/**
 * Is this a finite number?
 *
 * @param {*} v
 * @returns {boolean}
 */
const isNum = (v) => typeof v === 'number' && Number.isFinite(v);

/**
 * Is this [x, y] with both numbers?
 *
 * @param {*} p
 * @returns {boolean}
 */
const isPair = (p) => Array.isArray(p) && p.length === 2 && p.every(isNum);

/**
 * Parse what a teacher typed into a coordinate box: number, expression, or nothing.
 *
 * @param {string} text
 * @returns {number|string|null}
 */
const parseValue = (text) => {
    text = text.trim();
    if (text === '') {
        return null;
    }
    const n = Number(text);
    return Number.isFinite(n) ? n : text;
};

/**
 * Show a stored value in a box.
 *
 * @param {*} v
 * @returns {string}
 */
const showValue = (v) => (v === undefined || v === null ? '' : String(v));

/**
 * The grid checkbox. advcheckbox adds a hidden field with the same name, so look for the checkbox.
 *
 * @param {HTMLFormElement} form
 * @returns {HTMLInputElement|null}
 */
const gridBox = (form) => form.querySelector('input[type="checkbox"][name="grid"]');

/**
 * Read the board settings from the form.
 *
 * @param {HTMLFormElement} form
 * @returns {object|null} null if invalid
 */
const readBoard = (form) => {
    const grid = gridBox(form);
    const board = {grid: grid ? grid.checked : true};
    for (const name of BOARD_FIELDS) {
        const value = Number(form.elements[name]?.value);
        if (!Number.isFinite(value)) {
            return null;
        }
        board[name] = value;
    }
    board.xlabel = form.elements.xlabel?.value ?? 'x';
    board.ylabel = form.elements.ylabel?.value ?? 'y';
    if (board.xmin >= board.xmax || board.ymin >= board.ymax || board.xstep <= 0 || board.ystep <= 0 || board.snap < 0) {
        return null;
    }
    // Keep the grid to a sensible number of lines while typing.
    if ((board.xmax - board.xmin) / board.xstep > 200 || (board.ymax - board.ymin) / board.ystep > 200) {
        return null;
    }
    return board;
};

/**
 * One editor on one form.
 */
class Editor {
    /**
     * @param {HTMLElement} root the editor's element
     * @param {HTMLFormElement} form the question form
     */
    constructor(root, form) {
        this.root = root;
        this.form = form;
        this.textarea = form.elements.elementsjson;
        this.elements = [];
        this.valid = true;
        this.mode = 'start';
        this.tool = 'select';
        this.selected = null;
        this.pending = null;
        this.activeSet = null;
        this.renderer = null;
        this.uid = `qge${Math.random().toString(36).slice(2, 8)}`;
        this.boardRegion = root.querySelector('[data-region="board"]');
        this.status = root.querySelector('[data-region="status"]');
        this.list = root.querySelector('[data-region="list"]');
        this.panel = root.querySelector('[data-region="properties"]');
        this.suggestRegion = root.querySelector('[data-region="suggestions"]');
        this.rules = new RuleRows(form, {
            total: (percent) => str('ruletotal', percent),
            shareevenly: str('shareevenly'),
        });
        this.readJson();
        this.bind();
        this.renderAll();
    }

    /**
     * Load elements from the JSON field.
     *
     * @returns {boolean} whether the JSON was usable
     */
    readJson() {
        try {
            const list = JSON.parse(this.textarea.value || '[]');
            if (!Array.isArray(list) || !list.every((e) => e && typeof e === 'object')) {
                throw new Error('not a list');
            }
            this.elements = list;
            this.valid = true;
        } catch (e) {
            this.valid = false;
        }
        if (this.selected && !this.find(this.selected)) {
            this.selected = null;
        }
        return this.valid;
    }

    /**
     * Write elements to the JSON field.
     */
    writeJson() {
        this.textarea.value = JSON.stringify(this.elements, null, 2);
    }

    /**
     * Element by id.
     *
     * @param {string} id
     * @returns {object|undefined}
     */
    find(id) {
        return this.elements.find((e) => e.id === id);
    }

    /**
     * Key for positions in the current mode.
     *
     * @returns {string} start or answer
     */
    get key() {
        return this.mode === 'start' ? 'start' : 'answer';
    }

    /**
     * Event handlers for toolbar, list, panel, the JSON field and board settings.
     */
    bind() {
        this.root.addEventListener('click', (e) => {
            const tool = e.target.closest('[data-tool]');
            if (tool) {
                this.setTool(tool.dataset.tool);
                return;
            }
            const mode = e.target.closest('[data-mode]');
            if (mode) {
                this.mode = mode.dataset.mode;
                this.pending = null;
                this.say(str('editormodeis', str(`mode_${this.mode}`)));
                this.renderAll();
                return;
            }
            const item = e.target.closest('[data-select]');
            if (item) {
                this.select(item.dataset.select, true);
                return;
            }
            if (e.target.closest('[data-action="delete"]')) {
                this.deleteSelected();
            }
            if (e.target.closest('[data-action="suggest"]')) {
                this.renderSuggestions();
            }
            if (e.target.closest('[data-action="addsuggested"]')) {
                this.addSuggested();
            }
        });
        this.root.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && (this.tool !== 'select' || this.pending)) {
                e.preventDefault();
                this.setTool('select');
            }
        });
        this.panel.addEventListener('change', (e) => {
            if (e.target.dataset.prop) {
                this.propChanged(e.target);
            }
        });
        this.textarea.addEventListener('input', () => {
            this.readJson();
            this.renderAll();
        });
        this.form.addEventListener('input', (e) => {
            if (BOARD_FIELDS.includes(e.target.name) || ['xlabel', 'ylabel'].includes(e.target.name)) {
                this.renderBoard();
            }
        });
        if (gridBox(this.form)) {
            gridBox(this.form).addEventListener('change', () => this.renderBoard());
        }
    }

    /**
     * Choose a tool.
     *
     * @param {string} tool
     */
    setTool(tool) {
        this.tool = tool;
        this.pending = null;
        this.activeSet = null;
        this.say(tool === 'select' ? str('editorhelp_select') : str('editorhelp_tool', str(`tool_${tool}`)));
        this.renderToolbar();
        this.renderBoard();
    }

    /**
     * Announce and show a status message.
     *
     * @param {string} text
     */
    say(text) {
        this.status.textContent = text;
    }

    /**
     * A new unused id and label for a kind.
     *
     * @param {string} kind
     * @returns {string[]} [id, label]
     */
    newId(kind) {
        const used = new Set(this.elements.map((e) => e.id));
        if (kind === 'point') {
            for (const c of 'abcdefghijkmnpqrtuvw') {
                if (!used.has(c)) {
                    return [c, c.toUpperCase()];
                }
            }
        }
        const base = {pointset: 's', line: 'l', fixedpoint: 'q', point: 'p'}[kind];
        for (let n = 1; ; n++) {
            const id = n === 1 ? base : `${base}${n}`;
            if (!used.has(id)) {
                return [id, id.toUpperCase()];
            }
        }
    }

    /**
     * Board definitions for the current mode.
     *
     * @returns {object} {elements, ghosts, locked: Set of ids not drawn}
     */
    boardDefs() {
        const board = readBoard(this.form);
        const key = this.key;
        const other = key === 'start' ? 'answer' : 'start';
        const elements = [];
        const ghosts = [];
        const locked = new Set();
        const pairsOk = (list) => list === undefined || (Array.isArray(list) && list.every((p) => p === null || isPair(p)));
        this.elements.forEach((e) => {
            const base = {id: e.id, label: e.label || '', interactive: true};
            switch (e.kind) {
                case 'point':
                    if (e[key] !== undefined && !isPair(e[key])) {
                        locked.add(e.id);
                        return;
                    }
                    elements.push({...base, kind: 'point', start: e[key] || null});
                    if (isPair(e[other])) {
                        ghosts.push({kind: 'point', model: e[other]});
                    }
                    return;
                case 'pointset':
                    if (!pairsOk(e[key])) {
                        locked.add(e.id);
                        return;
                    }
                    elements.push({...base, kind: 'pointset', min: 0, max: Math.max(1, e.max || 1), start: e[key] || []});
                    if (pairsOk(e[other]) && e[other]) {
                        ghosts.push({kind: 'pointset', model: e[other]});
                    }
                    return;
                case 'line':
                    if (!pairsOk(e[key]) || (e[key] && e[key].length !== 2)) {
                        locked.add(e.id);
                        return;
                    }
                    elements.push({...base, kind: 'line', style: e.style || 'line', start: e[key] || null});
                    if (e[other] && e[other].length === 2 && e[other].every(isPair)) {
                        ghosts.push({kind: 'line', style: e.style || 'line', model: e[other]});
                    }
                    return;
                case 'fixedpoint':
                    if (!isPair(e.at)) {
                        locked.add(e.id);
                        return;
                    }
                    // Fixed points are moved in Start mode and stay put in Answer mode.
                    if (this.mode === 'start') {
                        elements.push({...base, kind: 'point', start: e.at});
                    } else {
                        elements.push({...base, kind: 'fixedpoint', interactive: false, at: e.at});
                    }
                    return;
                case 'function': {
                    // Curves in x alone are drawn here; ones with variables need the server (step E3).
                    if (!board || plainCurves([e]).length !== 1) {
                        locked.add(e.id);
                        return;
                    }
                    const domain = isPair(e.domain) ? e.domain : [board.xmin, board.xmax];
                    elements.push({id: e.id, kind: 'function', interactive: false, points: sample(e.expr, ...domain)});
                    return;
                }
                default:
                    locked.add(e.id);
            }
        });
        return {elements, ghosts, locked};
    }

    /**
     * Redraw everything.
     */
    renderAll() {
        this.renderToolbar();
        this.renderBoard();
        this.renderList();
        this.renderPanel();
        if (!this.valid) {
            this.say(str('editorinvalidjson'));
        }
    }

    /**
     * Toolbar pressed states.
     */
    renderToolbar() {
        this.root.querySelectorAll('[data-tool]').forEach((b) => {
            b.setAttribute('aria-pressed', String(b.dataset.tool === this.tool));
            b.classList.toggle('active', b.dataset.tool === this.tool);
        });
        this.root.querySelectorAll('[data-mode]').forEach((b) => {
            b.setAttribute('aria-pressed', String(b.dataset.mode === this.mode));
            b.classList.toggle('active', b.dataset.mode === this.mode);
        });
    }

    /**
     * Draw the board with the elements in the current mode.
     */
    renderBoard() {
        const board = readBoard(this.form);
        if (this.renderer) {
            this.renderer.destroy();
            this.renderer = null;
        }
        if (!board || !this.valid) {
            return;
        }
        const {elements, ghosts} = this.boardDefs();
        if (this.pending) {
            ghosts.push({kind: 'point', model: this.pending});
        }
        this.model = new Model({board, elements});
        this.renderer = new SvgRenderer(this.boardRegion, this.model, {
            readonly: false,
            selected: this.selected,
            ghosts,
            strings: {
                addpoint: str('addpoint'),
                removepoint: str('removepoint'),
                draggable: str('draggablepoint'),
                board: str('editorboard'),
            },
            describe: (label, x, y) => `${label} (${x}, ${y})`,
            announce: (text) => this.say(text),
            onChange: (id) => this.moved(id),
            onSelect: (id) => this.select(id, false),
            onBoardClick: (x, y) => this.boardClick(x, y),
        });
        this.renderer.render();
        this.boardRegion.classList.toggle('qtype_graph-placing', this.tool !== 'select');
    }

    /**
     * The element list, for selecting things that are hard to reach on the board.
     */
    renderList() {
        const {locked} = this.valid ? this.boardDefs() : {locked: new Set()};
        this.list.replaceChildren();
        this.elements.forEach((e) => {
            const li = document.createElement('li');
            const b = document.createElement('button');
            b.type = 'button';
            b.className = 'btn btn-link btn-sm p-0 text-start';
            b.dataset.select = e.id;
            b.setAttribute('aria-pressed', String(e.id === this.selected));
            const name = e.kind === 'function' ? `y = ${e.expr || ''}` : (e.label || e.id);
            b.textContent = `${name} – ${str(`kind_${e.kind}`)}`;
            if (e.id === this.selected) {
                b.classList.add('fw-bold');
            }
            li.appendChild(b);
            if (locked.has(e.id)) {
                const note = document.createElement('span');
                note.className = 'small text-muted ms-1';
                note.textContent = `(${str('editorusesvariables')})`;
                li.appendChild(note);
            }
            this.list.appendChild(li);
        });
    }

    /**
     * The properties panel for the selected element.
     */
    async renderPanel() {
        const e = this.selected ? this.find(this.selected) : null;
        if (!e) {
            this.panel.replaceChildren();
            return;
        }
        const pair = (p, i) => (Array.isArray(p) ? showValue(p[i]) : '');
        const context = {
            uid: this.uid,
            id: e.id,
            label: e.label || '',
            kindname: str(`kind_${e.kind}`),
            ispoint: e.kind === 'point',
            ispointset: e.kind === 'pointset',
            isline: e.kind === 'line',
            isfixedpoint: e.kind === 'fixedpoint',
            isfunction: e.kind === 'function',
            intray: e.kind === 'point' && e.start === undefined,
            startx: pair(e.start, 0),
            starty: pair(e.start, 1),
            answerx: pair(e.answer, 0),
            answery: pair(e.answer, 1),
            atx: pair(e.at, 0),
            aty: pair(e.at, 1),
            min: e.min ?? 0,
            max: e.max ?? 1,
            startcount: Array.isArray(e.start) ? e.start.length : 0,
            answercount: Array.isArray(e.answer) ? e.answer.length : 0,
            styles: STYLES.map((value) => ({value, label: str(`style_${value}`), selected: (e.style || 'line') === value})),
            expr: e.expr || '',
        };
        const {html, js} = await Templates.renderForPromise('qtype_graph/editor_properties', context);
        Templates.replaceNodeContents(this.panel, html, js);
    }

    /**
     * Select an element.
     *
     * @param {string} id
     * @param {boolean} fromList whether chosen in the list (then redraw the board highlight)
     */
    select(id, fromList) {
        if (this.selected === id) {
            return;
        }
        this.selected = id;
        if (this.tool === 'pointset' && this.activeSet !== id) {
            this.activeSet = null;
        }
        if (fromList) {
            this.renderBoard();
        } else if (this.renderer) {
            // Keep focus on the handle: only redraw the moving layer.
            this.renderer.options.selected = id;
            this.renderer.renderDynamic();
        }
        this.renderList();
        this.renderPanel();
    }

    /**
     * A handle was dragged or moved with the keyboard, or a set point removed.
     *
     * @param {string} id
     */
    moved(id) {
        const e = this.find(id);
        const item = this.model.items.get(id);
        if (!e || !item) {
            return;
        }
        const points = item.points.map((p) => (p ? [...p] : null));
        if (e.kind === 'fixedpoint') {
            e.at = points[0];
        } else if (e.kind === 'point') {
            e[this.key] = points[0];
        } else if (e.kind === 'pointset') {
            e[this.key] = points.filter((p) => p);
        } else if (e.kind === 'line') {
            e[this.key] = points;
        }
        this.writeJson();
        this.renderPanel();
    }

    /**
     * Click (or Enter) on empty board: place with the current tool.
     *
     * @param {number} x
     * @param {number} y
     */
    boardClick(x, y) {
        const p = this.model.constrain(x, y);
        const key = this.key;
        let added = null;
        switch (this.tool) {
            case 'select': {
                // With a point set selected, a click adds a point to it.
                const e = this.selected ? this.find(this.selected) : null;
                if (e && e.kind === 'pointset' && (!e[key] || e[key].every(isPair))) {
                    e[key] = [...(e[key] || []), p];
                    e.max = Math.max(e.max || 1, e[key].length);
                    added = e;
                }
                break;
            }
            case 'point': {
                const [id, label] = this.newId('point');
                added = {kind: 'point', id, label, [key]: p};
                this.elements.push(added);
                break;
            }
            case 'pointset': {
                const set = this.activeSet ? this.find(this.activeSet) : null;
                if (set) {
                    set[key] = [...(set[key] || []), p];
                    set.max = Math.max(set.max || 1, set[key].length);
                    added = set;
                } else {
                    const [id, label] = this.newId('pointset');
                    added = {kind: 'pointset', id, label, min: 0, max: 5, [key]: [p]};
                    this.elements.push(added);
                    this.activeSet = id;
                }
                break;
            }
            case 'line':
            case 'segment':
            case 'ray': {
                if (!this.pending) {
                    this.pending = p;
                    this.say(str('editorlinesecond'));
                    this.renderBoard();
                    return;
                }
                if (p[0] === this.pending[0] && p[1] === this.pending[1]) {
                    return;
                }
                const [id, label] = this.newId('line');
                added = {kind: 'line', id, label, style: this.tool, [key]: [this.pending, p]};
                this.elements.push(added);
                this.pending = null;
                break;
            }
            case 'fixedpoint': {
                const [id, label] = this.newId('fixedpoint');
                added = {kind: 'fixedpoint', id, label, at: p};
                this.elements.push(added);
                break;
            }
        }
        if (!added) {
            return;
        }
        this.selected = added.id;
        this.writeJson();
        this.say(str('editoradded', added.label || added.id));
        this.renderBoard();
        this.renderList();
        this.renderPanel();
    }

    /**
     * Work out and show rule suggestions from the answers.
     */
    async renderSuggestions() {
        const board = readBoard(this.form);
        if (!board || !this.valid) {
            return;
        }
        const {suggestions, missing} = suggestRules(this.elements, board);
        const existing = this.rules.existingKeys();
        this.suggestions = suggestions;
        const label = (id) => {
            const e = this.find(id);
            return e ? (e.label || e.id) : id;
        };
        const context = {
            uid: this.uid,
            items: suggestions.map((s, index) => {
                const already = existing.has(RuleRows.key(s.type, s.config));
                return {index, text: str(s.string, s.a), checked: s.checked && !already, already};
            }),
            hasitems: suggestions.length > 0,
            none: suggestions.length === 0 ? str('suggestnone') : '',
            missing: missing.length ? str('suggestmissing', missing.map(label).join(', ')) : '',
            addlabel: str('suggestadd'),
            alreadylabel: str('suggestalready'),
        };
        const {html, js} = await Templates.renderForPromise('qtype_graph/editor_suggestions', context);
        Templates.replaceNodeContents(this.suggestRegion, html, js);
        const first = this.suggestRegion.querySelector('input, button');
        if (first) {
            first.focus();
        }
    }

    /**
     * Copy the ticked suggestions into blank rule rows and share the weights.
     */
    addSuggested() {
        const chosen = [...this.suggestRegion.querySelectorAll('input[data-suggestion]:checked')]
            .map((box) => this.suggestions[Number(box.dataset.suggestion)]);
        if (!chosen.length) {
            return;
        }
        const added = this.rules.add(chosen.map((s) => ({type: s.type, config: s.config})));
        this.rules.shareEvenly();
        if (added < chosen.length) {
            this.say(str('suggestnorows'));
        } else {
            this.say(str('suggestadded', added));
        }
        this.renderSuggestions();
    }

    /**
     * Delete the selected element.
     */
    deleteSelected() {
        const e = this.find(this.selected);
        if (!e) {
            return;
        }
        this.elements = this.elements.filter((x) => x !== e);
        this.selected = null;
        this.writeJson();
        this.say(str('editordeleted', e.label || e.id));
        this.renderAll();
    }

    /**
     * A property box changed.
     *
     * @param {HTMLInputElement} input
     */
    propChanged(input) {
        const e = this.find(this.selected);
        if (!e) {
            return;
        }
        const prop = input.dataset.prop;
        const setPair = (name, i, value) => {
            const pair = Array.isArray(e[name]) ? [...e[name]] : [0, 0];
            pair[i] = value === null ? 0 : value;
            e[name] = pair;
        };
        let redrawPanel = false;
        switch (prop) {
            case 'id':
                if (!this.rename(e, input.value.trim(), input)) {
                    return;
                }
                break;
            case 'label':
                e.label = input.value;
                break;
            case 'intray':
                if (input.checked) {
                    delete e.start;
                } else {
                    e.start = this.model ? this.model.centre() : [0, 0];
                }
                redrawPanel = true;
                break;
            case 'startx':
            case 'starty':
                setPair('start', prop === 'startx' ? 0 : 1, parseValue(input.value));
                break;
            case 'answerx':
            case 'answery': {
                const otherprop = prop === 'answerx' ? 'answery' : 'answerx';
                const other = this.panel.querySelector(`[data-prop="${otherprop}"]`);
                if (input.value.trim() === '' && other.value.trim() === '') {
                    delete e.answer;
                } else {
                    setPair('answer', prop === 'answerx' ? 0 : 1, parseValue(input.value));
                }
                break;
            }
            case 'atx':
            case 'aty':
                setPair('at', prop === 'atx' ? 0 : 1, parseValue(input.value));
                break;
            case 'min':
            case 'max':
                e[prop] = Math.max(prop === 'min' ? 0 : 1, Math.min(50, parseInt(input.value, 10) || 0));
                break;
            case 'style':
                e.style = input.value;
                break;
            case 'expr':
                e.expr = input.value;
                break;
        }
        this.writeJson();
        this.renderBoard();
        this.renderList();
        if (redrawPanel) {
            this.renderPanel();
        }
    }

    /**
     * Rename an element and update rules that refer to it.
     *
     * @param {object} e element
     * @param {string} id new id
     * @param {HTMLInputElement} input the id box, for showing errors
     * @returns {boolean} whether renamed
     */
    rename(e, id, input) {
        const error = this.panel.querySelector('[data-region="id-error"]');
        if (id === e.id) {
            return false;
        }
        if (!ID_PATTERN.test(id) || this.find(id)) {
            input.classList.add('is-invalid');
            error.textContent = str('editoriderror');
            return false;
        }
        input.classList.remove('is-invalid');
        const old = e.id;
        e.id = id;
        this.selected = id;
        // Rules are separate form fields; keep their references in step.
        const usesOld = new RegExp(`\\b${old}_`, 'g');
        this.form.querySelectorAll('textarea[name^="ruleconfig["]').forEach((area) => {
            let config;
            try {
                config = JSON.parse(area.value);
            } catch (ex) {
                return;
            }
            if (!config || typeof config !== 'object') {
                return;
            }
            if (config.element === old) {
                config.element = id;
            }
            if (Array.isArray(config.elements)) {
                config.elements = config.elements.map((x) => (x === old ? id : x));
            }
            if (typeof config.expr === 'string') {
                config.expr = config.expr.replace(usesOld, `${id}_`);
            }
            area.value = JSON.stringify(config);
        });
        return true;
    }
}

/**
 * Put the JSON field inside an "Advanced" disclosure under the editor.
 *
 * @param {HTMLTextAreaElement} textarea
 * @param {HTMLElement} after where to put it
 */
const tuckAwayJson = (textarea, after) => {
    const row = textarea.closest('.fitem') || textarea.parentNode;
    const details = document.createElement('details');
    details.className = 'qtype_graph-editor-json mt-2';
    const summary = document.createElement('summary');
    summary.textContent = str('editoradvanced');
    details.appendChild(summary);
    after.after(details);
    details.appendChild(row);
    // Show the field if the server reported a problem in it.
    const feedback = [...row.querySelectorAll('.invalid-feedback, .error')].some((n) => n.textContent.trim() !== '');
    if (feedback || row.querySelector('.is-invalid')) {
        details.open = true;
    }
};

/**
 * Initialise the editor on the question form.
 */
export const init = async() => {
    const mount = document.querySelector('[data-region="qtype_graph-editor-root"]');
    if (!mount || mount.dataset.initialised) {
        return;
    }
    mount.dataset.initialised = '1';
    const form = mount.closest('form');
    await loadStrings();
    const context = {
        tools: TOOLS.map((name) => ({name, label: str(`tool_${name}`)})),
        modes: ['start', 'answer'].map((name) => ({name, label: str(`mode_${name}`)})),
    };
    const {html, js} = await Templates.renderForPromise('qtype_graph/editor', context);
    Templates.replaceNodeContents(mount, html, js);
    const root = mount.querySelector('[data-region="qtype_graph-editor"]');
    tuckAwayJson(form.elements.elementsjson, root);
    const editor = new Editor(root, form);
    editor.say(str('editorhelp_select'));
};
