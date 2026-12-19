// Drives the board editor on the scratch site to check step E1.
// Needs tools/auth.json from ./login.sh in the plugin root. Usage:
//   NODE_PATH=/var/www/mdl52/node_modules node tools/e1check.js <questionid> <cmid>
// Screenshots go to tools/shots/. Saves the question at the end.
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

  const url = `${SITE}/question/bank/editquestion/question.php?id=${qid}&cmid=${cmid}`;
  await p.goto(url);
  await p.waitForSelector('[data-region="qtype_graph-editor"] svg.qtype_graph-svg', { timeout: 20000 });
  const editor = p.locator('[data-region="qtype_graph-editor"]');
  await editor.scrollIntoViewIfNeeded();
  await editor.screenshot({ path: shots + '/1-loaded.png' });

  const json = async () => JSON.parse(await p.$eval('textarea[name="elementsjson"]', (t) => t.value));
  const toScreen = async (x, y) => p.$eval('[data-region="qtype_graph-editor"] svg.qtype_graph-svg', (svg, [x, y]) => {
    const f = svg.closest('form').elements;
    const xmin = +f.xmin.value, xmax = +f.xmax.value, ymin = +f.ymin.value, ymax = +f.ymax.value;
    const pt = svg.createSVGPoint();
    pt.x = 30 + (x - xmin) * 500 / (xmax - xmin);
    pt.y = 30 + (ymax - y) * 500 / (ymax - ymin);
    const s = pt.matrixTransform(svg.getScreenCTM());
    return [s.x, s.y];
  }, [x, y]);
  const svgRect = async () => p.$eval('[data-region="qtype_graph-editor"] svg.qtype_graph-svg',
    (n) => { const r = n.getBoundingClientRect(); return [r.x, r.y, r.width, r.height, scrollY].map(Math.round).join(','); });
  // Wait until the board has stopped moving (panels render asynchronously).
  const settle = async () => {
    let last = '';
    for (let i = 0; i < 20; i++) {
      const now = await svgRect();
      if (now === last) {
        return;
      }
      last = now;
      await p.waitForTimeout(150);
    }
  };
  const showBoard = async () => p.$eval('[data-region="qtype_graph-editor"] [data-region="board"]',
    (n) => n.scrollIntoView({ block: 'center', behavior: 'instant' }));
  const clickAt = async (x, y) => {
    await showBoard();
    await settle();
    const [sx, sy] = await toScreen(x, y);
    await p.mouse.click(sx, sy);
  };

  const before = await json();
  const beforeids = new Set(before.map((e) => e.id));
  check('JSON loaded', before.length > 0, `${before.length} elements`);
  check('JSON tucked under Advanced', await p.$eval('textarea[name="elementsjson"]', (t) => !!t.closest('details')));
  const listCount = await p.locator('[data-region="list"] li').count();
  check('element list', listCount === before.length, `${listCount} items`);

  // Point tool: click at (3, 4).
  await p.click('[data-tool="point"]');
  await clickAt(3, 4);
  let els = await json();
  const pt = els.find((e) => e.kind === 'point' && !beforeids.has(e.id));
  check('point placed', pt && JSON.stringify(pt.start) === '[3,4]', JSON.stringify(pt));

  // Line tool: two clicks.
  await p.click('[data-tool="segment"]');
  await clickAt(-5, -5);
  await clickAt(-1, 3);
  els = await json();
  const ln = els.find((e) => e.kind === 'line' && !beforeids.has(e.id));
  check('segment placed', ln && ln.style === 'segment' && JSON.stringify(ln.start) === '[[-5,-5],[-1,3]]', JSON.stringify(ln));
  await p.keyboard.press('Escape');
  await editor.screenshot({ path: shots + '/2-placed.png' });

  // Answer mode: the point has no answer, so it is in the tray. Drag it to (2, 1).
  await p.click('[data-mode="answer"]');
  await p.waitForLoadState('networkidle');
  await showBoard();
  await settle();
  const tray = p.locator(`[data-region="board"] [data-key="${pt.id}:0"]`);
  const box = await tray.boundingBox();
  const [tx, ty] = await toScreen(2, 1);
  if (process.env.DEBUGDRAG) {
    console.log('before drag', await svgRect(), 'box', JSON.stringify(box), 'target', tx, ty);
  }
  await p.mouse.move(box.x + box.width / 2, box.y + box.height / 2);
  if (process.env.DEBUGDRAG) {
    console.log('after hover', await svgRect());
  }
  await p.mouse.down();
  if (process.env.DEBUGDRAG) {
    console.log('after down', await svgRect());
  }
  await p.mouse.move(tx, ty, { steps: 8 });
  await p.mouse.up();
  els = await json();
  const pt2 = els.find((e) => e.id === pt.id);
  check('answer dragged from tray', JSON.stringify(pt2.answer) === '[2,1]', JSON.stringify(pt2));
  check('start kept', JSON.stringify(pt2.start) === '[3,4]');
  await editor.screenshot({ path: shots + '/3-answer.png' });

  // Keyboard: focus the point, ArrowRight twice, ArrowUp once.
  await p.focus(`[data-region="board"] [data-key="${pt.id}:0"]`);
  await p.keyboard.press('ArrowRight');
  await p.keyboard.press('ArrowRight');
  await p.keyboard.press('ArrowUp');
  els = await json();
  check('keyboard move', JSON.stringify(els.find((e) => e.id === pt.id).answer) === '[4,2]',
    JSON.stringify(els.find((e) => e.id === pt.id).answer));

  // Rename the point set, if any, and check rules follow.
  const set = els.find((e) => e.kind === 'pointset');
  if (set) {
    await p.click(`[data-region="list"] [data-select="${set.id}"]`);
    await p.waitForSelector('[data-region="properties"] [data-prop="id"]');
    await p.fill('[data-region="properties"] [data-prop="id"]', 'roots');
    await p.press('[data-region="properties"] [data-prop="id"]', 'Tab');
    els = await json();
    check('rename element', !!els.find((e) => e.id === 'roots'));
    const rule = JSON.parse(await p.$eval('textarea[name="ruleconfig[0]"]', (t) => t.value));
    check('rename updates rule', rule.element === 'roots', JSON.stringify(rule));
    // Bad id is refused.
    await p.fill('[data-region="properties"] [data-prop="id"]', 'Bad Id');
    await p.press('[data-region="properties"] [data-prop="id"]', 'Tab');
    check('bad id refused', !!(await json()).find((e) => e.id === 'roots')
      && await p.$eval('[data-region="properties"] [data-prop="id"]', (i) => i.classList.contains('is-invalid')));
    await p.fill('[data-region="properties"] [data-prop="id"]', 'roots');
    await p.press('[data-region="properties"] [data-prop="id"]', 'Tab');
  }

  // Properties: change the point label.
  await p.click(`[data-region="list"] [data-select="${pt.id}"]`);
  await p.waitForSelector('[data-region="properties"] [data-prop="label"]');
  await p.fill('[data-region="properties"] [data-prop="label"]', 'P');
  await p.press('[data-region="properties"] [data-prop="label"]', 'Tab');
  check('label edited', (await json()).find((e) => e.id === pt.id).label === 'P');

  // Typing in the JSON updates the board.
  check('JSON closed when no errors', !(await p.$eval('details.qtype_graph-editor-json', (d) => d.open)));
  await p.$eval('details.qtype_graph-editor-json', (d) => { d.open = true; });
  const edited = await json();
  edited.push({ kind: 'fixedpoint', id: 'zz', label: 'Z', at: [-8, 8] });
  await p.fill('textarea[name="elementsjson"]', JSON.stringify(edited, null, 2));
  check('JSON edit shows on board', await p.locator('[data-region="list"] [data-select="zz"]').count() === 1);
  // Remove it again with the delete button.
  await p.click('[data-region="list"] [data-select="zz"]');
  await p.waitForSelector('[data-region="properties"] [data-action="delete"]');
  await p.click('[data-region="properties"] [data-action="delete"]');
  check('delete element', !(await json()).find((e) => e.id === 'zz'));
  await editor.screenshot({ path: shots + '/4-edited.png' });

  // Save and continue, then check the JSON came back.
  const expected = await json();
  await Promise.all([p.waitForNavigation(), p.click('#id_updatebutton')]);
  await p.waitForSelector('[data-region="qtype_graph-editor"] svg.qtype_graph-svg', { timeout: 20000 });
  const formerrors = await p.$$eval('.invalid-feedback, .error', (n) => n.map((x) => x.textContent.trim()).filter((t) => t));
  check('saved without errors', formerrors.length === 0, formerrors.join(' | '));
  const after = await json();
  check('saved JSON round trip', JSON.stringify(after.map((e) => e.id)) === JSON.stringify(expected.map((e) => e.id)),
    after.map((e) => e.id).join(','));
  await p.locator('[data-region="qtype_graph-editor"]').screenshot({ path: shots + '/5-saved.png' });

  check('no JS errors', errors.length === 0, errors.join(' | '));
  console.log(results.join('\n'));
  await b.close();
})().catch((e) => { console.log(results.join('\n')); console.error('ABORTED', e.message); process.exit(1); });
