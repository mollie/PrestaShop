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

namespace Mollie\Tests\Unit\Service;

use Mollie\Service\OrderPaymentAmountService;
use PHPUnit\Framework\TestCase;

class OrderPaymentAmountServiceTest extends TestCase
{
    public function testCapturedAmountReplacesTheAuthorizedAmount()
    {
        $molliePayment = $this->orderPayment('tr_partial', '35.70', 1);
        $otherPayment = $this->orderPayment('', '5.00', 1);
        $order = $this->order([$molliePayment, $otherPayment]);

        $molliePayment->expects($this->once())->method('update');
        $otherPayment->expects($this->never())->method('update');
        $order->expects($this->once())->method('update');

        (new OrderPaymentAmountService())->syncCapturedAmount($order, 'tr_partial', 10.0);

        $this->assertSame(10.0, (float) $molliePayment->amount);
        $this->assertSame(15.0, (float) $order->total_paid_real);
    }

    public function testNothingChangesWhenTheAmountAlreadyMatches()
    {
        $molliePayment = $this->orderPayment('tr_full', '35.70', 1);
        $order = $this->order([$molliePayment]);
        $order->total_paid_real = 35.70;

        $molliePayment->expects($this->never())->method('update');
        $order->expects($this->never())->method('update');

        (new OrderPaymentAmountService())->syncCapturedAmount($order, 'tr_full', 35.70);
    }

    public function testTotalPaidRealSkipsPaymentsInAnotherCurrency()
    {
        $order = $this->order([
            $this->orderPayment('tr_a', '20.00', 1),
            $this->orderPayment('tr_b', '99.00', 2),
        ]);

        (new OrderPaymentAmountService())->updateTotalPaidReal($order);

        $this->assertSame(20.0, (float) $order->total_paid_real);
    }

    private function order(array $payments)
    {
        $order = $this->getMockBuilder(\Order::class)
            ->disableOriginalConstructor()
            ->setMethods(['getOrderPaymentCollection', 'update'])
            ->getMock();
        $order->id = 6;
        $order->id_currency = 1;
        $order->total_paid_real = 35.70;
        $order->method('getOrderPaymentCollection')->willReturn($payments);

        return $order;
    }

    private function orderPayment($transactionId, $amount, $currencyId)
    {
        $payment = $this->getMockBuilder(\OrderPayment::class)
            ->disableOriginalConstructor()
            ->setMethods(['update'])
            ->getMock();
        $payment->transaction_id = $transactionId;
        $payment->amount = $amount;
        $payment->id_currency = $currencyId;

        return $payment;
    }
}
