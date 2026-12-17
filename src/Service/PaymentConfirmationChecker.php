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
use Mollie\Api\Types\PaymentStatus;
use Mollie\Factory\ModuleFactory;
use Mollie\Logger\LoggerInterface;
use Mollie\Repository\PaymentMethodRepositoryInterface;
use Mollie\Utility\ArrayUtility;
use Mollie\Utility\ExceptionUtility;
use Mollie\Utility\TransactionUtility;

if (!defined('_PS_VERSION_')) {
    exit;
}

class PaymentConfirmationChecker
{
    const FILE_NAME = 'PaymentConfirmationChecker';

    const FAILED_STATUSES = [
        PaymentStatus::STATUS_FAILED,
        PaymentStatus::STATUS_CANCELED,
        PaymentStatus::STATUS_EXPIRED,
    ];

    /** @var Mollie */
    private $module;
    /** @var PaymentMethodRepositoryInterface */
    private $paymentMethodRepository;
    /** @var LoggerInterface */
    private $logger;

    public function __construct(
        ModuleFactory $moduleFactory,
        PaymentMethodRepositoryInterface $paymentMethodRepository,
        LoggerInterface $logger
    ) {
        $this->module = $moduleFactory->getModule();
        $this->paymentMethodRepository = $paymentMethodRepository;
        $this->logger = $logger;
    }

    /**
     * The wait page gave up on this cart's payment. Only a status Mollie confirms as failed,
     * canceled or expired may be shown as a failure; anything else, including a status check
     * that fails, means the confirmation is still on its way.
     */
    public function isAwaitingConfirmation(string $transactionId, int $cartId): bool
    {
        if (!$transactionId || !$this->paymentMethodRepository->getPaymentByTransactionIdForCart($transactionId, $cartId)) {
            return false;
        }

        try {
            $status = $this->getPaymentStatus($transactionId);
        } catch (\Throwable $exception) {
            $this->logger->error(sprintf('%s - Could not read the payment status from Mollie', self::FILE_NAME), [
                'transaction_id' => $transactionId,
                'cart_id' => $cartId,
                'exceptions' => ExceptionUtility::getExceptions($exception),
            ]);

            return true;
        }

        return !in_array($status, self::FAILED_STATUSES, true);
    }

    private function getPaymentStatus(string $transactionId): string
    {
        $apiClient = $this->module->getApiClient();

        if (!TransactionUtility::isOrderTransaction($transactionId)) {
            return (string) $apiClient->payments->get($transactionId)->status;
        }

        $order = $apiClient->orders->get($transactionId, ['embed' => 'payments']);

        return (string) ArrayUtility::getLastElement($order->_embedded->payments)->status;
    }
}
