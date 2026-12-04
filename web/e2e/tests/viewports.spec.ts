import { test, expect, noHorizontalOverflow, expectNoConsoleErrors, firstDoctorPath, adminLogin, revealAll } from './helpers';

// The nine required viewports. Each public page must fit without horizontal scroll, show its key content and
// not log console errors; the landing hero must stack on narrow screens and the nav must become a menu.

const VIEWPORTS = [
  { name: '1920x1080', width: 1920, height: 1080 },
  { name: '1600x900', width: 1600, height: 900 },
  { name: '1440x900', width: 1440, height: 900 },
  { name: '1366x768', width: 1366, height: 768 },
  { name: '1280x720', width: 1280, height: 720 },
  { name: '1024x768', width: 1024, height: 768 },
  { name: '768x1024', width: 768, height: 1024 },
  { name: '390x844', width: 390, height: 844 },
  { name: '360x800', width: 360, height: 800 },
];

for (const vp of VIEWPORTS) {
  test.describe(`viewport ${vp.name}`, () => {
    test.use({ viewport: { width: vp.width, height: vp.height } });

    test('landing, doctors, profile and admin login fit', async ({ page, consoleErrors }) => {
      await page.goto('/');
      await noHorizontalOverflow(page);
      await expect(page.getByRole('heading', { level: 1 })).toBeVisible();

      const desktopNav = page.getByRole('navigation', { name: 'Main' });
      const menuButton = page.getByRole('button', { name: 'Menu' });
      if (vp.width >= 1024) {
        await expect(desktopNav).toBeVisible();
        await expect(menuButton).toBeHidden();
      } else {
        await expect(desktopNav).toBeHidden();
        await expect(menuButton).toBeVisible();
        expect((await menuButton.boundingBox())!.width).toBeGreaterThanOrEqual(44); // touch target
        await menuButton.click();
        await expect(page.getByRole('navigation', { name: 'Mobile' }).getByRole('link', { name: 'Find Doctors' })).toBeVisible();
        await page.getByRole('button', { name: 'Menu' }).click();
      }

      // Hero: text and carousel side by side from lg, stacked below it. (Wait for the slide-in animation to settle.)
      await page.waitForTimeout(1300);
      // The hero spans the whole width and the headline sits inside it.
      const text = await page.getByRole('heading', { level: 1 }).boundingBox();
      const slider = await page.getByRole('region', { name: 'Engal Doctor highlights' }).boundingBox();
      expect(slider!.width).toBeGreaterThanOrEqual(vp.width - 20);
      expect(slider!.height).toBeGreaterThanOrEqual(400);
      expect(text!.x).toBeGreaterThanOrEqual(slider!.x);
      expect(text!.x + text!.width).toBeLessThanOrEqual(slider!.x + slider!.width);
      expect(text!.y + text!.height).toBeLessThanOrEqual(slider!.y + slider!.height);
      await revealAll(page);
      await page.screenshot({ path: `screenshots/vp-${vp.name}-landing.png`, fullPage: true });

      await page.goto('/doctors');
      await noHorizontalOverflow(page);
      await expect(page.getByRole('button', { name: 'Search' })).toBeVisible();

      const doctor = await firstDoctorPath(page);
      await page.goto(doctor);
      await noHorizontalOverflow(page);
      await expect(page.getByRole('heading', { name: 'Book an appointment' })).toBeVisible();
      await page.screenshot({ path: `screenshots/vp-${vp.name}-profile.png`, fullPage: true });

      for (const url of ['/admin/login']) {
        await page.goto(url);
        await noHorizontalOverflow(page);
        await expect(page.getByRole('button', { name: 'Sign in' })).toBeVisible();
        const button = await page.getByRole('button', { name: 'Sign in' }).boundingBox();
        expect(button!.height).toBeGreaterThanOrEqual(44);
      }
      await page.screenshot({ path: `screenshots/vp-${vp.name}-login.png` });
      expectNoConsoleErrors(consoleErrors);
    });
  });
}

