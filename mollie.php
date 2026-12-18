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

use Mollie\Adapter\ConfigurationAdapter;
use Mollie\Adapter\Link;
use Mollie\Adapter\ProductAttributeAdapter;
use Mollie\Adapter\ToolsAdapter;
use Mollie\Api\Exceptions\ApiException;
use Mollie\Api\MollieApiClient;
use Mollie\Builder\Express\ExpressSessionRequestBuilder;
use Mollie\Builder\PaymentHistoryBuilder;
use Mollie\Config\Config;
use Mollie\Exception\ShipmentCannotBeSentException;
use Mollie\Factory\ModuleFactory;
use Mollie\Handler\ErrorHandler\ErrorHandler;
use Mollie\Handler\Shipment\ShipmentSenderHandlerInterface;
use Mollie\Install\Uninstall;
use Mollie\Logger\LoggerInterface;
use Mollie\Logger\PrestaLoggerInterface;
use Mollie\Provider\ProfileIdProviderInterface;
use Mollie\Repository\MolOrderPaymentFeeRepositoryInterface;
use Mollie\Repository\PaymentMethodRepositoryInterface;
use Mollie\Service\ApplePayCartLinesAddressService;
use Mollie\Service\CancelService;
use Mollie\Service\CaptureService;
use Mollie\Service\ExceptionService;
use Mollie\Service\ExpressComponent\ExpressComponentAvailabilityService;
use Mollie\Service\MollieOrderService;
use Mollie\Service\RefundService;
use Mollie\Service\SegmentOrderStatusHandler;
use Mollie\Service\ShipService;
use Mollie\ServiceProvider\LeagueServiceContainerProvider;
use Mollie\Subscription\Config\Config as SubscriptionConfig;
use Mollie\Subscription\Exception\CouldNotProvideSubscriptionRenewalSummary;
use Mollie\Subscription\Exception\ExceptionCode as SubscriptionExceptionCode;
use Mollie\Subscription\Handler\CustomerAddressUpdateHandler;
use Mollie\Subscription\Handler\SubscriptionPaymentOptionsHandler;
use Mollie\Subscription\Handler\UpdateSubscriptionCarrierHandler;
use Mollie\Subscription\Install\AttributeInstaller;
use Mollie\Subscription\Install\DatabaseTableInstaller;
use Mollie\Subscription\Install\HookInstaller;
use Mollie\Subscription\Install\Installer;
use Mollie\Subscription\Provider\SubscriptionProductProvider;
use Mollie\Subscription\Provider\SubscriptionRenewalSummaryProvider;
use Mollie\Subscription\Repository\LanguageRepository as LanguageAdapter;
use Mollie\Subscription\Repository\RecurringOrderRepositoryInterface;
use Mollie\Subscription\Validator\CanProductBeAddedToCartValidator;
use Mollie\Subscription\Validator\SubscriptionOrderValidator;
use Mollie\Utility\ExceptionUtility;
use Mollie\Utility\LocaleUtility;
use Mollie\Utility\TabTranslationUtility;
use Mollie\Utility\TextFormatUtility;
use Mollie\Utility\TransactionUtility;
use Mollie\Utility\VersionUtility;
use Mollie\Verification\IsPaymentInformationAvailable;
use PrestaShop\PrestaShop\Core\Localization\Locale\Repository;
use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\HttpFoundation\Response;

if (file_exists(__DIR__ . '/vendor/autoload.php')) {
    require_once __DIR__ . '/vendor/autoload.php';
}

if (!defined('_PS_VERSION_')) {
    exit;
}

class Mollie extends PaymentModule
{
    const DISABLE_CACHE = true;

    const FILE_NAME = 'mollie';

    /** @var \Mollie\Api\MollieApiClient|null */
    private $api = null;

    /** @var string|null key used to build the API client */
    private $apiKey;

    /** @var bool */
    private $apiForSubscription = false;

    /** @var array<string, string> */
    private $transactionApiKeyRefs = [];

    /** @var array<string, array{0: MollieApiClient, 1: string}> */
    private $transactionClients = [];

    /** @var bool|null */
    private $needsUpgrade;

    /** @var string */
    public static $selectedApi;

    /** @var bool Indicates whether the Smarty cache has been cleared during updates */
    public static $cacheCleared;

    // The Addons version does not include the GitHub updater
    const ADDONS = false;

    const SUPPORTED_PHP_VERSION = '70200';

    const ADMIN_MOLLIE_CONTROLLER = 'AdminMollieModule';
    const ADMIN_MOLLIE_AJAX_CONTROLLER = 'AdminMollieAjax';
    const ADMIN_MOLLIE_TAB_CONTROLLER = 'AdminMollieTabParent';
    const ADMIN_MOLLIE_AUTHENTICATION_CONTROLLER = 'AdminMollieAuthentication';
    const ADMIN_MOLLIE_PAYMENT_METHODS_CONTROLLER = 'AdminMolliePaymentMethods';
    const ADMIN_MOLLIE_SUBSCRIPTION_ORDERS_PARENT_CONTROLLER = 'AdminMollieSubscriptionOrdersParent';
    const ADMIN_MOLLIE_SUBSCRIPTION_ORDERS_CONTROLLER = 'AdminMollieSubscriptionOrders';

    const ADMIN_MOLLIE_LOGS_CONTROLLER = 'AdminMollieLogs';

    const ADMIN_MOLLIE_LOGS_PARENT_CONTROLLER = 'AdminMollieLogsParent';

    const ADMIN_MOLLIE_PAYMENT_OVERVIEW_CONTROLLER = 'AdminMolliePaymentOverview';

    const ADMIN_MOLLIE_PAYMENT_OVERVIEW_PARENT_CONTROLLER = 'AdminMolliePaymentOverviewParent';

    /** @var LeagueServiceContainerProvider */
    private $containerProvider;

    /**
     * Mollie constructor.
     */
    public function __construct()
    {
        $this->name = 'mollie';
        $this->tab = 'payments_gateways';
        $this->version = '6.4.9';
        $this->author = 'Mollie B.V.';
        $this->need_instance = 1;
        $this->bootstrap = true;
        $this->module_key = 'a48b2f8918358bcbe6436414f48d8915';
        $this->ps_versions_compliancy = ['min' => '1.7.6', 'max' => '9.99.99'];

        parent::__construct();

        $this->displayName = $this->l('Mollie');
        $this->description = $this->l('Mollie Payments');

        $this->loadEnv();
        ErrorHandler::getInstance($this);
    }

    /**
     * Gets service that is defined by module container.
     *
     * @returns mixed
     */
    public function getService(string $serviceName)
    {
        if ($this->containerProvider === null) {
            $this->containerProvider = new LeagueServiceContainerProvider();
        }

        return $this->containerProvider->getService($serviceName);
    }

    public function getApiClient(?int $shopId = null, bool $subscriptionOrder = false): ?MollieApiClient
    {
        if ($this->api && $this->apiKey && $subscriptionOrder !== $this->apiForSubscription) {
            /** @var \Mollie\Service\Api\MollieApiClientProvider $clientProvider */
            $clientProvider = $this->getService(\Mollie\Service\Api\MollieApiClientProvider::class);
            $this->useApiClient($clientProvider->getForApiKey($this->apiKey, $subscriptionOrder), $this->apiKey, $subscriptionOrder);
        }

        if (!$this->api) {
            $this->setApiKey($shopId, $subscriptionOrder);
        }

        return $this->api;
    }

    private function useApiClient(?MollieApiClient $client, ?string $apiKey, bool $subscriptionOrder): void
    {
        $this->api = $client;
        $this->apiKey = $client ? $apiKey : null;
        $this->apiForSubscription = $subscriptionOrder;
    }

    /**
     * Point the API client at the key that owns a given transaction's payment, so
     * actions on an existing order use that key instead of the current shop's.
     */
    public function setApiClientForTransaction(string $transactionId, bool $subscriptionOrder = false): void
    {
        $cacheKey = $transactionId . ($subscriptionOrder ? ':sub' : '');

        if (isset($this->transactionClients[$cacheKey])) {
            [$client, $apiKey] = $this->transactionClients[$cacheKey];
            $this->useApiClient($client, $apiKey, $subscriptionOrder);

            return;
        }

        if ($this->needsUpgrade()) {
            return;
        }

        /** @var \Mollie\Service\Api\MollieApiClientProvider $clientProvider */
        $clientProvider = $this->getService(\Mollie\Service\Api\MollieApiClientProvider::class);

        $apiKey = null;

        try {
            $apiKey = $clientProvider->resolveApiKeyForTransaction($transactionId, $subscriptionOrder);
            $client = $apiKey ? $clientProvider->getForApiKey($apiKey, $subscriptionOrder) : null;
        } catch (\Throwable $e) {
            \Mollie\Handler\ErrorHandler\ErrorHandler::getInstance()->handle($e, $e->getCode(), false);
            $client = null;
        }

        if (!$client) {
            // Never keep a client built earlier in the request for another order or shop.
            $shopId = $clientProvider->resolveShopIdForTransaction($transactionId);
            $this->useApiClient($clientProvider->getForShop($shopId, $subscriptionOrder), $clientProvider->resolveApiKeyForShop($shopId), $subscriptionOrder);

            return;
        }

        $this->useApiClient($client, $apiKey, $subscriptionOrder);
        $this->transactionClients[$cacheKey] = [$client, $apiKey];
        $this->transactionApiKeyRefs[$transactionId] = \Mollie\Utility\ApiKeyReferenceUtility::fromApiKey((string) $apiKey);
    }

    public function getApiKeyRefForTransaction(string $transactionId): ?string
    {
        return $this->transactionApiKeyRefs[$transactionId] ?? null;
    }

    private function needsUpgrade(): bool
    {
        if (null === $this->needsUpgrade) {
            /** @var \Mollie\Repository\ModuleRepository $moduleRepository */
            $moduleRepository = $this->getService(\Mollie\Repository\ModuleRepository::class);

            $this->needsUpgrade = (bool) Tools::version_compare($this->version, $moduleRepository->getModuleDatabaseVersion($this->name), '>');
        }

        return $this->needsUpgrade;
    }

    private function loadEnv()
    {
        if (!class_exists('\Symfony\Component\Dotenv\Dotenv')) {
            return;
        }

        $dotenv = new Dotenv();

        $envPath = _PS_MODULE_DIR_ . $this->name . '/.env';

        if (file_exists($envPath)) {
            /* @phpstan-ignore-next-line */
            $dotenv->load($envPath);

            return;
        }

        $envDistPath = _PS_MODULE_DIR_ . $this->name . '/.env.dist';

        if (file_exists($envDistPath)) {
            /* @phpstan-ignore-next-line */
            $dotenv->load($envDistPath);
        }
    }

    /**
     * Installs the Mollie Payments Module.
     *
     * @return bool
     */
    public function install()
    {
        /** @var LoggerInterface $logger */
        $logger = $this->getService(LoggerInterface::class);

        $logger->debug('Mollie install started');

        if (!$this->isPhpVersionCompliant()) {
            $this->_errors[] = $this->l('You\'re using an outdated PHP version. Upgrade your PHP version to use this module. The Mollie module supports versions PHP 7.2.0 and higher.');

            return false;
        }

        if (!parent::install()) {
            $this->_errors[] = $this->l('Unable to install module');

            return false;
        }

        $logger->debug('Mollie install successful');

        /** @var \Mollie\Install\Installer $coreInstaller */
        $coreInstaller = $this->getService(Mollie\Install\Installer::class);

        $logger->debug('Mollie core installation started');

        if (!$coreInstaller->install()) {
            $this->_errors = array_merge($this->_errors, $coreInstaller->getErrors());

            return false;
        }

        $logger->debug('Mollie core installation successful');

        $subscriptionInstaller = new Installer(
            new DatabaseTableInstaller(),
            new AttributeInstaller(
                $this->getService(PrestaLoggerInterface::class),
                $this->getService(ConfigurationAdapter::class),
                $this,
                new LanguageAdapter(),
                new ProductAttributeAdapter()
            ),
            new HookInstaller($this)
        );

        $logger->debug('Mollie subscription installer initiated');

        if (!$subscriptionInstaller->install()) {
            $this->_errors = array_merge($this->_errors, $subscriptionInstaller->getErrors());
            parent::uninstall();

            return false;
        }

        $logger->debug('Mollie subscription install successful');

        /** @var ConfigurationAdapter $configuration */
        $configuration = $this->getService(ConfigurationAdapter::class);
        $configuration->updateValue(Config::MOLLIE_SEGMENT_INSTALL_TIMESTAMP, time());
        $configuration->updateValue(Config::MOLLIE_SEGMENT_INSTALLED_VERSION, $this->version);

        /** @var \Mollie\Service\SegmentTracker $segmentTracker */
        $segmentTracker = $this->getService(\Mollie\Service\SegmentTracker::class);
        $segmentTracker->trackModuleInstalled('manual');

        return true;
    }

