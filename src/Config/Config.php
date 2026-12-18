<?php
/**
 * Mollie       https://www.mollie.nl
 *
 * @author      Mollie B.V. <info@mollie.nl>
 * @copyright   Mollie B.V.
 * @license     https://github.com/mollie/PrestaShop/blob/master/LICENSE.md
 *
 * @see        https://github.com/mollie/PrestaShop
 *
 * @codingStandardsIgnoreStart
 */

namespace Mollie\Config;

use Configuration;
use Mollie\Api\Types\OrderStatus;
use Mollie\Api\Types\PaymentMethod;
use Mollie\Api\Types\PaymentStatus;
use Mollie\Api\Types\RefundStatus;
use Mollie\Utility\EnvironmentUtility;

if (!defined('_PS_VERSION_')) {
    exit;
}

class Config
{
    public const MOLLIE_SEGMENT_INSTALL_TIMESTAMP = 'MOLLIE_SEGMENT_INSTALL_TIMESTAMP';
    public const MOLLIE_SEGMENT_INSTALLED_VERSION = 'MOLLIE_SEGMENT_INSTALLED_VERSION';
    public const MOLLIE_SEGMENT_EVER_CONNECTED = 'MOLLIE_SEGMENT_EVER_CONNECTED';
    public const MOLLIE_SEGMENT_FIRST_PAYMENT_CREATED = 'MOLLIE_SEGMENT_FIRST_PAYMENT_CREATED';
    public const MOLLIE_SEGMENT_FIRST_PAYMENT_DONE = 'MOLLIE_SEGMENT_FIRST_PAYMENT_DONE';

    public const MODULE_ENV = 'MISSING_ENV';

    /**
     * Default payment method availability.
     *
     * empty array is global availability
     *
     * @var array
     *
     * @since 3.3.2
     */
    public static $defaultMethodAvailability = [
        'creditcard' => [],
        'klarnapaylater' => ['nl', 'de', 'at', 'fi', 'be'],
        'klarnasliceit' => ['de', 'at', 'fi', 'nl'],
        'ideal' => ['nl'],
        'bancontact' => ['be'],
        'paypal' => [],
        'eps' => ['at'],
        'belfius' => ['be'],
        'inghomepay' => ['be'],
        'kbc' => ['be'],
        'sofort' => ['de', 'at', 'ch', 'pl', 'it', 'es', 'be', 'nl'],
        'giftcard' => ['nl'],
        'bitcoin' => [],
        'paysafecard' => [],
        'banktransfer' => [],
        'cartesbancaires' => ['fr'],
        'directdebit' => [
            'fi',
            'at',
            'pt',
            'be',
            'bg',
            'es',
            'hr',
            'cy',
            'cz',
            'dk',
            'ee',
            'fr',
            'gf',
            'de',
            'gi',
            'gr',
            'gp',
            'gg',
            'hu',
            'is',
            'ie',
            'im',
            'it',
            'je',
            'lv',
            'li',
            'lt',
            'lu',
            'mt',
            'mq',
            'yt',
            'mc',
            'nl',
            'no',
            'pl',
            're',
            'ro',
            'bl',
            'mf',
            'pm',
            'sm',
            'sk',
            'sl',
            'se',
            'ch',
            'gb',
            'uk',
        ],
        'mybank' => [],
        'trustly' => [],
        'satispay' => [
            'at',
            'be',
            'bg',
            'hr',
            'cy',
            'cz',
            'dk',
            'ee',
            'fi',
            'fr',
            'de',
            'gr',
            'hu',
            'is',
            'ie',
            'it',
            'lv',
            'lt',
            'lu',
            'mt',
            'nl',
            'no',
            'pl',
            'pt',
            'ro',
            'sk',
            'si',
            'es',
            'se',
            'ch',
            'li',
            'gb',
            'tr',
        ],
        'riverty' => ['nl', 'be', 'de', 'at'],
        'payconiq' => [],
        'paybybank' => ['at', 'be', 'cy', 'ee', 'fi', 'fr', 'de', 'gr', 'ie', 'it', 'lv', 'lt', 'lu', 'mt', 'nl', 'pt', 'sk', 'si', 'es', 'uk'],
        'multibanco' => ['pt'],
        'mbway' => ['pt'],
        'swish' => ['se'],
        'bizum' => ['es', 'ad'],
        'vippsmobilepay' => ['no', 'dk', 'fi'],
        'billink' => ['nl', 'be', 'de'],
        'wero' => ['de', 'be', 'fr', 'lu'],
    ];

