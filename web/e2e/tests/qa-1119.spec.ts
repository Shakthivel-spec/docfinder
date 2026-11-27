import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { test, expect, ACCOUNTS, PASSWORD, type Page, type Browser } from './helpers';

// 2026-11-19 QA round (desktop project, serial): same-day booking, PhonePe sandbox checkout, live support threads, login-page fit.
// Real wall-clock IST. Needs payments on + PhonePe SANDBOX credentials in the SERVER's process environment (never in this repo).

const LOG = resolve(__dirname, '../../storage/logs/laravel.log');
const SHOTS = process.env.QA_SHOTS ?? '';
test.describe.configure({ mode: 'serial' });

const shot = async (page: Page, name: string) => { if (SHOTS) await page.screenshot({ path: `${SHOTS}/${name}.png`, fullPage: true }); };

async function signIn(page: Page, path: string, email: string) {
  await page.goto(path);
  await page.getByLabel('Email address').fill(email);
  await page.locator('input[name="password"]').fill(PASSWORD);
  const [response] = await Promise.all([
    page.waitForResponse((r) => r.url().endsWith(path) && r.request().method() === 'POST'),
    page.getByRole('button', { name: 'Sign in' }).click(),
  ]);
  if (response.status() === 429) {
    await page.waitForTimeout((parseInt(response.headers()['retry-after'] || '5', 10) + 1) * 1000);
    return signIn(page, path, email);
  }
}

/** IST wall clock now, as minutes since midnight. */
const istMinutes = () => {
  const p = new Intl.DateTimeFormat('en-GB', { timeZone: 'Asia/Kolkata', hour: '2-digit', minute: '2-digit', hour12: false }).formatToParts(new Date());
  return parseInt(p.find((x) => x.type === 'hour')!.value, 10) * 60 + parseInt(p.find((x) => x.type === 'minute')!.value, 10);
};
const istDate = () => new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Kolkata' }).format(new Date());
const istWeekday = () => new Date(`${istDate()}T12:00:00Z`).getUTCDay();
const label = (m: number) => `${((Math.floor(m / 60) + 11) % 12) + 1}:${String(m % 60).padStart(2, '0')} ${m >= 720 ? 'PM' : 'AM'}`;
const nextBoundary = (m: number, step = 30) => Math.ceil(m / step) * step;

function mailedCode(email: string): string {
  const log = readFileSync(LOG, 'utf8');
  const hits = [...log.matchAll(new RegExp(`To: ${email.replace(/[.+]/g, '\\$&')}\\r?\\nSubject: [^\\n]*?code: (\\d{6})`, 'g'))];
  expect(hits.length, `a verification email to ${email} in the mail log`).toBeGreaterThan(0);
  return hits[hits.length - 1][1];
}

test.describe('1. same-day slots after the doctor sets availability', () => {
  test('doctor saves a window covering now; patient sees TODAY and the next boundary slot first', async ({ page, browser }) => {
    const day = istWeekday();
    const names = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
    test.skip(istMinutes() > 22 * 60, 'too late in the evening for a same-day window');

    await signIn(page, '/doctor/login', ACCOUNTS.doctor);
    await page.goto('/doctor/availability');
    const card = page.locator('div.card-pad', { has: page.getByText(names[day], { exact: true }) }).first();
    const box = card.locator('input[type=checkbox]').first();
    if (!(await box.isChecked())) await box.check();
    // Single window 06:00-23:30, no breaks.
    while ((await card.getByLabel('Remove break').count()) > 0) await card.getByLabel('Remove break').first().click();
    while ((await card.getByLabel('Remove window').count()) > 1) await card.getByLabel('Remove window').last().click();
    await card.getByLabel('Start time').first().fill('06:00');
    await card.getByLabel('End time').first().fill('23:30');
    const ack = page.locator('input[name=acknowledge_conflicts]');
    if (await ack.count()) await ack.check();
    await page.getByRole('button', { name: 'Save weekly hours' }).click();
    await expect(page.locator('body')).toContainText(/saved|updated/i);
    await shot(page, '1-doctor-availability-saved');

    // Patient signs in on the web and opens the doctor.
    const ctx = await browser.newContext();
    const p = await ctx.newPage();
    await signIn(p, '/patient/login', ACCOUNTS.patient);
    await expect(p).toHaveURL(/\/patient/);
    const doctorId = 3; // asha, 30-minute sessions
    const before = nextBoundary(istMinutes());
    await p.goto(`/doctors/${doctorId}`);
    await p.locator('[aria-label="Available times"] [role=option]').first().waitFor();
    const after = nextBoundary(istMinutes());
    const first = (await p.locator('[aria-label="Available times"] [role=option]').first().innerText()).trim();
    console.log(`IST now minutes=${istMinutes()} first slot shown=${first}`);
    expect([label(before), label(after)]).toContain(first);
    await shot(p, '1-patient-sees-today');

    // The date strip starts with TODAY.
    const dates = await (await p.request.get(`/api/v1/doctors/${doctorId}/dates`)).json();
    expect(dates.data[0].date).toBe(istDate());
    await ctx.close();
  });
});