    /**
     * @return bool
     */
    public function uninstall()
    {
        /** @var Uninstall $uninstall */
        $uninstall = $this->getService(Uninstall::class);

        if (!$uninstall->uninstall()) {
            $this->_errors[] = $uninstall->getErrors();

            return false;
        }

        return parent::uninstall();
    }

    public function enable($force_all = false)
    {
        if (!$this->isPhpVersionCompliant()) {
            $this->_errors[] = $this->l('You\'re using an outdated PHP version. Upgrade your PHP version to use this module. The Mollie module supports versions PHP 7.2.0 and higher.');

            return false;
        }

        $result = parent::enable($force_all);

        if ($result) {
            /** @var ConfigurationAdapter $configuration */
            $configuration = $this->getService(ConfigurationAdapter::class);
            /** @var \Mollie\Service\SegmentTracker $segmentTracker */
            $segmentTracker = $this->getService(\Mollie\Service\SegmentTracker::class);

            $storedVersion = $configuration->get(Config::MOLLIE_SEGMENT_INSTALLED_VERSION);
            if ($storedVersion && $storedVersion !== $this->version) {
                $segmentTracker->trackModuleUpgraded($storedVersion);
            }
            $configuration->updateValue(Config::MOLLIE_SEGMENT_INSTALLED_VERSION, $this->version);

            $segmentTracker->trackModuleEnabled();
        }

        return $result;
    }

    public function disable($force_all = false)
    {
        $result = parent::disable($force_all);

        if ($result) {
            /** @var \Mollie\Service\SegmentTracker $segmentTracker */
            $segmentTracker = $this->getService(\Mollie\Service\SegmentTracker::class);
            $segmentTracker->trackModuleDisabled();
        }

        return $result;
    }

    /**
     * @return mixed
     */
    public function getErrors()
    {
        return $this->_errors;
    }

    public function getTable()
    {
        return $this->table;
    }

    public function getContext()
    {
        return $this->context;
    }

    public function getIdentifier()
    {
        return $this->identifier;
    }

    public function getContent()
    {
        if (Tools::getValue('ajax')) {
            header('Content-Type: application/json;charset=UTF-8');

            if (!method_exists($this, 'displayAjax' . Tools::ucfirst(Tools::getValue('action')))) {
                exit(json_encode([
                    'success' => false,
                ]));
            }
            exit(json_encode($this->{'displayAjax' . Tools::ucfirst(Tools::getValue('action'))}()));
        }

        $url = $this->context->link->getAdminLink('AdminMollieAuthentication');

        /** @var ToolsAdapter $tools */
        $tools = $this->getService(ToolsAdapter::class);

        $tools->redirectAdminSafe($url);

        return '';
    }

    /**
     * @param string $str
     *
     * @return string
     *
     * @deprecated
     */
    public function lang($str)
    {
        /** @var Mollie\Service\LanguageService $langService */
        $langService = $this->getService(Mollie\Service\LanguageService::class);
        $lang = $langService->getLang();
        if (array_key_exists($str, $lang)) {
            return $lang[$str];
        }

        return $str;
    }

    public function hookDisplayHeader(array $params)
    {
        if ($this->context->controller->php_self === 'cart') {
            /** @var ExpressComponentAvailabilityService $expressAvailability */
            $expressAvailability = $this->getService(ExpressComponentAvailabilityService::class);

            if ($expressAvailability->isEnabled() && $expressAvailability->isPlacementEnabled(Config::EXPRESS_PLACEMENT_CART)) {
                $this->registerExpressComponentAssets();
            }

            return '';
        }

        if ($this->context->controller->php_self !== 'order') {
            return '';
        }

        $apiClient = $this->getApiClient();
        if (!$apiClient) {
            return '';
        }
        /** @var ProfileIdProviderInterface $profileIdProvider */
        $profileIdProvider = $this->getService(ProfileIdProviderInterface::class);

        Media::addJsDef([
            'profileId' => $profileIdProvider->getProfileId($apiClient),
            'isoCode' => LocaleUtility::getWebShopLocale(),
            'isTestMode' => \Mollie\Config\Config::isTestMode(),
        ]);
        $this->context->controller->registerJavascript(
            'mollie_iframe_js',
            'https://js.mollie.com/v1/mollie.js',
            ['server' => 'remote', 'position' => 'bottom', 'priority' => 150, 'attributes' => 'async']
        );
        // Registered before the SDK tags, so it also sees an SDK script that fails early.
        $this->registerVersionedScript('mollie-sdk-wait', 'views/js/front/mollie_sdk_wait.js');
        $this->registerVersionedScript('mollie-card-fields', 'views/js/front/mollie_card_fields.js');
        $this->context->controller->addJS("{$this->_path}views/js/front/mollie_single_click.js");
        $this->context->controller->addJS("{$this->_path}views/js/front/bancontact/qr_code.js");
        $this->context->controller->addCSS($this->getPathUri() . 'views/css/front/bancontact_qr_code.css');

        Media::addJsDef([
            'ajaxUrl' => $this->context->link->getModuleLink('mollie', 'ajax'),
            'bancontactAjaxUrl' => $this->context->link->getModuleLink('mollie', 'bancontactAjax'),
        ]);
        $this->context->controller->addJS("{$this->_path}views/js/front/mollie_error_handle.js");
        $this->context->controller->addCSS("{$this->_path}views/css/mollie_iframe.css");
        $sslConfigKey = VersionUtility::isPsVersionGreaterOrEqualTo('9.0.0') ? 'PS_SSL_ENABLED' : 'PS_SSL_ENABLED_EVERYWHERE';
        if (Configuration::get($sslConfigKey)) {
            $this->context->controller->addJS($this->getPathUri() . 'views/js/apple_payment.js');
        }
        $this->context->smarty->assign([
            'custom_css' => Configuration::get(Mollie\Config\Config::MOLLIE_CSS),
        ]);

        $this->context->controller->addJS("{$this->_path}views/js/front/payment_fee.js");

        /** @var ExpressComponentAvailabilityService $expressAvailability */
        $expressAvailability = $this->getService(ExpressComponentAvailabilityService::class);

        // Enabled, not available: a one page checkout completes the cart without reloading, so
        // the script has to be on the page before the carrier is chosen and ask again later.
        $hasCheckoutPlacement = $expressAvailability->isPlacementEnabled(Config::EXPRESS_PLACEMENT_PAYMENT)
            || $expressAvailability->isPlacementEnabled(Config::EXPRESS_PLACEMENT_CHECKOUT);

        if ($hasCheckoutPlacement && $expressAvailability->isEnabled()) {
            $this->registerExpressComponentAssets();
        }

        return $this->display(__FILE__, 'views/templates/front/custom_css.tpl');
    }

    /**
     * Mollie.js v2 is loaded in compatibility mode, which always exposes it as `Mollie2`, so the
     * v1 `Mollie` global of the card iframe above is kept whichever async tag runs first.
     */
    private function registerExpressComponentAssets(): void
    {
        $this->context->controller->registerJavascript(
            'mollie_js_v2',
            Config::MOLLIE_JS_V2_URL,
            ['server' => 'remote', 'position' => 'bottom', 'priority' => 151, 'attributes' => 'async']
        );
        $this->registerVersionedScript('mollie-express-component', 'views/js/front/expressComponent/expressComponent.js', 160);
        $this->context->controller->addCSS($this->getPathUri() . 'views/css/front/express_component.css');

        Media::addJsDef([
            'mollieExpressComponent' => [
                'ajaxUrl' => $this->context->link->getModuleLink('mollie', 'expressComponentAjax', [], true),
                'createSessionAction' => MollieExpressComponentAjaxModuleFrontController::ACTION_CREATE_SESSION,
                'validateCartAction' => MollieExpressComponentAjaxModuleFrontController::ACTION_VALIDATE_CART,
                'locale' => $this->context->language->locale,
                'tokenTtlSeconds' => Config::EXPRESS_SESSION_REUSE_MAX_AGE_SECONDS,
                'debug' => (bool) Configuration::get(Config::MOLLIE_DISPLAY_ERRORS),
                'i18n' => [
                    'acceptTerms' => $this->l('Please accept the terms and conditions before paying.'),
                    'cartChanged' => $this->l('Your cart total changed. Please try the express payment again.'),
                ],
            ],
        ]);
    }

    public function hookDisplayPaymentTop(array $params)
    {
        if ($this->context->controller->php_self !== 'order') {
            return '';
        }

        return $this->renderSubscriptionRenewal($this->context->cart) . $this->renderPaymentStepExpressComponent();
    }

    /**
     * The renewal amount, frequency and start date of a subscription cart, or a warning when the
     * subscription carrier cannot deliver to its address. Empty for any other cart.
     */
    private function addSubscriptionRenewalScript(): void
    {
        /** @var SubscriptionOrderValidator $subscriptionOrderValidator */
        $subscriptionOrderValidator = $this->getService(SubscriptionOrderValidator::class);

        if (!$subscriptionOrderValidator->validate($this->context->cart)) {
            return;
        }

        Media::addJsDef([
            'mollieSubscriptionRenewalUrl' => $this->context->link->getModuleLink('mollie', 'ajax', ['action' => 'getSubscriptionRenewal']),
        ]);
        $this->registerVersionedScript('mollie-subscription-renewal', 'views/js/front/subscription/subscriptionRenewal.js');
    }

    public function renderSubscriptionRenewal(Cart $cart): string
    {
        /** @var SubscriptionOrderValidator $subscriptionOrderValidator */
        $subscriptionOrderValidator = $this->getService(SubscriptionOrderValidator::class);

        if (!$subscriptionOrderValidator->validate($cart)) {
            return '';
        }

        /** @var SubscriptionRenewalSummaryProvider $renewalSummaryProvider */
        $renewalSummaryProvider = $this->getService(SubscriptionRenewalSummaryProvider::class);

        $this->context->smarty->assign([
            'mollieRenewalProblem' => '',
            'mollieRenewalInterval' => '',
        ]);

        try {
            $renewalSummary = $renewalSummaryProvider->get($cart);
        } catch (CouldNotProvideSubscriptionRenewalSummary $exception) {
            /** @var LoggerInterface $logger */
            $logger = $this->getService(LoggerInterface::class);

            if ($exception->getCode() === SubscriptionExceptionCode::CART_SUBSCRIPTION_CARRIER_CANNOT_DELIVER) {
                $logger->debug(sprintf('%s - Subscription carrier cannot deliver to the delivery address', self::FILE_NAME), [
                    'exceptions' => ExceptionUtility::getExceptions($exception),
                ]);
                $this->context->smarty->assign('mollieRenewalProblem', 'address');

                return $this->display(__FILE__, 'views/templates/hook/subscription_renewal.tpl');
            }

            $logger->error(sprintf('%s - Subscription cannot be priced, check the subscription carrier settings', self::FILE_NAME), [
                'exceptions' => ExceptionUtility::getExceptions($exception),
            ]);
            $this->context->smarty->assign('mollieRenewalProblem', 'setup');

            return $this->display(__FILE__, 'views/templates/hook/subscription_renewal.tpl');
        }

        if ($renewalSummary) {
            /** @var ToolsAdapter $tools */
            $tools = $this->getService(ToolsAdapter::class);

            $this->context->smarty->assign([
                'mollieRenewalAmount' => $tools->displayPrice($renewalSummary->getAmount(), $this->context->currency),
                'mollieRenewalInterval' => $renewalSummary->getInterval(),
                'mollieRenewalStartDate' => $tools->displayDate($renewalSummary->getStartDate()),
            ]);
        }

        return $this->display(__FILE__, 'views/templates/hook/subscription_renewal.tpl');
    }

