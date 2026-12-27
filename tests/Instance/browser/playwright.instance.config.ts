import { defineConfig, devices } from '@playwright/test';

// Browser probe of the test instance (tests/Instance/README.md). Own config: the instance has its own
// server, accounts and output folder; the E2E suite's config (playwright.config.ts) stays untouched.
export default defineConfig({
    testDir: '.',
    testMatch: /.*\.spec\.ts$/,
    // One output folder per shard: parallel processes clean their folder at the start.
    outputDir: `../../../var/instance/playwright${process.env.PAGES_SHARD ? '-' + process.env.PAGES_SHARD.replace('/', 'of') : ''}`,
    fullyParallel: false,
    workers: 1,
    retries: 0,
    timeout: 120_000,
    reporter: [['list']],
    use: {
        baseURL: process.env.INSTANCE_URL || 'http://127.0.0.1:8000',
        locale: 'de-DE',
        timezoneId: 'Europe/Berlin',
        viewport: { width: 1440, height: 900 },
        ignoreHTTPSErrors: true,
        trace: 'off',
        screenshot: 'off',
        video: 'off',
        ...devices['Desktop Chrome'],
        // Cloud threads carry their own Chromium (INSTANCE_CHROMIUM=/opt/pw-browsers/chromium/...); CI downloads one.
        launchOptions: { executablePath: process.env.INSTANCE_CHROMIUM || undefined },
    },
});
