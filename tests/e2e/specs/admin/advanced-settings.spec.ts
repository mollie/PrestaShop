import { test, expect } from '../../fixtures/base';
import { AdvancedSettingsPage } from '../../pages/admin/advanced-settings-page';
import { skipIfDisconnected } from '../../helpers/module-state';

test('advanced settings page renders its sections and saves', async ({ page }) => {
  const settings = new AdvancedSettingsPage(page);
  await settings.goto();

  // The settings form is only rendered once the module has a connected API key.
  const rendered = await settings.waitForForm();
  skipIfDisconnected(!rendered, 'the advanced settings form did not render');

  await expect(page.getByRole('heading', { name: /order/i }).first()).toBeVisible();
  await expect(page.getByRole('heading', { name: /shipping/i }).first()).toBeVisible();

  // Save stays disabled until something changes, so flip Debug Mode, save, then
  // flip it back and save again to leave the shop as it was.
  const debugMode = page.locator('.toggle-group').filter({ has: page.locator('.toggle-label', { hasText: /^Debug Mode$/ }) });
  const status = page.getByTestId('advanced-settings-save-status');

  await debugMode.locator('.toggle-slider').click();
  await settings.save();
  try {
    await settings.expectSavedSuccessfully();
    await expect(status).toHaveText(/All changes saved/);
  } finally {
    await debugMode.locator('.toggle-slider').click();
    await settings.save();
  }
  await expect(status).toHaveText(/All changes saved/);
});

test('advanced settings screen mounts', async ({ page }) => {
  const settings = new AdvancedSettingsPage(page);
  await settings.goto();
  await expect(page.locator('#mollie-advanced-settings-root')).toBeVisible();
});

test('advanced settings is reachable from the module sub-tab', async ({ page }) => {
  await page.goto('/admin1/index.php?controller=AdminMollieAuthentication');
  await page.locator('.btn-continue').click({ timeout: 5_000 }).catch(() => {});
  const settings = new AdvancedSettingsPage(page);
  await settings.gotoViaTab();
  await expect(page.locator('#mollie-advanced-settings-root')).toBeVisible();
});
