# qtype_graph — Implementation Plan

Target: Moodle 5.2 (`public/question/type/graph`), component `qtype_graph`.

## 1. Concept

Teacher sets a problem on a graph. Student answers mainly by **dragging points** (and
point-derived objects: lines, segments, bar tops, curve handles) on a rendered graph.
Secondary input via **draggable controls**: sliders, draggable labels/tokens, and
optional numeric boxes. Answer graded by teacher-defined **rules** (not just
"point at X"), so many correct configurations can score.

Example problems:
- Plot y = 2x − 3 by dragging two points (any two points on the line score).
- Drag vertex + one point of parabola to match y = (x−1)² + 2.
- Set bar heights to match a frequency table.
- Mark −2 < x ≤ 3 on a number line (drag endpoints, toggle open/closed).
- Drag "max", "min", "root" labels onto correct features of a given curve.
- Use slider for `a` in y = a·sin(x) until curve passes through a fixed point.
- Draw line of best fit through scatter data (slope within tolerance).

## 2. Graph types (board types)

A board type is an entry in `board::TYPES`: its settings (`board::normalise()`),
its drawing (a branch of the SVG renderer's static layer), the element kinds it
allows, and the rules that suit it. The board model, dragging, keyboard, tray,
coordinate table, editor and preview carry over. The board's `type` travels
inside the board settings, so every layer (form, definition, preview, engine,
renderer) knows it.

| Step | Board | Students… | Needs | Status |
|------|-------|-----------|-------|--------|
| – | `cartesian` | drag points, sets, lines | – | done |
| **B1** | `numberline` | mark values, set intervals with open/closed/infinite ends | 1-D board, interval element, value/interval rules | **done** (tools/b1check.js, 15 checks) |
| **B2** | `bar` (and histogram) | drag bar tops to heights | bars element, bar-height rule, category labels | **done** (tools/b2check.js, 21 checks) |
| B3 | cartesian options: labelled x-axis, map grid (A–J × 1–10), log axes, fraction steps | plot on different axes | axis label lists, log transform | planned |
| B4 | statistics: dot plot, box plot | stack dots; drag five-number summary | dot-stack and box elements | planned |
| B5 | `polar`, unit circle | place (r, θ), drag to an angle | polar transform, angle rules | later |
| B6 | transformations, inequality regions | move a shape's vertices; shade regions | polygon element, image/region rules | later |
| B7 | pie chart, protractor, vectors | drag sectors, rays, arrows | circular boards, sector/vector elements | later |
| – | constructions | geometric constructions | JSXGraph renderer | later |

Order: B1 number line (planned since phase 1, broad demand), B2 bar chart (done),
B3 cheap axis options for primary and data handling, then B4–B7 by audience.

### B2: bar chart design

- **Board:** `type: bar`; uses `ymin`, `ymax`, `ystep`, `snap`, `grid`, `xlabel`,
  `ylabel`. x is not a setting: bar i stands at x = i + 1 and the engine sets
  the x range from the number of categories.
- **Bars element** (the only kind allowed, exactly one): `categories`, `start`
  and `answer` heights (one per category, numbers or expressions), `fixed`
  (bars given to students, no field, shown at their start height),
  `touching` (histogram look). Categories live on the element, not the board,
  so fields are known without the board. Fields `{id}_y{i}` for movable bars;
  expression variables `{id}_y{i}` and `{id}_total`. Unanswered until a bar
  is set; then untouched bars count at their start height.
- **Rule:** `bar_heights` with `heights` per category, `null` to skip a bar.
  One rule per bar gives credit bar by bar; rules now say which fields they
  use (`rule::field_names()`), so *clear wrong parts* clears only wrong bars.
- **Renderer:** y axis, grid and category names; bars as rectangles that
  resize while dragged, height above each bar, grey fixed bars; model answer
  and ghosts as dashed outlines; coordinate table has a Value box per movable
  bar and text for fixed ones.
- **Editor:** switching to a bar chart makes four bars (A–D) and clears the
  default x/y labels; only the Select tool; panel edits categories, fixed
  bars and touching; fixed bars move in Start mode only. Suggestions: one
  rule per movable bar (recommended) or one for all. Templates "Draw a bar
  chart" and "Complete a bar chart". AI prompt describes bar charts.
- **Later:** unequal-width histograms (frequency density), grouped bars
  (several series), horizontal bars.

### B1: number line design

- **Board:** `type: numberline`; uses `xmin`, `xmax`, `xstep`, `snap`,
  `xlabel`; y is fixed at 0. Drawn as one horizontal line with arrows at both
  ends, ticks every `xstep` with numbers, and a short plot area (no grid).
- **Elements allowed:** `point`, `pointset`, `fixedpoint`, and new
  `interval`. Not allowed: `line`, `function` (the definition reports it).
- **Points** keep their `[x, y]` form with y = 0, so existing rules and
  fields work; the coordinate table shows only x (y is a hidden 0).
- **Interval element:** two ends, each `[x, end]` with `end` = `closed` (●),
  `open` (○) or `inf` (arrow to ±∞ on that side). Fields `{id}_x0`, `{id}_e0`,
  `{id}_x1`, `{id}_e1`. The lower of the two ends is the left end whatever
  order they are dragged into. Students drag ends and click (or press
  Enter/Space on) an end to cycle closed → open → infinite.
- **Rules:** `value_at` (a point's value), `values_unordered` (a set's values,
  any order), `interval_matches` (`from`/`to`, `null` for infinite, plus
  `from_closed`/`to_closed`).
- **Editor:** board type switch shows the number-line tools (Point, Point
  set, Interval, Fixed point); clicking an interval end cycles its type in
  Start and Answer mode; suggestions and templates for number lines
  ("Mark a number", "Show an inequality").
- **Elsewhere:** AI drafting prompt learns the number line; docs; PHPUnit
  for the element, rules and a walkthrough; a Playwright check.

## 3. Element model

Two kinds of element on the board:

**Fixed (teacher-drawn, not draggable):** function curve `f(x)`, points, segments,
labels, shaded regions, data sets.

**Interactive (student):**
- `point` — free, snap-to-grid, or constrained (to axis, to curve, to segment, to region).
- `pointset` — teacher option: **variable count**. `min`/`max` count; student adds by
  dragging from tray (or click/Enter on empty board when enabled), removes by dragging
  back to tray or Delete key. Fixed-count mode = plain points. Rules address the set,
  not individual points.
- `line` / `segment` / `ray` — defined by 2 interactive points.
- `polyline` / `piecewise` — n points joined.
- `curve` — family (linear, quadratic, exponential, sine…) with draggable handles
  (e.g. vertex + point); renderer draws family curve through handles.
- `bar` — draggable top.
- `interval` — two endpoints + open/closed toggles (number line).
- `slider` — scalar parameter, drives fixed curves using that parameter.
- `token` — draggable label from a tray; drops onto board coordinate or snap target.
- `numeric` — plain input box (for "state the gradient" etc.), optional.

Each element: `id`, `kind`, `config` (JSON: start pos, constraints, snap, style,
label), `interactive` flag.

## 4. Grading model (rules)

Answer = state of all interactive elements. Grading = list of **rules**, each with
weight (fraction), tolerance, and feedback. Score = Σ weights of passed rules
(clamped 0..1). Rule types:

| Rule | Checks |
|------|--------|
| `point_at` | point within tol of (x, y) |
| `point_on_function` | \|y − f(x)\| ≤ tol |
| `points_unordered` | set of points matches target set (any order) |
| `points_all_on` | every point in set satisfies condition (on f(x), in region) |
| `point_count` | number of points in set within [min, max] |
| `line_matches` | line through two points has slope/intercept within tol |
| `curve_matches` | fitted family params within tol (e.g. vertex, a) |
| `bar_heights` | each bar within tol |
| `interval_matches` | endpoints + open/closed flags |
| `token_at` | token placed on target (point or region) |
| `slider_value` | value within tol |
| `numeric_value` | numeric input within tol (abs or rel) |
| `expression` | teacher boolean expression over element values, e.g. `abs(p1y - 2*p1x + 3) < 0.1` (power-user escape hatch) |

Expression evaluation server-side via own small safe parser
(`classes/local/evaluator.php`) — no `eval`. Core `calc_formula`/EvalMath was
dropped: it gives comparisons higher precedence than arithmetic (`a + b > c` means
`a + (b > c)`) and raises PHP warnings on comparisons. Own grammar is small enough to
mirror in JS for slider curves. Teacher function curves are sampled server-side and
sent to JS as point arrays → no parser needed in JS in Phase 1. Slider-driven curves need a JS evaluator (Phase 2: small whitelisted parser,
or pre-sample across slider range).

## 4a. Random variants (Phase 1)

Teacher defines **variables** in edit form, e.g.
`a = {1..5 step 1}`, `b = {-3, -2, 2, 3}`, `c = a*b` (derived).
Variables usable in: question text (`{a}`), fixed function expressions
(`a*x + b`), fixed points, rule targets/tolerances, slider ranges, labels.

Approach (deterministic, like `qtype_calculated` datasets):
- On save, generate N variant datasets (teacher sets N, default 10; reject sets failing
  teacher "condition" expression, e.g. `a != b`). Store in `qtype_graph_variants`.
- `get_num_variants()` returns N → quiz picks variant via core variant mechanism, so
  "same variant for group" and response statistics per variant work out of box.
- `start_attempt($step, $variant)` stores variant values as `_var_a` qt vars;
  `apply_attempt_state()` restores. Snapshot protects attempts from later edits.
- Curves sampled server-side per variant → JS never sees raw expressions.
- Edit form preview has variant selector.

## 5. Data storage

```
qtype_graph_options
  id, questionid, boardtype, boardconfig (TEXT JSON: ranges, steps, grid, snap, labels),
  renderer ('' = site default | 'svg' | 'jsxgraph'),
  variables (TEXT JSON definitions), variantcondition, numvariants,
  correctfeedback/partially/incorrect (+format), shownumcorrect

qtype_graph_variants
  id, questionid, variantno, vars (TEXT JSON {"a":3,"b":-2})

qtype_graph_elements
  id, questionid, elementno, kind, interactive, config (TEXT JSON)

qtype_graph_rules
  id, questionid, ruleno, ruletype, config (TEXT JSON: target, tol, elements refs),
  fraction, feedback, feedbackformat
```

Hints: core `question_hints` with clearwrong + shownumcorrect (like ddmarker).

JSON configs validated against PHP schema classes (`classes/local/element/*`,
`classes/local/rule/*`) on save and on load — never trust stored JSON blindly.

## 6. Response format

Flat hidden inputs, one per scalar, so question engine stores standard step data:

Field names use the teacher's element id (lower case, `[a-z][a-z0-9]*`), so the
same names work as variables in expression rules:

```
a_x, a_y                  point a
l_x0, l_y0, l_x1, l_y1    line l handles (expressions also get l_m, l_c)
s_n; s_x0, s_y0 ...       pointset s count and slots up to max
k                         slider k (phase 2)
```

Pointset: expected data declares all `max` slots; unused slots empty.

`get_expected_data()` builds names from interactive elements → `PARAM_RAW_TRIMMED`,
then each value validated/cast to float in question class. `is_complete_response`
= all required elements moved/set (teacher option: "must move all points").
`summarise_response` → human-readable "P1 (2, 1); slope 0.5; a = 3".

## 7. Front-end (AMD, ES6)

Decision: **custom SVG renderer as default, JSXGraph as optional renderer**, behind
one renderer interface.

Why custom SVG default:
- ~30–50 KB vs ~600 KB JSXGraph — matters on mobile app + slow networks.
- Full control of keyboard, focus, ARIA → easier WCAG AA.
- Same engine runs in Moodle web and Mobile app without RequireJS.
- No third-party update/security churn.

Why offer JSXGraph:
- Mature geometry (intersections, gliders on curves, tangents), smooth curve plotting,
  client-side function evaluation (good for sliders), well-known to maths teachers
  (`filter_jsxgraph` users).
- Dual-licensed LGPL/MIT → GPL-compatible; ship in `amd/src/jsxgraph/` + `thirdpartylibs.xml`,
  **lazy-loaded** only when selected.

Architecture:
- `engine/` = framework-agnostic core: state model, snapping, constraints,
  serialise/deserialise to response fields, keyboard model. No Moodle deps (strings
  passed in). Shared by web + app.
- `renderer/svg.js` and `renderer/jsxgraph.js` implement same interface:
  `drawBoard`, `drawFixed`, `createInteractive`, `onMove`, `setReadonly`, `showOverlay`.
- Selection: admin setting `qtype_graph/defaultrenderer`, per-question override
  (`renderer` field). Grading never depends on renderer — server is source of truth.
- Parity: SVG must support every Phase 1–2 element; JSXGraph may add Phase 3 geometry
  extras, flagged "JSXGraph only" in form.

Modules:
- `amd/src/board.js` — coordinate transforms, axes/grid render, resize (viewBox), zoom off.
- `amd/src/elements/*.js` — one module per element kind (render, drag, constrain, serialise).
- `amd/src/drag.js` — Pointer Events (mouse/touch/pen unified), snap, constraints.
- `amd/src/keyboard.js` — focusable elements, arrows = 1 grid step, Shift = 5, Tab order,
  `aria-live` coordinate announcement.
- `amd/src/question.js` — init from JSON in template `data-` attr, sync hidden inputs,
  readonly mode for review.
- `amd/src/form.js` — edit-form live preview; teacher drags to set start/target positions
  which write back into form fields.

Templates (Mustache): `question.mustache` (SVG container + tray + hidden inputs + text
fallback table), `review_overlay.mustache`.

Accessibility (WCAG 2.1 AA): every draggable focusable with role + `aria-label`
("Point A at x 2, y 1"); optional "edit coordinates as numbers" table that writes same
hidden inputs — guaranteed non-drag path. Colour + shape, not colour alone, for
correct/incorrect in review.

## 7a. Mobile app (launch requirement)

- `db/mobile.php` registers `qtype_graph` handler; `classes/output/mobile.php` returns
  JS + CSS for the app.
- `mobile/js/mobile.js` (built bundle): registers question component with app's
  `CoreQuestionDelegate`, reuses `engine/` + `renderer/svg.js` (JSXGraph questions also
  fall back to SVG in app unless JSXGraph bundle proves fine on device).
- App question HTML comes from same renderer.php output; app handler parses data
  attributes, mounts engine, writes answers to same field names (`e1x` …) so app
  offline attempts sync normally.
- Build step: grunt for AMD + small rollup/esbuild config for mobile bundle (document in
  README, commit built file).
- Test in Moodle App dev build + Behat app tests (`@app` tag) for one scenario.

## 7b. Visual question editor

Teacher builds the question by doing on the board what students will do. The editor
writes the same `elementsjson` and rule fields the form already has, so PHP save,
validation and grading do not change. Without JS the form stays JSON; "Advanced: edit
JSON" shows raw fields for power users.

Inspiration from plugins installed on this site:

| Source | Pattern taken |
|--------|---------------|
| qtype_brickbuild `builder.js` / `preview.js` | Answer is built with the **same builder students use**, in author mode, writing the field directly. Server preview service (`get_preview`: contextid + raw form values → drawing + per-item error). **Choose-then-click** placement as well as drag; 5 px drag threshold; full keyboard; live announcements. |
| qtype_jigsaw `preview.js` | Nicer JS control over a no-JS fallback field (variant switcher drives a plain field). |
| qtype_ddmarker `form.js` / `shapes.js` | Move + edit handles for circle/rectangle/polygon, two-way sync with text fields → **regions** (phase 3). |
| qtype_spreads `spreadsheet_editor.js` | Click item → side **properties panel**; in-memory state serialised to one hidden JSON field on every change; server never trusts client evaluation. |
| qtype_imagecategories / imageselect `ai_image.js` | AI drafting with core AI subsystem or local_ai_manager, AI policy acceptance first. |
| local_imageeditor | Crop/edit an optional **background image** under the board. |
| qtype_ddimageortext | "Infinite" tray item → endless source of new points for a pointset. |

Layout: toolbar (Select, Point, Point set, Line, Segment, Ray, Fixed point), mode toggle
(Start | Answer), board, element list, properties panel, rules list, "Advanced: edit JSON".

Steps:

| Step | Content |
|------|---------|
| **E1** | Toolbar with choose-then-click (and Enter on the focused board places at centre); drag to move; Start / Answer modes (other mode shown as ghost); properties panel (id, label, start in tray, coordinates, min/max, style); element list; rename updates rule configs; JSON kept in sync both ways. Client only, numeric values; elements using expressions are kept intact and listed but not drawn. |
| **E2** ✅ | "Suggest marking rules" from the answers (point on a drawn curve → any point on curve, else exact position; line → slope/intercept or x = a; set → unordered, plus count and all-on-curve as options). Rules already in the form are marked "already added". Ticked ones fill blank rule rows and weights are shared evenly. Instead of sliders: a live total under Marking rules (red unless 100%) and a "Share weights evenly" button. Uses `amd/src/expression.js`, a JS mirror of the PHP evaluator (27-case parity check), which also draws curves in x alone in the editor. |
| **E3** ✅ | `qtype_graph_preview` web service (contextid + raw form values, like brickbuild `get_preview`) built on a shared `local\definition` that form validation now uses too, so both report the same problems, keyed by form field. Uses the saved variants while their definition is unchanged, otherwise seeded (repeatable) ones. Editor: values and curves that use variables drawn for the variant shown (locked, not draggable), variant switcher with the variables listed, problems box above the board, and a Try it mode with live ✓/✗ per rule and the score. |
| **E4** ✅ | Templates menu (plot a line, draw a line, mark the roots, find the vertex, line of best fit, random line with variables; each checked by the server rules), with a confirm dialog before replacing work. Undo/redo (buttons, Ctrl+Z / Ctrl+Y / Ctrl+Shift+Z outside text boxes) over elements, rule rows and variables, 50 steps. A point with one coordinate given by a variable is drawn for the variant and drags along the other axis only, with a dashed guide; the variable stays in the JSON. Coordinate boxes suggest the question's variable names. |
| **E5** ✅ (AI drafting) | "Draft with AI": the teacher's description goes to the core AI subsystem (generate text) or local_ai_manager (purpose questiongeneration), chosen in the settings like local_imageeditor. The reply (JSON only) is normalised and checked with local\definition; problems are sent back once for a fix. The draft fills board settings, elements, rules (weights, feedback), variables and the question text (or offers it), as one undo step. AI policy asked for first with core AI. Background image (local_imageeditor) moved to later. |

## 8. PHP classes / files

```
version.php, lib.php (qtype_graph_pluginfile)
questiontype.php      save/load options, elements, rules; import/export XML; move files
question.php          qtype_graph_question extends question_graded_automatically_with_countback
renderer.php          formulation_and_controls, specific_feedback, correct_response (overlay)
edit_graph_form.php   board settings, repeat-groups for elements and rules, live preview
classes/board/*.php           board types
classes/local/element/*.php   element schema + normalise + summarise
classes/local/rule/*.php      rule evaluators (pure, unit-testable)
classes/local/evaluator.php   calc_formula wrapper, sampling
classes/privacy/provider.php  null_provider
classes/output/*.php          renderables
backup/moodle2/*              backup/restore of 3 tables
db/install.xml, db/upgrade.php
lang/en/qtype_graph.php
pix/icon.svg, styles.css
tests/helper.php (test_question_maker templates), tests/*_test.php, tests/behat/*.feature
```

## 9. Question behaviours

- deferredfeedback, immediatefeedback, interactive (multiple tries, hints
  clear wrong → reset failed elements, show num correct), adaptive.
- `compute_final_grade` for countback.
- `get_num_parts_right` = passed rules / total.
- `clear_wrong_from_response` resets elements referenced only by failed rules.
- Review: student elements in place + ghost overlay of a correct configuration
  (teacher-supplied "model answer" state) + per-rule tick/cross feedback.

## 10. Phases

**Phase 1 — MVP (cartesian + points + variants + app)**
- Scaffold, DB (options, elements, rules, variants), save/load.
- Engine + renderer interface; SVG renderer.
- Cartesian board, fixed function curves (server-sampled), fixed points.
- Interactive `point` (free/snap), `pointset` (fixed or variable count), `line`, `segment`.
- Rules: `point_at`, `point_on_function`, `points_unordered`, `points_all_on`,
  `point_count`, `line_matches`, `expression`.
- Random variants (variables, condition, N datasets, preview selector).
- Keyboard + coordinate-table fallback.
- Edit form with live preview.
- Mobile app handler (SVG renderer).
- PHPUnit: rules, variants generation, question grading, walkthrough (deferred +
  interactive), backup/restore.
- Behat: create, preview, answer via keyboard/table, variants; one `@app` scenario.

**Phase 2 — more boards and controls**
- Number line + interval; bar chart; scatter + best-fit line.
- `slider` (JS evaluator), `token` tray, `numeric` input, `curve` families.
- Rules for each. Moodle XML import/export.
- JSXGraph renderer (optional, lazy-loaded) at parity with SVG.

**Phase 3 — depth**
- Constraint types: point-on-curve (glider), region.
- Polar/vector boards; JSXGraph-only geometry extras.
- Report/stat friendly `classify_response` per rule.

## 11. Risks / decisions

- **Expression safety** — only `calc_formula`; teacher input validated in form;
  never pass teacher expressions to JS `eval`/`Function`.
- **Float tolerance** — snapping makes exact answers common; still always compare
  with tol, default = half grid step.
- **Many valid answers** — rule model handles; model answer only for display.
- **Edit form complexity** — repeat groups get heavy; consider JSON "advanced" textarea
  plus visual editor that writes it.
- **Mobile drag/scroll conflict** — `touch-action: none` on SVG; page scroll by tray area.
- **Two renderers** — parity drift; shared engine + one Behat suite run against both.
- **Mobile app** — app API changes between app versions; pin min app version, keep
  handler thin.
- **Variants + edits** — regenerating datasets on edit changes variants; only regenerate
  when variables change, warn teacher.
- **Quiz statistics** — responses are multi-part; `classify_response` per rule keeps
  response analysis meaningful.

## 12. Decisions

1. Random variants — Phase 1.
2. Mobile app — required at launch (Phase 1).
3. Custom SVG default; JSXGraph optional renderer (Phase 2).
4. Number line — Phase 2.
5. Variable point count — optional per element (`pointset` min/max).

## 13. Phase 1 status (scaffold, 2026-12-19)

Done: DB + save/load, elements (point, pointset, line, function, fixedpoint), all
Phase 1 rules, variants (generate on save, stable across unrelated edits), safe
evaluator, question class (countback, clear wrong, classify), renderer + coordinate
table fallback, SVG renderer with drag/keyboard/tray/add-remove, JSON edit form with
validation (model answer must score 100% in every variant) and static preview,
backup/restore, privacy, admin renderer setting, PHPUnit (67 tests), CI workflow.

E1–E5 editor built and checked in a browser with tools/e1check.js (18 checks), e2check.js (17), e3check.js (15), e4check.js (17) and e5check.js (12, one real AI request), Playwright, run after ./login.sh.

Not done: background image for the editor (was part of E5); preview of curves/variables in form (needs web
service); Moodle App board (handler shows coordinate table only; bundle step TODO);
Behat not yet run; XML import/export (Phase 2).
