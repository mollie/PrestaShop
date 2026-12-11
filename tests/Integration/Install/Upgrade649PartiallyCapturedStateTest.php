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
use Mollie\Install\OrderStateInstaller;
use Mollie\Service\OrderStateImageService;
use Mollie\Tests\Integration\BaseTestCase;

require_once __DIR__ . '/../../../upgrade/Upgrade-6.4.9.php';

class Upgrade649PartiallyCapturedStateTest extends BaseTestCase
{
    private const COLOR = '#E67E22';
    private const HIDDEN_COLOR = '#000001';

    /** @var array<int, array<string, mixed>> */
    private $savedRows = [];

    /** @var int[] */
    private $recoloredStateIds = [];

    /** @var int */
    private $lastOrderStateId;

    protected function setUp()
    {
        parent::setUp();

        // BaseTestCase truncates tables after START TRANSACTION, which commits it, so restore by hand.
        $this->savedRows = \Db::getInstance()->executeS(
            (new \DbQuery())
                ->select('*')
                ->from('configuration')
                ->where('name = "' . pSQL(Config::MOLLIE_STATUS_PARTIALLY_CAPTURED) . '"')
        ) ?: [];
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
            $this->getService(OrderStateImageService::class)->deleteOrderStateLogo((int) $orderState->id);
            $orderState->delete();
        }

        \Configuration::deleteByName(Config::MOLLIE_STATUS_PARTIALLY_CAPTURED);

        foreach ($this->savedRows as $row) {
            \Db::getInstance()->insert('configuration', array_map(function ($value) {
                return $value === null ? null : pSQL((string) $value);
            }, $row), true);
        }

        \Configuration::loadConfiguration();

        parent::tearDown();
    }

    public function testUpgradeCreatesTheStateWhenTheShopHasNone()
    {
        $this->hideExistingPartiallyCapturedStates();
        \Configuration::deleteByName(Config::MOLLIE_STATUS_PARTIALLY_CAPTURED);

        $this->assertTrue(upgrade_module_6_4_9(\Module::getInstanceByName('mollie')));

        $orderState = new \OrderState((int) $this->storedStateId(), (int) \Configuration::get('PS_LANG_DEFAULT'));

        $this->assertGreaterThan($this->lastOrderStateId, (int) $orderState->id);
        $this->assertSame('Partially captured by Mollie', $orderState->name);
        $this->assertSame('mollie', $orderState->module_name);
        $this->assertSame(self::COLOR, $orderState->color);
        $this->assertTrue((bool) $orderState->logable);
        $this->assertFalse((bool) $orderState->send_email);
        $this->assertFalse((bool) $orderState->invoice);
        $this->assertFalse((bool) $orderState->delivery);
        $this->assertFalse((bool) $orderState->shipped);
        $this->assertFalse((bool) $orderState->paid);
        $this->assertFalse((bool) $orderState->pdf_invoice);
        $this->assertFalse((bool) $orderState->hidden);
        $this->assertFalse((bool) $orderState->deleted);
        $this->assertFileExists(_PS_ORDER_STATE_IMG_DIR_ . (int) $orderState->id . '.gif');
    }

    public function testUpgradeFindsTheModuleStateWhenTheSettingIsMissing()
    {
        $createdStateId = $this->createStateThroughUpgrade();

        \Configuration::deleteByName(Config::MOLLIE_STATUS_PARTIALLY_CAPTURED);
        upgrade_module_6_4_9(\Module::getInstanceByName('mollie'));

        $this->assertSame($createdStateId, (int) $this->storedStateId());
        $this->assertSame(1, $this->countPartiallyCapturedStates());
    }

    public function testInstallerReusesTheStateTheUpgradeCreated()
    {
        $createdStateId = $this->createStateThroughUpgrade();

        \Configuration::deleteByName(Config::MOLLIE_STATUS_PARTIALLY_CAPTURED);
        $this->getService(OrderStateInstaller::class)->installPartiallyCapturedState();

        $this->assertSame($createdStateId, (int) $this->storedStateId());
        $this->assertSame(1, $this->countPartiallyCapturedStates());
    }

    public function testUpgradeKeepsAStateTheMerchantAlreadyMapped()
    {
        $mappedStateId = (int) \Configuration::get('PS_OS_PAYMENT');
        $this->configuration->updateValue(Config::MOLLIE_STATUS_PARTIALLY_CAPTURED, $mappedStateId);

        upgrade_module_6_4_9(\Module::getInstanceByName('mollie'));

        $this->assertSame($mappedStateId, (int) $this->storedStateId());
    }

    public function testUpgradeKeepsAShopThatSkipsTheStatus()
    {
        $this->configuration->updateValue(Config::MOLLIE_STATUS_PARTIALLY_CAPTURED, 0);

        upgrade_module_6_4_9(\Module::getInstanceByName('mollie'));

        $this->assertSame('0', (string) $this->storedStateId());
    }

    private function createStateThroughUpgrade(): int
    {
        $this->hideExistingPartiallyCapturedStates();
        \Configuration::deleteByName(Config::MOLLIE_STATUS_PARTIALLY_CAPTURED);
        upgrade_module_6_4_9(\Module::getInstanceByName('mollie'));

        return (int) $this->storedStateId();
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
        return (int) $this->getCountFromDatabase(\OrderState::class, [
            'module_name' => 'mollie',
            'color' => self::COLOR,
            'deleted' => 0,
        ]);
    }
}
