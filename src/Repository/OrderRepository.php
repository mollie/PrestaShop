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

use Configuration;
use Db;
use Mollie\Shared\Infrastructure\Repository\AbstractRepository;
use Order;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class OrderRepository extends AbstractRepository implements OrderRepositoryInterface
{
    public function __construct()
    {
        parent::__construct(Order::class);
    }

    /**
     * @param int $id_cart
     *
     * @return \ObjectModel|null
     *
     * @throws \PrestaShopException
     */
    public function findOneByCartId($id_cart)
    {
        return $this->findOneBy(['id_cart' => (int) $id_cart]);
    }

    /**
     * @param int $id_cart
     *
     * @return \PrestaShopCollection
     *
     * @throws \PrestaShopException
     */
    public function findAllByCartId($id_cart)
    {
        return $this->findAllBy(['id_cart' => (int) $id_cart]);
    }

    public function getOrderIdByCartId(int $cartId): int
    {
        $sql = 'SELECT `id_order`
            FROM `' . _DB_PREFIX_ . 'orders`
            WHERE `id_cart` = ' . (int) $cartId;

        $result = Db::getInstance()->getValue($sql, false);

        return !empty($result) ? (int) $result : 0;
    }

    public function isCancelledByEmployee(int $orderId): bool
    {
        $canceledStateId = (int) Configuration::get('PS_OS_CANCELED');

        $sql = 'SELECT oh.`id_order_state`, oh.`id_employee`
            FROM `' . _DB_PREFIX_ . 'orders` o
            INNER JOIN `' . _DB_PREFIX_ . 'order_history` oh ON oh.`id_order` = o.`id_order`
            WHERE o.`id_order` = ' . (int) $orderId . '
                AND o.`current_state` = ' . $canceledStateId . '
            ORDER BY oh.`date_add` DESC, oh.`id_order_history` DESC';

        $latest = Db::getInstance()->getRow($sql, false);

        return !empty($latest)
            && (int) $latest['id_order_state'] === $canceledStateId
            && (int) $latest['id_employee'] > 0;
    }
}