    private function renderPaymentStepExpressComponent(): string
    {
        /** @var ExpressComponentAvailabilityService $expressAvailability */
        $expressAvailability = $this->getService(ExpressComponentAvailabilityService::class);

        // The mount point is rendered hidden whenever the component is enabled; the script decides
        // when the cart is ready. A one page checkout never reloads between the steps.
        if (!$expressAvailability->isEnabled() || !$expressAvailability->isPlacementEnabled(Config::EXPRESS_PLACEMENT_PAYMENT)) {
            return '';
        }

        // The one page checkout offers express at the top of the page, so the payment step strip
        // starts hidden there instead of drawing a placeholder that never fills.
        $onePageCheckoutTopStripShown = $this->isCheckoutStripShown(true);

        return $this->renderExpressComponent(
            Config::EXPRESS_PLACEMENT_PAYMENT,
            !$onePageCheckoutTopStripShown && $expressAvailability->isAvailable($this->context->cart),
            (float) $this->context->cart->getOrderTotal(true, Cart::BOTH),
            // Shown from the first paint when the shop asks for its terms; the script hides it
            // once they are ticked, so the strip does not grow when the script starts.
            (bool) Configuration::get('PS_CONDITIONS')
        );
    }

    /**
     * Above the personal information form of the 5 step checkout, for a visitor who has not signed
     * in yet. The native one page checkout has no such step.
     */
    public function hookDisplayPersonalInformationTop(array $params)
    {
        return $this->renderCheckoutExpressComponent(false);
    }

    /**
     * The 5 step checkout shows the strip above the personal information form; the native one page
     * checkout has no such step and offers its own express slot above the form instead
     * (displayExpressCheckout), so exactly one of the two hooks renders it.
     */
    private function renderCheckoutExpressComponent(bool $forOnePageCheckout): string
    {
        if (!$this->isCheckoutStripShown($forOnePageCheckout)) {
            return '';
        }

        /** @var ExpressComponentAvailabilityService $expressAvailability */
        $expressAvailability = $this->getService(ExpressComponentAvailabilityService::class);

        return $this->renderCollectExpressComponent(Config::EXPRESS_PLACEMENT_CHECKOUT, $expressAvailability);
    }

    private function isCheckoutStripShown(bool $forOnePageCheckout): bool
    {
        if ($this->context->controller->php_self !== 'order' || $this->context->customer->isLogged()) {
            return false;
        }

        $isOnePageCheckout = Module::isEnabled('ps_onepagecheckout') && Configuration::get('PS_ONE_PAGE_CHECKOUT_ENABLED');

        if ($forOnePageCheckout !== (bool) $isOnePageCheckout) {
            return false;
        }

        /** @var ExpressComponentAvailabilityService $expressAvailability */
        $expressAvailability = $this->getService(ExpressComponentAvailabilityService::class);

        return $expressAvailability->isEnabled() && $expressAvailability->isPlacementEnabled(Config::EXPRESS_PLACEMENT_CHECKOUT);
    }

    private function renderCollectExpressComponent(string $placement, ExpressComponentAvailabilityService $expressAvailability): string
    {
        /** @var ExpressSessionRequestBuilder $requestBuilder */
        $requestBuilder = $this->getService(ExpressSessionRequestBuilder::class);

        return $this->renderExpressComponent(
            $placement,
            $expressAvailability->isAvailableForCollect($this->context->cart),
            $requestBuilder->getSessionAmount($this->context->cart, true),
            false
        );
    }

    /**
     * @param bool $expected a cart that can already have a session gets the block with a placeholder
     *                       from the first paint, so the buttons replace it in place instead of pushing
     *                       the page down
     */
    private function renderExpressComponent(string $placement, bool $expected, float $amount, bool $termsRequired): string
    {
        $this->context->smarty->assign([
            'mollieExpressPlacement' => $placement,
            'mollieExpressAmount' => TextFormatUtility::formatNumber($amount, Config::API_ROUNDING_PRECISION),
            'mollieExpressCurrency' => $this->context->currency->iso_code,
            'mollieExpressExpected' => $expected,
            'mollieExpressTermsRequired' => $termsRequired,
        ]);

        return $this->display(__FILE__, 'views/templates/hook/express_component.tpl');
    }

    private function isCartExpressComponentShown(ExpressComponentAvailabilityService $expressAvailability): bool
    {
        return $this->context->controller instanceof CartControllerCore
            && $expressAvailability->isEnabled()
            && $expressAvailability->isPlacementEnabled(Config::EXPRESS_PLACEMENT_CART);
    }

    /**
     * The express strip on the cart page brings its own Apple Pay button; Apple Pay Direct next to
     * it would show a second one for the same cart. Direct is still rendered, hidden, because only
     * the browser learns whether Mollie draws the strip (Express may not be activated on the account).
     */
    private function isCartApplePayDirectOnStandby(ExpressComponentAvailabilityService $expressAvailability, bool $isExpressShown): bool
    {
        if (!$isExpressShown || !$expressAvailability->isAvailableForCollect($this->context->cart)) {
            return false;
        }

        $buttons = $expressAvailability->getButtonVisibility();

        return ExpressComponentAvailabilityService::VISIBILITY_AUTOMATIC === ($buttons['applepay'] ?? '');
    }

    /**
     * @throws PrestaShopException
     */
    public function hookActionFrontControllerSetMedia($params)
    {
        /** @var \Mollie\Service\ErrorDisplayService $errorDisplayService */
        $errorDisplayService = $this->getService(\Mollie\Service\ErrorDisplayService::class);

        /** @var PaymentMethodRepositoryInterface $methodRepository */
        $methodRepository = $this->getService(PaymentMethodRepositoryInterface::class);

        /** @var ConfigurationAdapter $configuration */
        $configuration = $this->getService(ConfigurationAdapter::class);

        $controller = $this->context->controller;

        if (
            $controller instanceof CartControllerCore
            || $controller instanceof OrderControllerCore
        ) {
            $errorDisplayService->showCookieError('mollie_payment_canceled_error');
        }

        if ($controller instanceof OrderControllerCore) {
            $this->addSubscriptionRenewalScript();
        }

        if ($controller instanceof ProductControllerCore) {
            $this->context->controller->addJS("{$this->_path}views/js/front/subscription/product.js");
            $this->context->controller->addJqueryPlugin('growl');

            Media::addJsDef([
                'mollieSubAjaxUrl' => $this->context->link->getModuleLink('mollie', 'ajax'),
                'isVersionGreaterOrEqualTo177' => VersionUtility::isPsVersionGreaterOrEqualTo('1.7.7.0'),
            ]);
        }

        /** @var ?MolPaymentMethod $paymentMethod */
        $paymentMethod = $methodRepository->findOneBy(
            [
                'id_method' => Config::MOLLIE_METHOD_ID_APPLE_PAY,
                'live_environment' => (int) $configuration->get(Config::MOLLIE_ENVIRONMENT),
            ]
        );

        if (!$paymentMethod || !$paymentMethod->enabled) {
            return;
        }

        $isApplePayDirectProductEnabled = (int) $configuration->get(Config::MOLLIE_APPLE_PAY_DIRECT_PRODUCT);
        $isApplePayDirectCartEnabled = (int) $configuration->get(Config::MOLLIE_APPLE_PAY_DIRECT_CART);

        $canDisplayInProductPage = $controller instanceof ProductControllerCore && $isApplePayDirectProductEnabled;
        $canDisplayInCartPage = $controller instanceof CartControllerCore && $isApplePayDirectCartEnabled;
        if ($canDisplayInProductPage || $canDisplayInCartPage) {
            $this->context->controller->registerJavascript(
                'mollie-apple-pay-sdk',
                'https://applepay.cdn-apple.com/jsapi/1.latest/apple-pay-sdk.js',
                ['server' => 'remote', 'position' => 'head', 'priority' => 10, 'attributes' => 'defer']
            );
        }

        if (!$canDisplayInProductPage && !$canDisplayInCartPage) {
            return;
        }

        Media::addJsDef([
            'countryCode' => $this->context->country->iso_code,
            'currencyCode' => $this->context->currency->iso_code,
            'totalLabel' => $this->context->shop->name,
            'customerId' => $this->context->customer->id ?? 0,
            'ajaxUrl' => $this->context->link->getModuleLink('mollie', 'applePayDirectAjax'),
            'cartId' => $this->context->cart->id,
            'applePayButtonStyle' => (int) $configuration->get(Config::MOLLIE_APPLE_PAY_DIRECT_STYLE),
            'applePayLocale' => LocaleUtility::getApplePayLocale(),
        ]);

        $this->context->controller->addCSS($this->getPathUri() . 'views/css/front/apple_pay_direct.css');

        if ($controller instanceof ProductControllerCore) {
            $this->registerVersionedScript('mollie-apple-pay-direct-product', 'views/js/front/applePayDirect/applePayDirectProduct.js');
        }

        if ($controller instanceof CartControllerCore) {
            $this->registerVersionedScript('mollie-apple-pay-direct-cart', 'views/js/front/applePayDirect/applePayDirectCart.js');
        }
    }

    /**
     * Registered as a remote URI so a cache buster can be appended, otherwise CDN and browser
     * caches keep serving the previous script against an upgraded ajax contract.
     */
    private function registerVersionedScript(string $id, string $relativePath, int $priority = 80): void
    {
        $this->context->controller->registerJavascript(
            $id,
            $this->getPathUri() . $relativePath . '?v=' . (int) filemtime($this->getLocalPath() . $relativePath),
            ['server' => 'remote', 'position' => 'bottom', 'priority' => $priority]
        );
    }

    /**
     * Add custom JS && CSS to admin controllers.
     */
    public function hookActionAdminControllerSetMedia()
    {
        $currentController = Tools::getValue('controller');

        if ('AdminOrders' === $currentController) {
            Media::addJsDef([
                'mollieHookAjaxUrl' => $this->context->link->getAdminLink('AdminMollieAjax'),
            ]);
            $this->context->controller->addCSS($this->getPathUri() . 'views/css/admin/order-list.css');
            $this->context->controller->addJS($this->getPathUri() . 'views/js/admin/order_list.js');

            if (Tools::isSubmit('addorder') || version_compare(_PS_VERSION_, '1.7.7.0', '>=')) {
                Media::addJsDef([
                    'molliePendingStatus' => Configuration::get(\Mollie\Config\Config::MOLLIE_STATUS_AWAITING),
                    'isPsVersion177' => version_compare(_PS_VERSION_, '1.7.7.0', '>='),
                ]);
                $this->context->controller->addJS($this->getPathUri() . 'views/js/admin/order_add.js');
            }
        }

        if ('AdminOrders' === $currentController && Tools::getValue('id_order')) {
            $orderId = Tools::getValue('id_order');
            $order = new Order($orderId);

            if (Validate::isLoadedObject($order) && $order->module === $this->name) {
                /** @var PaymentMethodRepositoryInterface $paymentMethodRepo */
                $paymentMethodRepo = $this->getService(PaymentMethodRepositoryInterface::class);

                $cartId = Cart::getCartIdByOrderId((int) $orderId);
                $transaction = $paymentMethodRepo->getPaymentBy('cart_id', (string) $cartId);

                if (!empty($transaction)) {
                    $mollieTransactionId = isset($transaction['transaction_id']) ? $transaction['transaction_id'] : null;
                    $mollieApiType = null;
                    if ($mollieTransactionId) {
                        $mollieApiType = TransactionUtility::isOrderTransaction($mollieTransactionId) ? 'orders' : 'payments';
                    }

                    Media::addJsDef([
                        'ajax_url' => $this->context->link->getAdminLink('AdminMollieAjax'),
                        'transaction_id' => $mollieTransactionId,
                        'resource' => $mollieApiType,
                        'order_id' => $orderId,
                        'mollie_payment_method' => isset($transaction['method']) ? $transaction['method'] : null,
                        'orderLines' => $order->getProducts(),
                        'trans' => [
                            'processing' => $this->l('Processing...'),
                            'configurationError' => $this->l('Configuration error'),
                            'refundFullOrderConfirm' => $this->l('Are you sure you want to refund the full order amount? This action cannot be undone.'),
                            'refundPartialConfirm' => $this->l('Are you sure you want to refund %s? This action cannot be undone.'),
                            'refundOrderConfirm' => $this->l('Are you sure you want to refund this order? This action cannot be undone.'),
                            'captureFullOrderConfirm' => $this->l('Are you sure you want to capture the full order amount?'),
                            'capturePartialConfirm' => $this->l('Are you sure you want to capture %1$s of %2$s?'),
                            'capturePartialReleaseConfirm' => $this->l('Are you sure you want to capture %1$s of %2$s? The remaining %3$s will be released and can no longer be captured.'),
                            'capturePaymentConfirm' => $this->l('Are you sure you want to capture this payment?'),
                            'cancelFullOrderConfirm' => $this->l('Are you sure you want to cancel the entire order? This action cannot be undone.'),
                            'cancelOrderLineConfirm' => $this->l('Are you sure you want to cancel this order line? This action cannot be undone.'),
                            'validRefundAmountRequired' => $this->l('Please enter a valid refund amount'),
                            'validCaptureAmountRequired' => $this->l('Please enter a valid capture amount'),
                            'ajaxUrlNotFound' => $this->l('AJAX URL not found'),
                            'actionCompletedSuccessfully' => $this->l('Action completed successfully'),
                            'errorOccurred' => $this->l('An error occurred'),
                            'networkErrorOccurred' => $this->l('Network error occurred'),
                        ],
                    ]);

                    $this->context->controller->addJS($this->getPathUri() . 'views/js/admin/order_info.js');
                    $this->context->controller->addCSS($this->getPathUri() . 'views/css/admin/order_info.css');
                }
            }
        }

        // We are on module configuration page (Settings tab only - general settings)
        // Payment methods are now handled in separate AdminMolliePaymentMethods controller
        if ('AdminMollieSettings' === $currentController) {
            // Old payment methods JS/CSS removed - now handled by AdminMolliePaymentMethodsController with React
        }
    }

