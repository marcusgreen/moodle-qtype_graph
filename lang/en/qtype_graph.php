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
 * Strings for component 'qtype_graph', language 'en'.
 *
 * @package   qtype_graph
 * @copyright 2026 Marcus Green
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['addmorerules'] = 'Blanks for {no} more rules';
$string['addpoint'] = 'Add point';
$string['aibackend'] = 'AI system for drafting';
$string['aibackend_core'] = 'Core AI subsystem';
$string['aibackend_desc'] = 'Which AI system drafts questions: the core AI subsystem (the providers under AI providers), or local_ai_manager if it is installed.';
$string['aibackend_local'] = 'AI manager (local_ai_manager)';
$string['aibadreply'] = 'The AI reply was not a question draft. Try again, perhaps with a clearer description.';
$string['aicourseoff'] = 'AI tools are turned off in this course.';
$string['aidescription'] = 'Describe the question';
$string['aidescriptionplaceholder'] = 'e.g. Students plot y = 2x + 1 by dragging a line. Different gradient for each student.';
$string['aidraft'] = 'Draft with AI';
$string['aidraft_help'] = 'Describe the question in your own words, for example "Students mark both intercepts of y = 3x − 6, half marks each". AI drafts the board, the marking rules, any variables and the question text. Only your description is sent to the AI system. Nothing is saved until you save the question: check the draft with Try it first.';
$string['aidrafted'] = 'Draft applied. Check it with Try it, and change anything that is not right. You can undo it.';
$string['aidraftedproblems'] = 'Draft applied, but it still has problems (listed above the board). Fix them, or undo and try a clearer description.';
$string['aidrafting'] = 'Drafting… this can take a little while.';
$string['aidraftoff'] = 'Drafting with AI is turned off for graph questions.';
$string['aidraftsetting'] = 'Draft questions with AI';
$string['aidraftsetting_desc'] = 'Show "Draft with AI" in the graph question editor, where teachers describe a question and AI drafts the board, marking rules and variables for them to check.';
$string['aifailed'] = 'The AI system did not give a reply. Try again later.';
$string['ainoanswer'] = 'Element {$a} needs an answer.';
$string['ainoprovider'] = 'No AI provider for generating text is enabled.';
$string['ainotavailable'] = 'AI is not available here.';
$string['aipolicynotaccepted'] = 'Accept the AI policy first.';
$string['aipurposeplace'] = 'Drafting graph questions from a description, in the question editor.';
$string['aireplace'] = 'This replaces the elements, marking rules and variables with the AI draft. You can undo it.';
$string['aireplacetitle'] = 'Replace the board?';
$string['aisuggestedtext'] = 'Suggested question text:';
$string['aiuse'] = 'Use the draft';
$string['aiusetext'] = 'Use this question text';
$string['barvalue'] = '{$a->label}: {$a->value}';
$string['board'] = 'Board';
$string['boardtype'] = 'Board type';
$string['boardtype_bar'] = 'Bar chart';
$string['boardtype_cartesian'] = 'Cartesian (x, y)';
$string['boardtype_numberline'] = 'Number line';
$string['colour_black'] = 'Black';
$string['colour_blue'] = 'Blue';
$string['colour_green'] = 'Green';
$string['colour_orange'] = 'Orange';
$string['colour_purple'] = 'Purple';
$string['colour_red'] = 'Red';
$string['correctansweris'] = 'A correct answer is: {$a}';
$string['defaultrenderer'] = 'Default renderer';
$string['defaultrenderer_desc'] = 'Renderer used for questions that do not choose one. JSXGraph is not available yet and falls back to SVG.';
$string['draggablepoint'] = 'draggable point';
$string['editor'] = 'Board editor';
$string['editor_help'] = 'Build the question on the board.

