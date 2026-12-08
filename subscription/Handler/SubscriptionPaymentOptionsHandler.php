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

declare(strict_types=1);

namespace Mollie\Subscription\Handler;

use Cart;
use Mollie\Subscription\Config\Config;
use Mollie\Subscription\Validator\SubscriptionOrderValidator;

if (!defined('_PS_VERSION_')) {
    exit;
}

class SubscriptionPaymentOptionsHandler
{
    private const FREE_ORDER_MODULE_NAME = 'free_order';

    /** @var SubscriptionOrderValidator */
    private $subscriptionOrderValidator;

    public function __construct(SubscriptionOrderValidator $subscriptionOrderValidator)
    {
        $this->subscriptionOrderValidator = $subscriptionOrderValidator;
    }

    /**
     * Only a first payment made through Mollie creates the mandate that renews a subscription.
     * A free cart only gets PrestaShop's free order option, which is kept so checkout can finish.
     *
     * @param array<string, array> $paymentOptions payment options grouped by module name
     *
     * @return array<string, array>
     */
    public function handle(array $paymentOptions, Cart $cart): array
    {
        $allowedOptions = array_intersect_key($paymentOptions, [
            Config::MOLLIE_MODULE_NAME => true,
            self::FREE_ORDER_MODULE_NAME => true,
        ]);

        if (count($allowedOptions) === count($paymentOptions)) {
            return $paymentOptions;
        }

        if (!$this->subscriptionOrderValidator->validate($cart)) {
            return $paymentOptions;
        }

        return $allowedOptions;
    }
}
