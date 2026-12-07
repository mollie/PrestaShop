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

if (!defined('_PS_VERSION_')) {
    exit;
}

class ApiKeyReferenceUtility
{
    /**
     * A one-way fingerprint of an API key, stored on orders and in the key history
     * so the key that created an order can be found without comparing secrets.
     */
    public static function fromApiKey(string $apiKey): string
    {
        return substr(hash('sha256', $apiKey), 0, 16);
    }
}
