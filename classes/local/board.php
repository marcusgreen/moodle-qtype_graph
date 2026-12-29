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
 * Board settings, including the board type.
 *
 * The type travels inside the settings ('type'), so the definition, the
 * preview, the engine and the renderer all know it. See PLAN.md section 2.
 *
 * @package   qtype_graph
 * @copyright 2026 Marcus Green
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class board {
    /** Supported board types. */
    const TYPES = ['cartesian', 'numberline', 'bar'];

    /** Element kinds each board type allows. */
    const KINDS = [
        'cartesian' => ['point', 'pointset', 'line', 'function', 'fixedpoint'],
        'numberline' => ['point', 'pointset', 'interval', 'fixedpoint'],
        'bar' => ['bars'],
    ];

    /** Default settings. */
    const DEFAULTS = [
        'type' => 'cartesian',
        'xmin' => -10.0,
        'xmax' => 10.0,
        'ymin' => -10.0,
        'ymax' => 10.0,
        'xstep' => 1.0,
        'ystep' => 1.0,
        'snap' => 1.0,
        'xlabel' => 'x',
        'ylabel' => 'y',
        'grid' => true,
    ];

    /**
     * Merge config with defaults and check it.
     *
     * @param array $config decoded board config.
     * @return array complete settings.
     */
    public static function normalise(array $config): array {
        $board = array_intersect_key($config, self::DEFAULTS) + self::DEFAULTS;
        if (!in_array($board['type'], self::TYPES, true)) {
            throw new invalid_config_exception('errorboard', 'type');
        }
        if ($board['type'] === 'numberline') {
            // One dimension: y is always 0, drawn in a short band around the line.
            $board = ['ymin' => -1.0, 'ymax' => 1.0, 'ystep' => 1.0, 'grid' => false] + $board;
        }
        if ($board['type'] === 'bar') {
            // Categories go along x, one per bar, from the bars element; the x settings are not used.
            $board = ['xmin' => 0.0, 'xmax' => 1.0, 'xstep' => 1.0] + $board;
        }
        foreach (['xmin', 'xmax', 'ymin', 'ymax', 'xstep', 'ystep', 'snap'] as $key) {
            if (!is_numeric($board[$key])) {
                throw new invalid_config_exception('errorboard', $key);
            }
            $board[$key] = (float) $board[$key];
        }
        if ($board['xmin'] >= $board['xmax'] || $board['ymin'] >= $board['ymax']) {
            throw new invalid_config_exception('errorboard', 'range');
        }
        if ($board['xstep'] <= 0 || $board['ystep'] <= 0 || $board['snap'] < 0) {
            throw new invalid_config_exception('errorboard', 'step');
        }
        $board['xlabel'] = (string) $board['xlabel'];
        $board['ylabel'] = (string) $board['ylabel'];
        $board['grid'] = (bool) $board['grid'];
        return $board;
    }

    /**
     * Default tolerance for comparisons: half the snap step, or a hundredth
     * of the x range when snapping is off.
     *
     * @param array $board normalised board.
     * @return float
     */
    public static function default_tolerance(array $board): float {
        return $board['snap'] > 0 ? $board['snap'] / 2 : ($board['xmax'] - $board['xmin']) / 100;
    }
}
