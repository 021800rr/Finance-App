<?php

declare(strict_types=1);

namespace App\Tests\Translations;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Validation messages are translation keys. A key that is not defined in validators.en.yaml is sent to the client
 * verbatim ("common.amount_cannot_be_zero") instead of its English text.
 */
final class ValidatorMessageKeysTest extends TestCase
{
    public function testEveryValidationMessageKeyUsedInTheSourceIsDefined(): void
    {
        $defined = self::definedKeys();
        $used = self::usedKeys();

        self::assertNotSame([], $used, 'The scan found no validation message keys, the pattern is probably outdated.');
        self::assertSame(
            [],
            array_values(array_diff(array_keys($used), $defined)),
            'Validation message keys missing in validators.en.yaml (key => first file using it).',
        );
    }

    /**
     * Keys passed as named message arguments (message:, minMessage:, notInRangeMessage: ...) or to buildViolation().
     *
     * @return array<string, string> key => first file using it
     */
    private static function usedKeys(): array
    {
        $key = '[a-z][a-z0-9_]*(?:\.[a-z][a-z0-9_]*)+';
        $patterns = [
            "/\\b\\w*[mM]essage\\w*\\s*:\\s*'(".$key.")'/",
            "/buildViolation\\(\\s*'(".$key.")'/",
        ];

        $used = [];
        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator(
                dirname(__DIR__, 2).'/src',
                \FilesystemIterator::SKIP_DOTS
            )
        );
        foreach ($files as $file) {
            if (!$file instanceof \SplFileInfo || 'php' !== $file->getExtension()) {
                continue;
            }

            $source = (string) file_get_contents($file->getPathname());
            foreach ($patterns as $pattern) {
                preg_match_all($pattern, $source, $matches);
                foreach ($matches[1] as $usedKey) {
                    $used[$usedKey] ??= $file->getFilename();
                }
            }
        }
        ksort($used);

        return $used;
    }

    /**
     * @return list<string>
     */
    private static function definedKeys(): array
    {
        $data = Yaml::parseFile(dirname(__DIR__, 2).'/translations/validators.en.yaml');
        self::assertIsArray($data);

        return self::flatten($data, '');
    }

    /**
     * @param array<mixed> $data
     *
     * @return list<string>
     */
    private static function flatten(array $data, string $prefix): array
    {
        $keys = [];
        foreach ($data as $key => $value) {
            $path = $prefix.$key;
            if (is_array($value)) {
                array_push($keys, ...self::flatten($value, $path.'.'));
            } else {
                $keys[] = $path;
            }
        }

        return $keys;
    }
}