test.describe('2. guest web booking opens the PhonePe sandbox checkout and confirms', () => {
  test('book today -> email code -> PhonePe hosted page -> sandbox card payment -> Booking confirmed', async ({ page }) => {
    test.setTimeout(240_000);
    test.skip(istMinutes() > 23 * 60, 'no same-day slot left');
    const email = `qa-${Date.now()}@example.com`;
    await page.goto('/doctors/3');
    await page.locator('[aria-label="Available times"] [role=option]').first().waitFor();
    // Pick the slot a little later than the first one so it cannot lapse while the browser is on PhonePe's page.
    const opts = page.locator('[aria-label="Available times"] [role=option]');
    await opts.nth(Math.min(2, (await opts.count()) - 1)).click();
    await page.getByRole('button', { name: 'Continue' }).click();
    await page.locator('input[name=name]').fill('QA Patient');
    await page.locator('input[name=email]').fill(email);
    await page.locator('input[name=accept_terms]').check();
    await page.getByRole('button', { name: /continue|send|code/i }).last().click();
    await page.locator('#code').waitFor();
    await page.locator('#code').fill(mailedCode(email));
    await page.getByRole('button', { name: /confirm|verify|continue|pay/i }).last().click();

    // Either straight to PhonePe, or a status page with "Pay now".
    await page.waitForLoadState('domcontentloaded');
    if (!/phonepe\.com/.test(page.url())) {
      await shot(page, '2-status-page');
      await page.getByRole('button', { name: /pay/i }).first().click();
    }
    await page.waitForURL(/mercury-uat\.phonepe\.com/, { timeout: 60_000 });
    console.log('PhonePe URL host: ' + new URL(page.url()).host);
    await shot(page, '2-phonepe-hosted-page');
    expect(new URL(page.url()).host).toBe('mercury-uat.phonepe.com');

    // Sandbox card.
    await page.getByText('Debit/Credit Card', { exact: true }).click({ timeout: 60_000 });
    await page.locator('#card-number').pressSequentially('4208585190116667', { delay: 40 });
    await page.locator('#card-name').pressSequentially('QA Patient', { delay: 20 });
    await page.locator('#card-validity').pressSequentially('0627', { delay: 60 });
    await page.locator('#card-cvv').pressSequentially('508', { delay: 60 });
    await page.locator('#card-cvv').blur();
    await shot(page, '2-card-filled');
    await page.getByRole('button', { name: 'Proceed' }).click();
    await page.waitForURL(/merchant-simulator\.phonepe\.com|127\.0\.0\.1/, { timeout: 90_000 });
    await shot(page, '2-simulator');
    if (/merchant-simulator/.test(page.url())) {
      await page.getByRole('button', { name: 'Success', exact: true }).or(page.getByText('Success', { exact: true })).first().click();
      await page.getByRole('button', { name: 'Submit', exact: true }).or(page.getByText('Submit', { exact: true })).first().click();
    }
    await page.waitForURL(/127\.0\.0\.1:8001\/booking\//, { timeout: 90_000 });
    await expect(page.locator('body')).toContainText(/confirmed/i, { timeout: 60_000 });
    await expect(page.locator('body')).toContainText(/Paid/i);
    await shot(page, '2-confirmed');
  });
});

async function openRequest(page: Page, area: 'patient' | 'doctor', text: string): Promise<string> {
  await page.goto(`/${area}/support/new`);
  await page.locator('select[name=category]').selectOption({ index: 1 });
  await page.locator('#f-message').fill(text);
  await page.getByRole('button', { name: 'Send to support' }).click();
  await expect(page).toHaveURL(new RegExp(`/${area}/support/\\d+`));
  return page.url().match(/support\/(\d+)/)![1];
}

async function liveRefreshBothWays(browser: Browser, area: 'patient' | 'doctor', email: string) {
  const mk = async (path: string, who: string) => { const c = await browser.newContext(); const pg = await c.newPage(); await signIn(pg, path, who); return { c, pg }; };
  const user = await mk(`/${area}/login`, email);
  const admin = await mk('/admin/login', ACCOUNTS.admin);
  const stamp = Date.now();
  const id = await openRequest(user.pg, area, `QA ${area} question ${stamp}`);
  await user.pg.evaluate(() => { (window as any).__noReload = 1; });
  await user.pg.locator('#f-message').fill('half-typed reply that must survive');

  await admin.pg.goto(`/admin/support/${id}`);
  await admin.pg.evaluate(() => { (window as any).__noReload = 1; });
  await admin.pg.locator('#f-message').fill(`Admin answer ${stamp}`);
  await admin.pg.getByRole('button', { name: 'Send reply' }).click();
  await expect(admin.pg.locator('body')).toContainText(`Admin answer ${stamp}`);

  // The user's thread updates by itself (no navigation) and the half-typed text is untouched.
  await expect(user.pg.locator('[data-live-messages]')).toContainText(`Admin answer ${stamp}`, { timeout: 14_000 });
  expect(await user.pg.evaluate(() => (window as any).__noReload)).toBe(1);
  await expect(user.pg.locator('#f-message')).toHaveValue('half-typed reply that must survive');

  // Reverse: the user answers, the admin's open thread updates by itself.
  await user.pg.getByRole('button', { name: 'Send' }).click();
  await expect(user.pg.locator('[data-live-messages]')).toContainText('half-typed reply that must survive');
  await admin.pg.evaluate(() => { (window as any).__noReload = 1; });
  await expect(admin.pg.locator('[data-live-messages]')).toContainText('half-typed reply that must survive', { timeout: 14_000 });
  expect(await admin.pg.evaluate(() => (window as any).__noReload)).toBe(1);
  await user.c.close(); await admin.c.close();
}

test.describe('3. support threads refresh live', () => {
  test('patient <-> admin', async ({ browser }) => { test.setTimeout(240_000); await liveRefreshBothWays(browser, 'patient', ACCOUNTS.patient); });
  test('doctor <-> admin', async ({ browser }) => { test.setTimeout(240_000); await liveRefreshBothWays(browser, 'doctor', ACCOUNTS.doctor); });
});

test.describe('4. login pages fit the screen (no scrollbar)', () => {
  const sizes = [[320, 568], [360, 640], [390, 844], [768, 1024], [1366, 768], [1920, 1080]];
  for (const path of ['/admin/login', '/doctor/login', '/patient/login']) {
    test(`${path} has no scrollbar at any size`, async ({ page }) => {
      for (const [w, h] of sizes) {
        await page.setViewportSize({ width: w, height: h });
        await page.goto(path);
        await page.waitForLoadState('networkidle');
        const m = await page.evaluate(() => ({ sh: document.documentElement.scrollHeight, sw: document.documentElement.scrollWidth, ih: innerHeight, iw: innerWidth, bh: document.body.scrollHeight }));
        expect(m.sh, `${path} ${w}x${h} vertical`).toBeLessThanOrEqual(m.ih);
        expect(m.sw, `${path} ${w}x${h} horizontal`).toBeLessThanOrEqual(m.iw);
        expect(m.bh, `${path} ${w}x${h} body`).toBeLessThanOrEqual(m.ih);
        await expect(page.locator('input[name="password"]')).toBeInViewport();
        await expect(page.getByRole('button', { name: 'Sign in' })).toBeInViewport();
      }
    });
  }
});
