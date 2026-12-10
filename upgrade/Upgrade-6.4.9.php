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

use Mollie\Install\OrderStateInstaller;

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
    try {
        /** @var OrderStateInstaller $orderStateInstaller */
        $orderStateInstaller = $module->getService(OrderStateInstaller::class);
        $orderStateInstaller->installPartiallyCapturedState();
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

    return true;
}
