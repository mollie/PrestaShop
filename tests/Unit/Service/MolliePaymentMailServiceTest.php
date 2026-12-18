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

use Mollie;
use Mollie\Factory\ModuleFactory;
use Mollie\Repository\OrderRepositoryInterface;
use Mollie\Repository\PaymentMethodRepository;
use Mollie\Service\Api\MollieApiClientProvider;
use Mollie\Service\MailService;
use Mollie\Service\MolliePaymentMailService;
use Mollie\Tests\Unit\BaseTestCase;

class MolliePaymentMailServiceTest extends BaseTestCase
{
    public function testItRefusesToSendALinkForAnOrderCancelledByStaff()
    {
        $module = $this->mock(Mollie::class);
        $module->method('l')->willReturnArgument(0);
        $module->expects($this->never())->method('getApiClient');

        $moduleFactory = $this->mock(ModuleFactory::class);
        $moduleFactory->method('getModule')->willReturn($module);

        $orderRepository = $this->mock(OrderRepositoryInterface::class);
        $orderRepository->method('isCancelledByEmployee')->with(12)->willReturn(true);

        $paymentMethodRepository = $this->mock(PaymentMethodRepository::class);
        $paymentMethodRepository->expects($this->never())->method('getPaymentBy');

        $mailService = $this->mock(MailService::class);
        $mailService->expects($this->never())->method('sendSecondChanceMail');

        $apiClientProvider = $this->mock(MollieApiClientProvider::class);
        $apiClientProvider->expects($this->never())->method('getForShop');

        $service = new MolliePaymentMailService($moduleFactory, $paymentMethodRepository, $mailService, $orderRepository, $apiClientProvider);

        $response = $service->sendSecondChanceMail('12');

        $this->assertFalse($response['success']);
        $this->assertSame('This order was cancelled in the shop, so no payment link was sent.', $response['message']);
    }
}
