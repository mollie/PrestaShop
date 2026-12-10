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

declare(strict_types=1);

use Mollie\Adapter\ConfigurationAdapter;
use Mollie\Adapter\Language;
use Mollie\Adapter\ToolsAdapter;
use Mollie\Config\Config;
use Mollie\Service\ExpressComponent\ExpressApplePayDomainFileService;
use Mollie\Service\ExpressComponent\ExpressComponentAvailabilityService;
use Mollie\Service\MolCarrierInformationService;
use Mollie\Service\MultistoreSettingsContextGuard;
use Mollie\Verification\Employee\DeniesAjaxWithoutTabRight;

if (!defined('_PS_VERSION_')) {
    exit;
}

class AdminMollieAdvancedSettingsController extends ModuleAdminController
{
    use DeniesAjaxWithoutTabRight;

    const FILE_NAME = 'AdminMollieAdvancedSettingsController';

    // Orders are created in these statuses, so "Skip this status" (0) would make order creation fail.
    const STATUSES_WITHOUT_SKIP = [
        Config::MOLLIE_STATUS_AWAITING,
        Config::MOLLIE_STATUS_OPEN,
        Config::MOLLIE_AUTHORIZABLE_PAYMENT_STATUS_AUTHORIZED,
        Config::MOLLIE_STATUS_PAID,
    ];

    /** @var Mollie */
    public $module;

    /** @var ToolsAdapter */
    private $tools;

    /** @var ConfigurationAdapter */
    private $configuration;

    /** @var Language */
    private $language;

    /** @var MolCarrierInformationService */
    private $carrierInformationService;

    /** @var MultistoreSettingsContextGuard */
    private $multistoreSettingsContextGuard;

    public function __construct()
    {
        parent::__construct();
        $this->bootstrap = true;
        $this->context = Context::getContext();
        $this->tools = $this->module->getService(ToolsAdapter::class);
        $this->configuration = $this->module->getService(ConfigurationAdapter::class);
        $this->language = $this->module->getService(Language::class);
        $this->carrierInformationService = $this->module->getService(MolCarrierInformationService::class);
        $this->multistoreSettingsContextGuard = $this->module->getService(MultistoreSettingsContextGuard::class);
    }

    public function init(): void
    {
        parent::init();

        $version = time();

        $jsPath = 'views/js/admin/library/dist/assets/mollie-advanced-settings.js';
        $isBuilt = file_exists($this->module->getLocalPath() . $jsPath);
        $this->context->smarty->assign('mollieAdvancedSettingsJsUrl', $isBuilt ? $this->module->getPathUri() . $jsPath . '?v=' . $version : '');

        if (!$isBuilt) {
            $this->errors[] = $this->module->l('This page cannot be displayed because its compiled files are missing. Reinstall the module from the official release ZIP, or build the files as described in README_DEV.md.', self::FILE_NAME);
        }

        if ($isBuilt) {
            $this->context->controller->addCSS(
                $this->module->getPathUri() . 'views/css/admin/library/globals.css?v=' . $version,
                'all',
                null,
                false
            );

            $this->context->controller->addCSS(
                $this->module->getPathUri() . 'views/css/admin/library/mollie-advanced-settings.css?v=' . $version,
                'all',
                null,
                false
            );
        }

        Media::addJsDef([
            'mollieAdvancedSettingsAjaxUrl' => $this->context->link->getAdminLink('AdminMollieAdvancedSettings'),
        ]);

        Media::addJsDef([
            'mollieAdvancedSettingsTranslations' => $this->getTranslations(),
        ]);

        Media::addJsDef([
            'mollieAdvancedSettingsConfig' => [
                'multistoreRestricted' => !$this->multistoreSettingsContextGuard->canEditSettings(),
            ],
        ]);

        $this->content = $this->context->smarty->fetch(
            $this->module->getLocalPath() . 'views/templates/admin/advanced-settings/advanced-settings.tpl'
        );
    }

