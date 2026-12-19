// Logs in with the scratch credentials and saves the session to tools/auth.json.
// Run it with ../login.sh, which loads ~/.claude/moodle-scratch.env first.
const { chromium } = require('playwright');
const SITE = process.env.DEMO_SITE || process.env.MOODLE_SCRATCH_URL;
(async () => {
  const b = await chromium.launch();
  const c = await b.newContext();
  const p = await c.newPage();
  await p.goto(SITE + '/login/index.php');
  // Filling before the page's scripts settle loses the password.
  await p.waitForLoadState('networkidle');
  await p.fill('#username', process.env.MOODLE_SCRATCH_USER);
  await p.fill('#password', process.env.MOODLE_SCRATCH_PASS);
  await Promise.all([p.waitForNavigation(), p.click('#loginbtn')]);
  const ok = !p.url().includes('/login/');
  console.log(ok ? 'OK ' + p.url() : 'FAILED');
  await c.storageState({ path: __dirname + '/auth.json' });
  await b.close();
  process.exit(ok ? 0 : 1);
})();
