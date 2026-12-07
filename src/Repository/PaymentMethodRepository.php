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

use Context;
use Db;
use DbQuery;
use Exception;
use Mollie\Api\Types\PaymentStatus;
use Mollie\Shared\Infrastructure\Repository\AbstractRepository;
use MolPaymentMethod;
use mysqli_result;
use PDOStatement;
use PrestaShopDatabaseException;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * @deprecated - outside code must always use interface. Use PaymentMethodRepositoryInterface instead.
 * In Containers use PaymentMethodRepositoryInterface::class
 */
class PaymentMethodRepository extends AbstractRepository implements PaymentMethodRepositoryInterface
{
    public function __construct()
    {
        parent::__construct(MolPaymentMethod::class);
    }

    /**
     * @param int $environment
     *
     * @return bool
     */
    public function deleteOldPaymentMethods(array $savedPaymentMethods, $environment, int $shopId)
    {
        $escapedMethods = array_map(static function ($str) { return pSQL($str); }, $savedPaymentMethods);

        return Db::getInstance()->delete(
            'mol_payment_method',
            'id_method NOT IN ("' . implode('", "', $escapedMethods) . '")
            AND `live_environment` = ' . (int) $environment . ' AND `id_shop` = ' . (int) $shopId
        );
    }

    /**
     * @param string $paymentMethodId
     * @param int $environment
     *
     * @return false|string|null
     */
    public function getPaymentMethodIdByMethodId($paymentMethodId, $environment, $shopId = null)
    {
        if (!$shopId) {
            $shopId = Context::getContext()->shop->id;
        }

        $sql = 'SELECT id_payment_method FROM `' . _DB_PREFIX_ . 'mol_payment_method`
        WHERE id_method = "' . pSQL($paymentMethodId) . '" AND live_environment = "' . (int) $environment . '"
        AND id_shop = ' . (int) $shopId;

        return Db::getInstance()->getValue($sql);
    }

    public function isManualCapture(string $methodId, int $environment, ?int $shopId = null): bool
    {
        if (!$shopId) {
            $shopId = Context::getContext()->shop->id;
        }

        $sql = 'SELECT is_manual_capture FROM `' . _DB_PREFIX_ . 'mol_payment_method`
        WHERE id_method = "' . pSQL($methodId) . '" AND live_environment = "' . (int) $environment . '"
        AND id_shop = ' . (int) $shopId;

        return (bool) Db::getInstance()->getValue($sql);
    }

    /**
     * @todo create const for table keys
     *
     * @param string $column
     * @param string|int $value
     *
     * @return array|bool|object|null
     *
     * @throws PrestaShopDatabaseException
     */
    public function getPaymentBy($column, $value)
    {
        try {
            $paidPayment = Db::getInstance()->getRow(
                sprintf(
                    'SELECT * FROM `%s` WHERE `%s` = \'%s\' AND `bank_status` IN(\'%s\', \'%s\')',
                    _DB_PREFIX_ . 'mollie_payments',
                    bqSQL($column),
                    pSQL($value),
                    PaymentStatus::STATUS_PAID,
                    PaymentStatus::STATUS_AUTHORIZED
                )
            );
        } catch (PrestaShopDatabaseException $e) {
            throw $e;
        }

        if ($paidPayment) {
            return $paidPayment;
        }

        try {
            $nonPaidPayment = Db::getInstance()->getRow(
                sprintf(
                    'SELECT * FROM `%s` WHERE `%s` = \'%s\' ORDER BY `created_at` DESC',
                    _DB_PREFIX_ . 'mollie_payments',
                    bqSQL($column),
                    pSQL($value)
                )
            );
        } catch (PrestaShopDatabaseException $e) {
            throw $e;
        }

        return $nonPaidPayment;
    }

    /**
     * Resolve a stored payment by its transaction reference, but only when that payment
     * belongs to the given cart. The return page uses this so a reference from another
     * cart cannot be attached to a cart the shopper happens to own.
     *
     * @param string $transactionId
     * @param int $cartId
     *
     * @return array|false
     *
     * @throws PrestaShopDatabaseException
     */
    public function getPaymentByTransactionIdForCart($transactionId, $cartId)
    {
        $payment = Db::getInstance()->getRow(
            sprintf(
                'SELECT * FROM `%s` WHERE `transaction_id` = \'%s\' AND `cart_id` = %d',
                _DB_PREFIX_ . 'mollie_payments',
                pSQL($transactionId),
                (int) $cartId
            )
        );

        if (!$payment) {
            return false;
        }

        return $payment;
    }

    /**
     * @return array|false|mysqli_result|PDOStatement|resource|null
     *
     * @throws PrestaShopDatabaseException
     */
    public function getMethodsForCheckout($environment, $shopId)
    {
        $sql = new DbQuery();
        $sql->select('*');
        $sql->from('mol_payment_method');
        $sql->where('live_environment = ' . (int) $environment);
        $sql->where('id_shop = ' . (int) $shopId);

        return Db::getInstance()->executeS($sql);
    }

    public function getMaxPosition($environment, $shopId): int
    {
        $sql = new DbQuery();
        $sql->select('MAX(position)');
        $sql->from('mol_payment_method');
        $sql->where('live_environment = ' . (int) $environment);
        $sql->where('id_shop = ' . (int) $shopId);

        return (int) Db::getInstance()->getValue($sql, false);
    }

