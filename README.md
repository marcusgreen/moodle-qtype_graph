# Graph question type (qtype_graph)

Students answer by dragging points, lines and point sets on a graph. Answers are
marked by weighted **rules** (point at position, point on curve, line equation,
expression, …), so any arrangement that meets the rules scores. Questions can have
**random variants** generated from teacher-defined variables.

Status: **alpha (phase 1 scaffold)**. See [PLAN.md](PLAN.md) for the roadmap.

- [User guide](docs/userdocs.md): what the plugin does and how to write questions.
- [Developer guide](docs/devdocs.md): how it is built and how to extend it.

## Requirements

Moodle 5.2 or later.

## Authoring

Questions are built on a **board editor** in the edit form: choose a tool and
click to place points, point sets and lines, drag to set start positions and
the model answer, and check the result with **Try it**. It also has starting
templates, rule suggestions worked out from the answer, random variants drawn
per variant, undo/redo, and **Draft with AI** (from a description, when the
site has AI set up). Everything is stored as JSON that can also be edited
directly. See the [user guide](docs/userdocs.md).

Expressions use a built-in safe parser (`classes/local/evaluator.php`), never
`eval()`. Comparisons have the usual precedence: `a_x + a_y > 2 && a_x != 0`.

## Answering without dragging

Every question has an "Enter coordinates as numbers" table. Those inputs are the
real response fields, so the question works without JavaScript, with a keyboard,
and in the Moodle App. On the board: Tab to a point, arrow keys move one grid step
(Shift: five), Enter places a point from the tray, Delete removes a point from a
variable set.

## Development

```
npx grunt amd --root=public/question/type/graph   # build JS
vendor/bin/phpunit --testsuite qtype_graph_testsuite
```

`amd/src/engine.js` and `amd/src/renderer/svg.js` have no Moodle imports so they
can be bundled for the Moodle App (`mobile/`). That bundling step is still TODO.

## License

GNU GPL v3 or later.
