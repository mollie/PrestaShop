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

namespace Mollie\Install;

use Db;
use DbQuery;
use Exception;
use Feature;
use FeatureValue;
use Language;
use Mollie;
use Mollie\Adapter\ConfigurationAdapter;
use Mollie\Config\Config;
use Mollie\Exception\CouldNotInstallModule;
use Mollie\Factory\ModuleFactory;
use Mollie\Handler\ErrorHandler\ErrorHandler;
use Mollie\Utility\MultiLangUtility;
use Mollie\Utility\TabTranslationUtility;
use OrderState;
use PrestaShopException;
use Tab;
use Tools;
use Validate;

if (!defined('_PS_VERSION_')) {
    exit;
}

class Installer implements InstallerInterface
{
    const FILE_NAME = 'Installer';

    /** Root menu tab class name used before 6.4.6, replaced because PrestaShop cannot resolve
     * permission slugs for class names containing an underscore. */
    const LEGACY_ROOT_TAB_CLASS_NAME = 'AdminMollieModule_MTR';

    /**
     * @var array
     */
    private $errors = [];

    /**
     * @var Mollie
     */
    private $module;

    /**
     * @var DatabaseTableInstaller
     */
    private $databaseTableInstaller;

    /**
     * @var ConfigurationAdapter
     */
    private $configurationAdapter;
    /** @var OrderStateInstaller */
    private $orderStateInstaller;

    public function __construct(
        ModuleFactory $moduleFactory,
        DatabaseTableInstaller $databaseTableInstaller,
        ConfigurationAdapter $configurationAdapter,
        OrderStateInstaller $orderStateInstaller
    ) {
        $this->module = $moduleFactory->getModule();
        $this->databaseTableInstaller = $databaseTableInstaller;
        $this->configurationAdapter = $configurationAdapter;
        $this->orderStateInstaller = $orderStateInstaller;
    }

    public function install()
    {
        $errorHandler = ErrorHandler::getInstance();

        foreach (self::getHooks() as $hook) {
            if (version_compare(_PS_VERSION_, '1.7.0.0', '>=') && 'displayPaymentEU' === $hook) {
                continue;
            }

            $this->module->registerHook($hook);
        }

        try {
            $this->orderStateInstaller->install();
        } catch (CouldNotInstallModule $e) {
            $errorHandler->handle($e, $e->getCode(), false);
            $this->errors[] = $this->module->l('Unable to install Mollie statuses', self::FILE_NAME);

            return false;
        }

        try {
            $this->initConfig();
        } catch (Exception $e) {
            $errorHandler->handle($e, $e->getCode(), false);
            $this->errors[] = $this->module->l('Unable to install config', self::FILE_NAME);

            return false;
        }
        try {
            $this->setDefaultCarrierStatuses();
        } catch (Exception $e) {
            $errorHandler->handle($e, $e->getCode(), false);
            $this->errors[] = $this->module->l('Unable to install default carrier statuses', self::FILE_NAME);

            return false;
        }

        $this->installSpecificTabs();

        try {
            $this->installVoucherFeatures();
        } catch (Exception $e) {
            $errorHandler->handle($e, $e->getCode(), false);
            $this->errors[] = $this->module->l('Unable to install voucher attributes', self::FILE_NAME);

            return false;
        }

        $this->copyEmailTemplates();

        return $this->databaseTableInstaller->install();
    }

