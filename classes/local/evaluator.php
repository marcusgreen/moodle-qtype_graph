<?php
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

namespace qtype_graph\local;

/**
 * Safe evaluation of teacher-supplied expressions.
 *
 * A small recursive-descent parser rather than core EvalMath, because
 * EvalMath gives comparisons higher precedence than arithmetic
 * (a + b > c means a + (b > c)) and raises PHP warnings on comparisons.
 * Expressions are parsed to a tree and walked; nothing reaches PHP eval()
 * or the browser. The grammar is small enough to mirror in JavaScript for
 * client-side slider curves later.
 *
 * Precedence, lowest first: ||, &&, comparisons (< <= > >= == !=),
 * + -, * / %, unary - + !, ^ (right associative).
 * Functions: see FUNCTIONS. Constants: pi, e. Names are case-insensitive.
 *
 * @package   qtype_graph
 * @copyright 2026 Marcus Green
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class evaluator {
    /** Functions: name => number of arguments (-1 means one or more). */
    const FUNCTIONS = [
        'sin' => 1, 'cos' => 1, 'tan' => 1, 'asin' => 1, 'acos' => 1, 'atan' => 1, 'atan2' => 2,
        'sinh' => 1, 'cosh' => 1, 'tanh' => 1,
        'sqrt' => 1, 'abs' => 1, 'ln' => 1, 'log' => 1, 'log10' => 1, 'exp' => 1,
        'floor' => 1, 'ceil' => 1, 'round' => 1, 'sign' => 1,
        'min' => -1, 'max' => -1, 'pow' => 2, 'if' => 3,
    ];

    /** Longest expression accepted. */
    const MAX_LENGTH = 1000;

    /** @var array variable name => value available to every expression. */
    protected array $vars;

    /** @var array cache of parsed expressions, keyed by expression. */
    protected static array $cache = [];

    /** @var array tokens of the expression being parsed. */
    private array $tokens = [];

    /** @var int position in $tokens. */
    private int $pos = 0;

    /**
     * Constructor.
     *
     * @param array $vars variable name => numeric value.
     */
    public function __construct(array $vars = []) {
        $this->vars = array_change_key_case($vars);
    }

    /**
     * Return a copy of this evaluator with extra variables.
     *
     * @param array $vars variable name => numeric value.
     * @return evaluator
     */
    public function with(array $vars): evaluator {
        return new evaluator(array_change_key_case($vars) + $this->vars);
    }

    /**
     * Evaluate an expression.
     *
     * @param string $expr the expression.
     * @param array $extra extra variables for this call only.
     * @return float
     * @throws evaluation_exception if the expression is invalid or cannot be evaluated.
     */
    public function evaluate(string $expr, array $extra = []): float {
        $tree = self::parse($expr);
        $vars = array_change_key_case($extra) + $this->vars + ['pi' => M_PI, 'e' => M_E];
        try {
            $result = self::walk($tree, $vars);
        } catch (\ArithmeticError | \ValueError | \UnexpectedValueException $e) {
            throw new evaluation_exception($expr, $e->getMessage());
        }
        if (!is_finite($result)) {
            throw new evaluation_exception($expr, 'not a finite number');
        }
        return $result;
    }

    /**
     * Evaluate a value that may be a plain number or an expression.
     *
     * @param mixed $value number or expression string.
     * @return float
     */
    public function value($value): float {
        if (is_int($value) || is_float($value) || is_numeric($value)) {
            return (float) $value;
        }
        return $this->evaluate((string) $value);
    }

    /**
     * Check an expression parses, without evaluating it.
     *
     * @param string $expr the expression.
     * @return string|null error message, or null if valid.
     */
    public static function syntax_error(string $expr): ?string {
        if (trim($expr) === '') {
            return get_string('errorexpressionempty', 'qtype_graph');
        }
        try {
            self::parse($expr);
        } catch (evaluation_exception $e) {
            return $e->getMessage();
        }
        return null;
    }

    /**
     * Sample y = f(x) at regular intervals for drawing.
     *
     * Points where f is undefined are returned as null, so the renderer can
     * break the curve there.
     *
     * @param string $expr expression in x.
     * @param float $xmin start of range.
     * @param float $xmax end of range.
     * @param int $samples number of intervals.
     * @return array of [x, y] or null.
     */
    public function sample(string $expr, float $xmin, float $xmax, int $samples = 200): array {
        $points = [];
        $step = ($xmax - $xmin) / $samples;
        for ($i = 0; $i <= $samples; $i++) {
            $x = $xmin + $i * $step;
            try {
                $points[] = [round($x, 6), round($this->evaluate($expr, ['x' => $x]), 6)];
            } catch (evaluation_exception $e) {
                $points[] = null;
            }
        }
        return $points;
    }

    /**
     * Parse an expression to a tree, using the cache.
     *
     * Nodes: ['n', value], ['v', name], ['u', op, node], ['b', op, left, right], ['f', name, args].
     *
     * @param string $expr the expression.
     * @return array tree.
     */
    public static function parse(string $expr): array {
        if (isset(self::$cache[$expr])) {
            return self::$cache[$expr];
        }
        if (strlen($expr) > self::MAX_LENGTH) {
            throw new evaluation_exception(shorten_text($expr, 50), 'too long');
        }
        $parser = new evaluator();
        $parser->tokens = self::tokenise($expr);
        $parser->pos = 0;
        $tree = $parser->parse_or($expr);
        if ($parser->pos < count($parser->tokens)) {
            throw new evaluation_exception($expr, 'unexpected "' . $parser->tokens[$parser->pos][1] . '"');
        }
        if (count(self::$cache) > 500) {
            self::$cache = [];
        }
        return self::$cache[$expr] = $tree;
    }

    /**
     * Split an expression into tokens.
     *
     * @param string $expr the expression.
     * @return array list of [type, text] with type n (number), v (name) or o (operator/punctuation).
     */
    protected static function tokenise(string $expr): array {
        $pattern = '~\s*(?:(\d+\.?\d*(?:e[+-]?\d+)?|\.\d+(?:e[+-]?\d+)?)|([a-z_][a-z0-9_]*)|'
            . '(<=|>=|==|!=|&&|\|\||[-+*/%^()<>!,]))~Ai';
        $tokens = [];
        $offset = 0;
        $length = strlen($expr);
        while ($offset < $length) {
            if (trim(substr($expr, $offset)) === '') {
                break;
            }
            if (!preg_match($pattern, $expr, $m, 0, $offset)) {
                $bad = trim(substr($expr, $offset))[0];
                throw new evaluation_exception($expr, 'illegal character "' . $bad . '"');
            }
            if (isset($m[1]) && $m[1] !== '') {
                $tokens[] = ['n', $m[1]];
            } else if (isset($m[2]) && $m[2] !== '') {
                $tokens[] = ['v', strtolower($m[2])];
            } else {
                $tokens[] = ['o', $m[3]];
            }
            $offset += strlen($m[0]);
        }
        return $tokens;
    }

    /**
     * Consume the next token if it is one of the given operators.
     *
     * @param array $ops operators.
     * @return string|null the operator consumed.
     */
    private function accept(array $ops): ?string {
        $token = $this->tokens[$this->pos] ?? null;
        if ($token && $token[0] === 'o' && in_array($token[1], $ops, true)) {
            $this->pos++;
            return $token[1];
        }
        return null;
    }

    /**
     * Parse a left-associative binary level.
     *
     * @param string $expr whole expression, for errors.
     * @param array $ops operators at this level.
     * @param callable $next parser for the next level.
     * @return array tree.
     */
    private function binary(string $expr, array $ops, callable $next): array {
        $left = $next($expr);
        while (($op = $this->accept($ops)) !== null) {
            $left = ['b', $op, $left, $next($expr)];
        }
        return $left;
    }

    /**
     * Logical or.
     *
     * @param string $expr whole expression.
     * @return array
     */
    private function parse_or(string $expr): array {
        return $this->binary($expr, ['||'], fn($e) => $this->parse_and($e));
    }

    /**
     * Logical and.
     *
     * @param string $expr whole expression.
     * @return array
     */
    private function parse_and(string $expr): array {
        return $this->binary($expr, ['&&'], fn($e) => $this->parse_compare($e));
    }

    /**
     * Comparisons.
     *
     * @param string $expr whole expression.
     * @return array
     */
    private function parse_compare(string $expr): array {
        return $this->binary($expr, ['<', '<=', '>', '>=', '==', '!='], fn($e) => $this->parse_add($e));
    }

    /**
     * Addition and subtraction.
     *
     * @param string $expr whole expression.
     * @return array
     */
    private function parse_add(string $expr): array {
        return $this->binary($expr, ['+', '-'], fn($e) => $this->parse_mul($e));
    }

    /**
     * Multiplication, division, remainder.
     *
     * @param string $expr whole expression.
     * @return array
     */
    private function parse_mul(string $expr): array {
        return $this->binary($expr, ['*', '/', '%'], fn($e) => $this->parse_unary($e));
    }

    /**
     * Unary operators. -x^2 is -(x^2).
     *
     * @param string $expr whole expression.
     * @return array
     */
    private function parse_unary(string $expr): array {
        if (($op = $this->accept(['-', '+', '!'])) !== null) {
            return ['u', $op, $this->parse_unary($expr)];
        }
        return $this->parse_power($expr);
    }

    /**
     * Powers, right associative.
     *
     * @param string $expr whole expression.
     * @return array
     */
    private function parse_power(string $expr): array {
        $base = $this->parse_primary($expr);
        if ($this->accept(['^']) !== null) {
            return ['b', '^', $base, $this->parse_unary($expr)];
        }
        return $base;
    }

    /**
     * Numbers, names, function calls and brackets.
     *
     * @param string $expr whole expression.
     * @return array
     */
    private function parse_primary(string $expr): array {
        $token = $this->tokens[$this->pos] ?? null;
        if (!$token) {
            throw new evaluation_exception($expr, 'unexpected end');
        }
        $this->pos++;
        if ($token[0] === 'n') {
            return ['n', (float) $token[1]];
        }
        if ($token[0] === 'v') {
            if ($this->accept(['(']) === null) {
                return ['v', $token[1]];
            }
            $name = $token[1];
            if (!isset(self::FUNCTIONS[$name])) {
                throw new evaluation_exception($expr, 'unknown function "' . $name . '"');
            }
            $args = [$this->parse_or($expr)];
            while ($this->accept([',']) !== null) {
                $args[] = $this->parse_or($expr);
            }
            if ($this->accept([')']) === null) {
                throw new evaluation_exception($expr, 'missing ")"');
            }
            $arity = self::FUNCTIONS[$name];
            if ($arity >= 0 && count($args) !== $arity) {
                throw new evaluation_exception($expr, '"' . $name . '" needs ' . $arity . ' argument(s)');
            }
            return ['f', $name, $args];
        }
        if ($token[1] === '(') {
            $node = $this->parse_or($expr);
            if ($this->accept([')']) === null) {
                throw new evaluation_exception($expr, 'missing ")"');
            }
            return $node;
        }
        throw new evaluation_exception($expr, 'unexpected "' . $token[1] . '"');
    }

    /**
     * Evaluate a tree.
     *
     * @param array $node tree.
     * @param array $vars variables.
     * @return float
     */
    protected static function walk(array $node, array $vars): float {
        switch ($node[0]) {
            case 'n':
                return $node[1];
            case 'v':
                if (!array_key_exists($node[1], $vars)) {
                    throw new \UnexpectedValueException('undefined variable "' . $node[1] . '"');
                }
                return (float) $vars[$node[1]];
            case 'u':
                $v = self::walk($node[2], $vars);
                return match ($node[1]) {
                    '-' => -$v,
                    '+' => $v,
                    '!' => (float) ($v == 0),
                };
            case 'b':
                $op = $node[1];
                $a = self::walk($node[2], $vars);
                // Short circuit so if-like guards work: x != 0 && 1/x > 2.
                if ($op === '&&') {
                    return (float) ($a != 0 && self::walk($node[3], $vars) != 0);
                }
                if ($op === '||') {
                    return (float) ($a != 0 || self::walk($node[3], $vars) != 0);
                }
                $b = self::walk($node[3], $vars);
                return match ($op) {
                    '+' => $a + $b,
                    '-' => $a - $b,
                    '*' => $a * $b,
                    '/' => $b == 0 ? throw new \DivisionByZeroError('division by zero') : $a / $b,
                    '%' => $b == 0 ? throw new \DivisionByZeroError('division by zero') : fmod($a, $b),
                    '^' => $a ** $b,
                    '<' => (float) ($a < $b),
                    '<=' => (float) ($a <= $b),
                    '>' => (float) ($a > $b),
                    '>=' => (float) ($a >= $b),
                    '==' => (float) (abs($a - $b) < 1e-9),
                    '!=' => (float) (abs($a - $b) >= 1e-9),
                };
            case 'f':
                if ($node[1] === 'if') {
                    return self::walk($node[2][0], $vars) != 0
                        ? self::walk($node[2][1], $vars) : self::walk($node[2][2], $vars);
                }
                $args = array_map(fn($arg) => self::walk($arg, $vars), $node[2]);
                return self::call($node[1], $args);
        }
        throw new \coding_exception('bad node');
    }

    /**
     * Call a function.
     *
     * @param string $name function name.
     * @param float[] $args arguments.
     * @return float
     */
    protected static function call(string $name, array $args): float {
        $x = $args[0];
        $domain = fn(bool $ok) => $ok ? null : throw new \ValueError($name . ' outside domain');
        switch ($name) {
            case 'sqrt':
                $domain($x >= 0);
                return sqrt($x);
            case 'ln':
            case 'log':
                $domain($x > 0);
                return log($x);
            case 'log10':
                $domain($x > 0);
                return log10($x);
            case 'asin':
            case 'acos':
                $domain(abs($x) <= 1);
                return $name($x);
            case 'sign':
                return $x <=> 0;
            case 'round':
                return round($x);
            case 'min':
                return min($args);
            case 'max':
                return max($args);
            case 'pow':
                return $args[0] ** $args[1];
            case 'atan2':
                return atan2($args[0], $args[1]);
            default:
                // Remaining names are PHP functions of one argument, all in FUNCTIONS.
                return $name($x);
        }
    }
}
