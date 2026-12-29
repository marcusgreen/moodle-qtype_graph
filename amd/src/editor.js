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
import presets from 'qtype_graph/presets';
import Notification from 'core/notification';
import Policy from 'core_ai/policy';
import PolicyModal from 'core_ai/policymodal';
import CustomEvents from 'core/custom_interaction_events';
import Templates from 'core/templates';
import Ajax from 'core/ajax';
import {getStrings} from 'core/str';

const BOARD_FIELDS = ['xmin', 'xmax', 'ymin', 'ymax', 'xstep', 'ystep', 'snap'];
/** Form fields undo restores, besides elements and rule rows. */
const SNAPSHOT_FIELDS = ['boardtype', 'variables', 'variantcondition', 'numvariants', ...BOARD_FIELDS, 'xlabel', 'ylabel'];
const TOOLS = ['select', 'point', 'pointset', 'line', 'segment', 'ray', 'interval', 'fixedpoint'];
/** Tools each board type offers, matching board::KINDS in PHP. */
const BOARD_TOOLS = {
    cartesian: ['select', 'point', 'pointset', 'line', 'segment', 'ray', 'fixedpoint'],
    numberline: ['select', 'point', 'pointset', 'interval', 'fixedpoint'],
    // A bar chart has one bars element, made when the board type is chosen: no tools to place things.
    bar: ['select'],
};
const KINDS = ['point', 'pointset', 'line', 'fixedpoint', 'function', 'interval', 'bars'];
/** The bars a new bar chart starts with. */
const NEW_BARS = {kind: 'bars', id: 'b', label: '', categories: ['A', 'B', 'C', 'D'], start: [0, 0, 0, 0]};
/** Interval end types. */
const ENDS = ['closed', 'open', 'inf'];
const STYLES = ['line', 'segment', 'ray'];
/** Look settings, matching element::SHAPES, COLOURS and SIZES in PHP. */
const SHAPES = ['circle', 'square', 'triangle', 'diamond', 'star', 'cross'];
const COLOURS = ['red', 'blue', 'green', 'purple', 'orange', 'black'];
const SIZES = ['small', 'medium', 'large'];
const LOOK = ['shape', 'colour', 'size'];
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
        'ruletotal', 'shareevenly', 'mode_try', 'tryhelp', 'tryscore', 'tryreset', 'trynoboard', 'trynotyet',
        'rulemet', 'rulenotmet', 'elementsjson', 'ruleno', 'variables', 'board', 'numvariants', 'editorlocked',
        'undo', 'redo', 'undone', 'redone', 'presetreplace', 'presetreplacetitle', 'presetapplied', 'presetuse',
        ...presets.flatMap((p) => [`preset_${p.key}`, `preset_${p.key}_desc`]),
        'aidrafting', 'aidrafted', 'aidraftedproblems', 'aifailed', 'aiusetext', 'aisuggestedtext',
        'aireplace', 'aireplacetitle', 'aiuse', 'lookdefault', 'editorend',
        ...ENDS.map((e) => `intervalend_${e}`),
        ...SHAPES.map((x) => `shape_${x}`), ...COLOURS.map((x) => `colour_${x}`), ...SIZES.map((x) => `size_${x}`),
    ];
    // Strings with several values get {name} placeholders.
    const objectkeys = [
        'suggest_point_on_function', 'suggest_point_at', 'suggest_line_matches', 'suggest_line_vertical',
        'suggest_points_unordered', 'suggest_points_all_on', 'suggest_point_count', 'variantof',
        'suggest_value_at', 'suggest_values_unordered', 'suggest_interval_matches',
        'suggest_bar_height', 'suggest_bar_heights',
    ];
    const names = ['label', 'expr', 'x', 'y', 'm', 'c', 'points', 'n', 'k', 'category', 'h'];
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
    const type = form.elements.boardtype ? form.elements.boardtype.value : 'cartesian';
    const board = {type, grid: grid ? grid.checked : true};
    for (const name of BOARD_FIELDS) {
        const value = Number(form.elements[name]?.value);
        if (!Number.isFinite(value)) {
            return null;
        }
        board[name] = value;
    }
    board.xlabel = form.elements.xlabel?.value ?? 'x';
    board.ylabel = form.elements.ylabel?.value ?? 'y';
    if (type === 'numberline') {
        // As board::normalise(): one dimension, y fixed at 0.
        Object.assign(board, {ymin: -1, ymax: 1, ystep: 1, grid: false});
    }
    if (type === 'bar') {
        // As board::normalise(): x is not used; the engine sets it from the categories.
        Object.assign(board, {xmin: 0, xmax: 1, xstep: 1});
    }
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
     * @param {object} ids contextid, questionid (0 for a new question) and aibackend (empty if AI drafting is unavailable)
     */
    constructor(root, form, ids) {
        this.root = root;
        this.form = form;
        this.contextid = ids.contextid;
        this.questionid = ids.questionid;
        this.aibackend = ids.aibackend;
        this.variant = 1;
        this.numvariants = 1;
        this.vars = {};
        this.server = null;
        this.serverById = {};
        this.problems = [];
        this.tryResponse = {};
        this.tryResult = null;
        this.previewSeq = 0;
        this.previewTimer = null;
        this.history = {undo: [], redo: []};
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
        this.tryRegion = root.querySelector('[data-region="tryresults"]');
        this.authorSide = root.querySelector('[data-region="authorside"]');
        this.problemRegion = root.querySelector('[data-region="problems"]');
        this.readJson();
        this.bind();
        this.renderAll();
        this.renderHistory();
        this.preview();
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
        // Suggestions were worked out from the old elements.
        this.suggestRegion.replaceChildren();
        this.schedulePreview();
    }

    /**
     * Ask the server for a fresh preview shortly, once typing or dragging pauses.
     */
    schedulePreview() {
        clearTimeout(this.previewTimer);
        this.previewTimer = setTimeout(() => this.preview(), 400);
    }

    /**
     * Get the board for the current variant from the server: values that use
     * variables, problems found, and in Try it mode the result of each rule.
     */
    async preview() {
        if (!this.valid) {
            return;
        }
        const f = this.form.elements;
        const value = (name) => (f[name] ? f[name].value : '');
        const board = {};
        [...BOARD_FIELDS, 'xlabel', 'ylabel'].forEach((name) => {
            board[name] = value(name);
        });
        board.grid = gridBox(this.form) ? gridBox(this.form).checked : true;
        board.type = value('boardtype') || 'cartesian';
        const rules = this.rules.rows().filter((r) => r.type.value !== '').map((r) => ({
            index: r.index,
            type: r.type.value,
            config: r.config.value,
            fraction: parseFloat(r.fraction.value) || 0,
        }));
        const seq = ++this.previewSeq;
        let result;
        try {
            [result] = await Promise.all(Ajax.call([{
                methodname: 'qtype_graph_preview',
                args: {
                    contextid: this.contextid,
                    questionid: this.questionid,
                    board: JSON.stringify(board),
                    variables: value('variables'),
                    variantcondition: value('variantcondition'),
                    numvariants: parseInt(value('numvariants'), 10) || 1,
                    elements: this.textarea.value,
                    rules,
                    variant: this.variant,
                    response: this.mode === 'try' ? JSON.stringify(this.tryResponse) : '',
                },
            }]));
        } catch (e) {
            window.console.warn('qtype_graph: preview failed', e);
            return;
        }
        if (seq !== this.previewSeq) {
            // A newer request is on its way.
            return;
        }
        const hadServer = this.server !== null;
        this.server = result.board ? JSON.parse(result.board) : null;
        this.serverById = Object.fromEntries((this.server ? this.server.elements : []).map((e) => [e.id, e]));
        this.numvariants = result.numvariants;
        this.variant = result.variant;
        this.vars = JSON.parse(result.vars || '{}');
        this.problems = result.errors;
        this.tryResult = result.fraction >= 0 ? result : null;
        this.renderVariants();
        this.renderProblems();
        // Redraw only when the server's drawing is needed, so focus stays put while editing.
        const needed = this.mode === 'try' ? !hadServer || !this.tryModel : this.boardDefs().fromServer;
        if (needed) {
            this.renderBoard();
            this.renderList();
        }
        if (this.mode === 'try') {
            this.renderTryResults();
        }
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
                this.setMode(mode.dataset.mode);
                return;
            }
            const step = e.target.closest('[data-action="prevvariant"], [data-action="nextvariant"]');
            if (step) {
                const n = this.variant + (step.dataset.action === 'nextvariant' ? 1 : -1);
                this.variant = ((n - 1 + this.numvariants) % this.numvariants) + 1;
                this.tryModel = null;
                this.preview();
                return;
            }
            if (e.target.closest('[data-action="aidraft"]')) {
                this.aiDraft();
                return;
            }
            if (e.target.closest('[data-action="aiusetext"]')) {
                this.setQuestionText(this.aiQuestionText);
                this.root.querySelector('[data-region="aitext"]').hidden = true;
                return;
            }
            if (e.target.closest('[data-action="undo"]')) {
                this.travel(true);
                return;
            }
            if (e.target.closest('[data-action="redo"]')) {
                this.travel(false);
                return;
            }
            if (e.target.closest('[data-action="tryreset"]')) {
                this.tryResponse = {};
                this.tryModel = null;
                this.tryResult = null;
                this.renderBoard();
                this.renderTryResults();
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
        this.root.querySelector('[data-region="presets"]').addEventListener('change', (e) => {
            const key = e.target.value;
            e.target.value = '';
            this.applyPreset(key);
        });
        // Typing in the JSON is one step for undo.
        this.textarea.addEventListener('focus', () => this.checkpoint());
        this.root.addEventListener('keydown', (e) => {
            // Ctrl+Z / Ctrl+Y / Ctrl+Shift+Z, except in text boxes, which have their own undo.
            const typing = e.target.matches('input[type="text"], input[type="number"], textarea');
            if ((e.ctrlKey || e.metaKey) && !typing && ['z', 'y'].includes(e.key.toLowerCase())) {
                e.preventDefault();
                this.travel(e.key.toLowerCase() === 'z' && !e.shiftKey);
                return;
            }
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
            this.suggestRegion.replaceChildren();
            this.readJson();
            this.renderAll();
        });
        this.form.addEventListener('input', (e) => {
            if (BOARD_FIELDS.includes(e.target.name) || ['xlabel', 'ylabel'].includes(e.target.name)) {
                this.renderBoard();
                this.schedulePreview();
            } else if (['variables', 'variantcondition', 'numvariants'].includes(e.target.name)
                    || /^ruleconfig\[/.test(e.target.name)) {
                this.schedulePreview();
            }
        });
        this.form.addEventListener('change', (e) => {
            if (/^rule(type|fraction)\[/.test(e.target.name || '')) {
                this.schedulePreview();
            } else if (e.target.name === 'boardtype') {
                if (e.target.value === 'bar' && !this.elements.some((x) => x.kind === 'bars')) {
                    // A bar chart needs its bars: start with four categories to rename.
                    this.checkpoint();
                    const bars = JSON.parse(JSON.stringify(NEW_BARS));
                    bars.id = this.find(bars.id) ? this.newId('bars')[0] : bars.id;
                    this.elements.push(bars);
                    this.selected = bars.id;
                    this.writeJson();
                    // "x" and "y" mean nothing on a bar chart; the teacher names the axes.
                    ['xlabel', 'ylabel'].forEach((name) => {
                        const field = this.form.elements[name];
                        if (field && ['x', 'y'].includes(field.value.trim())) {
                            field.value = '';
                        }
                    });
                }
                this.setTool('select');
                this.renderAll();
                this.schedulePreview();
            }
        });
        this.textarea.addEventListener('input', () => this.schedulePreview());
        if (gridBox(this.form)) {
            gridBox(this.form).addEventListener('change', () => {
                this.renderBoard();
                this.schedulePreview();
            });
        }
    }

    /**
     * Switch between Start, Answer and Try it.
     *
     * @param {string} mode
     */
    setMode(mode) {
        this.mode = mode;
        this.pending = null;
        this.tryResponse = {};
        this.tryModel = null;
        this.tryResult = null;
        const trying = mode === 'try';
        this.authorSide.hidden = trying;
        this.tryRegion.hidden = !trying;
        this.root.querySelectorAll('[data-tool]').forEach((b) => {
            b.disabled = trying;
        });
        this.say(trying ? str('tryhelp') : str('editormodeis', str(`mode_${mode}`)));
        this.renderAll();
        if (trying) {
            this.renderTryResults();
            this.preview();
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
        const base = {pointset: 's', line: 'l', fixedpoint: 'q', point: 'p', interval: 'i', bars: 'b'}[kind];
        for (let n = 1; ; n++) {
            const id = n === 1 ? base : `${base}${n}`;
            if (!used.has(id)) {
                return [id, id.toUpperCase()];
            }
        }
    }

    /**
     * A pair with one number and one expression can be dragged along the number's axis.
     *
     * @param {*} pair the stored [x, y]
     * @param {*} value the server's value of the pair for this variant
     * @returns {object|null} {at, lock} or null if the pair is not like that
     */
    axisLock(pair, value) {
        if (!Array.isArray(pair) || pair.length !== 2 || !isPair(value)) {
            return null;
        }
        const numeric = pair.map((v) => typeof v === 'number' && Number.isFinite(v));
        if (numeric[0] === numeric[1]) {
            return null;
        }
        return {at: value, lock: {x: numeric[0] ? null : value[0], y: numeric[1] ? null : value[1]}};
    }

    /**
     * The state undo can go back to: elements, rule rows and variables.
     *
     * @returns {string}
     */
    snapshot() {
        const f = this.form.elements;
        return JSON.stringify({
            elements: this.textarea.value,
            rules: this.rules.rows().map((r) => [r.type.value, r.config.value, r.fraction.value]),
            fields: SNAPSHOT_FIELDS.map((name) => (f[name] ? f[name].value : '')),
        });
    }

    /**
     * Remember the state before a change.
     */
    checkpoint() {
        const now = this.snapshot();
        if (this.history.undo[this.history.undo.length - 1] !== now) {
            this.history.undo.push(now);
            if (this.history.undo.length > 50) {
                this.history.undo.shift();
            }
        }
        this.history.redo = [];
        this.renderHistory();
    }

    /**
     * Undo or redo one change.
     *
     * @param {boolean} back true to undo, false to redo
     */
    travel(back) {
        const from = back ? this.history.undo : this.history.redo;
        const to = back ? this.history.redo : this.history.undo;
        if (!from.length) {
            return;
        }
        to.push(this.snapshot());
        const state = JSON.parse(from.pop());
        this.textarea.value = state.elements;
        const rows = this.rules.rows();
        state.rules.forEach(([type, config, fraction], i) => {
            if (rows[i]) {
                rows[i].type.value = type;
                rows[i].config.value = config;
                rows[i].fraction.value = fraction;
            }
        });
        const f = this.form.elements;
        SNAPSHOT_FIELDS.forEach((name, i) => {
            if (f[name]) {
                f[name].value = state.fields[i];
            }
        });
        this.rules.updateTotal();
        this.readJson();
        this.tryModel = null;
        this.say(str(back ? 'undone' : 'redone'));
        this.renderAll();
        this.renderHistory();
        this.schedulePreview();
    }

    /**
     * Enable the undo and redo buttons when there is something to do.
     */
    renderHistory() {
        this.root.querySelector('[data-action="undo"]').disabled = this.history.undo.length === 0;
        this.root.querySelector('[data-action="redo"]').disabled = this.history.redo.length === 0;
    }

    /**
     * Draft the question with AI from the teacher's description. Core AI asks
     * for its policy to be accepted first.
     */
    async aiDraft() {
        const description = this.root.querySelector('[data-region="aidescription"]').value.trim();
        if (!description) {
            return;
        }
        const status = this.root.querySelector('[data-region="aistatus"]');
        const button = this.root.querySelector('[data-action="aidraft"]');
        button.disabled = true;
        status.textContent = str('aidrafting');
        if (this.aibackend === 'core_ai_subsystem' && !await Policy.getPolicyStatus(M.cfg.userId)) {
            button.disabled = false;
            status.textContent = '';
            const policyModal = await PolicyModal.create();
            policyModal.getModal().on(CustomEvents.events.activate, policyModal.getActionSelector('save'),
                () => this.aiDraft());
            return;
        }
        let result;
        try {
            [result] = await Promise.all(Ajax.call([{
                methodname: 'qtype_graph_draft',
                args: {contextid: this.contextid, description},
            }]));
        } catch (e) {
            Notification.exception(e);
            status.textContent = '';
            return;
        } finally {
            button.disabled = false;
        }
        if (result.error) {
            status.textContent = result.error;
            return;
        }
        if (this.elements.length) {
            try {
                await Notification.saveCancelPromise(str('aireplacetitle'), str('aireplace'), str('aiuse'));
            } catch (e) {
                status.textContent = '';
                return;
            }
        }
        this.applyDraft(result);
        status.textContent = result.problems.length ? str('aidraftedproblems') : str('aidrafted');
        this.say(status.textContent);
    }

    /**
     * Fill the form from an AI draft.
     *
     * @param {object} draft result of qtype_graph_draft
     */
    applyDraft(draft) {
        this.checkpoint();
        const f = this.form.elements;
        const board = JSON.parse(draft.board || '{}');
        if (f.boardtype) {
            f.boardtype.value = board.type || 'cartesian';
        }
        [...BOARD_FIELDS, 'xlabel', 'ylabel'].forEach((name) => {
            if (board[name] !== undefined && f[name]) {
                f[name].value = board[name];
            }
        });
        if (f.variables) {
            f.variables.value = draft.variables;
        }
        if (f.variantcondition) {
            f.variantcondition.value = '';
        }
        if (f.numvariants) {
            f.numvariants.value = draft.numvariants;
        }
        this.rules.replace(draft.rules.map((r) => ({
            type: r.type,
            config: JSON.parse(r.config),
            fraction: r.fraction,
            feedback: r.feedback,
        })));
        this.elements = JSON.parse(draft.elements);
        this.selected = null;
        this.variant = 1;
        this.valid = true;
        this.writeJson();
        this.renderAll();

        // Question text: fill an empty one, otherwise offer it.
        const textbox = this.root.querySelector('[data-region="aitext"]');
        this.aiQuestionText = draft.questiontext;
        textbox.hidden = true;
        if (draft.questiontext) {
            if (this.questionTextIsEmpty()) {
                this.setQuestionText(draft.questiontext);
            } else {
                textbox.replaceChildren();
                const label = document.createElement('div');
                label.textContent = str('aisuggestedtext');
                const quote = document.createElement('blockquote');
                quote.className = 'border-start ps-2 my-1';
                quote.textContent = draft.questiontext.replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim();
                const use = document.createElement('button');
                use.type = 'button';
                use.className = 'btn btn-secondary btn-sm';
                use.dataset.action = 'aiusetext';
                use.textContent = str('aiusetext');
                textbox.append(label, quote, use);
                textbox.hidden = false;
            }
        }
    }

    /**
     * Whether the question text editor is empty.
     *
     * @returns {boolean}
     */
    questionTextIsEmpty() {
        const area = this.form.elements['questiontext[text]'];
        const editor = area && window.tinymce && window.tinymce.get(area.id);
        const html = editor ? editor.getContent() : (area ? area.value : '');
        return html.replace(/<[^>]*>/g, '').replace(/&nbsp;/g, '').trim() === '';
    }

    /**
     * Set the question text, in its editor if it has one.
     *
     * @param {string} html
     */
    setQuestionText(html) {
        const area = this.form.elements['questiontext[text]'];
        if (!area) {
            return;
        }
        const editor = window.tinymce && window.tinymce.get(area.id);
        if (editor) {
            editor.setContent(html);
        }
        area.value = html;
    }

    /**
     * Replace the question's elements, rules and variables with a template.
     *
     * @param {string} key preset key
     */
    async applyPreset(key) {
        const preset = presets.find((p) => p.key === key);
        if (!preset) {
            return;
        }
        if (this.elements.length) {
            try {
                await Notification.saveCancelPromise(str('presetreplacetitle'),
                    str('presetreplace', str(`preset_${key}`)), str('presetuse'));
            } catch (e) {
                return;
            }
        }
        this.checkpoint();
        this.elements = JSON.parse(JSON.stringify(preset.elements));
        this.selected = null;
        this.variant = 1;
        const f = this.form.elements;
        const board = {type: 'cartesian', ...(preset.board || {})};
        Object.entries(board).forEach(([name, value]) => {
            const field = name === 'type' ? f.boardtype : f[name];
            if (field) {
                field.value = value;
            }
        });
        if (f.variables) {
            f.variables.value = preset.variables || '';
        }
        if (f.variantcondition) {
            f.variantcondition.value = '';
        }
        if (f.numvariants) {
            f.numvariants.value = preset.numvariants || 1;
        }
        this.rules.replace(preset.rules);
        this.rules.shareEvenly();
        this.writeJson();
        this.valid = true;
        this.say(str('presetapplied', str(`preset_${key}`)));
        this.renderAll();
    }

    /**
     * Board definitions for the current mode.
     *
     * @returns {object} {elements, ghosts, locked: Set of ids not draggable, fromServer: whether any value comes from the server}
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
            const look = Object.fromEntries(LOOK.filter((k) => e[k]).map((k) => [k, e[k]]));
            const base = {id: e.id, label: e.label || '', interactive: true, ...look};
            switch (e.kind) {
                case 'point': {
                    const partial = this.axisLock(e[key], (this.serverById[e.id] || {})[this.mode === 'start' ? 'start' : 'model']);
                    if (partial) {
                        // One coordinate uses a variable: drag along the other axis only.
                        elements.push({...base, kind: 'point', start: partial.at, lock: partial.lock});
                        return;
                    }
                    if (e[key] !== undefined && !isPair(e[key])) {
                        locked.add(e.id);
                        return;
                    }
                    elements.push({...base, kind: 'point', start: e[key] || null});
                    if (isPair(e[other])) {
                        ghosts.push({kind: 'point', model: e[other], ...look});
                    }
                    return;
                }
                case 'pointset':
                    if (!pairsOk(e[key])) {
                        locked.add(e.id);
                        return;
                    }
                    elements.push({...base, kind: 'pointset', min: 0, max: Math.max(1, e.max || 1), start: e[key] || []});
                    if (pairsOk(e[other]) && e[other]) {
                        ghosts.push({kind: 'pointset', model: e[other], ...look});
                    }
                    return;
                case 'line':
                    if (!pairsOk(e[key]) || (e[key] && e[key].length !== 2)) {
                        locked.add(e.id);
                        return;
                    }
                    elements.push({...base, kind: 'line', style: e.style || 'line', start: e[key] || null});
                    if (e[other] && e[other].length === 2 && e[other].every(isPair)) {
                        ghosts.push({kind: 'line', style: e.style || 'line', model: e[other], ...look});
                    }
                    return;
                case 'interval': {
                    const endsOk = (v) => v === undefined || (Array.isArray(v) && v.length === 2
                        && v.every((end) => Array.isArray(end) && isNum(end[0]) && ENDS.includes(end[1])));
                    if (!endsOk(e[key])) {
                        locked.add(e.id);
                        return;
                    }
                    elements.push({...base, kind: 'interval', start: e[key] || null});
                    if (e[other] && endsOk(e[other])) {
                        ghosts.push({kind: 'interval', model: {ends: e[other]}, ...look});
                    }
                    return;
                }
                case 'bars': {
                    const n = Array.isArray(e.categories) ? e.categories.length : 0;
                    const heightsOk = (v) => v === undefined || (Array.isArray(v) && v.length === n && v.every(isNum));
                    if (!n || !heightsOk(e.start) || !heightsOk(e[key])) {
                        locked.add(e.id);
                        return;
                    }
                    const start = e.start || e.categories.map(() => 0);
                    // Teachers set fixed bars in Start mode; in Answer mode they stay at their start height.
                    const fixed = this.mode === 'start' ? [] : (e.fixed || []);
                    const heights = (e[key] || start).map((h, i) => (fixed.includes(i) ? start[i] : h));
                    const bars = {categories: e.categories, touching: !!e.touching, colour: e.colour};
                    elements.push({...base, kind: 'bars', ...bars, fixed, start: heights});
                    if (heightsOk(e[other]) && e[other]) {
                        ghosts.push({kind: 'bars', ...bars, model: e[other]});
                    }
                    return;
                }
                case 'fixedpoint': {
                    const partial = this.mode === 'start' && this.axisLock(e.at, (this.serverById[e.id] || {}).at);
                    if (partial) {
                        elements.push({...base, kind: 'point', start: partial.at, lock: partial.lock});
                        return;
                    }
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
                }
                case 'function': {
                    // Curves in x alone are drawn here; ones with variables need the server (step E3).
                    if (!board || plainCurves([e]).length !== 1) {
                        locked.add(e.id);
                        return;
                    }
                    const domain = isPair(e.domain) ? e.domain : [board.xmin, board.xmax];
                    elements.push({id: e.id, kind: 'function', interactive: false, colour: e.colour,
                        points: sample(e.expr, ...domain)});
                    return;
                }
                default:
                    locked.add(e.id);
            }
        });
        // Elements that use variables are drawn from the server's values for this variant.
        this.elements.filter((e) => locked.has(e.id)).forEach((e) => elements.push(...this.lockedShapes(e)));
        const fromServer = locked.size > 0 || elements.some((d) => d.lock);
        return {elements, ghosts, locked, fromServer};
    }

    /**
     * Fixed shapes for an element that uses variables, from the server preview.
     *
     * @param {object} e element config
     * @returns {Array} element definitions for the renderer, not draggable
     */
    lockedShapes(e) {
        const srv = this.serverById[e.id];
        if (!srv) {
            return [];
        }
        const label = e.label || e.id;
        const value = this.mode === 'start' ? srv.start : srv.model;
        const point = (at, text) => ({id: `${e.id}~${text}`, kind: 'fixedpoint', interactive: false, locked: true,
            label: text, at, shape: e.shape});
        switch (e.kind) {
            case 'function':
                return srv.points ? [{id: e.id, kind: 'function', interactive: false, colour: e.colour, points: srv.points}] : [];
            case 'bars': {
                const heights = this.mode === 'start' ? srv.start : srv.model;
                return Array.isArray(heights) ? [{id: e.id, kind: 'bars', interactive: false, categories: srv.categories,
                    touching: srv.touching, heights}] : [];
            }
            case 'fixedpoint':
                return isPair(srv.at) ? [point(srv.at, label)] : [];
            case 'point':
                return isPair(value) ? [point(value, label)] : [];
            case 'pointset':
                return Array.isArray(value) ? value.filter(isPair).map((p, i) => point(p, `${label}${i + 1}`)) : [];
            case 'line':
                if (Array.isArray(value) && value.length === 2 && value.every(isPair)) {
                    return [{id: e.id, kind: 'fixedline', interactive: false, style: e.style || 'line', points: value},
                        point(value[0], `${label}1`), point(value[1], `${label}2`)];
                }
                return [];
        }
        return [];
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
        const board = readBoard(this.form);
        const tools = BOARD_TOOLS[board ? board.type : 'cartesian'] || BOARD_TOOLS.cartesian;
        this.root.querySelectorAll('[data-tool]').forEach((b) => {
            b.hidden = !tools.includes(b.dataset.tool);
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
        // Keep keyboard focus on the same handle across redraws.
        const focusKey = this.renderer && this.boardRegion.contains(document.activeElement) ? this.renderer.focusKey : null;
        if (this.renderer) {
            this.renderer.destroy();
            this.renderer = null;
        }
        if (!board || !this.valid) {
            return;
        }
        if (this.mode === 'try') {
            this.renderTryBoard(focusKey);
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
                ends: Object.fromEntries(ENDS.map((e) => [e, str(`intervalend_${e}`)])),
            },
            describe: (label, x, y) => `${label} (${x}, ${y})`,
            announce: (text) => this.say(text),
            onChange: (id) => this.moved(id),
            onSelect: (id) => this.select(id, false),
            onBoardClick: (x, y) => this.boardClick(x, y),
        });
        this.renderer.focusKey = focusKey;
        this.renderer.render();
        this.boardRegion.classList.toggle('qtype_graph-placing', this.tool !== 'select');
    }

    /**
     * Try it: the student's board from the server, for the current variant.
     *
     * @param {string|null} focusKey handle to keep focused
     */
    renderTryBoard(focusKey) {
        if (!this.server) {
            this.boardRegion.replaceChildren();
            return;
        }
        if (!this.tryModel) {
            this.tryModel = new Model(this.server);
            this.tryModel.load(this.tryResponse);
        }
        this.model = this.tryModel;
        this.renderer = new SvgRenderer(this.boardRegion, this.tryModel, {
            readonly: false,
            strings: {addpoint: str('addpoint'), removepoint: str('removepoint'), draggable: str('draggablepoint'),
                ends: Object.fromEntries(ENDS.map((e) => [e, str(`intervalend_${e}`)]))},
            describe: (label, x, y) => `${label} (${x}, ${y})`,
            announce: (text) => this.say(text),
            onChange: () => {
                this.tryModel.items.forEach((item, id) => Object.assign(this.tryResponse, this.tryModel.fieldsFor(id)));
                this.schedulePreview();
            },
        });
        this.renderer.focusKey = focusKey;
        this.renderer.render();
    }

    /**
     * Try it: how each rule marks the response so far.
     */
    renderTryResults() {
        const region = this.tryRegion;
        region.replaceChildren();
        const heading = document.createElement('h4');
        heading.className = 'h6';
        heading.textContent = str('mode_try');
        region.appendChild(heading);
        const note = (text, cls = 'small') => {
            const p = document.createElement('p');
            p.className = cls;
            p.textContent = text;
            region.appendChild(p);
        };
        if (!this.server) {
            note(str('trynoboard'));
        } else if (!this.tryResult) {
            note(str('trynotyet'));
        } else {
            const names = Object.fromEntries(this.rules.rows().map((r) => [r.index,
                `${str('ruleno', r.index + 1)}: ${r.type.selectedOptions[0] ? r.type.selectedOptions[0].text : r.type.value}`]));
            const list = document.createElement('ul');
            list.className = 'list-unstyled small mb-2';
            this.tryResult.results.forEach((r) => {
                const li = document.createElement('li');
                li.className = r.passed ? 'qtype_graph-met' : 'qtype_graph-notmet';
                li.textContent = `${r.passed ? '✓' : '✗'} ${names[r.index] || ''} – ${str(r.passed ? 'rulemet' : 'rulenotmet')}`
                    + ` (${Math.round(r.fraction * 1000) / 10}%)`;
                list.appendChild(li);
            });
            region.appendChild(list);
            note(str('tryscore', Math.round(this.tryResult.fraction * 1000) / 10), 'fw-bold mb-2');
        }
        const reset = document.createElement('button');
        reset.type = 'button';
        reset.className = 'btn btn-secondary btn-sm';
        reset.dataset.action = 'tryreset';
        reset.textContent = str('tryreset');
        region.appendChild(reset);
    }

    /**
     * The variant switcher and the variables of the variant shown.
     */
    renderVariants() {
        const group = this.root.querySelector('[data-region="variants"]');
        const vars = this.root.querySelector('[data-region="vars"]');
        group.hidden = this.numvariants < 2;
        this.root.querySelector('[data-region="variantlabel"]').textContent =
            str('variantof', {k: this.variant, n: this.numvariants});
        vars.textContent = Object.entries(this.vars).map(([name, v]) => `${name} = ${v}`).join(', ');
    }

    /**
     * Problems the server found, named by the form field they belong to.
     */
    renderProblems() {
        const region = this.problemRegion;
        region.replaceChildren();
        region.hidden = this.problems.length === 0;
        const fieldName = (field) => {
            const rule = field.match(/^rule\w+\[(\d+)\]$/);
            if (rule) {
                return str('ruleno', Number(rule[1]) + 1);
            }
            return {elementsjson: str('elementsjson'), variables: str('variables'), xmin: str('board'),
                numvariants: str('numvariants')}[field] || field;
        };
        const list = document.createElement('ul');
        list.className = 'mb-0 ps-3';
        this.problems.forEach((p) => {
            const li = document.createElement('li');
            li.textContent = `${fieldName(p.field)}: ${p.message}`;
            list.appendChild(li);
        });
        region.appendChild(list);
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
                note.textContent = `(${str(this.serverById[e.id] ? 'editorlocked' : 'editorusesvariables')})`;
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
            isbars: e.kind === 'bars',
            categories: Array.isArray(e.categories) ? e.categories.join('\n') : '',
            touching: !!e.touching,
            fixedbars: (Array.isArray(e.categories) ? e.categories : []).map((name, index) => ({name, index,
                checked: (e.fixed || []).includes(index)})),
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
            varnames: this.variableNames().map((name) => ({name})),
            haslook: e.kind !== undefined,
            // Interval ends are always drawn as included, not included or arrows.
            hasshape: !['function', 'interval', 'bars'].includes(e.kind),
            shapes: SHAPES.map((value, i) => ({value: i ? value : '', label: str(`shape_${value}`),
                selected: (e.shape || 'circle') === value})),
            colours: [{value: '', label: str('lookdefault'), selected: !e.colour},
                ...COLOURS.map((value) => ({value, label: str(`colour_${value}`), selected: e.colour === value}))],
            sizes: [{value: '', label: str('lookdefault'), selected: !e.size},
                ...SIZES.map((value) => ({value, label: str(`size_${value}`), selected: e.size === value}))],
        };
        const {html, js} = await Templates.renderForPromise('qtype_graph/editor_properties', context);
        Templates.replaceNodeContents(this.panel, html, js);
    }

    /**
     * Names of the question variables, for suggestions in the coordinate boxes.
     *
     * @returns {string[]}
     */
    variableNames() {
        const text = this.form.elements.variables ? this.form.elements.variables.value : '';
        return [...text.matchAll(/^\s*([a-z][a-z0-9]*)\s*=/gm)].map((m) => m[1]);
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
        this.checkpoint();
        const points = item.points.map((p) => (p ? [...p] : null));
        // Coordinates given by variables stay as typed.
        const keep = (old, p) => (Array.isArray(old) && p ? p.map((v, i) => (typeof old[i] === 'string' ? old[i] : v)) : p);
        if (e.kind === 'fixedpoint') {
            e.at = keep(e.at, points[0]);
        } else if (e.kind === 'point') {
            e[this.key] = keep(e[this.key], points[0]);
        } else if (e.kind === 'pointset') {
            e[this.key] = points.filter((p) => p);
        } else if (e.kind === 'line') {
            e[this.key] = points;
        } else if (e.kind === 'interval' && points.every((p) => p)) {
            e[this.key] = points.map((p, i) => [p[0], item.ends[i]]);
        } else if (e.kind === 'bars') {
            e[this.key] = points.map((p) => p[1]);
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
        if (this.tool !== 'select' || this.selected) {
            this.checkpoint();
        }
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
            case 'ray':
            case 'interval': {
                if (!this.pending) {
                    this.pending = p;
                    this.say(str('editorlinesecond'));
                    this.renderBoard();
                    return;
                }
                if (p[0] === this.pending[0] && p[1] === this.pending[1]) {
                    return;
                }
                if (this.tool === 'interval') {
                    const [id, label] = this.newId('interval');
                    const [a, z] = [this.pending[0], p[0]].sort((u, v) => u - v);
                    added = {kind: 'interval', id, label, [key]: [[a, 'closed'], [z, 'closed']]};
                    this.elements.push(added);
                    this.pending = null;
                    break;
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
        this.checkpoint();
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
        this.checkpoint();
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
        this.checkpoint();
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
            case 'shape':
            case 'colour':
            case 'size':
                // Defaults are left out of the JSON.
                if (input.value) {
                    e[prop] = input.value;
                } else {
                    delete e[prop];
                }
                break;
            case 'expr':
                e.expr = input.value;
                break;
            case 'categories': {
                const names = input.value.split('\n').map((t) => t.trim()).filter((t) => t !== '');
                if (!names.length) {
                    return;
                }
                // Keep heights in step: new categories start at 0, removed ones take their heights with them.
                const resize = (list) => names.map((_, i) => (Array.isArray(list) && list[i] !== undefined ? list[i] : 0));
                e.categories = names;
                e.start = resize(e.start);
                if (e.answer) {
                    e.answer = resize(e.answer);
                }
                if (e.fixed) {
                    e.fixed = e.fixed.filter((i) => i < names.length);
                }
                redrawPanel = true;
                break;
            }
            case 'touching':
                if (input.checked) {
                    e.touching = true;
                } else {
                    delete e.touching;
                }
                break;
            case 'fixedbar': {
                const index = parseInt(input.dataset.index, 10);
                const fixed = new Set(e.fixed || []);
                if (input.checked) {
                    fixed.add(index);
                } else {
                    fixed.delete(index);
                }
                if (fixed.size) {
                    e.fixed = [...fixed].sort((a, b) => a - b);
                } else {
                    delete e.fixed;
                }
                break;
            }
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
        uid: `qgt${Math.random().toString(36).slice(2, 8)}`,
        ai: !!mount.dataset.aibackend,
        tools: TOOLS.map((name) => ({name, label: str(`tool_${name}`)})),
        presets: presets.map((p) => ({key: p.key, label: str(`preset_${p.key}`), description: str(`preset_${p.key}_desc`)})),
        modes: ['start', 'answer', 'try'].map((name) => ({name, label: str(`mode_${name}`)})),
    };
    const {html, js} = await Templates.renderForPromise('qtype_graph/editor', context);
    Templates.replaceNodeContents(mount, html, js);
    const root = mount.querySelector('[data-region="qtype_graph-editor"]');
    tuckAwayJson(form.elements.elementsjson, root);
    const editor = new Editor(root, form, {
        contextid: Number(mount.dataset.contextid),
        questionid: Number(mount.dataset.questionid) || 0,
        aibackend: mount.dataset.aibackend || '',
    });
    editor.say(str('editorhelp_select'));
};
