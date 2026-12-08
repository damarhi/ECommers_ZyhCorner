import { test, expect, login, addCake, xssPayload } from './fixtures.js';

test('TEST-CATALOG-001 search suggestions navigate to the matching product detail', async ({ page }) => {
    await page.goto('/shop');
    await page.locator('#headerSearchInput').fill('Browser Chocolate');
    await expect(page.locator('#headerSearchSuggestions')).toBeVisible();
    await page.locator('#headerSearchSuggestions').getByText('Browser Chocolate Cake', { exact: true }).click();
    await expect(page).toHaveURL(/\/product\/1$/);
    await expect(page.getByRole('heading', { name: 'Browser Chocolate Cake', exact: true })).toBeVisible();
    await expect(page.locator('#tab-desc')).toContainText('Fresh browser fixture Browser Chocolate Cake');
    await page.getByRole('button', { name: 'Spesifikasi', exact: true }).click();
    await expect(page.locator('#tab-spec')).toContainText('Browser Cakes');
});

test('TEST-CATALOG-001 submitted search excludes unrelated products and reports no matches', async ({ page }) => {
    await page.goto('/shop');
    await page.locator('#headerSearchInput').fill('Browser Vanilla');
    await page.locator('#headerSearchForm').getByRole('button', { name: 'Search', exact: true }).click();
    await expect(page).toHaveURL(/search=Browser\+Vanilla|search=Browser%20Vanilla/);
    await expect(page.locator('.product-name')).toHaveText(['Browser Vanilla Cake']);
    await page.locator('#headerSearchInput').fill('no-such-browser-product');
    await page.locator('#headerSearchForm').getByRole('button', { name: 'Search', exact: true }).click();
    await expect(page.locator('.product-name')).toHaveCount(0);
    await expect(page.getByText(/Tidak.*ditemukan|tidak.*produk/i).first()).toBeVisible();
});

test('TEST-CART-001 real detail/cart controls calculate quantity, persist on reload and remove item', async ({ page }) => {
    await login(page);
    await addCake(page, 1, 2);
    await expect(page.locator('.cart-qty-input')).toHaveValue('2');
    await expect(page.locator('.grand-total')).toContainText('50.000');
    await page.locator('.cart-item-row').getByRole('button', { name: '+', exact: true }).click();
    await expect(page.locator('.cart-qty-input')).toHaveValue('3');
    await expect(page.locator('.grand-total')).toContainText('75.000');
    const persisted = await page.evaluate(() => JSON.parse(localStorage.getItem('zyh_cart')));
    expect(persisted).toEqual([expect.objectContaining({ id: '1', name: 'Browser Chocolate Cake', price: 25000, qty: 3 })]);
    await page.reload();
    await expect(page.locator('.cart-qty-input')).toHaveValue('3');
    await page.locator('.cart-item-row').getByRole('button', { name: '-', exact: true }).click();
    await expect(page.locator('.grand-total')).toContainText('50.000');
    await page.getByRole('button', { name: 'Hapus produk' }).click();
    await expect(page.getByText('Keranjang belanja Anda kosong', { exact: true })).toBeVisible();
    await page.reload();
    await expect(page.locator('.cart-item-row')).toHaveCount(0);
});

