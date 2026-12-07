import { test, expect } from '../../fixtures/base';
import type { Page } from '@playwright/test';
import { PaymentMethodsPage } from '../../pages/admin/payment-methods-page';
import { skipIfDisconnected } from '../../helpers/module-state';

const TOGGLE = '[data-testid^="payment-method-"][data-testid$="-toggle"]';

// A fresh shop may list every method under Disabled, so take the first card with settings from whichever tab has one.
const openFirstCard = async (page: Page) => {
  const methods = new PaymentMethodsPage(page);
  await methods.goto();
  await page.getByText(/enabled payment methods/i).first().waitFor({ timeout: 30_000 }).catch(() => {});

  for (const showTab of [() => methods.showEnabled(), () => methods.showDisabled()]) {
    await showTab().catch(() => {});
    const toggle = page.locator(TOGGLE).first();
    const found = await toggle
      .waitFor({ state: 'attached', timeout: 10_000 })
      .then(() => true)
      .catch(() => false);
    if (!found) continue;

    const id = (await toggle.getAttribute('data-testid'))!.replace(/^payment-method-/, '').replace(/-toggle$/, '');
    await methods.toggleSettings(id);
    await page.getByTestId(`payment-method-${id}-save`).waitFor({ timeout: 10_000 });

    return id;
  }

  skipIfDisconnected(true, 'the Mollie method list is empty');
  return '';
};

const scrollCardTop = (page: Page, id: string) =>
  page.evaluate((testId) => {
    window.scrollBy(0, document.querySelector(`[data-testid="${testId}"]`)!.getBoundingClientRect().top);
  }, `payment-method-${id}`);

test('the card footer is pinned to the viewport bottom and starts clean', async ({ page }) => {
  const id = await openFirstCard(page);
  const footer = page.getByTestId(`payment-method-${id}`).locator('[data-pinned]');
  const save = page.getByTestId(`payment-method-${id}-save`);

  await expect(page.getByTestId(`payment-method-${id}-save-status`)).toHaveText(/All changes saved/);
  await expect(save).toBeDisabled();
  await expect(page.getByTestId(`payment-method-${id}-discard`)).toBeDisabled();

  await scrollCardTop(page, id);
  await expect(footer).toHaveAttribute('data-pinned', 'true');

  const box = await save.boundingBox();
  const viewport = page.viewportSize();
  expect(box).not.toBeNull();
  expect(viewport).not.toBeNull();

  const gap = viewport!.height - (box!.y + box!.height);
  expect(gap).toBeGreaterThanOrEqual(0);
  expect(gap).toBeLessThan(30);
});

test('changing a setting marks the card dirty and discard restores it', async ({ page }) => {
  const id = await openFirstCard(page);
  const card = page.getByTestId(`payment-method-${id}`);
  const enabledSwitch = page.getByTestId(`payment-method-${id}-enabled-switch`);
  const status = page.getByTestId(`payment-method-${id}-save-status`);
  const save = page.getByTestId(`payment-method-${id}-save`);
  const discard = page.getByTestId(`payment-method-${id}-discard`);
  const name = ((await card.locator('span[class="font-medium"]').first().textContent()) ?? '').trim();

  const wasChecked = await enabledSwitch.getAttribute('aria-checked');
  await enabledSwitch.click();
  await expect(enabledSwitch).not.toHaveAttribute('aria-checked', wasChecked!);

  await expect(status).toContainText(`${name}: unsaved changes`);
  await expect(save).toBeEnabled();
  await expect(discard).toBeEnabled();

  await discard.click();

  await expect(enabledSwitch).toHaveAttribute('aria-checked', wasChecked!);
  await expect(status).toHaveText(/All changes saved/);
  await expect(save).toBeDisabled();
  await expect(discard).toBeDisabled();
});