* Choose a tool, then click the board to place it. Press Escape to go back to Select.
* Lines, segments and rays need two clicks.
* With the Point set tool, each click adds a point to the same set.
* Start mode sets where things are when the question starts. Answer mode sets the model answer. The other mode shows faintly.
* Drag to move. With the keyboard: Tab to a point, arrows move it (Shift for 5 steps), Delete removes a point from a set. Enter on the board places the chosen tool at the centre.
* Choose an element in the list to change its id, label and other settings.
* "Suggest marking rules" works out rules from the answers you have set, for example "lies on the curve" for a point on a drawn curve. Ticked rules go into blank rule rows below, with the weights shared evenly.

* Elements that use variables are drawn for the variant shown; use the arrows to step through variants.
* Start from a template to get a working question in one step, then change it.
* Undo and redo (Ctrl+Z, Ctrl+Y) cover the board, rules and variables.
* Try it lets you answer as a student and shows which rules are met.

Everything is saved in the JSON under "Advanced: edit JSON", which you can also edit directly.';
$string['editoradded'] = '{$a} added.';
$string['editoradvanced'] = 'Advanced: edit JSON';
$string['editoranswer'] = 'Answer';
$string['editorboard'] = 'Question board. Press Enter to place the chosen tool at the centre.';
$string['editorcategories'] = 'Categories';
$string['editorcategories_help'] = 'One per line, left to right.';
$string['editorcolour'] = 'Colour';
$string['editorcoordhelp'] = 'Type a number, or a variable such as a to tie a coordinate to it: the point then moves along the other axis only.';
$string['editorcurvelater'] = 'Curves are drawn on the student board. Drawing them here comes with the server preview.';
$string['editordelete'] = 'Delete element';
$string['editordeleted'] = '{$a} deleted.';
$string['editorend'] = 'End {$a}';
$string['editorfixedbars'] = 'Fixed bars (students cannot move them)';
$string['editorhelp_select'] = 'Drag points to move them. Choose a tool to add elements, or an element in the list to change it.';
$string['editorhelp_tool'] = '{$a}: click the board to place. Press Escape to stop.';
$string['editorhistory'] = 'Undo and redo';
$string['editorid'] = 'Id';
$string['editorid_help'] = 'Used in rules and expressions, for example a_x.';
$string['editoriderror'] = 'Use a lower-case letter then up to 15 lower-case letters or digits, not used by another element.';
$string['editorintray'] = 'Starts in the tray';
$string['editorinvalidjson'] = 'The JSON under "Advanced: edit JSON" is not valid. Fix it to use the board editor.';
$string['editorlabel'] = 'Label';
$string['editorlinesecond'] = 'Now click the second point.';
$string['editorlocked'] = 'uses variables: drawn for this variant, not draggable';
$string['editorlook'] = 'Look';
$string['editormax'] = 'Most points';
$string['editormin'] = 'Fewest points';
$string['editormode'] = 'Mode';
$string['editormodeis'] = 'Mode: {$a}';
$string['editorposition'] = 'Position';
$string['editorsetcounts'] = 'Points in start: {$a->start}. Points in answer: {$a->answer}.';
$string['editorshape'] = 'Shape';
$string['editorsize'] = 'Size';
$string['editorstart'] = 'Start';
$string['editorstyle'] = 'Style';
$string['editortools'] = 'Tools';
$string['editortouching'] = 'Bars touch (histogram)';
$string['editorusesvariables'] = 'uses variables, not drawn here yet';
$string['elements'] = 'Elements';
$string['elementsjson'] = 'Elements (JSON)';
$string['elementsjson_help'] = 'A JSON list of elements to draw. Each has a "kind" and a lower-case "id".

Interactive kinds:

* point: {"kind": "point", "id": "a", "label": "A", "start": [0, 0], "answer": [2, 1]}
* pointset: {"kind": "pointset", "id": "s", "min": 1, "max": 5, "answer": [[0, 0], [1, 2]]}. When min and max differ students can add and remove points.
* line: {"kind": "line", "id": "l", "style": "line|segment|ray", "start": [[0, 0], [1, 1]], "answer": [[0, -3], [1, -1]]}