    private function getTranslations(): array
    {
        return [
            'advancedSettings' => $this->module->l('Advanced Settings', self::FILE_NAME),
            'subtitle' => $this->module->l('Manage your order settings, visual representation and error logging', self::FILE_NAME),
            'orderSettings' => $this->module->l('Order Settings', self::FILE_NAME),
            'shippingSettings' => $this->module->l('Shipping Settings', self::FILE_NAME),
            'errorDebugging' => $this->module->l('Error Debugging', self::FILE_NAME),
            'visualSettings' => $this->module->l('Visual Settings', self::FILE_NAME),
            'expressCheckout' => $this->module->l('Express checkout (beta)', self::FILE_NAME),
            'expressCheckoutEnable' => $this->module->l('Mollie Express Component', self::FILE_NAME),
            'expressCheckoutInfo' => $this->module->l('Show Apple Pay, Google Pay and PayPal as quick-pay buttons, so customers can pay in one tap. Choose where they show below, and which buttons appear on the Payment Methods page.', self::FILE_NAME),
            'expressPlacementCart' => $this->module->l('Cart page', self::FILE_NAME),
            'expressPlacementCheckout' => $this->module->l('Top of checkout', self::FILE_NAME),
            'expressPlacementPayment' => $this->module->l('Payment step', self::FILE_NAME),
            'expressPlacementCollectInfo' => $this->module->l('Here the wallet collects the address and shipping choice, so the shopper skips the checkout steps.', self::FILE_NAME),
            'expressCheckoutLiveOnly' => $this->module->l('The Express Component is in beta. Mollie activates it per account, so contact Mollie before you switch it on. It works only with a live API key in live mode and stays hidden in test mode.', self::FILE_NAME),
            'orderStatusMapping' => $this->module->l('Order Status Mapping', self::FILE_NAME),
            'orderStatusEmails' => $this->module->l('Order Status Emails', self::FILE_NAME),
            'statusMappingSummary' => $this->module->l('%s of %s statuses mapped', self::FILE_NAME),
            'emailStatusSummary' => $this->module->l('%s of %s emails on', self::FILE_NAME),
            'invoiceOption' => $this->module->l('Select when to create the order invoice', self::FILE_NAME),
            'confirmationEmail' => $this->module->l('Send order confirmation email', self::FILE_NAME),
            'autoShip' => $this->module->l('Automatically ship on marked statuses', self::FILE_NAME),
            'debugMode' => $this->module->l('Display errors', self::FILE_NAME),
            'logLevel' => $this->module->l('Log level', self::FILE_NAME),
            'logoDisplay' => $this->module->l('Payment Method Logo Display', self::FILE_NAME),
            'translateMollie' => $this->module->l('Use selected locale in webshop', self::FILE_NAME),
            'cssPath' => $this->module->l('CSS file', self::FILE_NAME),
            'saveSuccess' => $this->module->l('Settings saved successfully', self::FILE_NAME),
            'saveError' => $this->module->l('Failed to save settings', self::FILE_NAME),
            'apiNotConfigured' => $this->module->l('API not configured', self::FILE_NAME),
            'apiNotConfiguredMessage' => $this->module->l('Please configure your Mollie API keys in the API Configuration tab before accessing advanced settings.', self::FILE_NAME),
            'selectOption' => $this->module->l('Select option', self::FILE_NAME),
            'selectStatuses' => $this->module->l('Select statuses', self::FILE_NAME),
            'enabled' => $this->module->l('Enabled', self::FILE_NAME),
            'disabled' => $this->module->l('Disabled', self::FILE_NAME),
            'invoiceDefaultExplanation' => $this->module->l('Default: The invoice is created based on Order settings > Statuses. There is no custom status created.', self::FILE_NAME),
            'invoiceAuthorizedExplanation' => $this->module->l('Authorized: Create a full invoice when the order is authorized. Custom status is created.', self::FILE_NAME),
            'invoiceShipmentExplanation' => $this->module->l('On Shipment: Create a full invoice when the order is shipped. Custom status is created.', self::FILE_NAME),
            'autoShipLabel' => $this->module->l('Automatically Ship on Marked Statuses', self::FILE_NAME),
            'autoShipDescription' => $this->module->l('Enable automatic shipping for selected statuses', self::FILE_NAME),
            'autoShipStatusesLabel' => $this->module->l('Automatically ship when one of these statuses is reached', self::FILE_NAME),
            'sendShipmentInfo' => $this->module->l('Send shipment information to Mollie', self::FILE_NAME),
            'shipmentConfigInfo' => $this->module->l('Configure the shipment information to send to Mollie.', self::FILE_NAME),
            'carrierVariablesInfo' => $this->module->l('You can use the following variables for the carrier URLs:', self::FILE_NAME),
            'shippingNumber' => $this->module->l('Shipping number', self::FILE_NAME),
            'trackingCode' => $this->module->l('Tracking code', self::FILE_NAME),
            'billingPostcode' => $this->module->l('Billing postcode', self::FILE_NAME),
            'shippingCountryCode' => $this->module->l('Shipping country code', self::FILE_NAME),
            'shippingPostcode' => $this->module->l('Shipping postcode', self::FILE_NAME),
            'languageCode' => $this->module->l('2-letter language code', self::FILE_NAME),
            'doNotAutoShip' => $this->module->l('Do not automatically ship', self::FILE_NAME),
            'noTrackingInfo' => $this->module->l('No tracking information', self::FILE_NAME),
            'carrierUrl' => $this->module->l('Carrier URL', self::FILE_NAME),
            'customUrl' => $this->module->l('Custom URL', self::FILE_NAME),
            'module' => $this->module->l('Module', self::FILE_NAME),
            'debugModeLabel' => $this->module->l('Debug Mode', self::FILE_NAME),
            'debugModeDescription' => $this->module->l('Enable detailed error logging', self::FILE_NAME),
            'psAccountsOnboardingTitle' => $this->module->l('PrestaShop Account and CloudSync', self::FILE_NAME),
            'psAccountsOnboardingLabel' => $this->module->l('Show PrestaShop Account and CloudSync', self::FILE_NAME),
            'psAccountsOnboardingDescription' => $this->module->l('Shows the PrestaShop Account and CloudSync setup on the API configuration page.', self::FILE_NAME),
            'logLevelLabel' => $this->module->l('Log Level', self::FILE_NAME),
            'checkoutPreview' => $this->module->l('Checkout preview:', self::FILE_NAME),
            'customCssPath' => $this->module->l('Custom CSS File Path', self::FILE_NAME),
            'statusMappingInfo' => $this->module->l('From the dropdown select a PrestaShop order status that will be set when the respective Mollie payment status is triggered.', self::FILE_NAME),
            'molliePaymentStatus' => $this->module->l('Mollie Payment Status', self::FILE_NAME),
            'prestashopOrderStatus' => $this->module->l('PrestaShop order status', self::FILE_NAME),
            'selectStatus' => $this->module->l('Select status', self::FILE_NAME),
            'skipThisStatus' => $this->module->l('Skip this status', self::FILE_NAME),
            'emailStatusInfo' => $this->module->l('If enabled, customers will receive an email when the order status changes', self::FILE_NAME),
            'sendEmailOnStatus' => $this->module->l('Send email on status', self::FILE_NAME),
            'saving' => $this->module->l('Saving...', self::FILE_NAME),
            'saveSettings' => $this->module->l('Save Settings', self::FILE_NAME),
            'loadError' => $this->module->l('Failed to load settings', self::FILE_NAME),
            'multistoreRestrictedTitle' => $this->module->l('Select a specific shop', self::FILE_NAME),
            'multistoreRestrictedMessage' => $this->module->l('Mollie advanced settings are saved per shop. To manage them, switch from "All stores" to a single shop using the shop selector at the top of the page.', self::FILE_NAME),
            'unsavedChanges' => $this->module->l('Unsaved changes', self::FILE_NAME),
            'allChangesSaved' => $this->module->l('All changes saved', self::FILE_NAME),
            'discard' => $this->module->l('Discard', self::FILE_NAME),
            'oneSettingChanged' => $this->module->l('1 setting changed', self::FILE_NAME),
            'settingsChanged' => $this->module->l('%s settings changed', self::FILE_NAME),
        ];
    }

