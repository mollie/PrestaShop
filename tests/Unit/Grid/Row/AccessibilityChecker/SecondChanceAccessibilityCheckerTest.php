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

namespace Mollie\Tests\Unit\Grid\Row\AccessibilityChecker;

use Mollie\Api\Types\PaymentStatus;
use Mollie\Grid\Row\AccessibilityChecker\SecondChanceAccessibilityChecker;
use Mollie\Repository\OrderRepositoryInterface;
use Mollie\Repository\PaymentMethodRepositoryInterface;
use Mollie\Tests\Unit\BaseTestCase;

class SecondChanceAccessibilityCheckerTest extends BaseTestCase
{
    public function testItHidesTheIconWhenStaffCancelledTheOrder()
    {
        $orderRepository = $this->mock(OrderRepositoryInterface::class);
        $orderRepository->method('isCancelledByEmployee')->with(12)->willReturn(true);

        $paymentMethodRepository = $this->mock(PaymentMethodRepositoryInterface::class);
        $paymentMethodRepository->method('getPaymentBy')->willReturn(['bank_status' => PaymentStatus::STATUS_OPEN]);

        $checker = new SecondChanceAccessibilityChecker($paymentMethodRepository, $orderRepository);

        $this->assertFalse($checker->isGranted(['id_order' => '12', 'transaction_id' => 'tr_test']));
    }

    public function testItKeepsTheIconWhenTheOrderWasNotCancelledByStaff()
    {
        $orderRepository = $this->mock(OrderRepositoryInterface::class);
        $orderRepository->method('isCancelledByEmployee')->willReturn(false);

        $paymentMethodRepository = $this->mock(PaymentMethodRepositoryInterface::class);
        $paymentMethodRepository->method('getPaymentBy')->willReturn(['bank_status' => PaymentStatus::STATUS_EXPIRED]);

        $checker = new SecondChanceAccessibilityChecker($paymentMethodRepository, $orderRepository);

        $this->assertTrue($checker->isGranted(['id_order' => '12', 'transaction_id' => 'tr_test']));
    }

    public function testItSkipsTheOrderLookupForPaidOrders()
    {
        $orderRepository = $this->mock(OrderRepositoryInterface::class);
        $orderRepository->expects($this->never())->method('isCancelledByEmployee');

        $paymentMethodRepository = $this->mock(PaymentMethodRepositoryInterface::class);
        $paymentMethodRepository->method('getPaymentBy')->willReturn(['bank_status' => PaymentStatus::STATUS_PAID]);

        $checker = new SecondChanceAccessibilityChecker($paymentMethodRepository, $orderRepository);

        $this->assertFalse($checker->isGranted(['id_order' => '12', 'transaction_id' => 'tr_test']));
    }
}
