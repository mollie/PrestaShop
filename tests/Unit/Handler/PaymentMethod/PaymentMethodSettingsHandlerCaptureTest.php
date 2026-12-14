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

namespace Mollie\Tests\Unit\Handler\PaymentMethod;

use Mollie\Adapter\ConfigurationAdapter;
use Mollie\Config\Config;
use Mollie\Handler\PaymentMethod\PaymentMethodSettingsHandler;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;

class PaymentMethodSettingsHandlerCaptureTest extends TestCase
{
    /**
     * @dataProvider methodProvider
     */
    public function testAutoCaptureSettingsAreSaved(string $method, bool $expectSaved): void
    {
        $saved = [];
        $configuration = $this->createMock(ConfigurationAdapter::class);
        $configuration->method('updateValue')->willReturnCallback(function ($key, $value) use (&$saved) {
            $saved[$key] = $value;
        });

        $this->handleCaptureSettings($configuration, $method, ['autoCapture' => ['enabled' => true, 'statuses' => ['4']]]);

        if (!$expectSaved) {
            $this->assertSame([], $saved);

            return;
        }

        $this->assertSame(1, $saved[Config::MOLLIE_METHOD_AUTO_CAPTURE_ENABLED . $method]);
        $this->assertSame('["4"]', $saved[Config::MOLLIE_METHOD_AUTO_CAPTURE_STATUSES . $method]);
    }

    public function methodProvider(): array
    {
        return [
            'riverty' => ['riverty', true],
            'billink' => ['billink', true],
            'klarna' => ['klarna', true],
            'ideal' => ['ideal', false],
        ];
    }

    private function handleCaptureSettings(ConfigurationAdapter $configuration, string $method, array $settings): void
    {
        $handler = (new ReflectionClass(PaymentMethodSettingsHandler::class))->newInstanceWithoutConstructor();

        $property = new ReflectionProperty(PaymentMethodSettingsHandler::class, 'configuration');
        $property->setAccessible(true);
        $property->setValue($handler, $configuration);

        $handle = new ReflectionMethod(PaymentMethodSettingsHandler::class, 'handleCaptureSettings');
        $handle->setAccessible(true);
        $handle->invoke($handler, $method, $settings);
    }
}
