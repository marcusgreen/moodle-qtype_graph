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

namespace qtype_graph\local\element;

use qtype_graph\local\evaluator;
use qtype_graph\local\invalid_config_exception;

/**
 * A fixed curve y = f(x), sampled on the server.
 *
 * Config: id, label, expr, domain [xmin, xmax] (optional, defaults to board range).
 *
 * @package   qtype_graph
 * @copyright 2026 Marcus Green
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class fixed_function extends element {
    #[\Override]
    public function kind(): string {
        return 'function';
    }

    #[\Override]
    public function is_interactive(): bool {
        return false;
    }

    #[\Override]
    protected function validate(): void {
        $expr = $this->config['expr'] ?? '';
        if (!is_string($expr) || evaluator::syntax_error($expr) !== null) {
            throw new invalid_config_exception('errorelementnumber', $this->id . '.expr');
        }
        $this->validate_xy('domain', false);
    }

    #[\Override]
    public function export_for_js(evaluator $ev, array $board): array {
        $domain = self::eval_xy($this->config['domain'] ?? null, $ev) ?? [$board['xmin'], $board['xmax']];
        return parent::export_for_js($ev, $board) + [
            'points' => $ev->sample($this->config['expr'], $domain[0], $domain[1]),
        ];
    }
}
