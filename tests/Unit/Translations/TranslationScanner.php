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

/**
 * Finds every legacy translation call in the module and resolves it to the key PrestaShop reads at
 * runtime (Translate::getModuleTranslation): a template string uses the template basename, a
 * Module::l() call without a source uses the module name, and ModuleAdminController::l() without
 * a source uses the controller class name.
 */
class TranslationScanner
{
    const MODULE_NAME = 'mollie';

    /** @var string */
    private $moduleDir;

    public function __construct(string $moduleDir)
    {
        $this->moduleDir = rtrim($moduleDir, '/');
    }

    /**
     * @return array<string, string> locale => absolute path, English excluded
     */
    public function localeFiles(): array
    {
        $files = [];
        foreach (glob($this->moduleDir . '/translations/*.php') as $path) {
            $locale = basename($path, '.php');
            if (2 !== strlen($locale) || 'en' === $locale) {
                continue;
            }
            $files[$locale] = $path;
        }
        ksort($files);

        return $files;
    }

    /**
     * @return array<string, string>
     */
    public static function loadLocale(string $path): array
    {
        // Translation files declare `global $_MODULE`, so restore the global PrestaShop merges into.
        global $_MODULE;
        $backup = isset($_MODULE) ? $_MODULE : null;
        $_MODULE = [];

        include $path;

        $table = (array) $_MODULE;
        $_MODULE = $backup;

        return $table;
    }

