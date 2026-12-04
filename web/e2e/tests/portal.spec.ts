import { test, expect, adminLogin, expectNoConsoleErrors, firstDoctorPath, noHorizontalOverflow, ACCOUNTS } from './helpers';

// Desktop project: the doctor web portal, the staff security / billing pages and the guest booking flow up to the email code.
// (The email code itself goes to the mail log, so the last step, entering it and paying with PhonePe, is covered by PHPUnit.)

test.describe('Doctor web portal', () => {
  test('a doctor signs in at the staff login and lands on their own dashboard', async ({ page, consoleErrors }) => {
    await adminLogin(page, ACCOUNTS.doctor);
    await expect(page).toHaveURL(/\/doctor$/);
    await expect(page.getByRole('heading', { level: 1 })).toContainText('Welcome');
    await expect(page.getByText('Upcoming', { exact: true }).first()).toBeVisible();
    await noHorizontalOverflow(page);

    const nav = page.locator('#sidebar nav');
    for (const label of ['Appointments', 'Reports', 'Availability']) {
      await expect(nav.getByRole('link', { name: label })).toBeVisible();
    }
    // Admin-only menus are not offered to a doctor.
    await expect(nav.getByRole('link', { name: 'Hospitals' })).toHaveCount(0);
    await expect(nav.getByRole('link', { name: 'Developer' })).toHaveCount(0);

    for (const [path, heading] of [['/doctor/appointments', 'My appointments'], ['/doctor/reports', 'Consultation reports'], ['/doctor/inbox', 'Notifications']] as const) {
      await page.goto(path);
      await expect(page.locator('main h1').first()).toContainText(heading);
      await noHorizontalOverflow(page);
    }
    await page.screenshot({ path: 'screenshots/desktop-doctor-portal.png' });
    expectNoConsoleErrors(consoleErrors);
  });

  test('a doctor cannot open the admin console and is signed out cleanly', async ({ page }) => {
    await adminLogin(page, ACCOUNTS.doctor);
    const r = await page.goto('/admin');
    expect(r?.status()).toBe(403);

    await page.goto('/doctor');
    await page.getByRole('button', { name: 'Sign out' }).first().click();
    await expect(page).toHaveURL(/\/admin\/login/);
    await page.goto('/doctor');
    await expect(page).toHaveURL(/\/admin\/login/);
  });
});

test.describe('Sign in with Google / Microsoft', () => {
  test('the staff login offers both; with no provider configured the click explains itself instead of failing', async ({ page, consoleErrors }) => {
    await page.goto('/admin/login');
    await expect(page.locator('a[data-social="google"]')).toBeVisible();
    await expect(page.locator('a[data-social="microsoft"]')).toBeVisible();
    await noHorizontalOverflow(page);
    await page.screenshot({ path: 'screenshots/desktop-admin-login-social.png' });

    await page.locator('a[data-social="google"]').click();
    await expect(page).toHaveURL(/\/admin\/login/);
    await expect(page.getByText(/not available right now/i)).toBeVisible();
    await page.locator('a[data-social="microsoft"]').click();
    await expect(page.getByText(/not available right now/i)).toBeVisible();
    expectNoConsoleErrors(consoleErrors);
  });

  test('the home page hero has no slide arrows or dots', async ({ page }) => {
    await page.goto('/');
    await expect(page.getByRole('region', { name: 'Engal Doctor highlights' })).toBeVisible();
    await expect(page.getByRole('button', { name: /Previous slide|Next slide/ })).toHaveCount(0);
    await expect(page.getByRole('tab')).toHaveCount(0); // the hero is one fixed composition: no slide dots either
  });
});

test.describe('Staff security and billing pages', () => {
  test('the security page starts two-step set-up and shows a setup key (nothing is switched on until a code is verified)', async ({ page, consoleErrors }) => {
    await adminLogin(page);
    await page.goto('/account/security');
    await expect(page.locator('main h1').first()).toContainText('Security');
    // A started-but-unconfirmed set-up from an earlier run is still just a pending secret, so both states are valid here.
    const start = page.getByRole('button', { name: 'Set up two-step verification' });
    if (await start.isVisible()) await start.click();
    await expect(page.locator('[data-mfa-secret]')).toBeVisible();
    await page.locator('input[name="code"]').fill('000000');
    await page.getByRole('button', { name: 'Turn on' }).click();
    await expect(page.getByText('That code is not right')).toBeVisible();
    expectNoConsoleErrors(consoleErrors);
  });

  test('the platform administrator sees subscription invoices', async ({ page }) => {
    await adminLogin(page);
    await page.goto('/admin/invoices');
    await expect(page.locator('main h1').first()).toContainText('Subscription invoices');
    await expect(page.getByText('Issue an invoice')).toBeVisible();
    await noHorizontalOverflow(page);
  });

  test('the developer panel shows the hourly error charts', async ({ page }) => {
    await adminLogin(page);
    await page.goto('/admin/developer');
    await expect(page.getByText('Server errors per hour')).toBeVisible();
  });
});

test.describe('Booking as a guest', () => {
  test('pick a slot, enter details, and reach the email-code step; a wrong code gets a friendly message', async ({ page, consoleErrors }) => {
    const doctorPath = await firstDoctorPath(page);
    await page.goto(doctorPath);

    const dates = page.getByRole('listbox', { name: 'Available dates' });
    await expect(dates).toBeVisible();
    await dates.getByRole('option').first().click();
    const times = page.getByRole('listbox', { name: 'Available times' });
    await expect(times.getByRole('option').first()).toBeVisible();
    await times.getByRole('option').first().click();
    await page.getByRole('button', { name: 'Continue' }).click();

    await expect(page).toHaveURL(/\/book\/details/);
    await expect(page.getByRole('heading', { name: 'Your details' })).toBeVisible();

    // The terms must be accepted.
    await page.getByLabel('Full name').fill('Guest Tester');
    await page.getByLabel('Email', { exact: false }).first().fill('guest.tester@example.com');
    await page.getByRole('button', { name: 'Send me a code' }).click();
    await expect(page.getByText('You need to accept the terms to book.')).toBeVisible();

    await page.getByLabel('Full name').fill('Guest Tester');
    await page.getByLabel('Email', { exact: false }).first().fill('guest.tester@example.com');
    await page.locator('input[name="accept_terms"]').check();
    await page.getByRole('button', { name: 'Send me a code' }).click();

    await expect(page).toHaveURL(/\/book\/verify/);
    await expect(page.getByRole('heading', { name: 'Enter your code' })).toBeVisible();
    await expect(page.locator('main strong', { hasText: 'guest.tester@example.com' })).toBeVisible();
    await page.locator('#code').fill('000000');
    await page.getByRole('button', { name: 'Confirm booking' }).click();
    await expect(page.locator('.field-error')).toContainText(/code/i);
    await noHorizontalOverflow(page);
    expectNoConsoleErrors(consoleErrors, [/status of 4\d\d/i]);
  });

  test('a booking page cannot be opened without its signed link', async ({ request }) => {
    const r = await request.get('/booking/1', { maxRedirects: 0 });
    expect([403, 404]).toContain(r.status());
  });
});
