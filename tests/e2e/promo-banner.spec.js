import { test, expect } from './fixtures.js';

test('TEST-HOME-PROMO-001 promo banner is minimalist without highlight box and catalog/custom banners have no CTA button', async ({ page }) => {
    await page.setViewportSize({ width: 1280, height: 800 });
    await page.goto('/');

    const card = page.locator('.promo-banner-figma');
    const badge = card.locator('.promo-figma-badge-pill');
    const cta = card.locator('.promo-figma-btn');

    await expect(card).toBeVisible();
    await expect(badge).toBeVisible();
    await expect(cta).toBeVisible();
    await expect(cta).toContainText('Belanja Sekarang');
    await expect(page.locator('.promo-floating-tag')).toHaveCount(0);
    await expect(card).not.toContainText('Penawaran Terbatas');

    // Verify eyebrow label has no highlight box background or border
    const badgeStyles = await badge.evaluate(el => {
        const s = getComputedStyle(el);
        return { bg: s.backgroundColor, borderWidth: s.borderTopWidth, iconCount: el.querySelectorAll('i').length };
    });
    expect(badgeStyles.bg).toBe('rgba(0, 0, 0, 0)');
    expect(badgeStyles.borderWidth).toBe('0px');
    expect(badgeStyles.iconCount).toBe(0);

    await card.scrollIntoViewIfNeeded();
    const cardBoxDesktop = await card.boundingBox();
    const ctaBoxDesktop = await cta.boundingBox();
    expect(cardBoxDesktop).not.toBeNull();
    expect(ctaBoxDesktop).not.toBeNull();
    const desktopBottomGap = (cardBoxDesktop.y + cardBoxDesktop.height) - (ctaBoxDesktop.y + ctaBoxDesktop.height);
    expect(desktopBottomGap).toBeGreaterThanOrEqual(16);
    expect(desktopBottomGap).toBeLessThanOrEqual(32);

    // Check /shop banner has no Belanja Sekarang / Pesan Sekarang button even after refresh
    await page.goto('/shop');
    await expect(page.locator('.shop-promo-banner .spb-btn, .multi-banner-container .spb-btn')).toHaveCount(0);
    await page.reload();
    await expect(page.locator('.shop-promo-banner .spb-btn, .multi-banner-container .spb-btn')).toHaveCount(0);

    // Check /custom-products banner has no Pesan Sekarang / Belanja Sekarang button even after refresh
    await page.goto('/custom-products');
    await expect(page.locator('.shop-promo-banner .spb-btn, .multi-banner-container .spb-btn')).toHaveCount(0);
    await page.reload();
    await expect(page.locator('.shop-promo-banner .spb-btn, .multi-banner-container .spb-btn')).toHaveCount(0);
});
