import { test, expect, login, openCheckout } from './fixtures.js';

async function simulateSnapProvider(context) {
    await context.route('https://app.sandbox.midtrans.com/snap/snap.js', route => route.fulfill({
        contentType: 'application/javascript',
        // This is the external SDK substitute, not application state or a fake success screen.
        body: `window.snap = { pay(token, callbacks) {
            const frame = document.createElement('iframe');
            frame.title = 'Simulated Midtrans provider';
            frame.src = 'https://browser-midtrans.example.test/payment?token=' + encodeURIComponent(token);
            frame.style.cssText = 'position:fixed;inset:10%;width:80%;height:80%;z-index:99999;background:white';
            const listener = event => {
                if (event.origin !== 'https://browser-midtrans.example.test' || event.source !== frame.contentWindow) return;
                const handlers = { pending: 'onPending', error: 'onError', close: 'onClose' };
                const handler = handlers[event.data];
                if (!handler) return;
                window.removeEventListener('message', listener);
                frame.remove();
                if (callbacks[handler]) callbacks[handler]({ transaction_status: event.data });
            };
            window.addEventListener('message', listener);
            document.body.appendChild(frame);
        }};`,
    }));
    await context.route('https://browser-midtrans.example.test/payment?*', async route => {
        expect(new URL(route.request().url()).searchParams.get('token')).toBe('browser-simulated-snap-token');
        await route.fulfill({ contentType: 'text/html; charset=utf-8', body: `<!doctype html><html><body>
            <h1>Simulated Midtrans transport — no real charge</h1>
            <button onclick="parent.postMessage('pending', 'http://127.0.0.1:8765')">Keep payment pending</button>
            <button onclick="parent.postMessage('error', 'http://127.0.0.1:8765')">Report provider error</button>
            <button onclick="parent.postMessage('close', 'http://127.0.0.1:8765')">Close provider</button>
            </body></html>` });
    });
}

test('TEST-SHIPPING-001 denied browser geolocation reports permission issue without overwriting saved address', async ({ page }) => {
    await openCheckout(page);
    await page.locator('#addressAccordionHeader').click();
    const latitude = await page.locator('#latitude').inputValue();
    const longitude = await page.locator('#longitude').inputValue();
    await page.getByRole('button', { name: 'Gunakan Lokasi Saya' }).click();
    await expect(page.locator('.swal2-title')).toHaveText('Lokasi Tidak Ditemukan');
    await expect(page.locator('.swal2-html-container')).toHaveText('Harap izinkan akses lokasi pada browser Anda.');
    await page.getByRole('button', { name: 'OK', exact: true }).click();
    await expect(page.locator('#latitude')).toHaveValue(latitude);
    await expect(page.locator('#longitude')).toHaveValue(longitude);
    await expect(page.locator('#streetAddress')).toHaveValue('Jalan Browser Rumah 1');
    await expect(page.getByRole('button', { name: 'Buat Pesanan Sekarang' })).toBeEnabled();
});

test('TEST-SHIPPING-001 real browser geolocation and simulated geocoder fill new address coordinates', async ({ page, context }) => {
    await context.grantPermissions(['geolocation']);
    await context.setGeolocation({ latitude: 0.45678, longitude: 101.87654, accuracy: 10 });
    await context.route('https://nominatim.openstreetmap.org/reverse?*', async route => {
        const url = new URL(route.request().url());
        expect(url.searchParams.get('format')).toBe('json');
        await route.fulfill({ json: { name: 'Browser Bakery', address: { road: 'Jalan Browser GPS', suburb: 'Kerinci', city: 'Pelalawan', postcode: '28654' } } });
    });
    await openCheckout(page);
    await page.locator('#savedAddressSelect').selectOption('new');
    await expect(page.locator('#streetAddress')).toBeVisible();
    const geocoded = page.waitForRequest(request => {
        const url = new URL(request.url());
        return url.hostname === 'nominatim.openstreetmap.org'
            && url.searchParams.get('lat') === '0.45678'
            && url.searchParams.get('lon') === '101.87654';
    });
    await page.getByRole('button', { name: 'Gunakan Lokasi Saya' }).click();
    await geocoded;
    await expect(page.locator('#latitude')).toHaveValue('0.45678');
    await expect(page.locator('#longitude')).toHaveValue('101.87654');
    await expect(page.locator('#coordsDisplay')).toContainText('Browser Bakery - Jalan Browser GPS - Kerinci');
    await expect(page.locator('#streetAddress')).toHaveValue('Browser Bakery, Jalan Browser GPS, Kerinci');
    await expect(page.locator('#postalCode')).toHaveValue('28654');
    await expect(page.locator('#summaryGpsBadge')).toBeVisible();
});

