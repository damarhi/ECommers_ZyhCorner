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