    public const SUPPORTED_PHP_VERSION = '5.6';
    public const NOTICE = 1;
    public const WARNING = 2;
    public const ERROR = 3;
    public const CRASH = 4;

    public const NAME = 'mollie';

    public const PAYMENTSCREEN_LOCALE_BROWSER_LOCALE = 'browser_locale';
    public const PAYMENTSCREEN_LOCALE_SEND_WEBSITE_LOCALE = 'website_locale';
    public const DEFAULT_EMAIL_LANGUAGE_ISO_CODE = 'en';

    public const LOGOS_BIG = 'big';
    public const LOGOS_NORMAL = 'normal';
    public const LOGOS_HIDE = 'hide';

    public const METHODS_CONFIG = 'MOLLIE_METHODS_CONFIG';

    public const ENVIRONMENT_TEST = 0;
    public const ENVIRONMENT_LIVE = 1;

    public const DEBUG_LOG_NONE = 0;
    public const DEBUG_LOG_ERRORS = 1;
    public const DEBUG_LOG_ALL = 2;

    public const MOLLIE_ENV_CHANGED = 'MOLLIE_ENV_CHANGED';
    public const MOLLIE_ENVIRONMENT = 'MOLLIE_ENVIRONMENT';
    public const MOLLIE_API_KEY = 'MOLLIE_API_KEY';
    public const MOLLIE_API_KEY_TEST = 'MOLLIE_API_KEY_TEST';
    // MOLLIE_API_KEY_TESTING_BUTTON removed - functionality moved to AdminMollieAuthentication
    public const MOLLIE_FORM_PAYMENT_OPTION_POSITION = 'payment_option_position';
    public const MOLLIE_ACCOUNT_SWITCH = 'MOLLIE_ACCOUNT_SWITCH';
    public const MOLLIE_PAYMENTSCREEN_LOCALE = 'MOLLIE_PAYMENTSCREEN_LOCALE';
    public const MOLLIE_SEND_ORDER_CONFIRMATION = 'MOLLIE_SEND_ORDER_CONFIRMATION';
    public const MOLLIE_IFRAME = [
        'sandbox' => 'MOLLIE_SANDBOX_IFRAME',
        'production' => 'MOLLIE_PRODUCTION_IFRAME',
    ];
    public const MOLLIE_SINGLE_CLICK_PAYMENT = [
        'sandbox' => 'MOLLIE_SANDBOX_SINGLE_CLICK_PAYMENT',
        'production' => 'MOLLIE_PRODUCTION_SINGLE_CLICK_PAYMENT',
    ];

    public const MOLLIE_IMAGES = 'MOLLIE_IMAGES';
    public const MOLLIE_SHOW_RESEND_PAYMENT_LINK = 'MOLLIE_SHOW_RESEND_PAYMENT_LINK';

