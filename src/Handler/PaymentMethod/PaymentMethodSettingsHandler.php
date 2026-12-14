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

namespace Mollie\Handler\PaymentMethod;

use Mollie\Adapter\ConfigurationAdapter;
use Mollie\Config\Config;
use Mollie\Exception\MollieException;
use Mollie\Handler\Certificate\CertificateHandlerInterface;
use Mollie\Handler\Certificate\Exception\ApplePayDirectCertificateCreation;
use Mollie\Logger\LoggerInterface;
use Mollie\Repository\CountryRepository;
use Mollie\Repository\CustomerRepository;
use Mollie\Repository\PaymentMethodLangRepositoryInterface;
use Mollie\Repository\PaymentMethodRepositoryInterface;
use Mollie\Service\ApiService;
use Mollie\Utility\ExceptionUtility;
use MolPaymentMethod;

if (!defined('_PS_VERSION_')) {
    exit;
}

class PaymentMethodSettingsHandler
{
    /** @var PaymentMethodRepositoryInterface */
    private $paymentMethodRepository;

    /** @var PaymentMethodLangRepositoryInterface */
    private $paymentMethodLangRepository;

    /** @var CountryRepository */
    private $countryRepository;

    /** @var CustomerRepository */
    private $customerRepository;

    /** @var ConfigurationAdapter */
    private $configuration;

    /** @var LoggerInterface */
    private $logger;

    /** @var ApiService */
    private $apiService;

    /** @var \Mollie */
    private $module;

    /** @var CertificateHandlerInterface */
    private $applePayDirectCertificateHandler;

    public function __construct(
        PaymentMethodRepositoryInterface $paymentMethodRepository,
        PaymentMethodLangRepositoryInterface $paymentMethodLangRepository,
        CountryRepository $countryRepository,
        CustomerRepository $customerRepository,
        ConfigurationAdapter $configuration,
        LoggerInterface $logger,
        ApiService $apiService,
        \Mollie $module,
        CertificateHandlerInterface $applePayDirectCertificateHandler
    ) {
        $this->paymentMethodRepository = $paymentMethodRepository;
        $this->paymentMethodLangRepository = $paymentMethodLangRepository;
        $this->countryRepository = $countryRepository;
        $this->customerRepository = $customerRepository;
        $this->configuration = $configuration;
        $this->logger = $logger;
        $this->apiService = $apiService;
        $this->module = $module;
        $this->applePayDirectCertificateHandler = $applePayDirectCertificateHandler;
    }

    /**
     * Handle payment method settings save
     *
     * @param string $methodId Payment method ID
     * @param array $settings Settings data from frontend
     * @param int $environment Environment (0 = test, 1 = live)
     * @param int $shopId Shop ID
     *
     * @throws MollieException
     */
    public function handlePaymentMethodSave(string $methodId, array $settings, int $environment, int $shopId): void
    {
        // Methods the module has no handler for cannot be configured or enabled,
        // even if a crafted request reaches this path (the UI switch is disabled).
        if (!Config::isMethodSupported($methodId)) {
            throw new MollieException('This payment method is not yet supported and cannot be configured.');
        }

        $paymentMethodId = $this->paymentMethodRepository->getPaymentMethodIdByMethodId(
            $methodId,
            $environment,
            $shopId
        );

        $paymentMethod = new MolPaymentMethod();
        if ($paymentMethodId) {
            $paymentMethod = new MolPaymentMethod((int) $paymentMethodId);
        }

        $apiMethodData = $this->fetchMethodFromApi($methodId);

        $this->handleBasicSettings($paymentMethod, $methodId, $settings, $environment, $shopId, $apiMethodData);

        if (isset($settings['paymentFees'])) {
            $this->handlePaymentFees($paymentMethod, $settings['paymentFees']);
        }

        if (isset($settings['paymentRestrictions'])) {
            $this->handlePaymentRestrictionsFlag($paymentMethod, $settings['paymentRestrictions']);
        }

        if (!$paymentMethod->id) {
            $paymentMethod->position = $this->paymentMethodRepository->getMaxPosition($environment, $shopId) + 1;
        }

        if (!$paymentMethod->save()) {
            throw new MollieException('Failed to save payment method');
        }

        if (isset($settings['paymentRestrictions'])) {
            $this->handlePaymentRestrictions($paymentMethod, $settings['paymentRestrictions']);
        }

        if (isset($settings['title'])) {
            $this->handleTitleTranslations($methodId, $settings['title'], $shopId);
        }

        if ($methodId === 'creditcard') {
            $this->handleCreditCardSettings($settings, $environment);
        }

        if (isset($settings['expressButton'], Config::EXPRESS_BUTTON_FLAGS[$methodId])) {
            $this->handleExpressButton($methodId, (bool) $settings['expressButton']);
        }

        if ($methodId === Config::APPLEPAY && isset($settings['applePaySettings'])) {
            $this->handleApplePaySettings($settings['applePaySettings']);
        }

        if ($methodId === Config::MOLLIE_VOUCHER_METHOD_ID && isset($settings['voucherCategory'])) {
            $this->handleVoucherSettings($settings);
        }

        if ($methodId === 'banktransfer' && isset($settings['bankTransferDueDays'])) {
            $this->handleBankTransferSettings($settings);
        }

        $this->handleCaptureSettings($methodId, $settings);
    }

