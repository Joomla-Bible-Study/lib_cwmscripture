<?php

/**
 * Chapter ranges mean the same passage whichever provider serves them.
 *
 * Once parseReference() read "John 3-4" as chapters 3 to 4, two providers would
 * still have disagreed. LocalProvider's own parser reads it as John 3:1-4, and
 * BibleBrain's endpoint serves one chapter per request, so it returned the first
 * chapter of any reference that spans two, cross-chapter verse ranges included.
 *
 * @package    CWM.Library.Scripture.Tests
 * @copyright  (C) 2026 CWM Team All rights reserved
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace CWM\Library\Scripture\Tests\Bible;

use CWM\Library\Scripture\Bible\BiblePassageResult;
use CWM\Library\Scripture\Bible\Provider\BibleBrainProvider;
use CWM\Library\Scripture\Bible\Provider\LocalProvider;
use CWM\Library\Scripture\Helper\ScriptureReference;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

/**
 * Pins how LocalProvider and BibleBrainProvider serve references that span chapters.
 *
 * @since  __DEPLOY_VERSION__
 */
class ChapterRangeProviderTest extends TestCase
{
    /**
     * A LocalProvider that records what it would query instead of querying.
     *
     * @return  LocalProvider
     *
     * @since   __DEPLOY_VERSION__
     */
    private static function localProvider(): LocalProvider
    {
        return new class () extends LocalProvider {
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
    }

    /**
     * A BibleBrainProvider whose requests and cache live in memory.
     *
     * @param   array<int, list<int>>  $chapters  Chapter => the verse numbers it holds; any other chapter fails
     *
     * @return  BibleBrainProvider
     *
     * @since   __DEPLOY_VERSION__
     */
    private static function bibleBrainProvider(array $chapters): BibleBrainProvider
    {
        $provider = new class ('test-key') extends BibleBrainProvider {
            /**
             * Chapter => the verse numbers it holds.
             *
             * @var    array<int, list<int>>
             * @since  __DEPLOY_VERSION__
             */
            public array $chapters = [];

            /**
             * The parsed reference of each request, in order.
             *
             * @var    list<array<string, mixed>>
             * @since  __DEPLOY_VERSION__
             */
            public array $requested = [];

            /**
             * The reference of each cache write, in order.
             *
             * @var    list<string>
             * @since  __DEPLOY_VERSION__
             */
            public array $written = [];

            /**
             * Nothing is cached.
             *
             * @param   string  $provider     Provider name
             * @param   string  $translation  Translation abbreviation
             * @param   string  $reference    Reference label
             *
             * @return  BiblePassageResult|null  Always null
             *
             * @since   __DEPLOY_VERSION__
             */
            protected function readCache(string $provider, string $translation, string $reference): ?BiblePassageResult
            {
                return null;
            }

            /**
             * Record the write instead of storing it.
             *
             * @param   string  $provider     Provider name
             * @param   string  $translation  Translation abbreviation
             * @param   string  $reference    Reference label
             * @param   string  $text         Passage text
             * @param   string  $copyright    Copyright notice
             *
             * @return  void
             *
             * @since   __DEPLOY_VERSION__
             */
            protected function writeCache(
                string $provider,
                string $translation,
                string $reference,
                string $text,
                string $copyright = ''
            ): void {
                $this->written[] = $reference;
            }

            /**
             * Answer from $chapters, verses within any requested bounds, "c{chapter}v{verse}" each.
             *
             * @param   array   $parsed       Book code, chapter and verse range
             * @param   string  $reference    Reference label
             * @param   string  $translation  Translation abbreviation
             *
             * @return  array{verses: array, data: array}|null  The verses, or null for an unknown chapter
             *
             * @since   __DEPLOY_VERSION__
             */
            protected function requestVerses(array $parsed, string $reference, string $translation): ?array
            {
                $this->requested[] = $parsed;

                if (!isset($this->chapters[$parsed['chapter']])) {
                    return null;
                }

                $verses = [];

                foreach ($this->chapters[$parsed['chapter']] as $verse) {
                    if ($parsed['verse_start'] > 0 && ($verse < $parsed['verse_start'] || $verse > $parsed['verse_end'])) {
                        continue;
                    }

                    $verses[] = ['verse_start' => $verse, 'verse_text' => 'c' . $parsed['chapter'] . 'v' . $verse];
                }

                return ['verses' => $verses, 'data' => ['data' => $verses]];
            }
        };

        $provider->chapters = $chapters;

        return $provider;
    }

    /**
     * LocalProvider reads a chapter-range string as chapters, not as verses.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('LocalProvider serves "John 3-4" as chapters 3 to 4')]
    public function testLocalReadsAChapterRangeAsChapters(): void
    {
        $provider = self::localProvider();

        $result = $provider->getPassage('John 3-4', 'kjv');

        $this->assertCount(1, $provider->queried);
        $this->assertSame(43, $provider->queried[0]['book'], 'John is standard book 43 in the verse table.');
        $this->assertSame(3, $provider->queried[0]['chapter_begin']);
        $this->assertSame(4, $provider->queried[0]['chapter_end']);
        $this->assertSame(0, $provider->queried[0]['verse_begin']);
        $this->assertSame(0, $provider->queried[0]['verse_end']);
        $this->assertSame('John 3-4', $result->reference, 'The caller\'s reference stays the label.');
    }

    /**
     * LocalProvider keeps its own reading for every other shape.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('LocalProvider keeps its own path for a verse range')]
    public function testLocalKeepsItsOwnPathForOtherShapes(): void
    {
        $provider = self::localProvider();

        $result = $provider->getPassage('John+3:16-18', 'kjv');

        $this->assertCount(1, $provider->queried);
        $this->assertSame(3, $provider->queried[0]['chapter_begin']);
        $this->assertSame(16, $provider->queried[0]['verse_begin']);
        $this->assertSame(3, $provider->queried[0]['chapter_end']);
        $this->assertSame(18, $provider->queried[0]['verse_end']);
        $this->assertSame('John+3:16-18', $result->reference);
    }

    /**
     * BibleBrain requests each chapter of a chapter range and joins them.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('BibleBrain fetches each chapter of a chapter range')]
    public function testBibleBrainFetchesEachChapter(): void
    {
        $provider = self::bibleBrainProvider([3 => [1, 2], 4 => [1, 2]]);

        $result = $provider->getPassageFor(new ScriptureReference(booknumber: 143, chapterBegin: 3, chapterEnd: 4), 'ENGKJV');

        $this->assertSame([3, 4], array_column($provider->requested, 'chapter'));
        $this->assertSame([0, 0], array_column($provider->requested, 'verse_start'), 'Whole chapters are requested.');
        $this->assertSame('[1] c3v1 [2] c3v2 [1] c4v1 [2] c4v2', $result->text);
        $this->assertCount(1, $provider->written, 'Only the joined passage is cached.');
    }

    /**
     * A cross-chapter verse range keeps its start verse in the first chapter and
     * its end verse in the last.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('BibleBrain slices a cross-chapter verse range to its bounds')]
    public function testBibleBrainSlicesACrossChapterRange(): void
    {
        $provider = self::bibleBrainProvider([3 => [14, 15, 16, 17, 18], 4 => [1, 2, 3, 4]]);

        $result = $provider->getPassageFor(
            new ScriptureReference(booknumber: 143, chapterBegin: 3, verseBegin: 16, chapterEnd: 4, verseEnd: 2),
            'ENGKJV'
        );

        $this->assertSame('[16] c3v16 [17] c3v17 [18] c3v18 [1] c4v1 [2] c4v2', $result->text);
    }

    /**
     * A chapter that fails empties the whole passage and caches nothing.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('⚠️ a failed chapter stops the fetch and caches nothing')]
    public function testBibleBrainStopsAtAFailedChapter(): void
    {
        $provider = self::bibleBrainProvider([3 => [1, 2]]);

        $result = $provider->getPassageFor(new ScriptureReference(booknumber: 143, chapterBegin: 3, chapterEnd: 4), 'ENGKJV');

        $this->assertSame('', $result->text);
        $this->assertSame([], $provider->written);
    }

    /**
     * A chapter-range string reaches the per-chapter path and keeps its label.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('BibleBrain serves a chapter-range string per chapter')]
    public function testBibleBrainRoutesAChapterRangeString(): void
    {
        $provider = self::bibleBrainProvider([3 => [1], 4 => [1]]);

        $result = $provider->getPassage('John+3-4', 'ENGKJV');

        $this->assertSame([3, 4], array_column($provider->requested, 'chapter'));
        $this->assertSame('[1] c3v1 [1] c4v1', $result->text);
        $this->assertSame('John+3-4', $result->reference, 'The caller\'s reference stays the label.');
    }

    /**
     * A reference within one chapter is still a single bounded request.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('BibleBrain keeps a single request within one chapter')]
    public function testBibleBrainKeepsOneRequestWithinAChapter(): void
    {
        $provider = self::bibleBrainProvider([3 => [15, 16, 17]]);

        $result = $provider->getPassageFor(
            new ScriptureReference(booknumber: 143, chapterBegin: 3, verseBegin: 16, chapterEnd: 3, verseEnd: 16),
            'ENGKJV'
        );

        $this->assertCount(1, $provider->requested);
        $this->assertSame(16, $provider->requested[0]['verse_start']);
        $this->assertSame(16, $provider->requested[0]['verse_end']);
        $this->assertSame('[16] c3v16', $result->text);
    }

    /**
     * A reference spanning more chapters than the cap is refused without a request.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('BibleBrain refuses a range longer than its chapter cap')]
    public function testBibleBrainRefusesAnOverlongRange(): void
    {
        $provider = self::bibleBrainProvider([]);

        $result = $provider->getPassageFor(new ScriptureReference(booknumber: 119, chapterBegin: 1, chapterEnd: 31), 'ENGKJV');

        $this->assertSame([], $provider->requested);
        $this->assertSame('', $result->text);
    }
}