    public const MOLLIE_CSS = 'MOLLIE_CSS';
    public const MOLLIE_DEBUG_LOG = 'MOLLIE_DEBUG_LOG';
    public const MOLLIE_METHOD_COUNTRIES = 'MOLLIE_METHOD_COUNTRIES';
    public const MOLLIE_METHOD_COUNTRIES_DISPLAY = 'MOLLIE_METHOD_COUNTRIES_DISPLAY';
    public const MOLLIE_DISPLAY_ERRORS = 'MOLLIE_DISPLAY_ERRORS';
    public const MOLLIE_PS_ACCOUNTS_ONBOARDING_ENABLED = 'MOLLIE_PS_ACCOUNTS_ONBOARDING_ENABLED';
    public const MOLLIE_TRACKING_URLS = 'MOLLIE_TRACKING_URLS_';
    public const MOLLIE_AUTO_SHIP_MAIN = 'MOLLIE_AS_MAIN';
    public const MOLLIE_AUTO_SHIP_STATUSES = 'MOLLIE_AS_STATUSES';
    public const MOLLIE_STATUS_OPEN = 'MOLLIE_STATUS_OPEN';
    public const MOLLIE_STATUS_AWAITING = 'MOLLIE_STATUS_AWAITING';
    public const MOLLIE_STATUS_PAID = 'MOLLIE_STATUS_PAID';
    public const MOLLIE_STATUS_COMPLETED = 'MOLLIE_STATUS_COMPLETED';
    public const MOLLIE_STATUS_CANCELED = 'MOLLIE_STATUS_CANCELED';
    public const MOLLIE_STATUS_EXPIRED = 'MOLLIE_STATUS_EXPIRED';
    public const MOLLIE_STATUS_PARTIAL_REFUND = 'MOLLIE_STATUS_PARTIAL_REFUND';
    public const MOLLIE_STATUS_REFUNDED = 'MOLLIE_STATUS_REFUNDED';
    public const MOLLIE_STATUS_SHIPPING = 'MOLLIE_STATUS_SHIPPING';
    public const MOLLIE_MAIL_WHEN_SHIPPING = 'MOLLIE_MAIL_WHEN_SHIPPING';
    public const MOLLIE_MAIL_WHEN_OPEN = 'MOLLIE_MAIL_WHEN_OPEN';
    public const MOLLIE_MAIL_WHEN_AWAITING = 'MOLLIE_MAIL_WHEN_AWAITING';
    public const MOLLIE_MAIL_WHEN_PAID = 'MOLLIE_MAIL_WHEN_PAID';
    public const MOLLIE_MAIL_WHEN_COMPLETED = 'MOLLIE_MAIL_WHEN_COMPLETED';
    public const MOLLIE_MAIL_WHEN_CANCELED = 'MOLLIE_MAIL_WHEN_CANCELED';
    public const MOLLIE_MAIL_WHEN_EXPIRED = 'MOLLIE_MAIL_WHEN_EXPIRED';
    public const MOLLIE_MAIL_WHEN_REFUNDED = 'MOLLIE_MAIL_WHEN_REFUNDED';
    public const MOLLIE_MAIL_WHEN_CHARGEBACK = 'MOLLIE_MAIL_WHEN_CHARGEBACK';
    public const MOLLIE_MAIL_WHEN_FAILED = 'MOLLIE_MAIL_WHEN_FAILED';
    // NOTE: const below is needed to check in configuration table if email should be sent. IDE doesn't detect its usage
    public const MOLLIE_MAIL_WHEN_PARTIAL_REFUND = 'MOLLIE_MAIL_WHEN_PARTIAL_REFUND';
    public const PARTIAL_REFUND_CODE = 'partial_refund';
    public const MOLLIE_STATUS_PARTIALLY_SHIPPED = 'MOLLIE_PARTIALLY_SHIPPED';
    public const MOLLIE_STATUS_ORDER_COMPLETED = 'MOLLIE_STATUS_ORDER_COMPLETED';
    public const MOLLIE_AUTHORIZABLE_PAYMENT_STATUS_DEFAULT = 'MOLLIE_AUTHORIZABLE_PAYMENT_STATUS_DEFAULT';
    public const MOLLIE_AUTHORIZABLE_PAYMENT_STATUS_AUTHORIZED = 'MOLLIE_AUTHORIZABLE_PAYMENT_STATUS_AUTHORIZED';
    public const MOLLIE_AUTHORIZABLE_PAYMENT_STATUS_SHIPPED = 'MOLLIE_AUTHORIZABLE_PAYMENT_STATUS_SHIPPED';
    public const MOLLIE_STATUS_CHARGEBACK = 'MOLLIE_STATUS_CHARGEBACK';
    public const MOLLIE_AUTHORIZABLE_PAYMENT_INVOICE_ON_STATUS = 'MOLLIE_AUTHORIZABLE_PAYMENT_INVOICE_ON_STATUS';
    public const MOLLIE_APPLE_PAY_DIRECT_PRODUCT = 'MOLLIE_APPLE_PAY_DIRECT_PRODUCT';
    public const MOLLIE_APPLE_PAY_DIRECT_CART = 'MOLLIE_APPLE_PAY_DIRECT_CART';