    /**
     * Handle basic payment method settings
     *
     * @param MolPaymentMethod $paymentMethod Payment method object
     * @param string $methodId Method ID
     * @param array $settings Settings data
     * @param int $environment Environment
     * @param int $shopId Shop ID
     * @param array|null $apiMethodData Data from Mollie API
     */
    private function handleBasicSettings(
        MolPaymentMethod $paymentMethod,
        string $methodId,
        array $settings,
        int $environment,
        int $shopId,
        ?array $apiMethodData = null
    ): void {
        $paymentMethod->id_method = $methodId;
        $paymentMethod->method_name = $this->resolveMethodName($paymentMethod, $methodId, $apiMethodData);
        $paymentMethod->enabled = (bool) ($settings['enabled'] ?? false);
        $paymentMethod->method = $this->resolveApiSelection(
            $methodId,
            (string) ($settings['apiSelection'] ?? Config::MOLLIE_PAYMENTS_API)
        );
        $paymentMethod->description = $settings['transactionDescription'] ?? '';

        $paymentMethod->min_amount = (float) ($settings['orderRestrictions']['minAmount'] ?? 0);
        $paymentMethod->max_amount = (float) ($settings['orderRestrictions']['maxAmount'] ?? 0);

        if ($apiMethodData && isset($apiMethodData['image'])) {
            $paymentMethod->images_json = json_encode($apiMethodData['image']);
        } elseif (!$paymentMethod->images_json) {
            $paymentMethod->images_json = json_encode([]);
        }

        $paymentMethod->live_environment = $environment ? true : false;
        $paymentMethod->id_shop = $shopId;

        if (in_array($methodId, Config::MOLLIE_MANUAL_CAPTURE_ELIGIBLE_METHODS)) {
            $paymentMethod->is_manual_capture = ($settings['captureMode'] ?? 'automatic') === 'manual';
        }
    }

    /**
     * Methods that Mollie only supports on the Payments API are locked to it. The UI already
     * hides the Orders button, this keeps a stale or crafted selection from being stored.
     */
    private function resolveApiSelection(string $methodId, string $apiSelection): string
    {
        if (in_array($methodId, Config::PAYMENT_API_ONLY_METHODS, true)) {
            return Config::MOLLIE_PAYMENTS_API;
        }

        return $apiSelection;
    }

    /**
     * The stored name ends up as the payment label on the order, so it has to be Mollie's
     * own method name. The already stored name and the static list are only used when the
     * API cannot be reached during the save, to avoid storing the raw method id.
     *
     * @param array|null $apiMethodData Data from Mollie API
     */
    private function resolveMethodName(MolPaymentMethod $paymentMethod, string $methodId, ?array $apiMethodData): string
    {
        if (!empty($apiMethodData['name'])) {
            return (string) $apiMethodData['name'];
        }

        if (!empty($paymentMethod->method_name)) {
            return (string) $paymentMethod->method_name;
        }

        return Config::$methods[$methodId] ?? $methodId;
    }

