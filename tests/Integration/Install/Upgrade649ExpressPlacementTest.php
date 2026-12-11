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

namespace Mollie\Tests\Integration\Install;

use Mollie\Config\Config;
use Mollie\Tests\Integration\BaseTestCase;

require_once __DIR__ . '/../../../upgrade/Upgrade-6.4.9.php';

class Upgrade649ExpressPlacementTest extends BaseTestCase
{
    private const KEYS = [
        Config::MOLLIE_EXPRESS_COMPONENT_PLACEMENT_PAYMENT,
        Config::MOLLIE_EXPRESS_COMPONENT_PLACEMENT_CART,
        Config::MOLLIE_EXPRESS_COMPONENT_PLACEMENT_CHECKOUT,
    ];

    /** @var array<string, string|false> */
    private $savedValues = [];

    protected function setUp()
    {
        parent::setUp();

        // BaseTestCase truncates tables after START TRANSACTION, which commits it, so restore by hand.
        foreach (self::KEYS as $key) {
            $this->savedValues[$key] = \Configuration::getGlobalValue($key);
        }
    }

    protected function tearDown()
    {
        foreach ($this->savedValues as $key => $value) {
            \Configuration::deleteByName($key);

            if ($value !== false) {
                \Configuration::updateGlobalValue($key, $value);
            }
        }

        parent::tearDown();
    }

    public function testUpgradeKeepsExpressOnThePaymentStepOnly()
    {
        foreach (self::KEYS as $key) {
            \Configuration::deleteByName($key);
        }

        upgrade_module_6_4_9(\Module::getInstanceByName('mollie'));

        $this->assertNotFalse(\Configuration::getGlobalValue(Config::MOLLIE_EXPRESS_COMPONENT_PLACEMENT_CHECKOUT));
        $this->assertSame(1, (int) \Configuration::getGlobalValue(Config::MOLLIE_EXPRESS_COMPONENT_PLACEMENT_PAYMENT));
        $this->assertSame(0, (int) \Configuration::getGlobalValue(Config::MOLLIE_EXPRESS_COMPONENT_PLACEMENT_CART));
        $this->assertSame(0, (int) \Configuration::getGlobalValue(Config::MOLLIE_EXPRESS_COMPONENT_PLACEMENT_CHECKOUT));
    }

    public function testUpgradeKeepsPlacementsTheMerchantAlreadySaved()
    {
        \Configuration::updateGlobalValue(Config::MOLLIE_EXPRESS_COMPONENT_PLACEMENT_CART, 1);

        upgrade_module_6_4_9(\Module::getInstanceByName('mollie'));

        $this->assertSame(1, (int) \Configuration::getGlobalValue(Config::MOLLIE_EXPRESS_COMPONENT_PLACEMENT_CART));
    }
}
