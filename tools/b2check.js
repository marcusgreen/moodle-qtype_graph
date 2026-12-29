// Checks the bar chart board (step B2) in the editor and the student preview.
// Needs tools/auth.json from ./login.sh in the plugin root. Usage:
//   NODE_PATH=/var/www/mdl52/node_modules node tools/b2check.js <categoryid> <cmid>
// Saves a new question. Writes tools/shots/b2-editor.png and b2-student.png.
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

  // Heights 0 to 10, then switch to a bar chart: it starts with four bars.
  await p.fill('input[name="ymin"]', '0');
  await p.fill('input[name="ymax"]', '10');
  await p.selectOption('select[name="boardtype"]', 'bar');
  await settle();
  let els = await json();
  check('bars made on switching', els.length === 1 && els[0].kind === 'bars' && els[0].categories.length === 4,
    JSON.stringify(els));
  check('x and y labels cleared', await p.inputValue('input[name="xlabel"]') === '' && await p.inputValue('input[name="ylabel"]') === '');
  check('only the Select tool', await p.isVisible('[data-tool="select"]') && !(await p.isVisible('[data-tool="point"]')));
  check('four bars drawn', await p.locator(`${board} rect.qtype_graph-bar`).count() === 4);

  // Rename the categories in the panel: three bars.
  await p.fill('[data-prop="categories"]', 'Cat\nDog\nFish');
  await p.dispatchEvent('[data-prop="categories"]', 'change');
  await settle();
  els = await json();
  check('categories renamed', JSON.stringify(els[0].categories) === '["Cat","Dog","Fish"]'
    && JSON.stringify(els[0].start) === '[0,0,0]', JSON.stringify(els[0]));
  check('category names on the axis', await p.locator(`${board} text.qtype_graph-tick`, { hasText: 'Dog' }).count() === 1);

  // Start mode: drag the Cat bar up to 4 with the mouse, then make it fixed.
  await p.$eval(board, (n) => n.scrollIntoView({ block: 'center', behavior: 'instant' }));
  await settle(300);
  const toScreenY = (y) => p.$eval(`${board} svg`, (svg, y) => {
    const pt = svg.createSVGPoint();
    pt.x = 0;
    pt.y = 30 + (10 - y) * 50;
    return pt.matrixTransform(svg.getScreenCTM()).y;
  }, y);
  const h0 = await p.locator(`${board} [data-key="b:0"]`).boundingBox();
  const hx = h0.x + h0.width / 2;
  await p.mouse.move(hx, h0.y + h0.height / 2);
  await p.mouse.down();
  await p.mouse.move(hx, (await toScreenY(2)), { steps: 4 });
  const live = await p.textContent(`${board} text.qtype_graph-barvalue >> nth=0`);
  await p.mouse.move(hx, (await toScreenY(4)), { steps: 4 });
  await p.mouse.up();
  await settle(300);
  check('bar resizes while dragging', live === '2', `value shown mid-drag: ${live}`);
  await p.check('[data-prop="fixedbar"][data-index="0"]');
  await settle();
  els = await json();
  check('start height and fixed bar', JSON.stringify(els[0].start) === '[4,0,0]' && JSON.stringify(els[0].fixed) === '[0]',
    JSON.stringify(els[0]));

  // Answer mode: the fixed bar has no handle; set Dog to 6 and Fish to 2 with the keyboard.
  await p.click('[data-mode="answer"]');
  await settle();
  check('fixed bar has no handle', await p.locator(`${board} [data-key="b:0"]`).count() === 0);
  await p.focus(`${board} [data-key="b:1"]`);
  for (let i = 0; i < 6; i++) {
    await p.keyboard.press('ArrowUp');
  }
  await p.focus(`${board} [data-key="b:2"]`);
  await p.keyboard.press('ArrowUp');
  await p.keyboard.press('ArrowUp');
  await settle(300);
  els = await json();
  check('answer set with keyboard', JSON.stringify(els[0].answer) === '[4,6,2]', JSON.stringify(els[0].answer));
  const name = await p.getAttribute(`${board} [data-key="b:2"]`, 'aria-label');
  check('handle named by category and height', /Fish.*2/.test(name || ''), name);

  // Suggestions: one rule per movable bar.
  await p.click('[data-action="suggest"]');
  await p.waitForSelector('[data-region="suggestions"] .qtype_graph-suggestions');
  const sugg = (await p.textContent('[data-region="suggestions"]')).replace(/\s+/g, ' ');
  check('bar suggestions', /Bar Dog is 6/.test(sugg) && /Bar Fish is 2/.test(sugg) && !/Cat is/.test(sugg), sugg.slice(0, 160));
  await p.click('[data-action="addsuggested"]');
  await settle();
  const ruletypes = await p.$$eval('select[name^="ruletype["]', (n) => n.map((s) => s.value).filter((v) => v));
  check('two rules added', ruletypes.length === 2 && ruletypes.every((t) => t === 'bar_heights'), ruletypes.join(','));
  const fills = await p.$$eval(`${board} rect.qtype_graph-bar`, (rs) => rs.map((r) => getComputedStyle(r).fill));
  check('bars coloured in the editor', fills.length === 3 && fills.every((f) => f !== 'rgb(0, 0, 0)'), fills.join(' '));
  await p.locator('[data-region="qtype_graph-editor"]').screenshot({ path: shots + '/b2-editor.png' });

  // Try it: bars start at 0; set them and the score reaches 100%.
  await p.click('[data-mode="try"]');
  await settle(1500);
  await p.focus(`${board} [data-key="b:1"]`);
  for (let i = 0; i < 6; i++) {
    await p.keyboard.press('ArrowUp');
  }
  await p.focus(`${board} [data-key="b:2"]`);
  await p.keyboard.press('ArrowUp');
  await p.keyboard.press('ArrowUp');
  await settle(1500);
  const out = (await p.textContent('[data-region="tryresults"]')).replace(/\s+/g, ' ');
  check('Try it marks the bars', /Score: 100%/.test(out), out);

  // Save, then preview as a student.
  await p.click('[data-mode="start"]');
  await p.fill('#id_name', 'Bar chart check');
  await p.evaluate(() => window.tinymce.get('id_questiontext').setContent('<p>Draw the bars for Dog (6) and Fish (2).</p>'));
  await Promise.all([p.waitForNavigation(), p.click('#id_updatebutton')]);
  await p.waitForSelector(`${board} svg.qtype_graph-svg`, { timeout: 20000 });
  const formerrors = await p.$$eval('.invalid-feedback, .error', (n) => n.map((x) => x.textContent.trim()).filter((t) => t));
  check('saved without errors', formerrors.length === 0, formerrors.join(' | '));
  check('board type kept', await p.inputValue('select[name="boardtype"]') === 'bar');
  const qid = new URL(p.url()).searchParams.get('id');

  await p.goto(`${SITE}/question/bank/previewquestion/preview.php?id=${qid}`);
  await p.waitForSelector('.que.graph svg.qtype_graph-svg');
  await settle(800);
  await p.click('.que.graph details summary');
  check('fixed bar shown as text', await p.locator('.que.graph [data-field="b_y0"]').count() === 0
    && /Cat\s*4/.test((await p.textContent('.que.graph details')).replace(/\s+/g, ' ')));
  await p.fill('.que.graph [data-field="b_y1"]', '6');
  await p.fill('.que.graph [data-field="b_y2"]', '2');
  await settle(500);
  const shown = await p.$$eval('.que.graph text.qtype_graph-barvalue', (n) => n.map((t) => t.textContent));
  check('typing sets the bars', JSON.stringify(shown) === '["4","6","2"]', JSON.stringify(shown));
  await p.locator('.que.graph').screenshot({ path: shots + '/b2-student.png' });
  const submit = p.locator('.que.graph .im-controls [type="submit"], [name="finish"]').first();
  await Promise.all([p.waitForNavigation(), submit.click()]);
  await p.waitForSelector('.que.graph .outcome, .que.graph .state');
  const state = (await p.textContent('.que.graph .state')).trim();
  check('student answer marked right', /Correct/.test(state), state);

  check('no JS errors', errors.length === 0, errors.join(' | '));
  console.log(results.join('\n'));
  await b.close();
})().catch((e) => { console.log(results.join('\n')); console.error('ABORTED', e.message.split('\n')[0]); process.exit(1); });
