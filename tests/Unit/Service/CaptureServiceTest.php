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

use Mollie\Api\Endpoints\PaymentCaptureEndpoint;
use Mollie\Api\Endpoints\PaymentEndpoint;
use Mollie\Api\MollieApiClient;
use Mollie\Api\Resources\Capture;
use Mollie\Api\Resources\Payment;
use Mollie\Config\Config;
use Mollie\Logger\LoggerInterface;
use Mollie\Service\CaptureService;
use Mollie\Service\OrderPaymentAmountService;
use Mollie\Service\OrderStatusService;
use PHPUnit\Framework\TestCase;

class CaptureServiceTest extends TestCase
{
    const MISSING_ORDER_ID = 999999;

    /** @var MollieApiClient */
    private $client;

    /** @var OrderStatusService|\PHPUnit\Framework\MockObject\MockObject */
    private $orderStatusService;

    protected function setUp(): void
    {
        $this->client = $this->getMockBuilder(MollieApiClient::class)
            ->disableOriginalConstructor()
            ->getMock();
        $this->client->payments = $this->getMockBuilder(PaymentEndpoint::class)
            ->disableOriginalConstructor()
            ->setMethods(['get'])
            ->getMock();
        $this->client->paymentCaptures = $this->getMockBuilder(PaymentCaptureEndpoint::class)
            ->disableOriginalConstructor()
            ->setMethods(['createForId', 'listForId'])
            ->getMock();

        $this->orderStatusService = $this->createMock(OrderStatusService::class);
    }

    public function testCaptureBelowTheAmountSetsPartiallyCaptured()
    {
        $this->givenPayment('0.00');
        $this->givenCapture('10.00', [['succeeded', '10.00']]);

        $this->orderStatusService->expects($this->once())
            ->method('setOrderStatus')
            ->with(self::MISSING_ORDER_ID, Config::PARTIALLY_CAPTURED_CODE);

        $this->assertTrue($this->service()->handleCapture('tr_test', 10.0, self::MISSING_ORDER_ID)['success']);
    }

    public function testCaptureThatCompletesTheAmountIsNotPartial()
    {
        $this->givenPayment('20.00');
        $this->givenCapture('15.70', [['succeeded', '20.00'], ['succeeded', '15.70']]);

        $this->orderStatusService->expects($this->never())->method('setOrderStatus');

        $this->assertTrue($this->service()->handleCapture('tr_test', 15.7, self::MISSING_ORDER_ID)['success']);
    }

    public function testEarlierPendingCaptureCountsTowardsTheTotal()
    {
        $this->givenPayment('0.00');
        $this->givenCapture('15.70', [['pending', '20.00'], ['pending', '15.70']]);

        $this->orderStatusService->expects($this->never())->method('setOrderStatus');

        $this->service()->handleCapture('tr_test', 15.7, self::MISSING_ORDER_ID);
    }

    public function testFailedCaptureDoesNotCount()
    {
        $this->givenPayment('0.00');
        $this->givenCapture('15.70', [['failed', '20.00'], ['succeeded', '15.70']]);

        $this->orderStatusService->expects($this->once())
            ->method('setOrderStatus')
            ->with(self::MISSING_ORDER_ID, Config::PARTIALLY_CAPTURED_CODE);

        $this->service()->handleCapture('tr_test', 15.7, self::MISSING_ORDER_ID);
    }

    public function testCaptureListNotShowingTheNewCaptureYetStillCountsIt()
    {
        $this->givenPayment('20.00');
        $this->givenCapture('15.70', [['succeeded', '20.00']]);

        $this->orderStatusService->expects($this->never())->method('setOrderStatus');

        $this->service()->handleCapture('tr_test', 15.7, self::MISSING_ORDER_ID);
    }

    private function givenPayment(string $amountCaptured): void
    {
        $payment = new Payment($this->client);
        $payment->id = 'tr_test';
        $payment->status = 'authorized';
        $payment->amount = (object) ['value' => '35.70', 'currency' => 'EUR'];
        $payment->amountCaptured = (object) ['value' => $amountCaptured, 'currency' => 'EUR'];

        $this->client->payments->method('get')->willReturn($payment);
    }

    private function givenCapture(string $amount, array $listed): void
    {
        $this->client->paymentCaptures->method('createForId')->willReturn($this->capture('pending', $amount));
        $this->client->paymentCaptures->method('listForId')->willReturn(array_map(function (array $capture) {
            return $this->capture($capture[0], $capture[1]);
        }, $listed));
    }

    private function capture(string $status, string $amount): Capture
    {
        $capture = new Capture($this->client);
        $capture->status = $status;
        $capture->amount = (object) ['value' => $amount, 'currency' => 'EUR'];

        return $capture;
    }

    private function service(): CaptureService
    {
        $module = $this->getMockBuilder(\Mollie::class)
            ->disableOriginalConstructor()
            ->setMethods(['getApiClient', 'getService'])
            ->getMock();
        $module->method('getApiClient')->willReturn($this->client);
        $module->method('getService')->willReturn($this->createMock(LoggerInterface::class));

        return new CaptureService($module, $this->orderStatusService, $this->createMock(OrderPaymentAmountService::class));
    }
}
