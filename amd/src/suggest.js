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
 * Suggest marking rules from the model answer (editor step E2).
 *
 * Pure functions with no Moodle or DOM imports, so they can be tested in
 * Node. Only numeric answers are used; answers that use variables need the
 * server preview (E3).
 *
 * @module     qtype_graph/suggest
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {parse, variables, evaluate} from 'qtype_graph/expression';

/**
 * Is this [x, y] with both numbers?
 *
 * @param {*} p
 * @returns {boolean}
 */
const isPair = (p) => Array.isArray(p) && p.length === 2 && p.every((v) => typeof v === 'number' && Number.isFinite(v));

/**
 * Round away float noise for display and config.
 *
 * @param {number} n
 * @returns {number}
 */
export const tidy = (n) => {
    const r = parseFloat(n.toFixed(6));
    return Object.is(r, -0) ? 0 : r;
};

/** Interval end types. */
const ENDS = ['closed', 'open', 'inf'];

/**
 * An interval in interval notation, as interval::describe() in PHP, e.g. (−2, 3].
 *
 * @param {Array} lo lower end [x, type]
 * @param {Array} hi upper end [x, type]
 * @returns {string}
 */
export const intervalNotation = (lo, hi) =>
    (lo[1] === 'inf' ? '(−∞' : (lo[1] === 'closed' ? '[' : '(') + tidy(lo[0])) + ', '
    + (hi[1] === 'inf' ? '∞)' : tidy(hi[0]) + (hi[1] === 'closed' ? ']' : ')'));

/**
 * Default tolerance, as board::default_tolerance() in PHP.
 *
 * @param {object} board
 * @returns {number}
 */
export const defaultTolerance = (board) => (board.snap > 0 ? board.snap / 2 : (board.xmax - board.xmin) / 100);

/**
 * Curves that can be evaluated here: functions of x only.
 *
 * @param {Array} elements element configs
 * @returns {Array} {expr, tree}
 */
export const plainCurves = (elements) => elements.filter((e) => e.kind === 'function' && typeof e.expr === 'string')
    .map((e) => {
        try {
            const tree = parse(e.expr);
            const names = variables(tree);
            names.delete('x');
            return names.size === 0 ? {expr: e.expr, tree} : null;
        } catch (ex) {
            return null;
        }
    }).filter((c) => c);

/**
 * Is a point on a curve?
 *
 * @param {number[]} p
 * @param {object} curve from plainCurves()
 * @param {number} tol
 * @returns {boolean}
 */
const onCurve = (p, curve, tol) => {
    try {
        return Math.abs(p[1] - evaluate(curve.tree, {x: p[0]})) <= tol + 1e-9;
    } catch (e) {
        return false;
    }
};

/**
 * Stable text for comparing rules.
 *
 * @param {string} type
 * @param {object} config
 * @returns {string}
 */
export const ruleKey = (type, config) => {
    const sorted = (v) => (Array.isArray(v) ? v.map(sorted)
        : v && typeof v === 'object' ? Object.fromEntries(Object.keys(v).sort().map((k) => [k, sorted(v[k])])) : v);
    return type + ' ' + JSON.stringify(sorted(config));
};

/**
 * Suggestions for the elements' answers.
 *
 * Each suggestion: {type, config, string (lang key), a (values for the string),
 * checked (recommended), element (id)}. For each element the recommended
 * suggestions together award full marks for that element; the others are
 * alternatives or extras.
 *
 * @param {Array} elements element configs from elementsjson
 * @param {object} board board settings
 * @returns {object} {suggestions, missing: ids of interactive elements without a usable answer}
 */
