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

use Mollie\Repository\PaymentMethodRepositoryInterface;
use Mollie\Service\OrderTransactionGuard;
use PHPUnit\Framework\TestCase;

class OrderTransactionGuardTest extends TestCase
{
    public function testTransactionOfTheCartIsAccepted(): void
    {
        self::assertTrue($this->guardForOrderPayment(['transaction_id' => 'tr_own'])->belongsToCart('tr_own', 5));
    }

    public function testTransactionOfAnotherCartIsRejected(): void
    {
        self::assertFalse($this->guardForOrderPayment(['transaction_id' => 'tr_own'])->belongsToCart('tr_other_shop', 5));
    }

    public function testCartWithoutPaidPaymentIsRejected(): void
    {
        self::assertFalse($this->guardForOrderPayment(false)->belongsToCart('tr_own', 5));
    }

    public function testMissingCartOrTransactionIsRejected(): void
    {
        $guard = $this->guardForOrderPayment(['transaction_id' => '']);

        self::assertFalse($guard->belongsToCart('tr_own', 0));
        self::assertFalse($guard->belongsToCart('', 5));
    }

    private function guardForOrderPayment($payment): OrderTransactionGuard
    {
        $repository = $this->createMock(PaymentMethodRepositoryInterface::class);
        $repository->method('getPaymentBy')->willReturn($payment);

        return new OrderTransactionGuard($repository);
    }
}
