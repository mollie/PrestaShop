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

namespace Mollie\Tests\Unit\Translations;

use PHPUnit\Framework\TestCase;

/**
 * Every translatable text must have a translation in every shipped language, stored under the key
 * PrestaShop reads at runtime. Texts that are correctly the same as English in a language (brand
 * names, "Status" in German) are listed in translation-same-as-english.json.
 */
class TranslationCompletenessTest extends TestCase
{
    /** Texts PrestaShop core translates in its own catalogue, so templates may print them with d=. */
    const CORE_TEXTS = [
        '%label%:',
        'Delivery address %alias%',
        'Details',
        'Here are the orders you\\\'ve placed since your account was created.',
        'Invoice address %alias%',
        'Product customization',
        'Status',
        'Total price',
        'Update',
    ];

    /** @var TranslationScanner */
    private $scanner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->scanner = new TranslationScanner(realpath(__DIR__ . '/../../..'));
    }

    public function testEveryTranslationCallHasAKnownSource(): void
    {
        $this->assertSame([], $this->scanner->unresolved(), 'Pass the translation source as a string literal or a class constant.');
    }

    public function testEveryTextIsTranslatedInEveryLanguage(): void
    {
        $missing = $this->scanner->missingByLocale();

        $this->assertSame([], $missing, "Add these texts to translations/<locale>.php:\n" . self::format($missing));
    }

    public function testNoTranslationIsLeftInEnglish(): void
    {
        $english = $this->scanner->englishByLocale($this->sameAsEnglish());

        $this->assertSame(
            [],
            $english,
            "Translate these texts, or list them in translation-same-as-english.json when English is correct:\n" . self::format($english)
        );
    }

    public function testTemplatesUseTheCoreDomainOnlyForCoreTexts(): void
    {
        $notCore = array_values(array_diff($this->scanner->coreDomainTexts(), self::CORE_TEXTS));

        $this->assertSame(
            [],
            $notCore,
            "These template texts use a PrestaShop domain (d=), so translations/*.php never applies. Use mod='mollie', or add them to CORE_TEXTS if PrestaShop core translates them."
        );
    }

    public function testEveryLanguageFileLoads(): void
    {
        $files = $this->scanner->localeFiles();
        $this->assertNotEmpty($files);

        foreach ($files as $locale => $path) {
            $this->assertNotEmpty(TranslationScanner::loadLocale($path), sprintf('translations/%s.php defines no texts.', $locale));
        }
    }

    private function sameAsEnglish(): array
    {
        $decoded = json_decode((string) file_get_contents(__DIR__ . '/translation-same-as-english.json'), true);
        $this->assertTrue(is_array($decoded) && isset($decoded['*']), 'translation-same-as-english.json is not valid.');

        return $decoded;
    }

    private static function format(array $byLocale): string
    {
        $out = '';
        foreach ($byLocale as $locale => $entries) {
            $out .= sprintf("  [%s] %d\n", $locale, count($entries));
            foreach (array_slice($entries, 0, 10) as $entry) {
                $out .= '      ' . $entry . "\n";
            }
            if (count($entries) > 10) {
                $out .= sprintf("      ... and %d more\n", count($entries) - 10);
            }
        }

        return $out;
    }
}