    /**
     * @return array<int, array{string: string, sources: string[], where: string}>
     */
    public function calls(): array
    {
        $calls = [];

        foreach ($this->templateCalls() as $call) {
            if (!$call['coreDomain']) {
                $calls[] = $call;
            }
        }

        foreach ($this->phpFiles() as $path) {
            $contents = (string) file_get_contents($path);

            if (preg_match_all("/->l\\(\\s*(?!['\\s])([^,)]*)/", $contents, $dynamic, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
                foreach ($dynamic as $match) {
                    $calls[] = $this->call(trim($match[1][0]), [], $path, $contents, $match[0][1]);
                }
            }

            $pattern = "/(\\$[A-Za-z_]+(?:->[A-Za-z_]+)*)->l\\(\\s*'((?:[^'\\\\]|\\\\.)*)'\\s*(?:,\\s*([^),]*))?/s";
            if (!preg_match_all($pattern, $contents, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
                continue;
            }

            preg_match_all("/const\\s+(\\w+)\\s*=\\s*'([^']+)'/", $contents, $constMatches);
            $constants = array_combine($constMatches[1], $constMatches[2]);
            $className = preg_match('/^\s*(?:final\s+|abstract\s+)?class\s+(\w+)/m', $contents, $classMatch) ? strtolower($classMatch[1]) : self::MODULE_NAME;
            $thisSource = 0 === strpos($this->relative($path), 'controllers/admin/') ? $className : self::MODULE_NAME;

            foreach ($matches as $match) {
                $argument = isset($match[3]) ? trim($match[3][0]) : '';
                $defaultSource = '$this' === $match[1][0] ? $thisSource : self::MODULE_NAME;
                $source = $this->resolveSource($argument, $constants, $className, $defaultSource);
                $calls[] = $this->call($match[2][0], null === $source ? [] : $this->withControllerVariant($source), $path, $contents, $match[0][1]);
            }
        }

        return $calls;
    }

    /**
     * Template texts with a domain and no module go to the PrestaShop core translator, never to translations/*.php.
     *
     * @return string[]
     */
    public function coreDomainTexts(): array
    {
        $texts = [];
        foreach ($this->templateCalls() as $call) {
            if ($call['coreDomain']) {
                $texts[$call['string']] = true;
            }
        }
        $texts = array_keys($texts);
        sort($texts);

        return $texts;
    }

    /**
     * @return array<string, string[]> locale => "source :: string" entries with no translation under the runtime key
     */
    public function missingByLocale(): array
    {
        return $this->collect(function ($value) {
            return null === $value;
        });
    }

    /**
     * @param array<string, string[]> $sameAsEnglish locale (or "*" for all) => texts that are correct in English
     *
     * @return array<string, string[]> locale => "source :: string" entries whose translation is the English text
     */
    public function englishByLocale(array $sameAsEnglish): array
    {
        $global = isset($sameAsEnglish['*']) ? $sameAsEnglish['*'] : [];

        return $this->collect(function ($value, string $string, string $locale) use ($sameAsEnglish, $global) {
            $allowed = isset($sameAsEnglish[$locale]) ? array_merge($global, $sameAsEnglish[$locale]) : $global;

            return null !== $value && trim($value) === trim(stripslashes($string)) && !in_array($string, $allowed, true);
        });
    }

    /**
     * @return string[] call sites whose translation source cannot be resolved statically
     */
    public function unresolved(): array
    {
        $unresolved = [];
        foreach ($this->calls() as $call) {
            if ([] === $call['sources']) {
                $unresolved[] = $call['where'] . ' ' . $call['string'];
            }
        }

        return $unresolved;
    }

    private function collect(callable $matches): array
    {
        $calls = $this->calls();
        $result = [];

        foreach ($this->localeFiles() as $locale => $path) {
            $table = self::loadLocale($path);
            $entries = [];
            foreach ($calls as $call) {
                if ([] === $call['sources']) {
                    continue;
                }
                $value = $this->lookup($table, $call['sources'], $call['string']);
                if ($matches($value, $call['string'], $locale)) {
                    $entries[$call['sources'][0] . ' :: ' . $call['string']] = true;
                }
            }
            if ([] !== $entries) {
                $result[$locale] = array_keys($entries);
                sort($result[$locale]);
            }
        }

        return $result;
    }

    private function lookup(array $table, array $sources, string $string): ?string
    {
        $hash = md5($string);
        foreach ($sources as $source) {
            $key = '<{' . self::MODULE_NAME . '}prestashop>' . $source . '_' . $hash;
            if (isset($table[$key]) && '' !== $table[$key]) {
                return $table[$key];
            }
        }

        return null;
    }

    /**
     * Module::l() without a source uses the module name; ModuleAdminController::l() uses the controller class name.
     */
    private function resolveSource(string $argument, array $constants, string $className, string $defaultSource): ?string
    {
        if (in_array($argument, ['', 'false', 'null'], true)) {
            return $defaultSource;
        }

        if (preg_match("/^'([^']+)'$/", $argument, $literal)) {
            return strtolower($literal[1]);
        }

        if ('__CLASS__' === $argument) {
            return $className;
        }

        if (preg_match('/^(?:self|static|\w+)::(\w+)$/', $argument, $constant) && isset($constants[$constant[1]])) {
            return strtolower($constants[$constant[1]]);
        }

        return null;
    }

    /**
     * PrestaShop also tries a source ending in "controller" without that suffix.
     *
     * @return string[]
     */
    private function withControllerVariant(string $source): array
    {
        if ('controller' === substr($source, -10)) {
            return [$source, substr($source, 0, -10)];
        }

        return [$source];
    }

    private function call(string $string, array $sources, string $path, string $contents, int $offset): array
    {
        return [
            'string' => $string,
            'sources' => $sources,
            'where' => $this->relative($path) . ':' . (substr_count(substr($contents, 0, $offset), "\n") + 1),
        ];
    }

    /**
     * @return array<int, array{string: string, sources: string[], where: string, coreDomain: bool}>
     */
    private function templateCalls(): array
    {
        $calls = [];
        $pattern = '/\{l\s+s=(?:\'((?:[^\'\\\\]|\\\\.)*)\'|"((?:[^"\\\\]|\\\\.)*)")([^}]*)\}/';

        foreach ($this->filesIn('views/templates', 'tpl') as $path) {
            $source = strtolower(basename($path, '.tpl'));
            $contents = (string) file_get_contents($path);
            preg_match_all($pattern, $contents, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
            foreach ($matches as $match) {
                $string = -1 !== $match[2][1] ? $match[2][0] : $match[1][0];
                $call = $this->call($string, [$source], $path, $contents, $match[0][1]);
                $call['coreDomain'] = preg_match('/\sd=/', $match[3][0]) && !preg_match('/\smod=/', $match[3][0]);
                $calls[] = $call;
            }
        }

        return $calls;
    }

    /**
     * @return string[]
     */
    private function phpFiles(): array
    {
        $files = [$this->moduleDir . '/' . self::MODULE_NAME . '.php'];
        foreach (['src', 'controllers', 'subscription'] as $dir) {
            $files = array_merge($files, $this->filesIn($dir, 'php'));
        }

        return $files;
    }

    /**
     * @return string[]
     */
    private function filesIn(string $dir, string $extension): array
    {
        $root = $this->moduleDir . '/' . $dir;
        if (!is_dir($root)) {
            return [];
        }

        $paths = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if ($extension === $file->getExtension()) {
                $paths[] = $file->getPathname();
            }
        }
        sort($paths);

        return $paths;
    }

    private function relative(string $path): string
    {
        return ltrim(substr($path, strlen($this->moduleDir)), '/');
    }
}
