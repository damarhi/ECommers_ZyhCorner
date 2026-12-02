import { test as base, expect } from '@playwright/test';
import { spawnSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';

export const password = 'Browser-test-only-2026!';
export const xssPayload = '</script><script>alert("browser-xss")</script>';

export const test = base.extend({
    context: async ({ context }, use) => {
        const reset = spawnSync(process.env.PHP_BINARY || 'php', ['tests/BrowserSupport/setup.php'], { env: process.env, encoding: 'utf8', timeout: 20000, killSignal: 'SIGKILL' });
        if (reset.error) throw reset.error;
        if (reset.status !== 0) throw new Error(`Isolated browser fixture reset failed:\n${reset.stdout}\n${reset.stderr}`);
        const scripts = new Map([
            ['https://cdn.jsdelivr.net/npm/sweetalert2@11', ['sweetalert2/dist/sweetalert2.all.min.js', 'application/javascript']],
            ['https://cdnjs.cloudflare.com/ajax/libs/gsap/3.12.5/gsap.min.js', ['gsap/dist/gsap.min.js', 'application/javascript']],
            ['https://unpkg.com/leaflet@1.9.4/dist/leaflet.js', ['leaflet/dist/leaflet.js', 'application/javascript']],
            ['https://unpkg.com/leaflet@1.9.4/dist/leaflet.css', ['leaflet/dist/leaflet.css', 'text/css']],
        ]);
        await context.route(url => url.origin !== 'http://127.0.0.1:8765', async route => {
            const url = new URL(route.request().url());
            const library = scripts.get(url.href);
            if (library) {
                return route.fulfill({ contentType: library[1], body: readFileSync(resolve('node_modules', library[0])) });
            }
            // Explicit offline boundary: no fonts, map tiles, geocoding, Google, WhatsApp
            // or Midtrans scripts/payment are contacted. No local app route is mocked.
            return route.abort('blockedbyclient');
        });
        await use(context);
    },
});

export { expect };

export async function login(page, role = 'customer') {
    await page.goto('/login');
    await page.locator('form[action$="/login"] input[name="email"]').fill(`${role}@example.test`);
    await page.locator('input[name="password"]').fill(password);
    await page.getByRole('button', { name: 'Masuk', exact: true }).click();
    await expect(page).not.toHaveURL(/\/login$/);
    if (role === 'customer') {
        await page.getByRole('button', { name: 'OK', exact: true }).click();
    }
    await expect(page.locator('.swal2-container')).toHaveCount(0);
}

export async function addCake(page, id = 1, quantity = 1) {
    await page.goto(`/product/${id}`);
    await page.locator('#qtyInput').fill(String(quantity));
    await page.getByRole('button', { name: 'Beli Sekarang', exact: true }).click();
    await expect(page).toHaveURL(/\/cart$/);
    await expect(page.locator('.cart-item-row')).toHaveCount(1);
}

export async function openCheckout(page) {
    await login(page);
    await addCake(page);
    await page.getByRole('link', { name: 'Proceed to Checkout' }).click();
    await expect(page).toHaveURL(/\/checkout$/);
    await expect(page.locator('#orderItemsSummary')).toContainText('Browser Chocolate Cake');
    await expect(page.locator('#btnRefreshShipping')).toBeEnabled();
}