    public const MOLLIE_APPLE_PAY_DIRECT_STYLE = 'MOLLIE_APPLE_PAY_DIRECT_STYLE';
    public const MOLLIE_APPLE_PAY_DIRECT_EXCLUDED_CARRIERS = 'MOLLIE_APPLE_PAY_DIRECT_EXCLUDED_CARRIERS';
    public const APPLE_PAY_DIRECT_ADDRESS_ALIAS = 'applePay';

    public const MOLLIE_EXPRESS_COMPONENT_ENABLED = 'MOLLIE_EXPRESS_COMPONENT_ENABLED';
    public const MOLLIE_EXPRESS_COMPONENT_APPLEPAY = 'MOLLIE_EXPRESS_COMPONENT_APPLEPAY';
    public const MOLLIE_EXPRESS_COMPONENT_GOOGLEPAY = 'MOLLIE_EXPRESS_COMPONENT_GOOGLEPAY';
    public const MOLLIE_EXPRESS_COMPONENT_PAYPAL = 'MOLLIE_EXPRESS_COMPONENT_PAYPAL';
    public const MOLLIE_EXPRESS_PROMO_DISMISSED = 'MOLLIE_EXPRESS_PROMO_DISMISSED';
    /** Mollie method id => the express button flag that method's settings card controls (Google Pay rides on cards). */
    public const EXPRESS_BUTTON_FLAGS = [
        'applepay' => self::MOLLIE_EXPRESS_COMPONENT_APPLEPAY,
        'creditcard' => self::MOLLIE_EXPRESS_COMPONENT_GOOGLEPAY,
        'paypal' => self::MOLLIE_EXPRESS_COMPONENT_PAYPAL,
    ];
    // Mollie's API reports no session lifetime (its browser endpoint showed 28 days), so a session
    // is reused for a short while only; the script refreshes its token on the same interval.
    public const EXPRESS_SESSION_REUSE_MAX_AGE_SECONDS = 780;
    public const EXPRESS_METADATA_FLAG = 'express_component';
    // Compatibility mode exposes Mollie.js v2 as `Mollie2`, next to the v1 `Mollie` the card iframe uses.
    public const MOLLIE_JS_V2_URL = 'https://js.mollie.com/v2/mollie.js?compatible';

    public const MOLLIE_CARRIER_URL_SOURCE = 'MOLLIE_CARRIER_URL_SOURCE_';
    public const MOLLIE_CARRIER_CUSTOM_URL = 'MOLLIE_CARRIER_CUSTOM_URL_';

    public const MOLLIE_SUBSCRIPTION_ORDER_CARRIER_ID = 'MOLLIE_SUBSCRIPTION_ORDER_CARRIER_ID';
    public const MOLLIE_SUBSCRIPTION_ENABLED = 'MOLLIE_SUBSCRIPTION_ENABLED';

