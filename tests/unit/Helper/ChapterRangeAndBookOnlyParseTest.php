<?php

/**
 * The two reference shapes parseReference() couldn't read back.
 *
 * formatReference() writes "John 3-4" for a range of whole chapters, and a
 * consumer that stores a reference with no chapter shows the book's name. The
 * parser read neither, so an editor typing either got an unresolved reference.
 *
 * @package    CWM.Library.Scripture.Tests
 * @copyright  (C) 2026 CWM Team All rights reserved
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace CWM\Library\Scripture\Tests\Helper;

use CWM\Library\Scripture\Helper\ScriptureHelper;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

/**
 * Pins how chapter ranges and bare book names parse.
 *
 * @since  __DEPLOY_VERSION__
 */
class ChapterRangeAndBookOnlyParseTest extends TestCase
{
    /**
     * Chapter ranges in each written form.
     *
     * @return  array<string, array{0: string, 1: int, 2: int, 3: int}>  Text, book, first and last chapter
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function chapterRangeProvider(): array
    {
        return [
            'plain'           => ['John 3-4', 143, 3, 4],
            'spaced'          => ['John 3 - 4', 143, 3, 4],
            'plus-separated'  => ['John+3-4', 143, 3, 4],
            'numbered book'   => ['1 John 2-3', 162, 2, 3],
            'multi-word book' => ['Song of Solomon 2-3', 122, 2, 3],
            'abbreviation'    => ['Gen 2-3', 101, 2, 3],
        ];
    }

    /**
     * A chapter range reads as the whole chapters, with no verses.
     *
     * @param   string  $text   Reference text
     * @param   int     $book   Expected book number
     * @param   int     $first  Expected first chapter
     * @param   int     $last   Expected last chapter
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[DataProvider('chapterRangeProvider')]
    #[TestDox('"$text" reads as chapters $first to $last')]
    public function testChapterRangeReadsAsWholeChapters(string $text, int $book, int $first, int $last): void
    {
        $ref = ScriptureHelper::parseReference($text);

        $this->assertNotNull($ref, "\"$text\" must parse.");
        $this->assertSame($book, $ref->booknumber);
        $this->assertSame($first, $ref->chapterBegin);
        $this->assertSame(0, $ref->verseBegin);
        $this->assertSame($last, $ref->chapterEnd);
        $this->assertSame(0, $ref->verseEnd);
    }

    /**
     * Texts shaped like a chapter range that aren't one.
     *
     * @return  array<string, array{0: string}>  Reference text
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function notAChapterRangeProvider(): array
    {
        return [
            'reversed'     => ['John 4-3'],
            'one chapter'  => ['John 3-3'],
            'from zero'    => ['John 0-2'],
            'unknown book' => ['NotABook 2-3'],
            'Obadiah'      => ['Obadiah 1-4'],
            'Philemon'     => ['Philemon 1-2'],
            '2 John'       => ['2 John 1-2'],
            '3 John'       => ['3 John 1-2'],
            'Jude'         => ['Jude 1-3'],
        ];
    }

    /**
     * A range that runs backwards, names no book, or belongs to a single-chapter
     * book stays unresolved.
     *
     * "Jude 1-3" usually means verses in a book with one chapter, so reading it as
     * chapters 1 to 3 would store a reference to chapters that don't exist.
     *
     * @param   string  $text  Reference text
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[DataProvider('notAChapterRangeProvider')]
    #[TestDox('"$text" is not read as a chapter range')]
    public function testNotAChapterRange(string $text): void
    {
        $this->assertNull(ScriptureHelper::parseReference($text));
        $this->assertNull(ScriptureHelper::parseReference($text, allowBookOnly: true));
    }

    /**
     * Bare book names, as written and as abbreviated.
     *
     * @return  array<string, array{0: string, 1: int}>  Text and book number
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function bareNameProvider(): array
    {
        return [
            'one word'      => ['Psalms', 119],
            'numbered book' => ['1 John', 162],
            'multi-word'    => ['Song of Solomon', 122],
            'abbreviation'  => ['Gen', 101],
            'one chapter'   => ['Jude', 165],
        ];
    }

    /**
     * A bare book name reads as the whole book only when the caller asks for it.
     *
     * No provider can fetch a whole book, so a caller that shows passages must
     * not get one by default.
     *
     * @param   string  $text  Reference text
     * @param   int     $book  Expected book number
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[DataProvider('bareNameProvider')]
    #[TestDox('"$text" reads as the whole book only with allowBookOnly')]
    public function testABareBookNameNeedsTheFlag(string $text, int $book): void
    {
        $this->assertNull(ScriptureHelper::parseReference($text), 'Without the flag, a bare name stays unresolved.');

        $ref = ScriptureHelper::parseReference($text, allowBookOnly: true);

        $this->assertNotNull($ref, "\"$text\" must parse with the flag.");
        $this->assertSame($book, $ref->booknumber);
        $this->assertSame(0, $ref->chapterBegin);
        $this->assertSame(0, $ref->verseBegin);
        $this->assertSame(0, $ref->chapterEnd);
        $this->assertSame(0, $ref->verseEnd);
        $this->assertSame($text, $ref->referenceText);
    }

    /**
     * Text that names no book stays unresolved even with the flag.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('the flag still rejects text that names no book')]
    public function testTheFlagRejectsTextThatNamesNoBook(): void
    {
        $this->assertNull(ScriptureHelper::parseReference('just some text', allowBookOnly: true));
        $this->assertNull(ScriptureHelper::parseReference('John.', allowBookOnly: true));
        $this->assertNull(ScriptureHelper::parseReference('NotABook', allowBookOnly: true));
        $this->assertNull(ScriptureHelper::parseReference('', allowBookOnly: true));
    }

    /**
     * Every shape that parsed before parses the same with the flag.
     *
     * @return  array<string, array{0: string}>  Reference text
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function otherShapeProvider(): array
    {
        return [
            'verse'               => ['John 3:16'],
            'verse range'         => ['Luke 7:36-38'],
            'cross-chapter range' => ['John 3:16-4:2'],
            'chapter'             => ['Psalm 23'],
            'chapter range'       => ['John 3-4'],
        ];
    }

    /**
     * The flag changes nothing for a reference with a chapter.
     *
     * @param   string  $text  Reference text
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[DataProvider('otherShapeProvider')]
    #[TestDox('"$text" parses the same with or without allowBookOnly')]
    public function testTheFlagLeavesOtherShapesAlone(string $text): void
    {
        $plain   = ScriptureHelper::parseReference($text);
        $flagged = ScriptureHelper::parseReference($text, allowBookOnly: true);

        $this->assertNotNull($plain);
        $this->assertEquals($plain, $flagged);
    }
}
