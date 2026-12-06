import { test, expect, login } from './fixtures.js';

test('sidebar hides submenus in dropdowns by default and uses accordion switching', async ({ page }) => {
    await login(page, 'admin');
    await expect(page).toHaveURL(/\/admin\/dashboard$/);

    const sidebar = page.locator('#sidebar');
    const penjualanToggle = sidebar.locator('a[href="#menu-penjualan"]');
    const produkToggle = sidebar.locator('a[href="#menu-produk"]');
    const akunToggle = sidebar.locator('a[href="#menu-akun"]');

    await expect(penjualanToggle).toHaveAttribute('aria-expanded', 'false');
    await expect(produkToggle).toHaveAttribute('aria-expanded', 'false');
    await expect(akunToggle).toHaveAttribute('aria-expanded', 'false');

    await expect(sidebar.locator('#menu-penjualan')).not.toHaveClass(/show/);
    await expect(sidebar.locator('#menu-produk')).not.toHaveClass(/show/);
    await expect(sidebar.locator('#menu-akun')).not.toHaveClass(/show/);

    await expect(sidebar.locator('a[href$="/admin/orders"]')).toBeHidden();
    await expect(sidebar.locator('a[href$="/admin/products"]')).toBeHidden();
    await expect(sidebar.locator('a[href$="/admin/cassiers"]')).toBeHidden();

    // Direct links remain visible
    await expect(sidebar.locator('a[href$="/admin/messages"]')).toBeVisible();
    await expect(sidebar.locator('a[href$="/admin/banners"]')).toBeVisible();

    // Opening one dropdown shows its submenus; opening another collapses the first (accordion)
    await penjualanToggle.click();
    await expect(sidebar.locator('#menu-penjualan')).toHaveClass(/show/);
    await expect(penjualanToggle).toHaveAttribute('aria-expanded', 'true');
    await expect(sidebar.locator('a[href$="/admin/orders"]')).toBeVisible();

    await produkToggle.click();
    await expect(sidebar.locator('#menu-produk')).toHaveClass(/show/);
    await expect(produkToggle).toHaveAttribute('aria-expanded', 'true');
    await expect(sidebar.locator('#menu-penjualan')).not.toHaveClass(/show/);
    await expect(penjualanToggle).toHaveAttribute('aria-expanded', 'false');
});

test('opening a submenu page auto-opens its dropdown and keeps active submenu highlight', async ({ page }) => {
    await login(page, 'admin');
    await page.goto('/admin/cassiers');

    const sidebar = page.locator('#sidebar');
    const akunToggle = sidebar.locator('a[href="#menu-akun"]');
    const akunMenu = sidebar.locator('#menu-akun');
    const kasirItem = akunMenu.locator('li.nav-item', { hasText: 'Akun Kasir' });
    const kasirLink = kasirItem.locator('a.nav-link');

    await expect(akunMenu).toHaveClass(/show/);
    await expect(akunToggle).toHaveAttribute('aria-expanded', 'true');
    await expect(kasirLink).toBeVisible();
    await expect(kasirItem).toHaveClass(/active/);

    // Other dropdowns stay closed
    await expect(sidebar.locator('#menu-penjualan')).not.toHaveClass(/show/);
    await expect(sidebar.locator('#menu-produk')).not.toHaveClass(/show/);

    // Active submenu changes text & icon color without background highlight box
    const colors = await page.evaluate(() => {
        const sub = document.querySelector('#menu-akun .nav-item.active > .nav-link');
        const subTitle = document.querySelector('#menu-akun .nav-item.active > .nav-link .menu-title');
        const subIcon = document.querySelector('#menu-akun .nav-item.active > .nav-link i.menu-icon');
        const inactiveSub = document.querySelector('#menu-akun .nav-item:not(.active) > .nav-link');
        const parent = document.querySelector('a[href="#menu-akun"]');
        return {
            subBg: getComputedStyle(sub).backgroundColor,
            subColor: getComputedStyle(subTitle).color,
            subIconColor: getComputedStyle(subIcon).color,
            subWeight: getComputedStyle(subTitle).fontWeight,
            inactiveColor: getComputedStyle(inactiveSub).color,
            parentBg: getComputedStyle(parent).backgroundColor,
        };
    });
    expect(colors.subBg).toBe('rgba(0, 0, 0, 0)');
    expect(colors.subColor).toBe('rgb(255, 255, 255)');
    expect(colors.subIconColor).toBe('rgb(255, 255, 255)');
    expect(Number(colors.subWeight)).toBeGreaterThanOrEqual(600);
    expect(colors.inactiveColor).toBe('rgba(255, 255, 255, 0.58)');
    expect(colors.parentBg).toBe('rgba(255, 255, 255, 0.05)');

    // Icon-only mode hides expanded submenu list and highlights active parent icon
    await page.locator('[data-toggle="minimize"]').click();
    await expect(page.locator('body')).toHaveClass(/sidebar-icon-only/);
    await expect(kasirLink).toBeHidden();
    await expect(akunToggle).toHaveCSS('background-color', 'rgba(255, 255, 255, 0.12)');
    await page.locator('[data-toggle="minimize"]').click();
    await expect(page.locator('body')).not.toHaveClass(/sidebar-icon-only/);
    await expect(kasirLink).toBeVisible();

    // Nested route also auto-opens its parent dropdown and highlights matching submenu
    await page.goto('/admin/products/create');
    const produkMenu = sidebar.locator('#menu-produk');
    const etalaseItem = produkMenu.locator('li.nav-item', { hasText: 'Produk Etalase' });
    await expect(produkMenu).toHaveClass(/show/);
    await expect(sidebar.locator('a[href="#menu-produk"]')).toHaveAttribute('aria-expanded', 'true');
    await expect(etalaseItem).toHaveClass(/active/);
    await expect(etalaseItem.locator('a.nav-link')).toBeVisible();
});

test('kasir sidebar shows role-appropriate dropdowns and direct Pengaturan Profil link', async ({ page }) => {
    await login(page, 'kasir');
    await expect(page).toHaveURL(/\/admin\/dashboard$/);

    const sidebar = page.locator('#sidebar');
    await expect(sidebar.locator('a[href="#menu-penjualan"]')).toBeVisible();
    await expect(sidebar.locator('a[href="#menu-produk"]')).toContainText('Operasional Etalase');
    await expect(sidebar.locator('a[href="#menu-akun"]')).toHaveCount(0);
    await expect(sidebar.locator('a[href$="/admin/banners"]')).toHaveCount(0);

    const settingsLink = sidebar.locator('a[href$="/admin/settings"]');
    await expect(settingsLink).toBeVisible();
    await settingsLink.click();
    await expect(page).toHaveURL(/\/admin\/settings$/);
    await expect(sidebar.locator('li.nav-item', { hasText: 'Pengaturan Profil' })).toHaveClass(/active/);
});
