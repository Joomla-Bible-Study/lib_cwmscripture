<?php

/**
 * A single-chapter book's bare number is a verse, whichever way it reaches the library.
 *
 * @package    CWM.Library.Scripture.Tests
 * @copyright  (C) 2026 CWM Team All rights reserved
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace CWM\Library\Scripture\Tests\Bible;

use CWM\Library\Scripture\Bible\AbstractBibleProvider;
use CWM\Library\Scripture\Bible\BiblePassageResult;
use CWM\Library\Scripture\Bible\Provider\ApiBibleProvider;
use CWM\Library\Scripture\Bible\Provider\BibleBrainProvider;
use CWM\Library\Scripture\Bible\Provider\GetBibleProvider;
use CWM\Library\Scripture\Bible\Provider\LocalProvider;
use CWM\Library\Scripture\Helper\ScriptureHelper;
use CWM\Library\Scripture\Helper\ScriptureReference;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

/**
 * Obadiah, Philemon, 2 John, 3 John and Jude are cited by verse alone.
 *
 * "Jude 5" means verse 5: the book has no chapter 5. parseReference() read it as
 * chapter 5, so an editor who typed it stored a chapter that doesn't exist, and
 * each provider's own string path asked for that chapter and got nothing.
 *
 * @since  __DEPLOY_VERSION__
 */
class SingleChapterBookTest extends TestCase
{
    /**
     * References in single-chapter books written without a chapter.
     *
     * @return  array<string, array{0: string, 1: int, 2: int, 3: int}>  Text, book, first and last verse
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function versesProvider(): array
    {
        return [
            'one verse'      => ['Jude 5', 165, 5, 5],
            'a verse range'  => ['Jude 5-7', 165, 5, 7],
            'a range from 1' => ['Jude 1-3', 165, 1, 3],
            'spaced range'   => ['Obadiah 3 - 5', 131, 3, 5],
            'Philemon'       => ['Philemon 10', 157, 10, 10],
            '2 John'         => ['2 John 12', 163, 12, 12],
            '3 John'         => ['3 John 14', 164, 14, 14],
            'URL form'       => ['Jude+5', 165, 5, 5],
        ];
    }

    /**
     * A bare number or range in a single-chapter book is read as verses of chapter 1.
     *
     * @param   string  $text   Reference text
     * @param   int     $book   Expected book number
     * @param   int     $first  Expected first verse
     * @param   int     $last   Expected last verse
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[DataProvider('versesProvider')]
    #[TestDox('"$text" is chapter 1, verses $first to $last')]
    public function testABareNumberIsAVerse(string $text, int $book, int $first, int $last): void
    {
        $ref = ScriptureHelper::parseReference($text);

        $this->assertNotNull($ref);
        $this->assertSame(
            [$book, 1, $first, 1, $last],
            [$ref->booknumber, $ref->chapterBegin, $ref->verseBegin, $ref->chapterEnd, $ref->verseEnd]
        );
    }

    /**
     * References whose reading doesn't change.
     *
     * @return  array<string, array{0: string, 1: array{int, int, int, int, int}}>  Text and book, chapter, verse, chapter, verse
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function unchangedProvider(): array
    {
        return [
            'chapter 1, the whole book' => ['Jude 1', [165, 1, 0, 1, 0]],
            'chapter and verse'         => ['Jude 1:5', [165, 1, 5, 1, 5]],
            'an explicit chapter'       => ['Jude 5:3', [165, 5, 3, 5, 3]],
            'a book with chapters'      => ['John 5', [143, 5, 0, 5, 0]],
            'a chapter range elsewhere' => ['John 3-4', [143, 3, 0, 4, 0]],
        ];
    }

    /**
     * "Jude 1", a written chapter, and every multi-chapter book read as before.
     *
     * @param   string  $text      Reference text
     * @param   array   $expected  Book, chapter, verse, chapter, verse
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[DataProvider('unchangedProvider')]
    #[TestDox('"$text" reads as before')]
    public function testOtherReferencesReadAsBefore(string $text, array $expected): void
    {
        $ref = ScriptureHelper::parseReference($text);

        $this->assertNotNull($ref);
        $this->assertSame($expected, [$ref->booknumber, $ref->chapterBegin, $ref->verseBegin, $ref->chapterEnd, $ref->verseEnd]);
    }

    /**
     * isSingleChapterBook() names exactly the five books.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('isSingleChapterBook() names exactly Obadiah, Philemon, 2 John, 3 John and Jude')]
    public function testIsSingleChapterBook(): void
    {
        foreach ([131, 157, 163, 164, 165] as $book) {
            $this->assertTrue(ScriptureHelper::isSingleChapterBook($book), (string) $book);
        }

        foreach ([0, 101, 143, 166, 173] as $book) {
            $this->assertFalse(ScriptureHelper::isSingleChapterBook($book), (string) $book);
        }
    }

    /**
     * Each provider, with its structured path recording instead of fetching.
     *
     * @return  array<string, array{0: \Closure(): AbstractBibleProvider}>  A factory per provider
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function providerFactories(): array
    {
        return [
            'Local'      => [static fn (): AbstractBibleProvider => new class () extends LocalProvider {
                /**
                 * The references the structured path was asked for.
                 *
                 * @var    list<ScriptureReference>
                 * @since  __DEPLOY_VERSION__
                 */
                public array $structured = [];

