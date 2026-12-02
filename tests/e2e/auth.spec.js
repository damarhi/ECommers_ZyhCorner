import { test, expect, login, password } from './fixtures.js';

test('TEST-AUTH-001 customer login rotates session, logout revokes access and clears cart', async ({ page, context }) => {
    await page.goto('/login');
    const before = (await context.cookies()).find(cookie => cookie.name === 'zyh_browser_session')?.value;
    await page.locator('form[action$="/login"] input[name="email"]').fill('customer@example.test');
    await page.locator('input[name="password"]').fill(password);
    await page.getByRole('button', { name: 'Masuk', exact: true }).click();
    await expect(page).toHaveURL(/\/$/);
    const after = (await context.cookies()).find(cookie => cookie.name === 'zyh_browser_session')?.value;
    expect(after).toBeTruthy();
    expect(after).not.toBe(before);
    await page.goto('/product/1');
    await page.getByRole('button', { name: 'Beli Sekarang', exact: true }).click();
    await expect(page.locator('.cart-item-row')).toContainText('Browser Chocolate Cake');
    await page.locator('#profileDropdownBtn').click();
    await page.getByRole('button', { name: 'Logout', exact: true }).click();
    await page.getByRole('button', { name: 'Ya, Keluar', exact: true }).click();
    await expect(page).toHaveURL(/\/login$/);
    expect(await page.evaluate(() => localStorage.getItem('zyh_cart'))).toBeNull();
    await page.goto('/checkout');
    await expect(page).toHaveURL(/\/login$/);
});

for (const role of ['admin', 'kasir']) {
    test(`TEST-AUTH-001 ${role} login reaches staff dashboard and real logout ends session`, async ({ page }) => {
        await login(page, role);
        await expect(page).toHaveURL(/\/admin\/dashboard$/);
        await page.getByRole('link', { name: /Keluar/ }).click();
        await page.getByRole('button', { name: 'Ya, Keluar', exact: true }).click();
        await expect(page).toHaveURL(/\/login$/);
        await page.goto('/admin/pos');
        await expect(page).toHaveURL(/\/login$/);
    });
}

for (const role of ['blocked', 'inactive']) {
    test(`TEST-AUTH-001 ${role} credentials cannot create an authenticated session`, async ({ page }) => {
        await page.goto('/login');
        await page.locator('form[action$="/login"] input[name="email"]').fill(`${role}@example.test`);
        await page.locator('input[name="password"]').fill(password);
        await page.getByRole('button', { name: 'Masuk', exact: true }).click();
        await expect(page.locator('.alert-danger')).toContainText('dinonaktifkan atau diblokir');
        await page.goto(role === 'blocked' ? '/checkout' : '/admin/pos');
        await expect(page).toHaveURL(/\/login$/);
    });
}

test('TEST-AUTH-001 invalid password stays logged out with useful error', async ({ page }) => {
    await page.goto('/login');
    await page.locator('form[action$="/login"] input[name="email"]').fill('customer@example.test');
    await page.locator('input[name="password"]').fill('incorrect-password');
    await page.getByRole('button', { name: 'Masuk', exact: true }).click();
    await expect(page.locator('.alert-danger')).toContainText('Email atau password yang Anda masukkan salah');
    await page.goto('/checkout');
    await expect(page).toHaveURL(/\/login$/);
});

test('TEST-ACCESS-001 real server enforces CSRF on login and authenticated logout', async ({ page }) => {
    await page.goto('/login');
    const rejectedLogin = await page.request.post('/login', { form: { email: 'customer@example.test', password }, maxRedirects: 0 });
    expect(rejectedLogin.status()).toBe(419);
    await login(page);
    const rejectedLogout = await page.request.post('/logout', { maxRedirects: 0 });
    expect(rejectedLogout.status()).toBe(419);
    await page.goto('/settings');
    await expect(page).toHaveURL(/\/settings$/);
});

test('TEST-ACCESS-001 customer cannot enter staff panel', async ({ page }) => {
    await login(page);
    const denied = await page.request.get('/admin/products', { headers: { Accept: 'application/json' } });
    expect(denied.status()).toBe(403);
    const response = await page.goto('/admin/products');
    expect(response.status()).toBe(403);
    await expect(page.locator('body')).toContainText('Akses Ditolak');
});

test('TEST-ACCESS-001 cashier forbidden master data redirects back to operational orders', async ({ page }) => {
    await login(page, 'kasir');
    const denied = await page.request.get('/admin/categories', { headers: { Accept: 'application/json' } });
    expect(denied.status()).toBe(403);
    await page.goto('/admin/categories');
    await expect(page).toHaveURL(/\/admin\/orders$/);
    await expect(page.getByRole('heading', { name: /Pesanan/ }).first()).toBeVisible();
});
