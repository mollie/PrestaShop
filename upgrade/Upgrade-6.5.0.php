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

/**
 * Add the api_key_ref column to mollie_payments so each order records a
 * reference of the API key that created it, and the table that keeps the keys
 * a shop used before, so orders they created keep working after a key change.
 *
 * @param Mollie $module
 *
 * @return bool
 */
function upgrade_module_6_5_0($module)
{
    try {
        $columnExists = (bool) Db::getInstance()->getValue(
            'SELECT COUNT(*) > 0
             FROM information_schema.columns
             WHERE TABLE_SCHEMA = "' . _DB_NAME_ . '"
               AND table_name = "' . _DB_PREFIX_ . 'mollie_payments"
               AND column_name = "api_key_ref";'
        );

        $columnAdded = $columnExists || Db::getInstance()->execute(
            'ALTER TABLE `' . _DB_PREFIX_ . 'mollie_payments`
             ADD COLUMN `api_key_ref` VARCHAR(32) DEFAULT NULL AFTER `mandate_id`;'
        );

        if (!$columnAdded) {
            throw new Exception('Could not add the api_key_ref column to mollie_payments.');
        }

        return (bool) Db::getInstance()->execute('
            CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . 'mol_api_key_history` (
                `id_mol_api_key_history` INT(64) NOT NULL PRIMARY KEY AUTO_INCREMENT,
                `id_shop` INT(64) NOT NULL,
                `api_key` TEXT NOT NULL,
                `api_key_ref` VARCHAR(32) NOT NULL,
                `created_at` DATETIME NOT NULL,
                UNIQUE KEY `uniq_mol_api_key_history_shop_ref` (`id_shop`, `api_key_ref`),
                INDEX `idx_mol_api_key_history_ref` (`api_key_ref`)
            ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8;
        ');
    } catch (Exception $e) {
        PrestaShopLogger::addLog(
            'Mollie module upgrade to 6.5.0 failed: ' . $e->getMessage(),
            3,
            $e->getCode(),
            'Module',
            $module->id,
            true
        );

        return false;
    }
}
