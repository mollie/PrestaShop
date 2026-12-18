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

    /** @var OrderPaymentAmountService|\PHPUnit\Framework\MockObject\MockObject */
    private $orderPaymentAmountService;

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
            ->setMethods(['createForId'])
            ->getMock();

        $this->orderStatusService = $this->createMock(OrderStatusService::class);
        $this->orderPaymentAmountService = $this->createMock(OrderPaymentAmountService::class);
    }

    public function testCaptureBelowTheAmountSetsPartiallyCaptured()
    {
        $this->givenPayment('0.00');
        $this->givenCapture('10.00');

        $this->orderPaymentAmountService->expects($this->once())
            ->method('syncCapturedAmountForOrder')
            ->with(self::MISSING_ORDER_ID, 'tr_test', 10.0);
        $this->orderStatusService->expects($this->once())
            ->method('setOrderStatus')
            ->with(self::MISSING_ORDER_ID, Config::PARTIALLY_CAPTURED_CODE);

        $this->assertTrue($this->service()->handleCapture('tr_test', 10.0, self::MISSING_ORDER_ID)['success']);
    }

    public function testCaptureThatCompletesTheAmountIsNotPartial()
    {
        $this->givenPayment('20.00');
        $this->givenCapture('15.70');

        $this->orderPaymentAmountService->expects($this->once())
            ->method('syncCapturedAmountForOrder')
            ->with(self::MISSING_ORDER_ID, 'tr_test', 35.7);
        $this->orderStatusService->expects($this->never())->method('setOrderStatus');

        $this->assertTrue($this->service()->handleCapture('tr_test', 15.7, self::MISSING_ORDER_ID)['success']);
    }

    public function testEarlierCaptureStillBelowTheAmountStaysPartial()
    {
        $this->givenPayment('10.00');
        $this->givenCapture('5.00');

        $this->orderPaymentAmountService->expects($this->once())
            ->method('syncCapturedAmountForOrder')
            ->with(self::MISSING_ORDER_ID, 'tr_test', 15.0);
        $this->orderStatusService->expects($this->once())
            ->method('setOrderStatus')
            ->with(self::MISSING_ORDER_ID, Config::PARTIALLY_CAPTURED_CODE);

        $this->service()->handleCapture('tr_test', 5.0, self::MISSING_ORDER_ID);
    }

    private function givenPayment(string $amountCaptured): void
    {
        $payment = new Payment($this->client);
        $payment->id = 'tr_test';
        $payment->status = 'authorized';
        $payment->captureMode = 'manual';
        $payment->amount = (object) ['value' => '35.70', 'currency' => 'EUR'];
        $payment->amountCaptured = (object) ['value' => $amountCaptured, 'currency' => 'EUR'];

        $this->client->payments->method('get')->willReturn($payment);
    }

    private function givenCapture(string $amount): void
    {
        $capture = new Capture($this->client);
        $capture->status = 'pending';
        $capture->amount = (object) ['value' => $amount, 'currency' => 'EUR'];

        $this->client->paymentCaptures->method('createForId')->willReturn($capture);
    }

    private function service(): CaptureService
    {
        $module = $this->getMockBuilder(\Mollie::class)
            ->disableOriginalConstructor()
            ->setMethods(['getApiClient', 'getService', 'setApiClientForTransaction'])
            ->getMock();
        $module->method('getApiClient')->willReturn($this->client);
        $module->method('getService')->willReturn($this->createMock(LoggerInterface::class));

        return new CaptureService($module, $this->orderStatusService, $this->orderPaymentAmountService);
    }
}
