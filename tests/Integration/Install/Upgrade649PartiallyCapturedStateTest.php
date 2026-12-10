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

class Upgrade649PartiallyCapturedStateTest extends BaseTestCase
{
    private const COLOR = '#E67E22';
    private const HIDDEN_COLOR = '#000001';

    /** @var string|false */
    private $savedValue;

    /** @var int[] */
    private $recoloredStateIds = [];

    /** @var int */
    private $lastOrderStateId;

    protected function setUp()
    {
        parent::setUp();

        // BaseTestCase truncates tables after START TRANSACTION, which commits it, so restore by hand.
        $this->savedValue = \Configuration::get(Config::MOLLIE_STATUS_PARTIALLY_CAPTURED);
        $this->lastOrderStateId = (int) \Db::getInstance()->getValue(
            (new \DbQuery())->select('MAX(id_order_state)')->from('order_state')
        );
    }

    protected function tearDown()
    {
        foreach ($this->recoloredStateIds as $orderStateId) {
            \Db::getInstance()->update('order_state', ['color' => self::COLOR], 'id_order_state = ' . (int) $orderStateId);
        }

        $createdStates = new \PrestaShopCollection(\OrderState::class);
        $createdStates->where('id_order_state', '>', $this->lastOrderStateId);

        foreach ($createdStates as $orderState) {
            $orderState->delete();
        }

        \Configuration::deleteByName(Config::MOLLIE_STATUS_PARTIALLY_CAPTURED);

        if ($this->savedValue !== false) {
            $this->configuration->updateValue(Config::MOLLIE_STATUS_PARTIALLY_CAPTURED, $this->savedValue);
        }

        parent::tearDown();
    }

    public function testUpgradeCreatesTheStateWhenTheShopHasNone()
    {
        $this->hideExistingPartiallyCapturedStates();
        \Configuration::deleteByName(Config::MOLLIE_STATUS_PARTIALLY_CAPTURED);

        $this->assertTrue(upgrade_module_6_4_9(\Module::getInstanceByName('mollie')));

        $orderState = new \OrderState((int) $this->storedStateId());

        $this->assertGreaterThan($this->lastOrderStateId, (int) $orderState->id);
        $this->assertSame('mollie', $orderState->module_name);
        $this->assertSame(self::COLOR, $orderState->color);
        $this->assertTrue((bool) $orderState->logable);
        $this->assertFalse((bool) $orderState->send_email);
        $this->assertFalse((bool) $orderState->paid);
        $this->assertFalse((bool) $orderState->deleted);
    }

    public function testUpgradeReusesAnExistingModuleStateWithoutDuplicating()
    {
        $existingCount = $this->countPartiallyCapturedStates();
        \Configuration::deleteByName(Config::MOLLIE_STATUS_PARTIALLY_CAPTURED);

        upgrade_module_6_4_9(\Module::getInstanceByName('mollie'));
        upgrade_module_6_4_9(\Module::getInstanceByName('mollie'));

        $orderState = new \OrderState((int) $this->storedStateId());

        $this->assertTrue(\Validate::isLoadedObject($orderState));
        $this->assertSame(self::COLOR, $orderState->color);
        $this->assertSame(max($existingCount, 1), $this->countPartiallyCapturedStates());
    }

    public function testUpgradeKeepsAStateTheMerchantAlreadyMapped()
    {
        $mappedStateId = (int) \Configuration::get('PS_OS_PAYMENT');
        $this->configuration->updateValue(Config::MOLLIE_STATUS_PARTIALLY_CAPTURED, $mappedStateId);

        upgrade_module_6_4_9(\Module::getInstanceByName('mollie'));

        $this->assertSame($mappedStateId, (int) $this->storedStateId());
    }

    private function storedStateId()
    {
        \Configuration::loadConfiguration();

        return \Configuration::get(Config::MOLLIE_STATUS_PARTIALLY_CAPTURED);
    }

    private function hideExistingPartiallyCapturedStates(): void
    {
        $this->recoloredStateIds = array_map('intval', array_column(\Db::getInstance()->executeS(
            (new \DbQuery())
                ->select('id_order_state')
                ->from('order_state')
                ->where('module_name = "mollie"')
                ->where('UPPER(color) = "' . self::COLOR . '"')
        ) ?: [], 'id_order_state'));

        foreach ($this->recoloredStateIds as $orderStateId) {
            \Db::getInstance()->update('order_state', ['color' => self::HIDDEN_COLOR], 'id_order_state = ' . (int) $orderStateId);
        }
    }

    private function countPartiallyCapturedStates(): int
    {
        return (int) \Db::getInstance()->getValue(
            (new \DbQuery())
                ->select('COUNT(*)')
                ->from('order_state')
                ->where('module_name = "mollie"')
                ->where('UPPER(color) = "' . self::COLOR . '"')
                ->where('deleted = 0')
        );
    }
}
