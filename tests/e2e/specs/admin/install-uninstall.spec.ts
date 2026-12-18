import { test, expect } from '../../fixtures/base';
import { AdvancedSettingsPage } from '../../pages/admin/advanced-settings-page';
import { AuthorizationPage } from '../../pages/admin/authorization-page';
import { NO_RECORDING } from '../../helpers/mollie-key';

// Every test here starts on the screen that loads the stored API key; a trace
// keeps that response.
test.use(NO_RECORDING);

/**
 * The uninstall/reinstall cycle itself is driven by the
 * `installing-uninstalling-enabling-module` Makefile target that runs before
 * this project. This test asserts what that target never did: that the module
 * is left in a working, error-free state afterwards.
 */
test('module is left configurable after the uninstall/reinstall cycle', async ({ page }) => {
  await new AuthorizationPage(page).goto();
  await expect(page.locator('#mollie-authentication-root')).toBeVisible();
});

test('module tabs are all registered', async ({ page }) => {
  await new AuthorizationPage(page).goto('AdminMollieAuthentication');

  for (const tab of [
    'subtab-AdminMollieAuthenticationParent',
    'subtab-AdminMolliePaymentMethodsParent',
    'subtab-AdminMollieAdvancedSettingsParent',
    'subtab-AdminMollieSubscriptionOrdersParent',
    'subtab-AdminMollieLogsParent',
  ]) {
    await expect(page.locator(`#${tab}`)).toHaveCount(1);
  }
  await expect(page.locator('#subtab-AdminMollieSubscriptionFAQParent')).toHaveCount(0);
});

test('advanced settings is reachable from the module sub-tab', async ({ page }) => {
  await new AuthorizationPage(page).goto('AdminMollieAuthentication');
  const settings = new AdvancedSettingsPage(page);
  await settings.gotoViaTab();
  await expect(page.locator('#mollie-advanced-settings-root')).toBeVisible();
});
