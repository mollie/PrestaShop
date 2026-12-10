import type { Locator } from '@playwright/test';

/**
 * Sets a field inside the page instead of with `fill()`: Playwright writes a
 * filled value into the step title, and step titles are part of every report.
 * The native setter plus an `input` event is what makes React see the change
 * on a controlled input.
 */
export async function setValueQuietly(input: Locator, value: string) {
  await input.evaluate((el, v) => {
    const setter = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')!.set!;
    setter.call(el, v);
    el.dispatchEvent(new Event('input', { bubbles: true }));
  }, value);
}