    /**
     * @throws PrestaShopException
     * @throws SmartyException
     */
    public function hookDisplayBackOfficeHeader()
    {
        $this->context->controller->addCSS($this->getPathUri() . 'views/css/admin/menu.css');

        $html = '';
        if ($this->context->controller->controller_name === 'AdminOrders') {
            $this->context->smarty->assign([
                'mollieProcessUrl' => $this->context->link->getAdminLink('AdminModules', true) . '&configure=mollie&ajax=1',
                'mollieCheckMethods' => Mollie\Utility\TimeUtility::getCurrentTimeStamp() > ((int) Configuration::get(Mollie\Config\Config::MOLLIE_METHODS_LAST_CHECK) + Mollie\Config\Config::MOLLIE_METHODS_CHECK_INTERVAL),
            ]);
            $html .= $this->display(__FILE__, 'views/templates/admin/ordergrid.tpl');
            if (Tools::isSubmit('addorder') || version_compare(_PS_VERSION_, '1.7.7.0', '>=')) {
                $html .= $this->display($this->getPathUri(), 'views/templates/admin/email_checkbox.tpl');
            }
        }

        return $html;
    }

    /**
     * @param array $params Hook parameters
     *
     * @return string|bool Hook HTML
     *
     * @throws PrestaShopDatabaseException
     * @throws PrestaShopException
     */
    public function hookDisplayAdminOrder($params)
    {
        if (!isset($params['id_order'])) {
            return false;
        }

        $order = new Order((int) $params['id_order']);
        if ($order->module !== $this->name) {
            return false;
        }

        /** @var PaymentMethodRepositoryInterface $paymentMethodRepo */
        $paymentMethodRepo = $this->getService(PaymentMethodRepositoryInterface::class);

        /** @var ShipService $shipService */
        $shipService = $this->getService(ShipService::class);

        /** @var RefundService $refundService */
        $refundService = $this->getService(RefundService::class);

        /** @var CaptureService $captureService */
        $captureService = $this->getService(CaptureService::class);

        /** @var CancelService $cancelService */
        $cancelService = $this->getService(CancelService::class);

        /** @var MollieOrderService $mollieOrderService */
        $mollieOrderService = $this->getService(MollieOrderService::class);

        /** @var LoggerInterface $logger */
        $logger = $this->getService(LoggerInterface::class);

        try {
            $transaction = $paymentMethodRepo->getPaymentBy('cart_id', (string) Cart::getCartIdByOrderId((int) $params['id_order']));

            if (empty($transaction)) {
                $logger->error(sprintf('%s - Transaction not found. Cannot render order info.', self::FILE_NAME), [
                    'id_order' => $params['id_order'],
                ]);

                return false;
            }

            $mollieTransactionId = isset($transaction['transaction_id']) ? $transaction['transaction_id'] : null;

            $mollieApiType = null;

            if ($mollieTransactionId) {
                $mollieApiType = TransactionUtility::isOrderTransaction($mollieTransactionId) ? 'orders' : 'payments';
            }

            $order = new Order($params['id_order']);

            if ($mollieTransactionId) {
                $this->setApiClientForTransaction($mollieTransactionId);
            }

            $bankStatus = isset($transaction['bank_status']) ? $transaction['bank_status'] : null;
            $isUnpaid = in_array($bankStatus, ['created', 'pending', 'expired', 'failed', 'open'], true);
            if ($isUnpaid && $mollieApiType !== 'payments') {
                return false;
            }
            $historyOnly = $isUnpaid;

            if (TransactionUtility::isOrderTransaction($mollieTransactionId)) {
                $mollieApiResource = $this->getApiClient()->orders->get($mollieTransactionId, ['embed' => 'payments']);
            } else {
                $mollieApiResource = $this->getApiClient()->payments->get($mollieTransactionId, ['embed' => 'refunds,captures,chargebacks']); // @phpstan-ignore-line
            }
            $products = $mollieApiResource->lines;

            $paymentHistory = [];
            $paymentStatus = null;
            if ($mollieApiType === 'payments') {
                /** @var PaymentHistoryBuilder $paymentHistoryBuilder */
                $paymentHistoryBuilder = $this->getService(PaymentHistoryBuilder::class);
                // Mollie drops authorizedAt after capture, fall back to the oldest authorized order state
                $authorizedAtFallback = null;
                $authorizedStateId = (int) Configuration::get(Config::MOLLIE_AUTHORIZABLE_PAYMENT_STATUS_AUTHORIZED);
                foreach ($order->getHistory($this->context->language->id) as $historyRow) {
                    if ((int) $historyRow['id_order_state'] === $authorizedStateId) {
                        $authorizedAtFallback = $historyRow['date_add'];
                    }
                }
                $paymentHistory = $paymentHistoryBuilder->build($mollieApiResource, $authorizedAtFallback);
                $paymentStatus = isset($mollieApiResource->status) ? (string) $mollieApiResource->status : null;
                // The DB bank_status lags behind until the webhook lands, the API status is the truth
                if ($paymentStatus !== null) {
                    $historyOnly = in_array($paymentStatus, ['open', 'pending', 'expired', 'failed'], true);
                }
            }

            // Deep link to this exact payment/order in the Mollie dashboard, taken straight from the
            // API response so it always points at the correct organization and environment.
            $mollieDashboardUrl = isset($mollieApiResource->_links->dashboard->href)
                ? $mollieApiResource->_links->dashboard->href
                : null;

            $mollieLogoPath = $this->getMollieLogoPath();

            $refundableAmount = $mollieOrderService->getRefundableAmount($mollieTransactionId);
            $capturableAmount = $captureService->getCapturableAmount($mollieTransactionId);

            $isRefunded = $refundService->isRefunded($mollieTransactionId, (float) $order->total_paid);
            $isCaptured = $captureService->isCaptured($mollieTransactionId);
            $isShipped = $shipService->isShipped($mollieTransactionId, $products);
            $isCanceled = $cancelService->isCanceled($mollieTransactionId);

            if ($mollieApiType === 'payments' && $products) {
                $hasDiscount = false;
                foreach ($products as $line) {
                    if ((isset($line->description) && $line->description === 'Discount')
                        || (float) $line->totalAmount->value < 0
                    ) {
                        $hasDiscount = true;
                        break;
                    }
                }

                $captureAmounts = $captureService->getCapturedAmounts($mollieTransactionId);
                $refundAmounts = $refundService->getRefundedAmounts($mollieTransactionId);
                foreach ($products as $line) {
                    $line->mollieLineCaptured = false;
                    $line->mollieLineRefunded = false;
                    $lineTotal = (float) $line->totalAmount->value;
                    foreach ($captureAmounts as $capIdx => $capAmount) {
                        if (abs($capAmount - $lineTotal) < 0.005) {
                            $line->mollieLineCaptured = true;
                            unset($captureAmounts[$capIdx]);
                            break;
                        }
                    }
                    foreach ($refundAmounts as $refIdx => $refAmount) {
                        if (abs($refAmount - $lineTotal) < 0.005) {
                            $line->mollieLineRefunded = true;
                            unset($refundAmounts[$refIdx]);
                            break;
                        }
                    }
                    $line->mollieCanCapture = !$isCaptured
                        && !$hasDiscount
                        && !$line->mollieLineCaptured
                        && $lineTotal <= ((float) $capturableAmount + 0.005);
                    $line->mollieCanRefund = !$hasDiscount
                        && $line->mollieLineCaptured
                        && !$line->mollieLineRefunded
                        && $lineTotal <= ((float) $refundableAmount + 0.005);
                }
            }

            $lineActions = [];
            if ($mollieApiType === 'orders' && $products) {
                foreach ($products as $line) {
                    $isNonActionable = in_array($line->type, ['discount'], true);
                    $isNonShippable = in_array($line->type, ['discount', 'shipping_fee', 'surcharge'], true);
                    $fullyRefunded = (int) $line->quantityRefunded >= (int) $line->quantity;

                    $lineActions[$line->id] = [
                        'canShip' => !$isNonShippable && (int) $line->shippableQuantity > 0 && !$fullyRefunded,
                        'canCancel' => !$isNonActionable && (int) $line->cancelableQuantity > 0 && !$fullyRefunded,
                        'canRefund' => !$isNonActionable && (int) $line->refundableQuantity > 0,
                        'shippableQuantity' => (int) $line->shippableQuantity,
                        'cancelableQuantity' => (int) $line->cancelableQuantity,
                        'refundableQuantity' => (int) $line->refundableQuantity,
                    ];
                }
            }

            $isAuthorizablePayment = isset($transaction['method'])
                && in_array($transaction['method'], Config::AUTHORIZABLE_PAYMENTS, true);
            $hasAnyShipment = $mollieApiType === 'orders'
                ? $shipService->hasAnyShipment($mollieTransactionId, $products)
                : false;

            $shippingAmount = 0.0;
            $shippingRefunded = false;
            $discounts = [];
            $paymentFee = null;
            if ($mollieApiType === 'payments') {
                // Refunds were embedded in the payment fetched above, no second round trip
                $embeddedRefunds = isset($mollieApiResource->_embedded->refunds) && is_array($mollieApiResource->_embedded->refunds)
                    ? $mollieApiResource->_embedded->refunds
                    : [];
                $refundedByDetail = [];
                foreach ($embeddedRefunds as $refund) {
                    $meta = $refund->metadata;
                    if (is_string($meta)) {
                        $meta = json_decode($meta);
                    }
                    if (is_object($meta) && isset($meta->id_order_detail)) {
                        $detailId = (int) $meta->id_order_detail;
                        $qty = isset($meta->quantity) ? (int) $meta->quantity : 0;
                        $refundedByDetail[$detailId] = ($refundedByDetail[$detailId] ?? 0) + $qty;
                    }
                    if (is_object($meta) && isset($meta->refund_type) && $meta->refund_type === 'shipping') {
                        $shippingRefunded = true;
                    }
                }
                $shippingAmount = (float) $order->total_shipping_tax_incl;

                $products = [];
                foreach ($order->getProducts() as $psProduct) {
                    $detailId = (int) $psProduct['id_order_detail'];
                    $qty = (int) $psProduct['product_quantity'];
                    $unitPrice = (float) $psProduct['unit_price_tax_incl'];
                    $refundedQty = (int) ($refundedByDetail[$detailId] ?? 0);
                    $remainingQty = max(0, $qty - $refundedQty);

                    $row = new stdClass();
                    $row->id = $detailId;
                    $row->description = (string) $psProduct['product_name'];
                    $row->quantity = $qty;
                    $row->quantityRefunded = $refundedQty;
                    $row->totalAmount = (object) ['value' => number_format($unitPrice * $qty, 2, '.', '')];
                    $row->unitPrice = number_format($unitPrice, 2, '.', '');
                    $products[] = $row;

                    $lineActions[$detailId] = [
                        'canRefund' => !$isRefunded && $remainingQty > 0 && $refundableAmount > 0,
                        'refundableQuantity' => $remainingQty,
                        'unitPrice' => $unitPrice,
                    ];
                }

                foreach ($order->getCartRules() as $orderCartRule) {
                    if ((float) $orderCartRule['value'] <= 0) {
                        continue;
                    }

                    $discounts[] = [
                        'name' => (string) $orderCartRule['name'],
                        'amount' => number_format(-(float) $orderCartRule['value'], 2, '.', ''),
                    ];
                }

                /** @var MolOrderPaymentFeeRepositoryInterface $molOrderPaymentFeeRepository */
                $molOrderPaymentFeeRepository = $this->getService(MolOrderPaymentFeeRepositoryInterface::class);
                /** @var MolOrderPaymentFee|null $molOrderPaymentFee */
                $molOrderPaymentFee = $molOrderPaymentFeeRepository->findOneBy(['id_order' => (int) $order->id]);
                $feeTaxIncl = $molOrderPaymentFee ? round((float) $molOrderPaymentFee->fee_tax_incl, 2) : 0.0;
                if (0.0 !== $feeTaxIncl) {
                    $paymentFee = number_format($feeTaxIncl, 2, '.', '');
                }
            }

            $canShipAny = false;
            $canCancelAny = false;
            $canRefundAny = false;
            if ($mollieApiType === 'orders' && empty($lineActions)) {
                $canShipAny = !$isShipped && !$isCanceled;
                $canCancelAny = !$isCanceled && !$isShipped;
                $canRefundAny = !$isRefunded && !$isCanceled && $refundableAmount > 0;
            } else {
                foreach ($lineActions as $actions) {
                    if (!empty($actions['canShip'])) {
                        $canShipAny = true;
                    }
                    if (!empty($actions['canCancel'])) {
                        $canCancelAny = true;
                    }
                    if (!empty($actions['canRefund'])) {
                        $canRefundAny = true;
                    }
                }
            }

            $historyLabels = [
                'created' => $this->l('Created'),
                'authorized' => $this->l('Authorized'),
                'paid' => $this->l('Paid'),
                'captured' => $this->l('Captured'),
                'released' => $this->l('Released'),
                'refunded' => $this->l('Refund'),
                'chargeback' => $this->l('Chargeback'),
                'chargeback_reversed' => $this->l('Chargeback reversed'),
                'canceled' => $this->l('Canceled'),
                'expired' => $this->l('Expired'),
                'failed' => $this->l('Failed'),
            ];
            $historyDetailLabels = [
                'method' => $this->l('Payment method'),
                'expires_at' => $this->l('Expires at'),
                'due_date' => $this->l('Due date'),
                'capture_before' => $this->l('Capture before'),
                'capture_mode' => $this->l('Capture mode'),
                'settlement_amount' => $this->l('Settlement amount'),
                'reason' => $this->l('Reason'),
            ];
            $statusLabels = [
                'open' => $this->l('Open'),
                'pending' => $this->l('Pending'),
                'authorized' => $this->l('Authorized'),
                'paid' => $this->l('Paid'),
                'canceled' => $this->l('Canceled'),
                'expired' => $this->l('Expired'),
                'failed' => $this->l('Failed'),
                'refunded' => $this->l('Refunded'),
                'queued' => $this->l('Queued'),
                'processing' => $this->l('Processing'),
                'succeeded' => $this->l('Paid'),
            ];

            $this->context->smarty->assign([
                'order_reference' => $order->reference,
                'refundable_amount' => $refundableAmount,
                'capturable_amount' => $capturableAmount,
                'products' => $products,
                'lineActions' => $lineActions,
                'mollie_logo_path' => $mollieLogoPath,
                'mollie_transaction_id' => $mollieTransactionId,
                'mollie_api_type' => $mollieApiType,
                'mollie_dashboard_url' => $mollieDashboardUrl,
                'isRefunded' => $isRefunded,
                'isCaptured' => $isCaptured,
                'isShipped' => $isShipped,
                'isCanceled' => $isCanceled,
                'isAuthorizablePayment' => $isAuthorizablePayment,
                'hasAnyShipment' => $hasAnyShipment,
                'shipping_amount' => number_format($shippingAmount, 2, '.', ''),
                'discounts' => $discounts,
                'payment_fee' => $paymentFee,
                'shipping_refunded' => $shippingRefunded,
                'canShipAny' => $canShipAny,
                'canCancelAny' => $canCancelAny,
                'canRefundAny' => $canRefundAny,
                'payment_history' => $paymentHistory,
                'payment_status' => $paymentStatus,
                'history_only' => $historyOnly,
                'history_labels' => $historyLabels,
                'history_detail_labels' => $historyDetailLabels,
                'status_labels' => $statusLabels,
            ]);

            return $this->display($this->getPathUri(), 'views/templates/hook/order_info.tpl');
        } catch (\Throwable $e) {
            $logger->error(sprintf('%s - Error while rendering admin order info', self::FILE_NAME), [
                'exceptions' => ExceptionUtility::getExceptions($e),
            ]);

            return false;
        }
    }

