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

namespace Mollie\Repository;

use Mollie\Shared\Infrastructure\Repository\ReadOnlyRepositoryInterface;

if (!defined('_PS_VERSION_')) {
    exit;
}

interface PaymentMethodRepositoryInterface extends ReadOnlyRepositoryInterface
{
    public function deleteOldPaymentMethods(array $savedPaymentMethods, $environment, int $shopId);

    public function getPaymentMethodIdByMethodId($paymentMethodId, $environment, $shopId = null);

    public function getPaymentBy($column, $value);

    public function getPaymentByTransactionIdForCart($transactionId, $cartId);

    public function getMethodsForCheckout($environment, $shopId);

    public function getMaxPosition($environment, $shopId): int;

    public function updateTransactionId($oldTransactionId, $newTransactionId, $apiKeyRef = null);

    public function savePaymentStatus($transactionId, $status, $orderId, $paymentMethod);

    public function addOpenStatusPayment($cartId, $orderPayment, $transactionId, $orderId, $orderReference, $apiKeyRef = null);

    public function updatePaymentReason($transactionId, $reason);

    public function updateApiKeyRef(string $transactionId, string $apiKeyRef): void;

    public function updateAttemptStatus(string $transactionId, string $status, string $reason = ''): bool;

    public function getCustomerGroupsForPaymentMethod(int $paymentMethodId): array;

    public function countEnabledMethods(int $environment, int $shopId): int;

    public function hasAnySuccessfulPayment(): bool;

    public function isManualCapture(string $methodId, int $environment, ?int $shopId = null): bool;
}