    public function displayAjax(): void
    {
        if (!$this->tools->isSubmit('ajax')) {
            return;
        }

        $action = $this->tools->getValue('action');

        $requiredRight = 'saveSettings' === $action ? 'edit' : 'view';

        if ($this->denyAjaxWithoutTabRight($requiredRight, 'AdminMollieAdvancedSettings')) {
            return;
        }

        if ('saveSettings' === $action && !$this->multistoreSettingsContextGuard->canEditSettings()) {
            $this->ajaxRender(json_encode([
                'success' => false,
                'message' => $this->module->l('Select a specific shop before changing Mollie settings. Advanced settings are saved per shop and cannot be edited for "All stores" or a shop group.', self::FILE_NAME),
            ]));

            return;
        }

        switch ($action) {
            case 'getSettings':
                $this->ajaxGetSettings();
                break;
            case 'saveSettings':
                $this->ajaxSaveSettings();
                break;
            default:
                $this->ajaxRender(json_encode([
                    'success' => false,
                    'message' => 'Invalid action',
                ]));
                break;
        }
    }

    private function ajaxGetSettings(): void
    {
        try {
            // Check if API is configured
            $testApiKey = $this->configuration->get(Config::MOLLIE_API_KEY_TEST);
            $liveApiKey = $this->configuration->get(Config::MOLLIE_API_KEY);
            $environment = (int) $this->configuration->get(Config::MOLLIE_ENVIRONMENT);

            $currentApiKey = $environment ? $liveApiKey : $testApiKey;

            if (empty($currentApiKey)) {
                $this->ajaxRender(json_encode([
                    'success' => false,
                    'message' => $this->module->l('API not configured. Please configure API keys first.', self::FILE_NAME),
                    'not_configured' => true,
                ]));

                return;
            }

            $invoiceOptionRaw = $this->configuration->get(Config::MOLLIE_AUTHORIZABLE_PAYMENT_INVOICE_ON_STATUS);
            $confirmationEmailRaw = $this->configuration->get(Config::MOLLIE_SEND_ORDER_CONFIRMATION);
            $logLevelRaw = $this->configuration->get(Config::MOLLIE_DEBUG_LOG);
            $logoDisplayRaw = $this->configuration->get(Config::MOLLIE_IMAGES);
            $translateMollieRaw = $this->configuration->get(Config::MOLLIE_PAYMENTSCREEN_LOCALE);

            if ($translateMollieRaw === 'send_locale') {
                $translateMollieRaw = Config::PAYMENTSCREEN_LOCALE_SEND_WEBSITE_LOCALE;
            }

            $settings = [
                'invoiceOption' => ($invoiceOptionRaw !== false && $invoiceOptionRaw !== '' && $invoiceOptionRaw !== null)
                    ? (string) $invoiceOptionRaw
                    : (string) Config::MOLLIE_AUTHORIZABLE_PAYMENT_STATUS_DEFAULT,
                'confirmationEmail' => ($confirmationEmailRaw !== false && $confirmationEmailRaw !== '' && $confirmationEmailRaw !== null)
                    ? (string) $confirmationEmailRaw
                    : (string) Config::ORDER_CONF_MAIL_SEND_ON_PAID,

                'autoShip' => (bool) $this->configuration->get(Config::MOLLIE_AUTO_SHIP_MAIN),
                'autoShipStatuses' => array_map('strval', json_decode($this->configuration->get(Config::MOLLIE_AUTO_SHIP_STATUSES) ?: '[]', true)),
                'carriers' => $this->getCarriersData(),

                'expressComponent' => (bool) (int) $this->configuration->get(Config::MOLLIE_EXPRESS_COMPONENT_ENABLED),
                'expressPlacements' => $this->getExpressPlacements(),
                'expressLiveReady' => Config::ENVIRONMENT_LIVE === (int) $this->configuration->get(Config::MOLLIE_ENVIRONMENT)
                    && 0 === strpos((string) $this->configuration->get(Config::MOLLIE_API_KEY), 'live'),

                'debugMode' => (bool) $this->configuration->get(Config::MOLLIE_DISPLAY_ERRORS),
                'psAccountsOnboarding' => (bool) $this->configuration->get(Config::MOLLIE_PS_ACCOUNTS_ONBOARDING_ENABLED),
                'logLevel' => ($logLevelRaw !== false && $logLevelRaw !== '' && $logLevelRaw !== null)
                    ? (string) $logLevelRaw
                    : (string) Config::DEBUG_LOG_ERRORS,

                'logoDisplay' => ($logoDisplayRaw !== false && $logoDisplayRaw !== '' && $logoDisplayRaw !== null)
                    ? (string) $logoDisplayRaw
                    : (string) Config::LOGOS_NORMAL,
                'cssPath' => $this->configuration->get(Config::MOLLIE_CSS),
                'translateMollie' => ($translateMollieRaw !== false && $translateMollieRaw !== '' && $translateMollieRaw !== null)
                    ? (string) $translateMollieRaw
                    : (string) Config::PAYMENTSCREEN_LOCALE_BROWSER_LOCALE,

                'statusMappings' => $this->getStatusMappings(),

                'emailStatuses' => $this->getEmailStatuses(),

                'options' => [
                    'orderStatuses' => $this->getOrderStatuses(),
                    'invoiceOptions' => $this->getInvoiceOptions(),
                    'confirmationEmailOptions' => $this->getConfirmationEmailOptions(),
                    'logLevelOptions' => $this->getLogLevelOptions(),
                    'logoDisplayOptions' => $this->getLogoDisplayOptions(),
                    'translateMollieOptions' => $this->getTranslateMollieOptions(),
                ],
            ];

            $this->ajaxRender(json_encode([
                'success' => true,
                'data' => $settings,
            ]));
        } catch (Exception $e) {
            $this->ajaxRender(json_encode([
                'success' => false,
                'message' => $this->module->l('Failed to load settings', self::FILE_NAME),
                'error' => $e->getMessage(),
            ]));
        }
    }

