// Drives the board editor on the scratch site to check step E3 (server preview).
// Needs tools/auth.json from ./login.sh in the plugin root. Usage:
//   NODE_PATH=/var/www/mdl52/node_modules node tools/e3check.js <questionid> <cmid>
// Use a "variant" test question (point p, answer [a, 2], a = [1, 3], 3 variants). Does not save.
// The curve check uses a fully locked element: a curve that uses a variable.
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
  const editor = p.locator('[data-region="qtype_graph-editor"]');
  const label = () => p.textContent('[data-region="variantlabel"]');
  const vars = async () => Object.fromEntries((await p.textContent('[data-region="vars"]')).split(', ').filter((x) => x)
    .map((x) => x.split(' = ')).map(([k, v]) => [k, Number(v)]));
  // Wait for the preview after an action: the debounce is 400 ms.
  const settle = () => p.waitForTimeout(1200);
  await settle();

  check('variant switcher shown', /Variant 1 of 3/.test(await label()), await label());
  const v1 = await vars();
  check('variables shown', typeof v1.a === 'number', JSON.stringify(v1));

  // Answer mode: p's answer is [a, 2]: x follows the variable, so p is drawn at x = a
  // for this variant and can only be dragged up and down (step E4).
  await p.click('[data-mode="answer"]');
  await settle();
  const markerX = async () => p.$eval('[data-region="board"] [data-key="p:0"]',
    (n) => Number(n.getAttribute('transform').match(/translate\(([-\d.]+)/)[1])).catch(() => null);
  const cx = await markerX();
  check('answer drawn for variant', cx !== null && Math.abs(cx - (30 + (v1.a + 10) * 25)) < 0.5, `cx ${cx}, a ${v1.a}`);
  check('axis guide for variable x', await p.locator('[data-region="board"] .qtype_graph-axislock').count() === 1);

  await p.click('[data-action="nextvariant"]');
  await settle();
  const v2 = await vars();
  check('next variant', /Variant 2 of 3/.test(await label()), await label());
  const cx2 = await markerX();
  check('marker follows variant', cx2 !== null && Math.abs(cx2 - (30 + (v2.a + 10) * 25)) < 0.5, `cx ${cx2}, a ${v2.a}`);
  await editor.screenshot({ path: shots + '/e3-variant.png' });

  // A curve that uses a variable is drawn from the server.
  const els = JSON.parse(await p.$eval('textarea[name="elementsjson"]', (t) => t.value));
  els.push({ kind: 'function', id: 'g', expr: 'a*x' });
  await p.$eval('details.qtype_graph-editor-json', (d) => { d.open = true; });
  await p.fill('textarea[name="elementsjson"]', JSON.stringify(els, null, 2));
  await settle();
  const slope = await p.$eval('[data-region="board"] path.qtype_graph-curve', (n) => {
    const nums = n.getAttribute('d').match(/-?[\d.]+/g).map(Number);
    return -(nums[nums.length - 1] - nums[1]) / (nums[nums.length - 2] - nums[0]);
  }).catch(() => null);
  check('curve with variable drawn', slope !== null && Math.abs(slope - v2.a) < 0.05, `slope ${slope}, a ${v2.a}`);

  // A broken rule is reported above the board.
  const goodconfig = await p.$eval('textarea[name="ruleconfig[0]"]', (t) => t.value);
  await p.fill('textarea[name="ruleconfig[0]"]', '{"element":"zz","x":1,"y":1}');
  await settle();
  const problems = await p.textContent('[data-region="problems"]');
  check('problem reported', !(await p.$eval('[data-region="problems"]', (n) => n.hidden)) && /Rule 1/.test(problems), problems);
  await p.fill('textarea[name="ruleconfig[0]"]', goodconfig);
  await settle();
  check('problem cleared', await p.$eval('[data-region="problems"]', (n) => n.hidden));

  // Try it: place p from the tray with Enter (centre), then move it to (a, 2) with the keyboard.
  await p.click('[data-mode="try"]');
  await settle();
  check('tools disabled in Try it', await p.$eval('[data-tool="point"]', (n) => n.disabled));
  const handle = '[data-region="board"] [data-key="p:0"]';
  await p.focus(handle);
  await p.keyboard.press('Enter');
  await settle();
  let out = await p.textContent('[data-region="tryresults"]');
  check('wrong answer marked', /✗/.test(out) && /Score: 0%/.test(out), out.replace(/\s+/g, ' '));
  await p.focus(handle);
  for (let i = 0; i < v2.a; i++) {
    await p.keyboard.press('ArrowRight');
  }
  await p.keyboard.press('ArrowUp');
  await p.keyboard.press('ArrowUp');
  await settle();
  out = await p.textContent('[data-region="tryresults"]');
  check('right answer marked', /✓/.test(out) && /Score: 100%/.test(out), out.replace(/\s+/g, ' '));
  check('focus kept on point', await p.evaluate(() => document.activeElement?.dataset?.key === 'p:0'));
  await editor.screenshot({ path: shots + '/e3-try.png' });

  await p.click('[data-action="tryreset"]');
  await settle();
  out = await p.textContent('[data-region="tryresults"]');
  check('start again clears', !/Score/.test(out), out.replace(/\s+/g, ' '));

  check('no JS errors', errors.length === 0, errors.join(' | '));
  console.log(results.join('\n'));
  await b.close();
})().catch((e) => { console.log(results.join('\n')); console.error('ABORTED', e.message.split('\n')[0]); process.exit(1); });
