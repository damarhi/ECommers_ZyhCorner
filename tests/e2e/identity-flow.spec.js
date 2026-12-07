import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { test, expect, password, login } from './fixtures.js';

function sentMessages(email) {
    return readFileSync(join(process.env.ZYH_BROWSER_RUNTIME, 'mail-messages.jsonl'), 'utf8')
        .trim().split(/\r?\n/).map(line => JSON.parse(line))
        .filter(message => message.to.some(recipient => recipient.email === email));
}

function deliveredOtp(email) {
    const message = sentMessages(email).at(-1);
    const text = message.htmlContent.replace(/<[^>]*>/g, ' ');
    const otp = text.match(/\b\d{6}\b/)?.[0];
    expect(otp, 'OTP captured only from the outgoing mail transport').toMatch(/^\d{6}$/);
    return otp;
}

async function beginRegistration(page, email = 'register-browser@example.test') {
    await page.goto('/register');
    await page.locator('input[name="nama"]').fill('Browser Registered Customer');
    await page.locator('form input[name="email"]').fill(email);
    await page.locator('input[name="no_hp"]').fill('089987650001');
    await page.locator('#password').fill(password);
    await page.locator('#password_confirmation').fill(password);
    await page.getByRole('button', { name: 'Daftar', exact: true }).click();
    await expect(page).toHaveURL(/\/register\/verify$/);
    await expect(page.locator('.otp-verify-email')).toHaveText(email);
    await page.getByRole('button', { name: 'OK', exact: true }).click();
    await expect(page.locator('.swal2-container')).toHaveCount(0);
    return deliveredOtp(email);
}

async function submitOtp(page, code, button = 'Verifikasi & Daftar') {
    await page.locator('input[name="otp"]').fill(code);
    await Promise.all([
        page.waitForNavigation(),
        page.getByRole('button', { name: button, exact: true }).click(),
    ]);
}

async function simulateGoogle(context, code, { corruptState = false } = {}) {
    // Replace the external consent provider only. The app creates and checks its own state.
    await context.route('https://accounts.google.com/o/oauth2/v2/auth?*', async route => {
        const request = new URL(route.request().url());
        expect(request.searchParams.get('client_id')).toBe('browser-google-client-only');
        const state = request.searchParams.get('state');
        expect(state).toMatch(/^[A-Za-z0-9]{40}$/);
        const callback = new URL(request.searchParams.get('redirect_uri'));
        expect(callback.origin).toBe('http://127.0.0.1:8765');
        callback.searchParams.set('code', code);
        callback.searchParams.set('state', corruptState ? 'browser-invalid-state' : state);
        await route.fulfill({ status: 302, headers: { location: callback.href }, body: '' });
    });
}

async function beginGoogle(page) {
    // Chromium does not re-intercept server redirect chains. Preserve the real
    // controller state/cookies, then explicitly enter the intercepted provider URL.
    const control = page.getByRole('link', { name: 'Akun Google' });
    await expect(control).toBeVisible();
    await expect(control).toHaveAttribute('href', 'http://127.0.0.1:8765/auth/google');
    const href = await control.getAttribute('href');
    const response = await page.request.get(href, { maxRedirects: 0 });
    expect(response.status()).toBe(302);
    await page.goto(response.headers().location);
}

async function expectAuthenticatedProfile(page, email) {
    await expect(page).toHaveURL(/\/$/);
    await page.goto('/settings');
    await expect(page).toHaveURL(/\/settings$/);
    await expect(page.locator('#inputAccountEmail')).toHaveValue(email);
}

test('TEST-OTP-001 registration rejects invalid OTP then consumes delivered code and persists login', async ({ page }) => {
    const email = 'register-browser@example.test';
    const otp = await beginRegistration(page, email);
    await submitOtp(page, '000000');
    await expect(page.locator('.alert-danger')).toContainText('Kode verifikasi yang Anda masukkan salah');
    await expect(page).toHaveURL(/\/register\/verify$/);
    await submitOtp(page, otp);
    await expectAuthenticatedProfile(page, email);
    await page.reload();
    await expect(page.locator('#inputAccountEmail')).toHaveValue(email);
    await page.goto('/register/verify');
    await expect(page).toHaveURL(/\/register$/);
});