    /**
     * @return array<string, bool> placement => shown
     */
    private function getExpressPlacements(): array
    {
        /** @var ExpressComponentAvailabilityService $expressAvailability */
        $expressAvailability = $this->module->getService(ExpressComponentAvailabilityService::class);
        $placements = [];

        foreach (array_keys(Config::EXPRESS_PLACEMENT_FLAGS) as $placement) {
            $placements[$placement] = $expressAvailability->isPlacementEnabled($placement);
        }

        return $placements;
    }

    /**
     * Shops from the 6.4.7 beta can have the Apple Pay express flag on while the component is off,
     * and the domain file is only written when the Apple Pay card is saved. Placing it here covers
     * those shops and a file removed in between, so Apple Pay shows once the component is on.
     */
    private function placeApplePayDomainFile(): void
    {
        /** @var ExpressApplePayDomainFileService $domainFileService */
        $domainFileService = $this->module->getService(ExpressApplePayDomainFileService::class);
        $domainFileService->placeForExpress();
    }

    private function ajaxSaveSettings(): void
    {
        try {
            $data = json_decode($this->tools->getValue('data'), true);

            if (!$data) {
                throw new Exception('Invalid data');
            }

            $rejected = isset($data['statusMappings']) ? $this->unknownStatusMappings($data['statusMappings']) : [];
            if (!empty($rejected)) {
                $this->ajaxRender(json_encode([
                    'success' => false,
                    'message' => $this->module->l('One of the selected order statuses no longer exists in this shop. Pick another status and save again.', self::FILE_NAME),
                    'fieldErrors' => $rejected,
                ]));

                return;
            }

            if (isset($data['invoiceOption'])) {
                $this->configuration->updateValue(Config::MOLLIE_AUTHORIZABLE_PAYMENT_INVOICE_ON_STATUS, $data['invoiceOption']);
            }
            if (isset($data['confirmationEmail'])) {
                $this->configuration->updateValue(Config::MOLLIE_SEND_ORDER_CONFIRMATION, $data['confirmationEmail']);
            }

            if (isset($data['autoShip'])) {
                $this->configuration->updateValue(Config::MOLLIE_AUTO_SHIP_MAIN, (bool) $data['autoShip']);
            }
            if (isset($data['autoShipStatuses'])) {
                $this->configuration->updateValue(Config::MOLLIE_AUTO_SHIP_STATUSES, json_encode($data['autoShipStatuses']));
            }
            if (isset($data['carriers'])) {
                $this->saveCarriersData($data['carriers']);
            }

            if (isset($data['expressComponent'])) {
                $wasExpressEnabled = (bool) $this->configuration->get(Config::MOLLIE_EXPRESS_COMPONENT_ENABLED);
                $this->configuration->updateValue(Config::MOLLIE_EXPRESS_COMPONENT_ENABLED, (bool) $data['expressComponent']);

                if (!$wasExpressEnabled && (bool) $data['expressComponent']) {
                    $this->placeApplePayDomainFile();
                }
            }

            if (isset($data['expressPlacements']) && is_array($data['expressPlacements'])) {
                foreach (Config::EXPRESS_PLACEMENT_FLAGS as $placement => $configKey) {
                    if (isset($data['expressPlacements'][$placement])) {
                        $this->configuration->updateValue($configKey, $data['expressPlacements'][$placement] ? 1 : 0);
                    }
                }
            }

            if (isset($data['debugMode'])) {
                $this->configuration->updateValue(Config::MOLLIE_DISPLAY_ERRORS, (bool) $data['debugMode']);
            }

            if (isset($data['psAccountsOnboarding'])) {
                $this->configuration->updateValue(Config::MOLLIE_PS_ACCOUNTS_ONBOARDING_ENABLED, (bool) $data['psAccountsOnboarding']);
            }
            if (isset($data['logLevel'])) {
                $this->configuration->updateValue(Config::MOLLIE_DEBUG_LOG, $data['logLevel']);
            }

            if (isset($data['logoDisplay'])) {
                $this->configuration->updateValue(Config::MOLLIE_IMAGES, $data['logoDisplay']);
            }
            if (isset($data['cssPath'])) {
                $this->configuration->updateValue(Config::MOLLIE_CSS, $data['cssPath']);
            }
            if (isset($data['translateMollie'])) {
                $this->configuration->updateValue(Config::MOLLIE_PAYMENTSCREEN_LOCALE, $data['translateMollie']);
            }

            if (isset($data['statusMappings'])) {
                $this->saveStatusMappings($data['statusMappings']);
            }

            if (isset($data['emailStatuses'])) {
                $this->saveEmailStatuses($data['emailStatuses']);
            }

            $this->ajaxRender(json_encode([
                'success' => true,
                'message' => $this->module->l('Settings saved successfully', self::FILE_NAME),
            ]));
        } catch (Exception $e) {
            $this->ajaxRender(json_encode([
                'success' => false,
                'message' => $this->module->l('Failed to save settings', self::FILE_NAME),
                'error' => $e->getMessage(),
            ]));
        }
    }

