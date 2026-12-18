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
if (!defined('_PS_VERSION_')) {
    exit;
}

class MolApiKeyHistory extends ObjectModel
{
    public $id_shop;
    public $api_key;
    public $api_key_ref;
    public $created_at;

    public static $definition = [
        'table' => 'mol_api_key_history',
        'primary' => 'id_mol_api_key_history',
        'fields' => [
            'id_shop' => ['type' => self::TYPE_INT, 'validate' => 'isUnsignedInt', 'required' => true],
            'api_key' => ['type' => self::TYPE_STRING, 'required' => true],
            'api_key_ref' => ['type' => self::TYPE_STRING, 'validate' => 'isGenericName', 'required' => true, 'size' => 32],
            'created_at' => ['type' => self::TYPE_DATE, 'validate' => 'isDate'],
        ],
    ];
}
