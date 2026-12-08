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

use Mollie;
use Mollie\Api\Resources\Capture;
use Mollie\Api\Resources\Payment;
use Mollie\Config\Config;
use Mollie\Utility\NumberUtility;
use Mollie\Utility\TextFormatUtility;
use Mollie\Utility\TransactionUtility;

if (!defined('_PS_VERSION_')) {
    exit;
}

class CaptureService
{
    const FILE_NAME = 'CaptureService';
    private const CAPTURE_STATUS_FAILED = 'failed';

    /** @var Mollie */
    private $module;

    /** @var OrderStatusService */
    private $orderStatusService;

    /** @var OrderPaymentAmountService */
    private $orderPaymentAmountService;

    public function __construct(
        Mollie $module,
        OrderStatusService $orderStatusService,
        OrderPaymentAmountService $orderPaymentAmountService
    ) {
        $this->module = $module;
        $this->orderStatusService = $orderStatusService;
        $this->orderPaymentAmountService = $orderPaymentAmountService;
    }

    /**
     * Capture a payment by transaction ID (Payments API)
     *
     * @param string $transactionId
     * @param float|null $amount
     *
     * @return array
     */
    public function handleCapture($transactionId, $amount = null, $orderId = null)
    {
        try {
            if (TransactionUtility::isOrderTransaction($transactionId)) {
                $this->captureOrderTransaction($transactionId);

                if ($orderId) {
                    $this->updateOrderStatusToPaid((int) $orderId);
                }

                return $this->createSuccessResponse();
            }

            $payment = $this->getPayment($transactionId);
            $capture = $this->performCapture($transactionId, $payment, $amount);

            if ($orderId) {
                $this->updateOrderStatusAfterCapture((int) $orderId, $payment, $capture);
            }

            return $this->createSuccessResponse();
        } catch (\Throwable $e) {
            return $this->createErrorResponse($e);
        }
    }

    /**
     * Capture an Orders API transaction by shipping all lines
     *
     * @param string $transactionId
     */
    private function captureOrderTransaction(string $transactionId): void
    {
        $apiOrder = $this->module->getApiClient()->orders->get($transactionId);

        $shippableItems = 0;
        foreach ($apiOrder->lines as $line) {
            $shippableItems += $line->shippableQuantity;
        }

        if ($shippableItems === 0) {
            return;
        }

        $apiOrder->shipAll();
    }

    /**
     * Get payment from Mollie API
     *
     * @param string $transactionId
     *
     * @return Payment
     */
    private function getPayment(string $transactionId): Payment
    {
        return $this->module->getApiClient()->payments->get($transactionId);
    }

    /**
     * Perform the actual capture operation
     *
     * @param string $transactionId
     * @param Payment $payment
     * @param float|null $amount
     */
    private function performCapture(string $transactionId, Payment $payment, ?float $amount): Capture
    {
        if ($amount) {
            return $this->capturePartialAmount($transactionId, $payment, $amount);
        }

        return $this->captureFullAmount($transactionId);
    }

    /**
     * Capture a partial amount
     *
     * @param string $transactionId
     * @param Payment $payment
     * @param float $amount
     */
    private function capturePartialAmount(string $transactionId, Payment $payment, float $amount): Capture
    {
        $captureData = [
            'amount' => [
                'currency' => $payment->amount->currency,
                'value' => TextFormatUtility::formatNumber($amount, 2, '.', ''),
            ],
        ];

        return $this->module->getApiClient()->paymentCaptures->createForId($transactionId, $captureData);
    }

    /**
     * Capture the full amount
     *
     * @param string $transactionId
     */
    private function captureFullAmount(string $transactionId): Capture
    {
        return $this->module->getApiClient()->paymentCaptures->createForId($transactionId);
    }

    /**
     * Create success response
     *
     * @return array
     */
    private function createSuccessResponse(): array
    {
        return [
            'success' => true,
            'message' => '',
            'detailed' => '',
        ];
    }

    /**
     * Create error response
     *
     * @param \Throwable $exception
     *
     * @return array
     */
    private function createErrorResponse(\Throwable $exception): array
    {
        $message = $this->module->l('The payment could not be captured!', self::FILE_NAME);

        if (strpos($exception->getMessage(), 'expired') !== false
            || strpos($exception->getMessage(), 'not authorized') !== false
        ) {
            $message = $this->module->l(
                'Payment authorization has expired. This payment can no longer be captured.',
                self::FILE_NAME
            );
        }

        return [
            'success' => false,
            'message' => $message,
            'detailed' => $exception->getMessage(),
        ];
    }

    private function updateOrderStatusAfterCapture(int $orderId, Payment $payment, Capture $capture): void
    {
        $capturedTotal = $this->getCapturedTotal($orderId, $payment, $capture);

        $this->syncCapturedAmount($orderId, $payment->id, $capturedTotal);

        if (!NumberUtility::isLowerThan($capturedTotal, (float) $payment->amount->value)) {
            $this->updateOrderStatusToPaid($orderId);

            return;
        }

        try {
            $this->orderStatusService->setOrderStatus($orderId, Config::PARTIALLY_CAPTURED_CODE);
        } catch (\Throwable $e) {
            $this->logAfterCaptureError('Failed to set the partially captured status', $orderId, $e);
        }
    }

