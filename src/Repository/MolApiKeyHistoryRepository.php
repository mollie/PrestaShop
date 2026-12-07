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

namespace Mollie\Repository;

use Mollie\Shared\Infrastructure\Repository\AbstractRepository;

if (!defined('_PS_VERSION_')) {
    exit;
}

class MolApiKeyHistoryRepository extends AbstractRepository implements MolApiKeyHistoryRepositoryInterface
{
    public function __construct()
    {
        parent::__construct(\MolApiKeyHistory::class);
    }

    public function existsForShop(int $shopId, string $apiKeyRef): bool
    {
        return null !== $this->findOneBy(['id_shop' => $shopId, 'api_key_ref' => $apiKeyRef]);
    }

    public function findLatestByReference(string $apiKeyRef): ?\MolApiKeyHistory
    {
        /** @var \MolApiKeyHistory|false $entry */
        $entry = $this->newestFirst(['api_key_ref' => $apiKeyRef])->getFirst();

        return $entry ?: null;
    }

    public function findByShop(int $shopId): array
    {
        return $this->newestFirst(['id_shop' => $shopId])->getResults();
    }

    private function newestFirst(array $criteria): \PrestaShopCollection
    {
        $collection = new \PrestaShopCollection(\MolApiKeyHistory::class);

        foreach ($criteria as $field => $value) {
            $collection->where($field, '=', $value);
        }

        return $collection->orderBy('id_mol_api_key_history', 'desc');
    }

    public function persist(\MolApiKeyHistory $entry): void
    {
        $entry->save();
    }
}
