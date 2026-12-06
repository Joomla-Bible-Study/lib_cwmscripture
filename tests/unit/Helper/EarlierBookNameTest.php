<?php

/**
 * Earlier book names keep resolving in their own language
 *
 * @package    CWM.Library.Scripture.Tests
 * @copyright  (C) 2026 CWM Team All rights reserved
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace CWM\Library\Scripture\Tests\Helper;

use CWM\Library\Scripture\Helper\ScriptureHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

/**
 * A reference saved under a book's earlier name keeps its book.
 *
 * Correcting a translation renames a book: German Acts went from "Akte" to
 * "Apostelgeschichte". Text saved before that still says "Akte 2:1", and a
 * consumer that parses saved text again on every save stores the reference
 * without a book once the name stops resolving. So each earlier name resolves
 * in its own language, and in no other, while pages show the current name.
 *
 * @since  __DEPLOY_VERSION__
 */
class EarlierBookNameTest extends TestCase
{
    /**
     * Put back the default language and drop what the helper cached.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function tearDown(): void
    {
        $this->useLanguage('en-GB', []);

        parent::tearDown();
    }

    /**
     * Make a language active, with its strings behind Text::_().
     *
     * Both helper caches are keyed by tag and filled once, so they are emptied
     * here; otherwise a case would read the map an earlier case built.
     *
     * @param   string                 $tag      Language tag getTag() reports
     * @param   array<string, string>  $strings  Language key => text
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    private function useLanguage(string $tag, array $strings): void
    {
        Factory::$languageTag = $tag;
        Text::$strings        = $strings;

        $ref = new \ReflectionClass(ScriptureHelper::class);

        foreach (['translatedBookCache', 'languageLoadAttempted'] as $prop) {
            if ($ref->hasProperty($prop)) {
                $ref->getProperty($prop)->setValue(null, []);
            }
        }
    }

    /**
     * The strings this library's language file ships for a tag.
     *
     * @param   string  $tag  Language tag
     *
     * @return  array<string, string>  Language key => text, or empty when no file ships
     *
     * @since   __DEPLOY_VERSION__
     */
    private static function languagePack(string $tag): array
    {
        $file = \dirname(__DIR__, 3) . "/language/$tag/$tag.lib_cwmscripture.ini";

        if (!is_file($file)) {
            return [];
        }

        return parse_ini_file($file, false, INI_SCANNER_RAW) ?: [];
    }

    /**
     * Read one of ScriptureHelper's private array constants.
     *
     * @param   string  $name  Constant name
     *
     * @return  array<string, mixed>
     *
     * @since   __DEPLOY_VERSION__
     */
    private static function helperConstant(string $name): array
    {
        return (new \ReflectionClass(ScriptureHelper::class))->getConstant($name);
    }

