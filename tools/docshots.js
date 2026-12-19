// Takes the screenshots for docs/userdocs.md and saves them in docs/images.
// Needs tools/auth.json from ./login.sh in the plugin root. Usage:
//   NODE_PATH=/var/www/mdl52/node_modules node tools/docshots.js <rootsquestionid> <categoryid> <cmid>
// The roots question is a "roots" test question with real question text. Nothing is saved.
const { chromium } = require('playwright');
const fs = require('fs');
const SITE = process.env.DEMO_SITE || process.env.MOODLE_SCRATCH_URL;
const [qid, categoryid, cmid] = process.argv.slice(2);
const out = __dirname + '/../docs/images';
fs.mkdirSync(out, { recursive: true });

(async () => {
  const b = await chromium.launch();
  const c = await b.newContext({ storageState: __dirname + '/auth.json', viewport: { width: 1300, height: 1100 } });
  const p = await c.newPage();
  const settle = (ms = 1200) => p.waitForTimeout(ms);
  // Hide the page header, footer buttons and other floating things that get in the way.
  const hideFixed = () => p.evaluate(() => document.querySelectorAll('body *').forEach((n) => {
    if (['fixed', 'sticky'].includes(getComputedStyle(n).position) && !n.closest('.modal')) {
      n.style.visibility = 'hidden';
    }
  }));
  const shot = async (locator, name) => {
    await locator.scrollIntoViewIfNeeded();
    await settle(300);
    await hideFixed();
    await locator.screenshot({ path: `${out}/${name}.png` });
    console.log('saved', name);
  };
  // Screenshot from the top of one element to the bottom of another, in page coordinates.
  const shotBetween = async (from, to, name, pad = 10) => {
    await p.locator(from).scrollIntoViewIfNeeded();
    await settle(300);
    await hideFixed();
    const rect = (sel) => p.$eval(sel, (n) => {
      const r = n.getBoundingClientRect();
      return { top: r.top + scrollY, bottom: r.bottom + scrollY, left: r.left + scrollX, right: r.right + scrollX };
    });
    const a = await rect(from);
    const z = await rect(to);
    const left = Math.max(0, Math.min(a.left, z.left) - 120 - pad);
    await p.screenshot({ path: `${out}/${name}.png`, fullPage: true,
      clip: { x: left, y: a.top - pad, width: Math.max(a.right, z.right) - left + pad, height: z.bottom - a.top + 2 * pad } });
    console.log('saved', name);
  };

  // Student view: preview the question, answer partly wrong with the coordinate table, then finish.
  await p.goto(`${SITE}/question/bank/previewquestion/preview.php?id=${qid}`);
  await p.waitForSelector('.que.graph svg.qtype_graph-svg');
  await settle();
  const que = p.locator('.que.graph');
  await shot(que, 'student-start');
  await p.click('.que.graph details summary');
  const field = (f) => `.que.graph [data-field="${f}"]`;
  await p.fill(field('s_n'), '2');
  await p.fill(field('s_x0'), '-2');
  await p.fill(field('s_y0'), '0');
  await p.fill(field('s_x1'), '1');
  await p.fill(field('s_y1'), '0');
  await p.dispatchEvent(field('s_y1'), 'input');
  await settle(500);
  await shot(que, 'student-answer');
  await Promise.all([p.waitForNavigation(), p.click('[name="finish"]')]);
  await p.waitForSelector('.que.graph svg.qtype_graph-svg');
  await settle();
  await shot(p.locator('.que.graph'), 'student-review');

  // Editor: a new question, never saved.
  await p.goto(`${SITE}/question/bank/editquestion/question.php?qtype=graph&category=${categoryid}&cmid=${cmid}`);
  await p.waitForSelector('[data-region="qtype_graph-editor"] svg.qtype_graph-svg');
  await settle();
  const editor = p.locator('[data-region="qtype_graph-editor"]');
  const editorRow = p.locator('[data-region="qtype_graph-editor-root"]').locator('xpath=ancestor::div[contains(@class,"fitem")][1]');

  await p.selectOption('[data-region="presets"]', 'plotline');
  await settle();
  await p.click('[data-mode="answer"]');
  await settle();
  await shot(editorRow, 'editor-overview');

  // Templates ask before replacing work.
  await p.selectOption('[data-region="presets"]', 'roots');
  await p.waitForSelector('.modal.show');
  await settle(400);
  await shot(p.locator('.modal.show .modal-content'), 'editor-template-confirm');
  await p.click('.modal.show [data-action="save"]');
  await settle();

  // Suggestions: clear the template's rules first so they are offered.
  await p.evaluate(() => document.querySelectorAll('select[name^="ruletype["]').forEach((s) => {
    const i = s.name.match(/\d+/)[0];
    s.value = '';
    s.form.elements[`ruleconfig[${i}]`].value = '';
  }));
  await p.click('[data-action="suggest"]');
  await p.waitForSelector('[data-region="suggestions"] .qtype_graph-suggestions');
  await shot(editor, 'editor-suggestions');
  await p.click('[data-action="addsuggested"]');
  await settle();
  await shotBetween('.qtype_graph-ruletotal', 'textarea[name="ruleconfig[0]"]', 'editor-rules');

  // Try it: add two points with the button and move them onto the roots with the keyboard.
  await p.click('[data-mode="try"]');
  await settle();
  const add = p.locator('[data-region="board"] button', { hasText: /^Add point/ });
  await add.click();
  await p.focus('[data-region="board"] [data-key="s:0"]');
  await p.keyboard.press('ArrowLeft');
  await p.keyboard.press('ArrowLeft');
  await add.click();
  await p.focus('[data-region="board"] [data-key="s:1"]');
  await p.keyboard.press('ArrowRight');
  await p.keyboard.press('ArrowRight');
  await settle(1500);
  await shot(editor, 'editor-tryit');

  // A problem shows above the board as you edit.
  await p.click('[data-mode="start"]');
  const good = await p.inputValue('textarea[name="ruleconfig[0]"]');
  await p.fill('textarea[name="ruleconfig[0]"]', good.replace('"s"', '"t"'));
  await settle();
  await shotBetween('[data-region="presets"]', '[data-region="problems"]', 'editor-problems');
  await p.fill('textarea[name="ruleconfig[0]"]', good);

  // Variables: the random line template in Answer mode, second variant.
  await p.selectOption('[data-region="presets"]', 'randomline');
  await p.waitForSelector('.modal.show');
  await p.click('.modal.show [data-action="save"]');
  await settle();
  await p.click('[data-mode="answer"]');
  await settle();
  await p.click('[data-action="nextvariant"]');
  await settle();
  await shot(editor, 'editor-variants');

  await b.close();
})().catch((e) => { console.error('ABORTED', e.message.split('\n')[0]); process.exit(1); });