test('TEST-MIDTRANS-001 simulated provider pending, error and close controls never mark real order paid', async ({ page, context }) => {
    await simulateSnapProvider(context);
    await openCheckout(page);
    await page.locator('label[for="payEwallet"]').click();
    await page.locator('.shipping-card-option[data-service="Pick Up"]').click();
    const submitted = page.waitForResponse(response => response.url().endsWith('/checkout') && response.request().method() === 'POST');
    await page.getByRole('button', { name: 'Buat Pesanan Sekarang' }).click();
    const response = await submitted;
    expect(response.status()).toBe(200);
    expect(response.request().postDataJSON()).toMatchObject({ payment_method: 'E-Wallet', shipping_method: 'Pick Up' });
    await expect(page).toHaveURL(/\/order-success\?order_id=\d+$/);
    const order = { id: new URL(page.url()).searchParams.get('order_id') };
    await expect(page.locator('#paymentStatusTitle')).toHaveText('Menunggu Pembayaran');
    const provider = page.frameLocator('iframe[title="Simulated Midtrans provider"]');
    await page.getByRole('button', { name: 'Bayar Sekarang' }).click();
    await expect(provider.getByRole('heading')).toHaveText('Simulated Midtrans transport — no real charge');
    let checked = page.waitForResponse(response => response.url().endsWith(`/order-history/${order.id}/check-payment`));
    await provider.getByRole('button', { name: 'Keep payment pending' }).click();
    expect(await (await checked).json()).toMatchObject({ status: 'Pending' });
    await expect(page.locator('.swal2-title')).toHaveText('Pembayaran Tertunda');
    await page.getByRole('button', { name: 'OK', exact: true }).click();
    await expect(page.locator('#paymentStatusTitle')).toHaveText('Menunggu Pembayaran');
    await page.getByRole('button', { name: 'Bayar Sekarang' }).click();
    await provider.getByRole('button', { name: 'Report provider error' }).click();
    await expect(page.locator('.swal2-title')).toHaveText('Pembayaran Gagal');
    await page.getByRole('button', { name: 'OK', exact: true }).click();
    await page.getByRole('button', { name: 'Bayar Sekarang' }).click();
    checked = page.waitForResponse(response => response.url().endsWith(`/order-history/${order.id}/check-payment`));
    await provider.getByRole('button', { name: 'Close provider' }).click();
    expect(await (await checked).json()).toMatchObject({ status: 'Pending' });
    await page.reload();
    await expect(page.locator('#paymentStatusTitle')).toHaveText('Menunggu Pembayaran');
    await expect(page.getByRole('button', { name: 'Bayar Sekarang' })).toBeVisible();
});

test('TEST-ADMIN-ORDER-001 real invoice popup renders printable receipt and Chromium PDF output', async ({ page }, testInfo) => {
    await login(page, 'admin');
    await page.goto('/admin/all-sales');
    const row = page.locator('tr').filter({ hasText: 'BROWSER-102' });
    const opened = page.waitForEvent('popup');
    await row.getByRole('link', { name: 'Cetak Struk' }).click();
    const invoice = await opened;
    await invoice.waitForLoadState();
    await expect(invoice).toHaveTitle('Struk Invoice - BROWSER-102');
    await expect(invoice.locator('.receipt-container')).toContainText('Browser Chocolate Cake');
    await expect(invoice.locator('.receipt-container')).toContainText('Browser Customer');
    await invoice.emulateMedia({ media: 'print' });
    await expect(invoice.locator('.no-print-toolbar')).toBeHidden();
    await expect(invoice.locator('.receipt-container')).toBeVisible();
    await expect(invoice.locator('.receipt-container')).toContainText('BROWSER-102');
    const pdfPath = testInfo.outputPath('browser-invoice.pdf');
    const pdf = await invoice.pdf({ path: pdfPath, width: '80mm', printBackground: true, preferCSSPageSize: true });
    expect(pdf.subarray(0, 5).toString()).toBe('%PDF-');
    expect(pdf.length).toBeGreaterThan(1000);
    await testInfo.attach('Chromium printed invoice', { path: pdfPath, contentType: 'application/pdf' });
});
