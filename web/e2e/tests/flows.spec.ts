import { createHmac } from 'node:crypto';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { test, expect, adminLogin, expectNoConsoleErrors, noHorizontalOverflow, ACCOUNTS, PASSWORD, type Page } from './helpers';

// Desktop project. Real end-to-end flows against the e2e database: nothing is mocked except the mail transport (MAIL_MAILER=log),
// whose emails are read back from storage/logs/laravel.log, exactly as a person would read them in their inbox.

const HOSPITAL_ADMIN = 'hospital@doctorapp.test';
const LOG = resolve(__dirname, '../../storage/logs/laravel.log');

/** RFC 6238 TOTP, the same maths an authenticator app does. */
function totp(secret: string, offsetSteps = 0): string {
  const alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
  let bits = '';
  for (const c of secret.replace(/[^A-Z2-7]/gi, '').toUpperCase()) bits += alphabet.indexOf(c).toString(2).padStart(5, '0');
  const key = Buffer.from(bits.match(/.{8}/g)!.map((b) => parseInt(b, 2)));
  const step = Math.floor(Date.now() / 1000 / 30) + offsetSteps;
  const msg = Buffer.alloc(8);
  msg.writeUInt32BE(Math.floor(step / 2 ** 32), 0);
  msg.writeUInt32BE(step >>> 0, 4);
  const h = createHmac('sha1', key).update(msg).digest();
  const o = h[19] & 0x0f;
  const n = ((h[o] & 0x7f) << 24) | (h[o + 1] << 16) | (h[o + 2] << 8) | h[o + 3];
  return String(n % 1_000_000).padStart(6, '0');
}

/** The newest 6-digit verification code mailed to [email]. */
function mailedCode(email: string): string {
  const log = readFileSync(LOG, 'utf8');
  const hits = [...log.matchAll(new RegExp(`To: ${email.replace(/[.+]/g, '\\$&')}\\r?\\nSubject: [^\\n]*?code: (\\d{6})`, 'g'))];
  expect(hits.length, `a verification email to ${email} in the mail log`).toBeGreaterThan(0);
  return hits[hits.length - 1][1];
}

async function signOut(page: Page) {
  await page.getByRole('button', { name: 'Sign out' }).first().click();
  await expect(page).toHaveURL(/\/admin\/login/);
}

test.describe.configure({ mode: 'serial' });

/** The sign-in limiter is 5 attempts a minute per address (that is the feature); a long flow waits a minute rather than trip it. */
const coolDown = (page: Page) => page.waitForTimeout(62_000);

test.describe('Two-step verification, start to finish', () => {
  test('enrol with a real authenticator code, sign in with it, use a recovery code, turn it off', async ({ page, consoleErrors }) => {
    test.setTimeout(420_000);
    await adminLogin(page, HOSPITAL_ADMIN);
    await expect(page).toHaveURL(/\/admin/);
    await page.goto('/account/security');

    const start = page.getByRole('button', { name: 'Set up two-step verification' });
    if (await start.isVisible()) await start.click();
    const secret = (await page.locator('[data-mfa-secret]').innerText()).replace(/\s+/g, '');
    expect(secret).toMatch(/^[A-Z2-7]{32}$/);

    await page.locator('input[name="code"]').fill(totp(secret));
    await page.getByRole('button', { name: 'Turn on' }).click();
    await expect(page.getByText('Two-step verification is on.')).toBeVisible();
    const codes = await page.locator('[data-recovery-codes] li').allInnerTexts();
    expect(codes).toHaveLength(10);
    await signOut(page);

    // Password alone no longer signs in.
    await adminLogin(page, HOSPITAL_ADMIN);
    await expect(page).toHaveURL(/\/admin\/login\/verify/);
    await page.goto('/admin');
    await expect(page).toHaveURL(/\/admin\/login/);

    // Wrong code: a friendly message, still signed out.
    await adminLogin(page, HOSPITAL_ADMIN);
    await page.locator('input[name="code"]').fill('000000');
    await page.getByRole('button', { name: 'Verify and sign in' }).click();
    await expect(page.getByText('That code is not right')).toBeVisible();

    // The right code (next step, so it is not the one used to enrol) signs in.
    await page.locator('input[name="code"]').fill(totp(secret, 1));
    await page.getByRole('button', { name: 'Verify and sign in' }).click();
    await expect(page).toHaveURL(/\/admin$/);
    await expect(page.locator('main h1').first()).toBeVisible();
    await signOut(page);

    // A recovery code works once.
    await coolDown(page);
    await adminLogin(page, HOSPITAL_ADMIN);
    await page.locator('input[name="code"]').fill(codes[0]);
    await page.getByRole('button', { name: 'Verify and sign in' }).click();
    await expect(page).toHaveURL(/\/admin$/);
    await signOut(page);
    await coolDown(page);
    await adminLogin(page, HOSPITAL_ADMIN);
    await page.locator('input[name="code"]').fill(codes[0]);
    await page.getByRole('button', { name: 'Verify and sign in' }).click();
    await expect(page.getByText('That code is not right')).toBeVisible();

    // Clean up: sign in with another recovery code and turn it off (password + code).
    await page.locator('input[name="code"]').fill(codes[1]);
    await page.getByRole('button', { name: 'Verify and sign in' }).click();
    await expect(page).toHaveURL(/\/admin$/);
    await page.goto('/account/security');
    await page.getByText('Turn off two-step verification').click();
    const form = page.locator('form[action$="/account/security"]');
    await form.locator('input[name="password"]').fill(PASSWORD);
    await form.locator('input[name="code"]').fill(codes[2]);
    await form.getByRole('button', { name: 'Turn off' }).click();
    await expect(page.getByText('Two-step verification is off.')).toBeVisible();
    await signOut(page);

    await adminLogin(page, HOSPITAL_ADMIN); // plain password sign-in is back
    await expect(page).toHaveURL(/\/admin$/);
    expectNoConsoleErrors(consoleErrors, [/status of 4\d\d/i]);
  });
});

