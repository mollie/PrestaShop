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
use Mollie\Adapter\ToolsAdapter;
use Mollie\Builder\ApiTestFeedbackBuilder;
use Mollie\Config\Config;
use Mollie\Exception\MollieException;
use Mollie\Logger\LoggerInterface;
use Mollie\Service\Api\ApiKeyHistoryService;
use Mollie\Service\MultistoreSettingsContextGuard;
use Mollie\Service\PaymentMethod\EnvironmentSettingsCopyService;
use Mollie\Utility\ExceptionUtility;

if (!defined('_PS_VERSION_')) {
    exit;
}

class AdminMollieAuthenticationController extends ModuleAdminController
{
    const FILE_NAME = 'AdminMollieAuthenticationController';

    /** @var Mollie */
    public $module;

    /** @var ToolsAdapter */
    private $tools;

    /** @var ConfigurationAdapter */
    private $configuration;

    /** @var MultistoreSettingsContextGuard */
    private $multistoreSettingsContextGuard;

    public function __construct()
    {
        parent::__construct();
        $this->bootstrap = true;
        $this->context = Context::getContext();
        $this->tools = $this->module->getService(ToolsAdapter::class);
        $this->configuration = $this->module->getService(ConfigurationAdapter::class);
        $this->multistoreSettingsContextGuard = $this->module->getService(MultistoreSettingsContextGuard::class);
    }

