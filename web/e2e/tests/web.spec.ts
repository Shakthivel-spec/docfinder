import { test, expect, adminLogin, noHorizontalOverflow, expectNoConsoleErrors, firstDoctorPath, revealAll, ACCOUNTS } from './helpers';

// Desktop project. The website: public landing + doctor search + patient booking, and the admin console.
// Doctors sign in here too (see portal.spec.ts); patients book as guests or use the app.

test.describe('Landing page', () => {
  test('shows the hero, navigation, live sections and no doctor login', async ({ page, consoleErrors }) => {
    await page.goto('/');
    await expect(page.getByRole('heading', { level: 1 })).toContainText('Consult Expert Doctors');
    const nav = page.getByRole('navigation', { name: 'Main' });
    for (const label of ['Home', 'Find Doctors', 'Specialities', 'How It Works', 'About Us', 'Contact']) {
      await expect(nav.getByRole('link', { name: label })).toBeVisible();
    }
    await expect(page.getByRole('banner').getByRole('link', { name: /Admin Login/ })).toBeVisible();
    await expect(page.getByText(/doctor login/i)).toHaveCount(0);
    for (const heading of ['Find the Right Doctor for You', 'Popular Specialities', 'Featured Doctors', 'How It Works', 'Online Video Consultation', 'Why Choose Doctor Around?', 'Frequently Asked Questions']) {
      await expect(page.getByRole('heading', { name: heading, exact: true })).toBeVisible();
    }
    await expect(page.getByText('What Our Patients Say')).toHaveCount(0); // hidden until real quotes are configured
    await noHorizontalOverflow(page);
    await revealAll(page);
    await page.screenshot({ path: 'screenshots/desktop-landing.png', fullPage: true });
    expectNoConsoleErrors(consoleErrors);
  });

  test('header stays sticky and section links scroll to their section', async ({ page }) => {
    await page.goto('/');
    await page.getByRole('navigation', { name: 'Main' }).getByRole('link', { name: 'How It Works' }).click();
    await expect(page).toHaveURL(/#how$/);
    await page.waitForTimeout(800); // smooth scroll
    const header = await page.getByRole('banner').boundingBox();
    expect(header?.y).toBeLessThanOrEqual(1);
    await expect(page.locator('#how')).toBeInViewport();
  });

  test('hero carousel: dots, no arrow buttons, and automatic sliding', async ({ page }) => {
    await page.goto('/');
    const carousel = page.getByRole('region', { name: 'Doctor Around highlights' });
    // Each slide = one photo pane + one text pane (headline, description, CTAs). Only the active pair is visible.
    const photos = carousel.locator('.hero-img');
    const texts = carousel.locator('.hero-text');
    await expect(photos).toHaveCount(4);
    await expect(texts).toHaveCount(4);
    const visibleIndex = () => photos.evaluateAll((els) => els.findIndex((e) => getComputedStyle(e).visibility === 'visible' && getComputedStyle(e).opacity === '1'));
    const headline = () => texts.evaluateAll((els) => (els.find((e) => getComputedStyle(e).visibility === 'visible' && getComputedStyle(e).opacity === '1')?.querySelector('h1, h2') as HTMLElement | undefined)?.innerText ?? '');
    await expect.poll(visibleIndex).toBe(0);
    await expect.poll(headline).toContain('Consult Expert Doctors');

    // No < > arrow buttons on the home page: the dots are the only manual control.
    await expect(page.getByRole('button', { name: /Previous slide|Next slide/ })).toHaveCount(0);
    await expect(carousel.getByRole('tab')).toHaveCount(4);
    await carousel.getByRole('tab', { name: 'Slide 2' }).click();
    await expect.poll(visibleIndex).toBe(1);
    await expect.poll(headline).toContain('Find the Right Specialist');
    await carousel.getByRole('tab', { name: 'Slide 4' }).click();
    await expect.poll(visibleIndex).toBe(3);

    // Every slide image really loaded (no broken URLs) and each slide has its own photo: four distinct files.
    const sources = [...new Set(await carousel.locator('img').evaluateAll((imgs) => (imgs as HTMLImageElement[]).map((i) => i.src)))];
    expect(sources).toHaveLength(4);
    for (const src of sources) expect((await page.request.get(src)).status(), src).toBe(200);

    // Automatic sliding: moves on by itself while the pointer is away.
    await page.mouse.move(5, 5);
    const before = await visibleIndex();
    await expect.poll(visibleIndex, { timeout: 12_000 }).not.toBe(before);
  });

  test('FAQ opens', async ({ page }) => {
    await page.goto('/');
    await page.getByText('Can I consult a doctor online?').click();
    await expect(page.locator('#faq').getByText(/mobile app/).first()).toBeVisible();
  });

  test('hero has the text on the left and the photo slider on the right (desktop)', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto('/');
    await page.waitForTimeout(1200); // entrance animation
    const text = (await page.getByRole('heading', { level: 1 }).boundingBox())!;
    const photo = (await page.locator('#top .hero-img img').first().boundingBox())!;
    expect(photo.x, 'photo is to the right of the headline').toBeGreaterThan(text.x + 300);
  });

  test('specialities row, featured doctors and their "view all" links', async ({ page }) => {
    await page.goto('/');
    const specialities = page.locator('#specialties');
    expect(await specialities.getByRole('link').count()).toBeGreaterThan(1);
    await expect(specialities.getByRole('link', { name: /View All Specialities/ })).toBeVisible();
    const doctors = page.locator('#doctors');
    await expect(doctors.getByRole('link', { name: 'Book Appointment' }).first()).toBeVisible();
    await expect(doctors.getByRole('link', { name: /View All Doctors/ })).toBeVisible();
  });

  test('hero search leads to filtered results', async ({ page }) => {
    await page.goto('/');
    await page.locator('#hero-spec').selectOption({ index: 1 });
    await page.getByRole('button', { name: 'Search' }).click();
    await expect(page).toHaveURL(/\/doctors\?.*specialty_id=\d+/);
    await expect(page.getByRole('heading', { name: 'Find a doctor' })).toBeVisible();
  });
});

