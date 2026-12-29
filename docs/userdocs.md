# Graph question type – user guide

The graph question type (`qtype_graph`) lets you set problems that students
answer **on a graph**: they drag points, point sets and lines onto a board.
Their answer is marked by **rules** you choose, such as "this point lies on
y = 2x − 3" or "this line has slope 2". Any answer that meets the rules scores,
not just one position you had in mind. Questions can have **random variants**,
so each student can get different numbers.

> Status: alpha (version 0.1). Three boards are available: the cartesian
> (x, y) board, the number line and the bar chart. Statistics boards and more
> are planned; see [PLAN.md](../PLAN.md).

## Contents

- [What students see](#what-students-see)
- [Creating a question](#creating-a-question)
  - [Board settings](#board-settings)
  - [Number lines](#number-lines)
  - [Bar charts](#bar-charts)
  - [The board editor](#the-board-editor)
  - [Marking rules](#marking-rules)
  - [Variables and variants](#variables-and-variants)
  - [Feedback and multiple tries](#feedback-and-multiple-tries)
- [Worked examples](#worked-examples)
- [Sample questions](#sample-questions)
- [Reference](#reference)
  - [Elements](#elements)
  - [Rules](#rules)
  - [Expressions](#expressions)
- [How marking works](#how-marking-works)
- [Site administration](#site-administration)
- [Current limits](#current-limits)
- [Troubleshooting](#troubleshooting)

## What students see

![A graph question as students first see it](images/student-start.png)

- **A board** with axes and an optional grid, any curves or points you drew,
  and the things they must move.
- **Points** either start somewhere on the board or wait in the **tray**
  below it. Students drag them into place, and points snap to the grid if you
  turned snapping on.
- **Lines, segments and rays** are moved by dragging their two handles.
- **Point sets** can let students add and remove points with the
  "Add point" and "Remove point" buttons.

### Answering without a mouse

Every question works with the keyboard and with screen readers:

| Key | Action |
|-----|--------|
| Tab | Move between points and handles |
| Arrow keys | Move the focused point one grid step |
| Shift + arrow | Move five grid steps |
| Enter / Space | Place a point from the tray at the centre of the board |
| Delete / Backspace | Remove a point from a set (when the set allows it) |

Each move is read out, for example "A at x 2, y 1".

Under the board, **"Enter coordinates as numbers"** opens a table of x and y
boxes.

![The same question answered, with the coordinate table open](images/student-answer.png)

The table's boxes are the real answer: typing in them moves the points, and
dragging fills them in. So students can always answer by typing, and the
question still works without JavaScript and in the Moodle App (where only the
table is shown for now).

### Submitting

A student must place every point (and set the number of points in a set)
before the answer counts as complete. Otherwise they see "Please place every
point before submitting."

## Creating a question

Add a question to the question bank as usual and choose **Graph**. Alongside
the usual name, question text and general feedback, the form has these
sections.

### Board settings

| Setting | Meaning |
|---------|---------|
| Board type | **Cartesian (x, y)**, **Number line** (see [Number lines](#number-lines)) or **Bar chart** (see [Bar charts](#bar-charts)). |
| x/y minimum, maximum | The range shown. |
| x/y grid step | Spacing of grid lines and axis numbers. |
| Snap step | Points snap to multiples of this. 0 turns snapping off. Also sets the default marking tolerance (half the snap step). |
| x/y-axis label | Labels on the axes. |
| Show grid | Draw grid lines. |
| Renderer | How the board is drawn. SVG is the only one so far; JSXGraph is planned and falls back to SVG for now. |

### Number lines

Choose **Number line** as the board type for values and inequalities in one
dimension. Only the x settings are used (x minimum, x maximum, x grid step,
snap step and x-axis label); the line is drawn with arrows at both ends and a
number at every grid step.

![A number line question showing −2 < x ≤ 3, answered with the coordinate table](images/numberline-student.png)

On a number line students can be given:

- **points** to place at a value, and **point sets** (e.g. "mark all whole
  numbers between −2 and 1");
- **intervals**, for inequalities. An interval has two ends. Students drag
  each end into place and **click it** (or press **Enter**) to change it:
  **included** ● → **not included** ○ → **goes on forever** (an arrow to that
  side of the line) → included again. So x > 1 is an open end at 1 and an
  end that goes on forever to the right;
- **fixed points** for reference.

Lines and curves can't be used on a number line. Under the line, the
coordinate table has a **Value** box for each point or end, and an **End**
list for interval ends, so everything can be answered by typing.

Marking rules for number lines:

| Rule | Met when |
|------|----------|
| Point at value | a point is at the value (within the tolerance) |
| Points at values (any order) | a point set has exactly these values |
| Interval matches | both ends are at the right values and of the right type |

In the editor the toolbar shows the number line tools (Point, Point set,
**Interval**, Fixed point). The Interval tool takes two clicks, one for each
end; click an end on the board to change its type, in Start or Answer mode.
**Suggest marking rules** offers "I is the interval (−2, 3]" and similar. The
templates **Mark a number** and **Show an inequality** set up number line
questions in one step.

![An interval in the editor's Answer mode, with its suggested rule](images/numberline-editor.png)

### Bar charts

Choose **Bar chart** as the board type for frequencies and other counts by
category. The editor makes one set of bars straight away, with four
categories A–D to rename. A bar chart has exactly this one bars element and
nothing else.

![A bar chart question: Cat is given, students set Dog and Fish](images/barchart-student.png)

- **Categories** are set in the bars' properties, one per line, left to
  right. Adding or removing a category keeps the other bars' heights.
- The **y** settings (minimum, maximum, grid step), the **snap step** and the
  axis labels apply to the bar heights. The x settings are not used.
- Students **drag the top of each bar**, or Tab to it and use the up and
  down arrows. The height is shown above every bar.
- **Fixed bars** are given to students: tick them under the bars'
  properties and set their height in Start mode. Students cannot move them,
  and in the coordinate table their height is shown as text. "Complete the
  bar chart" questions use this.
- **Bars touch (histogram)** draws the bars without gaps.
- Under the chart the coordinate table has a **Value** box for each bar
  students can move, so the question can be answered by typing.

Marking rule for bar charts:

| Rule | Met when |
|------|----------|
| Bars have heights | each bar it lists is at its height (within the tolerance). Bars left as `null` are not checked, so one rule per bar gives credit bar by bar. |

In Answer mode drag the bars to the right heights, then **Suggest marking
rules** offers one rule per bar (recommended, so partly right charts get
partial marks) or one rule for all of them. In interactive mode **Try
again** clears only the wrong bars. Expression rules can use `b_y0`,
`b_y1`, … and `b_total`, e.g. `b_total == 30`. The templates **Draw a bar
chart** and **Complete a bar chart** set up bar chart questions in one step.

![The bars in the editor's Answer mode, with suggested rules](images/barchart-editor.png)

### The board editor

The **Board editor** lets you build the question by doing on the board what
students will do.

![The board editor in Answer mode](images/editor-overview.png)

#### Draft with AI

If your site has AI set up, **Draft with AI** above the toolbar turns a
description in your own words into a draft question. For example:

> Students drag a line to show y = mx + 2, where the gradient m is different
> for each student.

Press **Draft with AI**. After a few seconds the board, the marking rules
(with weights and feedback), any variables and the board ranges are filled
in. If the question text is empty it is filled in too; otherwise the
suggested text is shown with a **Use this question text** button.

![A draft from the description above: a line, a variable m and two rules](images/editor-ai.png)

Before it is shown to you, the draft goes through the same checks as saving.
If they find problems, the AI is asked once to fix them; anything still wrong
is listed in the problems box above the board.

**Always check the draft**, with **Try it** and in Answer mode: the AI can get
the maths wrong in a way the checks can't see (for example a rule and a model
answer that are both wrong). One **undo** takes the whole draft back, and
nothing is saved until you save the question.

Only your description is sent to the AI system; nothing about students or
other questions. If the site uses Moodle's AI subsystem you are asked to
accept its AI policy the first time.

#### Start from a template

The quickest way to start is **Start from a template**. Each template sets up
the elements, marking rules and (where used) variables for a common task.
You then change it to suit your question:

| Template | Students… |
|----------|-----------|
| Mark a number | put a point on a number line at a value |
| Show an inequality | show −2 < x ≤ 3 on a number line |
| Draw a bar chart | set four bars from a table of data |
| Complete a bar chart | two bars given, students add the rest |
| Plot a line | place two points anywhere on y = 2x − 3 |
| Draw a line | drag a line onto y = 2x + 1 |
| Mark the roots | mark where y = x² − 4 crosses the x-axis |
| Find the vertex | mark the turning point of y = (x − 1)² + 2 |
| Line of best fit | draw a line of best fit through a scatter of points |
| Random line | plot y = mx + c, with m and c different for each student |

If the board already has something on it, you are asked before it is
replaced. You can undo a template.

![Confirming a template](images/editor-template-confirm.png)

#### Undo and redo

The undo and redo buttons at the left of the toolbar (or **Ctrl+Z**, and
**Ctrl+Y** or **Ctrl+Shift+Z**) step back and forward through changes to the
board, the marking rules and the variables, up to 50 steps. Inside a text box,
Ctrl+Z undoes typing in that box as usual.

#### Tools

Choose a tool, then **click the board** to place it. The tool stays chosen so
you can place several; press **Escape** to go back to **Select**.

| Tool | Places |
|------|--------|
| Select | Nothing: drag things to move them, choose things to edit them. With a point set selected, a click adds a point to it. |
| Point | A point students move. |
| Point set | A set of points. Each click adds one more to the same set. |
| Line / Segment / Ray | Two clicks: one for each handle. (Cartesian board.) |
| Interval | Two clicks: one for each end. Click an end to change it. (Number line.) |
| Fixed point | A point students cannot move, for reference. |

With the keyboard: Tab to the board and press **Enter** to place the chosen
tool at the centre, then use the arrow keys.

#### Modes

| Mode | What dragging sets |
|------|--------------------|
| **Start** | Where things are when the question starts. A point with no start position starts in the tray. |
| **Answer** | The **model answer**: a correct answer, shown to students in review and used to suggest rules. |
| **Try it** | Nothing is changed: you answer as a student would, and each rule shows ✓ or ✗ with the score. Press **Start again** to clear your answer. |

The other mode's positions show as faint dashed circles, so you can see start
and answer together.

![Try it: both roots marked, the rule is met](images/editor-tryit.png)

#### Element list and properties

The list on the right shows every element, including curves. Choose one to
edit its:

- **Id**: a short lower-case name (`a`, `s`, `l2`…) used in rules and
  expressions. If you rename an element, rules that refer to it are updated.
- **Label**: what students see.
- Points: **Starts in the tray**, and **Start** and **Answer** coordinates.
  You can type numbers or expressions such as `a` or `2*b`; the boxes
  suggest the question's variable names as you type.
- Point sets: **Fewest points** and **Most points**. If they differ, students
  can add and remove points.
- Lines: **Style**: line, segment or ray.
- Fixed points: **Position**.
- Curves: the expression after **y =**.
- **Look**: how the element is drawn (see below).
- **Delete element**.

#### How points look

Points, point sets, line handles and fixed points can each have their own
**shape**, **colour** and **size**, set under **Look** in the properties
panel. Curves can have a colour.

| Setting | Choices | Default |
|---------|---------|---------|
| Shape | circle, square, triangle, diamond, star, cross | circle |
| Colour | red, blue, green, purple, orange, black | red for things students move, black for fixed points, blue for curves |
| Size | small, medium, large | medium for things students move, small for fixed points |

![The six shapes in each colour and size, with a coloured curve and line](images/marker-looks.png)

Use them to tell elements apart, for example a blue square A and an orange
triangle B, or to make fixed data points look different from points students
move. Shape as well as colour helps students who can't tell some colours
apart, so when two elements need telling apart, give them different shapes,
not just different colours. Students see the same look on the board, in the
tray, and in the review's model answer.

#### Curves

Add curves (`y = f(x)`) on the **Advanced: edit JSON** panel (see
[Elements](#elements)), for example `{"kind": "function", "id": "f", "expr": "x^2 - 4"}`.
They appear on the board straight away.

#### Variables in the editor

Positions and curves that use variables are worked out for the variant shown.
Use the **← Variant 1 of 10 →** arrows to step through variants; the values of
the variables are shown next to them.

- If **one** coordinate of a point uses a variable, e.g. answer `[0, c]`, the
  point is drawn for the variant and can still be dragged along the other
  axis. A dashed purple guide shows the line it moves on, and the variable is
  kept as typed.
- If **both** coordinates use variables, or a line or point set does, it is
  drawn with a dashed purple outline and can't be dragged; change it in the
  properties panel.

![The Random line template: A's y and B's y follow c and m + c](images/editor-variants.png)

#### Problems

If something is wrong (a rule refers to a missing element, weights don't add
up to 100%, the model answer doesn't score full marks…), it is listed in a
yellow box above the board as you work, using the same checks as saving.

![A problem found while editing](images/editor-problems.png)

#### Advanced: edit JSON

Everything on the board is stored as JSON, which you can open and edit
directly under **Advanced: edit JSON**. Changes in either place show in the
other at once.

### Marking rules

Each rule checks one thing about the answer and has:

- a **type** (see [Rules](#rules)),
- **settings** as JSON, for example `{"element": "a", "expr": "2*x - 3"}`,
- a **weight**: weights of all rules must add up to 100%,
- **feedback if not met**, shown to the student when the rule fails.

The grade is the total weight of the rules that are met.

#### Suggest marking rules

Set the model answer in **Answer** mode, then press **Suggest marking rules**.
The editor works out rules from the answer:

| Answer | Suggested |
|--------|-----------|
| A point on a curve you drew | "A lies on y = … (any point on the curve scores)", ticked; "A is at (x, y)" offered |
| A point on no curve | "A is at (x, y)", ticked |
| A line | "has slope m and y-intercept c", or "is the vertical line x = a" |
| A point set | "has exactly these points, in any order", ticked; "has N points" and "every point lies on y = …" offered |

![Suggestions for a point set on the roots of a curve](images/editor-suggestions.png)

Rules you already have are shown as "already added". Tick the ones you want
and press **Add ticked rules**: they fill blank rule rows and the weights are
shared evenly. If there are not enough blank rows, press
"Blanks for 2 more rules" and add the rest.

Suggestions use answers that are plain numbers. Answers that use variables
are skipped for now: write those rules yourself, using the variables (see
[Example 3](#example-3-a-point-that-changes-with-each-variant)).

#### Weights

At the top of **Marking rules** a line shows the total weight. It is green at
100% and red otherwise. **Share weights evenly** gives every rule in use the
same weight.

![The total weight and a rule row](images/editor-rules.png)

### Variables and variants

Under **Variables**, give one variable per line:

| Line | Meaning |
|------|---------|
| `a = {1, 2, 5}` | One of these values |
| `b = [1, 10]` | A whole number from 1 to 10 |
| `c = [0, 2, 0.5]` | From 0 to 2 in steps of 0.5 |
| `d = a*b + c` | Worked out from earlier variables |
| `# note` | A comment |

- **Names** are lower-case letters and digits, starting with a letter.
  `x`, `y`, `e` and `pi` are reserved.
- **Condition** (optional): only sets of values that make it true are used,
  for example `a != b` or `a > 0 && b < 0`.
- **Number of variants**: how many sets of values to make, from 1 to 100.

When you save, that many different sets are chosen at random and stored. Each
attempt uses one of them, and quiz statistics can be broken down by variant.
The stored sets only change when you change the variables, condition or
number of variants, so other edits keep the same variants.

Use variables:

- in the question text and feedback as `{a}`, e.g. "Plot the point ({a}, 2)";
- in curves, positions, rule settings and tolerances as plain `a`,
  e.g. `"expr": "a*x + b"`.

When you save, every variant is checked. If the model answer is complete it
must score 100% in every variant.

### Feedback and multiple tries

- **Feedback if not met** on each rule is shown for the rules the student
  missed.
- **Combined feedback** (correct, partially correct, incorrect) works as in
  other question types, with an option to show the number of rules met.
- **Multiple tries** (interactive behaviour): each hint can **clear wrong
  parts**. Points and lines used only by rules that were not met go back to
  the start (or the tray), and the ones that were right stay. Hints can also
  show how many rules were met.
- **Review**: the student's answer is shown with the model answer as green
  dashed outlines, and "A correct answer is: …".

![Review of a wrong answer: rule feedback, general feedback and the model answer](images/student-review.png)

## Worked examples

### Example 1: plot a straight line through two points

Question text: *Plot two points on the line y = 2x − 3.*

Shortcut: choose the **Plot a line** template, which sets all of this up.

1. Choose **Point** and click twice to add points A and B.
2. Leave them in the tray: tick **Starts in the tray** for each.
3. In **Answer** mode, drag A to (0, −3) and B to (2, 1).
4. Add two rules. Rules can use any expression, so the line does not need
   to be drawn on the board:

   | Rule | Settings | Weight |
   |------|----------|--------|
   | Point on curve | `{"element": "a", "expr": "2*x - 3"}` | 50% |
   | Point on curve | `{"element": "b", "expr": "2*x - 3"}` | 50% |

   Any two points on the line now score.

   If you want students to also draw the line, add a **Line** element and a
   "Line has equation" rule with `{"element": "l", "slope": 2, "intercept": -3}`.
5. Use **Try it** to check.

### Example 2: mark the roots of a curve

Question text: *Mark every point where the curve crosses the x-axis.*

Shortcut: the **Mark the roots** template.

1. Add the curve in the JSON: `{"kind": "function", "id": "f", "expr": "x^2 - 4"}`.
2. Choose **Point set** and click (−2, 0) and (2, 0) in **Answer** mode.
3. Select the set and set **Fewest points** 0, **Most points** 4, so students
   decide how many points there are. Points placed in Answer mode are only
   the answer, so students start with none.
4. Press **Suggest marking rules**. "R has exactly the points (−2, 0), (2, 0),
   in any order" is ticked. Add it.

Students who mark only one root, or add a third point, do not score. To give
partial credit, also add "R has 2 points" and adjust the weights.

### Example 3: a point that changes with each variant

Question text: *Plot the point ({a}, 2).*

1. Variables: `a = [1, 5]`. Number of variants: 5.
2. Add a **Point** P, starting in the tray.
3. Select P and type `a` as the Answer x and `2` as the Answer y. In Answer
   mode P is drawn at x = a for the variant shown, on a dashed vertical guide.
4. Add the rule **Point at position** with `{"element": "p", "x": "a", "y": 2}`.
5. Step through variants with the arrows to check, and use **Try it**.

## Sample questions

Five sample questions show the range of the question type. They run as an
interactive quiz (multiple tries, with hints that clear wrong parts):

| Question | Shows |
|----------|-------|
| Plot a straight line | Two points anywhere on y = 2x − 3, plus an expression rule that they differ. Partial credit per point. |
| Roots of a quadratic | A point set where students decide how many points to add (0 to 4) on y = x² − x − 6. |
| Draw a line from its equation | Dragging a line to y = −½x + 2, with separate credit for the intercept and the gradient (expression rules using `l_c` and `l_m`). |
| Find the vertex (random) | Variables h and k: each student gets a different y = (x − h)² + k, with `{h}` and `{k}` in the text. |
| Line of best fit | Fixed data points and a line marked within a tolerance on gradient and intercept. |

Site administrators can create them, and a quiz using them, on a test site
with `php question/type/graph/tools/samples.php <courseid> <qbankid>`, giving
the course and the id of a question bank in it.

![Find the vertex, one variant](images/sample-vertex.png)

## Reference

### Elements

Elements are stored as a JSON list. Each has a `kind` and an `id`. Numbers can
be expressions using the question variables.

| Kind | Settings | Students… |
|------|----------|-----------|
| `point` | `label`; `start` [x, y] (leave out to start in the tray); `answer` [x, y] | drag it |
| `pointset` | `label`; `min`, `max` (number of points, max 50); `start`, `answer` lists of [x, y] | drag, add and remove points |
| `line` | `label`; `style` `line`, `segment` or `ray`; `start`, `answer` [[x0, y0], [x1, y1]] | drag both handles |
| `function` | `expr` (in x); `domain` [xmin, xmax] (optional) | see a fixed curve |
| `fixedpoint` | `label`; `at` [x, y] | see a fixed point |
| `interval` | number line only. `label`; `start`, `answer` [[x0, end], [x1, end]] with end `closed`, `open` or `inf` | drag both ends, click to change them |

On a number line, points are `[x, 0]`, and `line` and `function` can't be used.

Points, point sets, lines and fixed points can also have `shape` (`circle`,
`square`, `triangle`, `diamond`, `star`, `cross`), `colour` (`red`, `blue`,
`green`, `purple`, `orange`, `black`) and `size` (`small`, `medium`,
`large`). Curves can have `colour`. Leave a setting out for the default.

Example:

```json
[
  {"kind": "function", "id": "f", "expr": "a*x + b"},
  {"kind": "point", "id": "p", "label": "P", "answer": [0, "b"]},
  {"kind": "pointset", "id": "s", "label": "R", "min": 0, "max": 4},
  {"kind": "line", "id": "l", "style": "segment", "start": [[0, 0], [1, 1]], "colour": "purple"},
  {"kind": "point", "id": "q", "label": "Q", "shape": "triangle", "colour": "blue", "size": "large"}
]
```

### Rules

Every rule can take `"tol"`, the tolerance, which defaults to half the snap
step (or 1% of the x range with snapping off).

| Type | Met when | Settings |
|------|----------|----------|
| Point at position (`point_at`) | the point is within tol of (x, y) | `{"element": "a", "x": 2, "y": 1}` |
| Point on curve (`point_on_function`) | \|y − f(x)\| ≤ tol | `{"element": "a", "expr": "2*x - 3"}` |
| Points match targets (`points_unordered`) | the set has exactly these points, in any order | `{"element": "s", "targets": [[-2, 0], [2, 0]]}` |
| All points on curve (`points_all_on`) | every point of the set (at least one) is on the curve | `{"element": "s", "expr": "x^2"}` |
| Number of points (`point_count`) | the set has between min and max points | `{"element": "s", "min": 2, "max": 3}` |
| Line has equation (`line_matches`) | slope and y-intercept within tol, or vertical at x | `{"element": "l", "slope": 2, "intercept": -3}` or `{"element": "l", "x": 4}` |
| Expression is true (`expression`) | the expression is not 0 | `{"expr": "abs(a_y - 2*a_x + 3) < 0.1"}` |
| Point at value (`value_at`) | number line: the point is within tol of the value | `{"element": "a", "value": 2.5}` |
| Points at values (`values_unordered`) | number line: the set has exactly these values, any order | `{"element": "s", "values": [-2, 3]}` |
| Interval matches (`interval_matches`) | number line: ends at `from` and `to` (`null` = goes on forever) with the right types | `{"element": "i", "from": -2, "from_closed": false, "to": 3, "to_closed": true}`; x > 1 is `{"element": "i", "from": 1, "from_closed": false, "to": null}` |

In **expression** rules, elements give these variables:

| Element | Variables |
|---------|-----------|
| point `a` | `a_x`, `a_y` |
| point set `s` | `s_n` (number of points), `s_x0`, `s_y0`, `s_x1`, … |
| line `l` | `l_x0`, `l_y0`, `l_x1`, `l_y1`, `l_m` (slope), `l_c` (y-intercept) |
| interval `i` | `i_lo`, `i_hi` (finite ends only), `i_loc`, `i_hic` (1 if that end is included) |

An expression rule fails if it uses an element the student has not placed.
For "clear wrong parts", the elements it uses are worked out from these names.
You can also list them: `"elements": ["a", "b"]`.

### Expressions

Used in curves, positions, rule settings, variables and conditions.

| | |
|---|---|
| Numbers | `2`, `-1.5`, `.5`, `1e3` |
| Arithmetic | `+ - * / %` and `^` (power, e.g. `x^2`) |
| Comparisons | `< <= > >= == !=` (give 1 or 0) |
| Logic | `&&` (and), `||` (or), `!` (not) |
| Constants | `pi`, `e` |
| Functions | `sin cos tan asin acos atan atan2 sinh cosh tanh sqrt abs ln log log10 exp floor ceil round sign min max pow if` |

- **Order** (lowest first): `||`, `&&`, comparisons, `+ -`, `* / %`, unary
  minus and `!`, then `^`. So `a + b > c` means `(a + b) > c`, and `-x^2`
  means `-(x^2)`.
- Write multiplication out: `2*x`, not `2x`.
- `log` is the natural log, like `ln`. Use `log10` for base 10.
- `if(condition, a, b)` gives `a` if the condition is not 0, else `b`.
- Angles are in radians.
- Where a curve is undefined (e.g. `1/x` at 0, `sqrt(x)` for x < 0) it is not
  drawn, and a point there does not meet the rule.

Expressions are worked out by the plugin itself, never run as code.

## How marking works

- **Grade** = total weight of the rules met, between 0 and 100%.
- **Multiple tries** (interactive mode): each rule earns its weight, reduced
  by the penalty for each try before the one where it was first met. So a
  student who gets point A right first time and point B on the second try
  keeps full credit for A.
- **Response analysis** in quiz statistics lists each rule as met or not met.
- **Partial answers**: an answer with at least one placed point is marked;
  unplaced points fail the rules that use them.

## Site administration

*Site administration → Plugins → Question types → Graph*:

| Setting | Meaning |
|---------|---------|
| Default renderer | Used by questions that don't choose one. SVG for now. |
| Draft questions with AI | Show **Draft with AI** in the editor. On by default; it only appears when AI is available. |
| AI system for drafting | The core AI subsystem (the providers under *Site administration → AI → AI providers*, which need **Generate text** enabled), or the AI manager plugin (`local_ai_manager`, purpose "question generation") if installed. |

For the core AI subsystem, **Draft with AI** also needs AI tools turned on in
the course. Each draft uses one request to the AI provider, or two when the
first draft had problems.

Privacy: the plugin stores no personal data of its own; answers are stored by
the question engine like any other question type. Descriptions sent to draft
questions are logged by the AI system that handles them, as for other AI
features.

Backup and restore copy everything, including the stored variants.

## Current limits

- Two boards: cartesian and number line. Bar charts, statistics boards,
  polar boards, sliders and labels to drag are planned.
- No Moodle XML import or export yet.
- In the Moodle App students answer with the coordinate table only; the
  drawn board is not shown there yet.
- Rule suggestions use plain-number answers only.
- Undo does not cover the rule feedback editors or the board settings.
- The JSXGraph renderer is not available yet.
- AI drafts are only as good as the site's AI model; small models make more
  mistakes.

## Troubleshooting

| Message | What to do |
|---------|------------|
| Rule weights must add up to 100% | Press **Share weights evenly**, or adjust the weights. |
| The model answer scores …%. It must score 100% | The answer you set in Answer mode doesn't meet every rule. Use **Try it** with the model answer to see which rule fails, then fix the rule or the answer. |
| With variables {…}: … | Something can't be worked out for that variant, e.g. division by zero. Add a condition to rule those values out. |
| No set of variable values satisfies the condition | The condition is never true for your variables; loosen it or widen the ranges. |
| Rule …: must refer to an element id of a suitable kind | The rule's `element` doesn't match an element id, or is the wrong kind (e.g. a point set rule on a point). |
| Element id … must be a lower-case letter… | Ids are lower case, start with a letter, and have at most 16 letters and digits. |
| ….shape (or colour, size) must be one of: … | Use one of the listed values, or leave the setting out for the default. |
| … cannot be used on a … board | Lines and curves need the cartesian board; intervals need a number line. Change the board type or the element. |
| The JSON … is not valid | Fix the JSON under **Advanced: edit JSON**; the board editor resumes when it is valid. |
| Please place every point before submitting | Shown to students: every point and set must be placed. |
| Draft with AI is not shown | AI must be set up for the site (a provider with Generate text), allowed in the course, and "Draft questions with AI" on in the plugin settings. |
| The AI reply was not a question draft | The model replied with something other than the expected JSON. Try again; a clearer description helps. |
| Draft applied, but it still has problems | Fix what is listed above the board, or undo and describe the question more precisely. |
