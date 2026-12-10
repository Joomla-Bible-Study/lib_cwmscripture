<?php

/**
 * The translations panel fills its language strings' placeholders.
 *
 * @package    CWM.Library.Scripture.Tests
 * @copyright  (C) 2026 CWM Team All rights reserved
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace CWM\Library\Scripture\Tests\Field;

use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

/**
 * TranslationsmanagerField hands the panel's strings to the script as data
 * attributes, and the script fills their placeholders itself. It used to
 * replace only %s, while "Showing %d of %d translations" and the usage count
 * use %d in every language, so both showed their placeholders unfilled.
 */
final class PanelStringPlaceholdersTest extends TestCase
{
    /**
     * The library's root folder.
     */
    private static function root(): string
    {
        return \dirname(__DIR__, 3);
    }

    #[TestDox('The script fills placeholders with fmt(), never with a bare %s replace')]
    public function testTheScriptFillsPlaceholdersWithFmt(): void
    {
        $script = (string) file_get_contents(self::root() . '/build/media_source/js/bible-translations.es6.js');

        self::assertStringContainsString('const fmt = (text, ...args) =>', $script);
        self::assertStringContainsString('%(?:(\d+)\$)?[sd]', $script, 'fmt() must fill %d and positional forms as well as %s');
        self::assertDoesNotMatchRegularExpression(
            "/strings\\.\\w+\\s*\\.replace\\(\\s*'%s'/",
            $script,
            "A panel string is filled with .replace('%s'), which leaves %d unfilled"
        );
        self::assertGreaterThanOrEqual(5, substr_count($script, 'fmt(strings.'), 'The calls should have been found');
    }

    #[TestDox('Every panel string, in every language, uses only placeholders fmt() fills')]
    public function testEveryPanelStringUsesPlaceholdersFmtFills(): void
    {
        $field = (string) file_get_contents(self::root() . '/src/Field/TranslationsmanagerField.php');
        preg_match_all("/data-str-[a-z0-9-]+=\"' \\. self::esc\\(Text::_\\('([A-Z0-9_]+)'\\)\\)/", $field, $keys);
        self::assertGreaterThanOrEqual(20, \count($keys[1]), 'The panel strings should have been found');

        $checked = 0;
        $bad     = [];

        foreach (glob(self::root() . '/language/*/*.lib_cwmscripture.ini') ?: [] as $file) {
            $values = parse_ini_file($file, false, INI_SCANNER_RAW) ?: [];

            foreach ($keys[1] as $key) {
                if (!isset($values[$key])) {
                    continue;
                }

                $checked++;

                // Allowed: %s, %d, %1$s, %2$d and a literal %%.
                if (preg_match('/%(?!%|(?:\d+\$)?[sd])/', str_replace('%%', '', $values[$key]))) {
                    $bad[] = basename($file) . ' ' . $key . ': ' . $values[$key];
                }
            }
        }

        self::assertGreaterThan(100, $checked, 'Every language file should have been read');
        self::assertSame([], $bad, 'fmt() fills only %s, %d and their positional forms');
    }
}