    private function getCarriersData(): array
    {
        $carriers = $this->carrierInformationService->getAllCarriersInformation($this->language->getDefaultLanguageId());
        $result = [];

        foreach ($carriers as $carrier) {
            $result[] = [
                'id' => (string) $carrier['id_carrier'],
                'name' => $carrier['name'],
                'urlSource' => $carrier['source'] ?? '',
                'customUrl' => $carrier['custom_url'] ?? '',
            ];
        }

        return $result;
    }

    private function saveCarriersData(array $carriers): void
    {
        foreach ($carriers as $carrier) {
            if (isset($carrier['id'], $carrier['urlSource'])) {
                $carrierId = (int) $carrier['id'];
                $urlSource = $carrier['urlSource'];
                $customUrl = $carrier['customUrl'] ?? '';

                $this->carrierInformationService->saveMolCarrierInfo(
                    $carrierId,
                    $urlSource,
                    $customUrl
                );
            }
        }
    }

    private function getStatusMappings(): array
    {
        $statuses = [];

        $statusKeys = [
            Config::MOLLIE_STATUS_AWAITING => $this->module->l('Awaiting', self::FILE_NAME),
            Config::MOLLIE_STATUS_OPEN => $this->module->l('Open', self::FILE_NAME),
            Config::MOLLIE_AUTHORIZABLE_PAYMENT_STATUS_AUTHORIZED => $this->module->l('Authorized', self::FILE_NAME),
            Config::MOLLIE_STATUS_PAID => $this->module->l('Paid', self::FILE_NAME),
            Config::MOLLIE_STATUS_PARTIALLY_CAPTURED => $this->module->l('Partially captured', self::FILE_NAME),
            Config::MOLLIE_STATUS_COMPLETED => $this->module->l('Completed', self::FILE_NAME),
            Config::MOLLIE_STATUS_CANCELED => $this->module->l('Canceled', self::FILE_NAME),
            Config::MOLLIE_STATUS_EXPIRED => $this->module->l('Expired', self::FILE_NAME),
            Config::MOLLIE_STATUS_REFUNDED => $this->module->l('Refunded', self::FILE_NAME),
            Config::MOLLIE_STATUS_PARTIAL_REFUND => $this->module->l('Partially refunded', self::FILE_NAME),
            Config::MOLLIE_STATUS_SHIPPING => $this->module->l('Shipping', self::FILE_NAME),
            Config::MOLLIE_STATUS_CHARGEBACK => $this->module->l('Chargeback', self::FILE_NAME),
        ];

        foreach ($statusKeys as $key => $name) {
            $prestashopStatusId = (int) $this->configuration->get($key);
            $statuses[] = [
                'mollieStatus' => $name,
                'prestashopStatus' => (string) $prestashopStatusId,
                'configKey' => $key,
                'allowSkip' => !in_array($key, self::STATUSES_WITHOUT_SKIP, true),
            ];
        }

        return $statuses;
    }