    public const MOLLIE_METHOD_ENABLED = 'MOLLIE_METHOD_ENABLED_';
    public const MOLLIE_METHOD_TITLE = 'MOLLIE_METHOD_TITLE_';
    public const MOLLIE_METHOD_API = 'MOLLIE_METHOD_API_';
    public const MOLLIE_METHOD_DESCRIPTION = 'MOLLIE_METHOD_DESCRIPTION_';
    public const MOLLIE_METHOD_APPLICABLE_COUNTRIES = 'MOLLIE_METHOD_APPLICABLE_COUNTRIES_';
    public const MOLLIE_METHOD_CERTAIN_COUNTRIES = 'MOLLIE_METHOD_CERTAIN_COUNTRIES_';
    public const MOLLIE_METHOD_EXCLUDE_CERTAIN_COUNTRIES = 'MOLLIE_METHOD_EXCLUDE_CERTAIN_COUNTRIES_';
    public const MOLLIE_METHOD_MINIMUM_ORDER_VALUE = 'MOLLIE_METHOD_MINIMUM_ORDER_VALUE_';
    public const MOLLIE_METHOD_MAX_ORDER_VALUE = 'MOLLIE_METHOD_MAX_ORDER_VALUE_';
    public const MOLLIE_METHOD_SURCHARGE_TYPE = 'MOLLIE_METHOD_SURCHARGE_TYPE_';
    public const MOLLIE_METHOD_SURCHARGE_FIXED_AMOUNT_TAX_INCL = 'MOLLIE_METHOD_SURCHARGE_FIXED_AMOUNT_TAX_INCL_';
    public const MOLLIE_METHOD_SURCHARGE_FIXED_AMOUNT_TAX_EXCL = 'MOLLIE_METHOD_SURCHARGE_FIXED_AMOUNT_TAX_EXCL_';
    public const MOLLIE_METHOD_TAX_RULES_GROUP_ID = 'MOLLIE_METHOD_TAX_RULES_GROUP_ID_';
    public const MOLLIE_METHOD_SURCHARGE_PERCENTAGE = 'MOLLIE_METHOD_SURCHARGE_PERCENTAGE_';
    public const MOLLIE_METHOD_SURCHARGE_LIMIT = 'MOLLIE_METHOD_SURCHARGE_LIMIT_';
    public const MOLLIE_METHOD_MIN_AMOUNT = 'MOLLIE_METHOD_MIN_AMOUNT_';
    public const MOLLIE_METHOD_MAX_AMOUNT = 'MOLLIE_METHOD_MAX_AMOUNT_';

    public const MOLLIE_BANKTRANSFER_DUE_DAYS = 'MOLLIE_BANKTRANSFER_DUE_DAYS';
    public const MOLLIE_BANKTRANSFER_DUE_DAYS_DEFAULT = 14;

    /**
     * How long an attempt may sit at open or pending before the payment overview treats it as
     * abandoned. Only applies to attempts with no order, so a legitimately slow bank transfer
     * is never caught by it.
     */
    public const MOLLIE_PAYMENT_OVERVIEW_STUCK_GRACE_HOURS = 24;

    public const MOLLIE_CARRIER_NO_TRACKING_INFO = 'no_tracking_info';
    public const MOLLIE_CARRIER_MODULE = 'module';
    public const MOLLIE_CARRIER_CARRIER = 'carrier_url';
    public const MOLLIE_CARRIER_CUSTOM = 'custom_url';

    public const MOLLIE_API = 'MOLLIE_API';
    public const MOLLIE_ORDERS_API = 'orders';
    public const MOLLIE_PAYMENTS_API = 'payments';

    public const MOLLIE_METHODS_LAST_CHECK = 'MOLLIE_METHOD_CHECK_UPD';
    public const MOLLIE_METHODS_CHECK_INTERVAL = 86400; // daily check

    public const API_ROUNDING_PRECISION = 2;
    public const VAT_RATE_ROUNDING_PRECISION = 0;

    public const STATUS_PAID_ON_BACKORDER = 'paid_backorder';
    public const STATUS_PENDING_ON_BACKORDER = 'pending_backorder';
    public const STATUS_ON_BACKORDER = 'on_backorder';
    public const MOLLIE_AWAITING_PAYMENT = 'awaiting';
    public const MOLLIE_CHARGEBACK = 'chargeback';
    public const MOLLIE_OPEN_PAYMENT = 'open';
    public const PRICE_DISPLAY_METHOD_NO_TAXES = '1';
    public const APPLEPAY = 'applepay';
    public const MOLLIE_COUNTRIES = 'country_';

    public const STATUS_PS_OS_OUTOFSTOCK_PAID = 'PS_OS_OUTOFSTOCK_PAID';

    public const FEE_NO_FEE = 0;
    public const FEE_FIXED_FEE = 1;
    public const FEE_PERCENTAGE = 2;
    public const FEE_FIXED_FEE_AND_PERCENTAGE = 3;

    public const MOLLIE_API_STATUS_PAYMENT = 'payment';
    public const MOLLIE_API_STATUS_ORDER = 'order';

