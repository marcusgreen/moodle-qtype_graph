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
 * Expression evaluator, a mirror of classes/local/evaluator.php.
 *
 * Used in the browser only for previews and suggestions; marking always
 * uses the PHP evaluator. Keep the grammar and functions in step with it.
 * Framework agnostic, like the engine.
 *
 * @module     qtype_graph/expression
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/** Functions: name => number of arguments (-1 means one or more). */
const FUNCTIONS = {
    sin: 1, cos: 1, tan: 1, asin: 1, acos: 1, atan: 1, atan2: 2,
    sinh: 1, cosh: 1, tanh: 1,
    sqrt: 1, abs: 1, ln: 1, log: 1, log10: 1, exp: 1,
    floor: 1, ceil: 1, round: 1, sign: 1,
    min: -1, max: -1, pow: 2, 'if': 3,
};

const TOKEN = /\s*(?:(\d+\.?\d*(?:e[+-]?\d+)?|\.\d+(?:e[+-]?\d+)?)|([a-z_][a-z0-9_]*)|(<=|>=|==|!=|&&|\|\||[-+*/%^()<>!,]))/iy;

/**
 * Split into tokens.
 *
 * @param {string} expr
 * @returns {Array} [type, text] with type n, v or o
 */
const tokenise = (expr) => {
    const tokens = [];
    TOKEN.lastIndex = 0;
    while (expr.slice(TOKEN.lastIndex).trim() !== '') {
        const m = TOKEN.exec(expr);
        if (!m) {
            throw new Error(`illegal character in "${expr}"`);
        }
        if (m[1] !== undefined) {
            tokens.push(['n', m[1]]);
        } else if (m[2] !== undefined) {
            tokens.push(['v', m[2].toLowerCase()]);
        } else {
            tokens.push(['o', m[3]]);
        }
    }
    return tokens;
};

/**
 * Parse an expression to a tree, with the same node shapes as the PHP class.
 *
 * @param {string} expr
 * @returns {Array} tree
 * @throws {Error} on a syntax error
 */
export const parse = (expr) => {
    const tokens = tokenise(expr);
    let pos = 0;
    const accept = (ops) => {
        const t = tokens[pos];
        if (t && t[0] === 'o' && ops.includes(t[1])) {
            pos++;
            return t[1];
        }
        return null;
    };
    const binary = (ops, next) => () => {
        let left = next();
        let op;
        while ((op = accept(ops)) !== null) {
            left = ['b', op, left, next()];
        }
        return left;
    };
    let parseOr = null;
    const primary = () => {
        const t = tokens[pos++];
        if (!t) {
            throw new Error('unexpected end');
        }
        if (t[0] === 'n') {
            return ['n', parseFloat(t[1])];
        }
        if (t[0] === 'v') {
            if (accept(['(']) === null) {
                return ['v', t[1]];
            }
            if (!(t[1] in FUNCTIONS)) {
                throw new Error(`unknown function "${t[1]}"`);
            }
            const args = [parseOr()];
            while (accept([',']) !== null) {
                args.push(parseOr());
            }
            if (accept([')']) === null) {
                throw new Error('missing ")"');
            }
            if (FUNCTIONS[t[1]] >= 0 && args.length !== FUNCTIONS[t[1]]) {
                throw new Error(`"${t[1]}" needs ${FUNCTIONS[t[1]]} argument(s)`);
            }
            return ['f', t[1], args];
        }
        if (t[1] === '(') {
            const node = parseOr();
            if (accept([')']) === null) {
                throw new Error('missing ")"');
            }
            return node;
        }
        throw new Error(`unexpected "${t[1]}"`);
    };
    const unary = () => {
        const op = accept(['-', '+', '!']);
        return op !== null ? ['u', op, unary()] : power();
    };
    const power = () => {
        const base = primary();
        return accept(['^']) !== null ? ['b', '^', base, unary()] : base;
    };
    const mul = binary(['*', '/', '%'], unary);
    const add = binary(['+', '-'], mul);
    const compare = binary(['<', '<=', '>', '>=', '==', '!='], add);
    const and = binary(['&&'], compare);
    parseOr = binary(['||'], and);
    const tree = parseOr();
    if (pos < tokens.length) {
        throw new Error(`unexpected "${tokens[pos][1]}"`);
    }
    return tree;
};

/**
 * Names of the variables an expression uses.
 *
 * @param {Array} tree
 * @returns {Set<string>}
 */