    /**
     * Handle payment fees settings
     *
     * @param MolPaymentMethod $paymentMethod Payment method object
     * @param array $paymentFees Payment fees data
     *
     * @throws MollieException
     */
    private function handlePaymentFees(MolPaymentMethod $paymentMethod, array $paymentFees): void
    {
        $feeType = 0;

        if ($paymentFees['enabled'] && isset($paymentFees['type'])) {
            switch ($paymentFees['type']) {
                case 'fixed':
                    $feeType = 1;
                    break;
                case 'percentage':
                    $feeType = 2;
                    break;
                case 'combined':
                    $feeType = 3;
                    break;
                default:
                    $feeType = 0;
            }
        }

        if ($feeType === 2 || $feeType === 3) {
            $surchargePercentage = (float) ($paymentFees['percentageFee'] ?? 0);
            if ($surchargePercentage <= -100 || $surchargePercentage >= 100) {
                throw new MollieException('Surcharge percentage must be between -100% and 100%');
            }
        }

        $paymentMethod->surcharge = $feeType;
        $paymentMethod->surcharge_fixed_amount_tax_excl = (float) ($paymentFees['fixedFeeTaxExcl'] ?? '0.00');
        $paymentMethod->surcharge_percentage = (float) ($paymentFees['percentageFee'] ?? '0.00');
        $paymentMethod->surcharge_limit = (float) ($paymentFees['maxFeeCap'] ?? '0.00');
        $paymentMethod->tax_rules_group_id = (int) ($paymentFees['taxGroup'] ?? '0');
    }

    /**
     * Set payment restrictions flag before save
     *
     * @param MolPaymentMethod $paymentMethod Payment method object
     * @param array $restrictions Restrictions data
     */
    private function handlePaymentRestrictionsFlag(MolPaymentMethod $paymentMethod, array $restrictions): void
    {
        $paymentMethod->is_countries_applicable = (bool) (($restrictions['acceptFrom'] ?? 'all') === 'selected');
    }

    /**
     * Handle payment restrictions (requires saved payment method ID)
     *
     * @param MolPaymentMethod $paymentMethod Payment method object
     * @param array $restrictions Restrictions data
     */
    private function handlePaymentRestrictions(MolPaymentMethod $paymentMethod, array $restrictions): void
    {
        $selectedCountries = [];
        $excludedCountries = [];

        if (($restrictions['acceptFrom'] ?? 'all') === 'selected' && isset($restrictions['selectedCountries'])) {
            $selectedCountries = $restrictions['selectedCountries'];
        }

        if (isset($restrictions['excludeCountries'])) {
            $excludedCountries = $restrictions['excludeCountries'];
        }

        try {
            $this->countryRepository->updatePaymentMethodCountries(
                (int) $paymentMethod->id,
                $selectedCountries
            );
            $this->countryRepository->updatePaymentMethodExcludedCountries(
                (int) $paymentMethod->id,
                $excludedCountries
            );

            if (isset($restrictions['excludeCustomerGroups'])) {
                $this->customerRepository->updatePaymentMethodExcludedCustomerGroups(
                    (int) $paymentMethod->id,
                    $restrictions['excludeCustomerGroups']
                );
            }
        } catch (\Exception $e) {
            $this->logger->error('Failed to update payment restrictions', [
                'payment_method_id' => $paymentMethod->id,
                'exception' => ExceptionUtility::getExceptions($e),
            ]);
            throw new MollieException('Failed to update payment restrictions');
        }
    }

    /**
     * Handle title translations for all languages
     *
     * @param string $methodId Method ID
     * @param array|string $titles Title translations (array with language IDs as keys or single string for BC)
     * @param int $shopId Shop ID
     */
    private function handleTitleTranslations(string $methodId, $titles, int $shopId): void
    {
        try {
            $languages = \Language::getLanguages(false, $shopId);

            if (is_string($titles)) {
                $this->saveStringTitleForAllLanguages($methodId, $titles, $languages, $shopId);

                return;
            }

            if (is_array($titles)) {
                $this->saveArrayTitlesForLanguages($methodId, $titles, $languages, $shopId);
            }
        } catch (\Exception $e) {
            $this->logger->error('Failed to save title translations', [
                'method_id' => $methodId,
                'exception' => ExceptionUtility::getExceptions($e),
            ]);
        }
    }

