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
 * @param Mollie $module
 *
 * @return bool
 */
function upgrade_module_6_4_9($module)
{
    // Only the new state: install() would also restore Mollie states the merchant deleted.
    // A back office zip upload runs this with the 6.4.8 classmap still loaded (see Upgrade-6.4.6.php),
    // so classes added in 6.4.9 cannot load and the service container fails to build. The state is
    // created with core classes only, the same way OrderStateInstaller::installPartiallyCapturedState() does.
    try {
        $stateKey = 'MOLLIE_STATUS_PARTIALLY_CAPTURED';
        $stateColor = '#E67E22';
        $shopIdsWithoutState = [];
        $restoreOrderState = function (OrderState $orderState) {
            if (!$orderState->deleted) {
                return;
            }

            $orderState->deleted = false;
            $orderState->save();
        };

        foreach (Shop::getShops(false) as $shop) {
            $shopId = (int) $shop['id_shop'];
            $shopGroupId = (int) Shop::getGroupFromShop($shopId);
            $storedValue = Configuration::get($stateKey, null, $shopGroupId, $shopId);

            if ((string) $storedValue === '0') {
                continue;
            }

            $orderState = new OrderState((int) $storedValue);

            if (!Validate::isLoadedObject($orderState) || ($orderState->deleted && $orderState->module_name !== $module->name)) {
                $shopIdsWithoutState[$shopId] = $shopGroupId;

                continue;
            }

            $restoreOrderState($orderState);
        }

        if (!empty($shopIdsWithoutState)) {
            $orderStateId = (int) Db::getInstance()->getValue(
                (new DbQuery())
                    ->select('id_order_state')
                    ->from('order_state')
                    ->where('module_name = "' . pSQL($module->name) . '"')
                    ->where('UPPER(color) = "' . pSQL($stateColor) . '"')
                    ->where('send_email = 0 AND logable = 1 AND invoice = 0 AND delivery = 0 AND shipped = 0 AND paid = 0')
                    ->orderBy('deleted ASC, id_order_state ASC')
            );

            $orderState = new OrderState($orderStateId);

            if (!$orderStateId) {
                $orderState->send_email = false;
                $orderState->color = $stateColor;
                $orderState->delivery = false;
                $orderState->logable = true;
                $orderState->invoice = false;
                $orderState->module_name = $module->name;
                $orderState->shipped = false;
                $orderState->paid = false;
                $orderState->template = '';
                $orderState->pdf_invoice = false;
                $orderState->hidden = false;
                $orderState->unremovable = false;

                foreach (Language::getLanguages(false) as $language) {
                    $orderState->name[$language['id_lang']] = 'Partially captured by Mollie';
                }

                if (!$orderState->add()) {
                    throw new Exception('OrderState::add() returned false');
                }

                @copy(
                    _PS_MODULE_DIR_ . $module->name . '/views/img/logo_small.png',
                    _PS_ORDER_STATE_IMG_DIR_ . (int) $orderState->id . '.gif'
                );
            }

            $restoreOrderState($orderState);

            foreach ($shopIdsWithoutState as $shopId => $shopGroupId) {
                Configuration::updateValue($stateKey, (int) $orderState->id, false, $shopGroupId, $shopId);
            }
        }
    } catch (Throwable $e) {
        PrestaShopLogger::addLog(
            'Mollie module upgrade to 6.4.9 could not add the Partially captured order state: ' . $e->getMessage(),
            3,
            $e->getCode(),
            'Module',
            $module->id,
            true
        );
    }

    try {
        foreach (['AdminMollieSubscriptionFAQ', 'AdminMollieSubscriptionFAQParent'] as $className) {
            $idTab = (int) Tab::getIdFromClassName($className);

            if (!$idTab) {
                continue;
            }

            (new Tab($idTab))->delete();
        }
    } catch (Throwable $e) {
        PrestaShopLogger::addLog(
            'Mollie module upgrade to 6.4.9 could not remove the Subscription FAQ tabs: ' . $e->getMessage(),
            3,
            $e->getCode(),
            'Module',
            $module->id,
            true
        );
    }

    // Subscription options are only created on install, so shops that are already installed never get a new
    // one: Half-yearly, added here, and Quarterly for shops installed before 6.3.0. Core classes and plain
    // keys only, for the same reason as above. An option the shop already has, or deleted, is left alone.
    try {
        $attributeClass = class_exists('ProductAttribute') ? 'ProductAttribute' : 'Attribute';
        $subscriptionOptions = [
            'SUBSCRIPTION_ATTRIBUTE_QUARTERLY' => 'Quarterly',
            'SUBSCRIPTION_ATTRIBUTE_HALF_YEARLY' => 'Half-yearly',
        ];
        $optionIds = [];

        foreach (Shop::getShops(false) as $shop) {
            $shopId = (int) $shop['id_shop'];
            $shopGroupId = (int) Shop::getGroupFromShop($shopId);
            $attributeGroup = new AttributeGroup(
                (int) Configuration::get('SUBSCRIPTION_ATTRIBUTE_GROUP', null, $shopGroupId, $shopId)
            );

            if (!Validate::isLoadedObject($attributeGroup)) {
                continue;
            }

            foreach ($subscriptionOptions as $key => $name) {
                $optionKey = (int) $attributeGroup->id . $key;
                $storedValue = (int) Configuration::get($key, null, $shopGroupId, $shopId);

                if ($storedValue) {
                    $optionIds[$optionKey] = $storedValue;

                    continue;
                }

                if (!isset($optionIds[$optionKey])) {
                    $attribute = new $attributeClass();
                    $attribute->id_attribute_group = (int) $attributeGroup->id;

                    foreach (Language::getLanguages(false) as $language) {
                        $attribute->name[$language['id_lang']] = $name;
                    }

                    if (!$attribute->add()) {
                        throw new Exception($attributeClass . '::add() returned false');
                    }

                    $optionIds[$optionKey] = (int) $attribute->id;
                }

                Configuration::updateValue($key, $optionIds[$optionKey], false, $shopGroupId, $shopId);
            }
        }
    } catch (Throwable $e) {
        PrestaShopLogger::addLog(
            'Mollie module upgrade to 6.4.9 could not add the missing subscription options: ' . $e->getMessage(),
            3,
            $e->getCode(),
            'Module',
            $module->id,
            true
        );
    }

    // Active shops only, as in 6.4.7: for any other shop Hook::registerHook also deletes the module's
    // module_shop row. A failure never fails the upgrade, the hook can still be set in Design > Positions.
    try {
        if (!$module->registerHook('actionPresentPaymentOptions', Shop::getShops(true, null, true))) {
            throw new Exception('registerHook returned false');
        }
    } catch (Throwable $e) {
        PrestaShopLogger::addLog(
            'Mollie module upgrade to 6.4.9 could not register the actionPresentPaymentOptions hook: ' . $e->getMessage(),
            3,
            $e->getCode(),
            'Module',
            $module->id,
            true
        );
    }

    try {
        if (!$module->registerHook('displayPersonalInformationTop', Shop::getShops(true, null, true))) {
            throw new Exception('registerHook returned false');
        }
    } catch (Throwable $e) {
        PrestaShopLogger::addLog(
            'Mollie module upgrade to 6.4.9 could not register the displayPersonalInformationTop hook: ' . $e->getMessage(),
            3,
            $e->getCode(),
            'Module',
            $module->id,
            true
        );
    }

    // Shops that upgrade keep Express on the payment step only; the cart page and the top of checkout
    // stay off until the merchant switches them on. The master switch and the buttons stay as they are.
    // Plain keys: the 6.4.8 Config class can already be loaded and has no such constants.
    try {
        $placementDefaults = [
            'MOLLIE_EXPRESS_COMPONENT_PLACEMENT_PAYMENT' => 1,
            'MOLLIE_EXPRESS_COMPONENT_PLACEMENT_CART' => 0,
            'MOLLIE_EXPRESS_COMPONENT_PLACEMENT_CHECKOUT' => 0,
        ];

        foreach ($placementDefaults as $key => $value) {
            if (false === Configuration::getGlobalValue($key)) {
                Configuration::updateGlobalValue($key, $value);
            }
        }
    } catch (Throwable $e) {
        PrestaShopLogger::addLog(
            'Mollie module upgrade to 6.4.9 could not seed the Express Component placement settings: ' . $e->getMessage(),
            3,
            $e->getCode(),
            'Module',
            $module->id,
            true
        );
    }

    // Express sessions from the cart page and the top of checkout record that Mollie collects the
    // shopper details. No express session can be saved without the column, so this fails the upgrade.
    try {
        $columnExists = Db::getInstance()->executeS(
            'SHOW COLUMNS FROM `' . _DB_PREFIX_ . 'mol_express_session` LIKE \'collect_details\''
        );

        $columnAdded = !empty($columnExists) || Db::getInstance()->execute(
            'ALTER TABLE `' . _DB_PREFIX_ . 'mol_express_session` ADD COLUMN `collect_details` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0'
        );

        if (!$columnAdded) {
            throw new Exception(Db::getInstance()->getMsgError());
        }
    } catch (Throwable $e) {
        PrestaShopLogger::addLog(
            'Mollie module upgrade to 6.4.9 could not add the collect_details column to mol_express_session: ' . $e->getMessage(),
            3,
            $e->getCode(),
            'Module',
            $module->id,
            true
        );

        return false;
    }

    // Payments remember which API key created them and the previous keys of each shop are kept, so
    // refunds, captures and webhooks still work after a key change. Payments cannot be saved without
    // the column, so this fails the upgrade.
    try {
        $columnExists = Db::getInstance()->executeS(
            'SHOW COLUMNS FROM `' . _DB_PREFIX_ . 'mollie_payments` LIKE \'api_key_ref\''
        );

        $columnAdded = !empty($columnExists) || Db::getInstance()->execute(
            'ALTER TABLE `' . _DB_PREFIX_ . 'mollie_payments` ADD COLUMN `api_key_ref` VARCHAR(32) DEFAULT NULL'
        );

        if (!$columnAdded) {
            throw new Exception(Db::getInstance()->getMsgError());
        }

        $tableCreated = Db::getInstance()->execute('
            CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . 'mol_api_key_history` (
                `id_mol_api_key_history` INT(64) NOT NULL PRIMARY KEY AUTO_INCREMENT,
                `id_shop` INT(64) NOT NULL,
                `api_key` TEXT NOT NULL,
                `api_key_ref` VARCHAR(32) NOT NULL,
                `created_at` DATETIME NOT NULL,
                UNIQUE KEY `uniq_mol_api_key_history_shop_ref` (`id_shop`, `api_key_ref`)
            ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8
        ');

        if (!$tableCreated) {
            throw new Exception(Db::getInstance()->getMsgError());
        }
    } catch (Throwable $e) {
        PrestaShopLogger::addLog(
            'Mollie module upgrade to 6.4.9 could not add the API key history: ' . $e->getMessage(),
            3,
            $e->getCode(),
            'Module',
            $module->id,
            true
        );

        return false;
    }

    return true;
}
