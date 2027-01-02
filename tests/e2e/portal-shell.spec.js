const { test, expect } = require('@playwright/test');
test.beforeEach(async ({ page }) => {
  await page.route('**/api/v1/**', route => route.fulfill({
    status: 401,
    contentType: 'application/json',
    body: JSON.stringify({ success: false, error: { code: 'UNAUTHENTICATED', message: 'Sign in required.' } })
  }));
});
for (const [path, view] of [
  ['/','public'],
  ['/customer/','customer'],
  ['/admin/','admin'],
  ['/customer/compliance.html','customer-compliance'],
  ['/admin/compliance.html','admin-compliance']
]) {
  test(`${view} experience mounts the shared template engine`, async ({ page }) => {
    await page.goto(path);
    await expect(page.locator(`main[data-exq-view="${view}"]`)).toBeAttached();
    await expect(page.locator('body')).toHaveCSS('background-color', 'rgba(0, 0, 0, 0)');
    await expect(page.locator('style')).toHaveCount(1);
    await expect(page.locator('body')).not.toContainText('undefined');
  });
}
test('customer and admin compliance views remain usable at mobile width', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  for (const path of ['/customer/compliance.html','/admin/compliance.html']) {
    await page.goto(path);
    await expect(page.locator('main')).toBeVisible();
    const width = await page.evaluate(() => document.documentElement.scrollWidth);
    expect(width).toBeLessThanOrEqual(390);
  }
});