    public function init(): void
    {
        parent::init();

        /** @var LoggerInterface $logger */
        $logger = $this->module->getService(LoggerInterface::class);

        $jsPath = 'views/js/admin/library/dist/assets/authorization.js';
        $isBuilt = file_exists($this->module->getLocalPath() . $jsPath);
        $this->context->smarty->assign('mollieAuthJsUrl', $isBuilt ? $this->module->getPathUri() . $jsPath . '?v=' . $this->module->version : '');

        if (!$isBuilt) {
            $this->errors[] = $this->module->l('This page cannot be displayed because its compiled files are missing. Reinstall the module from the official release ZIP, or build the files as described in README_DEV.md.', self::FILE_NAME);
        }

        if ($isBuilt) {
            $this->context->controller->addCSS(
                $this->module->getPathUri() . 'views/css/admin/library/globals.css?v=' . $this->module->version,
                'all',
                null,
                false
            );
        }

        Media::addJsDef([
            'mollieAuthAjaxUrl' => $this->context->link->getAdminLink('AdminMollieAuthentication'),
        ]);

        Media::addJsDef([
            'mollieAuthTranslations' => [
                'mode' => $this->module->l('Mode', self::FILE_NAME),
                'modeDescription' => $this->module->l('Choose operational mode for API.', self::FILE_NAME),
                'live' => $this->module->l('Live', self::FILE_NAME),
                'test' => $this->module->l('Test', self::FILE_NAME),
                'testApiKey' => $this->module->l('Test API Key', self::FILE_NAME),
                'liveApiKey' => $this->module->l('Live API Key', self::FILE_NAME),
                'apiKeyPlaceholder' => $this->module->l('Enter your API key here', self::FILE_NAME),
                'apiKeyDescription' => $this->module->l('Required for connecting to the %s mode.', self::FILE_NAME),
                'previousApiKeyToggle' => $this->module->l('Changed your API key before this update? Add the previous key', self::FILE_NAME),
                'previousApiKeyDescription' => $this->module->l('Only needed if you replaced your API key with a key from another Mollie profile before updating the module. Orders paid with the old key can then still be refunded, captured and updated. The key is stored encrypted and never shown again.', self::FILE_NAME),
                'previousApiKeyPlaceholder' => $this->module->l('Enter the previous API key', self::FILE_NAME),
                'addPreviousApiKey' => $this->module->l('Add previous key', self::FILE_NAME),
                'previousApiKeyAdded' => $this->module->l('Previous key added', self::FILE_NAME),
                'connect' => $this->module->l('Connect', self::FILE_NAME),
                'connecting' => $this->module->l('Connecting...', self::FILE_NAME),
                'connected' => $this->module->l('Connected', self::FILE_NAME),
                'connectedSuccessfully' => $this->module->l('Connected successfully!', self::FILE_NAME),
                'show' => $this->module->l('Show', self::FILE_NAME),
                'hide' => $this->module->l('Hide', self::FILE_NAME),
                'whereApiKey' => $this->module->l('Where can I find my API key?', self::FILE_NAME),
                'needHelp' => $this->module->l('Need Help?', self::FILE_NAME),
                'getStarted' => $this->module->l('Get started', self::FILE_NAME),
                'mollieDocumentation' => $this->module->l('Mollie documentation', self::FILE_NAME),
                'paymentsQuestions' => $this->module->l('Payments related questions', self::FILE_NAME),
                'contactMollieSupport' => $this->module->l('Contact Mollie Support', self::FILE_NAME),
                'integrationQuestions' => $this->module->l('Integration questions', self::FILE_NAME),
                'contactModuleDeveloper' => $this->module->l('Contact module developer', self::FILE_NAME),
                'newToMollie' => $this->module->l('New to Mollie?', self::FILE_NAME),
                'createAccount' => $this->module->l('Create a Mollie account', self::FILE_NAME),
                'apiConfiguration' => $this->module->l('API Configuration', self::FILE_NAME),
                'selectModeDescription' => $this->module->l('Select your operational mode and input API keys below.', self::FILE_NAME),
                'connectionFailed' => $this->module->l('Connection failed. Please check your API key.', self::FILE_NAME),
                'failedToLoadSettings' => $this->module->l('Failed to load current settings', self::FILE_NAME),
                'failedToSwitchEnvironment' => $this->module->l('Failed to switch environment', self::FILE_NAME),
                'switchEnvironment' => $this->module->l('Switch Environment', self::FILE_NAME),
                'confirmSwitchEnvironment' => $this->module->l('Are you sure you want to switch to %s environment?', self::FILE_NAME),
                'cancel' => $this->module->l('Cancel', self::FILE_NAME),
                'switchTo' => $this->module->l('Switch to %s', self::FILE_NAME),
                'multistoreRestrictedTitle' => $this->module->l('Select a specific shop', self::FILE_NAME),
                'multistoreRestrictedMessage' => $this->module->l('Mollie API keys are saved per shop. To configure them, switch from "All stores" to a single shop using the shop selector at the top of the page.', self::FILE_NAME),
                'testModeHint' => $this->module->l('Test mode lets you try out your payment methods without taking real payments. When you are ready to go live, you can bring that setup with you instead of configuring everything again.', self::FILE_NAME),
                'copyTestToLiveOption' => $this->module->l('Copy my Test payment method settings to Live', self::FILE_NAME),
                'copyTestToLivePending' => $this->module->l('Your Test settings will be copied as soon as you connect your Live API key.', self::FILE_NAME),
                'copyTestToLiveSuccess' => $this->module->l('Test settings copied to Live.', self::FILE_NAME),
                'copyTestToLiveError' => $this->module->l('Failed to copy Test settings to Live.', self::FILE_NAME),
            ],
        ]);

        Media::addJsDef([
            'mollieAuthAjaxUrl' => $this->context->link->getAdminLink('AdminMollieAuthentication'),
            'mollieAuthConfig' => [
                'multistoreRestricted' => !$this->multistoreSettingsContextGuard->canEditSettings(),
            ],
        ]);

        try {
            $this->initCloudSyncAndPsAccounts();
        } catch (Exception $e) {
            $logger->error('Failed to initiate cloud sync and ps accounts', [
                'context' => [],
                'exceptions' => ExceptionUtility::getExceptions($e),
            ]);
        }

        $this->content .= $this->context->smarty->fetch(
            $this->module->getLocalPath() . 'views/templates/admin/authentication/authentication.tpl'
        );
    }

