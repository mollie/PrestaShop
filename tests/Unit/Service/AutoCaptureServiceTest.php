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

namespace Mollie\Tests\Unit\Service;

use Mollie\Adapter\ConfigurationAdapter;
use Mollie\Config\Config;
use Mollie\Logger\LoggerInterface;
use Mollie\Repository\PaymentMethodRepositoryInterface;
use Mollie\Service\AutoCaptureService;
use Mollie\Service\CaptureService;
use PHPUnit\Framework\TestCase;

class AutoCaptureServiceTest extends TestCase
{
    private const SHIPPED = 4;

    /**
     * @dataProvider capturedOnShippedProvider
     */
    public function testCapturesOnConfiguredStatus(string $method, bool $manualCaptureSelected, bool $expectCapture): void
    {
        $captureService = $this->createMock(CaptureService::class);
        $captureService->method('isCaptured')->willReturn(false);
        $captureService->expects($expectCapture ? $this->once() : $this->never())
            ->method('handleCapture')
            ->with('tr_test', null, 7)
            ->willReturn(['success' => true]);

        $this->service($captureService, $method, $manualCaptureSelected)->handleAutoCaptureOnStatusChange(7, self::SHIPPED);
    }

    public function capturedOnShippedProvider(): array
    {
        return [
            'riverty is always authorized first' => ['riverty', false, true],
            'billink is always authorized first' => ['billink', false, true],
            'klarna with manual capture selected' => ['klarna', true, true],
            'klarna with automatic capture' => ['klarna', false, false],
            'ideal is never authorized first' => ['ideal', true, false],
        ];
    }

    public function testSkipsOrdersApiTransactionOfAlwaysManualMethod(): void
    {
        $captureService = $this->createMock(CaptureService::class);
        $captureService->expects($this->never())->method('handleCapture');

        $this->service($captureService, 'riverty', false, 'ord_test')->handleAutoCaptureOnStatusChange(7, self::SHIPPED);
    }

    private function service(CaptureService $captureService, string $method, bool $manualCaptureSelected, string $transactionId = 'tr_test'): AutoCaptureService
    {
        $repository = $this->createMock(PaymentMethodRepositoryInterface::class);
        $repository->method('getPaymentBy')->willReturn(['transaction_id' => $transactionId, 'method' => $method]);
        $repository->method('isManualCapture')->willReturn($manualCaptureSelected);

        $configuration = $this->createMock(ConfigurationAdapter::class);
        $configuration->method('get')->willReturnMap([
            [Config::MOLLIE_ENVIRONMENT, null, null, null, '0'],
            [Config::MOLLIE_METHOD_AUTO_CAPTURE_ENABLED . $method, null, null, null, '1'],
            [Config::MOLLIE_METHOD_AUTO_CAPTURE_STATUSES . $method, null, null, null, json_encode([(string) self::SHIPPED])],
        ]);

        return new AutoCaptureService($captureService, $repository, $configuration, $this->createMock(LoggerInterface::class));
    }
}
