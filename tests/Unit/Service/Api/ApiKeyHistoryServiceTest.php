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

namespace Mollie\Tests\Unit\Service\Api;

use Mollie\Repository\MolApiKeyHistoryRepositoryInterface;
use Mollie\Service\Api\ApiKeyHistoryService;
use Mollie\Utility\ApiKeyReferenceUtility;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class ApiKeyHistoryServiceTest extends TestCase
{
    const API_KEY = 'test_previouskeyaaaaaaaaaaaaaaaaaaaaaa';

    /** @var MolApiKeyHistoryRepositoryInterface|MockObject */
    private $repository;

    protected function setUp(): void
    {
        $this->repository = $this->createMock(MolApiKeyHistoryRepositoryInterface::class);
    }

    public function testRecordStoresTheKeyEncryptedWithItsReference(): void
    {
        $saved = null;
        $this->repository->method('existsForShop')->willReturn(false);
        $this->repository->expects($this->once())->method('persist')->willReturnCallback(function (\MolApiKeyHistory $entry) use (&$saved) {
            $saved = $entry;
        });

        (new ApiKeyHistoryService($this->repository))->record(2, self::API_KEY);

        self::assertSame(2, $saved->id_shop);
        self::assertSame(ApiKeyReferenceUtility::fromApiKey(self::API_KEY), $saved->api_key_ref);
        self::assertStringNotContainsString(self::API_KEY, $saved->api_key);
        self::assertSame(self::API_KEY, (new \PhpEncryption(_NEW_COOKIE_KEY_))->decrypt($saved->api_key));
    }

    public function testRecordSkipsAKeyTheShopAlreadyHas(): void
    {
        $this->repository->method('existsForShop')->willReturn(true);
        $this->repository->expects($this->never())->method('persist');

        (new ApiKeyHistoryService($this->repository))->record(1, self::API_KEY);
    }

    public function testRecordSkipsAnEmptyKey(): void
    {
        $this->repository->expects($this->never())->method('persist');

        (new ApiKeyHistoryService($this->repository))->record(1, '  ');
    }

    public function testFindForShopDecryptsKeysAndSkipsUnreadableOnes(): void
    {
        $readable = new \MolApiKeyHistory();
        $readable->api_key = (new \PhpEncryption(_NEW_COOKIE_KEY_))->encrypt(self::API_KEY);

        $unreadable = new \MolApiKeyHistory();
        $unreadable->api_key = 'not-encrypted-with-this-shop-key';

        $this->repository->method('findByShop')->with(1)->willReturn([$readable, $unreadable]);

        self::assertSame([self::API_KEY], (new ApiKeyHistoryService($this->repository))->findForShop(1));
    }

    public function testFindByReferenceReturnsNullWhenUnknown(): void
    {
        $this->repository->method('findLatestByReference')->willReturn(null);

        self::assertNull((new ApiKeyHistoryService($this->repository))->findByReference('unknown'));
    }
}