    public const ORDER_CONF_MAIL_SEND_ON_CREATION = 0;
    public const ORDER_CONF_MAIL_SEND_ON_PAID = 1;
    public const ORDER_CONF_MAIL_SEND_ON_NEVER = 2;

    public const NEW_ORDER_MAIL_SEND_ON_CREATION = 0;
    public const NEW_ORDER_MAIL_SEND_ON_PAID = 1;
    public const NEW_ORDER_MAIL_SEND_ON_NEVER = 2;

    public const SHOW_RESENT_LINK = 'show';
    public const HIDE_RESENT_LINK = 'hide';

    public const CARTES_BANCAIRES = 'cartesbancaires';

    public const MOLLIE_SHOW_CUSTOM_LOGO = 'MOLLIE_SHOW_CUSTOM_LOGO';

    public const EMAIL_ALERTS_MODULE_NAME = 'ps_emailalerts';

    public const MOLLIE_VOUCHER_CATEGORY = 'MOLLIE_VOUCHER_CATEGORY';

    public const MOLLIE_METHOD_ID_KLARNA_PAY_LATER = 'klarnapaylater';
    public const MOLLIE_METHOD_ID_KLARNA_SLICE_IT = 'klarnasliceit';
    public const MOLLIE_METHOD_ID_APPLE_PAY = 'applepay';
    public const MOLLIE_VOUCHER_METHOD_ID = 'voucher';
    public const MOLLIE_in3_METHOD_ID = 'in3';
    public const RIVERTY = 'riverty';
    public const BILLINK = 'billink';
    public const PAY_BY_BANK = 'paybybank';
    public const WERO = 'wero';

    public const MOLLIE_VOUCHER_CATEGORY_NULL = 'null';
    public const MOLLIE_VOUCHER_CATEGORY_MEAL = 'meal';
    public const MOLLIE_VOUCHER_CATEGORY_GIFT = 'gift';
    public const MOLLIE_VOUCHER_CATEGORY_ECO = 'eco';
    public const MOLLIE_VOUCHER_CATEGORY_ALL = 'all';

    public const MOLLIE_REFUND_STATUS_CANCELED = 'canceled';

    public const MOLLIE_VOUCHER_FEATURE_ID = 'MOLLIE_VOUCHER_FEATURE_ID';
    public const MOLLIE_VOUCHER_FEATURE = 'MOLLIE_VOUCHER_FEATURE_';
    public const MOLLIE_VOUCHER_CATEGORIES = [
        self::MOLLIE_VOUCHER_CATEGORY_MEAL => 'meal',
        self::MOLLIE_VOUCHER_CATEGORY_GIFT => 'gift',
        self::MOLLIE_VOUCHER_CATEGORY_ECO => 'eco',
    ];
    public const MOLLIE_VOUCHER_MINIMAL_AMOUNT = 1;
    public const RESTORE_CART_BACKTRACE_MEMORIZATION_SERVICE = 'memo';
    public const RESTORE_CART_BACKTRACE_RETURN_CONTROLLER = 'return';

    public const AUTHORIZABLE_PAYMENTS = [
        PaymentMethod::KLARNA_PAY_LATER,
        PaymentMethod::KLARNA_SLICE_IT,
        PaymentMethod::KLARNA_PAY_NOW,
        PaymentMethod::KLARNA_ONE,
        PaymentMethod::BILLIE,
    ];

    public const ORDER_API_ONLY_METHODS = [];

    public const PAYMENT_API_ONLY_METHODS = [
        self::BILLINK,
        self::WERO,
    ];

    public const MOLLIE_MANUAL_CAPTURE_ELIGIBLE_METHODS = [
        'creditcard',
        'klarna',
    ];

    public const MOLLIE_METHOD_AUTO_CAPTURE_ENABLED = 'MOLLIE_METHOD_AUTO_CAPTURE_ENABLED_';
    public const MOLLIE_METHOD_AUTO_CAPTURE_STATUSES = 'MOLLIE_METHOD_AUTO_CAPTURE_STATUSES_';

    public const ROUTE_RESEND_SECOND_CHANCE_PAYMENT_MESSAGE = 'mollie_module_admin_resend_payment_message';
    public const ROUTE_VIEW_IN_MOLLIE_DASHBOARD = 'mollie_module_admin_view_in_dashboard';