    private function unknownStatusMappings(array $mappings): array
    {
        $validStatusIds = array_map('intval', array_column($this->getOrderStatuses(), 'id'));
        $unknown = [];

        foreach ($mappings as $mapping) {
            if (!isset($mapping['configKey'], $mapping['prestashopStatus'])) {
                continue;
            }

            $statusId = (int) $mapping['prestashopStatus'];

            // Already stored values are accepted as before, so an old mapping to a deleted state does not block every save.
            if ($statusId === (int) $this->configuration->get($mapping['configKey'])) {
                continue;
            }

            if ($statusId === 0 && !in_array($mapping['configKey'], self::STATUSES_WITHOUT_SKIP, true)) {
                continue;
            }

            if (!in_array($statusId, $validStatusIds, true)) {
                $unknown[] = $mapping['configKey'];
            }
        }

        return $unknown;
    }

    private function saveStatusMappings(array $mappings): void
    {
        foreach ($mappings as $mapping) {
            if (isset($mapping['configKey'], $mapping['prestashopStatus'])) {
                $this->configuration->updateValue($mapping['configKey'], (int) $mapping['prestashopStatus']);
            }
        }
    }

    private function getEmailStatuses(): array
    {
        $emailKeys = [
            Config::MOLLIE_MAIL_WHEN_PAID => $this->module->l('Paid', self::FILE_NAME),
            Config::MOLLIE_MAIL_WHEN_COMPLETED => $this->module->l('Completed', self::FILE_NAME),
            Config::MOLLIE_MAIL_WHEN_CANCELED => $this->module->l('Canceled', self::FILE_NAME),
            Config::MOLLIE_MAIL_WHEN_EXPIRED => $this->module->l('Expired', self::FILE_NAME),
            Config::MOLLIE_MAIL_WHEN_REFUNDED => $this->module->l('Refunded', self::FILE_NAME),
            Config::MOLLIE_MAIL_WHEN_CHARGEBACK => $this->module->l('Chargeback', self::FILE_NAME),
            Config::MOLLIE_MAIL_WHEN_FAILED => $this->module->l('Failed', self::FILE_NAME),
            Config::MOLLIE_MAIL_WHEN_SHIPPING => $this->module->l('Shipping', self::FILE_NAME),
        ];

        $statuses = [];
        foreach ($emailKeys as $key => $name) {
            $statuses[] = [
                'status' => $name,
                'enabled' => (bool) $this->configuration->get($key),
                'configKey' => $key,
            ];
        }

        return $statuses;
    }

