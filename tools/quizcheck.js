// Previews the sample quiz: every page renders a board, and question 1 marks a right answer.
// Needs tools/auth.json from ./login.sh in the plugin root. Usage:
//   NODE_PATH=/var/www/mdl52/node_modules node tools/quizcheck.js <quizcmid> ['{"field": "value", ...}']
// The optional JSON is the right answer to type for question 1 (default: the "examples" quiz).
const { chromium } = require('playwright');
const SITE = process.env.DEMO_SITE || process.env.MOODLE_SCRATCH_URL;
const [cmid, answerjson] = process.argv.slice(2);
const answer = JSON.parse(answerjson || '{"a_x": "1", "a_y": "-1", "b_x": "3", "b_y": "3"}');
(async () => {
  const b = await chromium.launch();
  const c = await b.newContext({ storageState: __dirname + '/auth.json', viewport: { width: 1300, height: 1100 } });
  const p = await c.newPage();
  const errors = [];
  p.on('pageerror', (e) => errors.push(e.message));
  p.on('console', (m) => { if (m.type() === 'error') errors.push(m.text()); });
  await p.goto(`${SITE}/mod/quiz/view.php?id=${cmid}`);
  // A preview left from an earlier run is continued, then replaced by a fresh one.
  const start = p.locator('button, input[type="submit"]').filter({ hasText: /Preview quiz|Continue/ }).first();
  const continuing = /Continue/.test(await start.textContent());
  await Promise.all([p.waitForNavigation(), start.click()]);
  if (continuing) {
    await Promise.all([p.waitForNavigation(), p.click('button:has-text("Start a new preview"), input[value="Start a new preview"]')]);
  }
  for (let page = 1; page <= 5; page++) {
    await p.waitForSelector('.que.graph svg.qtype_graph-svg', { timeout: 20000 });
    await p.waitForTimeout(800);
    const que = p.locator('.que.graph');
    const text = (await p.textContent('.que.graph .qtext')).trim();
    const handles = await p.locator('.que.graph [data-key]').count();
    console.log(`page ${page}: ${handles} handles – ${text.slice(0, 70)}`);
    if (page === 1) {
      await p.click('.que.graph details summary');
      for (const [f, v] of Object.entries(answer)) {
        await p.fill(`.que.graph [data-field="${f}"]`, v);
      }
      await Promise.all([p.waitForNavigation(), p.click('.que.graph .im-controls [type="submit"]')]);
      await p.waitForSelector('.que.graph .outcome');
      console.log('  after Check:', (await p.textContent('.que.graph .state')).trim(), '|',
        (await p.textContent('.que.graph .outcome')).replace(/\s+/g, ' ').trim().slice(0, 120));
    }
    await p.locator('.que.graph').screenshot({ path: `${__dirname}/shots/sample-${page}.png` });
    if (page < 5) {
      await Promise.all([p.waitForNavigation(), p.click('#mod_quiz-next-nav')]);
    }
  }
  console.log(errors.length ? 'JS ERRORS: ' + errors.join(' | ') : 'no JS errors');
  await b.close();
})().catch((e) => { console.error('ABORTED', e.message.split('\n')[0]); process.exit(1); });
