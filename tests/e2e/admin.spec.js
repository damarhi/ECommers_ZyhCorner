import { test, expect, login, openCheckout } from './fixtures.js';

const image = {
    name: 'browser-category.png', mimeType: 'image/png',
    buffer: Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=', 'base64'),
};

test('TEST-CATEGORY-001 actual modal creates uploaded category, edits it and confirms deletion', async ({ page }) => {
    await login(page, 'admin');
    await page.goto('/admin/categories');
    await page.getByRole('button', { name: /Tambah Kategori/ }).click();
    const add = page.locator('#addCategoryModal');
    await expect(add).toBeVisible();
    await add.getByLabel('Nama Kategori').fill('Browser New Category');
    await add.locator('input[type="file"]').setInputFiles(image);
    await add.getByRole('button', { name: 'Simpan Kategori' }).click();
    await expect(page.locator('.swal2-container')).toHaveCount(0);
    let card = page.locator('.category-card').filter({ has: page.getByRole('heading', { name: 'Browser New Category', exact: true }) });
    await expect(card).toContainText('0 item');
    const imageUrl = await card.getByRole('img').getAttribute('src');
    const uploaded = await page.request.get(imageUrl);
    expect(uploaded.status()).toBe(200);
    expect(uploaded.headers()['content-type']).toContain('image/png');
    await card.hover();
    await card.getByRole('button', { name: /Edit/ }).click();
    const edit = page.locator('.modal.show');
    await edit.locator('input[name="nama_kategori"]').fill('Browser Renamed Category');
    await edit.getByRole('button', { name: 'Perbarui Kategori' }).click();
    await page.getByRole('button', { name: 'Ya, Simpan!', exact: true }).click();
    await expect(page.locator('.swal2-container')).toHaveCount(0);
    card = page.locator('.category-card').filter({ has: page.getByRole('heading', { name: 'Browser Renamed Category', exact: true }) });
    await expect(card).toBeVisible();
    await page.reload();
    await card.hover();
    await card.getByRole('button', { name: /Hapus/ }).click();
    await page.getByRole('button', { name: 'Batal', exact: true }).click();
    await expect(card).toBeVisible();
    await card.hover();
    await card.getByRole('button', { name: /Hapus/ }).click();
    await page.getByRole('button', { name: 'Ya, Hapus!', exact: true }).click();
    await expect(page.locator('.swal2-container')).toHaveCount(0);
    await expect(page.getByRole('heading', { name: 'Browser Renamed Category', exact: true })).toHaveCount(0);
    expect((await page.request.get(imageUrl)).status()).toBe(404);
    await expect(page.getByRole('heading', { name: 'Browser Cakes', exact: true })).toBeVisible();
});

test('TEST-EXPORT-001 sales report exports paid online order data through actual clipboard control', async ({ page, context }) => {
    await login(page, 'admin');
    await page.goto('/admin/all-sales');
    const reportOpened = page.waitForEvent('popup');
    await page.getByRole('link', { name: /Cetak Laporan Penjualan/ }).click();
    const report = await reportOpened;
    await report.waitForLoadState();
    await context.grantPermissions(['clipboard-read', 'clipboard-write']);
    await report.getByRole('button', { name: /Ekspor ke Google Spreadsheet/ }).click();
    await expect(report.locator('.swal2-title')).toHaveText('Data Laporan Terfilter Berhasil Disalin!');
    const contents = await report.evaluate(() => navigator.clipboard.readText());
    expect(contents).toContain('BROWSER-102');
    expect(contents).toContain('Browser Customer');
    expect(contents).toContain('25.000');
});

test('TEST-ADMIN-ORDER-001 notification opens waiting-confirmation order filter through navigation', async ({ page }) => {
    test.setTimeout(60000);
    await openCheckout(page);
    await page.locator('.shipping-card-option[data-service="Pick Up"]').click();
    const response = page.waitForResponse(response => response.url().endsWith('/checkout') && response.request().method() === 'POST').then(response => response.json());
    await page.getByRole('button', { name: 'Buat Pesanan Sekarang' }).click();
    const { order } = await response;
    await expect(page).toHaveURL(/\/order-success\?/);
    await login(page, 'admin');
    await page.locator('#notificationDropdown').click();
    await page.getByRole('link', { name: /Pesanan Baru.*Menunggu konfirmasi pembayaran/ }).click();
    await expect(page).toHaveURL(/\/admin\/orders\?order_status=menunggu(%20|\+)konfirmasi/);
    await expect(page.locator('tbody').first()).toContainText(order.order_number);
    await expect(page.locator('tbody').first()).not.toContainText('BROWSER-102');
    const waiting = page.locator('input[name="order_status[]"][value="menunggu konfirmasi"]');
    await expect(waiting).toBeChecked();
    await page.reload();
    await expect(waiting).toBeChecked();
    await page.locator('#filterDropdown').click();
    await page.locator('input[name="payment_status[]"][value="Pending"]').check();
    await page.getByRole('button', { name: 'Terapkan Filter', exact: true }).click();
    await expect(waiting).toBeChecked();
    await expect(page.locator('input[name="payment_status[]"][value="Pending"]')).toBeChecked();
    await expect(page.locator('tbody').first()).toContainText(order.order_number);
    await page.getByRole('link', { name: /Hapus Filter/ }).click();
    await expect(page.locator('input[name="order_status[]"]:checked')).toHaveCount(0);
    await expect(page.locator('input[name="payment_status[]"]:checked')).toHaveCount(0);
    await expect(page.locator('tbody').first()).toContainText('BROWSER-102');
});
