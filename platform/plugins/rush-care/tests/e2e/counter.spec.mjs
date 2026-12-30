import { test, expect } from '@playwright/test';

async function signIn(page) {
  test.skip(!process.env.RC_PASSWORD, 'Set RUSH_CARE_DEV_PASSWORD in .env');
  await page.goto('/admin/login');
  await page.fill('input[name="username"]', process.env.RC_USER);
  await page.fill('input[name="password"]', process.env.RC_PASSWORD);
  await page.click('button[type="submit"]');
  await page.waitForURL((u) => !u.pathname.endsWith('/login'));
}

const saleRows = async (page) => { await page.goto('/counter/sales'); return page.locator('.rc-sale-row').count(); };

test('counter loads offline, sells offline, and the sale reaches the server once', async ({ page, context }) => {
  await signIn(page);
  const before = await saleRows(page);

  await page.goto('/counter');
  await page.evaluate(() => navigator.serviceWorker.ready);
  await expect(page.locator('#rc-sync')).toContainText(/Synced/);

  // Offline: the page still loads from the service worker and a sale completes.
  await context.setOffline(true);
  await page.reload();
  await expect(page.locator('#rc-search')).toBeVisible();
  await page.fill('#rc-search', 'paracet');
  await page.press('#rc-search', 'Enter');
  await expect(page.locator('#rc-total')).not.toHaveText('UGX 0');
  await page.click('#rc-take');
  await page.click('[data-quick]');
  await page.click('#rc-complete');
  await expect(page.locator('#rc-done')).toBeVisible();
  await expect(page.locator('.rc-receipt')).toContainText('Paracetamol');
  await expect(page.locator('#rc-sync')).toContainText(/Offline|unsent/);

  // Other counter pages show the offline page instead of a browser error.
  await page.goto('/counter/stock').catch(() => {});
  await expect(page.locator('h1')).toHaveText('No network');

  // Back online: sync, then sync three more times; the server keeps one copy.
  await context.setOffline(false);
  await page.goto('/counter');
  for (let i = 0; i < 4; i++) {
    await page.click('#rc-sync');
    await expect(page.locator('#rc-sync')).toContainText(/Synced/, { timeout: 15_000 });
  }
  expect(await saleRows(page)).toBe(before + 1);
});