export const suggestRules = (elements, board) => {
    const tol = defaultTolerance(board);
    const curves = plainCurves(elements);
    const oned = board.type === 'numberline';
    const suggestions = [];
    const missing = [];
    const add = (element, type, config, string, a, checked) =>
        suggestions.push({element: element.id, type, config: {element: element.id, ...config}, string,
            a: {label: element.label || element.id, ...a}, checked});

    elements.forEach((e) => {
        if (e.kind === 'bars') {
            const n = Array.isArray(e.categories) ? e.categories.length : 0;
            const ok = n && Array.isArray(e.answer) && e.answer.length === n
                && e.answer.every((h) => typeof h === 'number' && Number.isFinite(h));
            if (!ok) {
                missing.push(e.id);
                return;
            }
            // Fixed bars are given, so only the movable ones are marked.
            const movable = e.categories.map((_, i) => i).filter((i) => !(e.fixed || []).includes(i));
            const label = e.label || '';
            // Recommended: credit bar by bar. Alternative: one rule for all of them.
            movable.forEach((i) => {
                const heights = e.categories.map((_, j) => (j === i ? tidy(e.answer[i]) : null));
                add(e, 'bar_heights', {heights}, 'suggest_bar_height',
                    {label, category: e.categories[i], h: tidy(e.answer[i])}, true);
            });
            const all = e.categories.map((_, j) => (movable.includes(j) ? tidy(e.answer[j]) : null));
            add(e, 'bar_heights', {heights: all}, 'suggest_bar_heights',
                {label, points: movable.map((i) => `${e.categories[i]} ${tidy(e.answer[i])}`).join(', ')}, false);
        } else if (e.kind === 'point' && oned) {
            if (!isPair(e.answer)) {
                missing.push(e.id);
                return;
            }
            add(e, 'value_at', {value: tidy(e.answer[0])}, 'suggest_value_at', {x: tidy(e.answer[0])}, true);
        } else if (e.kind === 'pointset' && oned) {
            if (!Array.isArray(e.answer) || !e.answer.length || !e.answer.every(isPair)) {
                missing.push(e.id);
                return;
            }
            const values = e.answer.map(([x]) => tidy(x));
            add(e, 'values_unordered', {values}, 'suggest_values_unordered', {points: values.join(', ')}, true);
            add(e, 'point_count', {min: values.length, max: values.length}, 'suggest_point_count', {n: values.length}, false);
        } else if (e.kind === 'interval') {
            const ok = Array.isArray(e.answer) && e.answer.length === 2
                && e.answer.every((end) => Array.isArray(end) && typeof end[0] === 'number' && ENDS.includes(end[1]));
            if (!ok) {
                missing.push(e.id);
                return;
            }
            const [lo, hi] = [...e.answer].sort((a, b) => a[0] - b[0]);
            const config = {
                from: lo[1] === 'inf' ? null : tidy(lo[0]),
                to: hi[1] === 'inf' ? null : tidy(hi[0]),
            };
            if (config.from !== null) {
                config.from_closed = lo[1] === 'closed';
            }
            if (config.to !== null) {
                config.to_closed = hi[1] === 'closed';
            }
            add(e, 'interval_matches', config, 'suggest_interval_matches', {points: intervalNotation(lo, hi)}, true);
        } else if (e.kind === 'point') {
            if (!isPair(e.answer)) {
                missing.push(e.id);
                return;
            }
            const p = e.answer;
            const on = curves.filter((c) => onCurve(p, c, tol));
            on.forEach((c, i) => add(e, 'point_on_function', {expr: c.expr}, 'suggest_point_on_function',
                {expr: c.expr}, i === 0));
            add(e, 'point_at', {x: tidy(p[0]), y: tidy(p[1])}, 'suggest_point_at',
                {x: tidy(p[0]), y: tidy(p[1])}, on.length === 0);
        } else if (e.kind === 'line') {
            if (!Array.isArray(e.answer) || e.answer.length !== 2 || !e.answer.every(isPair)) {
                missing.push(e.id);
                return;
            }
            const [[x0, y0], [x1, y1]] = e.answer;
            if (Math.abs(x1 - x0) < 1e-9) {
                add(e, 'line_matches', {x: tidy(x0)}, 'suggest_line_vertical', {x: tidy(x0)}, true);
            } else {
                const m = (y1 - y0) / (x1 - x0);
                const c = y0 - m * x0;
                add(e, 'line_matches', {slope: tidy(m), intercept: tidy(c)}, 'suggest_line_matches',
                    {m: tidy(m), c: tidy(c)}, true);
            }
        } else if (e.kind === 'pointset') {
            if (!Array.isArray(e.answer) || !e.answer.length || !e.answer.every(isPair)) {
                missing.push(e.id);
                return;
            }
            const targets = e.answer.map(([x, y]) => [tidy(x), tidy(y)]);
            add(e, 'points_unordered', {targets}, 'suggest_points_unordered',
                {points: targets.map(([x, y]) => `(${x}, ${y})`).join(', ')}, true);
            add(e, 'point_count', {min: targets.length, max: targets.length}, 'suggest_point_count',
                {n: targets.length}, false);
            curves.filter((c) => e.answer.every((p) => onCurve(p, c, tol))).forEach((c) =>
                add(e, 'points_all_on', {expr: c.expr}, 'suggest_points_all_on', {expr: c.expr}, false));
        }
    });
    return {suggestions, missing};
};

/**
 * Split 1 evenly over n rules, using the nearest allowed weights.
 *
 * @param {number} n number of rules
 * @param {number[]} allowed the weights the form offers
 * @returns {number[]} weights, as values from allowed
 */
export const evenWeights = (n, allowed) => {
    if (n < 1) {
        return [];
    }
    const nearest = (target) => allowed.reduce((best, v) => (Math.abs(v - target) < Math.abs(best - target) ? v : best));
    const share = nearest(1 / n);
    const weights = Array(n).fill(share);
    // Put any remainder on the first rule if an allowed weight gets closer to 100%.
    const rest = nearest(1 - share * (n - 1));
    if (Math.abs(share * (n - 1) + rest - 1) < Math.abs(share * n - 1)) {
        weights[0] = rest;
    }
    return weights;
};