    /**
     * Every earlier name, with its language and its book's language key.
     *
     * @return  array<string, array{0: string, 1: string, 2: string}>  Tag, language key, earlier name
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function earlierNameProvider(): array
    {
        $cases = [];

        foreach (self::helperConstant('LEGACY_BOOK_NAMES') as $tag => $names) {
            foreach ($names as $key => $name) {
                $cases["$tag $name"] = [$tag, $key, $name];
            }
        }

        return $cases;
    }

    /**
     * An earlier name resolves to its own book while its language is active.
     *
     * @param   string  $tag   Language tag
     * @param   string  $key   The book's language key
     * @param   string  $name  The book's earlier name
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[DataProvider('earlierNameProvider')]
    #[TestDox('$tag: "$name" still resolves to its book')]
    public function testAnEarlierNameResolvesInItsLanguage(string $tag, string $key, string $name): void
    {
        $this->useLanguage($tag, self::languagePack($tag));

        $this->assertSame(
            self::helperConstant('BOOK_KEYS')[$key],
            ScriptureHelper::getBookNumber($name),
            "Text saved on a $tag site can still say \"$name\". If it stops resolving, a consumer that parses "
            . 'saved text again on save stores the reference without its book.'
        );
    }

    /**
     * An earlier name is never another book's current name in the same language.
     *
     * @param   string  $tag   Language tag
     * @param   string  $key   The book's language key
     * @param   string  $name  The book's earlier name
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[DataProvider('earlierNameProvider')]
    #[TestDox('$tag: "$name" is not the current name of another book')]
    public function testAnEarlierNameIsNotAnotherBooksCurrentName(string $tag, string $key, string $name): void
    {
        $pack  = self::languagePack($tag);
        $lower = mb_strtolower($name, 'UTF-8');

        foreach (array_keys(self::helperConstant('BOOK_KEYS')) as $otherKey) {
            if ($otherKey === $key || !isset($pack[$otherKey])) {
                continue;
            }

            $this->assertNotSame(
                $lower,
                mb_strtolower($pack[$otherKey], 'UTF-8'),
                "\"$name\" is the current $tag name for $otherKey, so it can't also stand for $key."
            );
        }
    }

    /**
     * An earlier name is not an English name or abbreviation for a different book.
     *
     * @param   string  $tag   Language tag
     * @param   string  $key   The book's language key
     * @param   string  $name  The book's earlier name
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[DataProvider('earlierNameProvider')]
    #[TestDox('$tag: "$name" is not an English name for another book')]
    public function testAnEarlierNameIsNotAnEnglishNameForAnotherBook(string $tag, string $key, string $name): void
    {
        $english = self::helperConstant('ABBREVIATIONS')[mb_strtolower($name, 'UTF-8')] ?? null;

        $this->assertContains(
            $english,
            [null, self::helperConstant('BOOK_KEYS')[$key]],
            "English names are checked first, so \"$name\" would resolve to book $english instead of $key."
        );
    }

    /**
     * An earlier name resolves only while its own language is active.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('an earlier name does not resolve in another language')]
    public function testAnEarlierNameStaysInItsLanguage(): void
    {
        $acts = self::helperConstant('BOOK_KEYS')['JBS_BBK_ACTS'];

        $this->useLanguage('de-DE', self::languagePack('de-DE'));
        $this->assertSame($acts, ScriptureHelper::getBookNumber('Akte'), '"Akte" is an earlier German name for Acts.');

        $this->useLanguage('es-ES', self::languagePack('es-ES'));
        $this->assertSame(0, ScriptureHelper::getBookNumber('Akte'), '"Akte" is German; a Spanish site never used it.');

        $this->useLanguage('en-GB', []);
        $this->assertSame(0, ScriptureHelper::getBookNumber('Akte'), 'An English site never used "Akte" either.');
    }

    /**
     * The book list, which the autocomplete shows, holds current names only.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('the book list shows current names only')]
    public function testTheBookListShowsCurrentNamesOnly(): void
    {
        $this->useLanguage('de-DE', self::languagePack('de-DE'));

        $names = array_column(ScriptureHelper::getAllBooks(), 'name');

        $this->assertCount(\count(self::helperConstant('BOOK_KEYS')), $names, 'one entry per book, no extra entries');
        $this->assertContains('Apostelgeschichte', $names);
        $this->assertNotContains('Akte', $names, 'an earlier name is for parsing only, never offered as a choice');
    }

    /**
     * Every entry names a real book, in a language this library ships.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('every entry names a real book in a shipped language')]
    public function testEveryEntryNamesARealBookAndLanguage(): void
    {
        $bookKeys = self::helperConstant('BOOK_KEYS');

        foreach (self::helperConstant('LEGACY_BOOK_NAMES') as $tag => $names) {
            $pack = self::languagePack($tag);

            $this->assertNotSame([], $pack, "no language file ships for $tag");

            foreach ($names as $key => $name) {
                $this->assertArrayHasKey($key, $bookKeys, "$tag lists $key, which is not a book key");
                $this->assertNotSame(
                    mb_strtolower($pack[$key] ?? '', 'UTF-8'),
                    mb_strtolower($name, 'UTF-8'),
                    "\"$name\" is still the current $tag name for $key, so it needs no entry"
                );
            }
        }
    }
}
