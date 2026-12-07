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

namespace Mollie\Service\Api;

use Mollie\Adapter\ConfigurationAdapter;
use Mollie\Api\MollieApiClient;
use Mollie\Config\Config;
use Mollie\Factory\ModuleFactory;
use Mollie\Repository\PaymentMethodRepositoryInterface;
use Mollie\Service\ApiKeyService;
use Mollie\Utility\ApiKeyReferenceUtility;
use Mollie\Utility\TransactionUtility;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Central place that builds Mollie API clients.
 *
 * All API key selection lives here so that, in multistore setups and after key
 * migrations, actions on an order can be pointed at the key that owns the
 * payment instead of whatever key happens to be configured on the current shop.
 * Previously every caller resolved the key itself and called
 * `$module->getApiClient()` directly (~60 call sites), which made that
 * impossible to do consistently.
 */
class MollieApiClientProvider
{
    /** @var ConfigurationAdapter */
    private $configuration;

    /** @var ApiKeyService */
    private $apiKeyService;

    /** @var ModuleFactory */
    private $moduleFactory;

    /** @var PaymentMethodRepositoryInterface */
    private $paymentMethodRepository;

    /** @var ApiKeyHistoryService */
    private $apiKeyHistoryService;

    /** @var array<string, MollieApiClient|null> clients cached per API key */
    private $clientCache = [];

    public function __construct(
        ConfigurationAdapter $configuration,
        ApiKeyService $apiKeyService,
        ModuleFactory $moduleFactory,
        PaymentMethodRepositoryInterface $paymentMethodRepository,
        ApiKeyHistoryService $apiKeyHistoryService
    ) {
        $this->configuration = $configuration;
        $this->apiKeyService = $apiKeyService;
        $this->moduleFactory = $moduleFactory;
        $this->paymentMethodRepository = $paymentMethodRepository;
        $this->apiKeyHistoryService = $apiKeyHistoryService;
    }

    /**
     * Build the API client for an existing transaction, using the key that created it.
     */
    public function getForTransaction(string $transactionId, bool $subscriptionOrder = false): ?MollieApiClient
    {
        $apiKey = $this->resolveApiKeyForTransaction($transactionId, $subscriptionOrder);

        if (!$apiKey) {
            return null;
        }

        return $this->getForApiKey($apiKey, $subscriptionOrder);
    }

    /**
     * The key that owns an existing transaction. An order whose stored key reference
     * matches a key configured in the shop gets that key straight away. Any other
     * order gets the first candidate that can read the transaction: the current key
     * first, so an order made with a key that was rotated within the same profile
     * (and may since be deleted in Mollie) uses the new key, then the keys kept in
     * the key history. An order without a reference then gets the reference of the
     * key that worked, so the next lookup is direct.
     */
    public function resolveApiKeyForTransaction(string $transactionId, bool $subscriptionOrder = false): ?string
    {
        $payment = $this->paymentMethodRepository->getPaymentBy('transaction_id', $transactionId);
        $payment = is_array($payment) ? $payment : [];

        $shopId = $this->resolveShopIdFromPayment($payment);
        $storedRef = !empty($payment['api_key_ref']) ? (string) $payment['api_key_ref'] : null;

        $ownerKey = $storedRef ? $this->findConfiguredApiKeyByReference($shopId, $storedRef) : null;

        if ($ownerKey) {
            return $ownerKey;
        }

        $candidateKeys = $this->buildCandidateKeys($shopId);

        if (count($candidateKeys) < 2) {
            return $candidateKeys[0] ?? null;
        }

        $isOrderTransaction = TransactionUtility::isOrderTransaction($transactionId);
        $firstUsableKey = null;

        foreach ($candidateKeys as $apiKey) {
            $client = $this->getForApiKey($apiKey, $subscriptionOrder);

            if (!$client) {
                continue;
            }

            $firstUsableKey = $firstUsableKey ?? $apiKey;

            if (!$this->clientCanAccessTransaction($client, $transactionId, $isOrderTransaction)) {
                continue;
            }

            if (!empty($payment) && null === $storedRef) {
                $this->paymentMethodRepository->updateApiKeyRef($transactionId, $this->getApiKeyReference($apiKey));
            }

            return $apiKey;
        }

        return $firstUsableKey;
    }

    private function findConfiguredApiKeyByReference(?int $shopId, string $apiKeyRef): ?string
    {
        foreach ($this->getConfiguredApiKeys($shopId) as $apiKey) {
            if ($this->getApiKeyReference($apiKey) === $apiKeyRef) {
                return $apiKey;
            }
        }

        return null;
    }

    /**
     * Keys to try for a transaction whose key is unknown, most likely first: the
     * shop's key for the current mode, the keys the shop used before (newest
     * first), then the shop's key for the other mode (orders from before a switch
     * between test and live).
     *
     * @return string[]
     */
    private function buildCandidateKeys(?int $shopId): array
    {
        $configuredKeys = $this->getConfiguredApiKeys($shopId);
        $historyKeys = $this->apiKeyHistoryService->findForShop($this->resolveShopId($shopId));

        $keys = [];

        foreach (array_merge(array_slice($configuredKeys, 0, 1), $historyKeys, array_slice($configuredKeys, 1)) as $key) {
            if ($key && !in_array($key, $keys, true)) {
                $keys[] = $key;
            }
        }

        return $keys;
    }