    private function saveEmailStatuses(array $statuses): void
    {
        foreach ($statuses as $status) {
            if (isset($status['configKey'], $status['enabled'])) {
                $this->configuration->updateValue($status['configKey'], (bool) $status['enabled']);
            }
        }
    }

    private function getOrderStatuses(): array
    {
        $orderStatuses = OrderState::getOrderStates($this->context->language->id);
        $result = [];

        foreach ($orderStatuses as $status) {
            $result[] = [
                'id' => (string) $status['id_order_state'],
                'name' => $status['name'],
            ];
        }

        return $result;
    }

    private function getInvoiceOptions(): array
    {
        return [
            ['id' => (string) Config::MOLLIE_AUTHORIZABLE_PAYMENT_STATUS_DEFAULT, 'name' => $this->module->l('Default', self::FILE_NAME)],
            ['id' => (string) Config::MOLLIE_AUTHORIZABLE_PAYMENT_STATUS_AUTHORIZED, 'name' => $this->module->l('Authorized', self::FILE_NAME)],
            ['id' => (string) Config::MOLLIE_AUTHORIZABLE_PAYMENT_STATUS_SHIPPED, 'name' => $this->module->l('On Shipment', self::FILE_NAME)],
        ];
    }

    private function getConfirmationEmailOptions(): array
    {
        return [
            ['id' => (string) Config::ORDER_CONF_MAIL_SEND_ON_PAID, 'name' => $this->module->l('When the order is paid', self::FILE_NAME)],
            ['id' => (string) Config::ORDER_CONF_MAIL_SEND_ON_NEVER, 'name' => $this->module->l('Never', self::FILE_NAME)],
        ];
    }

