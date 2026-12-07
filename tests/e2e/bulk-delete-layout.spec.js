import { test, expect, login } from './fixtures.js';

test('admin bulk delete button stays single-line and properly aligned on desktop and mobile', async ({ page }) => {
    await login(page, 'admin');

    for (const path of ['/admin/products', '/admin/custom-products', '/admin/customers']) {
        await page.setViewportSize({ width: 1280, height: 800 });
        await page.goto(path);

        const rowCheckboxes = page.locator('tbody input[type="checkbox"]');
        const rowCount = await rowCheckboxes.count();
        if (rowCount === 0) continue;

        await rowCheckboxes.first().check();
        const btn = page.locator('#btnBulkDelete');
        await expect(btn).toBeVisible();
        await expect(btn).toContainText('Hapus Terpilih (1)');

        const metrics = await btn.evaluate((el) => {
            const rect = el.getBoundingClientRect();
            const countRect = el.querySelector('#selectedCount')?.getBoundingClientRect();
            const style = getComputedStyle(el);
            const formRect = el.closest('form')?.getBoundingClientRect();
            const leftToolbar = el.closest('form')?.querySelector('.w-100.w-md-auto')?.getBoundingClientRect();
            return {
                btnWidth: rect.width,
                btnHeight: rect.height,
                btnTop: rect.top,
                btnRight: rect.right,
                countWidth: countRect?.width ?? 0,
                countHeight: countRect?.height ?? 0,
                countTop: countRect?.top ?? 0,
                whiteSpace: style.whiteSpace,
                formWidth: formRect?.width ?? 0,
                leftToolbarWidth: leftToolbar?.width ?? 0,
                leftToolbarRight: leftToolbar?.right ?? 0,
                btnLeft: rect.left,
            };
        });

        // Must stay single-line (height ~38px, never wrapped into 2+ lines)
        expect(metrics.whiteSpace).toBe('nowrap');
        expect(metrics.btnHeight).toBeLessThanOrEqual(42);
        expect(metrics.btnWidth).toBeGreaterThanOrEqual(130);
        // Count span must sit horizontally in-line with the button, not on a separate wrapped row
        expect(metrics.countHeight).toBeLessThanOrEqual(24);
        // Desktop left filter group must not swallow 100% width and overlap/squeeze the delete button
        if (metrics.leftToolbarWidth > 0) {
            expect(metrics.leftToolbarWidth).toBeLessThan(metrics.formWidth - metrics.btnWidth);
            expect(metrics.leftToolbarRight).toBeLessThanOrEqual(metrics.btnLeft + 1);
        }

        // Also check mobile viewport stays single-line without overflowing viewport
        await page.setViewportSize({ width: 390, height: 844 });
        const mobileMetrics = await btn.evaluate((el) => {
            const r = el.getBoundingClientRect();
            return { width: r.width, height: r.height, right: r.right, vw: window.innerWidth };
        });
        expect(mobileMetrics.height).toBeLessThanOrEqual(42);
        expect(mobileMetrics.right).toBeLessThanOrEqual(mobileMetrics.vw);
    }
});