    /**
     * The shop's configured keys, the one for the current mode first.
     *
     * @return string[]
     */
    private function getConfiguredApiKeys(?int $shopId): array
    {
        $currentKey = $this->resolveApiKeyForShop($shopId);
        $otherKey = $this->configuration->get(
            $this->isLiveEnvironment() ? Config::MOLLIE_API_KEY_TEST : Config::MOLLIE_API_KEY,
            $shopId
        );

        return array_values(array_filter([$currentKey, $otherKey]));
    }

    /**
     * Whether a client can fetch the given transaction (i.e. its key owns it).
     */
    private function clientCanAccessTransaction(MollieApiClient $client, string $transactionId, bool $isOrderTransaction): bool
    {
        $endpoint = $isOrderTransaction ? $client->orders : $client->payments;

        try {
            $endpoint->get($transactionId);
        } catch (\Throwable $e) {
            return false;
        }

        return true;
    }

    private function resolveShopId(?int $shopId): int
    {
        return $shopId ?: (int) \Context::getContext()->shop->id;
    }

    /**
     * Find which shop created a transaction, from its stored payment row.
     */
    private function resolveShopIdFromPayment(array $payment): ?int
    {
        if (empty($payment)) {
            return null;
        }

        if (!empty($payment['order_id'])) {
            $order = new \Order((int) $payment['order_id']);
            if (\Validate::isLoadedObject($order)) {
                return (int) $order->id_shop;
            }
        }

        if (!empty($payment['cart_id'])) {
            $cart = new \Cart((int) $payment['cart_id']);
            if (\Validate::isLoadedObject($cart)) {
                return (int) $cart->id_shop;
            }
        }

        return null;
    }

    /**
     * Resolve the API key configured for a given shop (multistore aware).
     * When $shopId is null the current shop context is used.
     */
    public function resolveApiKeyForShop(?int $shopId = null): ?string
    {
        $keyConfig = $this->isLiveEnvironment()
            ? Config::MOLLIE_API_KEY
            : Config::MOLLIE_API_KEY_TEST;

        return $this->configuration->get($keyConfig, $shopId);
    }

    /**
     * Build (and cache) an API client for the key configured on the given shop.
     */
    public function getForShop(?int $shopId = null, bool $subscriptionOrder = false): ?MollieApiClient
    {
        $apiKey = $this->resolveApiKeyForShop($shopId);

        if (!$apiKey) {
            return null;
        }

        return $this->getForApiKey($apiKey, $subscriptionOrder, $this->getEnvironment());
    }

    /**
     * Build (and cache) an API client for an explicit API key. This is the single
     * point of client creation; key-selection strategies (per shop, per order,
     * key history) resolve to a key and then call through here.
     */
    public function getForApiKey(string $apiKey, bool $subscriptionOrder = false, ?int $environment = null): ?MollieApiClient
    {
        $environment = $environment ?? $this->getEnvironmentOfApiKey($apiKey);
        $cacheKey = md5($apiKey) . ':' . $environment . ($subscriptionOrder ? ':sub' : '');

        if (array_key_exists($cacheKey, $this->clientCache)) {
            return $this->clientCache[$cacheKey];
        }

        $moduleVersion = (string) $this->moduleFactory->getModuleVersion();

        return $this->clientCache[$cacheKey] = $this->apiKeyService->setApiKey(
            $apiKey,
            $moduleVersion,
            $subscriptionOrder,
            $environment
        );
    }

    /**
     * A stable, non-reversible reference for an API key. Stored against an order
     * so we can later tell which of the known keys (order shop, current shop,
     * key history) created it, without storing the key on the order.
     */
    public function getApiKeyReference(string $apiKey): string
    {
        return ApiKeyReferenceUtility::fromApiKey($apiKey);
    }

    /**
     * The reference of the key currently configured on the given shop, or null
     * when no key is configured.
     */
    public function resolveApiKeyRefForShop(?int $shopId = null): ?string
    {
        $apiKey = $this->resolveApiKeyForShop($shopId);

        if (!$apiKey) {
            return null;
        }

        return $this->getApiKeyReference($apiKey);
    }

    /**
     * Old keys can be of the other mode (orders from before a switch between test
     * and live), so a key is checked against its own prefix, not the shop's mode.
     */
    private function getEnvironmentOfApiKey(string $apiKey): int
    {
        return 0 === strpos($apiKey, 'live_') ? Config::ENVIRONMENT_LIVE : Config::ENVIRONMENT_TEST;
    }

    private function getEnvironment(): int
    {
        return (int) $this->configuration->get(Config::MOLLIE_ENVIRONMENT);
    }

    private function isLiveEnvironment(): bool
    {
        return Config::ENVIRONMENT_LIVE === $this->getEnvironment();
    }
}
