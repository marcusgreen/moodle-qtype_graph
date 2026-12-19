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
 * An AI system that can turn a prompt into text, for drafting questions.
 *
 * Like local_imageeditor: the core AI subsystem or local_ai_manager, chosen
 * in the plugin settings.
 *
 * @package   qtype_graph
 * @copyright 2026 Marcus Green
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class backend {
    /** The back ends, by setting value. */
    const BACKENDS = [
        'core_ai_subsystem' => core_ai::class,
        'local_ai_manager' => local_ai_manager::class,
    ];

    /** The back end used when none is set. */
    const DEFAULT = 'core_ai_subsystem';

    /** @var backend|null back end used instead of the configured one, in unit tests. */
    protected static ?backend $testing = null;

    /**
     * The back end chosen in the settings.
     *
     * @return backend
     */
    public static function get(): backend {
        if (self::$testing && defined('PHPUNIT_TEST') && PHPUNIT_TEST) {
            return self::$testing;
        }
        $name = get_config('qtype_graph', 'aibackend') ?: self::DEFAULT;
        $class = self::BACKENDS[$name] ?? self::BACKENDS[self::DEFAULT];
        return new $class();
    }

    /**
     * Use this back end in unit tests.
     *
     * @param backend|null $backend null to go back to the configured one.
     */
    public static function set_for_testing(?backend $backend): void {
        self::$testing = $backend;
    }

    /**
     * The setting value for this back end.
     *
     * @return string
     */
    public function get_name(): string {
        return (string) array_search(static::class, self::BACKENDS);
    }

    /**
     * Whether the current user can draft with AI here. Only settings are
     * checked; nothing is sent to the AI system.
     *
     * @param \context $context context of the question being edited.
     * @return string|null why it is not available, or null if it is.
     */
    abstract public function get_unavailable_reason(\context $context): ?string;

    /**
     * Anything the user must do first, such as accepting a policy.
     *
     * @param \context $context
     * @return string|null why the user cannot draft yet, or null.
     */
    public function get_precondition_error(\context $context): ?string {
        return null;
    }

    /**
     * Send a prompt and get the reply.
     *
     * @param \context $context context of the question being edited.
     * @param string $prompt the prompt.
     * @return array [string|null reply, string|null error].
     */
    abstract public function generate_text(\context $context, string $prompt): array;
}
