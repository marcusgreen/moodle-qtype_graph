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

/**
 * Creates sample graph questions in a course question bank, and a quiz using them.
 *
 * Development tool for demo sites, not part of the plugin. Usage:
 *   php question/type/graph/tools/samples.php <courseid> <qbankid> [examples|easy] [quizcmid]
 * "examples" (the default) shows the range of the question type; "easy" is
 * very simple questions for beginners. With a quiz cmid, the questions that
 * quiz does not have yet (by name) are added to it instead of making a new quiz;
 * a quiz that has attempts is left alone.
 *
 * @package   qtype_graph
 * @copyright 2026 Marcus Green
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);
require(__DIR__ . '/../../../../config.php');
require_once($CFG->dirroot . '/question/engine/tests/helpers.php');
require_once($CFG->dirroot . '/lib/testing/generator/lib.php');
require_once($CFG->dirroot . '/question/tests/generator/lib.php');
require_once($CFG->dirroot . '/mod/quiz/locallib.php');
require_once($CFG->libdir . '/questionlib.php');
\core\session\manager::set_user(get_admin());
// Initialise output first: the module generator refuses if creating an activity does it.
$PAGE->set_context(context_system::instance());
$PAGE->set_url('/');
$PAGE->get_renderer('core');

[, $courseid, $qbankid, $set, $quizcmid] = $argv + [null, 0, 0, 'examples', 0];
if (!$courseid || !$qbankid || !in_array($set, ['examples', 'easy'])) {
    cli_error('Usage: php question/type/graph/tools/samples.php <courseid> <qbankid> [examples|easy] [quizcmid]');
}
$qbankcm = get_coursemodule_from_instance('qbank', $qbankid, $courseid, false, MUST_EXIST);
$category = question_get_default_category(context_module::instance($qbankcm->id)->id, true);

$hints = [
    ['text' => '<p>Read the feedback, fix the parts that are wrong, then check again.</p>', 'format' => FORMAT_HTML],
    ['text' => '<p>Use "Enter coordinates as numbers" under the graph if dragging is fiddly.</p>', 'format' => FORMAT_HTML],
];
$p = fn($text) => ['text' => $text, 'format' => FORMAT_HTML];

$questions = [
    [
        'name' => 'Graph 1: Plot a straight line',
        'text' => '<p>Plot two different points on the line <strong>y = 2x − 3</strong>.</p>'
            . '<p>Drag A and B from the tray onto the graph, or type their coordinates in the table under it.</p>',
        'general' => '<p>Every point (x, 2x − 3) is on the line, for example (0, −3), (1, −1) and (2, 1).</p>',
        'elements' => [
            ['kind' => 'point', 'id' => 'a', 'label' => 'A', 'answer' => [0, -3]],
            ['kind' => 'point', 'id' => 'b', 'label' => 'B', 'answer' => [2, 1]],
        ],
        'rules' => [
            ['point_on_function', ['element' => 'a', 'expr' => '2*x - 3'], 0.4,
                'A is not on y = 2x − 3. Choose an x, work out 2x − 3, and use that as y.'],
            ['point_on_function', ['element' => 'b', 'expr' => '2*x - 3'], 0.4,
                'B is not on y = 2x − 3. Choose an x, work out 2x − 3, and use that as y.'],
            ['expression', ['expr' => 'a_x != b_x', 'elements' => ['a', 'b']], 0.2,
                'A and B should be two different points.'],
        ],
    ],
    [
        'name' => 'Graph 2: Roots of a quadratic',
        'text' => '<p>The graph shows <strong>y = x² − x − 6</strong>.</p>'
            . '<p>Mark every point where the curve crosses the x-axis. Use "Add point" for each one.</p>',
        'general' => '<p>x² − x − 6 = (x + 2)(x − 3), so y = 0 when x = −2 or x = 3.</p>',
        'elements' => [
            ['kind' => 'function', 'id' => 'f', 'expr' => 'x^2 - x - 6'],
            ['kind' => 'pointset', 'id' => 's', 'label' => 'R', 'min' => 0, 'max' => 4, 'answer' => [[-2, 0], [3, 0]]],
        ],
        'rules' => [
            ['points_unordered', ['element' => 's', 'targets' => [[-2, 0], [3, 0]]], 1.0,
                'Look for every place where the curve meets the x-axis (y = 0). There are two, and only two.'],
        ],
    ],
    [
        'name' => 'Graph 3: Draw a line from its equation',
        'text' => '<p>Drag the two handles of the line so that it shows <strong>y = −½x + 2</strong>.</p>',
        'general' => '<p>The line crosses the y-axis at (0, 2), and goes down 1 for every 2 across, '
            . 'so it also passes through (2, 1) and (4, 0).</p>',
        'elements' => [
            ['kind' => 'line', 'id' => 'l', 'label' => 'L', 'style' => 'line',
                'start' => [[-6, -6], [-2, -6]], 'answer' => [[0, 2], [4, 0]]],
        ],
        'rules' => [
            ['expression', ['expr' => 'abs(l_c - 2) < 0.01', 'elements' => ['l']], 0.5,
                'The line should cross the y-axis at (0, 2).'],
            ['expression', ['expr' => 'abs(l_m + 0.5) < 0.01', 'elements' => ['l']], 0.5,
                'The gradient should be −½: down 1 for every 2 across.'],
        ],
    ],
    [
        'name' => 'Graph 4: Find the vertex (random)',
        'text' => '<p>The graph shows <strong>y = (x − {h})² + {k}</strong>.</p><p>Mark its vertex (turning point) V.</p>',
        'general' => '<p>The vertex of y = (x − h)² + k is at (h, k), here ({h}, {k}).</p>',
        'variables' => "h = [1, 4]\nk = [1, 5]",
        'numvariants' => 12,
        'elements' => [
            ['kind' => 'function', 'id' => 'f', 'expr' => '(x - h)^2 + k'],
            ['kind' => 'point', 'id' => 'v', 'label' => 'V', 'answer' => ['h', 'k']],
        ],
        'rules' => [
            ['point_at', ['element' => 'v', 'x' => 'h', 'y' => 'k'], 1.0,
                'The vertex is the lowest point of the curve. For y = (x − h)² + k it is at (h, k).'],
        ],
    ],
    [
        'name' => 'Graph 5: Line of best fit',
        'text' => '<p>The scatter graph shows nine measurements.</p>'
            . '<p>Drag the handles of the line to make a good line of best fit.</p>',
        'general' => '<p>A good line follows the trend, with about as many points above it as below. '
            . 'Here it goes through about (0, 1) and (4, 3): gradient about ½, y-intercept about 1.</p>',
        'elements' => array_merge(
            array_map(
                fn($i, $p) => ['kind' => 'fixedpoint', 'id' => 'q' . ($i + 1), 'at' => $p],
                array_keys($pts = [[-8, -3], [-6, -1.5], [-4, -1.5], [-2, 0.5], [0, 1], [2, 1.5], [4, 3.5], [6, 4], [8, 5]]),
                $pts
            ),
            [['kind' => 'line', 'id' => 'l', 'label' => 'L', 'style' => 'line',
                'start' => [[-8, 8], [-4, 8]], 'answer' => [[0, 1], [4, 3]]]]
        ),
        'rules' => [
            ['expression', ['expr' => 'abs(l_m - 0.5) <= 0.2', 'elements' => ['l']], 0.5,
                'Your line is too steep or too shallow: it should rise about 1 for every 2 across.'],
            ['expression', ['expr' => 'abs(l_c - 1) <= 1', 'elements' => ['l']], 0.5,
                'Your line is too high or too low: it should cross the y-axis near (0, 1).'],
        ],
    ],
    [
        'name' => 'Graph 6: Draw a bar chart',
        'text' => '<p>A class voted for their favourite fruit.</p>'
            . '<table class="table table-sm w-auto"><tr><th>Fruit</th><td>Apple</td><td>Banana</td><td>Orange</td>'
            . '<td>Pear</td></tr><tr><th>Votes</th><td>7</td><td>4</td><td>9</td><td>2</td></tr></table>'
            . '<p>Drag the top of each bar to the right height.</p>',
        'general' => '<p>Each bar goes up to the number of votes: Apple 7, Banana 4, Orange 9, Pear 2.</p>',
        'board' => ['type' => 'bar', 'ymin' => 0, 'ymax' => 10, 'ystep' => 1, 'snap' => 1,
            'xlabel' => 'Fruit', 'ylabel' => 'Votes', 'grid' => 1],
        'elements' => [
            ['kind' => 'bars', 'id' => 'b', 'label' => '', 'categories' => ['Apple', 'Banana', 'Orange', 'Pear'],
                'start' => [0, 0, 0, 0], 'answer' => [7, 4, 9, 2]],
        ],
        'rules' => [
            ['bar_heights', ['element' => 'b', 'heights' => [7, null, null, null]], 0.25, 'Check the Apple bar: 7 votes.'],
            ['bar_heights', ['element' => 'b', 'heights' => [null, 4, null, null]], 0.25, 'Check the Banana bar: 4 votes.'],
            ['bar_heights', ['element' => 'b', 'heights' => [null, null, 9, null]], 0.25, 'Check the Orange bar: 9 votes.'],
            ['bar_heights', ['element' => 'b', 'heights' => [null, null, null, 2]], 0.25, 'Check the Pear bar: 2 votes.'],
        ],
    ],
    [
        'name' => 'Graph 7: Complete the frequency chart',
        'text' => '<p>30 pupils said how long they spent on homework last night. The first two groups are drawn.</p>'
            . '<table class="table table-sm w-auto"><tr><th>Minutes</th><td>0–9</td><td>10–19</td><td>20–29</td>'
            . '<td>30–39</td><td>40–49</td></tr><tr><th>Pupils</th><td>3</td><td>8</td><td>12</td><td>6</td><td>?</td>'
            . '</tr></table>'
            . '<p>Draw the bars for 20–29 and 30–39. Then work out how many pupils took 40–49 minutes, and draw that bar.</p>',
        'general' => '<p>3 + 8 + 12 + 6 = 29, and there are 30 pupils, so 1 pupil took 40–49 minutes.</p>',
        'board' => ['type' => 'bar', 'ymin' => 0, 'ymax' => 14, 'ystep' => 2, 'snap' => 1,
            'xlabel' => 'Minutes', 'ylabel' => 'Pupils', 'grid' => 1],
        'elements' => [
            ['kind' => 'bars', 'id' => 'h', 'label' => '', 'categories' => ['0–9', '10–19', '20–29', '30–39', '40–49'],
                'start' => [3, 8, 0, 0, 0], 'fixed' => [0, 1], 'touching' => true, 'colour' => 'blue',
                'answer' => [3, 8, 12, 6, 1]],
        ],
        'rules' => [
            ['bar_heights', ['element' => 'h', 'heights' => [null, null, 12, null, null]], 0.25,
                'Check the 20–29 bar against the table.'],
            ['bar_heights', ['element' => 'h', 'heights' => [null, null, null, 6, null]], 0.25,
                'Check the 30–39 bar against the table.'],
            ['bar_heights', ['element' => 'h', 'heights' => [null, null, null, null, 1]], 0.5,
                'All the bars together must make 30 pupils. Add up the others and take that away from 30.'],
        ],
    ],
];

// Very easy questions: one action each, a small board with positive numbers, plain words.
$easyboard = ['xmin' => 0, 'xmax' => 10, 'ymin' => 0, 'ymax' => 10, 'xstep' => 1, 'ystep' => 1, 'snap' => 1,
    'xlabel' => 'across', 'ylabel' => 'up', 'grid' => 1];
$easy = [
    [
        'name' => 'Easy 1: Put the dot on (3, 4)',
        'text' => '<p>Drag the red dot from under the graph to the point <strong>(3, 4)</strong>.</p>'
            . '<p>Start at 0. Go <strong>3 across</strong>, then <strong>4 up</strong>.</p>',
        'general' => '<p>(3, 4) means 3 across and 4 up. The first number is always across.</p>',
        'board' => $easyboard,
        'elements' => [
            ['kind' => 'point', 'id' => 'p', 'label' => 'P', 'answer' => [3, 4]],
        ],
        'rules' => [
            ['point_at', ['element' => 'p', 'x' => 3, 'y' => 4], 1.0,
                'Not quite. Count 3 squares across first, then 4 squares up.'],
        ],
    ],
    [
        'name' => 'Easy 2: Plot two points',
        'text' => '<p>Put dot A at <strong>(1, 2)</strong> and dot B at <strong>(5, 2)</strong>.</p>',
        'general' => '<p>A is 1 across and 2 up. B is 5 across and 2 up, so B is level with A.</p>',
        'board' => $easyboard,
        'elements' => [
            ['kind' => 'point', 'id' => 'a', 'label' => 'A', 'answer' => [1, 2]],
            ['kind' => 'point', 'id' => 'b', 'label' => 'B', 'answer' => [5, 2]],
        ],
        'rules' => [
            ['point_at', ['element' => 'a', 'x' => 1, 'y' => 2], 0.5, 'Dot A should be 1 across and 2 up.'],
            ['point_at', ['element' => 'b', 'x' => 5, 'y' => 2], 0.5, 'Dot B should be 5 across and 2 up.'],
        ],
    ],
    [
        'name' => 'Easy 3: Put the dot on the line',
        'text' => '<p>Drag the red dot so that it sits <strong>on the blue line</strong>.</p>'
            . '<p>Any place on the line is right.</p>',
        'general' => '<p>Every point on this line has the same number across and up, like (2, 2) or (7, 7).</p>',
        'board' => $easyboard,
        'elements' => [
            ['kind' => 'function', 'id' => 'f', 'expr' => 'x'],
            ['kind' => 'point', 'id' => 'p', 'label' => 'P', 'answer' => [4, 4]],
        ],
        'rules' => [
            ['point_on_function', ['element' => 'p', 'expr' => 'x'], 1.0,
                'The dot is not on the line yet. Move it until it touches the blue line.'],
        ],
    ],
    [
        'name' => 'Easy 4: Join the dots',
        'text' => '<p>Drag the two ends of the red line so that it goes through <strong>both black dots</strong>.</p>',
        'general' => '<p>Put one end of the line on each black dot.</p>',
        'board' => $easyboard,
        'elements' => [
            ['kind' => 'fixedpoint', 'id' => 'q1', 'at' => [2, 1]],
            ['kind' => 'fixedpoint', 'id' => 'q2', 'at' => [6, 5]],
            ['kind' => 'line', 'id' => 'l', 'label' => 'L', 'style' => 'segment',
                'start' => [[1, 8], [4, 8]], 'answer' => [[2, 1], [6, 5]]],
        ],
        'rules' => [
            ['line_matches', ['element' => 'l', 'slope' => 1, 'intercept' => -1], 1.0,
                'The line does not go through both dots yet. Put one end on each dot.'],
        ],
    ],
    [
        'name' => 'Easy 5: Make a flat line',
        'text' => '<p>Drag the ends of the red line to make a <strong>flat</strong> line at <strong>3 up</strong>.</p>'
            . '<p>Flat means it does not go up or down.</p>',
        'general' => '<p>Both ends must be 3 up, for example (2, 3) and (8, 3).</p>',
        'board' => $easyboard,
        'elements' => [
            ['kind' => 'line', 'id' => 'l', 'label' => 'L', 'style' => 'segment',
                'start' => [[2, 7], [6, 9]], 'answer' => [[2, 3], [8, 3]]],
        ],
        'rules' => [
            ['line_matches', ['element' => 'l', 'slope' => 0, 'intercept' => 3], 1.0,
                'Make both ends 3 up, so the line is flat at 3.'],
        ],
    ],
    [
        'name' => 'Easy 6: Make the bars',
        'text' => '<p>Children chose their favourite colour.</p>'
            . '<p><strong>Red 2, Blue 5, Green 3, Yellow 1.</strong></p>'
            . '<p>Drag the top of each bar up to the right number.</p>',
        'general' => '<p>Each bar goes up to its number: Red 2, Blue 5, Green 3, Yellow 1.</p>',
        'board' => ['type' => 'bar', 'ymin' => 0, 'ymax' => 6, 'ystep' => 1, 'snap' => 1,
            'xlabel' => 'colour', 'ylabel' => 'children', 'grid' => 1],
        'elements' => [
            ['kind' => 'bars', 'id' => 'b', 'label' => '', 'categories' => ['Red', 'Blue', 'Green', 'Yellow'],
                'start' => [0, 0, 0, 0], 'answer' => [2, 5, 3, 1], 'colour' => 'green'],
        ],
        'rules' => [
            ['bar_heights', ['element' => 'b', 'heights' => [2, null, null, null]], 0.25, 'The Red bar should go up to 2.'],
            ['bar_heights', ['element' => 'b', 'heights' => [null, 5, null, null]], 0.25, 'The Blue bar should go up to 5.'],
            ['bar_heights', ['element' => 'b', 'heights' => [null, null, 3, null]], 0.25, 'The Green bar should go up to 3.'],
            ['bar_heights', ['element' => 'b', 'heights' => [null, null, null, 1]], 0.25, 'The Yellow bar should go up to 1.'],
        ],
    ],
];
$sets = [
    'examples' => [
        'name' => 'Graph question examples',
        'intro' => '<p>Examples of the graph question type: plotting points, marking roots, '
            . 'drawing a line, a question with random variants, a line of best fit, and two bar charts.</p>',
        'questions' => $questions,
        'hints' => $hints,
    ],
    'easy' => [
        'name' => 'Graph questions: easy start',
        'intro' => '<p>Easy questions to get used to graphs. Drag the dots, lines and bars with the mouse, '
            . 'or type the numbers under each graph.</p>',
        'questions' => $easy,
        'hints' => [
            $p('<p>Read the message, move the dot or line, then press Check again.</p>'),
            $p('<p>Count the squares: across first, then up.</p>'),
        ],
    ],
];
$questions = $sets[$set]['questions'];
$hints = $sets[$set]['hints'];

// Adding to an existing quiz: only the questions it does not have yet, and never once students have started.
$quiz = null;
if ($quizcmid) {
    $quizcm = get_coursemodule_from_id('quiz', $quizcmid, $courseid, false, MUST_EXIST);
    $quiz = $DB->get_record('quiz', ['id' => $quizcm->instance], '*', MUST_EXIST);
    $quiz->cmid = $quizcm->id;
    if (quiz_has_attempts($quiz->id)) {
        cli_error("Quiz {$quiz->id} has attempts; not changing it.");
    }
    $have = $DB->get_fieldset_sql("SELECT q.name
                                     FROM {quiz_slots} s
                                     JOIN {question_references} r ON r.itemid = s.id
                                          AND r.component = 'mod_quiz' AND r.questionarea = 'slot'
                                     JOIN {question_versions} v ON v.questionbankentryid = r.questionbankentryid
                                     JOIN {question} q ON q.id = v.questionid
                                    WHERE s.quizid = ?", [$quiz->id]);
    $questions = array_values(array_filter($questions, fn($q) => !in_array($q['name'], $have)));
    if (!$questions) {
        echo "quiz {$quiz->id} already has all the {$set} questions\n";
        exit(0);
    }
}

$qgen = (new testing_data_generator())->get_plugin_generator('core_question');
$created = [];
foreach ($questions as $q) {
    $overrides = [
        'category' => $category->id,
        'name' => $q['name'],
        'questiontext' => $p($q['text']),
        'generalfeedback' => $p($q['general']),
        'variables' => $q['variables'] ?? '',
        'variantcondition' => '',
        'numvariants' => $q['numvariants'] ?? 1,
        'elementsjson' => json_encode($q['elements']),
        'ruletype' => [], 'ruleconfig' => [], 'rulefraction' => [], 'rulefeedback' => [],
        'hint' => $hints, 'hintshownumcorrect' => [1, 1], 'hintclearwrong' => [1, 1],
        'penalty' => 0.3333333,
    ] + ($q['board'] ?? []);
    if (isset($q['board']['type'])) {
        // The form has the board type as its own field.
        $overrides['boardtype'] = $q['board']['type'];
        unset($overrides['type']);
    }
    $rules = [];
    foreach ($q['rules'] as $i => [$type, $config, $fraction, $feedback]) {
        $overrides['ruletype'][$i] = $type;
        $overrides['ruleconfig'][$i] = json_encode($config);
        $overrides['rulefraction'][$i] = $fraction;
        $overrides['rulefeedback'][$i] = $p('<p>' . $feedback . '</p>');
        $rules[$i] = ['type' => $type, 'config' => $config, 'fraction' => $fraction];
    }
    // The generator merges arrays index by index with its own example question, which has
    // two rules: blank any rows this question does not use, or they are kept.
    for ($i = count($q['rules']); $i < 2; $i++) {
        $overrides['ruletype'][$i] = '';
        $overrides['ruleconfig'][$i] = '';
        $overrides['rulefraction'][$i] = 0;
        $overrides['rulefeedback'][$i] = $p('');
    }
    // Same checks as saving the form.
    $def = \qtype_graph\local\definition::build(
        $q['board'] ?? [],
        $overrides['variables'],
        '',
        $overrides['numvariants'],
        $overrides['elementsjson'],
        $rules
    );
    $def->check_variants();
    if ($def->errors) {
        echo "ERRORS in {$q['name']}: ", json_encode($def->errors), "\n";
        exit(1);
    }
    $saved = $qgen->create_question('graph', 'twopoints', $overrides);
    $created[] = $saved->id;
    echo "question {$saved->id}: {$q['name']}\n";
}

if ($quiz) {
    // One question per page, after the last one.
    $page = (int) $DB->get_field_sql('SELECT MAX(page) FROM {quiz_slots} WHERE quizid = ?', [$quiz->id]);
    foreach ($created as $i => $questionid) {
        quiz_add_quiz_question($questionid, $quiz, $page + $i + 1);
    }
    $DB->set_field('quiz', 'intro', $sets[$set]['intro'], ['id' => $quiz->id]);
    \mod_quiz\quiz_settings::create($quiz->id)->get_grade_calculator()->recompute_quiz_sumgrades();
    rebuild_course_cache($courseid, true);
    echo "added to quiz {$quiz->id} cmid {$quiz->cmid}\n";
    exit(0);
}

$gen = new testing_data_generator();
$quiz = $gen->create_module('quiz', [
    'course' => $courseid,
    'name' => $sets[$set]['name'],
    'intro' => $sets[$set]['intro'],
    'introformat' => FORMAT_HTML,
    'preferredbehaviour' => 'interactive',
    'questionsperpage' => 1,
    'grade' => 10,
    'sumgrades' => 0,
]);
foreach ($created as $i => $questionid) {
    quiz_add_quiz_question($questionid, $quiz, $i + 1);
}
\mod_quiz\quiz_settings::create($quiz->id)->get_grade_calculator()->recompute_quiz_sumgrades();
echo "quiz {$quiz->id} cmid {$quiz->cmid}\n";