test('TEST-OTP-001 resend UI handles server cooldown, lockout and valid replacement delivery', async ({ page }) => {
    await page.clock.install();
    const email = 'register-browser@example.test';
    await beginRegistration(page, email);
    const before = sentMessages(email).length;
    await expect(page.locator('#resend-link')).toBeHidden();
    // Advance browser timers only: Laravel time/OTP records remain untouched.
    await page.clock.runFor(61000);
    await expect(page.locator('#resend-link')).toBeVisible();
    let resend = page.waitForResponse(response => response.url().endsWith('/register/verify/resend'));
    await page.locator('#resend-link').click();
    expect((await resend).status()).toBe(429);
    await expect(page.locator('.swal2-html-container')).toContainText('Mohon tunggu 30 detik');
    await page.getByRole('button', { name: 'OK', exact: true }).click();
    expect(sentMessages(email)).toHaveLength(before);
    for (let attempt = 1; attempt <= 5; attempt++) {
        await submitOtp(page, '000000');
        await expect(page.locator('.alert-danger')).toContainText(attempt === 5 ? 'Terlalu banyak percobaan salah' : 'Kode verifikasi yang Anda masukkan salah');
    }
    await page.clock.runFor(61000);
    resend = page.waitForResponse(response => response.url().endsWith('/register/verify/resend'));
    await page.locator('#resend-link').click();
    expect((await resend).status()).toBe(200);
    await expect(page.locator('.swal2-html-container')).toContainText('Kode verifikasi baru telah dikirim');
    await page.getByRole('button', { name: 'OK', exact: true }).click();
    await expect(page.locator('#resend-link')).toBeHidden();
    expect(sentMessages(email)).toHaveLength(before + 1);
    await submitOtp(page, deliveredOtp(email));
    await expectAuthenticatedProfile(page, email);
});

test('TEST-OAUTH-001 hybrid browser/API existing customer callback signs in without new-account OTP', async ({ page, context }) => {
    await simulateGoogle(context, 'browser-existing-customer');
    await page.goto('/login');
    await beginGoogle(page);
    await expectAuthenticatedProfile(page, 'customer@example.test');
    await page.goto('/auth/google/verify');
    await expect(page).toHaveURL(/\/login$/);
    await expect(page.locator('.alert-danger')).toContainText('Silakan masuk dengan Google terlebih dahulu');
});

test('TEST-OAUTH-001 hybrid browser/API new customer verifies delivered OTP before account access', async ({ page, context }) => {
    await simulateGoogle(context, 'browser-new-customer');
    await page.goto('/register');
    await beginGoogle(page);
    await expect(page).toHaveURL(/\/auth\/google\/verify$/);
    await expect(page.locator('.otp-verify-email')).toHaveText('google-new@example.test');
    await page.getByRole('button', { name: 'OK', exact: true }).click();
    await expect(page.locator('.swal2-container')).toHaveCount(0);
    const otp = deliveredOtp('google-new@example.test');
    await submitOtp(page, '000000', 'Verifikasi & Masuk');
    await expect(page.locator('.alert-danger')).toContainText('Kode verifikasi yang Anda masukkan salah');
    await submitOtp(page, otp, 'Verifikasi & Masuk');
    await expectAuthenticatedProfile(page, 'google-new@example.test');
    // A subsequent provider callback resolves the account created by the first OTP.
    await page.goto('/login');
    await beginGoogle(page);
    await expectAuthenticatedProfile(page, 'google-new@example.test');
    // Verify the Google customer appears immediately in Admin Data Pelanggan without checking out first.
    await context.clearCookies();
    await login(page, 'admin');
    await page.goto('/admin/customers?search=google-new%40example.test');
    await expect(page.locator('table')).toContainText('Browser Google Pelanggan');
    await expect(page.locator('table')).toContainText('google-new@example.test');
});

test('TEST-OAUTH-001 hybrid browser/API altered external state cannot establish a session', async ({ page, context }) => {
    await simulateGoogle(context, 'browser-existing-customer', { corruptState: true });
    await page.goto('/login');
    await beginGoogle(page);
    await expect(page).toHaveURL(/\/login$/);
    await expect(page.locator('.alert-danger')).toContainText('Sesi keamanan OAuth tidak valid');
    await page.goto('/settings');
    await expect(page).toHaveURL(/\/login$/);
});

test('TEST-OAUTH-001 hybrid browser/API unlinked administrator cannot silently link provider email', async ({ page, context }) => {
    await simulateGoogle(context, 'browser-admin');
    await page.goto('/login');
    await beginGoogle(page);
    await expect(page.locator('.alert-danger')).toContainText('Administrator wajib masuk menggunakan email dan password');
    await page.goto('/admin/dashboard');
    await expect(page).toHaveURL(/\/login$/);
});
