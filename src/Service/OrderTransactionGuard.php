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
     * Any payment row of the order's cart counts, since a cart can hold several
     * attempts and the order panel shows one of them.
     */
    public function belongsToCart(string $transactionId, int $cartId): bool
    {
        if ('' === $transactionId || $cartId <= 0) {
            return false;
        }

        return false !== $this->paymentMethodRepository->getPaymentByTransactionIdForCart($transactionId, $cartId);
    }
}