    /**
     * PS 8.0+ only, 1.7 does not have this hook.
     *
     * @param array{paymentOptions: array<string, array>} $params
     */
    public function hookActionPresentPaymentOptions(array $params): void
    {
        /** @var SubscriptionPaymentOptionsHandler $subscriptionPaymentOptionsHandler */
        $subscriptionPaymentOptionsHandler = $this->getService(SubscriptionPaymentOptionsHandler::class);

        $params['paymentOptions'] = $subscriptionPaymentOptionsHandler->handle($params['paymentOptions'], $this->context->cart);
    }

    /**
     * @param array $params
     *
     * @return array|null
     *
     * @throws PrestaShopDatabaseException
     * @throws PrestaShopException
     */
    public function hookPaymentOptions($params)
    {
        if (version_compare(_PS_VERSION_, '1.7.0.0', '<')) {
            return [];
        }

        /** @var SubscriptionRenewalSummaryProvider $renewalSummaryProvider */
        $renewalSummaryProvider = $this->getService(SubscriptionRenewalSummaryProvider::class);

        if (!$renewalSummaryProvider->isRenewable($this->context->cart)) {
            return [];
        }

        $paymentOptions = [];

        /** @var PaymentMethodRepositoryInterface $paymentMethodRepository */
        $paymentMethodRepository = $this->getService(PaymentMethodRepositoryInterface::class);

        /** @var \Mollie\Handler\PaymentOption\PaymentOptionHandlerInterface $paymentOptionsHandler */
        $paymentOptionsHandler = $this->getService(\Mollie\Handler\PaymentOption\PaymentOptionHandlerInterface::class);

        /** @var \Mollie\Service\PaymentMethodService $paymentMethodService */
        $paymentMethodService = $this->getService(\Mollie\Service\PaymentMethodService::class);

        /** @var LoggerInterface $logger */
        $logger = $this->getService(LoggerInterface::class);

        $methods = $paymentMethodService->getMethodsForCheckout();

        foreach ($methods as $method) {
            /** @var MolPaymentMethod|null $paymentMethod */
            $paymentMethod = $paymentMethodRepository->findOneBy(['id_payment_method' => (int) $method['id_payment_method']]);

            if (!$paymentMethod) {
                continue;
            }

            $paymentMethod->method_name = $method['method_name'];

            try {
                $paymentOptions[] = $paymentOptionsHandler->handle($paymentMethod);
            } catch (Exception $exception) {
                $logger->error(sprintf('%s - Error while handling payment options', self::FILE_NAME), [
                    'exceptions' => ExceptionUtility::getExceptions($exception),
                ]);
            }
        }

        return $paymentOptions;
    }

    /**
     * @param array{order?: Order} $params
     *
     * @return string
     *
     * @throws PrestaShopDatabaseException
     * @throws PrestaShopException
     */
    public function hookDisplayOrderConfirmation(array $params = [])
    {
        /** @var PaymentMethodRepositoryInterface $paymentMethodRepo */
        $paymentMethodRepo = $this->getService(PaymentMethodRepositoryInterface::class);

        $payment = $paymentMethodRepo->getPaymentBy('cart_id', (string) Tools::getValue('id_cart'));

        if (!$payment) {
            return '';
        }

        if ($payment['method'] === Config::PAY_BY_BANK
            && in_array($payment['bank_status'], [\Mollie\Api\Types\PaymentStatus::STATUS_OPEN, \Mollie\Api\Types\PaymentStatus::STATUS_PENDING], true)
        ) {
            /** @var \Mollie\Service\PayByBankCancellationService $payByBankService */
            $payByBankService = $this->getService(\Mollie\Service\PayByBankCancellationService::class);

            $order = $params['order'] ?? null;

            if (!$order instanceof Order || !$payByBankService->belongsToOrder($payment, $order)) {
                return '';
            }

            $mollieStatus = $payByBankService->getActualMollieStatus($payment['transaction_id']);

            if ($payByBankService->shouldCancelPayment($mollieStatus)) {
                $payByBankService->cancelOrderAndRestoreCart(
                    (int) $payment['cart_id'],
                    $order,
                    $payment['transaction_id'],
                    $payByBankService->resolveCancelStatus($mollieStatus)
                );

                $this->context->cookie->__set('mollie_payment_canceled_error', json_encode([
                    $this->l('Your payment was not successful. Please try again.'),
                ]));

                Tools::redirect($this->context->link->getPageLink(
                    'order',
                    true,
                    $this->context->language->id,
                    [
                        'step' => 'payment',
                    ]
                ));

                return '';
            }
        }

        $isPaid = \Mollie\Api\Types\PaymentStatus::STATUS_PAID == $payment['bank_status'];
        $isAuthorized = \Mollie\Api\Types\PaymentStatus::STATUS_AUTHORIZED == $payment['bank_status'];

        if (($isPaid || $isAuthorized)) {
            $this->context->smarty->assign('okMessage', $this->l('Thank you. We received your payment.'));

            return $this->display(__FILE__, 'ok.tpl');
        }

        return '';
    }

    /**
     * actionOrderStatusUpdate hook.
     *
     * @throws PrestaShopDatabaseException
     * @throws PrestaShopException
     *
     * @since 3.3.0
     */
    public function hookActionOrderStatusUpdate(array $params): void
    {
        if (!isset($params['newOrderStatus'], $params['id_order'])) {
            return;
        }

        if ($params['newOrderStatus'] instanceof OrderState) {
            $orderStatus = $params['newOrderStatus'];
        } else {
            $orderStatus = new OrderState((int) $params['newOrderStatus']);
        }

        $order = new Order($params['id_order']);

        /** @var LoggerInterface $logger */
        $logger = $this->getService(LoggerInterface::class);

        if (!Validate::isLoadedObject($orderStatus)) {
            $logger->debug(sprintf('%s - Order status not found', self::FILE_NAME), [
                'order_status' => $params['newOrderStatus'],
                'id_order' => $params['id_order'],
            ]);

            return;
        }

        if (!Validate::isLoadedObject($order)) {
            $logger->debug(sprintf('%s - Order not found', self::FILE_NAME), [
                'id_order' => $params['id_order'],
            ]);

            return;
        }

        if ($order->module !== $this->name) {
            $logger->debug(sprintf('%s - Module name does not match', self::FILE_NAME), [
                'module' => $order->module,
                'expected_module' => $this->name,
            ]);

            return;
        }

        /** @var PaymentMethodRepositoryInterface $paymentMethodRepository */
        $paymentMethodRepository = $this->getService(PaymentMethodRepositoryInterface::class);
        $payment = $paymentMethodRepository->getPaymentBy('order_id', (string) $order->id);

        if (!empty($payment['transaction_id'])) {
            $this->setApiClientForTransaction((string) $payment['transaction_id']);
        }

        if (!$this->getApiClient()) {
            $logger->debug(sprintf('%s - API client not found', self::FILE_NAME));

            return;
        }

        /** @var IsPaymentInformationAvailable $isPaymentInformationAvailable */
        $isPaymentInformationAvailable = $this->getService(IsPaymentInformationAvailable::class);

        if (!$isPaymentInformationAvailable->verify((int) $order->id)) {
            $logger->debug(sprintf('%s - Payment information not available', self::FILE_NAME), [
                'id_order' => $order->id,
            ]);

            return;
        }

        $paidStatusId = (int) Configuration::get(Config::MOLLIE_STATUS_PAID);
        $authorizedStatusId = (int) Configuration::get(Config::MOLLIE_AUTHORIZABLE_PAYMENT_STATUS_AUTHORIZED);

        if ((int) $orderStatus->id === $paidStatusId || (int) $orderStatus->id === $authorizedStatusId) {
            /** @var SegmentOrderStatusHandler $segmentOrderStatusHandler */
            $segmentOrderStatusHandler = $this->getService(SegmentOrderStatusHandler::class);
            $segmentOrderStatusHandler->trackFirstPaymentCompleted($order);
        }

        /** @var ShipmentSenderHandlerInterface $shipmentSenderHandler */
        $shipmentSenderHandler = $this->getService(ShipmentSenderHandlerInterface::class);

        /** @var ExceptionService $exceptionService */
        $exceptionService = $this->getService(ExceptionService::class);

        /** @var LoggerInterface $logger */
        $logger = $this->getService(LoggerInterface::class);

        try {
            $shipmentSenderHandler->handleShipmentSender($this->getApiClient(), $order, $orderStatus);
        } catch (ShipmentCannotBeSentException $exception) {
            $logger->error(sprintf('%s - Cannot handle shipment', self::FILE_NAME), [
                'exceptions' => ExceptionUtility::getExceptions($exception),
            ]);

            return;
        } catch (ApiException $exception) {
            $logger->error(sprintf('%s - Cannot handle shipment due API failure', self::FILE_NAME), [
                'exceptions' => ExceptionUtility::getExceptions($exception),
            ]);

            return;
        }

        try {
            /** @var \Mollie\Service\AutoCaptureService $autoCaptureService */
            $autoCaptureService = $this->getService(\Mollie\Service\AutoCaptureService::class);
            $autoCaptureService->handleAutoCaptureOnStatusChange(
                (int) $order->id,
                (int) $orderStatus->id
            );
        } catch (\Throwable $exception) {
            $logger->error(sprintf('%s - Auto-capture failed', self::FILE_NAME), [
                'exceptions' => ExceptionUtility::getExceptions($exception),
            ]);
        }
    }

