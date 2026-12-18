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

namespace Mollie\Subscription\Exception;

if (!defined('_PS_VERSION_')) {
    exit;
}

class CouldNotProvideSubscriptionRenewalSummary extends MollieSubscriptionException
{
    public static function failedToProvideRenewalSummary(\Throwable $exception, int $cartId): self
    {
        return new self(
            sprintf('Failed to provide the subscription renewal summary. Cart ID: (%s)', $cartId),
            ExceptionCode::CART_FAILED_TO_PROVIDE_RENEWAL_SUMMARY,
            $exception
        );
    }

    public static function subscriptionCarrierCannotDeliver(\Throwable $exception, int $cartId): self
    {
        return new self(
            sprintf('Subscription carrier cannot deliver to the cart delivery address. Cart ID: (%s)', $cartId),
            ExceptionCode::CART_SUBSCRIPTION_CARRIER_CANNOT_DELIVER,
            $exception
        );
    }
}
