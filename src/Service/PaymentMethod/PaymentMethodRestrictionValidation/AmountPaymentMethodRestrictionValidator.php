<?php
/**
 * Copyright (c) 2012-2020, Mollie B.V.
 * All rights reserved.
 *
 * Redistribution and use in source and binary forms, with or without
 * modification, are permitted provided that the following conditions are met:
 *
 * - Redistributions of source code must retain the above copyright notice,
 *    this list of conditions and the following disclaimer.
 * - Redistributions in binary form must reproduce the above copyright
 *    notice, this list of conditions and the following disclaimer in the
 *    documentation and/or other materials provided with the distribution.
 *
 * THIS SOFTWARE IS PROVIDED BY THE AUTHOR AND CONTRIBUTORS ``AS IS'' AND ANY
 * EXPRESS OR IMPLIED WARRANTIES, INCLUDING, BUT NOT LIMITED TO, THE IMPLIED
 * WARRANTIES OF MERCHANTABILITY AND FITNESS FOR A PARTICULAR PURPOSE ARE
 * DISCLAIMED. IN NO EVENT SHALL THE AUTHOR OR CONTRIBUTORS BE LIABLE FOR ANY
 * DIRECT, INDIRECT, INCIDENTAL, SPECIAL, EXEMPLARY, OR CONSEQUENTIAL DAMAGES
 * (INCLUDING, BUT NOT LIMITED TO, PROCUREMENT OF SUBSTITUTE GOODS OR
 * SERVICES; LOSS OF USE, DATA, OR PROFITS; OR BUSINESS INTERRUPTION) HOWEVER
 * CAUSED AND ON ANY THEORY OF LIABILITY, WHETHER IN CONTRACT, STRICT
 * LIABILITY, OR TORT (INCLUDING NEGLIGENCE OR OTHERWISE) ARISING IN ANY WAY
 * OUT OF THE USE OF THIS SOFTWARE, EVEN IF ADVISED OF THE POSSIBILITY OF SUCH
 * DAMAGE.
 *
 * @author     Mollie B.V. <info@mollie.nl>
 * @copyright  Mollie B.V.
 * @license    Berkeley Software Distribution License (BSD-License 2) http://www.opensource.org/licenses/bsd-license.php
 *
 * @category   Mollie
 *
 * @see       https://www.mollie.nl
 * @codingStandardsIgnoreStart
 */

namespace Mollie\Service\PaymentMethod\PaymentMethodRestrictionValidation;

use Mollie\Adapter\LegacyContext;
use Mollie\Provider\PaymentFeeProviderInterface;
use Mollie\Utility\NumberUtility;
use MolPaymentMethod;
use PrestaShop\Decimal\Number;

if (!defined('_PS_VERSION_')) {
    exit;
}

/** Validator to check if cart total is valid for amount restrictions */
class AmountPaymentMethodRestrictionValidator implements PaymentMethodRestrictionValidatorInterface
{
    /** @var LegacyContext */
    private $context;

    /** @var PaymentFeeProviderInterface */
    private $paymentFeeProvider;

    public function __construct(
        LegacyContext $context,
        PaymentFeeProviderInterface $paymentFeeProvider
    ) {
        $this->context = $context;
        $this->paymentFeeProvider = $paymentFeeProvider;
    }

    /**
     * {@inheritDoc}
     */
    public function isValid(MolPaymentMethod $paymentMethod): bool
    {
        $orderTotal = $this->context->getCart()->getOrderTotal();

        $orderTotalAmount = (new Number((string) $this->context->getCurrency()->getConversionRate()))->times(new Number((string) $orderTotal));

        // Use user-configured values if set, otherwise Mollie API handles the filtering
        $minAllowedAmount = new Number((string) $paymentMethod->min_amount);
        $maxAllowedAmount = new Number((string) $paymentMethod->max_amount);

        // Check minimum amount (if set by user)
        if ($paymentMethod->min_amount > 0 && $minAllowedAmount->isGreaterThan($orderTotalAmount)) {
            return false;
        }

        // Check maximum amount (if set by user)
        if ($paymentMethod->max_amount > 0 && $maxAllowedAmount->isLowerThan($orderTotalAmount)) {
            return false;
        }

        // A negative fee (a discount) as large as the cart leaves nothing to pay, and Mollie refuses the payment
        $paymentFee = $this->paymentFeeProvider->getPaymentFee($paymentMethod, (float) $orderTotal);

        if ($paymentFee->isActive() && NumberUtility::isLowerOrEqualThan(NumberUtility::plus((float) $orderTotal, $paymentFee->getPaymentFeeTaxIncl()), 0)) {
            return false;
        }

        return true;
    }

    /**
     * {@inheritDoc}
     */
    public function supports(MolPaymentMethod $paymentMethod): bool
    {
        return true;
    }
}
