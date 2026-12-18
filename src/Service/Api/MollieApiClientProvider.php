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
use Mollie\Adapter\Context;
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
 * Builds Mollie API clients and picks the key: the shop's key for new payments,
 * the key that owns the payment for existing transactions.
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

    /** @var Context */
    private $context;

    /** @var array<string, MollieApiClient|null> */
    private $clientCache = [];

    public function __construct(
        ConfigurationAdapter $configuration,
        ApiKeyService $apiKeyService,
        ModuleFactory $moduleFactory,
        PaymentMethodRepositoryInterface $paymentMethodRepository,
        ApiKeyHistoryService $apiKeyHistoryService,
        Context $context
    ) {
        $this->configuration = $configuration;
        $this->apiKeyService = $apiKeyService;
        $this->moduleFactory = $moduleFactory;
        $this->paymentMethodRepository = $paymentMethodRepository;
        $this->apiKeyHistoryService = $apiKeyHistoryService;
        $this->context = $context;
    }

    /**
     * The key that owns an existing transaction. An order whose stored key reference
     * matches a key configured in the shop gets that key straight away. Any other
     * order gets the first candidate that can read the transaction: its own key from
     * the history first, then the current key, so an order made with a key that was
     * rotated within the same profile (and may since be deleted in Mollie) uses the
     * new key, then the rest of the history. The order then stores the reference of
     * the key that worked, so the next lookup is direct.
     */
    public function resolveApiKeyForTransaction(string $transactionId, bool $subscriptionOrder = false): ?string
    {
        $payment = $this->paymentMethodRepository->getPaymentBy('transaction_id', $transactionId);
        $payment = is_array($payment) ? $payment : [];

        $shopId = $this->resolveShopIdFromPayment($payment);
        $storedRef = !empty($payment['api_key_ref']) ? (string) $payment['api_key_ref'] : null;

        $ownerKey = $storedRef ? $this->findApiKeyByReference($this->getConfiguredApiKeys($shopId), $storedRef) : null;

        if ($ownerKey) {
            return $ownerKey;
        }

        $candidateKeys = $this->buildCandidateKeys($shopId, $storedRef);

        if (empty($payment)) {
            $candidateKeys = $this->keepKeysOfShopMode($candidateKeys);
        }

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

            $apiKeyRef = ApiKeyReferenceUtility::fromApiKey($apiKey);

            if (!empty($payment) && $apiKeyRef !== $storedRef) {
                $this->paymentMethodRepository->updateApiKeyRef($transactionId, $apiKeyRef);
            }

            return $apiKey;
        }

        return $firstUsableKey;
    }

    public function resolveShopIdForTransaction(string $transactionId): ?int
    {
        $payment = $this->paymentMethodRepository->getPaymentBy('transaction_id', $transactionId);

        return $this->resolveShopIdFromPayment(is_array($payment) ? $payment : []);
    }

    /**
     * @param string[] $apiKeys
     */
    private function findApiKeyByReference(array $apiKeys, string $apiKeyRef): ?string
    {
        foreach ($apiKeys as $apiKey) {
            if (ApiKeyReferenceUtility::fromApiKey($apiKey) === $apiKeyRef) {
                return $apiKey;
            }
        }

        return null;
    }

    /**
     * Keys to try for a transaction whose key is not configured, most likely first:
     * the history key the order stored, the shop's key for the current mode, the
     * other keys the shop used before (newest first), then the shop's key for the
     * other mode (orders from before a switch between test and live).
     *
     * @return string[]
     */
    private function buildCandidateKeys(?int $shopId, ?string $storedRef): array
    {
        $configuredKeys = $this->getConfiguredApiKeys($shopId);
        $historyKeys = $this->apiKeyHistoryService->findForShop($shopId ?: $this->context->getShopId());
        $storedKey = $storedRef ? $this->findApiKeyByReference($historyKeys, $storedRef) : null;

        $keys = [];

        foreach (array_merge([$storedKey], array_slice($configuredKeys, 0, 1), $historyKeys, array_slice($configuredKeys, 1)) as $key) {
            if ($key && !in_array($key, $keys, true)) {
                $keys[] = $key;
            }
        }

        return $keys;
    }

    /**
     * A transaction the shop has no payment row for yet (a subscription renewal) is
     * only read with keys of the shop's mode, so a test payment never creates an
     * order in a live shop.
     *
     * @param string[] $apiKeys
     *
     * @return string[]
     */
    private function keepKeysOfShopMode(array $apiKeys): array
    {
        $environment = $this->getEnvironment();

        return array_values(array_filter($apiKeys, function (string $apiKey) use ($environment): bool {
            return $this->getEnvironmentOfApiKey($apiKey) === $environment;
        }));
    }

    /**
     * @return string[] the key for the current mode first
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

    private function resolveShopIdFromPayment(array $payment): ?int
    {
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
     * When $shopId is null the current shop context is used.
     */
    public function resolveApiKeyForShop(?int $shopId = null): ?string
    {
        $keyConfig = $this->isLiveEnvironment()
            ? Config::MOLLIE_API_KEY
            : Config::MOLLIE_API_KEY_TEST;

        return $this->configuration->get($keyConfig, $shopId);
    }

    public function getForShop(?int $shopId = null, bool $subscriptionOrder = false): ?MollieApiClient
    {
        $apiKey = $this->resolveApiKeyForShop($shopId);

        if (!$apiKey) {
            return null;
        }

        return $this->getForApiKey($apiKey, $subscriptionOrder, $this->getEnvironment());
    }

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

    public function resolveApiKeyRefForShop(?int $shopId = null): ?string
    {
        $apiKey = $this->resolveApiKeyForShop($shopId);

        return $apiKey ? ApiKeyReferenceUtility::fromApiKey($apiKey) : null;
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
