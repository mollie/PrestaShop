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

use Mollie\Utility\NumberUtility;
use Order;
use OrderPayment;

if (!defined('_PS_VERSION_')) {
    exit;
}

class OrderPaymentAmountService
{
    /**
     * The order payment is created with the authorized amount. It is set to what was captured before any
     * order state change, so PrestaShop does not add the difference as a payment when the order turns paid.
     */
    public function syncCapturedAmount(Order $order, string $transactionId, float $capturedAmount): void
    {
        $changed = false;

        /** @var OrderPayment $orderPayment */
        foreach ($order->getOrderPaymentCollection() as $orderPayment) {
            if ($orderPayment->transaction_id !== $transactionId || NumberUtility::isEqual((float) $orderPayment->amount, $capturedAmount)) {
                continue;
            }

            $orderPayment->amount = $capturedAmount;
            $orderPayment->update();
            $changed = true;
        }

        if ($changed) {
            $this->updateTotalPaidReal($order);
        }
    }

    public function updateTotalPaidReal(Order $order): void
    {
        $totalPaidReal = 0.0;
        /** @var OrderPayment $orderPayment */
        foreach ($order->getOrderPaymentCollection() as $orderPayment) {
            if ((int) $orderPayment->id_currency !== (int) $order->id_currency) {
                continue;
            }
            $totalPaidReal += (float) $orderPayment->amount;
        }

        if ((float) $order->total_paid_real === $totalPaidReal) {
            return;
        }

        $order->total_paid_real = $totalPaidReal;
        $order->update();
    }
}