    public const PAYMENT_FEE_SKU = 'payment-fee-sku';
    public const WRONG_AMOUNT_REASON = 'wrong amount';

    public const APPLE_PAY_DIRECT_ORDER_CREATION_MAX_WAIT_RETRIES = 10;
    public const BANCONTACT_ORDER_CREATION_MAX_WAIT_RETRIES = 600;

    public const LOCK_TIME_TO_LIVE = 60;

    /** @var array */
    public static $methods = [
        'banktransfer' => 'Bank',
        'belfius' => 'Belfius',
        'bitcoin' => 'Bitcoin',
        'cartesbancaires' => 'Cartes Bancaires',
        'creditcard' => 'Credit Card',
        'directdebit' => 'Direct Debit',
        'eps' => 'EPS',
        'giftcard' => 'Giftcard',
        'ideal' => 'iDEAL',
        'inghomepay' => 'ING Homepay',
        'kbc' => 'KBC',
        'bancontact' => 'Bancontact',
        'paypal' => 'PayPal',
        'paysafecard' => 'Paysafecard',
        'sofort' => 'Sofort Banking',
        'klarnapaylater' => 'Pay later.',
        'klarnasliceit' => 'Slice it.',
        'applepay' => 'Apple Pay',
        'mybank' => 'MyBank',
        'voucher' => 'Voucher',
        'klarnapaynow' => 'Klarna Pay now.',
        'in3' => 'in3',
        'billie' => 'Billie',
        'twint' => 'TWINT',
        'bancomatpay' => 'Bancomat Pay',
        'przelewy24' => 'Przelewy24',
        'alma' => 'Alma',
        'blik' => 'BLIK',
        'klarna' => 'Pay with Klarna.',
        'riverty' => 'Riverty',
        'payconiq' => 'Payconiq',
        'trustly' => 'Trustly',
        'satispay' => 'Satispay',
        'paybybank' => 'Pay by Bank',
        'multibanco' => 'Multibanco',
        'swish' => 'Swish',
        'mbway' => 'MBway',
        'bizum' => 'Bizum',
        'vipps' => 'Vipps',
        'mobilepay' => 'Mobile Pay',
        'wero' => 'Wero',
        'billink' => 'Billink',
        'googlepay' => 'Google Pay',
    ];

    /**
     * Wallets are not methods that can be enabled on their own, they are reported by Mollie on
     * the payment that settled them. Brand names, so they are not translated.
     *
     * @var array
     */
    public static $wallets = [
        'applepay' => 'Apple Pay',
        'googlepay' => 'Google Pay',
    ];

    /**
     * Whether the module has a handler for this Mollie payment method.
     *
     * Mollie exposes new methods through the API as soon as a merchant activates
     * them on their dashboard. A method the module has not been updated to handle
     * would fail at checkout, so `self::$methods` is the authoritative allow-list
     * of methods the module actually supports.
     *
     * @param string $methodId Mollie method id, e.g. "creditcard", "ideal"
     */
    public static function isMethodSupported($methodId): bool
    {
        return isset(self::$methods[$methodId]);
    }

    public const LOG_SEVERITY_LEVEL_INFORMATIVE = 1;
    public const LOG_SEVERITY_LEVEL_WARNING = 2;
    public const LOG_SEVERITY_LEVEL_ERROR = 3;
    public const LOG_SEVERITY_LEVEL_MAJOR = 4;

    public const MOLLIE_BUTTON_ORDER_TOTAL_REFRESH = 'MOLLIE_BUTTON_ORDER_TOTAL_REFRESH';

    public const MOLLIE_METHOD_CUSTOMER_GROUPS = 'MOLLIE_METHOD_CUSTOMER_GROUPS_';

    public const MOLLIE_MANUAL_CAPTURE_METHODS = [
        self::RIVERTY,
        self::BILLINK,
    ];

    /* Mollie advertises the 10000.00 B2B ceiling in the methods endpoint, consumer orders are capped at 2500.00 */
    public const BILLINK_B2C_MAXIMUM_AMOUNT = 2500.00;