test.describe('What the website offers patients and doctors', () => {
  test('doctor page offers booking as a guest (no account) and still points to the app', async ({ page }) => {
    const doctorPath = await firstDoctorPath(page);
    await page.goto(doctorPath);
    await expect(page.getByRole('listbox', { name: 'Available dates' })).toBeVisible();
    await expect(page.getByText(/being prepared for release|Download for|Get the app/i).first()).toBeVisible();
  });

  test('there is no patient sign-in, registration or my-appointments on the web, and the doctor area needs a sign-in', async ({ request, page }) => {
    for (const url of ['/register', '/my/appointments', '/book/review', '/patient', '/appointments/1/room']) {
      expect((await request.get(url)).status(), url).toBe(404);
    }
    for (const url of ['/doctor', '/doctor/appointments', '/doctor/reports']) {
      const r = await request.get(url, { maxRedirects: 0 });
      expect(r.status(), url).toBe(302);
      expect(r.headers()['location'], url).toContain('/admin/login');
    }
    await page.goto('/login'); // old links land on the staff sign-in
    await expect(page).toHaveURL(/\/admin\/login/);
  });
});
test.describe('Admin console', () => {
  test('admin login page renders and rejects a patient account', async ({ page }) => {
    await page.goto('/admin/login');
    await expect(page.getByRole('heading', { name: 'Welcome Back!' })).toBeVisible();
    await page.screenshot({ path: 'screenshots/desktop-admin-login.png' });
    await adminLogin(page, ACCOUNTS.patient);
    await expect(page).toHaveURL(/\/admin\/login/);
    await expect(page.getByText('These credentials do not match our records.')).toBeVisible();
  });

  test('signs in, every menu page renders without console errors', async ({ page, consoleErrors }) => {
    await adminLogin(page);
    await expect(page).toHaveURL(/\/admin$/);
    const links = await page.locator('#sidebar nav a').evaluateAll((as) => as.map((a) => (a as HTMLAnchorElement).pathname));
    expect(links.length).toBeGreaterThanOrEqual(8);
    for (const path of links) {
      await page.goto(path);
      await expect(page.locator('main h1').first()).toBeVisible();
      await noHorizontalOverflow(page);
    }
    await page.goto('/admin');
    await page.screenshot({ path: 'screenshots/desktop-admin-dashboard.png', fullPage: true });
    await page.goto('/admin/patients');
    await page.screenshot({ path: 'screenshots/desktop-admin-patients.png' });
    expectNoConsoleErrors(consoleErrors);
  });

  test('admin adds a patient, who is invited (no password) and shown as Invited', async ({ page }) => {
    await adminLogin(page);
    const email = `walkin.${Date.now()}@example.com`;
    await page.goto('/admin/patients/create');
    await page.locator('#f-name').fill('Walk In Patient');
    await page.locator('#f-email').fill(email);
    await page.getByRole('button', { name: /Add patient/ }).click();
    await expect(page.getByText(/invitation email was sent/)).toBeVisible();
    await expect(page.getByText('Invited').first()).toBeVisible();
  });

  test('signing out returns to the staff sign-in', async ({ page }) => {
    await adminLogin(page);
    await page.locator('form[action$="/logout"] button').first().evaluate((b: HTMLElement) => (b.closest('form') as HTMLFormElement).submit());
    await expect(page).toHaveURL(/\/admin\/login/);
    await page.goto('/admin');
    await expect(page).toHaveURL(/\/admin\/login/);
  });
});
