<?php
/**
 * Mollie       https://www.mollie.nl
 *
 * @author      Mollie B.V. <info@mollie.nl>
 * @copyright   Mollie B.V.
 * @license     https://github.com/mollie/PrestaShop/blob/master/LICENSE.md
 *
 * @see        https://github.com/mollie/PrestaShop
 * @codingStandardsIgnoreStart
 */

namespace Mollie\Tests\Unit\Install;

use Mollie\Adapter\ConfigurationAdapter;
use Mollie\Adapter\Shop;
use Mollie\Config\Config;
use Mollie\Install\Uninstall;
use Mollie\Install\UninstallerInterface;
use Mollie\Service\Api\ApiKeyHistoryService;
use Mollie\Service\SegmentTracker;
use PHPUnit\Framework\TestCase;

class UninstallTest extends TestCase
{
    public function testKeepsEveryShopsKeysInTheHistoryBeforeTheSettingsAreDeleted(): void
    {
        $calls = [];
        $keys = [
            1 => [Config::MOLLIE_API_KEY => 'live_shopone', Config::MOLLIE_API_KEY_TEST => 'test_shopone'],
            2 => [Config::MOLLIE_API_KEY => '', Config::MOLLIE_API_KEY_TEST => 'test_shoptwo'],
        ];

        $configuration = $this->createMock(ConfigurationAdapter::class);
        $configuration->method('get')->willReturnCallback(function ($key, $shopId) use ($keys) {
            return $keys[$shopId][$key];
        });
        $configuration->method('delete')->willReturnCallback(function ($key) use (&$calls) {
            $calls[] = 'delete ' . json_encode($key);
        });

        $history = $this->createMock(ApiKeyHistoryService::class);
        $history->method('record')->willReturnCallback(function (int $shopId, string $apiKey) use (&$calls) {
            $calls[] = 'record ' . $shopId . ' ' . $apiKey;
        });

        $shop = $this->createMock(Shop::class);
        $shop->method('getShopIds')->willReturn([1, 2]);

        $uninstall = new Uninstall(
            $this->createMock(UninstallerInterface::class),
            $configuration,
            $this->createMock(SegmentTracker::class),
            $history,
            $shop
        );

        self::assertTrue($uninstall->uninstall());
        self::assertSame(
            ['record 1 live_shopone', 'record 1 test_shopone', 'record 2 ', 'record 2 test_shoptwo'],
            array_slice($calls, 0, 4)
        );
        self::assertContains('delete ' . json_encode(Config::MOLLIE_API_KEY), array_slice($calls, 4));
    }

    public function testUninstallGoesOnWhenTheHistoryCannotBeSaved(): void
    {
        $history = $this->createMock(ApiKeyHistoryService::class);
        $history->method('record')->willThrowException(new \Exception('table missing'));

        $shop = $this->createMock(Shop::class);
        $shop->method('getShopIds')->willReturn([1]);

        $databaseUninstaller = $this->createMock(UninstallerInterface::class);
        $databaseUninstaller->expects($this->once())->method('uninstall');

        $uninstall = new Uninstall(
            $databaseUninstaller,
            $this->createMock(ConfigurationAdapter::class),
            $this->createMock(SegmentTracker::class),
            $history,
            $shop
        );

        self::assertTrue($uninstall->uninstall());
    }
}