    public const BILLINK_CURRENCY = 'EUR';

    public const PS_CLOUDSYNC_CDC = 'https://assets.prestashop3.com/ext/cloudsync-merchant-sync-consent/latest/cloudsync-cdc.js';

    public const PS_EVENTBUS_CONTEXT = [
        'info',
        'modules',
        'themes',
    ];

    // TODO migrate functions below to separate service
    public static function getStatuses()
    {
        $isAuthorizablePaymentInvoiceOnStatusDefault = \Configuration::get(Config::MOLLIE_AUTHORIZABLE_PAYMENT_INVOICE_ON_STATUS) === Config::MOLLIE_AUTHORIZABLE_PAYMENT_STATUS_DEFAULT;

        return [
            self::MOLLIE_AWAITING_PAYMENT => \Configuration::get(self::MOLLIE_STATUS_AWAITING),
            PaymentStatus::STATUS_PAID => \Configuration::get(self::MOLLIE_STATUS_PAID),
            OrderStatus::STATUS_COMPLETED => \Configuration::get(self::MOLLIE_STATUS_COMPLETED),
            PaymentStatus::STATUS_AUTHORIZED => $isAuthorizablePaymentInvoiceOnStatusDefault ?
                \Configuration::get(self::MOLLIE_STATUS_PAID) : \Configuration::get(self::MOLLIE_AUTHORIZABLE_PAYMENT_STATUS_AUTHORIZED),
            PaymentStatus::STATUS_CANCELED => \Configuration::get(self::MOLLIE_STATUS_CANCELED),
            PaymentStatus::STATUS_EXPIRED => \Configuration::get(self::MOLLIE_STATUS_EXPIRED),
            RefundStatus::STATUS_REFUNDED => \Configuration::get(self::MOLLIE_STATUS_REFUNDED),
            PaymentStatus::STATUS_OPEN => \Configuration::get(self::MOLLIE_STATUS_OPEN),
            PaymentStatus::STATUS_FAILED => \Configuration::get(self::MOLLIE_STATUS_CANCELED),
            PaymentStatus::STATUS_PENDING => \Configuration::get(self::MOLLIE_STATUS_AWAITING),
            OrderStatus::STATUS_SHIPPING => \Configuration::get(self::MOLLIE_STATUS_SHIPPING),
            self::PARTIAL_REFUND_CODE => \Configuration::get(self::MOLLIE_STATUS_PARTIAL_REFUND),
            OrderStatus::STATUS_CREATED => \Configuration::get(self::MOLLIE_STATUS_AWAITING),
            self::STATUS_PAID_ON_BACKORDER => \Configuration::get('PS_OS_OUTOFSTOCK_PAID'),
            self::STATUS_PENDING_ON_BACKORDER => \Configuration::get('PS_OS_OUTOFSTOCK_UNPAID'),
            self::STATUS_ON_BACKORDER => \Configuration::get('PS_OS_OUTOFSTOCK'),
            self::MOLLIE_AUTHORIZABLE_PAYMENT_STATUS_SHIPPED => \Configuration::get(self::MOLLIE_AUTHORIZABLE_PAYMENT_STATUS_SHIPPED),
            self::MOLLIE_CHARGEBACK => \Configuration::get(self::MOLLIE_STATUS_CHARGEBACK),
        ];
    }

    public static function isTestMode()
    {
        $apiKey = EnvironmentUtility::getApiKey();
        if (0 === strpos($apiKey, 'test')) {
            return true;
        }

        return false;
    }

    public static function getMollieOrderStatuses()
    {
        return [
            self::MOLLIE_STATUS_PARTIALLY_SHIPPED,
            self::MOLLIE_STATUS_PARTIAL_REFUND,
            self::MOLLIE_STATUS_AWAITING,
            self::MOLLIE_STATUS_ORDER_COMPLETED,
            self::MOLLIE_AUTHORIZABLE_PAYMENT_STATUS_AUTHORIZED,
            self::MOLLIE_AUTHORIZABLE_PAYMENT_STATUS_SHIPPED,
            self::MOLLIE_STATUS_CHARGEBACK,
        ];
    }
}