On a number line board:

* interval: {"kind": "interval", "id": "i", "label": "I", "answer": [[-2, "open"], [3, "closed"]]}. Each end is "closed" (included), "open" (not included) or "inf" (goes on forever that way). Students click an end to change it.
* point and pointset work as on other boards, with y = 0. Lines and curves cannot be used.

On a bar chart board:

* bars: {"kind": "bars", "id": "b", "categories": ["Cats", "Dogs", "Fish"], "start": [0, 0, 0], "answer": [4, 7, 2], "fixed": [0], "touching": false}. One bar per category; students drag the bar tops. "fixed" lists bars (counting from 0) students cannot move. "touching": true draws a histogram. A bar chart has exactly one bars element and nothing else. The y settings and snap step apply to the bar heights; the x settings are not used.

Fixed kinds:

* function: {"kind": "function", "id": "f", "expr": "a*x^2 + b", "domain": [-5, 5]}
* fixedpoint: {"kind": "fixedpoint", "id": "q", "at": [1, "a"], "label": "Q"}

Points, point sets, lines and fixed points can also have "shape" (circle, square, triangle, diamond, star, cross), "colour" (red, blue, green, purple, orange, black) and "size" (small, medium, large); curves can have "colour".

Numbers can be expressions that use the question variables. "start" and "answer" are optional; "answer" is the model answer shown in review and must score 100%.';
$string['entercoordinates'] = 'Enter coordinates as numbers';
$string['errorbarsallfixed'] = 'Bars {$a}: at least one bar must be movable.';
$string['errorbarscategories'] = 'Bars {$a->id} need a list of 1 to {$a->max} category names.';
$string['errorbarsfixed'] = 'Bars {$a}: "fixed" must list bar numbers, counting from 0.';
$string['errorbarsheights'] = '{$a->where} must list {$a->n} heights, one per category.';
$string['errorbarsone'] = 'A bar chart needs exactly one bars element.';
$string['errorboard'] = 'Invalid board setting: {$a}';
$string['errorelementboard'] = '{$a->kind} {$a->id} cannot be used on a {$a->board} board.';
$string['errorelementduplicate'] = 'Element id "{$a}" is used more than once.';
$string['errorelementid'] = 'Element id {$a} must be a lower-case letter followed by up to 15 lower-case letters or digits.';
$string['errorelementkind'] = 'Unknown element kind {$a}.';
$string['errorelementlook'] = '{$a->where} must be one of: {$a->allowed}.';
$string['errorelementnumber'] = '{$a} must be a number or a valid expression.';
$string['errorelementxy'] = '{$a} must be a pair [x, y].';
$string['errorevaluating'] = 'Could not evaluate "{$a->expr}": {$a->error}';
$string['errorexpressionempty'] = 'Expression is empty.';
$string['errorfractionsum'] = 'Rule weights must add up to 100%. They add up to {$a}%.';
$string['errorintervalends'] = '{$a} must be two ends, each [x, "closed"], [x, "open"] or [x, "inf"].';
$string['errorinvariant'] = 'With variables {$a->vars}: {$a->error}';
$string['errorjson'] = 'Invalid JSON: {$a}';
$string['errorlinestyle'] = 'Line {$a} style must be line, segment or ray.';
$string['errormodelanswer'] = 'With variables {$a->vars}, the model answer scores {$a->score}%. It must score 100%.';
$string['errornointeractive'] = 'Add at least one element students can move.';
$string['errornorules'] = 'Add at least one rule.';
$string['errornovariants'] = 'No set of variable values satisfies the condition.';
$string['errornumvariants'] = 'Number of variants must be between 1 and {$a}.';
$string['errorpointsetcount'] = 'Point set {$a} needs integer min and max with 0 <= min <= max <= 50, and no more start or answer points than max.';
$string['errorruleelement'] = 'Rule {$a} must refer to an element id of a suitable kind.';
$string['errorrulemissing'] = 'Rule setting {$a} is missing or invalid.';
$string['errorruletype'] = 'Unknown rule type {$a}.';
$string['errorvariablename'] = 'Line {$a->line}: "{$a->name}" is reserved or already defined.';
$string['errorvariablesyntax'] = 'Line {$a->line}: cannot understand "{$a->text}".';
$string['grid'] = 'Show grid';
$string['handle'] = '{$a->label} point {$a->no}';
$string['intervalend'] = 'End';
$string['intervalend_closed'] = 'Included (●)';
$string['intervalend_inf'] = 'Goes on forever';
$string['intervalend_open'] = 'Not included (○)';
$string['intervalendis'] = '{$a->label}: {$a->end}';
$string['kind_bars'] = 'Bars';
$string['kind_fixedpoint'] = 'Fixed point';
$string['kind_function'] = 'Curve';
$string['kind_interval'] = 'Interval';
$string['kind_line'] = 'Line';
$string['kind_point'] = 'Point';
$string['kind_pointset'] = 'Point set';
$string['lookdefault'] = 'Default';
$string['mode_answer'] = 'Answer';
$string['mode_start'] = 'Start';
$string['mode_try'] = 'Try it';
$string['nextvariant'] = 'Next variant';
$string['numberlinevalue'] = 'Value';
$string['numberofpoints'] = 'Number of points';
$string['numvariants'] = 'Number of variants';
$string['pleasecomplete'] = 'Please place every point before submitting.';
$string['pluginname'] = 'Graph';
$string['pluginname_help'] = 'Students answer by dragging points, lines and other objects on a graph. The response is marked by rules, so any arrangement that meets them scores.';
$string['pluginname_link'] = 'question/type/graph';
$string['pluginnameadding'] = 'Adding a graph question';
$string['pluginnameediting'] = 'Editing a graph question';
$string['pluginnamesummary'] = 'Students drag points and lines on a graph. Marked by flexible rules, with random variants.';
$string['pointat'] = '{$a->label} at x {$a->x}, y {$a->y}';
$string['preset_barchart'] = 'Draw a bar chart';
$string['preset_barchart_desc'] = 'set four bars from a table of data';
$string['preset_bestfit'] = 'Line of best fit';
$string['preset_bestfit_desc'] = 'draw a line of best fit through data';
$string['preset_completebars'] = 'Complete a bar chart';
$string['preset_completebars_desc'] = 'two bars given, students add the rest';
$string['preset_drawline'] = 'Draw a line';
$string['preset_drawline_desc'] = 'drag a line onto y = 2x + 1';
$string['preset_inequality'] = 'Show an inequality';
$string['preset_inequality_desc'] = 'show −2 < x ≤ 3 on a number line';
$string['preset_markvalue'] = 'Mark a number';
$string['preset_markvalue_desc'] = 'put a point on a number line at a value';
$string['preset_plotline'] = 'Plot a line';
$string['preset_plotline_desc'] = 'two points anywhere on y = 2x − 3';
$string['preset_randomline'] = 'Random line';
$string['preset_randomline_desc'] = 'plot y = mx + c, with m and c different for each student';
$string['preset_roots'] = 'Mark the roots';
$string['preset_roots_desc'] = 'mark where y = x² − 4 crosses the x-axis';
$string['preset_vertex'] = 'Find the vertex';
$string['preset_vertex_desc'] = 'mark the turning point of y = (x − 1)² + 2';
$string['presetapplied'] = 'Template "{$a}" applied. Change it to suit your question.';
$string['presetchoose'] = 'Choose a template…';
$string['presetreplace'] = 'This replaces the elements, marking rules and variables with the template "{$a}". You can undo it.';
$string['presetreplacetitle'] = 'Replace the board?';
$string['presets'] = 'Start from a template';
$string['presetuse'] = 'Use this template';
$string['previousvariant'] = 'Previous variant';
$string['privacy:metadata'] = 'The graph question type stores no personal data. Descriptions sent to draft questions with AI are logged by the AI system that handles them.';
$string['redo'] = 'Redo';
$string['redone'] = 'Redone.';
$string['removepoint'] = 'Remove point';
$string['renderer'] = 'Renderer';
$string['renderer_help'] = 'How the board is drawn. SVG is light, works in the Moodle App and has full keyboard support. JSXGraph (coming later) adds advanced geometry.';
$string['renderer_jsxgraph'] = 'JSXGraph';
$string['renderer_svg'] = 'SVG';
$string['rendererdefault'] = 'Site default';
$string['ruleconfig'] = 'Settings (JSON)';
$string['ruleconfig_help'] = 'Settings for the rule, as a JSON object. "tol" (tolerance) is optional everywhere and defaults to half the snap step. Numbers may be expressions using question variables.

