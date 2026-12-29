# Graph question type – developer guide

How `qtype_graph` is built, how data flows through it, and how to change or
extend it. For what the plugin does from a teacher's point of view, see
[userdocs.md](userdocs.md); for the roadmap, [PLAN.md](../PLAN.md).

## Contents

- [Overview](#overview)
- [Files](#files)
- [Data model](#data-model)
- [Boards](#boards)
- [Elements, rules and the definition](#elements-rules-and-the-definition)
- [Expressions](#expressions)
- [Variables and variants](#variables-and-variants)
- [The question at run time](#the-question-at-run-time)
- [Front end: engine and renderer](#front-end-engine-and-renderer)
- [The board editor](#the-board-editor)
- [Web services](#web-services)
- [AI drafting](#ai-drafting)
- [Backup, restore, privacy, mobile](#backup-restore-privacy-mobile)
- [Extending](#extending)
- [Building and testing](#building-and-testing)
- [Gotchas](#gotchas)

## Overview

```
 teacher                              server                                student
 ───────                              ──────                                ───────
 edit form ── board editor (JS) ──►  qtype_graph_preview ─┐
            (writes elementsjson,     qtype_graph_draft ──┤ local\definition
             rule rows, variables)                        │  (build + check, shared
                │                                         │   with form validation)
                ▼ save                                    │
 questiontype::save_question_options ──► 4 tables ◄───────┘
                                          │ load
                                          ▼
                       qtype_graph_question (elements, rules, variants)
                          │ start_attempt: pick variant → qt var _vars
                          │ renderer: export_board() JSON + coordinate inputs
                          ▼                                              ▼
                  grade_response: evaluate_rules()        question.js → engine + SVG renderer
                  (rules over element values)             (drag/keyboard ↔ inputs)
```

Principles that run through the code:

1. **The server is the only authority.** Teacher expressions are evaluated in
   PHP (`local\evaluator`) for marking. The browser gets numbers (sampled
   curves, evaluated positions) or uses its own evaluator only for previews.
2. **The coordinate inputs are the response.** The renderer prints real form
   inputs for every response field; the board script moves points to match
   them and writes them as points move. No JavaScript, keyboard-only and the
   Moodle App all work through those inputs.
3. **One source of truth per thing.** Element config is one JSON list
   (`elementsjson` in the form, rows in `qtype_graph_elements`). The editor
   only reads and writes form fields; PHP save and validation don't know the
   editor exists.
4. **One set of checks.** `local\definition` validates a question for the
   form, the preview service, and AI drafts alike.

## Files

```
version.php, lib.php, settings.php, styles.css
questiontype.php         qtype_graph: save/load, files, delete, possible responses
question.php             qtype_graph_question: variants, expected data, grading, export_board()
renderer.php             qtype_graph_renderer: board + coordinate inputs, feedback, right answer
edit_graph_form.php      qtype_graph_edit_form: board settings, variables, elementsjson, rule rows

classes/local/
  board.php              board types and settings: TYPES, KINDS per type, normalise(), default tolerance
  evaluator.php          safe expression parser and evaluator, sampling
  variants.php           variable definitions: parse, generate datasets, {name} substitution
  definition.php         build + validate a question from raw form values (shared)
  element/               element kinds (point, pointset, line, interval, fixed_function, fixed_point)
  rule/                  rule types (point_at, point_on_function, points_unordered, ...)
  ai/                    AI backends (core_ai, local_ai_manager) and the drafter
  invalid_config_exception.php, evaluation_exception.php
classes/external/
  preview.php            qtype_graph_preview: editor preview, problems, Try it
  draft.php              qtype_graph_draft: AI drafting
classes/output/mobile.php  Moodle App handler
classes/privacy/provider.php

amd/src/
  engine.js              board state: items, snapping, axis locks, response fields (no Moodle imports)
  renderer/svg.js        SVG drawing, drag, keyboard, tray (no Moodle imports)
  expression.js          JS mirror of the PHP evaluator, for previews only (no Moodle imports)
  question.js            student view: mounts engine + renderer, syncs inputs
  editor.js              board editor
  suggest.js             rule suggestions from answers (no Moodle imports)
  rulerows.js            reads/fills the form's rule rows, total weight
  presets.js             starting templates

templates/               question, editor, editor_properties, editor_suggestions
db/                      install.xml, upgrade.php, services.php, hooks.php, mobile.php
backup/moodle2/          backup and restore
mobile/                  app template and handler JS
tests/                   PHPUnit (+ helper.php, fixtures/), behat/
tools/                   dev scripts: Playwright checks, screenshots, sample questions
```

Modules marked *no Moodle imports* are framework agnostic so they can be
bundled for the Moodle App and tested in Node.

## Data model

| Table | One row per | Main fields |
|-------|-------------|-------------|
| `qtype_graph_options` | question | `boardtype`, `boardconfig` (JSON), `renderer`, `variables` (text), `variantcondition`, `numvariants`, combined feedback, `shownumcorrect` |
| `qtype_graph_elements` | element | `elementno`, `kind`, `config` (JSON, without `kind`) |
| `qtype_graph_rules` | rule | `ruleno`, `ruletype`, `config` (JSON), `fraction`, `feedback`, `feedbackformat` |
| `qtype_graph_variants` | variant | `variantno` (from 1), `vars` (JSON object) |

Hints use core `question_hints` (with parts: show number correct, clear wrong).

Notes:

- `get_question_options()` puts the rows on `$question->options` as
  `elements`, `rules` and `variants` lists of raw records. Backup's
  `convert_backup_to_questiondata()` builds the same shape, for the 5.x
  restore identity hash.
- Elements are deleted and reinserted on save: nothing refers to their row
  ids. Rules are updated in place, because rule feedback files use the rule
  id as item id (file area `qtype_graph/rulefeedback`).
- Variants are only regenerated when `variables`, `variantcondition` or
  `numvariants` change, so attempts and statistics keep stable variants.

## Boards

`local\board` holds the board types (`TYPES`: `cartesian`, `numberline`, `bar`), the
element kinds each allows (`KINDS`), and `normalise()`. The type travels
**inside** the board settings as `type`, so everything that gets the board –
the definition, the preview service, `export_board()`, the JS engine and
renderer – knows it. The `boardtype` column is the authority when loading
(older `boardconfig` JSON has no type). `qtype_graph::board_from_form()` adds
the form's `boardtype` select as `type`.

A bar chart (`bar`) has one `bars` element, which carries the categories (so
`response_fields()` and `read()` need no board); `definition` refuses any
other element, or more than one set of bars. `normalise()` sets `xmin 0`,
`xmax 1`, `xstep 1` as placeholders; the engine replaces them with
`0.5 … n + 0.5` from the categories, so bar i stands at x = i + 1. y is the
height, snapped and clamped as usual. Bars grow from 0, or from the nearest
edge if 0 is off the board. The renderer's `renderBarAxes()` draws the y axis
and the category names; bars are rectangles in the dynamic layer, resized
during a drag (`resizeBar()`), with a handle on each movable bar.

A number line is a cartesian board with y pinned: `normalise()` sets
`ymin -1`, `ymax 1`, `ystep 1`, no grid; the engine's `constrain()` keeps
y at 0; the renderer draws a short plot area (80 units high) with one axis,
arrows and numbered ticks (`renderNumberLine()`). Points keep `[x, y]` with
y = 0, so point rules, fields and expression variables are unchanged; the
coordinate table shows only x, with y as a hidden `0` input so the question
works without JavaScript. `definition::build()` reports element kinds the
board doesn't allow (`errorelementboard`).

## Elements, rules and the definition

### Elements

`local\element\element` is the base class; `element::create($config)` picks
the class from `$config['kind']` (`element::KINDS`). The constructor checks the
id (`[a-z][a-z0-9]{0,15}`) and calls `validate()`, which throws
`invalid_config_exception`. Config values that are numbers may also be
expression strings using question variables.

Each element answers:

| Method | Purpose |
|--------|---------|
| `kind()`, `is_interactive()` | what it is; whether students move it |
| `export_for_js($ev, $board)` | data for the renderer, with expressions evaluated |
| `response_fields()` | response field name ⇒ `PARAM_*` |
| `read($response, $ev)` | the element's value from a response, or `null` if not placed |
| `to_response($value)` | the reverse, for `get_correct_response()` |
| `model_value($ev)` | the teacher's model answer (`config['answer']`), or `null` |
| `expression_vars($value)` | variables for expression rules (`a_x`, `l_m`, …) |
| `summarise($value)` | text for `summarise_response()` |

**Look.** Every element may have `shape` (`element::SHAPES`), `colour`
(`element::COLOURS`) and `size` (`element::SIZES`). The base constructor checks
them (`validate_look()`, error `errorelementlook`) and the base
`export_for_js()` passes them on when set; defaults are never stored. They
only affect drawing, never marking.

Values and response fields:

| Kind | Value | Fields |
|------|-------|--------|
| `point` | `[x, y]` | `{id}_x`, `{id}_y` |
| `pointset` | list of `[x, y]` | `{id}_n`, `{id}_x0`, `{id}_y0` … up to `max` |
| `line` | `[[x0, y0], [x1, y1]]` | `{id}_x0`, `{id}_y0`, `{id}_x1`, `{id}_y1` |
| `interval` (number line) | `lo`, `loclosed`, `hi`, `hiclosed` (`null` = infinite), `ends` | `{id}_x0`, `{id}_e0`, `{id}_x1`, `{id}_e1` (`e` = `closed`/`open`/`inf`) |
| `bars` (bar chart) | list of heights, one per category (fixed bars at their start height) | `{id}_y{i}` for each bar not in `fixed`; expressions also get `{id}_total` |
| `function`, `fixedpoint` | – (not interactive) | – |

The same names are the expression variables, so a teacher can write
`abs(a_y - 2*a_x + 3) < 0.1`. Lines also give `{id}_m` and `{id}_c` when not
vertical. Ids are restricted so `{id}_x` can never collide with another id or
a question variable (variables can't contain `_`).

### Rules

`local\rule\rule::create($type, $config, $elements)` (`rule::TYPES`) checks the
config against the question's elements. A rule has `fraction`, `feedback`,
`feedbackformat` and `id` set by the question type, and implements:

- `passes(array $values, evaluator $ev, float $defaulttol): bool`;
  `$values` is element id ⇒ value from `element::read()`; `$ev` already has
  the variant's variables and every element's expression variables.
- `element_ids()`: elements it depends on.
- `field_names($elements)`: response fields it depends on, used by *clear
  wrong parts*; by default every field of `element_ids()`. `bar_heights`
  names only the bars it checks, so a wrong bar is cleared and right ones kept.

Tolerance comes from `config['tol']` or `board::default_tolerance()` (half
the snap step, or 1% of the x range).

### The definition

`local\definition::build()` takes raw form values (board array, variables,
condition, number of variants, elements JSON, rule rows) and builds as much as
it can, collecting problems in `$errors` keyed by **form field name**
(`xmin`, `variables`, `elementsjson`, `ruleconfig[2]`, `rulefraction[0]`, …).
`check_variants($only = null)` then checks every (or some) variant evaluates
and that a complete model answer scores 100%. `question($variant)` returns an
in-memory `qtype_graph_question`.

Callers:

- `qtype_graph_edit_form::validation()` returns `$errors` as form errors.
- `qtype_graph_preview` returns them to the editor, which names the field.
- the AI drafter sends them back to the model to fix.

## Expressions

`local\evaluator` is a recursive-descent parser written for this plugin.
Core `EvalMath` / `calc_formula` was not used: it gives comparisons higher
precedence than arithmetic (`a + b > c` means `a + (b > c)`) and raises PHP
warnings on comparisons.

- Grammar, lowest precedence first: `||`, `&&`, comparisons
  (`< <= > >= == !=`), `+ -`, `* / %`, unary `- + !`, `^` (right associative).
  `-x^2` is `-(x^2)`. `==` and `!=` compare within 1e-9.
- Functions: `evaluator::FUNCTIONS` (name ⇒ arity, -1 for variadic). `if()`,
  `&&` and `||` short-circuit so guards like `x != 0 && 1/x > 2` work.
- Domain errors, division by zero, undefined variables and non-finite results
  throw `evaluation_exception`; rules treat that as *not met*, and `sample()`
  returns `null` there so curves break instead of drawing nonsense.
- Parsed trees are cached by expression string (static, capped at 500).
- Nothing reaches `eval()`; trees are walked.

`amd/src/expression.js` mirrors the grammar, functions and error behaviour
exactly. It is used only for previews (curves in `x` alone in the editor, rule
suggestions). **Change both together.** A quick parity check: run the same
expressions through both (see the 27-case script approach in the E2 notes of
[PLAN.md](../PLAN.md)).

## Variables and variants

`local\variants`:

- `parse($text)`: `a = {1, 2}` (set), `b = [1, 10]` / `[0, 2, 0.5]` (range),
  `c = a*b` (derived, in order). Names `[a-z][a-z0-9]*`; `x y e pi` reserved.
- `generate($defs, $count, $condition, $seed = null)`: distinct datasets that
  satisfy the condition, using `\Random\Randomizer` (secure engine, or
  `Mt19937($seed)` for repeatable previews). Always returns at least one
  dataset (`[[]]` without variables).
- `substitute($text, $vars)`: `{name}` ⇒ value, used by
  `qtype_graph_question::format_text()` so it applies to question text,
  general feedback, combined feedback, hints and rule feedback.

At run time `get_num_variants()` is the number of stored datasets, so the
core variant mechanism (same variant for a group, statistics by variant)
works unchanged. `start_attempt($step, $variant)` stores the chosen values in
the qt var `_vars`; `apply_attempt_state()` reads them back. Later edits to
the question can't change an attempt's numbers.

## The question at run time

`qtype_graph_question` extends `question_graded_automatically_with_countback`.

| Method | Behaviour |
|--------|-----------|
| `get_expected_data()` | all interactive elements' `response_fields()` |
| `is_complete_response()` | every interactive element has a value (a point set with `_n` set counts, even 0 points) |
| `is_gradable_response()` | at least one element has a value |
| `evaluate_rules($response)` | rule number ⇒ passed; builds the evaluator with variant vars + element expression vars |
| `grade_response()` | sum of fractions of passed rules, clamped to 0..1 |
| `compute_final_grade()` | per rule: its fraction × (1 − penalty × tries before it was first met) |
| `get_num_parts_right()` | passed rules / all rules |
| `clear_wrong_from_response()` | drops fields used only by failed rules (`rule::field_names()`) |
| `classify_response()` | one subquestion per rule: met / not met (response analysis) |
| `get_correct_response()` | from the elements' model answers |
| `export_board($withmodel)` | JSON for the renderer: board, renderer name, elements (with `model` for review) |

`qtype_graph_renderer::formulation_and_controls()` renders
`templates/question.mustache`: question text, the board container with
`data-config` (from `export_board()`), and the coordinate table whose inputs
are the response fields (`data-field` = field name). In read-only mode the
inputs have **no `name`**, so they never override the hidden fields core
prints for *clear wrong parts* (see [Gotchas](#gotchas)).
`specific_feedback()` lists the feedback of failed rules, then combined
feedback; `correct_response()` summarises the model answer.

## Front end: engine and renderer

`amd/src/question.js` (student view): reads `data-config`, collects inputs by
`data-field`, builds a `Model`, loads the current values, and mounts the
renderer. Renderer `onChange(id)` writes `model.fieldsFor(id)` into the inputs
(firing `change` so quiz autosave notices); typing in the table reloads the
model.

`amd/src/engine.js` – `Model`:

- `items`: one `Item` per interactive element, with `points` (`[x, y]` or
  `null` = in the tray) and `touched`. Fields stay blank until the student
  touches an element, so an untouched question isn't "answered".
- `move(id, i, x, y)` snaps and clamps to the board (y = 0 on a number
  line), applies `def.lock` (editor axis locks), and for lines and intervals
  puts the other handle on the board. Moving an interval end that was `inf`
  makes it `closed`. `nudge()`, `add()`, `remove()`, `canAdd()`,
  `canRemove()`, `centre()`.
- Intervals: `Item.ends` holds each end's type; `cycleEnd(id, i)` steps
  closed → open → inf and moves an `inf` end to the board edge on its side.
- `fieldsFor(id)` gives the response fields; names must match the PHP
  element classes.

`amd/src/renderer/svg.js` – `SvgRenderer(container, model, options)`:

- `viewBox` 500 × 500 plot (500 × 80 for a number line) plus a 30 px margin
  and an optional 50 px tray;
  `toPx()` / `toWorld()` convert (via `getScreenCTM()`, so CSS scaling is
  fine). Curves and lines are clipped to the plot area.
- Static layer: `renderAxes()` (grid, axes, ticks, a single `0` at the
  origin) or `renderNumberLine()`, then fixed curves and points, `ghosts`
  (faint) and `models` (review overlay).
- Intervals: `drawIntervalBar()` draws the bar and arrows for infinite ends;
  end handles are filled (closed), hollow (`qtype_graph-open`) or arrows
  (`infleft`/`infright` markers). A click without a drag, or Enter/Space on a
  placed end, calls `cycleEnd()` and `endChanged()`, which announces the new
  end type from `options.strings.ends`.
- Markers: the exported `marker(parent, shape, cx, cy, r, cls)` draws every
  point-like thing (handles, fixed points, ghosts, model answers) in the
  element's shape. `SIZES` maps `small/medium/large` to radii 4/6/9 (handles
  default to medium, fixed points to small). `COLOURS` (exported) must match
  `element::COLOURS`; colours are applied as inline `style` so they win over
  the stylesheet's defaults, except on the editor's selected item, which keeps
  the highlight. Crosses are strokes (class `qtype_graph-shape-cross`), so
  their colour goes on `stroke`, as does a hollow tray marker's.
- Dynamic layer: draggable handles (`data-key="{id}:{i}"`), redrawn on change
  with focus restored by key.
- Pointer events with a 5 px drag threshold; keyboard: arrows (Shift ×5),
  Enter/Space places from the tray, Delete removes from a set; each move is
  announced through `options.announce`.
- Editor-only options: `onBoardClick(x, y)` (also Enter on the focused SVG),
  `onSelect(id, i)`, `selected`, `ghosts`; static kinds `fixedline` and
  `fixedpoint` with `locked` for values that come from the server.

Renderer interface for alternatives (JSXGraph is planned): constructor
`(container, model, options)`, `render()`, `renderDynamic()`, `destroy()`, and
the `focusKey` property. `question.js` chooses by `config.renderer` and falls
back to SVG.

## The board editor

`amd/src/editor.js` – `Editor` builds on the same `Model` + `SvgRenderer` in
author mode (the brickbuild builder/preview pattern). State is the element
list from `elementsjson`; every change goes back to the textarea at once
(`writeJson()`), and typing in the textarea re-reads it.

| Concern | Where |
|---------|-------|
| Tools (choose then click), modes Start / Answer / Try it | `setTool()`, `setMode()`, `boardClick()`; `BOARD_TOOLS` lists the tools per board type (must match `board::KINDS`) |
| Which positions a mode shows | `boardDefs()`: `start` or `answer` per element, other mode as ghosts |
| Values from variables | `lockedShapes()` (fully locked), `axisLock()` (one coordinate locked, drag the other) |
| Writing drags back | `moved()` keeps expression strings on locked axes |
| Properties panel / element list | `renderPanel()` (template `editor_properties`), `renderList()` |
| Rename | `rename()` also rewrites rule configs (`element`, `elements`, `id_` in `expr`) |
| Server preview | `schedulePreview()` (400 ms debounce) → `preview()` → `qtype_graph_preview`; redraws only when server data is used, to keep focus |
| Variant switcher, problems box | `renderVariants()`, `renderProblems()` |
| Try it | `renderTryBoard()` (server board, student model), `renderTryResults()` |
| Suggestions | `suggest.js` `suggestRules()`; `renderSuggestions()`, `addSuggested()` |
| Rule rows, total weight | `rulerows.js` `RuleRows` (`rows()`, `add()`, `replace()`, `shareEvenly()`, `setFeedback()`) |
| Templates | `presets.js`, `applyPreset()` |
| Undo / redo | `snapshot()` (elements, rule rows, variables, board fields), `checkpoint()`, `travel()` |
| AI drafting | `aiDraft()`, `applyDraft()` |

The editor mounts on `[data-region="qtype_graph-editor-root"]`, which the form
gives `data-contextid`, `data-questionid` and `data-aibackend` (empty when AI
drafting is off or unavailable). It moves the `elementsjson` row into an
"Advanced: edit JSON" `<details>`.

## Web services

Both in `db/services.php`, AJAX, requiring one of
`moodle/question:add`, `moodle/question:editmine`, `moodle/question:editall`
in the given context.

### `qtype_graph_preview` (read)

Parameters: `contextid`, `questionid` (0 for new), `board` (JSON), `variables`,
`variantcondition`, `numvariants`, `elements` (JSON), `rules`
(`index, type, config, fraction`), `variant`, `response` (JSON or empty).

- Uses the stored variants while the variable definitions equal the saved
  ones (after `question_require_capability_on($questionid, 'edit')`),
  otherwise generates with a seed from the definitions so results repeat.
- Returns `numvariants`, `variant`, `vars`, `board` (export_board JSON with
  model answers), `errors` (field + message, as text), and for Try it
  `results` (per rule) and `fraction` (−1 if no response).

### `qtype_graph_draft` (write)

Parameters: `contextid`, `description`. Returns the draft: `questiontext`
(cleaned HTML), `board`, `variables`, `numvariants`, `elements`, `rules`
(`type, config, fraction, feedback`), `problems`, or `error`. Write type
because it uses the AI quota.

## AI drafting

`classes/local/ai/`:

- `backend` – `get()` returns the configured backend (`qtype_graph/aibackend`),
  or a test double set with `set_for_testing()`. Methods:
  `get_unavailable_reason($context)`, `get_precondition_error($context)`,
  `generate_text($context, $prompt)` ⇒ `[reply|null, error|null]`.
- `core_ai` – core `generate_text` action; requires an enabled provider, AI
  tools on in the course, and the user's AI policy acceptance.
- `local_ai_manager` – purpose `questiongeneration`; registers its usage via
  the `purpose_usage` hook (`db/hooks.php`, hook named by string so the plugin
  stays optional).
- `drafter` – `prompt()` (format reference + two examples + the description),
  `parse()` (strips code fences and `<think>` blocks, finds the JSON object),
  `normalise()` (keeps known keys and types, cleans question text, maps
  weights to allowed fractions or shares them evenly), `check()`
  (`definition` + every interactive element needs an answer). `draft()` makes
  up to `MAX_REQUESTS` (2) calls: the second sends the problems back.

The AI only ever produces data, which takes the same validation path as a
teacher typing JSON. The form shows the panel only if
`get_unavailable_reason()` is null; the editor shows the core AI policy modal
first when needed.

## Backup, restore, privacy, mobile

- **Backup** (`backup_qtype_graph_plugin`): `graph` (options), `elements`,
  `rules`, `variants`; file area `rulefeedback` mapped to
  `qtype_graph_rules`.
- **Restore** inserts rows for created questions, maps rule ids with files,
  decodes links in rule feedback and combined feedback, and implements
  `convert_backup_to_questiondata()` / excluded hash fields so duplicate
  detection works.
- **Privacy**: `null_provider`. Responses are stored by the question engine;
  AI descriptions are logged by the AI system that handles them.
- **Mobile**: `db/mobile.php` + `classes/output/mobile.php` return
  `mobile/qtype-graph.html` and `mobile/mobile.js`, which show the question text
  and the coordinate table (the real response fields). Drawing the board in
  the app needs `engine.js` + `renderer/svg.js` bundled as plain JS (to do).

## Extending

### A new rule type

1. Add `classes/local/rule/my_rule.php` extending `rule`: `type()`,
   `validate($elements)` (use `require_element()`, `require_numbers()`),
   `passes()`, and `element_ids()` if it isn't just `config['element']` (and
   `field_names()` if it checks only some of an element's fields).
2. Register it in `rule::TYPES`.
3. Strings: `ruletype_my_rule`, and document it in `ruleconfig_help` and
   [userdocs.md](userdocs.md).
4. Tests: cases in `tests/local/rule_test.php` (data provider).
5. Optional: suggestions in `amd/src/suggest.js`, and the AI prompt in
   `drafter::prompt()`.

### A new marker shape or colour

1. Add it to `element::SHAPES` or `element::COLOURS` (PHP) and to `SHAPES` or
   `COLOURS` in `amd/src/editor.js`.
2. Draw it: a `case` in `marker()` in `amd/src/renderer/svg.js`, or a hex
   value in `COLOURS` there. Keep shapes about the same visual size as a
   circle of radius `r`, and colours dark enough to show on white.
3. Strings `shape_…` / `colour_…`, the `elementsjson_help` list, and the
   tables in [userdocs.md](userdocs.md).
4. `tools/lookcheck.js` draws every shape and colour; run it and look at
   `tools/shots/look-try.png`.

### A new element kind

1. Add a class in `classes/local/element/` and register it in
   `element::KINDS`. Implement the methods in the table above; keep field
   names `{id}_…`.
2. Engine: make `Item` (in `engine.js`) understand its points and
   `toFields()` produce exactly the PHP field names.
3. Renderer: draw it in `svg.js` (static if fixed, handles if interactive).
4. Renderer PHP: add its rows to `element_context()` so the coordinate table
   covers it.
5. Editor: `boardDefs()`, `moved()`, `lockedShapes()`, the properties
   template, a tool if it is placed by clicking.
6. Strings `kind_…`, docs, tests.

### A new board type

The number line (B1 in [PLAN.md](../PLAN.md)) is the worked example:

1. `board::TYPES`, `board::KINDS` (allowed element kinds) and any fixed
   settings in `board::normalise()`; string `boardtype_…`.
2. Engine: anything special about positions in `Model.constrain()`.
3. Renderer: a `render…()` method chosen in `renderStatic()`, and the plot
   height in the constructor if it isn't square.
4. Renderer PHP: `element_context()` for the coordinate table (which columns
   the board needs).
5. New element kinds and rules it needs (see the two sections above).
6. Editor: `BOARD_TOOLS`, `readBoard()` for its settings, suggestions in
   `suggest.js`, templates in `presets.js` (with a `board` entry).
7. The AI prompt in `drafter::prompt()`, docs, PHPUnit (a helper question with
   a `board`), and a Playwright check like `tools/b1check.js`.

## Building and testing

```bash
# JavaScript (from the Moodle root)
npx grunt amd --root=public/question/type/graph

# Coding style
phpcs --standard=moodle public/question/type/graph

# PHPUnit (after adding tables or services, re-run init)
php public/admin/tool/phpunit/cli/init.php
vendor/bin/phpunit --testsuite qtype_graph_testsuite
```

PHPUnit covers the evaluator and variants, every rule and element check, the
definition, the question class (grading, countback, clear wrong, classify,
variants), walkthroughs (deferred and interactive), save/load/delete, both
web services (with `tests/fixtures/fake_ai_backend.php` for AI), and
capability checks. `tests/helper.php` provides the test questions
`twopoints`, `variant` and `roots` for `test_question_maker` and the
question generator.

Browser checks (Playwright, against a running site) are in `tools/`:

```bash
./login.sh       # saves tools/auth.json from ~/.claude/moodle-scratch.env; delete it after
export NODE_PATH=/var/www/mdl52/node_modules
node tools/e1check.js <questionid> <cmid>     # editor basics (roots question)
node tools/e2check.js <questionid> <cmid>     # suggestions (twopoints question)
node tools/e3check.js <questionid> <cmid>     # preview, variants, Try it (variant question)
node tools/e4check.js <categoryid> <cmid>     # templates, undo, axis locks (new question)
node tools/e5check.js <categoryid> <cmid>     # AI drafting: one real AI request
node tools/lookcheck.js <categoryid> <cmid>   # marker shapes, colours, sizes (new question)
node tools/b1check.js <categoryid> <cmid>     # number line: editor, Try it, save, student view (saves a question)
node tools/b2check.js <categoryid> <cmid>     # bar chart: editor, drag, fixed bars, Try it, save, student view (saves a question)
node tools/quizcheck.js <quizcmid> ['{"field": "value"}']
node tools/docshots.js <questionid> <categoryid> <cmid>   # screenshots for userdocs
php tools/samples.php <courseid> <qbankid> [examples|easy] [quizcmid]  # sample questions + quiz (or add missing ones to a quiz)
```

The Behat feature `tests/behat/preview.feature` has not been run yet. CI is in
`.github/workflows/ci.yml` (moodle-plugin-ci).

## Gotchas

Things that have bitten this plugin, so they don't again:

- **Mustache doc comments end at the first `}}`.** An example context with
  `"value": ""}}` ended the comment early and printed the rest above every
  question. Never put two closing braces together in an example (write
  `} }` or break the line); `walkthrough_test` checks for stray text before
  the question text.
- **Read-only inputs must not have a `name`.** In interactive mode the
  "try again" page posts hidden fields that clear wrong parts; a named
  read-only input with the old value would win.
- **formslib repeat defaults beat loaded values.** `rulefraction[i]` has a
  repeat default, so `data_preprocessing()` unsets
  `_defaultValues["rulefraction[$i]"]` (core does the same for `fraction`).
- **`advcheckbox` has a hidden twin with the same name.** Find the checkbox
  with `input[type="checkbox"][name="grid"]`, not `form.elements.grid`.
- **The question generator merges arrays index by index** with the helper's
  example question. When creating questions with fewer rules than the example,
  blank the extra rows (see `tools/samples.php`).
- **The module generator throws if creating an activity initialises output**
  (some AI placements do). Initialise output first in CLI scripts.
- **Load what you use.** Code reached from web services must require
  `questionlib.php` itself (`drafter` did not, and unit tests didn't notice).
- **Layout must not move under the pointer.** The editor side panel has a
  fixed width; async panel renders used to shift the board mid-drag.
- **Redraws lose focus.** Keep `focusKey` across `renderBoard()` and avoid
  redrawing on preview replies that change nothing visible.
- **Inline styles win; presentation attributes don't.** SVG `fill="…"`
  attributes lose to stylesheet rules, so element colours go in `style`.
  CSS for a combination (e.g. a cross that is also a model-answer marker)
  needs its own rule, or the more general rule's colour shows through.
- **Send the board type everywhere the board goes.** The preview request
  once left out `type`, so the server checked a number line as a cartesian
  board and rejected its intervals.
- **Field names are an API.** PHP `element::response_fields()`, JS
  `Item.fieldNames()`/`toFields()` and expression variable names must agree;
  changing them breaks saved attempts.