test('the footer only floats while pinned and closes the card at its end', async ({ page }) => {
  const id = await openFirstCard(page);
  const footer = page.getByTestId(`payment-method-${id}`).locator('[data-pinned]');

  await scrollCardTop(page, id);
  await expect(footer).toHaveAttribute('data-pinned', 'true');

  await page.evaluate((testId) => {
    const cardBox = document.querySelector(`[data-testid="${testId}"]`)!.getBoundingClientRect();
    window.scrollBy(0, cardBox.bottom - window.innerHeight + 40);
  }, `payment-method-${id}`);
  await expect(footer).toHaveAttribute('data-pinned', 'false');

  const edges = await page.evaluate((methodId) => {
    const card = document.querySelector(`[data-testid="payment-method-${methodId}"]`)!;
    const cardBox = card.getBoundingClientRect();
    const style = getComputedStyle(card);
    const footerBox = card.querySelector('[data-pinned]')!.getBoundingClientRect();

    return [
      footerBox.left - (cardBox.left + parseFloat(style.borderLeftWidth)),
      cardBox.right - parseFloat(style.borderRightWidth) - footerBox.right,
      cardBox.bottom - parseFloat(style.borderBottomWidth) - footerBox.bottom,
    ].map(Math.round);
  }, id);
  expect(edges).toEqual([0, 0, 0]);
});

test('on a phone the footer buttons fit inside the footer', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  const id = await openFirstCard(page);

  await page.getByTestId(`payment-method-${id}-enabled-switch`).click();
  await expect(page.getByTestId(`payment-method-${id}-save-status`)).toContainText('unsaved changes');

  const footer = (await page.getByTestId(`payment-method-${id}`).locator('[data-pinned]').boundingBox())!;
  for (const testId of [`payment-method-${id}-discard`, `payment-method-${id}-save`]) {
    const button = (await page.getByTestId(testId).boundingBox())!;
    expect(button.x).toBeGreaterThanOrEqual(footer.x);
    expect(button.x + button.width).toBeLessThanOrEqual(footer.x + footer.width);
  }
});

test('a fee tax calculation still running does not bring back discarded values', async ({ page }) => {
  const id = await openFirstCard(page);
  const card = page.getByTestId(`payment-method-${id}`);
  const status = page.getByTestId(`payment-method-${id}-save-status`);

  // Hold the calculation so it answers only after Discard was clicked.
  let held = 0;
  await page.route(
    () => true,
    async (route) => {
      if (!(route.request().postData() ?? '').includes('updateFixedPaymentFeePrice')) return route.fallback();
      held += 1;
      await new Promise((resolve) => setTimeout(resolve, 1_500));
      await route.fulfill({ json: { error: false, paymentFeeTaxIncl: '12.00', paymentFeeTaxExcl: '9.92' } });
    }
  );

  // The calculation only runs with a tax rules group, and a test shop may have none.
  await page.evaluate(() => {
    const config = (window as unknown as { molliePaymentMethodsConfig: { taxRulesGroups: unknown[] } }).molliePaymentMethodsConfig;
    config.taxRulesGroups = [{ value: '999', label: 'Test VAT' }];
  });

  await card.getByRole('button', { name: 'Payment fees' }).click();
  const feeType = card.getByRole('button', { name: /No fee|Fixed fee|Percentage fee|Combined fee/ }).first();
  if (!/Fixed fee|Combined fee/.test(await feeType.innerText())) {
    await feeType.click();
    await card.getByRole('button', { name: 'Fixed fee', exact: true }).last().click();
  }

  const taxGroup = card.locator('div', { has: page.getByText('Tax rules group for fixed fee', { exact: true }) }).locator('> div > button').first();
  if ((await taxGroup.innerText()).trim() !== 'Test VAT') {
    await taxGroup.click();
    await card.getByRole('button', { name: 'Test VAT', exact: true }).click();
  }

  const calculation = page.waitForRequest((r) => (r.postData() ?? '').includes('updateFixedPaymentFeePrice'));
  await card.getByPlaceholder('0.00').first().fill('12');
  await expect(status).toContainText('unsaved changes');

  // Clicking Discard blurs the fee field, which starts the calculation.
  await page.getByTestId(`payment-method-${id}-discard`).click();
  await calculation;
  await page.waitForTimeout(2_500);
  expect(held).toBeGreaterThan(0);

  await expect(status).toHaveText(/All changes saved/);
});
