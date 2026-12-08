import { test, expect, login } from './fixtures.js';

const photo = { name: 'browser-evidence.png', mimeType: 'image/png', buffer: Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=', 'base64') };

async function openOrder(page, number) {
    await page.goto(`/order-history/${number.replace('BROWSER-', '')}`);
}

async function acknowledge(page) {
    await expect(page.locator('.swal2-title')).toHaveText(/Berhasil!|Dihapus!/);
    await page.getByRole('button', { name: 'OK', exact: true }).click();
    await page.waitForLoadState('load');
}

test('legacy local order snapshot loads on desktop and mobile', async ({ page }) => {
    await login(page);
    await openOrder(page, 'BROWSER-102');
    for (const width of [1440, 375]) {
        await page.setViewportSize({ width, height: 900 });
        const image = page.locator(width === 375 ? '.mobile-product-img-wrap img' : '.product-img-wrap img').first();
        await expect(image).toBeVisible();
        await expect(image).toHaveAttribute('src', /127\.0\.0\.1:8765\/storage\/browser\.png$/);
        await expect.poll(() => image.evaluate(img => img.complete && img.naturalWidth > 0)).toBe(true);
    }
});

test('TEST-ADDRESS-001 customer creates, edits, defaults and deletes saved address through actual modals', async ({ page }) => {
    await login(page);
    await page.goto('/settings');
    await page.getByRole('button', { name: 'Alamat Pengiriman', exact: true }).click();
    await page.getByRole('button', { name: 'Tambah Alamat Baru', exact: false }).click();
    await page.locator('#newAddrLabel').fill('Browser Workshop');
    await page.locator('#newAddrStreetAddress').fill('Jalan Workshop 9');
    await page.locator('#newAddrAreaSearch').fill('Kerinci');
    await page.locator('#newAddrAreaDropdown').getByText('Browser Kerinci', { exact: false }).first().click();
    await page.getByRole('button', { name: 'Simpan Alamat Baru', exact: false }).click();
    await acknowledge(page);
    await page.getByRole('button', { name: 'Alamat Pengiriman', exact: true }).click();
    let card = page.locator('.extra-address-card').filter({ hasText: 'Browser Workshop' });
    await expect(card).toContainText('Jalan Workshop 9');
    await card.getByTitle('Edit Alamat Ini').click();
    await page.locator('#editAddrStreetAddress').fill('Jalan Workshop 10');
    await page.getByRole('button', { name: 'Simpan Perubahan Alamat', exact: false }).click();
    await acknowledge(page);
    await page.getByRole('button', { name: 'Alamat Pengiriman', exact: true }).click();
    await expect(card).toContainText('Jalan Workshop 10');
    await card.getByTitle('Jadikan Alamat Utama').click();
    await page.getByRole('button', { name: 'Ya, Jadikan Utama', exact: true }).click();
    await acknowledge(page);
    await page.getByRole('button', { name: 'Alamat Pengiriman', exact: true }).click();
    await expect(page.locator('.address-display-main-card')).toContainText('Jalan Workshop 10');
    const home = page.locator('.extra-address-card').filter({ hasText: 'Rumah Browser' });
    await home.getByTitle('Jadikan Alamat Utama').click();
    await page.getByRole('button', { name: 'Ya, Jadikan Utama', exact: true }).click();
    await acknowledge(page);
    await page.getByRole('button', { name: 'Alamat Pengiriman', exact: true }).click();
    await card.getByTitle('Hapus Alamat Ini').click();
    await page.getByRole('button', { name: 'Ya, Hapus', exact: true }).click();
    await acknowledge(page);
    await page.getByRole('button', { name: 'Alamat Pengiriman', exact: true }).click();
    await expect(card).toHaveCount(0);
});

test('TEST-PROOF-001 customer uploads and replaces manual transfer proof through real upload modal', async ({ page }) => {
    await login(page);
    await openOrder(page, 'BROWSER-101');
    await page.getByRole('button', { name: 'Upload Bukti Bayar', exact: false }).click();
    await page.locator('#modalProofInput').setInputFiles(photo);
    await page.locator('#btnSubmitModalProof').click();
    await acknowledge(page);
    await page.getByRole('button', { name: 'Ganti Bukti Bayar', exact: false }).click();
    const original = await page.locator('#uploadProofModal img[alt="Bukti Transfer"]').getAttribute('src');
    expect((await page.request.get(original)).status()).toBe(200);
    await page.locator('#modalProofInput').setInputFiles({ ...photo, name: 'replacement.png' });
    await page.locator('#btnSubmitModalProof').click();
    await acknowledge(page);
    await page.getByRole('button', { name: 'Ganti Bukti Bayar', exact: false }).click();
    const replacement = await page.locator('#uploadProofModal img[alt="Bukti Transfer"]').getAttribute('src');
    expect(replacement).not.toBe(original);
    expect((await page.request.get(replacement)).status()).toBe(200);
    expect((await page.request.get(original)).status()).toBe(404);
});

test('TEST-CUSTOMER-RETURN-001 delivered-order return submits selected reason and uploaded evidence and persists detail', async ({ page }) => {
    await login(page);
    await openOrder(page, 'BROWSER-102');
    await page.getByRole('button', { name: 'Lacak Pesanan', exact: false }).click();
    const tracking = page.getByRole('dialog', { name: 'Pelacakan Pengiriman', exact: true });
    await expect(tracking).toBeVisible();
    await expect(tracking).toContainText('BROWSER-102');
    await expect(tracking).toContainText('Sampai di Tujuan');
    await tracking.getByRole('button', { name: 'Tutup', exact: true }).click();
    await expect(tracking).not.toBeVisible();
    await page.getByRole('link', { name: 'Ajukan Retur', exact: false }).click();
    await page.getByText('Wrong product', { exact: true }).click();
    await page.locator('#returnDescription').fill('Browser received the wrong cake');
    await page.getByText('Send Yourself', { exact: true }).click();
    await page.locator('#returnPhotoInput').setInputFiles(photo);
    await expect(page.locator('#uploadPreview')).toBeVisible();
    await page.getByRole('button', { name: 'Submit Return', exact: true }).click();
    await page.getByRole('button', { name: 'Batal', exact: true }).click();
    await expect(page.locator('#returnDescription')).toHaveValue('Browser received the wrong cake');
    await page.getByRole('button', { name: 'Submit Return', exact: true }).click();
    await page.getByRole('button', { name: 'Ya, Kirim', exact: true }).click();
    await acknowledge(page);
    await page.getByRole('link', { name: 'Lihat Detail Retur', exact: true }).click();
    await expect(page.locator('body')).toContainText('Wrong product - Browser received the wrong cake');
    await expect(page.locator('body')).toContainText('BROWSER-102');
    await page.reload();
    await expect(page.locator('body')).toContainText('Browser received the wrong cake');
});

test('TEST-TRACKING-001 packing waits for shipment and shipping uses one combined stage', async ({ page }) => {
    test.setTimeout(60000);
    await login(page);
    for (const [id, shipped] of [[104, false], [105, true], [102, true]]) {
        await page.goto(`/order-history/${id}`);
        await page.getByRole('button', { name: 'Lacak Pesanan', exact: false }).click();
        let modal = page.getByRole('dialog', { name: 'Pelacakan Pengiriman', exact: true });
        let shipment = modal.locator('.timeline-step').filter({ has: page.locator('.timeline-title', { hasText: /^Dalam Pengiriman$/ }) });
        await expect(shipment).toHaveCount(1);
        if (shipped) await expect(shipment).toHaveClass(/active/);
        else {
            await expect(shipment).not.toHaveClass(/active/);
            await expect(shipment).toContainText('Menunggu pesanan dikirim');
        }
        await expect(modal).not.toContainText('Kurir Dialokasikan');
        await expect(modal).not.toContainText('Paket Telah Diambil');
        for (const path of ['/order-history', '/dashboard']) {
        await page.goto(path);
        await page.locator(`[data-tracking-order="BROWSER-${id}"]`).click();
        modal = page.getByRole('dialog', { name: 'Pelacakan Pengiriman', exact: true });
        await expect(modal).toBeVisible();
        shipment = modal.locator('.timeline-step').filter({ has: page.locator('.timeline-title', { hasText: /^Dalam Pengiriman$/ }) });
        await expect(shipment).toHaveCount(1);
        if (shipped) await expect(shipment).toHaveClass(/active/);
        else {
            await expect(shipment).not.toHaveClass(/active/);
            await expect(shipment).toContainText('Menunggu pesanan dikirim');
            await expect(modal.locator('.timeline-step.active')).toHaveCount(1);
        }
        await expect(modal).not.toContainText('Kurir Dialokasikan');
        await expect(modal).not.toContainText('In Transit');
        }
    }
});

test('mobile order history tracking buttons keep consistent 50% right alignment and order detail header stays left-aligned', async ({ page }) => {
    await login(page);
    await page.setViewportSize({ width: 375, height: 812 });
    await page.goto('/order-history');

    // Compare 1-button card (BROWSER-104) vs 2-button card (BROWSER-102) tracking buttons & top-right status
    const trackMetrics = await page.evaluate(() => {
        const card104 = document.querySelector('[data-tracking-order="BROWSER-104"]').closest('.order-card-row');
        const status104 = card104.querySelector('.order-status-text').getBoundingClientRect();
        const dateEl = card104.querySelector('.order-date-label');
        const dateRange = document.createRange();
        dateRange.selectNodeContents(dateEl);
        const dateTextRect = dateRange.getBoundingClientRect();
        const cardRect104 = card104.getBoundingClientRect();
        const b104 = document.querySelector('[data-tracking-order="BROWSER-104"]').getBoundingClientRect();
        const b102 = document.querySelector('[data-tracking-order="BROWSER-102"]').getBoundingClientRect();
        const group104 = document.querySelector('[data-tracking-order="BROWSER-104"]').closest('.order-buttons-group').getBoundingClientRect();
        return {
            w104: b104.width,
            w102: b102.width,
            r104: b104.right,
            r102: b102.right,
            groupWidth: group104.width,
            radius104: getComputedStyle(document.querySelector('[data-tracking-order="BROWSER-104"]')).borderRadius,
            statusTopOffset: Math.abs(status104.top - (cardRect104.top + 15)),
            statusRightOffset: Math.abs(status104.right - (cardRect104.right - 15)),
            dateTextRight: dateTextRect.right,
            statusLeft: status104.left,
        };
    });
    expect(Math.abs(trackMetrics.w104 - trackMetrics.w102)).toBeLessThanOrEqual(2);
    expect(Math.abs(trackMetrics.r104 - trackMetrics.r102)).toBeLessThanOrEqual(2);
    expect(trackMetrics.w104).toBeLessThan(trackMetrics.groupWidth * 0.6);
    expect(trackMetrics.radius104).toBe('6px');
    expect(trackMetrics.statusTopOffset).toBeLessThanOrEqual(3);
    expect(trackMetrics.statusRightOffset).toBeLessThanOrEqual(3);
    expect(trackMetrics.statusLeft).toBeGreaterThanOrEqual(trackMetrics.dateTextRight + 8);

    // Verify long status label ("Menunggu Konfirmasi" on BROWSER-103) never wraps onto or overlaps total summary at 375px & 360px
    for (const width of [375, 360]) {
        await page.setViewportSize({ width, height: 812 });
        const layout103 = await page.evaluate(() => {
            const card = document.querySelector('[data-tracking-order="BROWSER-103"]').closest('.order-card-row');
            const dateRect = card.querySelector('.order-date-label').getBoundingClientRect();
            const statusEl = card.querySelector('.order-status-text');
            const statusRect = statusEl.getBoundingClientRect();
            const totalRect = card.querySelector('.order-total-summary').getBoundingClientRect();
            const cardRect = card.getBoundingClientRect();
            const buttons = [...card.querySelectorAll('.order-buttons-group button, .order-buttons-group a')].map(el => el.getBoundingClientRect());
            return {
                dateRight: dateRect.right,
                dateBottom: dateRect.bottom,
                statusLeft: statusRect.left,
                statusBottom: statusRect.bottom,
                statusLinesHeight: statusRect.height,
                statusScrollWidth: statusEl.scrollWidth,
                statusClientWidth: statusEl.clientWidth,
                totalTop: totalRect.top,
                cardRight: cardRect.right,
                buttonsFitInside: buttons.every(b => b.left >= cardRect.left && b.right <= cardRect.right + 1),
                docOverflow: document.documentElement.scrollWidth - window.innerWidth,
            };
        });
        expect(layout103.statusLeft).toBeGreaterThanOrEqual(layout103.dateRight + 8);
        expect(layout103.statusBottom).toBeLessThanOrEqual(layout103.totalTop - 8);
        expect(layout103.statusLinesHeight).toBeLessThanOrEqual(24);
        expect(layout103.statusScrollWidth).toBeLessThanOrEqual(layout103.statusClientWidth + 1);
        expect(layout103.buttonsFitInside).toBe(true);
        expect(layout103.docOverflow).toBeLessThanOrEqual(1);
    }

    await page.setViewportSize({ width: 375, height: 812 });

    // Verify order detail header alignment above shipping address card
    await openOrder(page, 'BROWSER-104');
    const detailMetrics = await page.evaluate(() => {
        const back = document.querySelector('.order-top-nav-bar .green-link').getBoundingClientRect();
        const title = document.querySelector('.details-title').getBoundingClientRect();
        const metaSub = document.querySelector('.details-meta-sub').getBoundingClientRect();
        const trackBtn = document.querySelector('.btn-track-order-top');
        const trackRect = trackBtn.getBoundingClientRect();
        return {
            backLeft: back.left,
            titleLeft: title.left,
            metaSubLeft: metaSub.left,
            btnHeight: trackRect.height,
            btnRadius: getComputedStyle(trackBtn).borderRadius,
        };
    });
    expect(Math.abs(detailMetrics.titleLeft - detailMetrics.backLeft)).toBeLessThanOrEqual(2);
    expect(Math.abs(detailMetrics.metaSubLeft - detailMetrics.titleLeft)).toBeLessThanOrEqual(2);
    expect(detailMetrics.btnHeight).toBe(38);
    expect(detailMetrics.btnRadius).toBe('8px');
});

test('dashboard recent order history card aligns buttons on desktop and stays clean on mobile', async ({ page }) => {
    await login(page);

    // Website / Desktop verification (1280x800)
    await page.setViewportSize({ width: 1280, height: 800 });
    await page.goto('/dashboard');
    const desktopMetrics = await page.evaluate(() => {
        const row103 = document.querySelector('[data-tracking-order="BROWSER-103"]').closest('.order-row-item');
        const btnCancel = row103.querySelector('.btn-cancel-outline');
        const btnTrack = row103.querySelector('.btn-tracking-solid');
        const cancelRect = btnCancel.getBoundingClientRect();
        const trackRect = btnTrack.getBoundingClientRect();
        return {
            bottomDiff: Math.abs(cancelRect.bottom - trackRect.bottom),
            cancelHeight: Math.round(cancelRect.height),
            trackHeight: Math.round(trackRect.height),
            cancelRadius: getComputedStyle(btnCancel).borderRadius,
            trackRadius: getComputedStyle(btnTrack).borderRadius,
            statusColor: getComputedStyle(row103.querySelector('.order-status-badge')).color,
        };
    });
    expect(desktopMetrics.bottomDiff).toBeLessThanOrEqual(2);
    expect(desktopMetrics.cancelHeight).toBe(38);
    expect(desktopMetrics.trackHeight).toBe(38);
    expect(desktopMetrics.cancelRadius).toBe('6px');
    expect(desktopMetrics.trackRadius).toBe('6px');
    expect(desktopMetrics.statusColor).toBe('rgb(255, 138, 0)');

    // Mobile verification (375x812 & 360x800)
    for (const width of [375, 360]) {
        await page.setViewportSize({ width, height: 812 });
        const mobileMetrics = await page.evaluate(() => {
            const viewAllRect = document.querySelector('.card-header-flex .green-link').getBoundingClientRect();
            const row103 = document.querySelector('[data-tracking-order="BROWSER-103"]').closest('.order-row-item');
            const row104 = document.querySelector('[data-tracking-order="BROWSER-104"]').closest('.order-row-item');
            const dateRect = row103.querySelector('.order-date').getBoundingClientRect();
            const statusEl = row103.querySelector('.order-status-badge');
            const statusRect = statusEl.getBoundingClientRect();
            const summaryRect = row103.querySelector('.order-summary').getBoundingClientRect();
            const cardRect = row103.getBoundingClientRect();
            const b103 = row103.querySelector('.btn-tracking-solid').getBoundingClientRect();
            const b104 = row104.querySelector('.btn-tracking-solid').getBoundingClientRect();
            const group104 = row104.querySelector('.order-actions-flex').getBoundingClientRect();
            return {
                viewAllHeight: viewAllRect.height,
                dateRight: dateRect.right,
                statusLeft: statusRect.left,
                statusBottom: statusRect.bottom,
                statusHeight: statusRect.height,
                statusBg: getComputedStyle(statusEl).backgroundColor,
                summaryTop: summaryRect.top,
                w104: b104.width,
                w103: b103.width,
                r104: b104.right,
                r103: b103.right,
                groupWidth: group104.width,
                trackRadius: getComputedStyle(row103.querySelector('.btn-tracking-solid')).borderRadius,
                cancelRadius: getComputedStyle(row103.querySelector('.btn-cancel-outline')).borderRadius,
                docOverflow: document.documentElement.scrollWidth - window.innerWidth,
                cardWidth: cardRect.width,
            };
        });
        expect(mobileMetrics.viewAllHeight).toBeLessThanOrEqual(24);
        expect(mobileMetrics.statusLeft).toBeGreaterThanOrEqual(mobileMetrics.dateRight + 8);
        expect(mobileMetrics.statusBottom).toBeLessThanOrEqual(mobileMetrics.summaryTop - 8);
        expect(mobileMetrics.statusHeight).toBeLessThanOrEqual(24);
        expect(mobileMetrics.statusBg).toBe('rgba(0, 0, 0, 0)');
        expect(Math.abs(mobileMetrics.w104 - mobileMetrics.w103)).toBeLessThanOrEqual(2);
        expect(Math.abs(mobileMetrics.r104 - mobileMetrics.r103)).toBeLessThanOrEqual(2);
        expect(mobileMetrics.w104).toBeLessThan(mobileMetrics.groupWidth * 0.6);
        expect(mobileMetrics.trackRadius).toBe('6px');
        expect(mobileMetrics.cancelRadius).toBe('6px');
        expect(mobileMetrics.docOverflow).toBeLessThanOrEqual(1);
    }
});
