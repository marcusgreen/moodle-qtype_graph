// Drives "Draft with AI" in the board editor on the scratch site (step E5).
// Makes one real request to the site's AI provider. Needs tools/auth.json from ./login.sh. Usage:
//   NODE_PATH=/var/www/mdl52/node_modules node tools/e5check.js <categoryid> <cmid>
// Does not save.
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
  await p.waitForTimeout(1000);
  check('AI panel shown', await p.locator('[data-region="ai"]').count() === 1);

  await p.click('[data-region="ai"] summary');
  const description = 'Students drag a line to show y = mx + 2, where the gradient m is different for each student.';
  await p.fill('[data-region="aidescription"]', description);
  const t = Date.now();
  await p.click('[data-action="aidraft"]');
  check('drafting message', /Drafting/.test(await p.textContent('[data-region="aistatus"]')));
  // Wait for a result: a message other than "Drafting…".
  await p.waitForFunction(() => {
    const text = document.querySelector('[data-region="aistatus"]').textContent.trim();
    return text !== '' && !/Drafting/.test(text);
  }, null, { timeout: 120000 });
  const status = await p.textContent('[data-region="aistatus"]');
  console.log(`draft took ${((Date.now() - t) / 1000).toFixed(1)}s: ${status}`);
  check('draft applied', /Draft applied/.test(status), status);

  const els = JSON.parse(await p.$eval('textarea[name="elementsjson"]', (n) => n.value));
  check('elements filled', els.some((e) => e.kind === 'line'), els.map((e) => `${e.kind}:${e.id}`).join(','));
  const vars = await p.inputValue('textarea[name="variables"]');
  check('variables filled', /m\s*=/.test(vars), JSON.stringify(vars));
  const rules = await p.$$eval('select[name^="ruletype["]', (sels) => sels.map((s) => {
    const i = s.name.match(/\d+/)[0];
    return { type: s.value, config: s.form.elements[`ruleconfig[${i}]`].value, fraction: s.form.elements[`rulefraction[${i}]`].value };
  }).filter((r) => r.type));
  console.log(JSON.stringify(rules));
  check('rules filled, 100%', rules.length > 0 && Math.abs(rules.reduce((s, r) => s + parseFloat(r.fraction), 0) - 1) < 1e-6);
  const feedback = await p.evaluate(() => window.tinymce.get('id_rulefeedback_0').getContent());
  check('rule feedback filled', feedback.length > 7, feedback);
  const qtext = await p.evaluate(() => window.tinymce.get('id_questiontext').getContent());
  check('question text filled', qtext.length > 10, qtext);
  // The preview refreshes shortly after the draft is applied.
  await p.waitForTimeout(2000);
  check('problems box clear', await p.$eval('[data-region="problems"]', (n) => n.hidden || n.textContent.trim() === ''),
    await p.textContent('[data-region="problems"]'));
  await p.click('[data-mode="answer"]');
  await p.waitForTimeout(1500);
  await p.locator('[data-region="qtype_graph-editor"]').screenshot({ path: shots + '/e5-draft.png' });

  // One undo takes the whole draft back.
  await p.click('[data-mode="start"]');
  await p.click('[data-action="undo"]');
  const after = JSON.parse(await p.$eval('textarea[name="elementsjson"]', (n) => n.value));
  check('undo removes draft', after.length === 0 && (await p.inputValue('textarea[name="variables"]')) === '');

  check('no JS errors', errors.length === 0, errors.join(' | '));
  console.log(results.join('\n'));
  await b.close();
})().catch((e) => { console.log(results.join('\n')); console.error('ABORTED', e.message.split('\n')[0]); process.exit(1); });
