// Checks the number line board (step B1) in the editor and the student preview.
// Needs tools/auth.json from ./login.sh in the plugin root. Usage:
//   NODE_PATH=/var/www/mdl52/node_modules node tools/b1check.js <categoryid> <cmid>
// Saves a new question. Writes tools/shots/b1-editor.png and b1-student.png.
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
  const settle = (ms = 1200) => p.waitForTimeout(ms);
  const json = async () => JSON.parse(await p.inputValue('textarea[name="elementsjson"]'));
  const board = '[data-region="qtype_graph-editor"] [data-region="board"]';

  await p.goto(`${SITE}/question/bank/editquestion/question.php?qtype=graph&category=${categoryid}&cmid=${cmid}`);
  await p.waitForSelector(`${board} svg.qtype_graph-svg`, { timeout: 20000 });
  await settle(800);

  // Switch to a number line from -5 to 5.
  await p.selectOption('select[name="boardtype"]', 'numberline');
  await p.fill('input[name="xmin"]', '-5');
  await p.fill('input[name="xmax"]', '5');
  await settle();
  check('interval tool shown, line tool hidden', await p.isVisible('[data-tool="interval"]') && !(await p.isVisible('[data-tool="line"]')));
  check('number line drawn', await p.locator(`${board} .qtype_graph-arrow`).count() === 2);
  const height = await p.$eval(`${board} svg`, (n) => n.viewBox.baseVal.height);
  check('short board', height < 200, `viewBox height ${height}`);

  // Interval tool: two clicks on the line.
  const toScreen = (x) => p.$eval(`${board} svg`, (svg, x) => {
    const f = svg.closest('form').elements;
    const xmin = +f.xmin.value, xmax = +f.xmax.value;
    const pt = svg.createSVGPoint();
    pt.x = 30 + (x - xmin) * 500 / (xmax - xmin);
    pt.y = 30 + 40;
    const s = pt.matrixTransform(svg.getScreenCTM());
    return [s.x, s.y];
  }, x);
  await p.$eval(board, (n) => n.scrollIntoView({ block: 'center', behavior: 'instant' }));
  await settle(300);
  await p.click('[data-tool="interval"]');
  for (const x of [-2, 3]) {
    const [sx, sy] = await toScreen(x);
    await p.mouse.click(sx, sy);
  }
  await p.keyboard.press('Escape');
  let els = await json();
  check('interval placed', JSON.stringify(els[0]) === '{"kind":"interval","id":"i","label":"I","start":[[-2,"closed"],[3,"closed"]]}',
    JSON.stringify(els[0]));

  // Answer mode: the answer starts in the tray. Place it with the keyboard, then change the left end.
  await p.click('[data-mode="answer"]');
  await settle();
  await p.focus(`${board} [data-key="i:0"]`);
  await p.keyboard.press('Enter');
  await settle(300);
  await p.focus(`${board} [data-key="i:0"]`);
  await p.keyboard.press('ArrowLeft');
  await p.keyboard.press('ArrowLeft');
  await p.focus(`${board} [data-key="i:1"]`);
  await p.keyboard.press('ArrowRight');
  await p.keyboard.press('ArrowRight');
  // A click (no drag) on an end changes it: closed -> open.
  const handle = await p.locator(`${board} [data-key="i:0"]`).boundingBox();
  await p.mouse.click(handle.x + handle.width / 2, handle.y + handle.height / 2);
  await settle(300);
  els = await json();
  check('answer set with keyboard and click', JSON.stringify(els[0].answer) === '[[-2,"open"],[3,"closed"]]',
    JSON.stringify(els[0].answer));
  check('open end drawn hollow', await p.locator(`${board} [data-key="i:0"] .qtype_graph-open`).count() === 1);

  // Suggestions for intervals.
  await p.click('[data-action="suggest"]');
  await p.waitForSelector('[data-region="suggestions"] .qtype_graph-suggestions');
  const sugg = await p.textContent('[data-region="suggestions"]');
  check('interval suggestion', /I is the interval \(-2, 3\]/.test(sugg), sugg.replace(/\s+/g, ' ').slice(0, 120));
  await p.click('[data-action="addsuggested"]');
  await settle();
  await p.locator('[data-region="qtype_graph-editor"]').screenshot({ path: shots + '/b1-editor.png' });

  // Try it: the start interval is [-2, 3]; changing the left end to open makes it right.
  await p.click('[data-mode="try"]');
  await settle(1500);
  await p.focus(`${board} [data-key="i:0"]`);
  await p.keyboard.press('Enter');
  await settle(1500);
  const out = await p.textContent('[data-region="tryresults"]');
  check('Try it marks the interval', /Score: 100%/.test(out), out.replace(/\s+/g, ' '));
  // Goes on forever: two more presses, closed -> ... -> inf on the right end.
  await p.focus(`${board} [data-key="i:1"]`);
  await p.keyboard.press('Enter');
  await p.keyboard.press('Enter');
  await settle(300);
  check('infinite end drawn as arrow', await p.locator(`${board} .qtype_graph-intervalarrow`).count() === 1);

  // Save, then preview as a student.
  await p.click('[data-mode="start"]');
  await p.fill('#id_name', 'Number line check');
  await p.evaluate(() => window.tinymce.get('id_questiontext').setContent('<p>Show −2 &lt; x ≤ 3.</p>'));
  await Promise.all([p.waitForNavigation(), p.click('#id_updatebutton')]);
  await p.waitForSelector(`${board} svg.qtype_graph-svg`, { timeout: 20000 });
  const formerrors = await p.$$eval('.invalid-feedback, .error', (n) => n.map((x) => x.textContent.trim()).filter((t) => t));
  check('saved without errors', formerrors.length === 0, formerrors.join(' | '));
  check('board type kept', await p.inputValue('select[name="boardtype"]') === 'numberline');
  const qid = new URL(p.url()).searchParams.get('id');

  await p.goto(`${SITE}/question/bank/previewquestion/preview.php?id=${qid}`);
  await p.waitForSelector('.que.graph svg.qtype_graph-svg');
  await settle(800);
  await p.click('.que.graph details summary');
  check('no y column', await p.locator('.que.graph [data-field="i_y0"]').count() === 0);
  await p.selectOption('.que.graph [data-field="i_e0"]', 'open');
  await p.selectOption('.que.graph [data-field="i_e1"]', 'closed');
  await p.fill('.que.graph [data-field="i_x0"]', '-2');
  await p.fill('.que.graph [data-field="i_x1"]', '3');
  await settle(500);
  check('typing draws the interval', await p.locator('.que.graph .qtype_graph-interval').count() === 1);
  await p.locator('.que.graph').screenshot({ path: shots + '/b1-student.png' });
  const submit = p.locator('.que.graph .im-controls [type="submit"], [name="finish"]').first();
  await Promise.all([p.waitForNavigation(), submit.click()]);
  await p.waitForSelector('.que.graph .outcome, .que.graph .state');
  const state = (await p.textContent('.que.graph .state')).trim();
  check('student answer marked right', /Correct/.test(state), state);

  check('no JS errors', errors.length === 0, errors.join(' | '));
  console.log(results.join('\n'));
  await b.close();
})().catch((e) => { console.log(results.join('\n')); console.error('ABORTED', e.message.split('\n')[0]); process.exit(1); });