test('TEST-CATALOG-001 sold-out product cannot be purchased and custom detail only offers consultation', async ({ page }) => {
    await page.goto('/product/3');
    await expect(page.getByRole('button', { name: 'Stok Habis', exact: true })).toBeDisabled();
    await expect(page.locator('#qtyInput')).toBeDisabled();
    await page.goto('/product/4');
    await expect(page.getByRole('button', { name: /Pesan via WhatsApp/ })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Beli Sekarang', exact: true })).toHaveCount(0);
    expect(await page.evaluate(() => localStorage.getItem('zyh_cart'))).toBeNull();
});

test('TEST-INTEGRATION-001 script-breakout product text stays inert through detail and dynamic cart rendering', async ({ page }) => {
    const dialogs = [];
    page.on('dialog', async dialog => { dialogs.push(dialog.message()); await dialog.dismiss(); });
    await login(page);
    await page.goto('/product/5');
    await expect(page.getByRole('heading', { name: `Browser ${xssPayload}`, exact: true })).toBeVisible();
    await page.getByRole('button', { name: 'Beli Sekarang', exact: true }).click();
    await expect(page.locator('.cart-product-name')).toHaveText(`Browser ${xssPayload}`);
    await expect(page.locator('#cartPageContent script')).toHaveCount(0);
    await page.reload();
    await expect(page.locator('.cart-product-name')).toHaveText(`Browser ${xssPayload}`);
    expect(dialogs).toEqual([]);
});

test('mobile search button renders as compact 36x36 icon button without clipping on narrow phones', async ({ page }) => {
    // Desktop keeps the "Cari" text button and lead icon
    await page.setViewportSize({ width: 1280, height: 720 });
    await page.goto('/');
    await expect(page.locator('#headerSearchForm .search-lead-icon')).toBeVisible();
    await expect(page.locator('#headerSearchForm .search-btn-text')).toBeVisible();
    await expect(page.locator('#headerSearchForm .search-btn-icon')).toBeHidden();

    // Narrow smartphones (320px and 375px) switch to 36x36 icon button with zero clipping
    for (const width of [320, 375]) {
        await page.setViewportSize({ width, height: 812 });
        const wrapper = page.locator('#headerSearchForm .search-input-wrapper');
        const submitBtn = page.locator('#headerSearchForm button[type="submit"]');

        await expect(page.locator('#headerSearchForm .search-lead-icon')).toBeHidden();
        await expect(page.locator('#headerSearchForm .search-btn-text')).toBeHidden();
        await expect(page.locator('#headerSearchForm .search-btn-icon')).toBeVisible();
        await expect(submitBtn).toBeVisible();

        const metrics = await page.evaluate(() => {
            const w = document.querySelector('#headerSearchForm .search-input-wrapper').getBoundingClientRect();
            const b = document.querySelector('#headerSearchForm button[type="submit"]').getBoundingClientRect();
            return {
                wLeft: w.left,
                wRight: w.right,
                bLeft: b.left,
                bRight: b.right,
                bWidth: b.width,
                bHeight: b.height,
                viewportWidth: window.innerWidth,
            };
        });
        expect(metrics.bWidth).toBe(36);
        expect(metrics.bHeight).toBe(36);
        expect(metrics.bLeft).toBeGreaterThanOrEqual(metrics.wLeft);
        expect(metrics.bRight).toBeLessThanOrEqual(metrics.wRight);
        expect(metrics.bRight).toBeLessThanOrEqual(metrics.viewportWidth);
    }

    // Clear button stays hidden when input is empty, appears simply without green bg when typed, and clears input
    const clearBtn = page.locator('#headerSearchForm .instant-search-clear-btn');
    await expect(clearBtn).toBeHidden();

    await page.locator('#headerSearchInput').fill('Browser Vanilla');
    await expect(clearBtn).toBeVisible();
    await expect(clearBtn).toHaveCSS('background-color', 'rgba(0, 0, 0, 0)');
    await expect(clearBtn).toHaveCSS('width', '24px');

    await clearBtn.click();
    await expect(page.locator('#headerSearchInput')).toHaveValue('');
    await expect(clearBtn).toBeHidden();

    // Submitting search via the compact mobile button still navigates properly
    await page.locator('#headerSearchInput').fill('Browser Vanilla');
    await page.locator('#headerSearchForm').getByRole('button', { name: 'Cari', exact: true }).click();
    await expect(page).toHaveURL(/\/shop\?search=Browser(\+|%20)Vanilla/);
});

test('mobile product cards show eye quick-view icon permanently while desktop shows on hover', async ({ page }) => {
    await page.setViewportSize({ width: 1280, height: 800 });
    await page.goto('/shop');
    const desktopActions = page.locator('.product-card .product-actions').first();
    await expect(desktopActions).toHaveCSS('opacity', '0');
    await page.locator('.product-card').first().hover();
    await expect(desktopActions).toHaveCSS('opacity', '1');

    await page.setViewportSize({ width: 375, height: 812 });
    await page.goto('/shop');
    const mobileCard = page.locator('.product-card').first();
    const mobileActions = mobileCard.locator('.product-actions');
    const expectedName = (await mobileCard.locator('.product-name').innerText()).trim();
    await expect(mobileActions).toHaveCSS('opacity', '1');
    await mobileCard.locator('.action-btn').click();
    await expect(page).toHaveURL(/\/shop$/);
    await expect(page.locator('#pmName')).toBeVisible();
    await expect(page.locator('#pmName')).toHaveText(expectedName);
});
