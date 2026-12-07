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

use Mollie\Shared\Infrastructure\Repository\ReadOnlyRepositoryInterface;

if (!defined('_PS_VERSION_')) {
    exit;
}

interface MolApiKeyHistoryRepositoryInterface extends ReadOnlyRepositoryInterface
{
    public function existsForShop(int $shopId, string $apiKeyRef): bool;

    public function findLatestByReference(string $apiKeyRef): ?\MolApiKeyHistory;

    /**
     * @return \MolApiKeyHistory[] newest first
     */
    public function findByShop(int $shopId): array;

    public function persist(\MolApiKeyHistory $entry): void;
}
