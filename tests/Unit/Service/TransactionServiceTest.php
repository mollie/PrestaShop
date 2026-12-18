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
use Mollie\Exception\TransactionException;
use Mollie\Factory\ModuleFactory;
use Mollie\Handler\Order\OrderCreationHandler;
use Mollie\Handler\Order\OrderPaymentFeeHandler;
use Mollie\Handler\Shipment\ShipmentSenderHandlerInterface;
use Mollie\Logger\PrestaLoggerInterface;
use Mollie\Repository\OrderRepositoryInterface;
use Mollie\Repository\PaymentMethodRepositoryInterface;
use Mollie\Service\ExceptionService;
use Mollie\Service\MollieOrderCreationService;
use Mollie\Service\MollieOrderNumberService;
use Mollie\Service\OrderPaymentAmountService;
use Mollie\Service\OrderStatusService;
use Mollie\Service\PaymentMethodService;
use Mollie\Service\TransactionService;
use Mollie\Utility\SecureKeyUtility;
use Mollie\Validator\OrderPaymentAmountValidator;
use Order;
use PHPUnit\Framework\TestCase;

class TransactionServiceTest extends TestCase
{
    /** @var PaymentMethodRepositoryInterface|\PHPUnit\Framework\MockObject\MockObject */
    private $paymentMethodRepository;
    /** @var OrderStatusService|\PHPUnit\Framework\MockObject\MockObject */
    private $orderStatusService;
    /** @var MollieOrderCreationService|\PHPUnit\Framework\MockObject\MockObject */
    private $mollieOrderCreationService;
    /** @var OrderCreationHandler|\PHPUnit\Framework\MockObject\MockObject */
    private $orderCreationHandler;

    protected function setUp(): void
    {
        parent::setUp();

        $this->paymentMethodRepository = $this->createMock(PaymentMethodRepositoryInterface::class);
        $this->orderStatusService = $this->createMock(OrderStatusService::class);
        $this->mollieOrderCreationService = $this->createMock(MollieOrderCreationService::class);
        $this->orderCreationHandler = $this->createMock(OrderCreationHandler::class);
    }

    public function testPaymentFlaggedWithWrongAmountIsNotProcessed(): void
    {
        $this->paymentMethodRepository->method('getPaymentBy')->willReturn([
            'transaction_id' => 'tr_rejected',
            'cart_id' => 25,
            'order_id' => 0,
            'reason' => Config::WRONG_AMOUNT_REASON,
        ]);

        $this->mollieOrderCreationService->expects($this->never())->method('createMolliePayment');
        $this->orderCreationHandler->expects($this->never())->method('createOrder');
        $this->orderStatusService->expects($this->never())->method('setOrderStatus');

        $apiPayment = $this->apiPayment('tr_rejected');

        $result = $this->service()->processTransaction($apiPayment);

        $this->assertSame($apiPayment, $result);
    }

    public function testPaymentWithoutReasonIsProcessed(): void
    {
        $this->paymentMethodRepository->method('getPaymentBy')->willReturn([
            'transaction_id' => 'tr_regular',
            'cart_id' => 25,
            'order_id' => 0,
            'reason' => null,
        ]);

        $this->expectException(TransactionException::class);
        $this->expectExceptionMessage('Security key is incorrect.');

        $this->service()->processTransaction($this->apiPayment('tr_regular'));
    }

    /**
     * A collect session is built while the cart has no customer, so its key carries customer id 0
     * even after the guest is attached to the cart.
     */
    public function testCollectPaymentAcceptsTheKeyBuiltForTheAnonymousCart(): void
    {
        $this->paymentMethodRepository->method('getPaymentBy')->willReturn([
            'transaction_id' => 'tr_collect',
            'cart_id' => 999999,
            'order_id' => 0,
            'reason' => null,
        ]);

        $apiPayment = $this->openGeneratedPayment('tr_collect');
        $apiPayment->metadata->{Config::EXPRESS_METADATA_FLAG} = 1;
        $apiPayment->metadata->{Config::EXPRESS_COLLECT_METADATA_FLAG} = 1;

        $this->assertSame($apiPayment, $this->service()->processTransaction($apiPayment));
    }

    public function testRegularPaymentRefusesTheAnonymousCartKey(): void
    {
        $this->paymentMethodRepository->method('getPaymentBy')->willReturn([
            'transaction_id' => 'tr_regular',
            'cart_id' => 999999,
            'order_id' => 0,
            'reason' => null,
        ]);

        $this->expectException(TransactionException::class);
        $this->expectExceptionMessage('Security key is incorrect.');

        $this->service()->processTransaction($this->openGeneratedPayment('tr_regular'));
    }

