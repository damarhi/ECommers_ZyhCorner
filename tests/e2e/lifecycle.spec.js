import { test, expect, login } from './fixtures.js';

async function settled(page) {
    await expect(page.locator('.swal2-container')).toHaveCount(0);
}

for (const action of ['approve', 'reject']) {
    test(`TEST-PROOF-ADMIN-${action === 'approve' ? '001' : '002'} staff ${action}s uploaded proof through verification modal`, async ({ page }) => {
        await login(page, 'admin');
        await page.goto('/admin/orders');
        await expect(page.locator('#editOrderModal103 select[name="payment_status"] option[value="Paid"]')).toBeDisabled();
        await expect(page.locator('#editOrderModal103 select[name="order_status"] option[value="dikemas"]')).toBeDisabled();
        await page.locator('[data-bs-target="#verifyProofModal103"]').first().click();
        const modal = page.locator('#verifyProofModal103');
        const proofUrl = await modal.getByRole('img', { name: 'Bukti Transfer BROWSER-103' }).getAttribute('src');
        expect((await page.request.get(proofUrl)).status()).toBe(200);
        if (action === 'approve') {
            await modal.getByRole('button', { name: /Konfirmasi Lunas/ }).click();
            await page.locator('.swal2-confirm').click();
        } else {
            await modal.getByRole('button', { name: 'Foto Buram', exact: true }).click();
            await expect(modal.locator('[name="alasan_penolakan"]')).toHaveValue('Gambar bukti transfer buram atau tidak terbaca.');
            await modal.getByRole('button', { name: /Tolak Pembayaran/ }).click();
            await page.locator('.swal2-confirm').click();
        }
        await settled(page);
        await page.reload();
        const row = page.locator('tr').filter({ hasText: 'BROWSER-103' });
        if (action === 'approve') {
            await expect(row).toContainText('Dikemas');
            await expect(row).toContainText('Lunas');
            expect((await page.request.get(proofUrl)).status()).toBe(200);
            await expect(page.locator('#editOrderModal103 select[name="payment_status"] option[value="Pending"]')).toBeDisabled();
            await expect(page.locator('#editOrderModal103 select[name="order_status"] option[value="dikirim"]')).toBeEnabled();
        } else {
            await expect(row).toContainText('Menunggu Pembayaran');
            expect((await page.request.get(proofUrl)).status()).toBe(404);
        }
        await login(page);
        await page.goto('/order-history/103');
        await expect(page.locator('body')).toContainText(action === 'approve' ? 'Dikemas' : 'Gambar bukti transfer buram atau tidak terbaca.');
    });
}

test('TEST-CANCEL-001 customer cancels unpaid order using real confirmation and persisted detail', async ({ page }) => {
    await login(page);
    await page.goto('/order-history/101');
    await page.getByRole('button', { name: 'Batalkan Pesanan', exact: true }).click();
    await page.locator('.swal2-confirm').click();
    await expect(page.locator('.swal2-icon-success')).toBeVisible();
    await page.locator('.swal2-confirm').click();
    await settled(page);
    await page.goto('/order-history/101');
    await expect(page.locator('body')).toContainText('Pesanan Dibatalkan');
    await expect(page.getByRole('button', { name: 'Batalkan Pesanan', exact: true })).toHaveCount(0);
    await page.reload();
    await expect(page.locator('body')).toContainText('Pesanan Dibatalkan');
});

