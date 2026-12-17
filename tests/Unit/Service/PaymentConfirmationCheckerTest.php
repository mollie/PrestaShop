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

use Mollie\Api\Endpoints\OrderEndpoint;
use Mollie\Api\Endpoints\PaymentEndpoint;
use Mollie\Api\MollieApiClient;
use Mollie\Api\Resources\Order;
use Mollie\Api\Resources\Payment;
use Mollie\Factory\ModuleFactory;
use Mollie\Logger\LoggerInterface;
use Mollie\Repository\PaymentMethodRepositoryInterface;
use Mollie\Service\PaymentConfirmationChecker;
use Mollie\Tests\Unit\BaseTestCase;

class PaymentConfirmationCheckerTest extends BaseTestCase
{
    private const CART_ID = 12;

    /** @var PaymentMethodRepositoryInterface|\PHPUnit\Framework\MockObject\MockObject */
    private $paymentMethodRepository;
    /** @var MollieApiClient|\PHPUnit\Framework\MockObject\MockObject */
    private $apiClient;
    /** @var LoggerInterface|\PHPUnit\Framework\MockObject\MockObject */
    private $logger;
    /** @var PaymentConfirmationChecker */
    private $checker;

    protected function setUp(): void
    {
        parent::setUp();

        $this->paymentMethodRepository = $this->mock(PaymentMethodRepositoryInterface::class);
        $this->apiClient = $this->mock(MollieApiClient::class);
        $this->apiClient->payments = $this->mock(PaymentEndpoint::class);
        $this->apiClient->orders = $this->mock(OrderEndpoint::class);

        $module = $this->mock(\Mollie::class);
        $module->method('getApiClient')->willReturn($this->apiClient);

        $moduleFactory = $this->mock(ModuleFactory::class);
        $moduleFactory->method('getModule')->willReturn($module);

        $this->logger = $this->mock(LoggerInterface::class);

        $this->checker = new PaymentConfirmationChecker(
            $moduleFactory,
            $this->paymentMethodRepository,
            $this->logger
        );
    }

    /**
     * @dataProvider paymentStatusProvider
     */
    public function testItShowsAFailureOnlyForAConfirmedFailedPayment(string $status, bool $expected): void
    {
        $this->paymentBelongsToCart('tr_test_fake');
        $this->apiClient->payments->method('get')->willReturn($this->payment($status));

        $this->assertSame($expected, $this->checker->isAwaitingConfirmation('tr_test_fake', self::CART_ID));
    }

    public function paymentStatusProvider(): array
    {
        return [
            'paid' => ['paid', true],
            'authorized' => ['authorized', true],
            'open' => ['open', true],
            'pending' => ['pending', true],
            'failed' => ['failed', false],
            'canceled' => ['canceled', false],
            'expired' => ['expired', false],
        ];
    }

    public function testItReadsTheLastPaymentOfAnOrdersApiTransaction(): void
    {
        $this->paymentBelongsToCart('ord_test_fake');

        $order = new Order($this->apiClient);
        $order->resource = 'order';
        $order->status = 'created';
        $order->_embedded = (object) ['payments' => [
            (object) ['status' => 'failed'],
            (object) ['status' => 'authorized'],
        ]];

        $this->apiClient->orders->method('get')->willReturn($order);

        $this->assertTrue($this->checker->isAwaitingConfirmation('ord_test_fake', self::CART_ID));
    }

    public function testItShowsAFailureWhenTheLastOrdersApiPaymentFailed(): void
    {
        $this->paymentBelongsToCart('ord_test_fake');

        $order = new Order($this->apiClient);
        $order->resource = 'order';
        $order->status = 'created';
        $order->_embedded = (object) ['payments' => [
            (object) ['status' => 'authorized'],
            (object) ['status' => 'expired'],
        ]];

        $this->apiClient->orders->method('get')->willReturn($order);

        $this->assertFalse($this->checker->isAwaitingConfirmation('ord_test_fake', self::CART_ID));
    }

    public function testItDoesNotAskMollieWithoutATransactionId(): void
    {
        $this->apiClient->payments->expects($this->never())->method('get');

        $this->assertFalse($this->checker->isAwaitingConfirmation('', self::CART_ID));
    }

    public function testItDoesNotAskMollieAboutAPaymentOfAnotherCart(): void
    {
        $this->paymentMethodRepository->method('getPaymentByTransactionIdForCart')->willReturn(false);
        $this->apiClient->payments->expects($this->never())->method('get');

        $this->assertFalse($this->checker->isAwaitingConfirmation('tr_foreign_fake', self::CART_ID));
    }

    public function testItKeepsWaitingWhenMollieCannotBeReached(): void
    {
        $this->paymentBelongsToCart('tr_test_fake');
        $this->apiClient->payments->method('get')->willThrowException(new \RuntimeException('timeout'));
        $this->logger->expects($this->once())->method('error');

        $this->assertTrue($this->checker->isAwaitingConfirmation('tr_test_fake', self::CART_ID));
    }

    private function paymentBelongsToCart(string $transactionId): void
    {
        $this->paymentMethodRepository
            ->method('getPaymentByTransactionIdForCart')
            ->with($transactionId, self::CART_ID)
            ->willReturn(['transaction_id' => $transactionId, 'cart_id' => self::CART_ID]);
    }

    private function payment(string $status): Payment
    {
        $payment = new Payment($this->apiClient);
        $payment->resource = 'payment';
        $payment->status = $status;

        return $payment;
    }
}