    /**
     * Installs every tab getTabs() declares, so core's ModuleTabRegister has nothing left to
     * register. Its duplicateParentIfAlone() otherwise clones the first childless parent into a
     * "<class name>_MTR" dummy tab, and PrestaShop cannot read permission slugs back for class
     * names containing an underscore (see Upgrade-6.4.6.php).
     */
    public function installSpecificTabs(): void
    {
        $this->deleteLegacyRootTab();

        $this->installTab('AdminMollieModuleMTR', 'IMPROVE', 'Mollie', true, 'mollie');
        $this->installTab('AdminMollieModule', 'AdminMollieModuleMTR', 'Settings', false);
        $this->installTab('AdminMollieAjax', 'AdminMollieModuleMTR', 'AJAX', false);
        $this->installTab('AdminMollieTabParent', 'AdminMollieModuleMTR', 'parent', false);
        $this->installTab('AdminMollieAuthenticationParent', 'AdminMollieModuleMTR', 'API Configuration', true);
        $this->installTab('AdminMollieAuthentication', 'AdminMollieAuthenticationParent', 'API Configuration', true);
        $this->installTab('AdminMolliePaymentMethods', 'AdminMollieAuthenticationParent', 'Payment Methods', true);
        $this->installTab('AdminMollieAdvancedSettings', 'AdminMollieAuthenticationParent', 'Advanced Settings', true);
        $this->installTab('AdminMollieSubscriptionOrders', 'AdminMollieAuthenticationParent', 'Subscriptions', true);
        $this->installTab('AdminMollieLogs', 'AdminMollieAuthenticationParent', 'Logs', true);
        $this->installTab('AdminMolliePaymentOverview', 'AdminMollieAuthenticationParent', 'Payment overview', true);
        $this->installTab('AdminMolliePaymentMethodsParent', 'AdminMollieModuleMTR', 'Payment Methods', true);
        $this->installTab('AdminMollieAdvancedSettingsParent', 'AdminMollieModuleMTR', 'Advanced Settings', true);
        $this->installTab('AdminMollieSubscriptionOrdersParent', 'AdminMollieModuleMTR', 'Subscriptions', true);
        $this->installTab('AdminMollieLogsParent', 'AdminMollieModuleMTR', 'Logs', true);
        $this->installTab('AdminMolliePaymentOverviewParent', 'AdminMollieModuleMTR', 'Payment overview', true);
    }

    public function getErrors()
    {
        return $this->errors;
    }

    public static function getHooks()
    {
        return [
            'paymentOptions',
            'displayAdminOrder',
            'displayBackOfficeHeader',
            'displayOrderConfirmation',
            'actionFrontControllerSetMedia',
            'actionEmailSendBefore',
            'actionOrderStatusUpdate',
            'displayPDFInvoice',
            'actionAdminOrdersListingFieldsModifier',
            'actionAdminControllerSetMedia',
            'actionValidateOrder',
            'actionOrderGridDefinitionModifier',
            'actionOrderGridQueryBuilderModifier',
            'displayHeader',
            'displayProductActions',
            'displayExpressCheckout',
            'actionObjectOrderPaymentAddAfter',
            'displayProductAdditionalInfo',
            'displayCustomerAccount',
            'actionCarrierUpdate',
            'displayPaymentTop',
            'actionCartSave',
            'displayPersonalInformationTop',
        ];
    }

