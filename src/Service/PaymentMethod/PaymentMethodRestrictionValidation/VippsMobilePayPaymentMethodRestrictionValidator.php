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

namespace Mollie\Service\PaymentMethod\PaymentMethodRestrictionValidation;

use Mollie\Adapter\LegacyContext;
use Mollie\Config\Config;
use Mollie\Subscription\Validator\SubscriptionOrderValidator;
use MolPaymentMethod;

if (!defined('_PS_VERSION_')) {
    exit;
}

/** Mollie lists Vipps and MobilePay for any currency but only accepts payments in a few of them */
class VippsMobilePayPaymentMethodRestrictionValidator implements PaymentMethodRestrictionValidatorInterface
{
    /** @var LegacyContext */
    private $context;

    /** @var SubscriptionOrderValidator */
    private $subscriptionOrderValidator;

    public function __construct(
        LegacyContext $context,
        SubscriptionOrderValidator $subscriptionOrderValidator
    ) {
        $this->context = $context;
        $this->subscriptionOrderValidator = $subscriptionOrderValidator;
    }

    /**
     * {@inheritDoc}
     */
    public function isValid(MolPaymentMethod $paymentMethod): bool
    {
        if (!in_array($this->context->getCurrencyIsoCode(), Config::VIPPS_MOBILEPAY_CURRENCIES, true)) {
            return false;
        }

        return !$this->subscriptionOrderValidator->validate($this->context->getCart());
    }

    /**
     * {@inheritDoc}
     */
    public function supports(MolPaymentMethod $paymentMethod): bool
    {
        return in_array($paymentMethod->getPaymentMethodName(), [Config::VIPPS, Config::MOBILEPAY], true);
    }
}
