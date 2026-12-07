import { test, expect } from './fixtures.js';

test('TEST-PUBLIC-002 Privacy Policy is publicly reachable from footer and renders required content cleanly', async ({ page }) => {
    const errors = [];
    const localFailures = [];
    page.on('pageerror', error => errors.push(error.message));
    page.on('response', response => {
        const url = response.url();
        if (url.startsWith('http://127.0.0.1:8765') && !url.endsWith('/favicon.ico') && response.status() >= 400) {
            localFailures.push(`${response.status()} ${url}`);
        }
    });

    await page.goto('/');
    const footerLink = page.locator('footer').getByRole('link', { name: 'Kebijakan Privasi', exact: true });
    await expect(footerLink).toBeVisible();
    await expect(footerLink).toHaveAttribute('href', /\/privacy-policy$/);

    localFailures.length = 0;
    const [response] = await Promise.all([
        page.waitForResponse(res => res.url().endsWith('/privacy-policy') && res.request().method() === 'GET'),
        footerLink.click(),
    ]);
    expect(response.status()).toBe(200);
    await expect(page).toHaveURL(/\/privacy-policy$/);

    const doc = page.locator('.privacy-doc');
    await expect(doc).toBeVisible();
    await expect(page.getByRole('heading', { level: 1, name: 'Kebijakan Privasi' })).toBeVisible();
    await expect(doc).toContainText('ZyhCorner');
    await expect(doc).toContainText('https://zyhcorner.com');
    await expect(doc).toContainText('damarn.h46@gmail.com');
    await expect(doc).toContainText('Google OAuth');
    await expect(doc).toContainText('tidak pernah menjual');
    await expect(doc).toContainText('HTTPS');
    await expect(doc).toContainText('Akun Google');

    // Verify zero gradients on privacy page background, document surface, or icon badges
    const pageBgImage = await page.locator('.privacy-page').evaluate(el => getComputedStyle(el).backgroundImage);
    const docBgImage = await doc.evaluate(el => getComputedStyle(el).backgroundImage);
    const badgeBgImage = await page.locator('.privacy-doc-badge').evaluate(el => getComputedStyle(el).backgroundImage);
    expect(pageBgImage).toBe('none');
    expect(docBgImage).toBe('none');
    expect(badgeBgImage).toBe('none');

    // Verify all 7 sections render without extra nested cards and body copy is justified
    await expect(page.locator('.privacy-section')).toHaveCount(7);
    await expect(page.locator('.privacy-section p').first()).toHaveCSS('text-align', 'justify');
    await expect(page.locator('.privacy-list').first()).toHaveCSS('text-align', 'justify');

    // Verify mobile viewport renders cleanly without horizontal overflow
    await page.setViewportSize({ width: 390, height: 844 });
    const hasHorizontalOverflow = await page.evaluate(() => document.documentElement.scrollWidth > window.innerWidth);
    expect(hasHorizontalOverflow).toBe(false);

    // Verify FAQ page also links cleanly to /privacy-policy
    await page.goto('/faq');
    const faqPrivacyLink = page.locator('.faq-privacy-note').getByRole('link', { name: 'Kebijakan Privasi', exact: true });
    await expect(faqPrivacyLink).toBeVisible();
    await faqPrivacyLink.click();
    await expect(page).toHaveURL(/\/privacy-policy$/);

    expect(errors).toEqual([]);
    expect(localFailures).toEqual([]);
});
