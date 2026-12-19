// Drives the board editor on the scratch site to check step E4 (templates, undo, axis locks).
// Needs tools/auth.json from ./login.sh in the plugin root. Usage:
//   NODE_PATH=/var/www/mdl52/node_modules node tools/e4check.js <categoryid> <cmid>
// Creates a new graph question in that category.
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
  const settle = () => p.waitForTimeout(1200);
  const json = async () => JSON.parse(await p.$eval('textarea[name="elementsjson"]', (t) => t.value));
  const rules = async () => p.$$eval('select[name^="ruletype["]', (sels) => sels.map((s) => {
    const i = s.name.match(/\d+/)[0];
    return { type: s.value, fraction: s.form.elements[`rulefraction[${i}]`].value };
  }).filter((r) => r.type));
  await settle();

  check('new question starts empty', (await json()).length === 0);
  check('undo disabled at start', await p.$eval('[data-action="undo"]', (n) => n.disabled));

  // A template on an empty board needs no confirmation.
  await p.selectOption('[data-region="presets"]', 'plotline');
  await settle();
  let els = await json();
  check('template elements', els.map((e) => e.id).join(',') === 'a,b');
  let r = await rules();
  check('template rules and weights', r.length === 2 && r.every((x) => x.fraction === '0.5'), JSON.stringify(r));
  check('total 100%', (await p.textContent('.qtype_graph-ruletotal')).includes('100%'));

  await p.click('[data-action="undo"]');
  check('undo template', (await json()).length === 0 && (await rules()).length === 0);
  await p.click('[data-action="redo"]');
  check('redo template', (await json()).length === 2 && (await rules()).length === 2);

  // Replacing a non-empty board asks first; cancel keeps it.
  await p.selectOption('[data-region="presets"]', 'randomline');
  await p.waitForSelector('.modal.show');
  await p.locator('.modal.show').screenshot({ path: shots + '/e4-confirm.png' });
  await p.click('.modal.show [data-action="cancel"]');
  await settle();
  check('cancel keeps board', (await json()).map((e) => e.id).join(',') === 'a,b');
  await p.selectOption('[data-region="presets"]', 'randomline');
  await p.waitForSelector('.modal.show');
  await p.click('.modal.show [data-action="save"]');
  await settle();
  r = await rules();
  check('random line template', r.length === 3 && (await p.inputValue('textarea[name="variables"]')).includes('m = {'),
    JSON.stringify(r));
  check('variants after template', /of 10/.test(await p.textContent('[data-region="variantlabel"]')));

  // Answer mode: A's answer is [0, "c"]: y follows c, x can still be dragged.
  await p.click('[data-mode="answer"]');
  await settle();
  check('axis guide drawn', await p.locator('[data-region="board"] .qtype_graph-axislock').count() >= 1);
  await p.locator('[data-region="qtype_graph-editor"]').screenshot({ path: shots + '/e4-axislock.png' });
  await p.focus('[data-region="board"] [data-key="a:0"]');
  await p.keyboard.press('ArrowRight');
  await p.keyboard.press('ArrowUp');
  await settle();
  els = await json();
  check('locked axis kept as variable', JSON.stringify(els.find((e) => e.id === 'a').answer) === '[1,"c"]',
    JSON.stringify(els.find((e) => e.id === 'a').answer));
  // Ctrl+Z on the board undoes the move.
  await p.focus('[data-region="board"] [data-key="a:0"]');
  await p.keyboard.press('Control+z');
  await settle();
  els = await json();
  check('Ctrl+Z on board', JSON.stringify(els.find((e) => e.id === 'a').answer) === '[0,"c"]',
    JSON.stringify(els.find((e) => e.id === 'a').answer));

  // Variables are offered in the coordinate boxes.
  await p.click('[data-region="list"] [data-select="a"]');
  await p.waitForSelector('[data-region="properties"] datalist option', { state: 'attached' });
  const names = await p.$$eval('[data-region="properties"] datalist option', (o) => o.map((x) => x.value));
  check('variables suggested', names.join(',') === 'm,c', names.join(','));

  // Save as a new question.
  await p.fill('#id_name', 'Graph E4 check');
  await p.evaluate(() => window.tinymce.get('id_questiontext').setContent('Plot two points on y = {m}x + {c}.'));
  await Promise.all([p.waitForNavigation(), p.click('#id_updatebutton')]);
  await p.waitForSelector('[data-region="qtype_graph-editor"] svg.qtype_graph-svg', { timeout: 20000 });
  const formerrors = await p.$$eval('.invalid-feedback, .error', (n) => n.map((x) => x.textContent.trim()).filter((t) => t));
  check('saved without errors', formerrors.length === 0, formerrors.join(' | '));
  check('saved rules', (await rules()).length === 3);

  check('no JS errors', errors.length === 0, errors.join(' | '));
  console.log(results.join('\n'));
  await b.close();
})().catch((e) => { console.log(results.join('\n')); console.error('ABORTED', e.message.split('\n')[0]); process.exit(1); });
