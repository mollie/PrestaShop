import type { Page } from '@playwright/test';
import { dismissInvalidTokenWall } from '../../helpers/orders';

export class AuthorizationPage {
  constructor(private page: Page) {}

  async goto() {
    await this.page.goto('/admin1/index.php?controller=AdminModules&configure=mollie');
    await dismissInvalidTokenWall(this.page);
    await this.page.locator('#mollie-authentication-root').waitFor({ timeout: 30_000 });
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
    const input = this.page.getByTestId('mollie-api-key-input');
    if (this.page.isClosed() || (await input.count()) === 0) return;
    await this.enterApiKey('');
  }

  async isConnected(): Promise<boolean> {
    return this.page.getByTestId('mollie-connection-status').isVisible();
  }
}
