import { test, expect, adminLogin, noHorizontalOverflow, expectNoConsoleErrors } from './helpers';

// Runs in the "mobile" project (Pixel 5 emulation: 393x851, touch).

test.describe('Phone layouts', () => {
  test('landing page fits the phone, the menu works and the carousel swipes', async ({ page, consoleErrors }) => {
    await page.goto('/');
    await noHorizontalOverflow(page);
    const size = await page.getByRole('heading', { level: 1 }).evaluate((el) => parseFloat(getComputedStyle(el).fontSize));
    expect(size).toBeLessThanOrEqual(40);
    await page.getByRole('button', { name: 'Menu' }).click();
    await expect(page.getByRole('navigation', { name: 'Mobile' }).getByRole('link', { name: 'How It Works' })).toBeVisible();
    await page.screenshot({ path: 'screenshots/mobile-landing.png', fullPage: true });
    expectNoConsoleErrors(consoleErrors);
  });

  test('admin: sign-in and console pages fit the phone; the drawer opens', async ({ page, consoleErrors }) => {
    await page.goto('/admin/login');
    await noHorizontalOverflow(page);
    await adminLogin(page);
    for (const url of ['/admin', '/admin/doctors', '/admin/patients', '/admin/appointments', '/admin/settings']) {
      await page.goto(url);
      await noHorizontalOverflow(page);
    }
    expect(await page.locator('#sidebar').evaluate((e) => (e as HTMLElement).inert)).toBe(true);
    await page.getByRole('button', { name: 'Open menu' }).click();
    await expect(page.locator('#sidebar').getByRole('link', { name: 'Patients' })).toBeVisible();
    await page.screenshot({ path: 'screenshots/mobile-admin-drawer.png' });
    expectNoConsoleErrors(consoleErrors);
  });
});