    /**
     * @return void
     */
    protected function initConfig()
    {
        $this->updateValueInAllShops(Config::MOLLIE_API_KEY, '');
        $this->updateValueInAllShops(Config::MOLLIE_API_KEY_TEST, '');
        $this->updateValueInAllShops(Config::MOLLIE_ENVIRONMENT, Config::ENVIRONMENT_TEST);
        $this->updateValueInAllShops(Config::MOLLIE_SEND_ORDER_CONFIRMATION, 0);
        $this->updateValueInAllShops(Config::MOLLIE_PAYMENTSCREEN_LOCALE, Config::PAYMENTSCREEN_LOCALE_BROWSER_LOCALE);
        $this->updateValueInAllShops(Config::MOLLIE_IFRAME, true);
        $this->updateValueInAllShops(Config::MOLLIE_IMAGES, Config::LOGOS_NORMAL);
        $this->updateValueInAllShops(Config::MOLLIE_CSS, '');
        $this->updateValueInAllShops(Config::MOLLIE_TRACKING_URLS, '');
        $this->updateValueInAllShops(Config::MOLLIE_DEBUG_LOG, Config::DEBUG_LOG_ERRORS);
        $this->updateValueInAllShops(Config::MOLLIE_METHOD_COUNTRIES, 0);
        $this->updateValueInAllShops(Config::MOLLIE_METHOD_COUNTRIES_DISPLAY, 0);
        $this->updateValueInAllShops(Config::MOLLIE_DISPLAY_ERRORS, false);
        $this->updateValueInAllShops(Config::MOLLIE_PS_ACCOUNTS_ONBOARDING_ENABLED, 0);
        $this->updateStatusInAllShops(Config::MOLLIE_STATUS_OPEN, Config::MOLLIE_STATUS_AWAITING);
        $this->updateStatusInAllShops(Config::MOLLIE_STATUS_PAID, 'PS_OS_PAYMENT');
        $this->updateStatusInAllShops(Config::MOLLIE_STATUS_COMPLETED, Config::MOLLIE_STATUS_ORDER_COMPLETED);
        $this->updateStatusInAllShops(Config::MOLLIE_STATUS_CANCELED, 'PS_OS_CANCELED');
        $this->updateStatusInAllShops(Config::MOLLIE_STATUS_EXPIRED, 'PS_OS_CANCELED');
        $this->updateStatusInAllShops(Config::MOLLIE_STATUS_REFUNDED, 'PS_OS_REFUND');
        $this->updateStatusInAllShops(Config::MOLLIE_STATUS_SHIPPING, Config::MOLLIE_STATUS_PARTIALLY_SHIPPED);
        $this->updateValueInAllShops(Config::MOLLIE_MAIL_WHEN_SHIPPING, true);
        $this->updateValueInAllShops(Config::MOLLIE_MAIL_WHEN_PAID, true);
        $this->updateValueInAllShops(Config::MOLLIE_MAIL_WHEN_COMPLETED, true);
        $this->updateValueInAllShops(Config::MOLLIE_MAIL_WHEN_CANCELED, true);
        $this->updateValueInAllShops(Config::MOLLIE_MAIL_WHEN_EXPIRED, true);
        $this->updateValueInAllShops(Config::MOLLIE_MAIL_WHEN_REFUNDED, true);
        $this->updateValueInAllShops(Config::MOLLIE_MAIL_WHEN_CHARGEBACK, true);
        $this->updateValueInAllShops(Config::MOLLIE_MAIL_WHEN_FAILED, false);
        $this->updateValueInAllShops(Config::MOLLIE_ACCOUNT_SWITCH, false);
        $this->updateValueInAllShops(Config::MOLLIE_CSS, '');

        $this->updateValueInAllShops(Config::MOLLIE_API, Config::MOLLIE_ORDERS_API);
        $this->updateValueInAllShops(Config::MOLLIE_APPLE_PAY_DIRECT_STYLE, 0);

        $this->updateValueInAllShops(Config::MOLLIE_EXPRESS_COMPONENT_ENABLED, 1);
        $this->updateValueInAllShops(Config::MOLLIE_EXPRESS_COMPONENT_APPLEPAY, 1);
        $this->updateValueInAllShops(Config::MOLLIE_EXPRESS_COMPONENT_GOOGLEPAY, 1);
        $this->updateValueInAllShops(Config::MOLLIE_EXPRESS_COMPONENT_PAYPAL, 1);
        $this->updateValueInAllShops(Config::MOLLIE_EXPRESS_COMPONENT_PLACEMENT_CART, 1);
        $this->updateValueInAllShops(Config::MOLLIE_EXPRESS_COMPONENT_PLACEMENT_CHECKOUT, 1);
        $this->updateValueInAllShops(Config::MOLLIE_EXPRESS_COMPONENT_PLACEMENT_PAYMENT, 1);

        $this->updateValueInAllShops(Config::MOLLIE_SUBSCRIPTION_ORDER_CARRIER_ID, 0);
        $this->updateValueInAllShops(Config::MOLLIE_SUBSCRIPTION_ENABLED, 0);
    }

    public function setDefaultCarrierStatuses()
    {
        $sql = new DbQuery();
        $sql->select('`' . bqSQL(OrderState::$definition['primary']) . '`');
        $sql->from(bqSQL(OrderState::$definition['table']));
        $sql->where('`shipped` = 1');

        $defaultStatuses = Db::getInstance()->executeS($sql);
        if (!is_array($defaultStatuses)) {
            return;
        }
        $defaultStatuses = array_map('intval', array_column($defaultStatuses, OrderState::$definition['primary']));
        $this->updateValueInAllShops(Config::MOLLIE_AUTO_SHIP_STATUSES, json_encode($defaultStatuses));
    }

    /**
     * Written for all shops and for every shop: a multistore install would otherwise configure only
     * the shop of the current context, and the other shops would have no order status mapping.
     *
     * @param string|array{production: string, sandbox: string} $key
     */
    private function updateValueInAllShops($key, $value): void
    {
        $this->writeForAllShops($key, function () use ($value) {
            return $value;
        });
    }

    /**
     * Like updateValueInAllShops(), with each shop mapped to the order status that shop itself uses,
     * since the module's own order statuses can differ per shop.
     */
    private function updateStatusInAllShops(string $key, string $statusKey): void
    {
        $this->writeForAllShops($key, function (?int $shopId, ?int $shopGroupId) use ($statusKey) {
            return $this->configurationAdapter->get($statusKey, $shopId, null, $shopGroupId);
        });
    }

