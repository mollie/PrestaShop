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

namespace Mollie\Service;

use Mollie\Repository\PaymentMethodRepositoryInterface;

if (!defined('_PS_VERSION_')) {
    exit;
}

class OrderTransactionGuard
{
    /** @var PaymentMethodRepositoryInterface */
    private $paymentMethodRepository;

    public function __construct(PaymentMethodRepositoryInterface $paymentMethodRepository)
    {
        $this->paymentMethodRepository = $paymentMethodRepository;
    }

    /**
     * Same lookup as the order panel, which reads the payment by the order's cart.
     */
    public function belongsToCart(string $transactionId, int $cartId): bool
    {
        if ('' === $transactionId || $cartId <= 0) {
            return false;
        }

        $payment = $this->paymentMethodRepository->getPaymentBy('cart_id', (string) $cartId);

        return is_array($payment) && hash_equals((string) ($payment['transaction_id'] ?? ''), $transactionId);
    }
}
