import { test, expect } from './fixtures.js';

test('TEST-HOME-PROMO-001 promo banner removes Penawaran Terbatas tag and anchors Belanja Sekarang CTA at bottom', async ({ page }) => {
    await page.setViewportSize({ width: 1280, height: 800 });
    await page.goto('/');

    const card = page.locator('.promo-banner-figma');
    const cta = card.locator('.promo-figma-btn');

    await expect(card).toBeVisible();
    await expect(cta).toBeVisible();
    await expect(cta).toContainText('Belanja Sekarang');
    await expect(page.locator('.promo-floating-tag')).toHaveCount(0);
    await expect(card).not.toContainText('Penawaran Terbatas');

    await card.scrollIntoViewIfNeeded();
    const cardBoxDesktop = await card.boundingBox();
    const ctaBoxDesktop = await cta.boundingBox();
    expect(cardBoxDesktop).not.toBeNull();
    expect(ctaBoxDesktop).not.toBeNull();
    const desktopBottomGap = (cardBoxDesktop.y + cardBoxDesktop.height) - (ctaBoxDesktop.y + ctaBoxDesktop.height);
    expect(desktopBottomGap).toBeGreaterThanOrEqual(16);
    expect(desktopBottomGap).toBeLessThanOrEqual(32);

    await page.setViewportSize({ width: 390, height: 844 });
    await card.scrollIntoViewIfNeeded();
    const cardBoxMobile = await card.boundingBox();
    const ctaBoxMobile = await cta.boundingBox();
    expect(cardBoxMobile).not.toBeNull();
    expect(ctaBoxMobile).not.toBeNull();
    const mobileBottomGap = (cardBoxMobile.y + cardBoxMobile.height) - (ctaBoxMobile.y + ctaBoxMobile.height);
    expect(mobileBottomGap).toBeGreaterThanOrEqual(16);
    expect(mobileBottomGap).toBeLessThanOrEqual(32);

    await cta.click();
    await expect(page).toHaveURL(/\/shop$/);
});
