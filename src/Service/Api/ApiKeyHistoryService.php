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

namespace Mollie\Service\Api;

use Mollie\Repository\MolApiKeyHistoryRepositoryInterface;
use Mollie\Utility\ApiKeyReferenceUtility;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Keeps the API keys a shop used before, encrypted, so orders they created can
 * still be refunded, captured and updated by webhooks after the key changes.
 */
class ApiKeyHistoryService
{
    /** @var MolApiKeyHistoryRepositoryInterface */
    private $repository;

    /** @var \PhpEncryption|null */
    private $encryption;

    public function __construct(MolApiKeyHistoryRepositoryInterface $repository)
    {
        $this->repository = $repository;
    }

    public function record(int $shopId, string $apiKey): void
    {
        $apiKey = trim($apiKey);

        if ('' === $apiKey) {
            return;
        }

        $apiKeyRef = ApiKeyReferenceUtility::fromApiKey($apiKey);

        if ($this->repository->existsForShop($shopId, $apiKeyRef)) {
            return;
        }

        $entry = new \MolApiKeyHistory();
        $entry->id_shop = $shopId;
        $entry->api_key = $this->getEncryption()->encrypt($apiKey);
        $entry->api_key_ref = $apiKeyRef;
        $entry->created_at = date('Y-m-d H:i:s');

        $this->repository->persist($entry);
    }

    public function findByReference(string $apiKeyRef): ?string
    {
        $entry = $this->repository->findLatestByReference($apiKeyRef);

        if (!$entry) {
            return null;
        }

        return $this->decrypt($entry);
    }

    /**
     * @return string[] newest first
     */
    public function findForShop(int $shopId): array
    {
        $apiKeys = [];

        foreach ($this->repository->findByShop($shopId) as $entry) {
            $apiKey = $this->decrypt($entry);

            if (null !== $apiKey) {
                $apiKeys[] = $apiKey;
            }
        }

        return $apiKeys;
    }

    private function decrypt(\MolApiKeyHistory $entry): ?string
    {
        try {
            $apiKey = $this->getEncryption()->decrypt((string) $entry->api_key);
        } catch (\Exception $e) {
            return null;
        }

        return $apiKey ?: null;
    }

    private function getEncryption(): \PhpEncryption
    {
        if (null === $this->encryption) {
            $this->encryption = new \PhpEncryption(_NEW_COOKIE_KEY_);
        }

        return $this->encryption;
    }
}