test.describe('admin console at the extremes', () => {
  for (const vp of [VIEWPORTS[0], VIEWPORTS[5], VIEWPORTS[8]]) {
    test(`admin pages fit at ${vp.name}`, async ({ page, consoleErrors }) => {
      await page.setViewportSize({ width: vp.width, height: vp.height });
      await adminLogin(page);
      for (const url of ['/admin', '/admin/doctors', '/admin/patients', '/admin/appointments', '/admin/settings']) {
        await page.goto(url);
        await noHorizontalOverflow(page);
      }
      await page.goto('/admin');
      await page.screenshot({ path: `screenshots/vp-${vp.name}-admin.png` });
      expectNoConsoleErrors(consoleErrors);
    });
  }
});

// Sign-in pages must fit the window on desktop-sized screens: no vertical scrollbar.
for (const vp of [{ width: 1920, height: 880 }, { width: 1536, height: 680 }, { width: 1366, height: 620 }, { width: 1280, height: 590 }, { width: 1280, height: 560 }, { width: 1024, height: 600 }]) {
  test(`sign-in pages do not scroll at ${vp.width}x${vp.height}`, async ({ page }) => {
    await page.setViewportSize(vp);
    for (const url of ['/admin/login', '/forgot-password']) {
      await page.goto(url);
      const { scrollH, clientH } = await page.evaluate(() => ({ scrollH: document.documentElement.scrollHeight, clientH: document.documentElement.clientHeight }));
      expect(scrollH, `${url} is ${scrollH}px tall in a ${clientH}px window`).toBeLessThanOrEqual(clientH + 1);
      // Nothing is cut or overlapped: the form card ends above the footer line and inside the window.
      const card = await page.locator('main#main > div').boundingBox();
      const foot = await page.locator('footer').boundingBox();
      expect(card!.y, `${url}: card starts below the header`).toBeGreaterThanOrEqual(0);
      expect(card!.y + card!.height, `${url}: card bottom ${Math.round(card!.y + card!.height)} vs footer top ${Math.round(foot!.y)}`).toBeLessThanOrEqual(foot!.y + 1);
    }
  });
}

// Every hero image (portrait, brand mark) really loads, at the common desktop sizes.
for (const vp of [{ width: 1920, height: 880 }, { width: 1440, height: 900 }, { width: 1280, height: 600 }, { width: 1024, height: 768 }]) {
  test(`hero images load at ${vp.width}x${vp.height}`, async ({ page }) => {
    await page.setViewportSize(vp);
    await page.goto('/');
    await page.waitForLoadState('networkidle');
    const shots = await page.locator('#top img').evaluateAll((imgs) => (imgs as HTMLImageElement[]).map((i) => ({ src: i.src.split('/').pop(), natural: i.naturalWidth })));
    expect(shots.length).toBeGreaterThanOrEqual(1);
    for (const s of shots) expect(s.natural, `${s.src} loaded`).toBeGreaterThan(0);
  });
}

// The main call to action is visible without scrolling on short laptop screens.
for (const vp of [{ width: 1920, height: 880 }, { width: 1536, height: 680 }, { width: 1366, height: 620 }, { width: 1280, height: 590 }, { width: 1280, height: 560 }]) {
  test(`hero call to action is in view at ${vp.width}x${vp.height}`, async ({ page }) => {
    await page.setViewportSize(vp);
    await page.goto('/');
    const cta = await page.getByRole('link', { name: /Book an Appointment/ }).first().boundingBox();
    expect(cta!.y + cta!.height).toBeLessThanOrEqual(vp.height);
  });
}

