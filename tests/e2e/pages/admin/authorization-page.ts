import { expect, type Page } from '@playwright/test';
import { dismissInvalidTokenWall } from '../../helpers/orders';
import { setValueQuietly } from '../../helpers/secret-input';
import { adminUrl } from '../../helpers/env';

export class AuthorizationPage {
  constructor(private page: Page) {}

  private get keyInput() {
    return this.page.getByTestId('mollie-api-key-input');
  }

  /** Opens the screen and empties the stored key it loads, see `clearApiKey`. */
  async goto(controller = 'AdminModules&configure=mollie') {
    const settingsLoaded = this.page.waitForResponse((r) => r.url().includes('action=getCurrentSettings'), {
      timeout: 30_000,
    });
    // Marked as handled, so a failed goto below does not leave it rejecting later.
    settingsLoaded.catch(() => {});
    await this.page.goto(adminUrl(`/index.php?controller=${controller}`));
    await dismissInvalidTokenWall(this.page);
    const { data } = await (await settingsLoaded).json();
    await this.keyInput.waitFor({ timeout: 30_000 });
    if (data?.environment === 'live' ? data?.live_api_key : data?.test_api_key) {
      // React fills the field a moment after the response.
      await this.page.waitForFunction((el) => (el as HTMLInputElement).value !== '', await this.keyInput.elementHandle(), {
        timeout: 5_000,
      });
    }
    await setValueQuietly(this.keyInput, '');
  }

  async connect(apiKey: string, mode: 'live' | 'test') {
    await this.page.getByTestId(`mollie-mode-${mode}`).click();
    await setValueQuietly(this.keyInput, apiKey);
    await this.page.getByTestId('mollie-connect-button').click();
  }

  /**
   * Connects a real key and waits for the connected status. Only `expect.poll`
   * while the key sits in the field: a failing locator assertion attaches a
   * page snapshot taken at that instant, field values included, before the
   * `finally` can empty the field.
   */
  async connectAndWaitForConnected(apiKey: string, mode: 'live' | 'test') {
    try {
      await this.connect(apiKey, mode);
      await expect.poll(() => this.isConnected(), { timeout: 15_000 }).toBe(true);
    } finally {
      await this.clearApiKey();
    }
  }

  /**
   * Empties the key field. A failing test gets a snapshot of the page attached
   * to its error, and that snapshot prints field values, password fields too.
   * Best effort: it runs in `finally` blocks, where an error would hide the one
   * that matters.
   */
  async clearApiKey() {
    try {
      if (this.page.isClosed() || (await this.keyInput.count()) === 0) return;
      await setValueQuietly(this.keyInput, '');
    } catch {
      // The page closed or navigated away, so the field is gone with it.
    }
  }

  async isConnected(): Promise<boolean> {
    return this.page.getByTestId('mollie-connection-status').isVisible();
  }
}