    private function getLogLevelOptions(): array
    {
        return [
            ['id' => (string) Config::DEBUG_LOG_NONE, 'name' => $this->module->l('Nothing', self::FILE_NAME)],
            ['id' => (string) Config::DEBUG_LOG_ERRORS, 'name' => $this->module->l('Errors', self::FILE_NAME)],
            ['id' => (string) Config::DEBUG_LOG_ALL, 'name' => $this->module->l('Everything', self::FILE_NAME)],
        ];
    }

    private function getLogoDisplayOptions(): array
    {
        return [
            ['id' => (string) Config::LOGOS_HIDE, 'name' => $this->module->l('Hide', self::FILE_NAME)],
            ['id' => (string) Config::LOGOS_NORMAL, 'name' => $this->module->l('Normal', self::FILE_NAME)],
            ['id' => (string) Config::LOGOS_BIG, 'name' => $this->module->l('Big', self::FILE_NAME)],
        ];
    }

    private function getTranslateMollieOptions(): array
    {
        return [
            ['id' => (string) Config::PAYMENTSCREEN_LOCALE_BROWSER_LOCALE, 'name' => $this->module->l('Use browser locale', self::FILE_NAME)],
            ['id' => (string) Config::PAYMENTSCREEN_LOCALE_SEND_WEBSITE_LOCALE, 'name' => $this->module->l('Use webshop locale', self::FILE_NAME)],
        ];
    }
}