    /**
     * @dataProvider conversionRateProvider
     *
     * @param float $orderConversionRate
     */
    public function testOrderPaymentTakesConversionRateFromOrder($orderConversionRate)
    {
        $order = new Order();
        $order->reference = 'ABCDEFGHI';
        $order->conversion_rate = $orderConversionRate;

        $orderPayment = TransactionService::buildOrderPayment([
            'amount' => '24.20',
            'paymentName' => 'Bank transfer',
            'transactionId' => 'tr_test841',
            'currency' => 'EUR',
        ], $order);

        $this->assertSame($orderConversionRate, $orderPayment->conversion_rate);
        $this->assertSame('ABCDEFGHI', $orderPayment->order_reference);
        $this->assertSame('24.20', $orderPayment->amount);
        $this->assertSame('Bank transfer', $orderPayment->payment_method);
        $this->assertSame('tr_test841', $orderPayment->transaction_id);
    }

    public function conversionRateProvider()
    {
        return [
            'default currency' => [1.0],
            'foreign currency' => [1.0864],
        ];
    }

    /**
     * @dataProvider authorizedPaymentProvider
     */
    public function testAuthorizedPaymentCreatesAuthorizedOrder(string $method, string $status, bool $manualCaptureSelected, bool $expected): void
    {
        $this->paymentMethodRepository->method('isManualCapture')->willReturn($manualCaptureSelected);
        $payment = $this->apiPayment('tr_test');
        $payment->method = $method;
        $payment->status = $status;

        $isManualCapturePayment = new \ReflectionMethod(TransactionService::class, 'isManualCapturePayment');
        $isManualCapturePayment->setAccessible(true);

        $this->assertSame($expected, $isManualCapturePayment->invoke($this->service(), $payment));
    }

    public function authorizedPaymentProvider(): array
    {
        return [
            'riverty authorized' => ['riverty', 'authorized', false, true],
            'billink authorized' => ['billink', 'authorized', false, true],
            'billink paid' => ['billink', 'paid', false, false],
            'klarna authorized, manual capture selected' => ['klarna', 'authorized', true, true],
            'klarna authorized, automatic capture' => ['klarna', 'authorized', false, false],
            'ideal authorized' => ['ideal', 'authorized', true, false],
        ];
    }

    /**
     * @dataProvider manualCaptureProvider
     */
    public function testManualCaptureFollowsTheMethodChosenAtCheckout(?string $chosenMethodId, bool $cardIsManualCapture, bool $expected): void
    {
        $apiPayment = $this->apiPayment('tr_authorized');
        $apiPayment->status = 'authorized';
        $apiPayment->method = 'creditcard';
        $apiPayment->details = (object) ['wallet' => 'applepay'];
        $apiPayment->metadata->method_id = $chosenMethodId;

        $this->paymentMethodRepository->method('isManualCapture')->willReturnMap([
            ['creditcard', 0, null, $cardIsManualCapture],
        ]);

        $method = new \ReflectionMethod(TransactionService::class, 'isManualCapturePayment');
        $method->setAccessible(true);

        $this->assertSame($expected, $method->invoke($this->service(), $apiPayment));
    }

    public function manualCaptureProvider(): array
    {
        return [
            'card with manual capture' => ['creditcard', true, true],
            'card with automatic capture' => ['creditcard', false, false],
            'Vipps reported as a card payment ignores the card setting' => ['vipps', true, false],
            'MobilePay reported as a card payment ignores the card setting' => ['mobilepay', true, false],
            'older card payment without a stored method follows the card setting, not the wallet' => [null, true, true],
        ];
    }

    private function service(): TransactionService
    {
        $module = $this->getMockBuilder(\Mollie::class)->disableOriginalConstructor()->getMock();
        $moduleFactory = $this->createMock(ModuleFactory::class);
        $moduleFactory->method('getModule')->willReturn($module);

        return new TransactionService(
            $moduleFactory,
            $this->orderStatusService,
            $this->paymentMethodRepository,
            $this->orderCreationHandler,
            $this->createMock(PaymentMethodService::class),
            $this->mollieOrderCreationService,
            $this->createMock(OrderPaymentFeeHandler::class),
            $this->createMock(ShipmentSenderHandlerInterface::class),
            $this->createMock(PrestaLoggerInterface::class),
            $this->createMock(ExceptionService::class),
            $this->createMock(ConfigurationAdapter::class),
            $this->createMock(OrderRepositoryInterface::class),
            $this->createMock(MollieOrderNumberService::class),
            $this->createMock(OrderPaymentAmountValidator::class),
            $this->createMock(OrderPaymentAmountService::class)
        );
    }

    /**
     * An unfinished payment with a generated order number stops right after the key check.
     */
    private function openGeneratedPayment(string $id): \stdClass
    {
        $payment = $this->apiPayment($id);
        $payment->status = 'open';
        $payment->description = 'mol_999999';
        $payment->metadata->secure_key = SecureKeyUtility::generateReturnKey(0, null, null);

        return $payment;
    }

    private function apiPayment(string $id): \stdClass
    {
        $payment = new \stdClass();
        $payment->id = $id;
        $payment->resource = 'payment';
        $payment->status = 'paid';
        $payment->description = 'ORDER-1';
        $payment->mandateId = null;
        $payment->metadata = new \stdClass();
        $payment->metadata->cart_id = 999999;
        $payment->metadata->secure_key = 'not-the-real-key';

        return $payment;
    }
}