    /**
     * Save single string title for all languages
     *
     * @param string $methodId Method ID
     * @param string $title Title to save
     * @param array $languages Available languages
     * @param int $shopId Shop ID
     */
    private function saveStringTitleForAllLanguages(string $methodId, string $title, array $languages, int $shopId): void
    {
        if (empty($title)) {
            return;
        }

        foreach ($languages as $language) {
            $this->paymentMethodLangRepository->savePaymentTitleTranslation(
                $methodId,
                (int) $language['id_lang'],
                $title,
                $shopId
            );
        }
    }

    /**
     * Save language-specific titles from array
     *
     * @param string $methodId Method ID
     * @param array $titles Titles indexed by language ID
     * @param array $languages Available languages
     * @param int $shopId Shop ID
     */
    private function saveArrayTitlesForLanguages(string $methodId, array $titles, array $languages, int $shopId): void
    {
        foreach ($languages as $language) {
            $langId = (int) $language['id_lang'];

            if (!isset($titles[$langId])) {
                continue;
            }

            $translation = $titles[$langId];

            if (empty($translation)) {
                continue;
            }

            $this->paymentMethodLangRepository->savePaymentTitleTranslation(
                $methodId,
                $langId,
                $translation,
                $shopId
            );
        }
    }

    /**
     * Handle credit card specific settings
     *
     * @param array $settings Settings data
     * @param int $environment Environment
     */
    private function handleCreditCardSettings(array $settings, int $environment): void
    {
        $currentEnv = $environment ? 'production' : 'sandbox';

        if (isset($settings['mollieComponents'])) {
            $configKey = Config::MOLLIE_IFRAME[$currentEnv];
            $value = $settings['mollieComponents'] ? 1 : 0;
            $this->configuration->updateValue($configKey, $value);
        }

        if (isset($settings['oneClickPayments'])) {
            $configKey = Config::MOLLIE_SINGLE_CLICK_PAYMENT[$currentEnv];
            $value = $settings['oneClickPayments'] ? 1 : 0;
            $this->configuration->updateValue($configKey, $value);
        }

        if (isset($settings['useCustomLogo'])) {
            $this->configuration->updateValue(
                Config::MOLLIE_SHOW_CUSTOM_LOGO,
                $settings['useCustomLogo'] ? 1 : 0
            );
        }
    }

    /**
     * The express button of a wallet lives in that wallet's own card. Apple Pay in the component
     * verifies the domain with the same association file as Apple Pay Direct; a failure to place
     * it is logged, not fatal, since the file may already be served.
     */
    private function handleExpressButton(string $methodId, bool $enabled): void
    {
        $this->configuration->updateValue(Config::EXPRESS_BUTTON_FLAGS[$methodId], $enabled ? 1 : 0);

        if ($methodId !== 'applepay' || !$enabled) {
            return;
        }

        try {
            $this->applePayDirectCertificateHandler->handle();
            $this->applePayDirectCertificateHandler->refresh();
        } catch (\Throwable $e) {
            $this->logger->warning('Apple Pay domain association file could not be placed for the express button', [
                'exceptions' => ExceptionUtility::getExceptions($e),
            ]);
        }
    }

    /**
     * Handle Apple Pay specific settings
     *
     * @param array $applePaySettings Apple Pay settings
     *
     * @throws MollieException
     */
    private function handleApplePaySettings(array $applePaySettings): void
    {
        $isApplePayDirectProductEnabled = (bool) ($applePaySettings['directProduct'] ?? false);
        $isApplePayDirectCartEnabled = (bool) ($applePaySettings['directCart'] ?? false);

        // Handle Apple Pay Direct certificate creation if either product or cart is enabled
        if ($isApplePayDirectProductEnabled || $isApplePayDirectCartEnabled) {
            try {
                $this->applePayDirectCertificateHandler->handle();
            } catch (ApplePayDirectCertificateCreation $e) {
                $this->logger->error('Apple Pay Direct certificate issue', [
                    'exceptions' => ExceptionUtility::getExceptions($e),
                ]);

                $this->configuration->updateValue(Config::MOLLIE_APPLE_PAY_DIRECT_PRODUCT, 0);
                $this->configuration->updateValue(Config::MOLLIE_APPLE_PAY_DIRECT_CART, 0);

                throw new MollieException($this->module->l('Apple Pay Direct could not be enabled due to a certificate issue. Check the module logs for details.', 'PaymentMethodSettingsHandler'));
            }

            // The outdated Mollie file still verifies the domain, so a failed update must not disable Apple Pay Direct.
            try {
                $this->applePayDirectCertificateHandler->refresh();
            } catch (\Throwable $e) {
                $this->logger->warning('Apple Pay Direct certificate could not be updated', [
                    'exceptions' => ExceptionUtility::getExceptions($e),
                ]);
            }
        }

        $this->configuration->updateValue(
            Config::MOLLIE_APPLE_PAY_DIRECT_PRODUCT,
            $isApplePayDirectProductEnabled ? 1 : 0
        );
        $this->configuration->updateValue(
            Config::MOLLIE_APPLE_PAY_DIRECT_CART,
            $isApplePayDirectCartEnabled ? 1 : 0
        );
        $this->configuration->updateValue(
            Config::MOLLIE_APPLE_PAY_DIRECT_STYLE,
            $applePaySettings['buttonStyle'] ?? 0
        );
        $this->configuration->updateValue(
            Config::MOLLIE_APPLE_PAY_DIRECT_EXCLUDED_CARRIERS,
            json_encode(array_values(array_map('intval', $applePaySettings['excludedCarriers'] ?? [])))
        );
    }