test('TEST-RETURN-ADMIN-001 staff searches empty and valid return filters then creates reads progresses and deletes return through real forms', async ({ page }) => {
    test.setTimeout(60000);
    await login(page, 'admin');
    await page.goto('/admin/returs');
    await page.locator('[data-bs-target="#addReturModal"]').click();
    const add = page.locator('#addReturModal');
    await add.locator('[name="customer_name"]').fill('Browser Return Customer');
    await add.locator('[name="order_id"]').fill('BROWSER-102');
    await add.locator('[name="product_name"]').fill('Browser Chocolate Cake');
    await add.locator('[name="reason"]').fill('Browser damaged cake');
    await add.locator('[name="status"]').selectOption('New');
    await add.locator('button[type="submit"]').click();
    await settled(page);
    await page.reload();
    await page.locator('[data-bs-target="#addReturModal"]').click();
    await add.locator('[name="customer_name"]').fill('Other Return Customer');
    await add.locator('[name="order_id"]').fill('BROWSER-102');
    await add.locator('[name="product_name"]').fill('Other Cake');
    await add.locator('[name="reason"]').fill('Other damaged cake');
    await add.locator('[name="status"]').selectOption('New');
    await add.locator('button[type="submit"]').click();
    await settled(page);
    await page.reload();
    let row = page.locator('tr').filter({ hasText: 'Browser Return Customer' });
    await expect(row).toContainText('Browser Chocolate Cake');
    const otherRow = page.locator('tr').filter({ hasText: 'Other Return Customer' });
    for (const filter of ['', '&filter=', '&filter=All']) {
        await page.goto(`/admin/returs?search=Browser%20Return%20Customer${filter}`);
        await expect(row).toContainText('Browser Chocolate Cake');
        await expect(otherRow).toHaveCount(0);
        await page.reload();
        await expect(row).toBeVisible();
    }
    await page.getByTitle('Hapus Filter Filter', { exact: true }).click();
    await expect(page).toHaveURL(/\/admin\/returs$/);
    await expect(otherRow).toBeVisible();
    await page.getByPlaceholder('Cari retur produk...').fill('Browser Return Customer');
    await page.getByPlaceholder('Cari retur produk...').press('Enter');
    await expect(row).toBeVisible();
    await expect(otherRow).toHaveCount(0);
    expect(new URL(page.url()).searchParams.has('filter')).toBe(false);
    await page.locator('a.nav-link[href*="filter=Done"]').click();
    await expect(row).toHaveCount(0);
    await expect(page.getByPlaceholder('Cari retur produk...')).toHaveValue('Browser Return Customer');
    await page.locator('a.nav-link[href*="filter=New"]').click();
    await expect(row).toBeVisible();
    await page.reload();
    await expect(row).toBeVisible();
    await page.getByTitle('Hapus Filter', { exact: true }).click();
    await expect(page).toHaveURL(/\/admin\/returs$/);
    await expect(page.getByPlaceholder('Cari retur produk...')).toHaveValue('');
    await expect(otherRow).toBeVisible();
    const existing = page.locator('tr').filter({ has: page.getByTitle('Edit Retur', { exact: true }) }).filter({ hasNotText: 'Browser Return Customer' }).first();
    const existingTarget = await existing.getByTitle('Edit Retur', { exact: true }).getAttribute('data-bs-target');
    await existing.getByTitle('Edit Retur', { exact: true }).click();
    const existingModal = page.locator(existingTarget);
    const existingNotes = await existingModal.locator('[name="catatan_admin"]').inputValue();
    await expect(existingModal.locator('[name="catatan_admin"]')).toBeVisible();
    await expect(page.locator('.modal .modal')).toHaveCount(0);
    await existingModal.getByRole('button', { name: 'Batal', exact: true }).click();
    await expect(page.locator('.modal-backdrop')).toHaveCount(0);
    await row.getByTitle('Edit Retur', { exact: true }).click();
    let edit = page.locator('.modal.show');
    await expect(edit.locator('[name="catatan_admin"]')).toBeVisible();
    await edit.locator('[name="catatan_admin"]').fill('Persisted edit decision');
    await edit.getByRole('button', { name: /Simpan Keputusan/ }).click();
    await page.getByRole('button', { name: 'Ya, Simpan!', exact: true }).click();
    await settled(page);
    await page.reload();
    await row.getByTitle('Edit Retur', { exact: true }).click();
    await expect(page.locator('.modal.show [name="catatan_admin"]')).toHaveValue('Persisted edit decision');
    await page.locator('.modal.show').getByRole('button', { name: 'Batal', exact: true }).click();
    await expect(page.locator('.modal-backdrop')).toHaveCount(0);
    await existing.getByTitle('Edit Retur', { exact: true }).click();
    await expect(page.locator(existingTarget).locator('[name="catatan_admin"]')).toHaveValue(existingNotes);
    await page.locator(existingTarget).getByRole('button', { name: 'Batal', exact: true }).click();
    await expect(page.locator('.modal-backdrop')).toHaveCount(0);
    await row.getByTitle('Detail Retur', { exact: true }).click();
    await expect(page.locator('.modal.show')).toContainText('Browser damaged cake');
    await page.locator('.modal.show').getByTitle('Terima Retur', { exact: true }).click();
    await settled(page);
    await page.reload();
    await expect(row).toContainText('Diterima');
    await row.getByTitle('Detail Retur', { exact: true }).click();
    await page.locator('.modal.show').getByTitle('Proses Retur', { exact: true }).click();
    await settled(page);
    await page.reload();
    await row.getByTitle('Detail Retur', { exact: true }).click();
    await page.locator('.modal.show').getByTitle('Tandai Selesai', { exact: true }).click();
    await settled(page);
    await page.reload();
    await expect(row).toContainText('Selesai');
    await row.getByTitle('Hapus Retur', { exact: true }).click();
    await page.getByRole('button', { name: 'Ya, Hapus!', exact: true }).click();
    await settled(page);
    await page.reload();
    await expect(page.locator('tr').filter({ hasText: 'Browser Return Customer' })).toHaveCount(0);
});
