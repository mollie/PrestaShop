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

namespace Mollie\Tests\Unit\Utility;

use Mollie\Tests\Unit\BaseTestCase;
use Mollie\Utility\PaymentMethodUtility;

class PaymentMethodUtilityTest extends BaseTestCase
{
    /**
     * @dataProvider provideVippsMobilePayCurrencies
     */
    public function testGetVippsMobilePayCurrencies(array $shopIsoCodes, array $moduleIsoCodes, array $expected)
    {
        $this->assertSame($expected, PaymentMethodUtility::getVippsMobilePayCurrencies($shopIsoCodes, $moduleIsoCodes));
    }

    public function provideVippsMobilePayCurrencies()
    {
        return [
            'shop currencies allowed for the module' => [['EUR', 'NOK'], ['EUR', 'NOK'], ['EUR', 'NOK']],
            'shop with only an unsupported currency' => [['PLN'], ['PLN'], []],
            'shop currency not allowed for the module' => [['EUR', 'NOK', 'PLN'], ['NOK', 'PLN'], ['NOK']],
        ];
    }
}