    /**
     * Handle voucher specific settings
     *
     * @param array $settings Settings data
     */
    private function handleVoucherSettings(array $settings): void
    {
        $voucherCategory = $settings['voucherCategory'] ?? 'none';

        // Convert 'none' to the config constant value
        if ($voucherCategory === 'none') {
            $voucherCategory = Config::MOLLIE_VOUCHER_CATEGORY_NULL;
        }

        $this->configuration->updateValue(
            Config::MOLLIE_VOUCHER_CATEGORY,
            $voucherCategory
        );
    }

    /**
     * Handle bank transfer specific settings
     *
     * @param array $settings Settings data
     */
    private function handleBankTransferSettings(array $settings): void
    {
        $dueDays = (int) $settings['bankTransferDueDays'];

        if ($dueDays >= 1 && $dueDays <= 90) {
            $this->configuration->updateValue(
                Config::MOLLIE_BANKTRANSFER_DUE_DAYS,
                $dueDays
            );
        }
    }

    /**
     * Fetch payment method data from Mollie API
     * Matches old SettingsSaveService behavior - always sync with API on save
     *
     * @param string $methodId Payment method ID
     *
     * @return array|null Method data from API or null if not found
     */
    private function fetchMethodFromApi(string $methodId): ?array
    {
        try {
            $mollieClient = $this->module->getApiClient();
            if (!$mollieClient) {
                $this->logger->warning('Cannot fetch payment method from API - client not configured', [
                    'method_id' => $methodId,
                ]);

                return null;
            }

            // Get all methods from Mollie API (same as old SettingsSaveService)
            $apiMethods = $this->apiService->getMethodsForConfig($mollieClient);

            // Find the specific method we're saving
            foreach ($apiMethods as $apiMethod) {
                if ($apiMethod['id'] === $methodId) {
                    return $apiMethod;
                }
            }

            $this->logger->warning('Payment method not found in Mollie API response', [
                'method_id' => $methodId,
                'available_methods' => array_column($apiMethods, 'id'),
            ]);

            return null;
        } catch (\Exception $e) {
            $this->logger->error('Failed to fetch payment method from Mollie API', [
                'method_id' => $methodId,
                'exception' => ExceptionUtility::getExceptions($e),
            ]);

            return null;
        }
    }

    private function handleCaptureSettings(string $methodId, array $settings): void
    {
        if (!in_array($methodId, Config::MOLLIE_MANUAL_CAPTURE_ELIGIBLE_METHODS) && !in_array($methodId, Config::MOLLIE_MANUAL_CAPTURE_METHODS)) {
            return;
        }

        if (!isset($settings['autoCapture'])) {
            return;
        }

        $autoCapture = $settings['autoCapture'];

        $this->configuration->updateValue(
            Config::MOLLIE_METHOD_AUTO_CAPTURE_ENABLED . $methodId,
            (int) ($autoCapture['enabled'] ?? false)
        );

        $this->configuration->updateValue(
            Config::MOLLIE_METHOD_AUTO_CAPTURE_STATUSES . $methodId,
            json_encode($autoCapture['statuses'] ?? [])
        );
    }
}