    /**
     * @param string $oldTransactionId
     * @param string $newTransactionId
     *
     * @return bool
     */
    public function updateTransactionId($oldTransactionId, $newTransactionId, $apiKeyRef = null)
    {
        $data = ['transaction_id' => pSQL($newTransactionId)];

        if ($apiKeyRef) {
            $data['api_key_ref'] = pSQL($apiKeyRef);
        }

        return Db::getInstance()->update(
            'mollie_payments',
            $data,
            '`transaction_id` = \'' . pSQL($oldTransactionId) . '\''
        );
    }

    public function savePaymentStatus($transactionId, $status, $orderId, $paymentMethod)
    {
        try {
            return Db::getInstance()->update(
                'mollie_payments',
                [
                    'updated_at' => ['type' => 'sql', 'value' => 'NOW()'],
                    'bank_status' => pSQL($status),
                    'order_id' => (int) $orderId,
                    'method' => pSQL($paymentMethod),
                ],
                '`transaction_id` = \'' . pSQL($transactionId) . '\''
            );
        } catch (Exception $e) {
            throw $e;
        }
    }

    public function updateApiKeyRef(string $transactionId, string $apiKeyRef): void
    {
        Db::getInstance()->update(
            'mollie_payments',
            ['api_key_ref' => pSQL($apiKeyRef)],
            '`transaction_id` = \'' . pSQL($transactionId) . '\' AND `api_key_ref` IS NULL'
        );
    }

    public function addOpenStatusPayment($cartId, $orderPayment, $transactionId, $orderId, $orderReference, $apiKeyRef = null)
    {
        $data = [
            'cart_id' => (int) $cartId,
            'method' => pSQL($orderPayment),
            'transaction_id' => pSQL($transactionId),
            'bank_status' => PaymentStatus::STATUS_OPEN,
            'order_id' => (int) $orderId,
            'order_reference' => pSQL($orderReference),
            'created_at' => ['type' => 'sql', 'value' => 'NOW()'],
        ];

        if ($apiKeyRef) {
            $data['api_key_ref'] = pSQL($apiKeyRef);
        }

        return Db::getInstance()->insert('mollie_payments', $data);
    }

    /**
     * Records the terminal status of a payment attempt that never produced a PrestaShop
     * order. Deliberately does not write order_id: OrderGridQueryModifier joins on
     * mol.order_id > 0, so zeroing it would drop the transaction id from the order grid.
     *
     * The reason is left untouched when empty so an existing reason is never blanked,
     * and a paid or authorized row is never downgraded by an out of order webhook.
     *
     * Returns whether the row was actually changed. Db::update() only reports that the
     * statement ran, so the affected row count is the only signal that distinguishes a
     * write from a guarded or unknown transaction id.
     */
    public function updateAttemptStatus(string $transactionId, string $status, string $reason = ''): bool
    {
        $data = [
            'updated_at' => ['type' => 'sql', 'value' => 'NOW()'],
            'bank_status' => pSQL($status),
        ];

        if ('' !== $reason) {
            $data['reason'] = pSQL($reason);
        }

        $updated = Db::getInstance()->update(
            'mollie_payments',
            $data,
            sprintf(
                '`transaction_id` = \'%s\' AND `bank_status` NOT IN (\'%s\', \'%s\')',
                pSQL($transactionId),
                PaymentStatus::STATUS_PAID,
                PaymentStatus::STATUS_AUTHORIZED
            )
        );

        if (!$updated) {
            return false;
        }

        return Db::getInstance()->Affected_Rows() > 0;
    }

    public function updatePaymentReason($transactionId, $reason)
    {
        try {
            return Db::getInstance()->update(
                'mollie_payments',
                [
                    'updated_at' => ['type' => 'sql', 'value' => 'NOW()'],
                    'reason' => pSQL($reason),
                ],
                '`transaction_id` = \'' . pSQL($transactionId) . '\''
            );
        } catch (Exception $e) {
            throw $e;
        }
    }

    /**
     * Get customer groups that are restricted to specific payment method
     *
     * @param int $paymentMethodId
     *
     * @return array
     */
    public function getCustomerGroupsForPaymentMethod(int $paymentMethodId): array
    {
        $sql = new DbQuery();
        $sql->select('id_customer_group')
            ->from('mol_excluded_customer_groups')
            ->where('id_payment_method = ' . (int) $paymentMethodId);

        $results = \Db::getInstance()->executeS($sql);

        if (!$results) {
            return [];
        }

        return array_column($results, 'id_customer_group');
    }

    public function countEnabledMethods(int $environment, int $shopId): int
    {
        $result = Db::getInstance()->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'mol_payment_method`
            WHERE `live_environment` = ' . (int) $environment . '
            AND `id_shop` = ' . (int) $shopId . '
            AND `enabled` = 1'
        );

        return (int) $result;
    }

    public function hasAnySuccessfulPayment(): bool
    {
        $result = Db::getInstance()->getValue(
            'SELECT 1 FROM `' . _DB_PREFIX_ . 'mollie_payments`
            WHERE `bank_status` IN (\'paid\', \'authorized\')'
        );

        return (bool) $result;
    }
}
