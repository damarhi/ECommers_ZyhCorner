import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { test, expect, login } from './fixtures.js';

const image = {
    name: 'custom-cake.jpg',
    mimeType: 'image/jpeg',
    buffer: readFileSync(resolve('public/image/logo.jpg')),
};

test('custom products never show Habis, price range never overlaps cart-btn, and mobile detail CTA has proper padding', async ({ page }) => {
    // 1. Create two real custom products via Admin UI with "Berdasarkan Pesanan" and range pricing
    await login(page, 'admin');

    for (const item of [
        { name: 'Whole Cake Lotus Biscoff Custom Test', min: '185000', max: '287000' },
        { name: 'Custom Cake Persegi Panjang Extra Test', min: '950000', max: '1250000' },
    ]) {
        await page.goto('/admin/products/create?jenis=kustom');
        await page.locator('input[name="nama_produk"]').fill(item.name);
        await page.locator('textarea[name="deskripsi"]').fill('Custom cake test description.');
        await page.locator('select[name="id_kategori"]').selectOption('1');
        await page.locator('#range_harga_min_input').fill(item.min);
        await page.locator('#range_harga_max_input').fill(item.max);
        await page.locator('input[name="foto_1"]').setInputFiles(image);
        await page.getByRole('button', { name: /Simpan Produk/ }).click();
        await expect(page).not.toHaveURL(/\/create/);
    }

    // 2. Check /custom-products on Desktop (1280x800) and Mobile (390x844)
    for (const vp of [{ width: 1280, height: 800 }, { width: 390, height: 844 }]) {
        await page.setViewportSize(vp);
        await page.goto('/custom-products');

        const cards = page.locator('.product-card');
        const count = await cards.count();
        expect(count).toBeGreaterThanOrEqual(3);

        // Zero cards should be marked out-of-stock or display Habis / ban icon
        await expect(page.locator('.product-card.is-out-of-stock')).toHaveCount(0);
        await expect(page.locator('.product-card .badge.out-of-stock')).toHaveCount(0);
        await expect(page.locator('.product-card .cart-btn.disabled, .product-card .fa-ban')).toHaveCount(0);

        // Every custom card has an active WhatsApp button and non-overlapping price range layout
        const layout = await page.evaluate(() => {
            return [...document.querySelectorAll('.product-card')].map((card) => {
                const price = card.querySelector('.product-price');
                const btn = card.querySelector('.cart-btn');
                const pr = price?.getBoundingClientRect();
                const br = btn?.getBoundingClientRect();
                return {
                    name: card.querySelector('.product-name')?.textContent?.trim(),
                    priceText: price?.textContent?.replace(/\s+/g, ' ').trim(),
                    isRange: price?.classList.contains('is-price-range'),
                    hasWaHref: Boolean(btn?.getAttribute('href')?.includes('wa.me')),
                    priceRight: pr?.right ?? 0,
                    btnLeft: br?.left ?? 0,
                    overlaps: Boolean(pr && br && pr.right > br.left + 1 && pr.bottom > br.top + 1),
                };
            });
        });

        for (const item of layout) {
            expect(item.hasWaHref).toBe(true);
            expect(item.overlaps).toBe(false);
        }
    }

    // 3. Check custom product detail page on Mobile (390x844)
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto('/custom-products');
    await page.locator('.product-card .product-name').first().click();
    await expect(page).toHaveURL(/\/product\/\d+\?custom=1/);

    // Verify CTA button spacing & text on mobile
    const btnBuy = page.locator('.pi-actions .btn-buy');
    await expect(btnBuy).toBeVisible();
    await expect(btnBuy).toContainText('Pesan via WhatsApp');

    const ctaMetrics = await btnBuy.evaluate((el) => {
        const s = getComputedStyle(el);
        const span = el.querySelector('span');
        const sr = span?.getBoundingClientRect();
        const er = el.getBoundingClientRect();
        return {
            paddingLeft: parseFloat(s.paddingLeft),
            paddingRight: parseFloat(s.paddingRight),
            paddingTop: parseFloat(s.paddingTop),
            paddingBottom: parseFloat(s.paddingBottom),
            leftGap: sr ? sr.left - er.left : 0,
            rightGap: sr ? er.right - sr.right : 0,
            scrollWidth: el.scrollWidth,
            clientWidth: el.clientWidth,
        };
    });

    expect(ctaMetrics.paddingLeft).toBeGreaterThanOrEqual(16);
    expect(ctaMetrics.paddingRight).toBeGreaterThanOrEqual(16);
    expect(ctaMetrics.rightGap).toBeGreaterThanOrEqual(16);
    expect(ctaMetrics.scrollWidth).toBeLessThanOrEqual(ctaMetrics.clientWidth + 1);

    // Related products in custom detail page also must never show Habis / disabled button
    await expect(page.locator('.related-grid .product-card.is-out-of-stock')).toHaveCount(0);
    await expect(page.locator('.related-grid .sale-badge.out-of-stock, .related-grid .stock-status-inline')).toHaveCount(0);
    await expect(page.locator('.related-grid .cart-btn.disabled, .related-grid .fa-ban')).toHaveCount(0);
});