                /**
                 * Record the reference instead of fetching it.
                 *
                 * @param   ScriptureReference  $ref          The reference
                 * @param   string              $translation  Translation abbreviation
                 *
                 * @return  BiblePassageResult  A one-word passage
                 *
                 * @since   __DEPLOY_VERSION__
                 */
                public function getPassageFor(ScriptureReference $ref, string $translation): BiblePassageResult
                {
                    $this->structured[] = $ref;

                    return new BiblePassageResult(text: 'text', reference: 'formatted', translation: $translation);
                }

                /**
                 * Answer the string path without a database.
                 *
                 * @param   array   $parsed       Parsed reference
                 * @param   string  $reference    Reference label
                 * @param   string  $translation  Translation abbreviation
                 *
                 * @return  BiblePassageResult  A one-word passage
                 *
                 * @since   __DEPLOY_VERSION__
                 */
                protected function queryVerses(array $parsed, string $reference, string $translation): BiblePassageResult
                {
                    return new BiblePassageResult(text: 'own path', reference: $reference, translation: $translation);
                }
            }],
            'getBible'   => [static fn (): AbstractBibleProvider => new class () extends GetBibleProvider {
                /**
                 * The references the structured path was asked for.
                 *
                 * @var    list<ScriptureReference>
                 * @since  __DEPLOY_VERSION__
                 */
                public array $structured = [];

                /**
                 * Record the reference instead of fetching it.
                 *
                 * @param   ScriptureReference  $ref          The reference
                 * @param   string              $translation  Translation abbreviation
                 *
                 * @return  BiblePassageResult  A one-word passage
                 *
                 * @since   __DEPLOY_VERSION__
                 */
                public function getPassageFor(ScriptureReference $ref, string $translation): BiblePassageResult
                {
                    $this->structured[] = $ref;

                    return new BiblePassageResult(text: 'text', reference: 'formatted', translation: $translation);
                }
            }],
            'API.Bible'  => [static fn (): AbstractBibleProvider => new class ('test-key') extends ApiBibleProvider {
                /**
                 * The references the structured path was asked for.
                 *
                 * @var    list<ScriptureReference>
                 * @since  __DEPLOY_VERSION__
                 */
                public array $structured = [];

                /**
                 * Record the reference instead of fetching it.
                 *
                 * @param   ScriptureReference  $ref          The reference
                 * @param   string              $translation  Translation abbreviation
                 *
                 * @return  BiblePassageResult  A one-word passage
                 *
                 * @since   __DEPLOY_VERSION__
                 */
                public function getPassageFor(ScriptureReference $ref, string $translation): BiblePassageResult
                {
                    $this->structured[] = $ref;

                    return new BiblePassageResult(text: 'text', reference: 'formatted', translation: $translation);
                }
            }],
            'Bible Brain' => [static fn (): AbstractBibleProvider => new class ('test-key') extends BibleBrainProvider {
                /**
                 * The references the structured path was asked for.
                 *
                 * @var    list<ScriptureReference>
                 * @since  __DEPLOY_VERSION__
                 */
                public array $structured = [];

                /**
                 * Record the reference instead of fetching it.
                 *
                 * @param   ScriptureReference  $ref          The reference
                 * @param   string              $translation  Translation abbreviation
                 *
                 * @return  BiblePassageResult  A one-word passage
                 *
                 * @since   __DEPLOY_VERSION__
                 */
                public function getPassageFor(ScriptureReference $ref, string $translation): BiblePassageResult
                {
                    $this->structured[] = $ref;

                    return new BiblePassageResult(text: 'text', reference: 'formatted', translation: $translation);
                }
            }],
        ];
    }

    /**
     * Every provider serves "Jude 5" as Jude 1:5, labelled with the caller's text.
     *
     * Each provider's own string path would read the number as chapter 5.
     *
     * @param   \Closure  $factory  Makes the provider
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[DataProvider('providerFactories')]
    #[TestDox('The provider serves "Jude 5" through the structured path as Jude 1:5')]
    public function testProvidersServeTheVerse(\Closure $factory): void
    {
        $provider = $factory();

        $result = $provider->getPassage('Jude 5', 'kjv');

        $this->assertCount(1, $provider->structured);
        $ref = $provider->structured[0];
        $this->assertSame([165, 1, 5, 1, 5], [$ref->booknumber, $ref->chapterBegin, $ref->verseBegin, $ref->chapterEnd, $ref->verseEnd]);
        $this->assertSame('Jude 5', $result->reference, "The caller's reference stays the label.");
        $this->assertSame('text', $result->text);
    }

    /**
     * A reference written with its chapter keeps the provider's own path.
     *
     * The structured path formats "Jude 5" as "Jude 1:5" and, for a provider
     * without its own, asks the string path for that. Routing "Jude 1:5" again
     * would never end.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('"Jude 1:5" keeps the provider\'s own path')]
    public function testAWrittenChapterKeepsTheOwnPath(): void
    {
        $provider = self::providerFactories()['Local'][0]();

        $result = $provider->getPassage('Jude 1:5', 'kjv');

        $this->assertSame([], $provider->structured);
        $this->assertSame('own path', $result->text);
    }

    /**
     * LocalProvider, end to end, queries Jude 1:5 for "Jude 5".
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('LocalProvider queries chapter 1, verse 5 for "Jude 5"')]
    public function testLocalQueriesTheVerse(): void
    {
        $provider = new class () extends LocalProvider {
            /**
             * The parsed reference of each query, in order.
             *
             * @var    list<array<string, int>>
             * @since  __DEPLOY_VERSION__
             */
            public array $queried = [];

            /**
             * Record the query and answer with a one-word passage.
             *
             * @param   array   $parsed       Parsed reference
             * @param   string  $reference    Reference label
             * @param   string  $translation  Translation abbreviation
             *
             * @return  BiblePassageResult  A passage labelled with the reference it was asked for
             *
             * @since   __DEPLOY_VERSION__
             */
            protected function queryVerses(array $parsed, string $reference, string $translation): BiblePassageResult
            {
                $this->queried[] = $parsed;

                return new BiblePassageResult(text: 'text', reference: $reference, translation: $translation);
            }
        };

        $result = $provider->getPassage('Jude 5', 'kjv');

        $this->assertCount(1, $provider->queried);
        $this->assertSame(65, $provider->queried[0]['book'], 'Jude is standard book 65 in the verse table.');
        $this->assertSame(
            [1, 5, 1, 5],
            [$provider->queried[0]['chapter_begin'], $provider->queried[0]['verse_begin'], $provider->queried[0]['chapter_end'], $provider->queried[0]['verse_end']]
        );
        $this->assertSame('Jude 5', $result->reference);
    }
}