* point_at: {"element": "a", "x": 2, "y": "b"}
* point_on_function: {"element": "a", "expr": "2*x - 3"}
* points_unordered: {"element": "s", "targets": [[0, 0], [1, 2]]}
* points_all_on: {"element": "s", "expr": "x^2"}
* point_count: {"element": "s", "min": 2, "max": 3}
* line_matches: {"element": "l", "slope": 2, "intercept": -3} or {"element": "l", "x": 4} for a vertical line
* value_at (number line): {"element": "a", "value": 3}
* values_unordered (number line): {"element": "s", "values": [-2, 3]}
* interval_matches (number line): {"element": "i", "from": -2, "from_closed": false, "to": 3, "to_closed": true}. Use null for an end that goes on forever, e.g. x > 1 is {"from": 1, "from_closed": false, "to": null}.
* bar_heights (bar chart): {"element": "b", "heights": [4, 7, 2]}. Use null to skip a bar, e.g. [null, 7, null] marks the second bar only.
* expression: {"expr": "abs(a_y - 2*a_x + 3) < 0.1"}. Points give a_x, a_y; point sets give s_n, s_x0, s_y0, ...; lines give l_x0 ... l_y1, l_m (slope) and l_c (intercept); bars give b_y0, b_y1, ... and b_total.';
$string['rulefailed'] = '{$a}: not met';
$string['rulefeedback'] = 'Feedback if not met';
$string['rulefraction'] = 'Weight';
$string['rulemet'] = 'met';
$string['ruleno'] = 'Rule {$a}';
$string['rulenotmet'] = 'not met';
$string['rulepassed'] = '{$a}: met';
$string['rules'] = 'Marking rules';
$string['ruletotal'] = 'Total weight of rules: {$a}%';
$string['ruletype_bar_heights'] = 'Bars have heights';
$string['ruletype_expression'] = 'Expression is true';
$string['ruletype_interval_matches'] = 'Interval matches';
$string['ruletype_line_matches'] = 'Line has equation';
$string['ruletype_point_at'] = 'Point at position';
$string['ruletype_point_count'] = 'Number of points';
$string['ruletype_point_on_function'] = 'Point on curve';
$string['ruletype_points_all_on'] = 'All points on curve';
$string['ruletype_points_unordered'] = 'Points match targets (any order)';
$string['ruletype_value_at'] = 'Point at value';
$string['ruletype_values_unordered'] = 'Points at values (any order)';
$string['shape_circle'] = 'Circle';
$string['shape_cross'] = 'Cross';
$string['shape_diamond'] = 'Diamond';
$string['shape_square'] = 'Square';
$string['shape_star'] = 'Star';
$string['shape_triangle'] = 'Triangle';
$string['shareevenly'] = 'Share weights evenly';
$string['size_large'] = 'Large';
$string['size_medium'] = 'Medium';
$string['size_small'] = 'Small';
$string['snap'] = 'Snap step';
$string['snap_help'] = 'Points snap to multiples of this value. 0 turns snapping off.';
$string['style_line'] = 'Line';
$string['style_ray'] = 'Ray';
$string['style_segment'] = 'Segment';
$string['suggest_bar_height'] = 'Bar {$a->category} is {$a->h}';
$string['suggest_bar_heights'] = 'All bars are right: {$a->points}';
$string['suggest_interval_matches'] = '{$a->label} is the interval {$a->points}';
$string['suggest_line_matches'] = '{$a->label} has slope {$a->m} and y-intercept {$a->c}';
$string['suggest_line_vertical'] = '{$a->label} is the vertical line x = {$a->x}';
$string['suggest_point_at'] = '{$a->label} is at ({$a->x}, {$a->y})';
$string['suggest_point_count'] = '{$a->label} has {$a->n} points';
$string['suggest_point_on_function'] = '{$a->label} lies on y = {$a->expr} (any point on the curve scores)';
$string['suggest_points_all_on'] = 'Every point of {$a->label} lies on y = {$a->expr}';
$string['suggest_points_unordered'] = '{$a->label} has exactly the points {$a->points}, in any order';
$string['suggest_value_at'] = '{$a->label} is at {$a->x}';
$string['suggest_values_unordered'] = '{$a->label} has exactly the values {$a->points}, in any order';
$string['suggestadd'] = 'Add ticked rules';
$string['suggestadded'] = '{$a} rule(s) added under Marking rules, with the weights shared evenly.';
$string['suggestalready'] = 'already added';
$string['suggestmissing'] = 'No answer to work from for: {$a}. Set it in Answer mode. Answers that use variables are not used yet.';
$string['suggestnone'] = 'No suggestions yet. Set answers in Answer mode first: suggestions are worked out from them.';
$string['suggestnorows'] = 'Not every rule fitted. Press "Blanks for 2 more rules", then add the rest.';
$string['suggestrules'] = 'Suggest marking rules';
$string['tool_fixedpoint'] = 'Fixed point';
$string['tool_interval'] = 'Interval';
$string['tool_line'] = 'Line';
$string['tool_point'] = 'Point';
$string['tool_pointset'] = 'Point set';
$string['tool_ray'] = 'Ray';
$string['tool_segment'] = 'Segment';
$string['tool_select'] = 'Select';
$string['tryhelp'] = 'Try it: answer as a student would. Each rule shows whether it is met.';
$string['trynoboard'] = 'Fix the problems listed above the board to try the question.';
$string['trynotyet'] = 'Answer on the board: each rule then shows whether it is met.';
$string['tryreset'] = 'Start again';
$string['tryscore'] = 'Score: {$a}%';
$string['undo'] = 'Undo';
$string['undone'] = 'Undone.';
$string['variables'] = 'Variables';
$string['variables_help'] = 'One variable per line. Each attempt uses one variant (set of values).

* a = {1, 2, 5} picks from a list
* b = [1, 10] picks a whole number in a range
* c = [0, 2, 0.5] picks from a range with a step
* d = a*b + c works out a value from earlier variables

Use {a} in the question text and feedback, and a in expressions. Names x, y, e and pi are reserved.';
$string['variantcondition'] = 'Condition';
$string['variantcondition_help'] = 'Optional. Only variants that make this expression true are used, for example a != b, or a > 0 && b < 0.';
$string['variantof'] = 'Variant {$a->k} of {$a->n}';
$string['variants'] = 'Variants';
$string['xlabel'] = 'x-axis label';
$string['xmax'] = 'x maximum';
$string['xmin'] = 'x minimum';
$string['xstep'] = 'x grid step';
$string['ylabel'] = 'y-axis label';
$string['ymax'] = 'y maximum';
$string['ymin'] = 'y minimum';
$string['ystep'] = 'y grid step';
