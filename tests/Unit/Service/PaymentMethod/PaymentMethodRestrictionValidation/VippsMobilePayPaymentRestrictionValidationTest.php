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

use Mollie\Config\Config;
use Mollie\Service\PaymentMethod\PaymentMethodRestrictionValidation\VippsMobilePayPaymentMethodRestrictionValidator;
use Mollie\Subscription\Validator\SubscriptionOrderValidator;
use Mollie\Tests\Unit\Tools\UnitTestCase;

class VippsMobilePayPaymentRestrictionValidationTest extends UnitTestCase
{
    /**
     * @dataProvider getVippsMobilePayPaymentRestrictionValidationDataProvider
     */
    public function testIsValid(string $methodId, string $currencyIso, bool $isSubscriptionCart, bool $expectedResult)
    {
        $validator = $this->createValidator($currencyIso, $isSubscriptionCart);

        $this->assertEquals($expectedResult, $validator->isValid($this->mockPaymentMethod($methodId, true)));
    }

    public function getVippsMobilePayPaymentRestrictionValidationDataProvider()
    {
        $cases = [];

        foreach ([Config::VIPPS, Config::MOBILEPAY] as $methodId) {
            foreach (Config::VIPPS_MOBILEPAY_CURRENCIES as $currencyIso) {
                $cases[$methodId . ' in ' . $currencyIso] = [$methodId, $currencyIso, false, true];
            }

            $cases[$methodId . ' in PLN'] = [$methodId, 'PLN', false, false];
            $cases[$methodId . ' in CHF'] = [$methodId, 'CHF', false, false];
            $cases[$methodId . ' with a subscription cart'] = [$methodId, 'NOK', true, false];
        }

        return $cases;
    }

    public function testSupportsOnlyVippsAndMobilePay()
    {
        $validator = $this->createValidator('NOK', false);

        $this->assertTrue($validator->supports($this->mockPaymentMethod(Config::VIPPS, true)));
        $this->assertTrue($validator->supports($this->mockPaymentMethod(Config::MOBILEPAY, true)));
        $this->assertFalse($validator->supports($this->mockPaymentMethod('creditcard', true)));
    }

    private function createValidator(string $currencyIso, bool $isSubscriptionCart): VippsMobilePayPaymentMethodRestrictionValidator
    {
        $context = $this->mockContext('NO', $currencyIso);

        $context
            ->method('getCart')
            ->willReturn($this->mockCart(100.00))
        ;

        $subscriptionOrderValidator = $this->getMockBuilder(SubscriptionOrderValidator::class)
            ->disableOriginalConstructor()
            ->getMock();

        $subscriptionOrderValidator
            ->method('validate')
            ->willReturn($isSubscriptionCart)
        ;

        return new VippsMobilePayPaymentMethodRestrictionValidator($context, $subscriptionOrderValidator);
    }
}
