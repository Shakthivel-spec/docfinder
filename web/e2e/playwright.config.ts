import { defineConfig, devices } from '@playwright/test';

/**
 * Browser tests for the Doctor Around web portals.
 *
 * Target: a dedicated test environment (database doctorapp_e2e, seeded with a known password) served on
 * E2E_BASE_URL. Never point this at production. See e2e/README.md.
 *
 * Camera and microphone are Chromium's FAKE devices (no hardware needed). The video provider is either
 * the real Agora SDK with placeholder credentials (token + permission paths) or a clearly named stub
 * (tests tagged @mocked-sdk). No test here places a real two-party Agora call.
 */
export default defineConfig({
  testDir: './tests',
  timeout: 120_000, // generous: the PHP built-in server and Chrome share a busy dev machine
  expect: { timeout: 15_000 },
  workers: 1, // the PHP built-in server is single-threaded
  fullyParallel: false,
  retries: 0,
  reporter: [['list']],
  outputDir: './test-results',
  use: {
    baseURL: process.env.E2E_BASE_URL ?? 'http://127.0.0.1:8001',
    channel: 'chrome',
    trace: 'retain-on-failure',
    screenshot: 'only-on-failure',
    permissions: ['camera', 'microphone'],
    launchOptions: {
      args: ['--use-fake-device-for-media-stream', '--use-fake-ui-for-media-stream'],
    },
  },
  projects: [
    { name: 'desktop', testIgnore: /responsive/, use: { ...devices['Desktop Chrome'], channel: 'chrome', viewport: { width: 1280, height: 800 } } },
    { name: 'mobile', testMatch: /responsive/, use: { ...devices['Pixel 5'], channel: 'chrome' } },
  ],
});