    /**
     * amountCaptured counts settled captures only, so a capture that is still pending (Klarna allows several)
     * is taken from the capture list. The list is only a cross-check: it may not show this capture yet.
     */
    private function getCapturedTotal(int $orderId, Payment $payment, Capture $capture): float
    {
        $capturedBefore = isset($payment->amountCaptured->value) ? (float) $payment->amountCaptured->value : 0.0;
        $capturedTotal = NumberUtility::plus($capturedBefore, (float) $capture->amount->value);

        try {
            $listedTotal = 0.0;
            foreach ($this->module->getApiClient()->paymentCaptures->listForId($payment->id) as $listedCapture) {
                if (self::CAPTURE_STATUS_FAILED === $listedCapture->status) {
                    continue;
                }
                $listedTotal = NumberUtility::plus($listedTotal, (float) $listedCapture->amount->value);
            }
        } catch (\Throwable $e) {
            $this->logAfterCaptureError('Failed to list the captures', $orderId, $e);

            return $capturedTotal;
        }

        return max($capturedTotal, $listedTotal);
    }

    /**
     * Set before the order state changes, so PrestaShop does not add the uncaptured rest as a payment.
     */
    private function syncCapturedAmount(int $orderId, string $transactionId, float $capturedTotal): void
    {
        try {
            $order = new \Order($orderId);

            if (\Validate::isLoadedObject($order)) {
                $this->orderPaymentAmountService->syncCapturedAmount($order, $transactionId, $capturedTotal);
            }
        } catch (\Throwable $e) {
            $this->logAfterCaptureError('Failed to update the captured amount', $orderId, $e);
        }
    }

    private function logAfterCaptureError(string $message, int $orderId, \Throwable $e): void
    {
        /** @var \Mollie\Logger\LoggerInterface $logger */
        $logger = $this->module->getService(\Mollie\Logger\LoggerInterface::class);
        $logger->error(sprintf('%s - %s for order %d: %s', self::FILE_NAME, $message, $orderId, $e->getMessage()));
    }

    private function updateOrderStatusToPaid(int $orderId): void
    {
        try {
            $paidStatusId = (int) \Configuration::get(Mollie\Config\Config::MOLLIE_STATUS_PAID);

            if (!$paidStatusId) {
                return;
            }

            $order = new \Order($orderId);

            if (!\Validate::isLoadedObject($order)) {
                return;
            }

            if ((int) $order->current_state === $paidStatusId) {
                return;
            }

            $history = new \OrderHistory();
            $history->id_order = $orderId;
            $history->changeIdOrderState($paidStatusId, $orderId, true);
            $history->add();
        } catch (\Throwable $e) {
            /** @var \Mollie\Logger\LoggerInterface $logger */
            $logger = $this->module->getService(\Mollie\Logger\LoggerInterface::class);
            $logger->error(sprintf('%s - Failed to update order status to paid for order %d: %s', self::FILE_NAME, $orderId, $e->getMessage()));
        }
    }

    /**
     * Check if a payment is captured. Only applicable for payments API.
     *
     * @param string $transactionId
     *
     * @return bool
     */
    public function isCaptured(string $transactionId): bool
    {
        if (TransactionUtility::isOrderTransaction($transactionId)) {
            return $this->isOrderTransactionCaptured($transactionId);
        }

        /** @var Payment $payment */
        $payment = $this->module->getApiClient()->payments->get($transactionId);

        $captures = $payment->captures();

        $capturedAmount = 0;

        foreach ($captures as $capture) {
            $capturedAmount += $capture->amount->value;
        }

        return $capturedAmount >= $payment->amount->value || $payment->status == 'paid';
    }

    private function isOrderTransactionCaptured(string $transactionId): bool
    {
        $apiOrder = $this->module->getApiClient()->orders->get($transactionId);

        $shippableItems = 0;
        foreach ($apiOrder->lines as $line) {
            $shippableItems += $line->shippableQuantity;
        }

        return $shippableItems === 0;
    }

    public function getCapturableAmount(string $transactionId): float
    {
        if (TransactionUtility::isOrderTransaction($transactionId)) {
            return 0.0;
        }

        /** @var Payment $payment */
        $payment = $this->module->getApiClient()->payments->get($transactionId);

        if ($payment->status === 'paid') {
            return 0.0;
        }

        $amount = (float) $payment->amount->value;
        $capturedAmount = isset($payment->amountCaptured->value)
            ? (float) $payment->amountCaptured->value
            : 0.0;

        $capturable = $amount - $capturedAmount;

        return $capturable > 0.0 ? $capturable : 0.0;
    }

    /**
     * Return the list of captured amounts for a Payments-API transaction.
     * Used to match captures back to order lines so per-line Capture buttons
     * can be disabled once their matching amount has already been captured.
     *
     * @return float[]
     */
    public function getCapturedAmounts(string $transactionId): array
    {
        if (TransactionUtility::isOrderTransaction($transactionId)) {
            return [];
        }

        /** @var Payment $payment */
        $payment = $this->module->getApiClient()->payments->get($transactionId);

        $amounts = [];
        foreach ($payment->captures() as $capture) {
            $amounts[] = (float) $capture->amount->value;
        }

        return $amounts;
    }
}
