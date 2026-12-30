// Screenshot walkthrough of the portal, run by .github/workflows/screenshots.yml against `php artisan serve`.
const { chromium } = require('playwright');
const fs = require('fs');

const BASE = process.env.BASE_URL || 'http://127.0.0.1:8000';
const OUT = process.env.OUT_DIR || 'screenshots';
const ADMIN = process.env.ADMIN_PATH || 'ssc-staff';
fs.mkdirSync(OUT, { recursive: true });
let n = 0;
const log = [];

async function shot(page, name, full = true) {
  n += 1;
  const file = `${String(n).padStart(2, '0')}-${name}.png`;
  await page.waitForLoadState('networkidle').catch(() => {});
  await page.screenshot({ path: `${OUT}/${file}`, fullPage: full });
  log.push(`${file}  ${page.url().replace(BASE, '')}`);
  console.log('saved', file, page.url());
}

async function go(page, path, name, full = true) {
  await page.goto(BASE + path, { waitUntil: 'networkidle' });
  await shot(page, name, full);
}

async function captcha(page) {
  const q = (await page.locator('.captcha-q').first().innerText()).trim();
  const [a, b] = q.split('+').map((s) => parseInt(s, 10));
  await page.fill('#captcha', String(a + b));
}

async function login(page, email, admin = false) {
  await page.goto(BASE + (admin ? `/${ADMIN}/login` : '/login'), { waitUntil: 'networkidle' });
  await page.fill('#email', email);
  await page.fill('#password', 'Demo@12345');
  await captcha(page);
  await Promise.all([page.waitForNavigation({ waitUntil: 'networkidle' }), page.locator('form button[type=submit]').first().click()]);
}

async function logout(context) {
  await context.clearCookies();
}