    private function initCloudSyncAndPsAccounts(): void
    {
        if (!(bool) $this->configuration->get(Config::MOLLIE_PS_ACCOUNTS_ONBOARDING_ENABLED)) {
            return;
        }

        $mboInstaller = new Prestashop\ModuleLibMboInstaller\DependencyBuilder($this->module);

        if (!$mboInstaller->areDependenciesMet()) {
            $dependencies = $mboInstaller->handleDependencies();
            $this->context->smarty->assign('dependencies', $dependencies);

            $this->content .= $this->context->smarty->fetch($this->module->getLocalPath() . 'views/templates/admin/dependency_builder.tpl');

            return;
        }

        $this->context->smarty->assign('module_dir', $this->module->getPathUri());
        $moduleManager = PrestaShop\PrestaShop\Core\Addon\Module\ModuleManagerBuilder::getInstance()->build();

        /** @var LoggerInterface $logger * */
        $logger = $this->module->getService(LoggerInterface::class);

        try {
            $accountsFacade = $this->module->getService('Mollie.PsAccountsFacade');
            $accountsService = $accountsFacade->getPsAccountsService();
        } catch (PrestaShop\PsAccountsInstaller\Installer\Exception\InstallerException $e) {
            try {
                $accountsInstaller = $this->module->getService('Mollie.PsAccountsInstaller');
                $accountsInstaller->install();
                $accountsFacade = $this->module->getService('Mollie.PsAccountsFacade');
                $accountsService = $accountsFacade->getPsAccountsService();
            } catch (Exception $e) {
                $this->context->controller->errors[] = $e->getMessage();

                $logger->error(sprintf('%s - Failed to install ps_accounts', self::FILE_NAME), [
                    'exceptions' => ExceptionUtility::getExceptions($e),
                ]);

                return;
            }
        }

        try {
            Media::addJsDef([
                'contextPsAccounts' => $accountsFacade->getPsAccountsPresenter()
                    ->present($this->module->name),
            ]);

            // Retrieve Account CDN
            $this->context->smarty->assign('urlAccountsCdn', $accountsService->getAccountsCdn());
        } catch (\Throwable $e) {
            $this->context->controller->errors[] = $e->getMessage();

            $logger->error(sprintf('%s - Failed to load ps accounts CDN', self::FILE_NAME), [
                'exceptions' => ExceptionUtility::getExceptions($e),
            ]);
        }

        if ($moduleManager->isInstalled('ps_eventbus')) {
            $eventbusModule = \Module::getInstanceByName('ps_eventbus');
            if ($eventbusModule && version_compare($eventbusModule->version, '1.9.0', '>=')) {
                /** @phpstan-ignore-next-line PHPStan does not recognize the event bus module, so it doesn't know it has getService function */
                $eventbusPresenterService = $eventbusModule->getService('PrestaShop\Module\PsEventbus\Service\PresenterService');

                $this->context->smarty->assign('urlCloudsync', Config::PS_CLOUDSYNC_CDC);
                $this->addJs($this->module->getPathUri() . '/views/js/admin/cloudsync.js');
                Media::addJsDef([
                    'contextPsEventbus' => $eventbusPresenterService->expose($this->module, Config::PS_EVENTBUS_CONTEXT),
                ]);
            }
        }

        $this->content .= $this->context->smarty->fetch($this->module->getLocalPath() . 'views/templates/admin/cloudsync.tpl');

        return;
    }

