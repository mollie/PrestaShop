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

namespace Mollie\Tests\Unit\Utility;

use Mollie\Api\Types\PaymentStatus;
use Mollie\Config\Config;
use Mollie\Utility\OrderStatusUtility;
use PHPUnit\Framework\TestCase;

class OrderStatusUtilityTest extends TestCase
{
    /**
     * @dataProvider captureProvider
     */
    public function testTransformPaymentStatusToPartiallyCaptured($status, $captureMode, $amountCaptured, $expected)
    {
        $payment = new \stdClass();
        $payment->status = $status;
        $payment->captureMode = $captureMode;
        $payment->amount = (object) ['value' => '35.70', 'currency' => 'EUR'];
        $payment->amountCaptured = null === $amountCaptured ? null : (object) ['value' => $amountCaptured, 'currency' => 'EUR'];

        $this->assertSame($expected, OrderStatusUtility::transformPaymentStatusToPartiallyCaptured($payment));
    }

    public function captureProvider()
    {
        return [
            'card captured in part, rest released' => [PaymentStatus::STATUS_PAID, 'manual', '10.00', Config::PARTIALLY_CAPTURED_CODE],
            'card captured in full' => [PaymentStatus::STATUS_PAID, 'manual', '35.70', PaymentStatus::STATUS_PAID],
            'klarna captured in part, still authorized' => [PaymentStatus::STATUS_AUTHORIZED, 'manual', '10.00', Config::PARTIALLY_CAPTURED_CODE],
            'nothing captured yet' => [PaymentStatus::STATUS_AUTHORIZED, 'manual', '0.00', PaymentStatus::STATUS_AUTHORIZED],
            'automatic capture' => [PaymentStatus::STATUS_PAID, 'automatic', '35.70', PaymentStatus::STATUS_PAID],
            'method without captures' => [PaymentStatus::STATUS_PAID, null, null, PaymentStatus::STATUS_PAID],
            'expired authorization' => [PaymentStatus::STATUS_EXPIRED, 'manual', '0.00', PaymentStatus::STATUS_EXPIRED],
        ];
    }
}
