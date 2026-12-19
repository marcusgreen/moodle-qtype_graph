// Drives the board editor on the scratch site to check step E2 (suggested rules).
// Needs tools/auth.json from ./login.sh in the plugin root. Usage:
//   NODE_PATH=/var/www/mdl52/node_modules node tools/e2check.js <questionid> <cmid>
// Use a "twopoints" test question (points a, b on y = 2x - 3). Saves the question at the end.
const { chromium } = require('playwright');
const fs = require('fs');
const SITE = process.env.DEMO_SITE || process.env.MOODLE_SCRATCH_URL;
const [qid, cmid] = process.argv.slice(2);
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

  await p.goto(`${SITE}/question/bank/editquestion/question.php?id=${qid}&cmid=${cmid}`);
  await p.waitForSelector('[data-region="qtype_graph-editor"] svg.qtype_graph-svg', { timeout: 20000 });
  const json = async () => JSON.parse(await p.$eval('textarea[name="elementsjson"]', (t) => t.value));
  const rules = async () => p.$$eval('select[name^="ruletype["]', (sels) => sels.map((s) => {
    const i = s.name.match(/\d+/)[0];
    const f = s.form;
    return { type: s.value, config: f.elements[`ruleconfig[${i}]`].value, fraction: f.elements[`rulefraction[${i}]`].value };
  }).filter((r) => r.type));

  // Curves in x alone are drawn in the editor now.
  const curveLen = await p.$eval('[data-region="qtype_graph-editor"] path.qtype_graph-curve', (n) => n.getAttribute('d').length)
    .catch(() => 0);
  check('curve drawn in editor', curveLen > 100, `path length ${curveLen}`);
  check('rule total shown', (await p.textContent('.qtype_graph-ruletotal')).includes('100'));

  // Add the line as a curve and a third point on y = x^2, through the JSON.
  const els = await json();
  els.push({ kind: 'function', id: 'g', expr: '2*x - 3' });
  els.push({ kind: 'point', id: 'c', label: 'C', answer: [1, 1] });
  els.push({ kind: 'point', id: 'd', label: 'D' });
  await p.$eval('details.qtype_graph-editor-json', (d) => { d.open = true; });
  await p.fill('textarea[name="elementsjson"]', JSON.stringify(els, null, 2));
  check('second curve drawn', await p.locator('[data-region="qtype_graph-editor"] path.qtype_graph-curve').count() === 2);

  await p.click('[data-action="suggest"]');
  await p.waitForSelector('[data-region="suggestions"] .qtype_graph-suggestions');
  const items = await p.$$eval('[data-region="suggestions"] .form-check', (n) => n.map((x) => ({
    text: x.textContent.replace(/\s+/g, ' ').trim(),
    checked: x.querySelector('input').checked,
    disabled: x.querySelector('input').disabled,
  })));
  console.log(items.map((i) => `${i.disabled ? '(-)' : i.checked ? '[x]' : '[ ]'} ${i.text}`).join('\n'));
  const find = (re) => items.find((i) => re.test(i.text));
  check('A on line already added', !!find(/^A lies on y = 2\*x - 3.*already added/) && find(/^A lies on y = 2\*x - 3/).disabled);
  check('C on x^2 suggested and ticked', !!find(/^C lies on y = x\^2/) && find(/^C lies on y = x\^2/).checked);
  check('C exact position offered unticked', !!find(/^C is at \(1, 1\)/) && !find(/^C is at \(1, 1\)/).checked);
  check('D without answer named', (await p.textContent('[data-region="suggestions"]')).includes('No answer to work from for: D'));
  await p.locator('[data-region="qtype_graph-editor"]').screenshot({ path: shots + '/e2-suggestions.png' });

  await p.click('[data-action="addsuggested"]');
  const after = await rules();
  check('rule added', after.length === 3, JSON.stringify(after.map((r) => r.type)));
  check('new rule config', after.some((r) => r.type === 'point_on_function' && JSON.parse(r.config).element === 'c'));
  const total = after.reduce((s, r) => s + parseFloat(r.fraction), 0);
  check('weights shared evenly', after.every((r) => r.fraction === after[0].fraction) && Math.abs(total - 1) < 1e-6,
    after.map((r) => r.fraction).join(','));
  check('total says 100%', (await p.textContent('.qtype_graph-ruletotal')).includes('100%'));
  check('C suggestion now already added', (await p.textContent('[data-region="suggestions"]')).match(/C lies on y = x\^2.*\(already added\)/) !== null);

  // Break the total, see the warning, then fix it with the button.
  await p.selectOption('select[name="rulefraction[0]"]', '1.0');
  check('total flags wrong sum', await p.$eval('.qtype_graph-ruletotal span', (n) => n.classList.contains('text-danger')));
  await p.click('.qtype_graph-ruletotal button');
  check('share button fixes it', await p.$eval('.qtype_graph-ruletotal span', (n) => n.classList.contains('text-success')));
  await p.locator('#id_rulesheader').screenshot({ path: shots + '/e2-rules.png' });

  // D has no answer, which is fine: the model answer check only runs when every element has one.
  await Promise.all([p.waitForNavigation(), p.click('#id_updatebutton')]);
  await p.waitForSelector('[data-region="qtype_graph-editor"] svg.qtype_graph-svg', { timeout: 20000 });
  const formerrors = await p.$$eval('.invalid-feedback, .error', (n) => n.map((x) => x.textContent.trim()).filter((t) => t));
  check('saved without errors', formerrors.length === 0, formerrors.join(' | '));
  const saved = await rules();
  check('rules saved', saved.length === 3 && Math.abs(saved.reduce((s, r) => s + parseFloat(r.fraction), 0) - 1) < 1e-6,
    saved.map((r) => `${r.type}:${r.fraction}`).join(','));

  check('no JS errors', errors.length === 0, errors.join(' | '));
  console.log(results.join('\n'));
  await b.close();
})().catch((e) => { console.log(results.join('\n')); console.error('ABORTED', e.message.split('\n')[0]); process.exit(1); });