// Nothing in the hero may collide: the live numbers sit above the quick cards and the search bar, and the doctor portrait stays beside the
// headline (not under it) on desktop.
for (const vp of [{ width: 1920, height: 1080 }, { width: 1366, height: 768 }, { width: 1280, height: 720 }, { width: 1280, height: 560 }]) {
  test(`hero content does not collide at ${vp.width}x${vp.height}`, async ({ page }) => {
    await page.setViewportSize(vp);
    await page.goto('/');
    await page.waitForTimeout(900);
    const stats = (await page.locator('#top ul[aria-label="At a glance"]').boundingBox())!;
    const cards = (await page.locator('#top ul[aria-label="Quick actions"]').boundingBox())!;
    const search = (await page.locator('#top form').boundingBox())!;
    const text = (await page.locator('#top h1').boundingBox())!;
    expect(stats.y + stats.height, 'stats end above the quick cards').toBeLessThanOrEqual(cards.y);
    expect(cards.y + cards.height, 'quick cards end above the search bar').toBeLessThanOrEqual(search.y);
    const photo = (await page.locator('#top .hero-photo').boundingBox())!;
    expect(photo.x + photo.width, 'the photo reaches the right edge of the window').toBeGreaterThanOrEqual(vp.width - 2);
    expect(text.x + text.width, 'the headline stays within its left column').toBeLessThanOrEqual(photo.x + photo.width * 0.6);
  });
}

// Admin login: two columns on desktop, never a scrollbar on short laptop windows, usable on phones.
for (const vp of [{ width: 1920, height: 1080 }, { width: 1366, height: 768 }, { width: 1366, height: 650 }, { width: 1280, height: 590 }]) {
  test(`admin login fits without scrolling at ${vp.width}x${vp.height}`, async ({ page }) => {
    await page.setViewportSize(vp);
    await page.goto('/admin/login');
    await expect(page.getByRole('heading', { name: 'Welcome Back!' })).toBeVisible();
    const sizes = await page.evaluate(() => ({ sh: document.documentElement.scrollHeight, ih: innerHeight, sw: document.documentElement.scrollWidth, iw: innerWidth }));
    expect(sizes.sh, 'no vertical scrollbar').toBeLessThanOrEqual(sizes.ih);
    expect(sizes.sw, 'no horizontal scrollbar').toBeLessThanOrEqual(sizes.iw);
    const form = (await page.getByRole('button', { name: 'Sign In' }).boundingBox())!;
    const photo = (await page.locator('body > div.fixed img').nth(1).boundingBox())!;
    expect(photo.x, 'photo panel is right of the form').toBeGreaterThan(form.x + form.width);
    expect(form.y + form.height, 'sign-in button is inside the window').toBeLessThanOrEqual(vp.height);
    for (const text of ['Remember Me', 'Forgot Password?', 'Secure Admin Access', 'Protected Healthcare Platform', 'Trusted Healthcare Management']) {
      await expect(page.getByText(text).first()).toBeVisible();
    }
  });
}

test('admin login keeps validation and the forgot-password link working on a phone', async ({ page }) => {
  await page.setViewportSize({ width: 360, height: 640 });
  await page.goto('/admin/login');
  await page.getByRole('button', { name: 'Sign In' }).click(); // empty submit: native required validation stops it
  await expect(page).toHaveURL(/\/admin\/login$/);
  await page.getByLabel('Email Address').fill('nobody@example.com');
  await page.locator('input[name="password"]').fill('wrong-password-1');
  await page.getByRole('button', { name: 'Sign In' }).click();
  await expect(page.getByText('These credentials do not match our records.')).toBeVisible();
  await page.getByRole('link', { name: 'Forgot Password?' }).click();
  await expect(page).toHaveURL(/forgot-password/);
  await expect(page.getByRole('heading', { name: 'Forgot your password?' })).toBeVisible();
});

// The arch portrait and the lungs art on the home hero must stay fully inside the window.
for (const width of [1024, 1280, 1366, 1536, 1920]) {
  test(`hero photo and lungs stay inside the window at ${width}px`, async ({ page }) => {
    await page.setViewportSize({ width, height: 800 });
    await page.goto('/');
    await page.waitForTimeout(600);
    const box = (await page.locator('#top .hero-photo').boundingBox())!;
    expect(box.x, 'photo left edge').toBeGreaterThanOrEqual(0);
    expect(box.x + box.width, 'photo right edge').toBeLessThanOrEqual(width + 1);
    if (width >= 1280) {
      const lungs = (await page.locator('#top svg[viewBox="0 0 400 460"]').boundingBox())!;
      expect(lungs.x + lungs.width, 'lungs right edge').toBeLessThanOrEqual(width);
    }
  });
}