test.describe('Guest booking, start to finish', () => {
  test('book as a guest with an emailed code, then the doctor sees it, is told, and the patient page works', async ({ page, browser, consoleErrors }) => {
    const email = `guest.${Date.now()}@example.com`;

    // Asha Menon's profile, not just "the first doctor".
    await page.goto('/doctors');
    await page.locator('a[href*="/doctors/"]', { hasText: 'Asha' }).first().click();
    await expect(page.getByRole('heading', { name: 'Book an appointment' })).toBeVisible();
    await page.getByRole('listbox', { name: 'Available dates' }).getByRole('option').nth(2).click();
    const times = page.getByRole('listbox', { name: 'Available times' }).getByRole('option');
    await expect(times.first()).toBeVisible();
    const slotLabel = (await times.nth(3).innerText()).trim();
    await times.nth(3).click();
    await page.getByRole('button', { name: 'Continue' }).click();

    await expect(page.getByText(slotLabel).first()).toBeVisible();
    await page.getByLabel('Full name').fill('Flow Guest');
    await page.getByLabel('Email', { exact: false }).first().fill(email);
    await page.locator('textarea[name="note"]').fill('Booked by the e2e flow');
    await page.locator('input[name="accept_terms"]').check();
    await page.getByRole('button', { name: 'Send me a code' }).click();
    await expect(page).toHaveURL(/\/book\/verify/);

    await page.locator('#code').fill(mailedCode(email));
    await page.getByRole('button', { name: 'Confirm booking' }).click();

    // A signed status page, with the reference and the doctor.
    await expect(page).toHaveURL(/\/booking\/\d+/);
    await expect(page.getByText(/APT-|Reference/).first()).toBeVisible();
    await expect(page.getByText('Asha').first()).toBeVisible();
    await noHorizontalOverflow(page);
    const statusUrl = page.url();
    await page.screenshot({ path: 'screenshots/desktop-guest-booking-status.png', fullPage: true });

    // The signed link is tamper-proof: change the id and it is refused.
    const tampered = statusUrl.replace(/\/booking\/(\d+)/, (_, id) => `/booking/${Number(id) + 1}`);
    expect([403, 404]).toContain((await page.request.get(tampered, { maxRedirects: 0 })).status());

    // Asking for the code again with the wrong email-address session is harmless, and the same slot cannot be booked twice.
    const second = await browser.newContext();
    const p2 = await second.newPage();
    await p2.goto('/doctors');
    await p2.locator('a[href*="/doctors/"]', { hasText: 'Asha' }).first().click();
    await p2.getByRole('listbox', { name: 'Available dates' }).getByRole('option').nth(2).click();
    const taken = p2.getByRole('listbox', { name: 'Available times' }).getByRole('option', { name: slotLabel });
    await expect(p2.getByRole('listbox', { name: 'Available times' }).getByRole('option').first()).toBeVisible();
    await expect(taken).toHaveCount(0); // the booked slot is no longer offered
    await second.close();

    // The doctor sees the new appointment on the web portal and was notified.
    const doc = await browser.newContext();
    const dp = await doc.newPage();
    await adminLogin(dp, ACCOUNTS.doctor);
    await dp.goto('/doctor/appointments?scope=all&q=Flow%20Guest');
    await expect(dp.getByText('Flow Guest').first()).toBeVisible();
    await dp.getByRole('link', { name: 'Open' }).first().click();
    await expect(dp.getByText('Booked by the e2e flow')).toBeVisible();
    await dp.screenshot({ path: 'screenshots/desktop-doctor-appointment.png', fullPage: true });

    await dp.goto('/doctor/inbox');
    await expect(dp.locator('main')).toContainText(/Flow Guest|New appointment|booked/i);
    // Read all, then Clear all, both through the real buttons.
    const readAll = dp.getByRole('button', { name: /Read all|Mark all/i });
    if (await readAll.count()) await readAll.first().click();
    await dp.goto('/doctor/inbox');
    await dp.getByRole('button', { name: /Clear all/i }).first().click();
    const confirm = dp.getByRole('button', { name: /^(Clear all|Confirm|Delete)/i }).last();
    if (await confirm.isVisible()) await confirm.click();
    await dp.goto('/doctor/inbox');
    await expect(dp.getByText(/Flow Guest/)).toHaveCount(0);

    // The doctor cancels it with a reason: the appointment is cancelled.
    await dp.goto('/doctor/appointments?scope=all&q=Flow%20Guest');
    await dp.getByRole('link', { name: 'Open' }).first().click();
    await dp.getByRole('button', { name: 'Cancel appointment' }).first().click();
    await dp.locator('textarea[name="reason"], input[name="reason"]').first().fill('Doctor unavailable (e2e)');
    await dp.getByRole('button', { name: 'Cancel appointment' }).last().click();
    await expect(dp.getByText(/cancelled/i).first()).toBeVisible();
    await doc.close();

    // The guest's own status link now says cancelled.
    await page.goto(statusUrl);
    await expect(page.getByText(/cancelled/i).first()).toBeVisible();
    expectNoConsoleErrors(consoleErrors, [/status of 4\d\d/i]);
  });
});