    /**
     * @param string|array{production: string, sandbox: string} $key
     * @param callable(int|null, int|null): mixed $valueForShop gets null, null for the global row
     */
    private function writeForAllShops($key, callable $valueForShop): void
    {
        $this->configurationAdapter->updateGlobalValue($key, $valueForShop(null, null));

        foreach (\Shop::getShops(false) as $shop) {
            $shopId = (int) $shop['id_shop'];
            $shopGroupId = (int) $shop['id_shop_group'];

            $this->configurationAdapter->updateValue($key, $valueForShop($shopId, $shopGroupId), $shopId, false, $shopGroupId);
        }
    }

    /**
     * Uninstalling the module leaves the root menu tab behind, so a shop that had a version older
     * than 6.4.6 installed still holds the AdminMollieModule_MTR tab. Installing on top of it would
     * add a second root tab and leave the old one as an empty "Mollie" menu entry.
     */
    private function deleteLegacyRootTab(): void
    {
        $legacyTabId = (int) Tab::getIdFromClassName(self::LEGACY_ROOT_TAB_CLASS_NAME);

        if (!$legacyTabId) {
            return;
        }

        $legacyTab = new Tab($legacyTabId);

        if (!Validate::isLoadedObject($legacyTab)) {
            return;
        }

        $legacyTab->delete();
    }

    public function installTab($className, $parent, $name, $active = true, $icon = '')
    {
        // Check if tab already exists
        $tabId = Tab::getIdFromClassName($className);
        if ($tabId) {
            // Tab exists, update it
            $moduleTab = new Tab($tabId);
        } else {
            // Create new tab
            $moduleTab = new Tab();
            $moduleTab->class_name = $className;
        }

        $idParent = is_int($parent) ? $parent : Tab::getIdFromClassName($parent);

        $moduleTab->id_parent = $idParent;
        $moduleTab->module = $this->module->name;
        $moduleTab->active = $active;
        $moduleTab->icon = $icon; /** @phpstan-ignore-line */
        $languages = Language::getLanguages(true);

        foreach ($languages as $language) {
            $moduleTab->name[$language['id_lang']] = TabTranslationUtility::getTabName($this->module, $name, $language['iso_code']);
        }

        if (!$moduleTab->save()) {
            return false;
        }

        return true;
    }

    /**
     * @return bool
     */
    public function copyEmailTemplates()
    {
        $languages = Language::getLanguages(false);

        foreach ($languages as $language) {
            if (Config::DEFAULT_EMAIL_LANGUAGE_ISO_CODE === $language['iso_code']) {
                continue;
            }

            if (file_exists($this->module->getLocalPath() . 'mails/' . $language['iso_code'])) {
                continue;
            }

            try {
                Tools::recurseCopy(
                    $this->module->getLocalPath() . 'mails/' . Config::DEFAULT_EMAIL_LANGUAGE_ISO_CODE,
                    $this->module->getLocalPath() . 'mails/' . $language['iso_code']
                );
            } catch (PrestaShopException $e) {
                $this->errors[] = $this->module->l('Could not copy email templates:', self::FILE_NAME) . ' ' . $e->getMessage();

                return false;
            }
        }

        return true;
    }

    public function installVoucherFeatures()
    {
        $mollieVoucherId = $this->configurationAdapter->get(Config::MOLLIE_VOUCHER_FEATURE_ID);
        if ($mollieVoucherId) {
            $mollieFeature = new Feature((int) $mollieVoucherId);
            $doesFeatureExist = Validate::isLoadedObject($mollieFeature);
            if ($doesFeatureExist) {
                return;
            }
        }

        $feature = new Feature();
        $feature->name = MultiLangUtility::createMultiLangField('Voucher');
        $feature->add();

        foreach (Config::MOLLIE_VOUCHER_CATEGORIES as $key => $categoryName) {
            $featureValue = new FeatureValue();
            $featureValue->id_feature = $feature->id;
            $featureValue->value = MultiLangUtility::createMultiLangField($categoryName);
            $featureValue->add();
            $this->configurationAdapter->updateValue(Config::MOLLIE_VOUCHER_FEATURE . $key, $featureValue->id);
        }

        $this->configurationAdapter->updateValue(Config::MOLLIE_VOUCHER_FEATURE_ID, $feature->id);
    }
}
