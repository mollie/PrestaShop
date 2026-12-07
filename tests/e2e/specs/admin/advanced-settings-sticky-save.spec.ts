import { test, expect } from '../../fixtures/base';
import type { Page } from '@playwright/test';
import { AdvancedSettingsPage } from '../../pages/admin/advanced-settings-page';
import { skipIfDisconnected } from '../../helpers/module-state';

const openForm = async (page: Page) => {
  const settings = new AdvancedSettingsPage(page);
  await settings.goto();

  const rendered = await settings.waitForForm();
  skipIfDisconnected(!rendered, 'the advanced settings form did not render');

  return settings;
};

const debugModeGroup = (page: Page) =>
  page.locator('.toggle-group').filter({ has: page.locator('.toggle-label', { hasText: /^Debug Mode$/ }) });

test('the save footer is pinned to the viewport bottom and starts clean', async ({ page }) => {
  await openForm(page);
  await page.evaluate(() => window.scrollTo(0, 0));

  const save = page.getByTestId('advanced-settings-save');
  const box = await save.boundingBox();
  const viewport = page.viewportSize();
  expect(box).not.toBeNull();
  expect(viewport).not.toBeNull();

  const gap = viewport!.height - (box!.y + box!.height);
  expect(gap).toBeGreaterThanOrEqual(0);
  expect(gap).toBeLessThan(30);

  await expect(page.getByTestId('advanced-settings-save-status')).toHaveText(/All changes saved/);
  await expect(save).toBeDisabled();
});

test('the footer only floats while pinned and closes the panel at the end of the page', async ({ page }) => {
  await openForm(page);
  const footer = page.locator('.settings-footer');

  await page.evaluate(() => window.scrollTo(0, 0));
  await expect(footer).toHaveClass(/is-pinned/);

  await page.evaluate(() => window.scrollTo(0, document.body.scrollHeight));
  await expect(footer).not.toHaveClass(/is-pinned/);

  const edges = await page.evaluate(() => {
    const footerBox = document.querySelector('.settings-footer')!.getBoundingClientRect();
    const panelBox = document.querySelector('.advanced-settings')!.getBoundingClientRect();

    return [footerBox.left - panelBox.left, panelBox.right - footerBox.right, panelBox.bottom - footerBox.bottom].map(Math.round);
  });
  expect(edges).toEqual([0, 0, 0]);
});

test('a select scrolled under the pinned footer stays behind it', async ({ page }) => {
  await openForm(page);

  // Select wrappers carry their own z-index, so the footer must stack above them.
  const footerIsOnTop = await page.evaluate(() => {
    window.scrollTo(0, 0);
    const footer = document.querySelector('.settings-footer')!;
    const footerBox = footer.getBoundingClientRect();
    const select = [...document.querySelectorAll('.settings-section .relative')].find(
      (el) => el.getBoundingClientRect().top > footerBox.bottom
    )!;
    const selectBox = select.getBoundingClientRect();
    const footerMiddle = footerBox.top + footerBox.height / 2;
    window.scrollBy(0, selectBox.top + selectBox.height / 2 - footerMiddle);

    const box = select.getBoundingClientRect();
    const hit = document.elementFromPoint(box.left + box.width / 2, footer.getBoundingClientRect().top + footerBox.height / 2);

    return footer.contains(hit);
  });

  expect(footerIsOnTop).toBe(true);
});

test('on a phone the footer buttons fit inside the footer', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await openForm(page);
  await debugModeGroup(page).locator('.toggle-slider').click();
  await expect(page.getByTestId('advanced-settings-save-status')).toContainText('Unsaved changes');

  const footer = (await page.locator('.settings-footer').boundingBox())!;
  for (const id of ['advanced-settings-discard', 'advanced-settings-save']) {
    const button = (await page.getByTestId(id).boundingBox())!;
    expect(button.x).toBeGreaterThanOrEqual(footer.x);
    expect(button.x + button.width).toBeLessThanOrEqual(footer.x + footer.width);
  }
});

test('changing a setting marks the form dirty and discard restores it', async ({ page }) => {
  await openForm(page);

  const group = debugModeGroup(page);
  const checkbox = group.locator('input[type=checkbox]');
  const status = page.getByTestId('advanced-settings-save-status');
  const save = page.getByTestId('advanced-settings-save');
  const discard = page.getByTestId('advanced-settings-discard');

  const wasChecked = await checkbox.isChecked();
  await group.locator('.toggle-slider').click();
  await expect(checkbox).toBeChecked({ checked: !wasChecked });

  await expect(status).toContainText('Unsaved changes');
  await expect(save).toBeEnabled();

  await discard.click();

  await expect(checkbox).toBeChecked({ checked: wasChecked });
  await expect(status).toHaveText(/All changes saved/);
  await expect(save).toBeDisabled();
  await expect(discard).toBeDisabled();
});
