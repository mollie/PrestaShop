import { test as setup, expect } from '@playwright/test';
import { envValueOr, adminUrl } from '../helpers/env';
import { NO_RECORDING } from '../helpers/mollie-key';
import { setValueQuietly } from '../helpers/secret-input';

setup.use(NO_RECORDING);

const email = envValueOr('E2E_BO_EMAIL', 'demo@prestashop.com');
const password = envValueOr('E2E_BO_PASSWORD', 'prestashop_demo');
const authFile = '.auth/bo.json';

setup('authenticate as BO admin', async ({ page }) => {
  await page.goto(adminUrl('/'));
  await page.locator('#email').fill(email);
  await setValueQuietly(page.locator('#passwd'), password);
  await page.locator('#submit_login').click();
  await expect(page.locator('#header_logo, #header_infos').first()).toBeVisible({ timeout: 15_000 });
  await page.context().storageState({ path: authFile });
});
