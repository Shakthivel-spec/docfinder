import { test as base, expect, type Page } from '@playwright/test';

export const PASSWORD = process.env.E2E_PASSWORD ?? 'E2e-Password-123!';

export const ACCOUNTS = {
  patient: 'priya@doctorapp.test',
  patient2: 'arjun@doctorapp.test',
  doctor: 'asha@doctorapp.test',
  admin: 'admin@doctorapp.test',
};

/** Collects console errors and uncaught page errors so a test can assert on them. */
export const test = base.extend<{ consoleErrors: string[] }>({
  consoleErrors: [
    async ({ page }, use) => {
      const errors: string[] = [];
      page.on('pageerror', (e) => errors.push(`pageerror: ${e.message}`));
      page.on('console', (m) => {
        if (m.type() === 'error') errors.push(`console: ${m.text()}`);
      });
      await use(errors);
    },
    { auto: true },
  ],
});
export { expect };

async function signIn(page: Page, path: string, email: string, password: string) {
  await page.goto(path);
  await page.getByLabel('Email address').fill(email);
  await page.locator('input[name="password"]').fill(password);
  const [response] = await Promise.all([
    page.waitForResponse((r) => r.url().endsWith(path) && r.request().method() === 'POST'),
    page.getByRole('button', { name: 'Sign in' }).click(),
  ]);
  if (response.status() === 429) {
    const retryAfter = parseInt(response.headers()['retry-after'] || '5', 10);
    await page.waitForTimeout((retryAfter + 1) * 1000);
    await signIn(page, path, email, password);
  }
}

/** Staff sign-in at /admin/login. */
export const adminLogin = (page: Page, email = ACCOUNTS.admin, password = PASSWORD) => signIn(page, '/admin/login', email, password);

/** Patient sign-in at /login (the only other web sign-in; there is none for doctors). */
export const patientLogin = (page: Page, email = ACCOUNTS.patient, password = PASSWORD) => signIn(page, '/login', email, password);

export function expectNoConsoleErrors(errors: string[], allow: RegExp[] = []) {
  const allowed = [/status of 429/i, ...allow];
  const real = errors.filter((e) => !allowed.some((re) => re.test(e)));
  expect(real, `console errors:\n${real.join('\n')}`).toEqual([]);
}

export async function noHorizontalOverflow(page: Page) {
  const { scroll, inner } = await page.evaluate(() => ({ scroll: document.documentElement.scrollWidth, inner: window.innerWidth }));
  expect(scroll, `${page.url()} is ${scroll}px wide in a ${inner}px viewport`).toBeLessThanOrEqual(inner + 1);
}

/** Href of the first doctor card on /doctors. */
export async function firstDoctorPath(page: Page): Promise<string> {
  await page.goto('/doctors');
  const href = await page.locator('a[href*="/doctors/"]').evaluateAll((as) => (as as HTMLAnchorElement[]).map((a) => a.pathname).find((p) => /^\/doctors\/\d+$/.test(p)));
  expect(href, 'a doctor profile link').toBeTruthy();
  return href as string;
}

/** Scrolls the whole page once so scroll-reveal sections are shown (full-page screenshots never scroll). */
export async function revealAll(page: Page) {
  await page.evaluate(async () => {
    for (let y = 0; y < document.body.scrollHeight; y += 450) {
      window.scrollTo(0, y);
      await new Promise((r) => setTimeout(r, 260));
    }
    window.scrollTo(0, 0);
    await new Promise((r) => setTimeout(r, 900));
  });
}
