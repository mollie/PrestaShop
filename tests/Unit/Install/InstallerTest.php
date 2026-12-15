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
use Mollie\Config\Config;
use Mollie\Install\Installer;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use ReflectionProperty;

class InstallerTest extends TestCase
{
    public function testInstallRegistersTheCheckoutTopHook(): void
    {
        $this->assertContains('displayPersonalInformationTop', Installer::getHooks());
    }

    public function testNewInstallsHaveExpressFullyOn(): void
    {
        $saved = [];
        $configuration = $this->createMock(ConfigurationAdapter::class);
        $configuration->method('updateValue')->willReturnCallback(function ($key, $value) use (&$saved) {
            if (!is_string($key)) {
                return;
            }

            $saved[$key] = $value;
        });

        $installer = $this->getMockBuilder(Installer::class)
            ->disableOriginalConstructor()
            ->setMethods(null)
            ->getMock();

        $property = new ReflectionProperty(Installer::class, 'configurationAdapter');
        $property->setAccessible(true);
        $property->setValue($installer, $configuration);

        $initConfig = new ReflectionMethod(Installer::class, 'initConfig');
        $initConfig->setAccessible(true);
        $initConfig->invoke($installer);

        foreach ([
            Config::MOLLIE_EXPRESS_COMPONENT_ENABLED,
            Config::MOLLIE_EXPRESS_COMPONENT_APPLEPAY,
            Config::MOLLIE_EXPRESS_COMPONENT_GOOGLEPAY,
            Config::MOLLIE_EXPRESS_COMPONENT_PAYPAL,
            Config::MOLLIE_EXPRESS_COMPONENT_PLACEMENT_CART,
            Config::MOLLIE_EXPRESS_COMPONENT_PLACEMENT_CHECKOUT,
            Config::MOLLIE_EXPRESS_COMPONENT_PLACEMENT_PAYMENT,
        ] as $key) {
            $this->assertArrayHasKey($key, $saved, sprintf('%s is not set on install', $key));
            $this->assertSame(1, $saved[$key], sprintf('%s is not on after install', $key));
        }
    }

    public function testInstallWritesTheDefaultsForAllShopsAndEveryShop(): void
    {
        $globalKeys = [];
        $shopIdsByKey = [];
        $configuration = $this->createMock(ConfigurationAdapter::class);
        $configuration->method('updateGlobalValue')->willReturnCallback(function ($key) use (&$globalKeys) {
            if (!is_string($key)) {
                return;
            }

            $globalKeys[] = $key;
        });
        $configuration->method('updateValue')->willReturnCallback(function ($key, $value, $idShop = null) use (&$shopIdsByKey) {
            if (!is_string($key)) {
                return;
            }

            $shopIdsByKey[$key][] = $idShop;
        });

        $installer = $this->getMockBuilder(Installer::class)
            ->disableOriginalConstructor()
            ->setMethods(null)
            ->getMock();

        $property = new ReflectionProperty(Installer::class, 'configurationAdapter');
        $property->setAccessible(true);
        $property->setValue($installer, $configuration);

        $initConfig = new ReflectionMethod(Installer::class, 'initConfig');
        $initConfig->setAccessible(true);
        $initConfig->invoke($installer);
        $installer->setDefaultCarrierStatuses();

        $shopIds = array_values(array_map('intval', \Shop::getShops(false, null, true)));

        foreach ([
            Config::MOLLIE_STATUS_OPEN,
            Config::MOLLIE_STATUS_PAID,
            Config::MOLLIE_STATUS_CANCELED,
            Config::MOLLIE_MAIL_WHEN_PAID,
            Config::MOLLIE_API,
            Config::MOLLIE_PAYMENTSCREEN_LOCALE,
            Config::MOLLIE_EXPRESS_COMPONENT_ENABLED,
            Config::MOLLIE_AUTO_SHIP_STATUSES,
        ] as $key) {
            $this->assertContains($key, $globalKeys, sprintf('%s has no default for all shops', $key));
            $this->assertSame($shopIds, $shopIdsByKey[$key] ?? [], sprintf('%s is not set in every shop', $key));
        }
    }

    public function testInstallMapsEveryShopToTheStatusOfThatShop(): void
    {
        $savedByShop = [];
        $configuration = $this->createMock(ConfigurationAdapter::class);
        $configuration->method('get')->willReturnCallback(function ($key, $idShop = null) {
            return $key . '@' . (int) $idShop;
        });
        $configuration->method('updateValue')->willReturnCallback(function ($key, $value, $idShop = null) use (&$savedByShop) {
            if (!is_string($key)) {
                return;
            }

            $savedByShop[$key][(int) $idShop] = $value;
        });

        $installer = $this->getMockBuilder(Installer::class)
            ->disableOriginalConstructor()
            ->setMethods(null)
            ->getMock();

        $property = new ReflectionProperty(Installer::class, 'configurationAdapter');
        $property->setAccessible(true);
        $property->setValue($installer, $configuration);

        $initConfig = new ReflectionMethod(Installer::class, 'initConfig');
        $initConfig->setAccessible(true);
        $initConfig->invoke($installer);

        foreach (\Shop::getShops(false, null, true) as $shopId) {
            $shopId = (int) $shopId;

            $this->assertSame(Config::MOLLIE_STATUS_AWAITING . '@' . $shopId, $savedByShop[Config::MOLLIE_STATUS_OPEN][$shopId]);
            $this->assertSame('PS_OS_PAYMENT@' . $shopId, $savedByShop[Config::MOLLIE_STATUS_PAID][$shopId]);
            $this->assertSame(Config::MOLLIE_STATUS_PARTIALLY_SHIPPED . '@' . $shopId, $savedByShop[Config::MOLLIE_STATUS_SHIPPING][$shopId]);
        }
    }
}
