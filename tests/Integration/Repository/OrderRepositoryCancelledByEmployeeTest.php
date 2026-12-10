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

namespace Mollie\Tests\Integration\Repository;

use Configuration;
use Db;
use Mollie\Repository\OrderRepositoryInterface;
use Mollie\Tests\Integration\BaseTestCase;

class OrderRepositoryCancelledByEmployeeTest extends BaseTestCase
{
    const ORDER_ID = 989899;

    /** @var OrderRepositoryInterface */
    private $orderRepository;

    protected function setUp()
    {
        parent::setUp();

        $this->orderRepository = $this->getService(OrderRepositoryInterface::class);
    }

    protected function tearDown()
    {
        Db::getInstance()->delete('orders', '`id_order` = ' . self::ORDER_ID);
        Db::getInstance()->delete('order_history', '`id_order` = ' . self::ORDER_ID);

        parent::tearDown();
    }

    public function testItIsTrueWhenStaffSetTheCanceledStatus()
    {
        $this->insertOrder($this->canceledState(), [[$this->canceledState(), 1]]);

        $this->assertTrue($this->orderRepository->isCancelledByEmployee(self::ORDER_ID));
    }

    public function testItIsFalseWhenTheWebhookSetTheCanceledStatus()
    {
        $this->insertOrder($this->canceledState(), [[$this->canceledState(), 0]]);

        $this->assertFalse($this->orderRepository->isCancelledByEmployee(self::ORDER_ID));
    }

    public function testItIsFalseWhenStaffCancelledButTheOrderMovedOn()
    {
        $awaiting = (int) Configuration::get('PS_OS_BANKWIRE');
        $this->insertOrder($awaiting, [[$this->canceledState(), 1], [$awaiting, 1]]);

        $this->assertFalse($this->orderRepository->isCancelledByEmployee(self::ORDER_ID));
    }

    public function testItIsFalseWhenTheWebhookCancelsAfterStaffReopenedTheOrder()
    {
        $awaiting = (int) Configuration::get('PS_OS_BANKWIRE');
        $this->insertOrder($this->canceledState(), [
            [$this->canceledState(), 1],
            [$awaiting, 1],
            [$this->canceledState(), 0],
        ]);

        $this->assertFalse($this->orderRepository->isCancelledByEmployee(self::ORDER_ID));
    }

    public function testItIsFalseForAnUnknownOrder()
    {
        $this->assertFalse($this->orderRepository->isCancelledByEmployee(self::ORDER_ID));
    }

    private function canceledState()
    {
        return (int) Configuration::get('PS_OS_CANCELED');
    }

    /**
     * @param int $currentState
     * @param array<int, array{0: int, 1: int}> $history [order state id, employee id], oldest first
     */
    private function insertOrder($currentState, array $history)
    {
        Db::getInstance()->insert('orders', [
            'id_order' => self::ORDER_ID,
            'reference' => 'PIPRES899',
            'id_shop_group' => 1,
            'id_shop' => 1,
            'id_carrier' => 1,
            'id_lang' => 1,
            'id_customer' => 1,
            'id_cart' => 1,
            'id_currency' => 1,
            'id_address_delivery' => 1,
            'id_address_invoice' => 1,
            'current_state' => (int) $currentState,
            'secure_key' => 'pipres899',
            'payment' => 'Mollie',
            'module' => 'mollie',
            'conversion_rate' => 1,
            'invoice_date' => '0000-00-00 00:00:00',
            'delivery_date' => '0000-00-00 00:00:00',
            'date_add' => date('Y-m-d H:i:s'),
            'date_upd' => date('Y-m-d H:i:s'),
        ]);

        foreach ($history as list($stateId, $employeeId)) {
            Db::getInstance()->insert('order_history', [
                'id_order' => self::ORDER_ID,
                'id_order_state' => (int) $stateId,
                'id_employee' => (int) $employeeId,
                'date_add' => date('Y-m-d H:i:s'),
            ]);
        }
    }
}
