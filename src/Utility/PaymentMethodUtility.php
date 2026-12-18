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

namespace Mollie\Utility;

use Mollie\Config\Config;

if (!defined('_PS_VERSION_')) {
    exit;
}

class PaymentMethodUtility
{
    public static function getPaymentMethodName($method)
    {
        return array_key_exists($method, Config::$methods) ? Config::$methods[$method] : $method;
    }

    /**
     * @param string[] $shopIsoCodes
     * @param string[] $moduleIsoCodes
     *
     * @return string[]
     */
    public static function getVippsMobilePayCurrencies(array $shopIsoCodes, array $moduleIsoCodes): array
    {
        return array_values(array_intersect($shopIsoCodes, $moduleIsoCodes, Config::VIPPS_MOBILEPAY_CURRENCIES));
    }
}
