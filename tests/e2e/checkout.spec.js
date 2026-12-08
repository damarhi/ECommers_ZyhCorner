import { test, expect, openCheckout } from './fixtures.js';

test('TEST-SHIPPING-001 saved-address selection updates recipient, street and new-address form', async ({ page }) => {
    await openCheckout(page);
    await expect(page.locator('#summaryRecipientName')).toHaveText('Browser Home Recipient');
    await page.locator('#savedAddressSelect').selectOption('2');
    await expect(page.locator('#summaryRecipientName')).toHaveText('Browser Office Recipient');
    await expect(page.locator('#summaryStreetAddress')).toHaveText('Jalan Browser Kantor 2');
    await page.locator('#addressAccordionHeader').click();
    await expect(page.locator('#recipientName')).toHaveValue('Browser Office Recipient');
    await expect(page.locator('#streetAddress')).toHaveValue('Jalan Browser Kantor 2');
    await page.locator('#savedAddressSelect').selectOption('new');
    await expect(page.locator('#streetAddress')).toBeEmpty();
    await expect(page.locator('#recipientName')).toHaveValue('Browser Customer');
    await expect(page.locator('#saveAddressCheckbox')).toBeChecked();
    await page.locator('#areaSearchInput').fill('Browser');
    await page.locator('#areaDropdownResults').getByText('Browser Kerinci', { exact: true }).click();
    await expect(page.locator('#postalCode')).toHaveValue('28654');
    await expect(page.locator('#destinationAreaId')).toHaveValue('browser-area-home');
});

test('TEST-CHECKOUT-001 payment controls and pickup update actual summary before COD order persists', async ({ page }) => {
    await openCheckout(page);
    await page.locator('label[for="payTransfer"]').click();
    await expect(page.locator('#payTransfer')).toBeChecked();
    await page.locator('label[for="payEwallet"]').click();
    await expect(page.locator('#payEwallet')).toBeChecked();
    await page.locator('label[for="payCod"]').click();
    await expect(page.locator('#payCod')).toBeChecked();
    await page.locator('.shipping-card-option[data-service="Pick Up"]').click();
    await expect(page.locator('#summaryShipping')).toHaveText('Gratis');
    await expect(page.locator('#summaryTotal')).toHaveText('Rp. 25.000');
    await page.locator('#custom_text_1').fill('Selamat Wisuda');
    await page.locator('#orderNotes').fill('Browser pickup counter');
    const response = page.waitForResponse(response => response.url().endsWith('/checkout') && response.request().method() === 'POST');
    await page.getByRole('button', { name: 'Buat Pesanan Sekarang' }).click();
    const orderResponse = await response;
    expect(orderResponse.status()).toBe(200);
    await expect(page).toHaveURL(/\/order-success\?order_id=\d+/);
    const orderId = new URL(page.url()).searchParams.get('order_id');
    const orderNumber = await page.locator('.info-row').filter({ hasText: 'Nomor Pesanan:' }).locator('.info-value').innerText();
    await expect(page.locator('.info-row').filter({ hasText: 'Metode Pembayaran:' }).locator('.info-value')).toHaveText('Bayar di Tempat (COD)');
    await expect(page.getByRole('heading', { name: 'Pesanan Berhasil Dibuat!' })).toBeVisible();
    await expect(page.locator('#displayTotal')).toHaveText('Rp. 25.000');
    await expect(page.locator('.order-info-card')).toContainText('Ambil Sendiri di Toko');
    expect(await page.evaluate(() => localStorage.getItem('zyh_cart'))).toBeNull();
    await page.goto('/order-history');
    await page.locator(`.order-left-details[onclick*="/order-history/${orderId}'"]`).click();
    await expect(page).toHaveURL(new RegExp(`/order-history/${orderId}$`));
    await expect(page.locator('body')).toContainText(orderNumber);
    await expect(page.locator('body')).toContainText('Browser Chocolate Cake');
    await expect(page.locator('body')).toContainText('Browser pickup counter');
});

test('TEST-CHECKOUT-001 missing required recipient opens real form validation without creating order', async ({ page }) => {
    await openCheckout(page);
    await page.locator('#addressAccordionHeader').click();
    await page.locator('#recipientName').fill('');
    const submitted = [];
    page.on('request', request => {
        if (request.url().endsWith('/checkout') && request.method() === 'POST') submitted.push(request.url());
    });
    await page.getByRole('button', { name: 'Buat Pesanan Sekarang' }).click();
    await expect(page.locator('#addressAccordionHeader')).toHaveAttribute('aria-expanded', 'true');
    await expect(page.locator('#recipientName')).toBeVisible();
    expect(await page.locator('#recipientName').evaluate(input => input.validity.valueMissing)).toBe(true);
    expect(submitted).toEqual([]);
    await expect(page).toHaveURL(/\/checkout$/);
});

test('new checkout address stays empty without fallback coords and requires area, postal code, and street', async ({ page }) => {
    await openCheckout(page);
    await expect(page.locator('#latitude')).toHaveValue('');
    await expect(page.locator('#longitude')).toHaveValue('');
    await expect(page.locator('#coordsDisplay')).toHaveText('Klik peta atau seret penanda untuk menentukan lokasi Anda');

    await page.locator('#savedAddressSelect').selectOption('new');
    await expect(page.locator('#areaSearchInput')).toHaveValue('');
    await expect(page.locator('#postalCode')).toHaveValue('');
    await expect(page.locator('#streetAddress')).toHaveValue('');
    await expect(page.locator('#latitude')).toHaveValue('');
    await expect(page.locator('#longitude')).toHaveValue('');

    const submitted = [];
    page.on('request', request => {
        if (request.url().endsWith('/checkout') && request.method() === 'POST') submitted.push(request.url());
    });

    await page.getByRole('button', { name: 'Buat Pesanan Sekarang' }).click();
    expect(await page.locator('#areaSearchInput').evaluate(input => input.validity.valueMissing)).toBe(true);
    expect(await page.locator('#postalCode').evaluate(input => input.validity.valueMissing)).toBe(true);
    expect(await page.locator('#streetAddress').evaluate(input => input.validity.valueMissing)).toBe(true);
    expect(submitted).toEqual([]);
    await expect(page).toHaveURL(/\/checkout$/);
});
