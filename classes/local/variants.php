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
 * Parses variable definitions and generates variant datasets.
 *
 * One definition per line:
 *   a = {1, 2, 5}      pick one value from a set
 *   b = [1, 10]        integer in range
 *   c = [0, 2, 0.5]    range with step
 *   d = a*b + c        derived from earlier variables
 * Lines starting with # are comments.
 *
 * @package   qtype_graph
 * @copyright 2026 Marcus Green
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class variants {
    /** Maximum variants a question can have. */
    const MAX_VARIANTS = 100;

    /** Attempts per requested variant before giving up on the condition. */
    const TRIES_PER_VARIANT = 50;

    /** Names that cannot be used for variables. */
    const RESERVED = ['x', 'y', 'e', 'pi'];

    /**
     * Parse definitions.
     *
     * @param string $text the definitions.
     * @return array of ['name' => string, 'type' => set|range|expr, ...].
     * @throws \moodle_exception with a line-specific message on error.
     */
    public static function parse(string $text): array {
        $defs = [];
        foreach (preg_split('~\R~', $text) as $lineno => $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            $a = (object) ['line' => $lineno + 1, 'text' => s($line)];
            if (!preg_match('~^([a-z][a-z0-9]*)\s*=\s*(.+)$~', $line, $m)) {
                throw new \moodle_exception('errorvariablesyntax', 'qtype_graph', '', $a);
            }
            [, $name, $rhs] = $m;
            if (in_array($name, self::RESERVED) || isset($defs[$name])) {
                $a->name = $name;
                throw new \moodle_exception('errorvariablename', 'qtype_graph', '', $a);
            }
            if (preg_match('~^\{(.+)\}$~', $rhs, $m)) {
                $values = array_map('trim', explode(',', $m[1]));
                foreach ($values as $v) {
                    if (!is_numeric($v)) {
                        throw new \moodle_exception('errorvariablesyntax', 'qtype_graph', '', $a);
                    }
                }
                $defs[$name] = ['name' => $name, 'type' => 'set', 'values' => array_map('floatval', $values)];
            } else if (preg_match('~^\[(.+)\]$~', $rhs, $m)) {
                $parts = array_map('trim', explode(',', $m[1]));
                if (count($parts) < 2 || count($parts) > 3 || array_filter($parts, fn($p) => !is_numeric($p))) {
                    throw new \moodle_exception('errorvariablesyntax', 'qtype_graph', '', $a);
                }
                [$min, $max] = [(float) $parts[0], (float) $parts[1]];
                $step = isset($parts[2]) ? (float) $parts[2] : 1.0;
                if ($step <= 0 || $max < $min) {
                    throw new \moodle_exception('errorvariablesyntax', 'qtype_graph', '', $a);
                }
                $defs[$name] = ['name' => $name, 'type' => 'range', 'min' => $min, 'max' => $max, 'step' => $step];
            } else {
                if (evaluator::syntax_error($rhs) !== null) {
                    throw new \moodle_exception('errorvariablesyntax', 'qtype_graph', '', $a);
                }
                $defs[$name] = ['name' => $name, 'type' => 'expr', 'expr' => $rhs];
            }
        }
        return array_values($defs);
    }

    /**
     * Generate distinct datasets.
     *
     * @param array $defs parsed definitions.
     * @param int $count how many variants are wanted.
     * @param string $condition expression each dataset must make non-zero, or ''.
     * @param int|null $seed seed for repeatable datasets (previews), or null for random.
     * @return array list of name => value arrays. At least one entry, which is
     *      empty if there are no variables.
     * @throws \moodle_exception if no dataset satisfies the condition.
     */
    public static function generate(array $defs, int $count, string $condition = '', ?int $seed = null): array {
        if (!$defs) {
            return [[]];
        }
        $count = max(1, min($count, self::MAX_VARIANTS));
        $random = new \Random\Randomizer($seed === null ? new \Random\Engine\Secure() : new \Random\Engine\Mt19937($seed));
        $datasets = [];
        for ($try = 0; $try < $count * self::TRIES_PER_VARIANT && count($datasets) < $count; $try++) {
            try {
                $vars = self::pick($defs, $random);
                if (trim($condition) !== '' && !(new evaluator($vars))->evaluate($condition)) {
                    continue;
                }
            } catch (evaluation_exception $e) {
                continue;
            }
            $datasets[json_encode($vars)] = $vars;
        }
        if (!$datasets) {
            throw new \moodle_exception('errornovariants', 'qtype_graph');
        }
        return array_values($datasets);
    }

    /**
     * Pick one random value for each variable.
     *
     * @param array $defs parsed definitions.
     * @param \Random\Randomizer $random source of random numbers.
     * @return array name => value.
     */
    protected static function pick(array $defs, \Random\Randomizer $random): array {
        $vars = [];
        foreach ($defs as $def) {
            switch ($def['type']) {
                case 'set':
                    $vars[$def['name']] = $def['values'][$random->getInt(0, count($def['values']) - 1)];
                    break;
                case 'range':
                    $steps = (int) floor(($def['max'] - $def['min']) / $def['step'] + 1e-9);
                    $vars[$def['name']] = round($def['min'] + $random->getInt(0, $steps) * $def['step'], 10);
                    break;
                case 'expr':
                    $vars[$def['name']] = round((new evaluator($vars))->evaluate($def['expr']), 10);
                    break;
            }
        }
        return $vars;
    }

    /**
     * Replace {name} placeholders in text with variable values.
     *
     * @param string $text text containing placeholders.
     * @param array $vars name => value.
     * @return string
     */
    public static function substitute(string $text, array $vars): string {
        if (!$vars) {
            return $text;
        }
        return preg_replace_callback('~\{([a-z][a-z0-9]*)\}~', function ($m) use ($vars) {
            return array_key_exists($m[1], $vars) ? format_float($vars[$m[1]], -1) : $m[0];
        }, $text);
    }
}