    public function displayAjax(): void
    {
        if (!$this->tools->isSubmit('ajax')) {
            return;
        }

        $action = $this->tools->getValue('action');

        $settingsMutatingActions = ['saveApiKey', 'addPreviousApiKey', 'switchEnvironment', 'copyTestSettingsToLive'];

        if (in_array($action, $settingsMutatingActions, true) && !$this->multistoreSettingsContextGuard->canEditSettings()) {
            $this->ajaxRender(json_encode([
                'success' => false,
                'message' => $this->module->l('Select a specific shop before changing Mollie settings. API keys are saved per shop and cannot be edited for "All stores" or a shop group.', self::FILE_NAME),
            ]));

            return;
        }

        switch ($action) {
            case 'testApiKeys':
                $this->ajaxTestApiKeys();
                break;
            case 'getCurrentSettings':
                $this->ajaxGetCurrentSettings();
                break;
            case 'saveApiKey':
                $this->ajaxSaveApiKey();
                break;
            case 'addPreviousApiKey':
                $this->ajaxAddPreviousApiKey();
                break;
            case 'switchEnvironment':
                $this->ajaxSwitchEnvironment();
                break;
            case 'copyTestSettingsToLive':
                $this->ajaxCopyTestSettingsToLive();
                break;
            default:
                $this->ajaxRender(json_encode([
                    'success' => false,
                    'message' => 'Invalid action',
                ]));
                break;
        }
    }

    private function ajaxCopyTestSettingsToLive(): void
    {
        /** @var LoggerInterface $logger */
        $logger = $this->module->getService(LoggerInterface::class);

        try {
            /** @var EnvironmentSettingsCopyService $environmentSettingsCopyService */
            $environmentSettingsCopyService = $this->module->getService(EnvironmentSettingsCopyService::class);

            $result = $environmentSettingsCopyService->copy((int) $this->context->shop->id);

            if ($result['liveKeyMissing']) {
                $this->ajaxRender(json_encode([
                    'success' => false,
                    'message' => $this->module->l('A valid Live API key is required before Test settings can be copied.', self::FILE_NAME),
                ]));

                return;
            }

            $this->ajaxRender(json_encode([
                'success' => true,
                'data' => [
                    'copied' => $result['copied'],
                ],
            ]));
        } catch (Exception $e) {
            $logger->error(sprintf('%s - Failed to copy test settings to live', self::FILE_NAME), [
                'exceptions' => ExceptionUtility::getExceptions($e),
            ]);

            $this->ajaxRender(json_encode([
                'success' => false,
                'message' => $this->module->l('Failed to copy Test settings to Live.', self::FILE_NAME),
            ]));
        }
    }

    private function ajaxTestApiKeys(): void
    {
        $testKey = $this->tools->getValue('testKey');
        $liveKey = $this->tools->getValue('liveKey');

        $apiTestFeedbackBuilder = $this->module->getService(ApiTestFeedbackBuilder::class);
        $apiTestFeedbackBuilder->setTestKey($testKey);
        $apiTestFeedbackBuilder->setLiveKey($liveKey);
        $apiKeysTestInfo = $apiTestFeedbackBuilder->buildParams();

        $this->context->smarty->assign($apiKeysTestInfo);
        $this->ajaxRender(json_encode([
            'success' => true,
            'data' => $apiKeysTestInfo,
        ]));
    }

    private function ajaxGetCurrentSettings(): void
    {
        $testApiKey = $this->configuration->get(Config::MOLLIE_API_KEY_TEST);
        $liveApiKey = $this->configuration->get(Config::MOLLIE_API_KEY);
        $environment = $this->configuration->get(Config::MOLLIE_ENVIRONMENT);

        $testKeyValid = $this->isStoredApiKeyUsable($testApiKey, true);
        $liveKeyValid = $this->isStoredApiKeyUsable($liveApiKey, false);

        $this->ajaxRender(json_encode([
            'success' => true,
            'data' => [
                'test_api_key' => $testApiKey ?: '',
                'live_api_key' => $liveApiKey ?: '',
                'environment' => $environment ? 'live' : 'test',
                'is_configured' => !empty($testApiKey) || !empty($liveApiKey),
                'is_connected' => $environment ? $liveKeyValid : $testKeyValid,
                'test_key_valid' => $testKeyValid,
                'live_key_valid' => $liveKeyValid,
            ],
        ]));
    }