    /**
     * @param array $params
     *
     * @return bool
     */
    public function hookActionEmailSendBefore($params)
    {
        if (!isset($params['cart']->id)) {
            return true;
        }

        $cart = new Cart($params['cart']->id);
        $orderId = Order::getIdByCartId($cart->id);
        $order = new Order($orderId);

        /** @var LoggerInterface $logger */
        $logger = $this->getService(LoggerInterface::class);

        if (!Validate::isLoadedObject($order)) {
            $logger->debug(sprintf('%s - Order not found', self::FILE_NAME), [
                'id_order' => $orderId,
            ]);

            return true;
        }

        if ($order->module !== $this->name) {
            $logger->debug(sprintf('%s - Module name does not match', self::FILE_NAME), [
                'module' => $order->module,
                'expected_module' => $this->name,
            ]);

            return true;
        }

        /** @var \Mollie\Validator\OrderConfMailValidator $orderConfMailValidator */
        $orderConfMailValidator = $this->getService(\Mollie\Validator\OrderConfMailValidator::class);

        /** @var string $template */
        $template = $params['template'];

        if (
            'order_conf' === $template ||
            'account' === $template ||
            'backoffice_order' === $template ||
            'contact_form' === $template ||
            'credit_slip' === $template ||
            'in_transit' === $template ||
            'order_changed' === $template ||
            'order_merchant_comment' === $template ||
            'order_return_state' === $template ||
            'cheque' === $template ||
            'payment' === $template ||
            'preparation' === $template ||
            'shipped' === $template ||
            'order_canceled' === $template ||
            'payment_error' === $template ||
            'outofstock' === $template ||
            'bankwire' === $template ||
            'refund' === $template
        ) {
            /** @var MolOrderPaymentFeeRepositoryInterface $molOrderPaymentFeeRepository */
            $molOrderPaymentFeeRepository = $this->getService(MolOrderPaymentFeeRepositoryInterface::class);

            $orderCurrency = new Currency($order->id_currency);

            /** @var MolOrderPaymentFee|null $molOrderPaymentFee */
            $molOrderPaymentFee = $molOrderPaymentFeeRepository->findOneBy([
                'id_order' => (int) $order->id,
            ]);

            /**
             * NOTE: Locale in context is set at init() method but in this case init() doesn't always get executed first.
             */
            /** @var Repository $localeRepo */
            $localeRepo = $this->get('prestashop.core.localization.locale.repository');

            /**
             * NOTE: context language is set based on customer/employee context
             */
            $locale = $localeRepo->getLocale($this->context->language->getLocale());

            if (!$molOrderPaymentFee) {
                $orderFee = $locale->formatPrice(
                    0,
                    $orderCurrency->iso_code
                );
            } else {
                $orderFee = $locale->formatPrice(
                    $molOrderPaymentFee->fee_tax_incl,
                    $orderCurrency->iso_code
                );
            }

            $params['templateVars']['{payment_fee}'] = $orderFee;
        }

        if ('order_conf' === $template) {
            return $orderConfMailValidator->validate((int) $order->current_state);
        }

        return true;
    }

    public function hookDisplayPDFInvoice($params): string
    {
        if (!isset($params['object'])) {
            return '';
        }

        if (!$params['object'] instanceof OrderInvoice) {
            return '';
        }

        $order = $params['object']->getOrder();

        if ($order->module !== $this->name) {
            return '';
        }

        $localeRepo = $this->get('prestashop.core.localization.locale.repository');

        if (!$localeRepo) {
            return '';
        }

        /**
         * NOTE: context language is set based on customer/employee context
         */
        $locale = $localeRepo->getLocale($this->context->language->getLocale());

        /** @var \Mollie\Builder\InvoicePdfTemplateBuilder $invoiceTemplateBuilder */
        $invoiceTemplateBuilder = $this->getService(\Mollie\Builder\InvoicePdfTemplateBuilder::class);

        $templateParams = $invoiceTemplateBuilder
            ->setOrder($order)
            ->setLocale($locale)
            ->buildParams();

        if (empty($templateParams)) {
            return '';
        }

        $this->context->smarty->assign($templateParams);

        return $this->context->smarty->fetch(
            $this->getLocalPath() . 'views/templates/admin/invoice_fee.tpl'
        );
    }

    /**
     * @return array
     *
     * Returns tab structure - duplicate pattern for sidebar + horizontal visibility
     */
    public function getTabs()
    {
        return [
            [
                'name' => $this->l('AJAX', __CLASS__),
                'class_name' => self::ADMIN_MOLLIE_AJAX_CONTROLLER,
                'parent_class_name' => self::ADMIN_MOLLIE_CONTROLLER,
                'module_tab' => true,
                'visible' => false,
            ],
            [
                'name' => 'parent',
                'class_name' => self::ADMIN_MOLLIE_TAB_CONTROLLER,
                'parent_class_name' => self::ADMIN_MOLLIE_CONTROLLER,
                'visible' => false,
            ],
            // API Configuration - sidebar entry (parent)
            [
                'name' => $this->getTabTranslations('API Configuration'),
                'class_name' => 'AdminMollieAuthenticationParent',
                'parent_class_name' => self::ADMIN_MOLLIE_CONTROLLER,
            ],
            // API Configuration - horizontal tab (child)
            [
                'name' => $this->getTabTranslations('API Configuration'),
                'class_name' => self::ADMIN_MOLLIE_AUTHENTICATION_CONTROLLER,
                'parent_class_name' => self::ADMIN_MOLLIE_TAB_CONTROLLER,
            ],
            // Payment Methods - sidebar entry (parent)
            [
                'name' => $this->getTabTranslations('Payment Methods'),
                'class_name' => 'AdminMolliePaymentMethodsParent',
                'parent_class_name' => self::ADMIN_MOLLIE_CONTROLLER,
            ],
            // Payment Methods - horizontal tab (child)
            [
                'name' => $this->getTabTranslations('Payment Methods'),
                'class_name' => self::ADMIN_MOLLIE_PAYMENT_METHODS_CONTROLLER,
                'parent_class_name' => self::ADMIN_MOLLIE_TAB_CONTROLLER,
            ],
            // Advanced Settings - sidebar entry (parent)
            [
                'name' => $this->getTabTranslations('Advanced Settings'),
                'class_name' => 'AdminMollieAdvancedSettingsParent',
                'parent_class_name' => self::ADMIN_MOLLIE_CONTROLLER,
            ],
            // Advanced Settings - horizontal tab (child)
            [
                'name' => $this->getTabTranslations('Advanced Settings'),
                'class_name' => 'AdminMollieAdvancedSettings',
                'parent_class_name' => self::ADMIN_MOLLIE_TAB_CONTROLLER,
            ],
            // Subscriptions - sidebar entry (parent)
            [
                'name' => $this->getTabTranslations('Subscriptions'),
                'class_name' => self::ADMIN_MOLLIE_SUBSCRIPTION_ORDERS_PARENT_CONTROLLER,
                'parent_class_name' => self::ADMIN_MOLLIE_CONTROLLER,
            ],
            // Subscriptions - horizontal tab (child)
            [
                'name' => $this->getTabTranslations('Subscriptions'),
                'class_name' => self::ADMIN_MOLLIE_SUBSCRIPTION_ORDERS_CONTROLLER,
                'parent_class_name' => self::ADMIN_MOLLIE_TAB_CONTROLLER,
            ],
            // Logs - sidebar entry (parent)
            [
                'name' => $this->getTabTranslations('Logs'),
                'class_name' => self::ADMIN_MOLLIE_LOGS_PARENT_CONTROLLER,
                'parent_class_name' => self::ADMIN_MOLLIE_CONTROLLER,
                'module_tab' => true,
            ],
            // Logs - horizontal tab (child)
            [
                'name' => $this->getTabTranslations('Logs'),
                'class_name' => self::ADMIN_MOLLIE_LOGS_CONTROLLER,
                'parent_class_name' => self::ADMIN_MOLLIE_TAB_CONTROLLER,
                'module_tab' => true,
            ],
            // Payment overview - sidebar entry (parent)
            [
                'name' => $this->getTabTranslations('Payment overview'),
                'class_name' => self::ADMIN_MOLLIE_PAYMENT_OVERVIEW_PARENT_CONTROLLER,
                'parent_class_name' => self::ADMIN_MOLLIE_CONTROLLER,
                'module_tab' => true,
            ],
            // Payment overview - horizontal tab (child)
            [
                'name' => $this->getTabTranslations('Payment overview'),
                'class_name' => self::ADMIN_MOLLIE_PAYMENT_OVERVIEW_CONTROLLER,
                'parent_class_name' => self::ADMIN_MOLLIE_TAB_CONTROLLER,
                'module_tab' => true,
            ],
        ];
    }

    /**
     * Returns tab name translations for all installed languages.
     * PrestaShop uses this array (keyed by ISO code) to set ps_tab_lang entries.
     *
     * @param string $englishName
     *
     * @return array
     */
    private function getTabTranslations($englishName)
    {
        return TabTranslationUtility::getTabNames($this, $englishName);
    }

    public function hookActionAdminOrdersListingFieldsModifier($params)
    {
        if (isset($params['select'])) {
            $params['select'] = rtrim($params['select'], ' ,') . ' ,mol.`transaction_id`';
        }
        if (isset($params['join'])) {
            $params['join'] .= ' LEFT JOIN `' . _DB_PREFIX_ . 'mollie_payments` mol ON mol.`cart_id` = a.`id_cart` AND mol.order_id > 0';
        }
        $params['fields']['order_id'] = [
            'title' => $this->l('Payment link'),
            'align' => 'text-center',
            'class' => 'fixed-width-xs',
            'orderby' => false,
            'search' => false,
            'remove_onclick' => true,
            'callback_object' => 'mollie',
            'callback' => 'resendOrderPaymentLink',
        ];
    }

    public function hookActionOrderGridDefinitionModifier(array $params)
    {
        if (\Configuration::get(\Mollie\Config\Config::MOLLIE_SHOW_RESEND_PAYMENT_LINK) === \Mollie\Config\Config::HIDE_RESENT_LINK) {
            return;
        }

        /** @var \Mollie\Grid\Definition\Modifier\OrderGridDefinitionModifier $orderGridDefinitionModifier */
        $orderGridDefinitionModifier = $this->getService(\Mollie\Grid\Definition\Modifier\OrderGridDefinitionModifier::class);
        $gridDefinition = $params['definition'];

        $orderGridDefinitionModifier->modify($gridDefinition);
    }

