// Checks marker shapes, colours and sizes in the board editor and the student view (Try it).
// Needs tools/auth.json from ./login.sh in the plugin root. Usage:
//   NODE_PATH=/var/www/mdl52/node_modules node tools/lookcheck.js <categoryid> <cmid>
// Does not save. Writes tools/shots/look-editor.png and look-try.png.
const { chromium } = require('playwright');
const fs = require('fs');
const SITE = process.env.DEMO_SITE || process.env.MOODLE_SCRATCH_URL;
const [categoryid, cmid] = process.argv.slice(2);
const shots = __dirname + '/shots';
fs.mkdirSync(shots, { recursive: true });

const results = [];
const check = (name, ok, detail = '') => {
  results.push(`${ok ? 'PASS' : 'FAIL'} ${name}${detail ? ' – ' + detail : ''}`);
};

(async () => {
  const b = await chromium.launch();
  const c = await b.newContext({ storageState: __dirname + '/auth.json', viewport: { width: 1400, height: 1200 } });
  const p = await c.newPage();
  const errors = [];
  p.on('pageerror', (e) => errors.push(e.message));
  p.on('console', (m) => { if (m.type() === 'error') errors.push(m.text()); });
  await p.goto(`${SITE}/question/bank/editquestion/question.php?qtype=graph&category=${categoryid}&cmid=${cmid}`);
  await p.waitForSelector('[data-region="qtype_graph-editor"] svg.qtype_graph-svg', { timeout: 20000 });
  await p.waitForTimeout(800);

  const shapes = ['circle', 'square', 'triangle', 'diamond', 'star', 'cross'];
  const colours = ['red', 'blue', 'green', 'purple', 'orange', 'black'];
  const els = [{ kind: 'function', id: 'f', expr: 'x/2 + 6', colour: 'green' }];
  shapes.forEach((shape, i) => els.push({ kind: 'point', id: `p${i}`, label: shape, shape, colour: colours[i],
    size: ['small', 'medium', 'large'][i % 3], start: [-8 + i * 3, 2], answer: [-8 + i * 3, 2] }));
  shapes.forEach((shape, i) => els.push({ kind: 'fixedpoint', id: `q${i}`, shape, colour: colours[i], at: [-8 + i * 3, -4] }));
  els.push({ kind: 'line', id: 'l', label: 'L', colour: 'purple', shape: 'square', start: [[-8, -8], [6, -7]] });
  await p.$eval('details.qtype_graph-editor-json', (d) => { d.open = true; });
  await p.fill('textarea[name="elementsjson"]', JSON.stringify(els, null, 2));
  await p.waitForTimeout(800);

  const board = '[data-region="qtype_graph-editor"] [data-region="board"]';
  const tag = (key) => p.$eval(`${board} [data-key="${key}"] .qtype_graph-point`, (n) => n.tagName);
  check('circle drawn as circle', await tag('p0:0') === 'circle');
  check('square drawn as rect', await tag('p1:0') === 'rect');
  check('star drawn as path', await tag('p4:0') === 'path');
  check('cross has cross class', await p.$eval(`${board} [data-key="p5:0"] .qtype_graph-point`,
    (n) => n.classList.contains('qtype_graph-shape-cross')));
  const fill = (key) => p.$eval(`${board} [data-key="${key}"] .qtype_graph-point`, (n) => getComputedStyle(n).fill);
  check('colour applied', await fill('p1:0') === 'rgb(15, 108, 191)', await fill('p1:0'));
  const r = (key) => p.$eval(`${board} [data-key="${key}"] .qtype_graph-point`, (n) => n.getBBox().width);
  check('sizes differ', await r('p0:0') < await r('p3:0'), `${await r('p0:0')} < ${await r('p3:0')}`);
  check('curve coloured', await p.$eval(`${board} path.qtype_graph-curve`, (n) => getComputedStyle(n).stroke) === 'rgb(53, 122, 50)');
  check('line coloured', await p.$eval(`${board} line.qtype_graph-line`, (n) => getComputedStyle(n).stroke) === 'rgb(111, 66, 193)');
  await p.locator('[data-region="qtype_graph-editor"]').screenshot({ path: shots + '/look-editor.png' });

  // Change a shape, colour and size from the properties panel.
  await p.click('[data-region="list"] [data-select="p0"]');
  await p.waitForSelector('[data-region="properties"] [data-prop="shape"]');
  await p.selectOption('[data-region="properties"] [data-prop="shape"]', 'diamond');
  await p.selectOption('[data-region="properties"] [data-prop="colour"]', 'orange');
  await p.selectOption('[data-region="properties"] [data-prop="size"]', '');
  const p0 = JSON.parse(await p.inputValue('textarea[name="elementsjson"]')).find((e) => e.id === 'p0');
  check('panel writes look', p0.shape === 'diamond' && p0.colour === 'orange' && !('size' in p0), JSON.stringify(p0));
  await p.selectOption('[data-region="properties"] [data-prop="shape"]', '');
  const p0b = JSON.parse(await p.inputValue('textarea[name="elementsjson"]')).find((e) => e.id === 'p0');
  check('default shape left out', !('shape' in p0b), JSON.stringify(p0b));

  // Student view through Try it: shapes come from the server's export.
  await p.click('[data-mode="try"]');
  await p.waitForTimeout(1500);
  check('student view star', await tag('p4:0') === 'path');
  check('student view square', await tag('p1:0') === 'rect');
  // Fixed points are static in the student view (in Start mode the editor makes them draggable).
  check('fixed points shaped', await p.locator(`${board} rect.qtype_graph-fixedpoint`).count() === 1
    && await p.locator(`${board} .qtype_graph-fixedpoint.qtype_graph-shape-cross`).count() === 1);
  await p.locator('[data-region="qtype_graph-editor"]').screenshot({ path: shots + '/look-try.png' });

  check('no JS errors', errors.length === 0, errors.join(' | '));
  console.log(results.join('\n'));
  await b.close();
})().catch((e) => { console.log(results.join('\n')); console.error('ABORTED', e.message.split('\n')[0]); process.exit(1); });
