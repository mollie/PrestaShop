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

namespace Mollie\Tests\Unit\Subscription\Handler;

use Mollie\Subscription\Handler\SubscriptionPaymentOptionsHandler;
use Mollie\Subscription\Validator\SubscriptionOrderValidator;
use Mollie\Tests\Unit\BaseTestCase;

class SubscriptionPaymentOptionsHandlerTest extends BaseTestCase
{
    private const PAYMENT_OPTIONS = [
        'ps_wirepayment' => ['bank wire'],
        'mollie' => ['card', 'ideal'],
        'ps_cashondelivery' => ['cash on delivery'],
    ];

    public function testItKeepsOnlyMollieOptionsForSubscriptionCart(): void
    {
        $handler = new SubscriptionPaymentOptionsHandler($this->subscriptionOrderValidator(true));

        $result = $handler->handle(self::PAYMENT_OPTIONS, $this->cart);

        $this->assertSame(['mollie' => ['card', 'ideal']], $result);
    }

    public function testItKeepsAllOptionsForRegularCart(): void
    {
        $handler = new SubscriptionPaymentOptionsHandler($this->subscriptionOrderValidator(false));

        $result = $handler->handle(self::PAYMENT_OPTIONS, $this->cart);

        $this->assertSame(self::PAYMENT_OPTIONS, $result);
    }

    public function testItKeepsFreeOrderOptionForFreeSubscriptionCart(): void
    {
        $handler = new SubscriptionPaymentOptionsHandler($this->subscriptionOrderValidator(true));
        $freeOrderOptions = ['free_order' => ['free order']];

        $result = $handler->handle($freeOrderOptions, $this->cart);

        $this->assertSame($freeOrderOptions, $result);
    }

    public function testItSkipsCartCheckWhenOnlyMollieOptionsArePresented(): void
    {
        $validator = $this->mock(SubscriptionOrderValidator::class);
        $validator->expects($this->never())->method('validate');
        $handler = new SubscriptionPaymentOptionsHandler($validator);
        $mollieOptions = ['mollie' => ['card']];

        $result = $handler->handle($mollieOptions, $this->cart);

        $this->assertSame($mollieOptions, $result);
    }

    private function subscriptionOrderValidator(bool $isSubscriptionCart): SubscriptionOrderValidator
    {
        $validator = $this->mock(SubscriptionOrderValidator::class);
        $validator->method('validate')->willReturn($isSubscriptionCart);

        return $validator;
    }
}
