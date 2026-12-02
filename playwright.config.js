import { defineConfig, devices } from '@playwright/test';
import { mkdtempSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';

// No caller-supplied database, BASE_URL or reusable application server is accepted.
const runtime = process.env.ZYH_BROWSER_RUNTIME || mkdtempSync(join(tmpdir(), 'zyh-corner-playwright-'));
process.env.ZYH_BROWSER_RUNTIME = runtime;
process.env.ZYH_BROWSER_PORT = '8765';

export default defineConfig({
    testDir: './tests/e2e',
    fullyParallel: false,
    workers: 1,
    retries: 0,
    forbidOnly: Boolean(process.env.CI),
    timeout: 30000,
    expect: { timeout: 7000 },
    outputDir: './tests/BrowserSupport/artifacts/results',
    reporter: [['list'], ['html', { outputFolder: 'tests/BrowserSupport/artifacts/report', open: 'never' }]],
    globalTeardown: './tests/BrowserSupport/teardown.js',
    use: {
        baseURL: 'http://127.0.0.1:8765',
        actionTimeout: 10000,
        navigationTimeout: 15000,
        trace: 'retain-on-failure',
        screenshot: 'only-on-failure',
        video: 'retain-on-failure',
        serviceWorkers: 'block',
    },
    projects: [{ name: 'chromium', use: { ...devices['Desktop Chrome'] } }],
    webServer: {
        command: 'node tests/BrowserSupport/server.js',
        url: 'http://127.0.0.1:8765/login',
        timeout: 30000,
        reuseExistingServer: false,
        env: { ZYH_BROWSER_RUNTIME: runtime, ZYH_BROWSER_PORT: '8765' },
    },
});