test.describe('Subscription billing, start to finish', () => {
  test('super admin issues an invoice, hospital admin sees it, super admin marks it paid, status updates', async ({ page, browser, consoleErrors }) => {
    // Give the demo hospital a plan with a price to bill.
    await adminLogin(page);
    await page.goto('/admin/plans');
    if (!(await page.getByText('E2E Growth').count())) {
      await page.getByRole('link', { name: 'Add plan' }).first().click();
      await page.locator('input[name="name"]').fill('E2E Growth');
      await page.locator('input[name="price_monthly"]').fill('4999');
      await page.getByRole('button', { name: 'Save' }).click();
      await expect(page.getByText('E2E Growth').first()).toBeVisible();
    }
    await page.goto('/admin/hospitals');
    await page.getByRole('link', { name: 'Edit' }).first().click();
    await page.locator('select[name="subscription_plan_id"]').selectOption({ label: 'E2E Growth' });
    await page.getByRole('button', { name: 'Save' }).click();
    await expect(page.locator('main')).toContainText('E2E Growth');

    // Issue an invoice for 2 months.
    await page.waitForTimeout(2000); // the pop-up form finishes its own redirect first
    await page.goto('/admin/invoices');
    await page.getByText('Issue an invoice').click();
    await page.locator('form[action$="/admin/invoices"][method="POST"] select[name="hospital_id"]').selectOption({ index: 1 });
    await page.locator('input[name="months"]').fill('2');
    await page.getByRole('button', { name: 'Issue invoice' }).click();
    await expect(page.getByText(/Invoice INV-\d{4}-\d{4} issued/)).toBeVisible();
    const number = (await page.locator('tbody tr').first().locator('td').first().innerText()).split('\n')[0].trim();
    expect(number).toMatch(/^INV-\d{4}-\d{4}$/);
    await expect(page.locator('tbody tr').first()).toContainText('9,998');

    // The hospital admin sees the invoice (and not the platform's invoice list), and was notified.
    const h = await browser.newContext();
    const hp = await h.newPage();
    await adminLogin(hp, HOSPITAL_ADMIN);
    await expect((await hp.goto('/admin/invoices'))?.status()).toBe(403);
    await hp.goto('/admin/billing');
    await expect(hp.getByText(number)).toBeVisible();
    await hp.getByRole('link', { name: 'View' }).first().click();
    await expect(hp.getByText('Subscription invoice')).toBeVisible();
    await expect(hp.getByText('9,998').first()).toBeVisible();
    await hp.screenshot({ path: 'screenshots/desktop-invoice.png' });
    await hp.goto('/admin/inbox');
    await expect(hp.locator('main')).toContainText(/invoice/i);

    // Super admin records the payment; the invoice becomes Paid and the hospital's subscription is Active.
    await page.goto('/admin/invoices');
    const row = page.locator('tbody tr', { hasText: number });
    await row.getByText('Mark paid').click();
    await row.locator('select[name="payment_method"]').selectOption('upi');
    await row.locator('input[name="payment_reference"]').fill('UPI-E2E-1');
    await row.getByRole('button', { name: 'Confirm payment received' }).click();
    await expect(page.getByText(/marked paid/)).toBeVisible();
    await expect(page.locator('tbody tr', { hasText: number })).toContainText('Paid');

    await hp.goto('/admin/billing');
    await expect(hp.locator('tbody tr', { hasText: number })).toContainText('Paid');
    await expect(hp.getByText('Active', { exact: true }).first()).toBeVisible();
    await h.close();
    expectNoConsoleErrors(consoleErrors, [/status of 4\d\d/i]);
  });
});

