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

    // Ensure all dropdown "<" arrows align on the exact same right column without overflow
    const arrowMetrics = await page.evaluate(() => ['#menu-penjualan', '#menu-produk', '#menu-akun'].map(id => {
        const a = document.querySelector(`a[href="${id}"]`);
        const ar = a.querySelector('.menu-arrow');
        return {
            id,
            aLeft: a.getBoundingClientRect().left,
            aRight: a.getBoundingClientRect().right,
            arLeft: ar.getBoundingClientRect().left,
            arRight: ar.getBoundingClientRect().right,
        };
    }));
    const first = arrowMetrics[0];
    for (const metric of arrowMetrics) {
        expect(Math.abs(metric.aRight - first.aRight)).toBeLessThanOrEqual(1);
        expect(Math.abs(metric.arLeft - first.arLeft)).toBeLessThanOrEqual(1);
        expect(Math.abs(metric.arRight - first.arRight)).toBeLessThanOrEqual(1);
        expect(metric.arRight).toBeLessThanOrEqual(metric.aRight);
    }

    // Opening one dropdown shows its submenus; opening another collapses the first (accordion)
    await penjualanToggle.click();
    await expect(sidebar.locator('#menu-penjualan')).toHaveClass(/show/);
    await expect(penjualanToggle).toHaveAttribute('aria-expanded', 'true');
    await expect(sidebar.locator('a[href$="/admin/orders"]')).toBeVisible();
    const dataPenjualanLink = sidebar.locator('#menu-penjualan a[href$="/admin/all-sales"]');
    await expect(dataPenjualanLink).toContainText('Data Penjualan');
    const fitsInSidebar = await page.evaluate(() => {
        const sidebarRect = document.querySelector('#sidebar').getBoundingClientRect();
        const titleRect = document.querySelector('#menu-penjualan a[href$="/admin/all-sales"] .menu-title').getBoundingClientRect();
        return titleRect.right <= sidebarRect.right;
    });
    expect(fitsInSidebar).toBe(true);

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

    // Active submenu matches parent menu white color & crisp medium weight without background highlight
    const colors = await page.evaluate(() => {
        const sub = document.querySelector('#menu-akun .nav-item.active > .nav-link');
        const subTitle = document.querySelector('#menu-akun .nav-item.active > .nav-link .menu-title');
        const subIcon = document.querySelector('#menu-akun .nav-item.active > .nav-link i.menu-icon');
        const inactiveSub = document.querySelector('#menu-akun .nav-item:not(.active) > .nav-link');
        const parent = document.querySelector('a[href="#menu-akun"]');
        const parentTitle = document.querySelector('a[href="#menu-akun"] .menu-title');
        const parentIcon = document.querySelector('a[href="#menu-akun"] i.menu-icon');
        return {
            subBg: getComputedStyle(sub).backgroundColor,
            subColor: getComputedStyle(subTitle).color,
            subIconColor: getComputedStyle(subIcon).color,
            subFont: getComputedStyle(subTitle).fontFamily,
            subWeight: getComputedStyle(subTitle).fontWeight,
            subIconWeight: getComputedStyle(subIcon).fontWeight,
            inactiveColor: getComputedStyle(inactiveSub).color,
            parentBg: getComputedStyle(parent).backgroundColor,
            parentColor: getComputedStyle(parentTitle).color,
            parentIconColor: getComputedStyle(parentIcon).color,
            parentFont: getComputedStyle(parentTitle).fontFamily,
            parentWeight: getComputedStyle(parentTitle).fontWeight,
            parentIconWeight: getComputedStyle(parentIcon).fontWeight,
        };
    });
    expect(colors.subBg).toBe('rgba(0, 0, 0, 0)');
    expect(colors.subColor).toBe(colors.parentColor);
    expect(colors.subIconColor).toBe(colors.parentIconColor);
    expect(colors.subFont).toBe(colors.parentFont);
    expect(colors.subWeight).toBe(colors.parentWeight);
    expect(colors.subIconWeight).toBe(colors.parentIconWeight);
    expect(colors.subColor).toBe('rgb(255, 255, 255)');
    expect(colors.subWeight).toBe('500');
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

test('collapsed icon-only sidebar hides all labels including d-flex titles, centers icons, and opens hover flyouts', async ({ page }) => {
    await login(page, 'admin');
    await page.goto('/admin/messages');

    const sidebar = page.locator('#sidebar');
    await page.locator('[data-toggle="minimize"]').click();
    await expect(page.locator('body')).toHaveClass(/sidebar-icon-only/);
    await expect(sidebar).toHaveCSS('width', '70px');

    // Ensure no menu-title (including d-flex items like Kelola Penjualan and Pesan Kontak) bleeds out
    await expect(sidebar.locator('a[href="#menu-penjualan"] > .menu-title')).toBeHidden();
    await expect(sidebar.locator('a[href$="/admin/messages"] > .menu-title')).toBeHidden();
    await expect(sidebar.locator('a[href="#menu-akun"] > .menu-title')).toBeHidden();

    // Verify icons are horizontally centered within the 70px sidebar
    const layoutMetrics = await page.evaluate(() => {
        const sidebarRect = document.querySelector('#sidebar').getBoundingClientRect();
        const sidebarCenter = sidebarRect.left + sidebarRect.width / 2;
        const penjualanIcon = document.querySelector('a[href="#menu-penjualan"] i.menu-icon').getBoundingClientRect();
        const messagesIcon = document.querySelector('a[href$="/admin/messages"] i.menu-icon').getBoundingClientRect();
        return {
            sidebarWidth: sidebarRect.width,
            penjualanOffset: Math.abs((penjualanIcon.left + penjualanIcon.width / 2) - sidebarCenter),
            messagesOffset: Math.abs((messagesIcon.left + messagesIcon.width / 2) - sidebarCenter),
        };
    });
    expect(layoutMetrics.sidebarWidth).toBe(70);
    expect(layoutMetrics.penjualanOffset).toBeLessThanOrEqual(2);
    expect(layoutMetrics.messagesOffset).toBeLessThanOrEqual(2);

    // Only active item is highlighted; non-active dropdown stays transparent even if clicked
    await expect(sidebar.locator('a[href$="/admin/messages"]')).toHaveCSS('background-color', 'rgba(255, 255, 255, 0.12)');
    await expect(sidebar.locator('a[href="#menu-akun"]')).toHaveCSS('background-color', 'rgba(0, 0, 0, 0)');

    // Hovering a dropdown icon shows its flyout title and submenu items cleanly next to the rail
    await sidebar.locator('a[href="#menu-penjualan"]').hover();
    await expect(sidebar.locator('a[href="#menu-penjualan"] > .menu-title')).toBeVisible();
    await expect(sidebar.locator('#menu-penjualan a[href$="/admin/pos"]')).toBeVisible();
});