    /**
     * Judges each stored key on its own so that one the current format check rejects cannot
     * stop the page from rendering the other, which is the only way a merchant can replace it.
     *
     * @param string|null $apiKey
     */
    private function isStoredApiKeyUsable($apiKey, bool $isTestKey): bool
    {
        if (!$apiKey) {
            return false;
        }

        /** @var LoggerInterface $logger */
        $logger = $this->module->getService(LoggerInterface::class);

        try {
            $apiTestFeedbackBuilder = $this->module->getService(ApiTestFeedbackBuilder::class);
            $keyInfo = $apiTestFeedbackBuilder->getApiKeyInfo($apiKey, $isTestKey);

            $isUsable = !empty($keyInfo['status']) && empty($keyInfo['warning']);

            if (!$isUsable) {
                $logger->warning(sprintf('%s - The stored %s API key was not accepted', self::FILE_NAME, $isTestKey ? 'test' : 'live'));
            }

            return $isUsable;
        } catch (Exception $e) {
            $logger->error(sprintf('%s - Could not validate the stored %s API key', self::FILE_NAME, $isTestKey ? 'test' : 'live'), [
                'exceptions' => ExceptionUtility::getExceptions($e),
            ]);

            return false;
        }
    }

    private function ajaxSaveApiKey(): void
    {
        try {
            $apiKey = $this->tools->getValue('api_key');
            $environment = $this->tools->getValue('environment');

            if (!$apiKey || !$environment) {
                throw new MollieException($this->module->l('Missing required parameters', self::FILE_NAME));
            }

            $apiTestFeedbackBuilder = $this->module->getService(ApiTestFeedbackBuilder::class);

            $isTestKey = ($environment === 'test');
            $keyInfo = $apiTestFeedbackBuilder->getApiKeyInfo($apiKey, $isTestKey);

            if (!$keyInfo['status']) {
                $this->ajaxRender(json_encode([
                    'success' => false,
                    'message' => 'API key validation failed: Key does not exist or is invalid',
                ]));

                return;
            }

            if ($keyInfo['warning']) {
                $expectedPrefix = $isTestKey ? 'test_' : 'live_';
                $this->ajaxRender(json_encode([
                    'success' => false,
                    'message' => "API key validation failed: Key must start with '{$expectedPrefix}'",
                ]));

                return;
            }

            $configKey = ($environment === 'live') ? Config::MOLLIE_API_KEY : Config::MOLLIE_API_KEY_TEST;

            $previousApiKey = (string) $this->configuration->get($configKey);
            if ($previousApiKey && $previousApiKey !== $apiKey) {
                $this->getApiKeyHistoryService()->record((int) $this->context->shop->id, $previousApiKey);
            }

            $this->configuration->updateValue($configKey, $apiKey);

            $environmentValue = ($environment === 'live') ? Config::ENVIRONMENT_LIVE : Config::ENVIRONMENT_TEST;
            $this->configuration->updateValue(Config::MOLLIE_ENVIRONMENT, $environmentValue);

            /** @var \Mollie\Service\SegmentTracker $segmentTracker */
            $segmentTracker = $this->module->getService(\Mollie\Service\SegmentTracker::class);
            $segmentTracker->trackModuleConfigured(
                !empty($this->configuration->get(Config::MOLLIE_API_KEY_TEST)),
                !empty($this->configuration->get(Config::MOLLIE_API_KEY))
            );

            $this->ajaxRender(json_encode([
                'success' => true,
                'message' => 'API key saved successfully',
                'data' => [
                    'is_connected' => true,
                    'methods' => $keyInfo['methods'] ?? [],
                ],
            ]));
        } catch (MollieException $e) {
            $this->ajaxRender(json_encode([
                'success' => false,
                'message' => $e->getMessage(),
            ]));
        } catch (Exception $e) {
            $this->ajaxRender(json_encode([
                'success' => false,
                'message' => $this->module->l('Failed to save API key', self::FILE_NAME),
            ]));
        }
    }