(async () => {
  const browser = await chromium.launch();
  const context = await browser.newContext({ viewport: { width: 1366, height: 900 }, deviceScaleFactor: 1 });
  const page = await context.newPage();
  page.on('pageerror', (e) => console.log('page error', e.message));

  // Public website
  await go(page, '/', 'home');
  await go(page, '/cuet', 'cuet-page');
  await go(page, '/notices', 'notices');
  await go(page, '/documents-required', 'documents-required');
  await page.goto(BASE + '/register', { waitUntil: 'networkidle' });
  for (const [sel, val] of [['#name', 'Anita Joseph'], ['#email', 'anita@example.com'], ['#mobile', '9876543210'], ['#cuet_no', '271234567890']]) {
    if (await page.locator(sel).count()) await page.fill(sel, val);
  }
  await shot(page, 'register');
  await go(page, '/login', 'login');
  await go(page, '/email/resend', 'resend-verification');

  // Priya: application form, every step filled in
  await login(page, 'priya@demo.test');
  await shot(page, 'dashboard-form-in-progress');
  for (const step of ['basic', 'address', 'category', 'academics', 'cuet', 'courses', 'statements', 'documents', 'preview']) {
    await go(page, `/application/${step}`, `form-${step}`);
  }
  await logout(context);

  // Meera: submitted, pays the fee through BillDesk (test gateway)
  await login(page, 'meera@demo.test');
  await shot(page, 'dashboard-submitted-unpaid');
  await go(page, '/payment', 'payment-choose-gateway');
  await page.check('#gw-app-billdesk');
  await Promise.all([page.waitForURL(/payment\/fake/, { timeout: 30000 }), page.locator('form[action$="/payment/application"] button[type=submit]').click()]);
  await shot(page, 'payment-gateway-page');
  await Promise.all([page.waitForURL(/payment\/result/, { timeout: 30000 }), page.getByRole('button', { name: 'Pay (success)' }).click()]);
  await shot(page, 'payment-success');
  await go(page, '/payment', 'payment-page-after-paying');
  const receipt = page.locator('a[href*="/receipt"]').first();
  if (await receipt.count()) {
    await page.goto(await receipt.getAttribute('href'), { waitUntil: 'networkidle' });
    await shot(page, 'payment-receipt');
  }
  await go(page, '/payment/add-courses', 'add-course-after-payment');
  await go(page, '/applicant/dashboard', 'dashboard-paid');
  await logout(context);

  // Rahul: call letter issued
  await login(page, 'rahul@demo.test');
  await shot(page, 'dashboard-call-letter');
  const menu = page.locator('.ssc-user-icons [data-bs-toggle="dropdown"]').first();
  if (await menu.count()) {
    await menu.click();
    await page.waitForTimeout(300);
    await shot(page, 'account-menu', false);
  }
  const letter = page.locator('a[aria-label="Call letter"]').first();
  if (await letter.count()) {
    await page.goto(await letter.getAttribute('href'), { waitUntil: 'networkidle' });
    await shot(page, 'call-letter');
  }
  await go(page, '/help/query', 'help-query-form');
  await go(page, '/help/my-queries', 'my-queries');
  await logout(context);

  // Staff panel (super admin)
  await go(page, `/${ADMIN}/login`, 'admin-login');
  await login(page, 'super@demo.test', true);
  await shot(page, 'admin-dashboard');
  for (const [path, name] of [
    ['applications', 'admin-applications'],
    ['scrutiny/overview', 'admin-scrutiny-overview'],
    ['scrutiny/academic', 'admin-academic-scrutiny'],
    ['payments', 'admin-payments'],
    ['settings/fees', 'admin-fees-and-gateways'],
    ['cuet', 'admin-cuet-page'],
    ['notices', 'admin-notices'],
    ['email', 'admin-email-ses'],
    ['helpdesk/summary', 'admin-helpdesk-summary'],
    ['interviews', 'admin-interviews'],
    ['staff', 'admin-staff-accounts'],
  ]) {
    await go(page, `/${ADMIN}/${path}`, name);
    if (name === 'admin-academic-scrutiny') {
      const item = page.locator('a[href*="/scrutiny/item/"]').first();
      if (await item.count()) {
        await page.goto(await item.getAttribute('href'), { waitUntil: 'networkidle' });
        await shot(page, 'admin-scrutiny-review');
      }
    }
  }
  await page.goto(`${BASE}/${ADMIN}/applications`, { waitUntil: 'networkidle' });
  const appLink = page.locator('table a[href*="/applications/"]').first();
  if (await appLink.count()) {
    await page.goto(await appLink.getAttribute('href'), { waitUntil: 'networkidle' });
    await shot(page, 'admin-application-detail');
  }

  // Exports and interview results (latest changes)
  await go(page, `/${ADMIN}/scrutiny/academic?status=all`, 'admin-scrutiny-with-excel-export');
  await go(page, `/${ADMIN}/appeals`, 'admin-appeals-with-excel-export');
  const cid = fs.existsSync('storage/demo-course-id') ? fs.readFileSync('storage/demo-course-id', 'utf8').trim() : '1';
  await go(page, `/${ADMIN}/interviews/course/${cid}`, 'admin-interview-course-cuet85-and-export');
  await go(page, `/${ADMIN}/panel?course=${cid}`, 'admin-panel-marks-and-signature-sheet');
  await go(page, `/${ADMIN}/merit/${cid}`, 'admin-merit-overall-tabs');
  await go(page, `/${ADMIN}/merit/${cid}?list=all`, 'admin-merit-all-candidates-tab');
  await go(page, `/${ADMIN}/merit/${cid}?list=present`, 'admin-merit-present-tab');

  // One audit log for everyone
  await go(page, `/${ADMIN}/security/audit-log`, 'admin-audit-log-everyone');
  await go(page, `/${ADMIN}/security/audit-log?actor=applicant`, 'admin-audit-log-applicant-changes');
  await go(page, `/${ADMIN}/security/audit-log?actor=staff`, 'admin-audit-log-staff-actions');
  await page.goto(`${BASE}/${ADMIN}/applications`, { waitUntil: 'networkidle' });
  const histApp = page.locator('table a[href*="/applications/"]').first();
  if (await histApp.count()) {
    await page.goto(await histApp.getAttribute('href'), { waitUntil: 'networkidle' });
    await shot(page, 'admin-application-history-button', false);
    const hist = page.locator('a:has-text("History (audit log)")').first();
    if (await hist.count()) {
      await page.goto(await hist.getAttribute('href'), { waitUntil: 'networkidle' });
      await shot(page, 'admin-audit-log-one-application');
    }
  }
  await logout(context);

  // Account locked after 3 wrong passwords
  for (let i = 0; i < 3; i++) {
    await page.goto(BASE + '/login', { waitUntil: 'networkidle' });
    await page.fill('#email', 'meera@demo.test');
    await page.fill('#password', 'Wrong@Pass1');
    await captcha(page);
    await Promise.all([page.waitForNavigation({ waitUntil: 'networkidle' }), page.locator('form button[type=submit]').first().click()]);
  }
  await login(page, 'meera@demo.test');
  await shot(page, 'login-account-locked-after-3-wrong-passwords');

  fs.writeFileSync(`${OUT}/index.txt`, log.join('\n') + '\n');
  await browser.close();
})().catch((e) => { console.error(e); process.exit(1); });
