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

namespace qtype_graph\local\ai;

/**
 * An AI back end for tests that gives canned replies and records the prompts.
 *
 * @package   qtype_graph
 * @copyright 2026 Marcus Green
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class fake_ai_backend extends backend {
    /** @var array replies to give, in order: string, or [null, error]. */
    public array $replies = [];

    /** @var string[] prompts received. */
    public array $prompts = [];

    /**
     * Constructor.
     *
     * @param array $replies replies to give, in order.
     */
    public function __construct(array $replies) {
        $this->replies = $replies;
    }

    #[\Override]
    public function get_unavailable_reason(\context $context): ?string {
        return null;
    }

    #[\Override]
    public function generate_text(\context $context, string $prompt): array {
        $this->prompts[] = $prompt;
        $reply = array_shift($this->replies);
        return is_array($reply) ? $reply : [$reply, null];
    }
}
