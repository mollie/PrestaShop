import type { Page } from '@playwright/test';
import { dismissInvalidTokenWall } from '../../helpers/orders';

export class AuthorizationPage {
  constructor(private page: Page) {}

  /**
   * Opens the screen and empties the key field once the stored key has loaded
   * into it. The screen fetches the full stored key, and a failing test gets a
   * snapshot of the page attached to its error, field values included.
   */
  async goto(controller = 'AdminModules&configure=mollie') {
    const settingsLoaded = this.page.waitForResponse((r) => r.url().includes('action=getCurrentSettings'), {
      timeout: 30_000,
    });
    await this.page.goto(`/admin1/index.php?controller=${controller}`);
    await dismissInvalidTokenWall(this.page);
    await this.page.locator('#mollie-authentication-root').waitFor({ timeout: 30_000 });
    await settingsLoaded;
    const input = this.page.getByTestId('mollie-api-key-input');
    await input.waitFor({ timeout: 30_000 });
    // React fills the field a moment after the response; a shop with no key
    // stored leaves it empty.
    await this.page
      .waitForFunction((el) => (el as HTMLInputElement).value !== '', await input.elementHandle(), { timeout: 5_000 })
      .catch(() => {});
    await this.enterApiKey('');
  }

  async connect(apiKey: string, mode: 'live' | 'test') {
    await this.page.getByTestId(`mollie-mode-${mode}`).click();
    await this.enterApiKey(apiKey);
    await this.page.getByTestId('mollie-connect-button').click();
  }

  /**
   * Sets the key inside the page instead of `fill()`: Playwright writes a
   * filled value into the step title, and step titles are part of every
   * report this suite uploads. The native setter is what makes React see
   * the change on its controlled input.
   */
  private async enterApiKey(apiKey: string) {
    await this.page.getByTestId('mollie-api-key-input').evaluate((input, value) => {
      const setter = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')!.set!;
      setter.call(input, value);
      input.dispatchEvent(new Event('input', { bubbles: true }));
    }, apiKey);
  }

  /**
   * Empties the key field. A failing test gets a snapshot of the page attached
   * to its error, and that snapshot prints field values, password fields too.
   * Call it in a `finally` once the connect round trip is over.
   */
  async clearApiKey() {
    // Best effort: in a `finally`, an error here would hide the one that matters.
    try {
      const input = this.page.getByTestId('mollie-api-key-input');
      if (this.page.isClosed() || (await input.count()) === 0) return;
      await this.enterApiKey('');
    } catch {
      // The page closed or navigated away, so the field is gone with it.
    }
  }

  async isConnected(): Promise<boolean> {
    return this.page.getByTestId('mollie-connection-status').isVisible();
  }
}