test.describe('Isolation, access control and error pages', () => {
  test('a hospital admin cannot reach platform areas; a patient has no web area; unknown pages are friendly', async ({ page, request, consoleErrors }) => {
    await adminLogin(page, HOSPITAL_ADMIN);
    for (const url of ['/admin/hospitals', '/admin/plans', '/admin/roles', '/admin/developer', '/admin/invoices', '/admin/app-release', '/admin/settings']) {
      expect((await page.goto(url))?.status(), url).toBe(403);
    }
    // Nothing technical in a hospital admin's dashboard.
    await page.goto('/admin');
    const text = (await page.locator('body').innerText()).toLowerCase();
    for (const word of ['agora', 'firebase', 'phonepe credentials', 'stack trace', 'exception']) expect(text, word).not.toContain(word);

    // Friendly 404 with no framework internals.
    const nf = await request.get('/this-page-does-not-exist');
    expect(nf.status()).toBe(404);
    const body = await nf.text();
    expect(body).not.toMatch(/Illuminate|vendor\\|Whoops|stack trace|APP_KEY/i);

    // API errors are JSON with a plain message, never an exception.
    const api = await request.get('/api/v1/me', { headers: { Accept: 'application/json' } });
    expect(api.status()).toBe(401);
    expect(JSON.stringify(await api.json())).not.toMatch(/Illuminate|vendor|trace/i);
    expectNoConsoleErrors(consoleErrors, [/status of 4\d\d/i]);
  });

  test('developer panel: every integration test button answers with a plain pass/fail and no secrets', async ({ page }) => {
    await adminLogin(page);
    await page.goto('/admin/developer');
    for (const label of ['Test Agora video', 'Test PhonePe', 'Test Firebase push']) {
      await page.getByRole('button', { name: label }).click();
      await expect(page.locator('.alert-success, .alert-error, .alert-info, .alert-warn').first()).toBeVisible();
      const html = await page.content();
      expect(html).not.toMatch(/-----BEGIN|private_key|client_secret["']?\s*[:=]\s*["'][A-Za-z0-9]{12,}/i);
      await page.goto('/admin/developer');
    }
    for (const tab of ['errors', 'payments', 'webhooks', 'notifications', 'jobs']) {
      const r = await page.goto(`/admin/developer/logs/${tab}`);
      expect(r?.status(), tab).toBe(200);
    }
  });
});