    public function hookActionOrderGridQueryBuilderModifier(array $params)
    {
        /** @var \Mollie\Grid\Query\Modifier\OrderGridQueryModifier $orderGridQueryModifier */
        $orderGridQueryModifier = $this->getService(\Mollie\Grid\Query\Modifier\OrderGridQueryModifier::class);
        $searchQueryBuilder = $params['search_query_builder'];

        $orderGridQueryModifier->modify($searchQueryBuilder);
    }

    public function hookActionValidateOrder($params)
    {
        if (!isset($this->context->controller) || 'admin' !== $this->context->controller->controller_type) {
            return;
        }

        $apiClient = $this->getApiClient();

        if (!$apiClient) {
            return;
        }

        //NOTE as mollie-email-send is only in manual order creation in backoffice this should work only when mollie payment is chosen.
        if (
            !empty(Tools::getValue('mollie-email-send')) &&
            $params['order']->module === $this->name
        ) {
            $cartId = $params['cart']->id;
            $totalPaid = strval($params['order']->total_paid);
            $currency = $params['currency']->iso_code;
            $customerKey = $params['customer']->secure_key;
            $orderReference = $params['order']->reference;
            $orderPayment = $params['order']->payment;
            $orderId = $params['order']->id;

            /** @var \Mollie\Service\PaymentMethodService $paymentMethodService */
            $paymentMethodService = $this->getService(\Mollie\Service\PaymentMethodService::class);

            $paymentMethodObj = new MolPaymentMethod();

            $paymentData = $paymentMethodService->getPaymentData(
                $totalPaid,
                $currency,
                '',
                $cartId,
                $customerKey,
                $paymentMethodObj,
                $orderReference
            );

            $newPayment = $apiClient->payments->create($paymentData->jsonSerialize());

            /** @var PaymentMethodRepositoryInterface $paymentMethodRepository */
            $paymentMethodRepository = $this->getService(PaymentMethodRepositoryInterface::class);

            /** @var \Mollie\Service\Api\MollieApiClientProvider $clientProvider */
            $clientProvider = $this->getService(\Mollie\Service\Api\MollieApiClientProvider::class);
            $apiKeyRef = $clientProvider->resolveApiKeyRefForShop((int) $params['order']->id_shop);

            $paymentMethodRepository->addOpenStatusPayment(
                $cartId,
                $orderPayment,
                $newPayment->id,
                $orderId,
                $orderReference,
                $apiKeyRef
            );

            $sendMolliePaymentMail = Tools::getValue('mollie-email-send');

            if ('on' === $sendMolliePaymentMail) {
                /** @var \Mollie\Service\MolliePaymentMailService $molliePaymentMailService */
                $molliePaymentMailService = $this->getService(\Mollie\Service\MolliePaymentMailService::class);

                $molliePaymentMailService->sendSecondChanceMail($orderId);
            }
        }
    }

    public function hookActionObjectOrderPaymentAddAfter($params)
    {
        /** @var OrderPayment $orderPayment */
        $orderPayment = $params['object'];

        /** @var PaymentMethodRepositoryInterface $paymentMethodRepo */
        $paymentMethodRepo = $this->getService(PaymentMethodRepositoryInterface::class);

        $orders = Order::getByReference($orderPayment->order_reference);

        /** @var Order $order */
        $order = $orders->getFirst();

        if (!Validate::isLoadedObject($order)) {
            return;
        }

        if ($order->module !== $this->name) {
            return;
        }

        $mollieOrder = $paymentMethodRepo->getPaymentBy('cart_id', $order->id_cart);

        if (!$mollieOrder) {
            return;
        }

        /** @var \Mollie\Service\PaymentMethodService $paymentMethodService */
        $paymentMethodService = $this->getService(\Mollie\Service\PaymentMethodService::class);

        // The order label is already resolved, including the wallet a card payment was settled with.
        $orderPayment->payment_method = $order->payment ?: $paymentMethodService->getMethodName($mollieOrder['method']);
        $orderPayment->update();
    }

    public function hookDisplayProductActions($params)
    {
        if (VersionUtility::isPsVersionGreaterOrEqualTo('1.7.6.0')) {
            return $this->display(__FILE__, 'views/templates/front/apple_pay_direct.tpl');
        }

        return '';
    }

    public function hookDisplayExpressCheckout($params)
    {
        // The one page checkout calls this hook above its form and draws an "or" separator under
        // any output, so the order page gets the express strip or nothing, never the Apple Pay
        // Direct mount point whose script only loads on the cart and product pages.
        if ($this->context->controller->php_self === 'order') {
            return $this->renderCheckoutExpressComponent(true);
        }

        /** @var ExpressComponentAvailabilityService $expressAvailability */
        $expressAvailability = $this->getService(ExpressComponentAvailabilityService::class);

        $expressComponent = '';
        $isExpressShown = $this->isCartExpressComponentShown($expressAvailability);

        if ($isExpressShown) {
            $expressComponent = $this->renderCollectExpressComponent(Config::EXPRESS_PLACEMENT_CART, $expressAvailability);
        }

        $this->context->smarty->assign('mollieApplePayDirectStandby', $this->isCartApplePayDirectOnStandby($expressAvailability, $isExpressShown));

        return $expressComponent . $this->display(__FILE__, 'views/templates/front/apple_pay_direct.tpl');
    }

    public function hookDisplayProductAdditionalInfo()
    {
        if (VersionUtility::isPsVersionGreaterOrEqualTo('1.7.6.0')) {
            return $this->display(__FILE__, 'views/templates/front/apple_pay_direct.tpl');
        }

        /** @var LoggerInterface $logger */
        $logger = $this->getService(LoggerInterface::class);

        $logger->debug('Unable to show Apple Pay due to PrestaShop version incompatibility', [
            'ps_version' => _PS_VERSION_,
            'min_req_version' => '1.7.6.0',
        ]);

        return '';
    }

    public function hookActionCartUpdateQuantityBefore($params): void
    {
        /** @var CanProductBeAddedToCartValidator $canProductBeAddedToCartValidator */
        $canProductBeAddedToCartValidator = $this->getService(CanProductBeAddedToCartValidator::class);

        try {
            $canProductBeAddedToCartValidator->validate((int) $params['id_product_attribute']);
        } catch (\Throwable $exception) {
            $product = $this->makeProductNotOrderable($params['product']);

            $params['product'] = $product;
        }
    }

    public function hookActionCartSave(array $params): void
    {
        $cart = $params['cart'] ?? null;

        // PS 1.7.6 fires this hook without parameters, and the context cart in memory can be older than its saved row
        if (!$cart instanceof Cart && !empty($this->context->cart->id)) {
            $cart = new Cart((int) $this->context->cart->id);
        }

        // runs on every cart save and getService() builds the whole container, so most carts stop here
        if (!$cart instanceof Cart || !(int) $cart->id || !(int) $cart->id_address_delivery) {
            return;
        }

        try {
            /** @var ApplePayCartLinesAddressService $applePayCartLinesAddressService */
            $applePayCartLinesAddressService = $this->getService(ApplePayCartLinesAddressService::class);
            $applePayCartLinesAddressService->moveLinesOffTemporaryAddresses($cart);
        } catch (\Throwable $exception) {
            /** @var LoggerInterface $logger */
            $logger = $this->getService(LoggerInterface::class);

            $logger->error('Failed to move cart lines off the temporary Apple Pay address.', [
                'context' => [
                    'cartId' => (int) $cart->id,
                ],
                'exceptions' => ExceptionUtility::getExceptions($exception),
            ]);
        }
    }

    /**
     * @return string
     */
    public function hookDisplayCustomerAccount()
    {
        try {
            $context = Context::getContext();

            if (empty($context->customer->email)) {
                return '';
            }

            /** @var \Mollie\Subscription\Provider\SubscriptionAvailabilityProvider $subscriptionAvailabilityProvider */
            $subscriptionAvailabilityProvider = $this->getService(\Mollie\Subscription\Provider\SubscriptionAvailabilityProvider::class);

            if (!$subscriptionAvailabilityProvider->isAvailableForCustomer($context->customer->email)) {
                return '';
            }

            $url = Context::getContext()->link->getModuleLink($this->name, 'subscriptions', [], true);

            $this->context->smarty->assign([
                'front_controller' => $url,
                'id_customer' => $context->customer->id,
            ]);

            return $this->display(__FILE__, 'views/templates/front/subscription/customerAccount.tpl');
        } catch (\Throwable $exception) {
            /** @var \Mollie\Logger\LoggerInterface $logger */
            $logger = $this->getService(\Mollie\Logger\LoggerInterface::class);
            $logger->error('Mollie - Error in hookDisplayCustomerAccount', [
                'exceptions' => \Mollie\Utility\ExceptionUtility::getExceptions($exception),
            ]);

            // Fail safely - don't show the tab if there's an error
            return '';
        }
    }

    /**
     * @param int $orderId
     *
     * @return string|bool
     *
     * @throws PrestaShopDatabaseException
     */
    public static function resendOrderPaymentLink($orderId)
    {
        /** @var Mollie $module */
        $module = (new ModuleFactory())->getModule();

        /** @var PaymentMethodRepositoryInterface $molliePaymentRepo */
        $molliePaymentRepo = $module->getService(PaymentMethodRepositoryInterface::class);

        $molPayment = $molliePaymentRepo->getPaymentBy('cart_id', (string) Cart::getCartIdByOrderId($orderId));

        if (\Mollie\Utility\MollieStatusUtility::isPaymentFinished($molPayment['bank_status'])) {
            return false;
        }

        /** @var \Mollie\Repository\OrderRepositoryInterface $orderRepository */
        $orderRepository = $module->getService(\Mollie\Repository\OrderRepositoryInterface::class);

        if ($orderRepository->isCancelledByEmployee((int) $orderId)) {
            return false;
        }

        /** @var \Mollie\Presenter\OrderListActionBuilder $orderListActionBuilder */
        $orderListActionBuilder = $module->getService(\Mollie\Presenter\OrderListActionBuilder::class);

        return $orderListActionBuilder->buildOrderPaymentResendButton($orderId);
    }

    public function hookActionAjaxDieCartControllerDisplayAjaxUpdateBefore(array $params): void
    {
        if (VersionUtility::isPsVersionGreaterOrEqualTo('1.7.7.0')) {
            return;
        }

        $isSubscriptionEnabled = Configuration::get(Config::MOLLIE_SUBSCRIPTION_ENABLED);

        $groups = Tools::getValue('group');
        if (!(bool) $isSubscriptionEnabled || !is_array($groups)) {
            return;
        }

        $subscriptionGroup = Configuration::get(SubscriptionConfig::SUBSCRIPTION_ATTRIBUTE_GROUP);

        // Note: groups = ['attribute_group_id => 'attribute_id']
        if (!array_key_exists($subscriptionGroup, $groups)) {
            return;
        }

        $response = json_decode($params['value'], true);

        $hasError = $response['hasError'] ?? false;
        $errors = $response['errors'] ?? '';
        $quantity = $response['quantity'] ?? null;

        if (!$hasError) {
            return;
        }

        http_response_code(Response::HTTP_BAD_REQUEST);

        /** @var LoggerInterface $logger */
        $logger = $this->getService(LoggerInterface::class);

        $logger->error('Subscription product validation failed', [
            'errors' => $errors,
            'quantity' => $quantity,
        ]);

        exit(json_encode(
            [
                'hasError' => $hasError,
                'errors' => $errors,
                'quantity' => $quantity,
            ]
        ));
    }

    private function setApiKey(?int $shopId = null, bool $subscriptionOrder = false): void
    {
        /** @var LoggerInterface $logger */
        $logger = $this->getService(LoggerInterface::class);

        if ($this->needsUpgrade()) {
            $logger->info('Please upgrade Mollie module');

            return;
        }

        /** @var \Mollie\Service\Api\MollieApiClientProvider $clientProvider */
        $clientProvider = $this->getService(\Mollie\Service\Api\MollieApiClientProvider::class);

        try {
            $this->useApiClient($clientProvider->getForShop($shopId, $subscriptionOrder), $clientProvider->resolveApiKeyForShop($shopId), $subscriptionOrder);
        } catch (\Mollie\Api\Exceptions\IncompatiblePlatform $e) {
            $errorHandler = \Mollie\Handler\ErrorHandler\ErrorHandler::getInstance();
            $errorHandler->handle($e, $e->getCode(), false);

            $logger->error(sprintf('%s - Incompatible platform exception', self::FILE_NAME), [
                'exceptions' => ExceptionUtility::getExceptions($e),
            ]);
        } catch (\Mollie\Api\Exceptions\ApiException $e) {
            $errorHandler = \Mollie\Handler\ErrorHandler\ErrorHandler::getInstance();
            $errorHandler->handle($e, $e->getCode(), false);
            $this->warning = $this->l('Payment error:') . $e->getMessage();

            $logger->error(sprintf('%s - API exception', self::FILE_NAME), [
                'exceptions' => ExceptionUtility::getExceptions($e),
            ]);
        } catch (\Exception $e) {
            $errorHandler = \Mollie\Handler\ErrorHandler\ErrorHandler::getInstance();
            $errorHandler->handle($e, $e->getCode(), false);

            $logger->error(sprintf('%s - General exception', self::FILE_NAME), [
                'exceptions' => ExceptionUtility::getExceptions($e),
                'mode' => (int) Configuration::get(Mollie\Config\Config::MOLLIE_ENVIRONMENT) === Mollie\Config\Config::ENVIRONMENT_TEST ? 'test' : 'live',
            ]);
        }
    }