export const variables = (tree) => {
    const names = new Set();
    const visit = (node) => {
        if (node[0] === 'v') {
            names.add(node[1]);
        } else if (node[0] === 'u') {
            visit(node[2]);
        } else if (node[0] === 'b') {
            visit(node[2]);
            visit(node[3]);
        } else if (node[0] === 'f') {
            node[2].forEach(visit);
        }
    };
    visit(tree);
    names.delete('pi');
    names.delete('e');
    return names;
};

/**
 * Call a function, failing outside its domain like the PHP version.
 *
 * @param {string} name
 * @param {number[]} args
 * @returns {number}
 */
const call = (name, args) => {
    const x = args[0];
    const domain = (ok) => {
        if (!ok) {
            throw new Error(`${name} outside domain`);
        }
    };
    switch (name) {
        case 'sqrt': domain(x >= 0); return Math.sqrt(x);
        case 'ln': case 'log': domain(x > 0); return Math.log(x);
        case 'log10': domain(x > 0); return Math.log10(x);
        case 'asin': domain(Math.abs(x) <= 1); return Math.asin(x);
        case 'acos': domain(Math.abs(x) <= 1); return Math.acos(x);
        // PHP round() rounds halves away from zero.
        case 'round': return Math.sign(x) * Math.round(Math.abs(x));
        case 'pow': return args[0] ** args[1];
        case 'min': return Math.min(...args);
        case 'max': return Math.max(...args);
        default: return Math[name](...args);
    }
};

/**
 * Evaluate a tree.
 *
 * @param {Array} node
 * @param {object} vars name => number
 * @returns {number}
 * @throws {Error} for undefined variables, division by zero or domain errors
 */
const walk = (node, vars) => {
    switch (node[0]) {
        case 'n':
            return node[1];
        case 'v':
            if (!(node[1] in vars)) {
                throw new Error(`undefined variable "${node[1]}"`);
            }
            return vars[node[1]];
        case 'u': {
            const v = walk(node[2], vars);
            return node[1] === '-' ? -v : node[1] === '+' ? v : Number(v === 0);
        }
        case 'b': {
            const op = node[1];
            const a = walk(node[2], vars);
            if (op === '&&') {
                return Number(a !== 0 && walk(node[3], vars) !== 0);
            }
            if (op === '||') {
                return Number(a !== 0 || walk(node[3], vars) !== 0);
            }
            const b = walk(node[3], vars);
            switch (op) {
                case '+': return a + b;
                case '-': return a - b;
                case '*': return a * b;
                case '/':
                    if (b === 0) {
                        throw new Error('division by zero');
                    }
                    return a / b;
                case '%':
                    if (b === 0) {
                        throw new Error('division by zero');
                    }
                    return a % b;
                case '^': return a ** b;
                case '<': return Number(a < b);
                case '<=': return Number(a <= b);
                case '>': return Number(a > b);
                case '>=': return Number(a >= b);
                case '==': return Number(Math.abs(a - b) < 1e-9);
                case '!=': return Number(Math.abs(a - b) >= 1e-9);
            }
            throw new Error(`bad operator ${op}`);
        }
        case 'f':
            if (node[1] === 'if') {
                return walk(node[2][0], vars) !== 0 ? walk(node[2][1], vars) : walk(node[2][2], vars);
            }
            return call(node[1], node[2].map((arg) => walk(arg, vars)));
    }
    throw new Error('bad node');
};

/**
 * Evaluate an expression or parsed tree.
 *
 * @param {string|Array} expr expression or tree from parse()
 * @param {object} vars name => number
 * @returns {number}
 * @throws {Error} if invalid or not a finite number
 */
export const evaluate = (expr, vars = {}) => {
    const tree = typeof expr === 'string' ? parse(expr) : expr;
    const lower = Object.fromEntries(Object.entries(vars).map(([k, v]) => [k.toLowerCase(), v]));
    const result = walk(tree, {pi: Math.PI, e: Math.E, ...lower});
    if (!Number.isFinite(result)) {
        throw new Error('not a finite number');
    }
    return result;
};

/**
 * Sample y = f(x) for drawing, null where undefined. Same as evaluator::sample().
 *
 * @param {string} expr
 * @param {number} xmin
 * @param {number} xmax
 * @param {number} samples
 * @returns {Array} [x, y] or null
 */
export const sample = (expr, xmin, xmax, samples = 200) => {
    const tree = parse(expr);
    const points = [];
    const step = (xmax - xmin) / samples;
    for (let i = 0; i <= samples; i++) {
        const x = xmin + i * step;
        try {
            points.push([x, evaluate(tree, {x})]);
        } catch (e) {
            points.push(null);
        }
    }
    return points;
};
