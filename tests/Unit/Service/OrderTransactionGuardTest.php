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
    const CART_ID = 5;

    public function testAnyPaymentOfTheCartIsAccepted(): void
    {
        self::assertTrue($this->guardForCartPayments(['tr_failed', 'tr_paid'])->belongsToCart('tr_paid', self::CART_ID));
    }

    public function testTransactionOfAnotherCartIsRejected(): void
    {
        self::assertFalse($this->guardForCartPayments(['tr_paid'])->belongsToCart('tr_other_shop', self::CART_ID));
    }

    public function testMissingCartOrTransactionIsRejected(): void
    {
        $guard = $this->guardForCartPayments(['tr_paid']);

        self::assertFalse($guard->belongsToCart('tr_paid', 0));
        self::assertFalse($guard->belongsToCart('', self::CART_ID));
    }

    /**
     * @param string[] $transactionIds
     */
    private function guardForCartPayments(array $transactionIds): OrderTransactionGuard
    {
        $repository = $this->createMock(PaymentMethodRepositoryInterface::class);
        $repository->method('getPaymentByTransactionIdForCart')->willReturnCallback(
            function ($transactionId, $cartId) use ($transactionIds) {
                if (self::CART_ID !== (int) $cartId || !in_array($transactionId, $transactionIds, true)) {
                    return false;
                }

                return ['transaction_id' => $transactionId, 'cart_id' => $cartId];
            }
        );

        return new OrderTransactionGuard($repository);
    }
}