    private function ajaxAddPreviousApiKey(): void
    {
        try {
            $apiKey = trim((string) $this->tools->getValue('api_key'));

            if ('' === $apiKey) {
                throw new MollieException($this->module->l('Missing required parameters', self::FILE_NAME));
            }

            $isTestKey = 0 === strpos($apiKey, 'test_');
            $apiTestFeedbackBuilder = $this->module->getService(ApiTestFeedbackBuilder::class);
            $keyInfo = $apiTestFeedbackBuilder->getApiKeyInfo($apiKey, $isTestKey);

            if (empty($keyInfo['status']) || !empty($keyInfo['warning'])) {
                $this->ajaxRender(json_encode([
                    'success' => false,
                    'message' => $this->module->l('API key validation failed: Key does not exist or is invalid', self::FILE_NAME),
                ]));

                return;
            }

            $this->getApiKeyHistoryService()->record((int) $this->context->shop->id, $apiKey);

            $this->ajaxRender(json_encode([
                'success' => true,
                'message' => $this->module->l('Previous key added', self::FILE_NAME),
            ]));
        } catch (MollieException $e) {
            $this->ajaxRender(json_encode([
                'success' => false,
                'message' => $e->getMessage(),
            ]));
        } catch (Exception $e) {
            $this->ajaxRender(json_encode([
                'success' => false,
                'message' => $this->module->l('Failed to save API key', self::FILE_NAME),
            ]));
        }
    }

    private function getApiKeyHistoryService(): ApiKeyHistoryService
    {
        /** @var ApiKeyHistoryService $apiKeyHistoryService */
        $apiKeyHistoryService = $this->module->getService(ApiKeyHistoryService::class);

        return $apiKeyHistoryService;
    }

    private function ajaxSwitchEnvironment(): void
    {
        try {
            $environment = $this->tools->getValue('environment');

            if (!$environment || !in_array($environment, ['test', 'live'])) {
                throw new MollieException($this->module->l('Invalid environment parameter. Must be "test" or "live"', self::FILE_NAME));
            }

            $environmentValue = ($environment === 'live') ? Config::ENVIRONMENT_LIVE : Config::ENVIRONMENT_TEST;

            $testApiKey = $this->configuration->get(Config::MOLLIE_API_KEY_TEST);
            $liveApiKey = $this->configuration->get(Config::MOLLIE_API_KEY);

            $apiKey = (string) (($environment === 'live') ? $liveApiKey : $testApiKey);
            $isConnected = $this->isStoredApiKeyUsable($apiKey, $environment === 'test');

            // The stored key would take Mollie out of the checkout, so the mode stays as it is.
            // The form still opens the tab, and Connect saves a working key together with the mode.
            if ($apiKey && !$isConnected) {
                $this->ajaxRender(json_encode([
                    'success' => false,
                    'code' => 'stored_key_rejected',
                    'message' => $this->module->l('The stored API key for this mode is not accepted. Enter a new key and connect to switch.', self::FILE_NAME),
                    'data' => [
                        'environment' => $environment,
                        'api_key' => $apiKey,
                    ],
                ]));

                return;
            }

            $this->configuration->updateValue(Config::MOLLIE_ENVIRONMENT, $environmentValue);

            $this->ajaxRender(json_encode([
                'success' => true,
                'message' => 'Environment switched successfully',
                'data' => [
                    'environment' => $environment,
                    'is_connected' => $isConnected,
                    'api_key' => $apiKey,
                ],
            ]));
        } catch (MollieException $e) {
            $this->ajaxRender(json_encode([
                'success' => false,
                'message' => $e->getMessage(),
            ]));
        } catch (Exception $e) {
            $this->ajaxRender(json_encode([
                'success' => false,
                'message' => $this->module->l('Failed to switch environment', self::FILE_NAME),
            ]));
        }
    }
}