    private function isPhpVersionCompliant(): bool
    {
        return self::SUPPORTED_PHP_VERSION <= PHP_VERSION_ID;
    }

    private function makeProductNotOrderable($product): Product
    {
        if ($product instanceof Product) {
            $product->available_for_order = false;

            return $product;
        }

        $product['isOrderable'] = false;

        return $product;
    }

    public function hookActionObjectAddressAddAfter(array $params): void
    {
        /** @var Address $address */
        $address = $params['object'];

        /** @var ToolsAdapter $tools */
        $tools = $this->getService(ToolsAdapter::class);

        $customerId = (int) $address->id_customer;
        $oldAddressId = (int) $tools->getValue('id_address');
        $newAddressId = (int) $address->id;

        if (!$oldAddressId) {
            return;
        }

        /** @var MolRecurringOrder[] $orders */
        $orders = $this->getRecurringOrdersByCustomerAddress($customerId, $oldAddressId);

        if (!$orders) {
            //NOTE: No exception is needed as there could be no subscription orders with the old address
            return;
        }

        /** @var CustomerAddressUpdateHandler $subscriptionShippingAddressUpdateHandler */
        $subscriptionShippingAddressUpdateHandler = $this->getService(CustomerAddressUpdateHandler::class);

        $subscriptionShippingAddressUpdateHandler->handle($orders, $newAddressId, $oldAddressId);
    }

    public function hookActionObjectAddressUpdateAfter(array $params): void
    {
        /** @var Address $address */
        $address = $params['object'];

        $customerId = (int) $address->id_customer;
        $addressId = (int) $address->id;

        /** @var MolRecurringOrder[] $orders */
        $orders = $this->getRecurringOrdersByCustomerAddress($customerId, $addressId);

        if (!$orders) {
            //NOTE: No exception is needed as there could be no subscription orders with the old address
            return;
        }

        if ($address->deleted) {
            $address->deleted = false;

            $address->save();
        }

        /**
         * NOTE: using handler just to update data_updated field
         */
        /** @var CustomerAddressUpdateHandler $subscriptionShippingAddressUpdateHandler */
        $subscriptionShippingAddressUpdateHandler = $this->getService(CustomerAddressUpdateHandler::class);

        /** @var LoggerInterface $logger */
        $logger = $this->getService(LoggerInterface::class);

        try {
            $subscriptionShippingAddressUpdateHandler->handle($orders, $addressId, $addressId);
        } catch (PrestaShopDatabaseException $e) {
            $logger->error(sprintf('%s - Database exception', self::FILE_NAME), [
                'exceptions' => ExceptionUtility::getExceptions($e),
            ]);
        } catch (PrestaShopException $e) {
            $logger->error(sprintf('%s - General exception', self::FILE_NAME), [
                'exceptions' => ExceptionUtility::getExceptions($e),
            ]);
        }

        $this->addPreventDeleteErrorMessage();
    }

    public function hookActionObjectAddressDeleteAfter(array $params): void
    {
        /** @var Address $deletedAddress */
        $deletedAddress = $params['object'];

        $customerId = (int) $deletedAddress->id_customer;
        $oldAddressId = (int) $deletedAddress->id;

        /** @var MolRecurringOrder[] $orders */
        $orders = $this->getRecurringOrdersByCustomerAddress($customerId, $oldAddressId);

        if (!$orders) {
            //NOTE: No exception is needed as there could be no subscription orders with the old address
            return;
        }

        $newAddress = $deletedAddress;

        $newAddress->id = 0;
        $newAddress->deleted = false;

        /*
         * NOTE: this triggers addAfter hook, which replaces old ID with the new one
         */
        $newAddress->save();

        $this->addPreventDeleteErrorMessage();
    }

    public function hookActionCarrierUpdate(array $params): void
    {
        $oldCarrierId = $params['id_carrier'] ?? 0;
        $newCarrier = $params['carrier'] ?? null;

        if (empty($oldCarrierId) || empty($newCarrier)) {
            return;
        }

        /** @var UpdateSubscriptionCarrierHandler $subscriptionCarrierUpdateHandler */
        $subscriptionCarrierUpdateHandler = $this->getService(UpdateSubscriptionCarrierHandler::class);

        /** @var ConfigurationAdapter $configuration */
        $configuration = $this->getService(ConfigurationAdapter::class);

        /** @var LoggerInterface $logger */
        $logger = $this->getService(LoggerInterface::class);

        if ((int) $oldCarrierId !== (int) $configuration->get(Config::MOLLIE_SUBSCRIPTION_ORDER_CARRIER_ID)) {
            return;
        }

        $failedSubscriptionOrderIdsToUpdate = $subscriptionCarrierUpdateHandler->run((int) $newCarrier->id);

        if (empty($failedSubscriptionOrderIdsToUpdate)) {
            return;
        }

        $logger->error('Failed to update subscription carrier for all orders.', [
            'failed_subscription_order_ids' => json_encode($failedSubscriptionOrderIdsToUpdate),
        ]);
    }

    public function hookActionFrontControllerAfterInit(): void
    {
        $this->frontControllerAfterInit();
    }

    public function hookActionFrontControllerInitAfter(): void
    {
        $this->frontControllerAfterInit();
    }

    private function frontControllerAfterInit(): void
    {
        if (!$this->context->controller instanceof OrderControllerCore) {
            return;
        }

        if ($this->context->customer->isLogged()) {
            return;
        }

        if (empty($this->context->cart) || empty($this->context->cart->getProducts())) {
            return;
        }

        /** @var SubscriptionProductProvider $subscriptionProductProvider */
        $subscriptionProductProvider = $this->getService(SubscriptionProductProvider::class);

        if (empty($subscriptionProductProvider->getProduct($this->context->cart->getProducts()))) {
            return;
        }

        /** @var Link $link */
        $link = $this->getService(Link::class);

        $this->context->controller->warning[] = $this->l('Customer must be logged in to buy subscription item.');

        $this->context->controller->redirectWithNotifications($link->getPageLink('authentication'));
    }

    private function getRecurringOrdersByCustomerAddress(int $customerId, int $oldAddressId): array
    {
        /** @var RecurringOrderRepositoryInterface $recurringOrderRepository */
        $recurringOrderRepository = $this->getService(RecurringOrderRepositoryInterface::class);

        return $recurringOrderRepository
            ->findAll()
            ->where('id_customer', '=', $customerId)
            ->sqlWhere('id_address_delivery = ' . (int) $oldAddressId . ' OR id_address_invoice = ' . (int) $oldAddressId)
            ->sqlWhere('status = "' . pSQL('active') . '"')
            ->getResults();
    }

    private function addPreventDeleteErrorMessage(): void
    {
        /** @var ToolsAdapter $tools */
        $tools = $this->getService(ToolsAdapter::class);

        if (
            is_null($tools->getValue('delete')) &&
            is_null($tools->getValue('deleteAddress'))
        ) {
            return;
        }

        if (
            !$this->context->controller instanceof AddressControllerCore &&
            !$this->context->controller instanceof OrderControllerCore
        ) {
            return;
        }

        if (!in_array('You can\'t remove address associated with subscription', $this->context->controller->errors, true)) {
            $this->context->controller->errors[] = $this->l('You can\'t remove address associated with subscription');
        }
    }

    /**
     * Add checkbox currency restrictions for a new module.
     *
     * @param array $shops
     *
     * @return bool
     */
    public function addCheckboxCurrencyRestrictionsForModule(array $shops = [])
    {
        $shops = empty($shops) ? Shop::getShops(true, null, true) : $shops;

        $currencies = [];

        foreach ($shops as $s) {
            $currencies = Db::getInstance()->executeS('
                SELECT `id_currency` FROM `' . _DB_PREFIX_ . 'currency` WHERE `deleted` = 0
            ');
        }

        $dataToInsert = [];

        foreach ($shops as $s) {
            foreach ($currencies as $currency) {
                $dataToInsert[] = [
                    'id_module' => (int) $this->id,
                    'id_shop' => (int) $s,
                    'id_currency' => (int) $currency['id_currency'],
                ];
            }
        }

        return Db::getInstance()->insert(
            'module_currency',
            $dataToInsert,
            false,
            true,
            Db::INSERT_IGNORE
        );
    }

    /**
     * Override method to add "IGNORE" in the SQL Request to prevent duplicate entry and for getting All Carriers installed
     * Add checkbox carrier restrictions for a new module.
     *
     * @see PaymentModuleCore
     *
     * @param array $shopsList List of Shop identifier
     *
     * @return bool
     */
    public function addCheckboxCarrierRestrictionsForModule(array $shopsList = [])
    {
        if (false === version_compare(_PS_VERSION_, '1.7.0.0', '>=')) {
            return true;
        }

        $shopsList = empty($shopsList) ? Shop::getShops(true, null, true) : $shopsList;
        $carriersList = Carrier::getCarriers((int) \Context::getContext()->language->id, false, false, false, null, Carrier::ALL_CARRIERS);
        $allCarriers = array_column($carriersList, 'id_reference');
        $dataToInsert = [];

        foreach ($shopsList as $idShop) {
            foreach ($allCarriers as $idCarrier) {
                $dataToInsert[] = [
                    'id_reference' => (int) $idCarrier,
                    'id_shop' => (int) $idShop,
                    'id_module' => (int) $this->id,
                ];
            }
        }

        return \Db::getInstance()->insert(
            'module_carrier',
            $dataToInsert,
            false,
            true,
            Db::INSERT_IGNORE
        );
    }

    /**
     * Override method to add "IGNORE" in the SQL Request to prevent duplicate entry.
     * Add checkbox country restrictions for a new module.
     * Associate with all countries allowed in geolocation management
     *
     * @see PaymentModuleCore
     *
     * @param array $shopsList List of Shop identifier
     *
     * @return bool
     */
    public function addCheckboxCountryRestrictionsForModule(array $shopsList = [])
    {
        parent::addCheckboxCountryRestrictionsForModule($shopsList);
        // Then add all countries allowed in geolocation management
        $db = \Db::getInstance();
        // Get active shop ids
        $shopsList = empty($shopsList) ? Shop::getShops(true, null, true) : $shopsList;
        // Get countries
        /** @var array $countries */
        $countries = $db->executeS('SELECT `id_country`, `iso_code` FROM `' . _DB_PREFIX_ . 'country`');
        $countryIdByIso = [];
        foreach ($countries as $country) {
            $countryIdByIso[$country['iso_code']] = $country['id_country'];
        }
        $dataToInsert = [];

        foreach ($shopsList as $idShop) {
            // Get countries allowed in geolocation management for this shop
            $activeCountries = \Configuration::get(
                'PS_ALLOWED_COUNTRIES',
                null,
                null,
                (int) $idShop
            );
            $explodedCountries = explode(';', $activeCountries);

            foreach ($explodedCountries as $isoCodeCountry) {
                if (isset($countryIdByIso[$isoCodeCountry])) {
                    $dataToInsert[] = [
                        'id_country' => (int) $countryIdByIso[$isoCodeCountry],
                        'id_shop' => (int) $idShop,
                        'id_module' => (int) $this->id,
                    ];
                }
            }
        }

        return $db->insert(
            'module_country',
            $dataToInsert,
            false,
            true,
            Db::INSERT_IGNORE
        );
    }

    private function getMollieLogoPath(): string
    {
        return $this->getPathUri() . 'views/img/mollie_panel_icon.png';
    }
}
