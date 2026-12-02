import { test, expect, login } from './fixtures.js';

const image = { name: 'browser-staff.png', mimeType: 'image/png', buffer: Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=', 'base64') };

async function settled(page) {
    await expect(page.locator('.swal2-container')).toHaveCount(0);
}

test('TEST-PRODUCT-001 staff creates an uploaded product and persists edited fields', async ({ page }) => {
    await login(page, 'admin');
    await page.goto('/admin/products');
    await page.getByRole('link', { name: /Tambah Produk/ }).click();
    await page.locator('[name="nama_produk"]').fill('Browser Staff Cake');
    await page.locator('[name="deskripsi"]').fill('Fresh staff-created cake');
    await page.locator('[name="status_produk"]').fill('7');
    await page.locator('[name="id_kategori"]').selectOption('1');
    await page.locator('#single_harga_input').fill('33000');
    await page.locator('[name="foto_1"]').setInputFiles(image);
    const expiry = page.locator('[name="tanggal_expired"]');
    const serverResponse = await page.request.get('/admin/products/create');
    const serverNow = new Date(serverResponse.headers().date);
    const storeToday = new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Jakarta', year: 'numeric', month: '2-digit', day: '2-digit' }).format(serverNow);
    const day = offset => new Date(Date.parse(`${storeToday}T12:00:00Z`) + offset * 86400000).toISOString().slice(0, 10);
    for (const rejectedDate of [day(-1), day(0)]) {
        await expiry.fill(rejectedDate);
        await expect(page.locator('#tanggal_expired_error')).toBeVisible();
        await expect(page.locator('#tanggal_expired_error')).toHaveText('Tanggal kedaluwarsa harus setelah hari ini.');
        await expect(expiry).toHaveAttribute('aria-invalid', 'true');
        await page.getByRole('button', { name: 'Simpan Produk', exact: true }).click();
        await settled(page);
        await expect(page.locator('#tanggal_expired_error')).toHaveText('Tanggal kedaluwarsa harus setelah hari ini.');
        await expect(expiry).toHaveAttribute('aria-invalid', 'true');
        await expect(expiry).toHaveAttribute('aria-describedby', /tanggal_expired_error/);
        await expect(expiry).toHaveValue(rejectedDate);
        const listing = await page.request.get('/admin/products?search=Browser%20Staff%20Cake');
        expect(await listing.text()).not.toContain('Browser Staff Cake</');
    }
    await expect(page.locator('[name="nama_produk"]')).toHaveValue('Browser Staff Cake');
    await expect(page.locator('[name="deskripsi"]')).toHaveValue('Fresh staff-created cake');
    await expect(page.locator('[name="status_produk"]')).toHaveValue('7');
    await expect(page.locator('[name="id_kategori"]')).toHaveValue('1');
    await expect(page.locator('#single_harga_input')).toHaveValue('33000');
    await expect(page.locator('[name="foto_1"]')).not.toHaveValue('');
    await expiry.focus();
    await expect(expiry).toBeFocused();
    await expiry.fill(day(1));
    await expect(page.locator('#tanggal_expired_error')).toBeHidden();
    await expect(expiry).not.toHaveAttribute('aria-invalid', 'true');
    await expiry.fill(day(0));
    await expect(page.locator('#tanggal_expired_error')).toBeVisible();
    await page.locator('[name="jenis_produk"]').selectOption('kustom');
    await expect(page.locator('#tanggal_expired_error')).toBeHidden();
    await page.locator('[name="jenis_produk"]').selectOption('showcase');
    await expect(page.locator('#tanggal_expired_error')).toBeVisible();
    await expiry.fill('');
    await expect(page.locator('#tanggal_expired_error')).toHaveText('Tanggal kedaluwarsa wajib diisi untuk produk showcase.');
    await expiry.press('Enter');
    await expect(page).toHaveURL(/products\/create/);
    await expiry.fill(day(1));
    await page.locator('[name="status_produk"]').fill('7');
    await page.locator('[name="foto_1"]').setInputFiles(image);
    await page.getByRole('button', { name: 'Simpan Produk', exact: true }).click();
    await settled(page);
    let row = page.locator('tr').filter({ hasText: 'Browser Staff Cake' });
    await expect(row).toBeVisible();
    await row.locator('a[href*="/edit"]').click();
    await expect(page.locator('[name="nama_produk"]')).toHaveValue('Browser Staff Cake');
    await expect(page.locator('[name="tanggal_expired"]')).toHaveValue(day(1));
    const photo = await page.locator('#preview_1').getAttribute('src');
    expect((await page.request.get(photo)).status()).toBe(200);
    for (const invalidDate of ['', day(-1), day(0)]) {
        await expiry.fill(invalidDate);
        await page.getByRole('button', { name: 'Simpan Produk', exact: true }).click();
        await expect(page.getByRole('button', { name: 'Ya, Simpan!', exact: true })).toHaveCount(0);
        expect(await expiry.evaluate(input => input.checkValidity())).toBe(false);
    }
    await expiry.fill(day(1));
    await page.locator('[name="nama_produk"]').fill('Browser Staff Cake Edited');
    await page.locator('[name="status_produk"]').fill('9');
    await page.locator('#single_harga_input').fill('35000');
    await page.getByRole('button', { name: 'Simpan Produk', exact: true }).click();
    await page.getByRole('button', { name: 'Ya, Simpan!', exact: true }).click();
    await settled(page);
    await page.reload();
    row = page.locator('tr').filter({ hasText: 'Browser Staff Cake Edited' });
    await row.locator('a[href*="/edit"]').click();
    await expect(page.locator('[name="status_produk"]')).toHaveValue('9');
    await expect(page.locator('#single_harga_input')).toHaveValue('35000');
});

test('TEST-BANNER-001 staff creates uploaded banner, edits and toggles persisted visibility', async ({ page }) => {
    await login(page, 'admin');
    await page.goto('/admin/banners');
    await page.locator('[data-bs-target="#addBannerModal"]').first().click();
    const add = page.locator('#addBannerModal');
    await add.locator('[name="judul_banner"]').fill('Browser Staff Banner');
    await add.locator('[name="gambar_banner"]').setInputFiles(image);
    await add.locator('[name="posisi_banner"]').selectOption('shop_header');
    await add.locator('[name="status"]').selectOption('Aktif');
    await add.locator('button[type="submit"]').click();
    await settled(page);
    await page.locator('[title="Edit Banner"]').click();
    const edit = page.locator('.modal.show');
    await expect(edit.locator('[name="judul_banner"]')).toHaveValue('Browser Staff Banner');
    await edit.locator('[name="judul_banner"]').fill('Browser Staff Banner Edited');
    await edit.locator('[name="subjudul"]').fill('Browser seasonal promotion');
    await edit.locator('button[type="submit"]').click();
    await settled(page);
    await page.reload();
    await expect(page.getByRole('heading', { name: 'Browser Staff Banner Edited', exact: true }).first()).toBeVisible();
    await page.getByRole('button', { name: /Sembunyikan/ }).click();
    await settled(page);
    await page.reload();
    await expect(page.getByRole('button', { name: /Tampilkan/ })).toBeVisible();
    await page.locator('[title="Edit Banner"]').click();
    await expect(page.locator('.modal.show [name="subjudul"]')).toHaveValue('Browser seasonal promotion');
});

test('TEST-CUSTOMER-ADMIN-001 existing customer edit persists contact location and blocked state', async ({ page }) => {
    await login(page, 'admin');
    await page.goto('/admin/customers');
    const row = page.locator('tr').filter({ hasText: 'Browser Customer' });
    await row.getByTitle('Edit Pelanggan', { exact: true }).click();
    const edit = page.locator('.modal.show');
    await edit.locator('[name="name"]').fill('Browser Customer Edited');
    await edit.locator('[name="contact"]').fill('081234567899');
    await edit.locator('[name="location"]').fill('Browser Pekanbaru');
    await edit.locator('[name="status"]').selectOption('Blocked');
    await edit.locator('button[type="submit"]').click();
    await page.getByRole('button', { name: 'Ya, Simpan!', exact: true }).click();
    await settled(page);
    await page.reload();
    const updated = page.locator('tr').filter({ hasText: 'Browser Customer Edited' });
    await updated.getByTitle('Edit Pelanggan', { exact: true }).click();
    await expect(page.locator('.modal.show [name="contact"]')).toHaveValue('081234567899');
    await expect(page.locator('.modal.show [name="location"]')).toHaveValue('Browser Pekanbaru');
    await expect(page.locator('.modal.show [name="status"]')).toHaveValue('Blocked');
});
