<?php

/**
 * Part of CWM Scripture Library
 *
 * @package    CWM.Library.Scripture
 * @copyright  (C) 2026 CWM Team All rights reserved
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 * @link       https://www.christianwebministries.org
 */

namespace CWM\Library\Scripture\Helper;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Scripture helper for parsing, formatting, and managing scripture references.
 *
 * Contains only the generic parsing/formatting logic. Study-specific methods
 * (getScripturesForStudy, saveScriptures, etc.) remain in Proclaim's own helper.
 *
 * @since  1.0.0
 */
class ScriptureHelper
{
    /**
     * Regex for parsing scripture references.
     *
     * @var string
     * @since 1.0.0
     */
    private const REFERENCE_REGEX = '/^(.+?)\s+(\d+)(?::(\d+)(?:\s*-\s*(?:(\d+):)?(\d+))?)?$/';

    /**
     * Regex for a range of whole chapters, "John 3-4", which formatReference()
     * writes for a reference with no verses.
     *
     * @var string
     * @since 1.1.30
     */
    private const string CHAPTER_RANGE_REGEX = '/^(.+?)\s+(\d+)\s*-\s*(\d+)$/';

    /**
     * Books with a single chapter: Obadiah, Philemon, 2 John, 3 John and Jude.
     *
     * These are cited by verse alone: "Jude 5" is verse 5 and "Jude 1-3" verses
     * 1 to 3, since the chapters those numbers would name don't exist. "Jude 1"
     * stays chapter 1, the whole book.
     *
     * @var int[]
     * @since 1.1.30
     */
    private const array SINGLE_CHAPTER_BOOKS = [131, 157, 163, 164, 165];

    /**
     * English abbreviation to booknumber map.
     * Book numbering: 101-166 canonical, 167-173 deuterocanonical.
     *
     * @var array<string, int>
     * @since 1.0.0
     */
    private const array ABBREVIATIONS = [
        // Old Testament
        'gen'          => 101, 'genesis' => 101,
        'ex'           => 102, 'exod' => 102, 'exodus' => 102,
        'lev'          => 103, 'leviticus' => 103,
        'num'          => 104, 'numbers' => 104,
        'deut'         => 105, 'deuteronomy' => 105,
        'josh'         => 106, 'joshua' => 106,
        'judg'         => 107, 'judges' => 107,
        'ruth'         => 108,
        '1 sam'        => 109, '1sam' => 109, '1 samuel' => 109, '1samuel' => 109,
        '2 sam'        => 110, '2sam' => 110, '2 samuel' => 110, '2samuel' => 110,
        '1 kgs'        => 111, '1kgs' => 111, '1 kings' => 111, '1kings' => 111,
        '2 kgs'        => 112, '2kgs' => 112, '2 kings' => 112, '2kings' => 112,
        '1 chr'        => 113, '1chr' => 113, '1 chron' => 113, '1chron' => 113,
        '1 chronicles' => 113, '1chronicles' => 113,
        '2 chr'        => 114, '2chr' => 114, '2 chron' => 114, '2chron' => 114,
        '2 chronicles' => 114, '2chronicles' => 114,
        'ezra'         => 115,
        'neh'          => 116, 'nehemiah' => 116,
        'esth'         => 117, 'esther' => 117,
        'job'          => 118,
        'ps'           => 119, 'psa' => 119, 'psalm' => 119, 'psalms' => 119,
        'prov'         => 120, 'proverbs' => 120,
        'eccl'         => 121, 'ecclesiastes' => 121,
        'song'         => 122, 'song of solomon' => 122, 'sos' => 122,
        'isa'          => 123, 'isaiah' => 123,
        'jer'          => 124, 'jeremiah' => 124,
        'lam'          => 125, 'lamentations' => 125,
        'ezek'         => 126, 'ezekiel' => 126,
        'dan'          => 127, 'daniel' => 127,
        'hos'          => 128, 'hosea' => 128,
        'joel'         => 129,
        'amos'         => 130,
        'obad'         => 131, 'obadiah' => 131,
        'jonah'        => 132,
        'mic'          => 133, 'micah' => 133,
        'nah'          => 134, 'nahum' => 134,
        'hab'          => 135, 'habakkuk' => 135,
        'zeph'         => 136, 'zephaniah' => 136,
        'hag'          => 137, 'haggai' => 137,
        'zech'         => 138, 'zechariah' => 138,
        'mal'          => 139, 'malachi' => 139,

        // New Testament
        'matt'    => 140, 'mt' => 140, 'matthew' => 140,
        'mark'    => 141, 'mk' => 141,
        'luke'    => 142, 'lk' => 142,
        'john'    => 143, 'jn' => 143,
        'acts'    => 144,
        'rom'     => 145, 'romans' => 145,
        '1 cor'   => 146, '1cor' => 146, '1 corinthians' => 146, '1corinthians' => 146,
        '2 cor'   => 147, '2cor' => 147, '2 corinthians' => 147, '2corinthians' => 147,
        'gal'     => 148, 'galatians' => 148,
        'eph'     => 149, 'ephesians' => 149,
        'phil'    => 150, 'philippians' => 150,
        'col'     => 151, 'colossians' => 151,
        '1 thess' => 152, '1thess' => 152, '1 thessalonians' => 152, '1thessalonians' => 152,
        '2 thess' => 153, '2thess' => 153, '2 thessalonians' => 153, '2thessalonians' => 153,
        '1 tim'   => 154, '1tim' => 154, '1 timothy' => 154, '1timothy' => 154,
        '2 tim'   => 155, '2tim' => 155, '2 timothy' => 155, '2timothy' => 155,
        'titus'   => 156, 'tit' => 156,
        'phlm'    => 157, 'philemon' => 157, 'phm' => 157,
        'heb'     => 158, 'hebrews' => 158,
        'jas'     => 159, 'james' => 159,
        '1 pet'   => 160, '1pet' => 160, '1 peter' => 160, '1peter' => 160,
        '2 pet'   => 161, '2pet' => 161, '2 peter' => 161, '2peter' => 161,
        '1 john'  => 162, '1john' => 162, '1 jn' => 162, '1jn' => 162,
        '2 john'  => 163, '2john' => 163, '2 jn' => 163, '2jn' => 163,
        '3 john'  => 164, '3john' => 164, '3 jn' => 164, '3jn' => 164,
        'jude'    => 165,
        'rev'     => 166, 'revelation' => 166, 'revelations' => 166,

        // Deuterocanonical
        'tobit'       => 167, 'tob' => 167,
        'judith'      => 168, 'jdt' => 168,
        '1 maccabees' => 169, '1maccabees' => 169, '1 macc' => 169, '1macc' => 169,
        '2 maccabees' => 170, '2maccabees' => 170, '2 macc' => 170, '2macc' => 170,
        'wisdom'      => 171, 'wis' => 171,
        'sirach'      => 172, 'sir' => 172,
        'baruch'      => 173, 'bar' => 173,
    ];

    /**
     * Language key to booknumber map.
     *
     * @var array<string, int>
     * @since 1.0.0
     */
    private const array BOOK_KEYS = [
        'JBS_BBK_GENESIS'         => 101, 'JBS_BBK_EXODUS' => 102, 'JBS_BBK_LEVITICUS' => 103,
        'JBS_BBK_NUMBERS'         => 104, 'JBS_BBK_DEUTERONOMY' => 105, 'JBS_BBK_JOSHUA' => 106,
        'JBS_BBK_JUDGES'          => 107, 'JBS_BBK_RUTH' => 108, 'JBS_BBK_1SAMUEL' => 109,
        'JBS_BBK_2SAMUEL'         => 110, 'JBS_BBK_1KINGS' => 111, 'JBS_BBK_2KINGS' => 112,
        'JBS_BBK_1CHRONICLES'     => 113, 'JBS_BBK_2CHRONICLES' => 114, 'JBS_BBK_EZRA' => 115,
        'JBS_BBK_NEHEMIAH'        => 116, 'JBS_BBK_ESTHER' => 117, 'JBS_BBK_JOB' => 118,
        'JBS_BBK_PSALM'           => 119, 'JBS_BBK_PROVERBS' => 120, 'JBS_BBK_ECCLESIASTES' => 121,
        'JBS_BBK_SONG_OF_SOLOMON' => 122, 'JBS_BBK_ISAIAH' => 123, 'JBS_BBK_JEREMIAH' => 124,
        'JBS_BBK_LAMENTATIONS'    => 125, 'JBS_BBK_EZEKIEL' => 126, 'JBS_BBK_DANIEL' => 127,
        'JBS_BBK_HOSEA'           => 128, 'JBS_BBK_JOEL' => 129, 'JBS_BBK_AMOS' => 130,
        'JBS_BBK_OBADIAH'         => 131, 'JBS_BBK_JONAH' => 132, 'JBS_BBK_MICAH' => 133,
        'JBS_BBK_NAHUM'           => 134, 'JBS_BBK_HABAKKUK' => 135, 'JBS_BBK_ZEPHANIAH' => 136,
        'JBS_BBK_HAGGAI'          => 137, 'JBS_BBK_ZECHARIAH' => 138, 'JBS_BBK_MALACHI' => 139,
        'JBS_BBK_MATTHEW'         => 140, 'JBS_BBK_MARK' => 141, 'JBS_BBK_LUKE' => 142,
        'JBS_BBK_JOHN'            => 143, 'JBS_BBK_ACTS' => 144, 'JBS_BBK_ROMANS' => 145,
        'JBS_BBK_1CORINTHIANS'    => 146, 'JBS_BBK_2CORINTHIANS' => 147, 'JBS_BBK_GALATIANS' => 148,
        'JBS_BBK_EPHESIANS'       => 149, 'JBS_BBK_PHILIPPIANS' => 150, 'JBS_BBK_COLOSSIANS' => 151,
        'JBS_BBK_1THESSALONIANS'  => 152, 'JBS_BBK_2THESSALONIANS' => 153, 'JBS_BBK_1TIMOTHY' => 154,
        'JBS_BBK_2TIMOTHY'        => 155, 'JBS_BBK_TITUS' => 156, 'JBS_BBK_PHILEMON' => 157,
        'JBS_BBK_HEBREWS'         => 158, 'JBS_BBK_JAMES' => 159, 'JBS_BBK_1PETER' => 160,
        'JBS_BBK_2PETER'          => 161, 'JBS_BBK_1JOHN' => 162, 'JBS_BBK_2JOHN' => 163,
        'JBS_BBK_3JOHN'           => 164, 'JBS_BBK_JUDE' => 165, 'JBS_BBK_REVELATION' => 166,
        'JBS_BBK_TOBIT'           => 167, 'JBS_BBK_JUDITH' => 168, 'JBS_BBK_1MACCABEES' => 169,
        'JBS_BBK_2MACCABEES'      => 170, 'JBS_BBK_WISDOM' => 171, 'JBS_BBK_SIRACH' => 172,
        'JBS_BBK_BARUCH'          => 173,
    ];

    /**
     * Earlier book names a language file has since replaced, by language tag.
     *
     * A reference saved under one, such as "Akte 2:1" on a German site, still
     * resolves while that language is active. Only parsing reads these: pages
     * and the book list show the language file's current name.
     *
     * @var array<string, array<string, string>>
     * @since 1.1.28
     */
    private const array LEGACY_BOOK_NAMES = [
        'cs-CZ' => [
            'JBS_BBK_NUMBERS'      => 'Čísla',
            'JBS_BBK_JOB'          => 'Práce',
            'JBS_BBK_LAMENTATIONS' => 'Nářky',
            'JBS_BBK_OBADIAH'      => 'Obadiáš',
            'JBS_BBK_MICAH'        => 'Michaš',
            'JBS_BBK_ZEPHANIAH'    => 'Sefoniáš',
            'JBS_BBK_MARK'         => 'Označit',
            'JBS_BBK_ROMANS'       => 'Římané',
            'JBS_BBK_1MACCABEES'   => '1 Makabejská',
        ],
        'de-DE' => [
            'JBS_BBK_NUMBERS'     => 'Zahlen',
            'JBS_BBK_2CHRONICLES' => '2 Chroniken',
            'JBS_BBK_JOB'         => 'Arbeit',
            'JBS_BBK_MARK'        => 'Markieren',
            'JBS_BBK_ACTS'        => 'Akte',
        ],
        'es-ES' => [
            'JBS_BBK_LEVITICUS'  => 'Levíticio',
            'JBS_BBK_RUTH'       => 'Piedad',
            'JBS_BBK_JOB'        => 'Trabajo',
            'JBS_BBK_MARK'       => 'Marca',
            'JBS_BBK_JAMES'      => 'Jaime',
            'JBS_BBK_REVELATION' => 'Revelación',
        ],
        'hu-HU' => [
            'JBS_BBK_1KINGS'     => 'Királyok 1. könyve',
            'JBS_BBK_JOB'        => 'Munka',
            'JBS_BBK_ACTS'       => 'ApCsel',
            'JBS_BBK_3JOHN'      => 'János 3. levele',
            'JBS_BBK_REVELATION' => 'Kinyilatkoztatás',
        ],
        'nl-NL' => [
            'JBS_BBK_NUMBERS'      => 'Getallen',
            'JBS_BBK_JOB'          => 'Functie',
            'JBS_BBK_LAMENTATIONS' => 'Klaagzangen',
            'JBS_BBK_MARK'         => 'Markering',
        ],
        'nb-NO' => [
            'JBS_BBK_NUMBERS'     => 'Tall',
            'JBS_BBK_DEUTERONOMY' => 'Deuteronomium',
            'JBS_BBK_JUDGES'      => 'Dommere',
            'JBS_BBK_2KINGS'      => '2 Kongebøker',
            'JBS_BBK_JOB'         => 'Jobb',
            'JBS_BBK_MARK'        => 'Merke',
            'JBS_BBK_2MACCABEES'  => '2 Makkabeerbøker',
        ],
    ];

    /**
     * Cache for translated book names to booknumber, per language tag.
     *
     * Keyed by tag because a multilingual site can render more than one language
     * in a single request; a single flat map would answer the second language
     * from the first one's names.
     *
     * @var array<string, array<string, int>>
     * @since 1.0.0
     */
    private static array $translatedBookCache = [];

    /**
     * Which language tags loadLanguage() has already been asked for.
     *
     * Guards the call, not the outcome — an absent tag means "not asked yet, ask
     * now", which is why tags must not be pre-seeded. Named for the attempt
     * rather than the state because "languageLoaded = false" reads like a
     * language that failed to load, and invites someone to helpfully flip the
     * default, which would skip the load entirely and put every book back to a
     * raw key.
     *
     * @var array<string, bool>
     * @since 1.1.10
     */
    private static array $languageLoadAttempted = [];

    /**
     * Parse a human-readable scripture reference into a ScriptureReference object.
     *
     * Reads "John 3:16", "John 3:16-18", "John 3:16-4:2", "John 3" and the
     * chapter range "John 3-4". A bare book name, "Psalms", is read as the whole
     * book (chapter 0) only when the caller asks for it: no provider can fetch
     * a whole book, so a caller that shows passages should leave it off.
     *
     * @param   string  $text           The reference text to parse
     * @param   bool    $allowBookOnly  Read a bare book name as a reference to the whole book
     *
     * @return  ScriptureReference|null  Parsed reference or null if unparsable
     *
     * @since  1.0.0
     */
    public static function parseReference(string $text, bool $allowBookOnly = false): ?ScriptureReference
    {
        // `+` is a separator, not part of a book name: references arrive
        // URL-encoded from query strings, and the providers each normalised it
        // themselves before matching. Doing it here lets them delegate to this
        // method without silently rejecting a form they accept today.
        $text = trim(str_replace('+', ' ', $text));

        if ($text === '') {
            return null;
        }

        if (!preg_match(self::REFERENCE_REGEX, $text, $matches)) {
            return self::parseChapterRange($text) ?? ($allowBookOnly ? self::parseBookOnly($text) : null);
        }

        $bookName     = trim($matches[1]);
        $chapterBegin = (int) $matches[2];
        $verseBegin   = isset($matches[3]) && $matches[3] !== '' ? (int) $matches[3] : 0;
        $chapterEnd   = isset($matches[4]) && $matches[4] !== '' ? (int) $matches[4] : $chapterBegin;
        $verseEnd     = isset($matches[5]) && $matches[5] !== '' ? (int) $matches[5] : $verseBegin;

        if ($verseEnd > 0 && (!isset($matches[4]) || $matches[4] === '')) {
            $chapterEnd = $chapterBegin;
        }

        if (!isset($matches[3]) || $matches[3] === '') {
            $verseBegin = 0;
            $verseEnd   = 0;
            $chapterEnd = $chapterBegin;
        }

        $booknumber = self::getBookNumber($bookName);

        // "John 3 - 4" matches above with "John 3 -" as the book, which names
        // nothing; the chapter-range reading gets its turn here.
        if ($booknumber === 0) {
            return self::parseChapterRange($text) ?? ($allowBookOnly ? self::parseBookOnly($text) : null);
        }

        // "Jude 5" names a verse: the book has no chapter 5.
        if ($verseBegin === 0 && $chapterBegin > 1 && self::isSingleChapterBook($booknumber)) {
            return self::singleChapterVerses($booknumber, $chapterBegin, $chapterBegin, $text);
        }

        return new ScriptureReference(
            booknumber:    $booknumber,
            chapterBegin:  $chapterBegin,
            verseBegin:    $verseBegin,
            chapterEnd:    $chapterEnd,
            verseEnd:      $verseEnd,
            referenceText: $text,
        );
    }

    /**
     * Read "Book C1-C2" as the whole chapters C1 to C2.
     *
     * A range must run forward from chapter 1 or later. In a single-chapter book
     * it is a range of verses instead (see SINGLE_CHAPTER_BOOKS).
     *
     * @param   string  $text  Trimmed reference text, `+` already normalised
     *
     * @return  ScriptureReference|null  The chapter range, or null when the text isn't one
     *
     * @since   1.1.30
     */
    private static function parseChapterRange(string $text): ?ScriptureReference
    {
        if (!preg_match(self::CHAPTER_RANGE_REGEX, $text, $matches)) {
            return null;
        }

        $first      = (int) $matches[2];
        $last       = (int) $matches[3];
        $booknumber = self::getBookNumber(trim($matches[1]));

        if ($booknumber === 0 || $first < 1 || $last <= $first) {
            return null;
        }

        if (self::isSingleChapterBook($booknumber)) {
            return self::singleChapterVerses($booknumber, $first, $last, $text);
        }

        return new ScriptureReference(
            booknumber:    $booknumber,
            chapterBegin:  $first,
            verseBegin:    0,
            chapterEnd:    $last,
            verseEnd:      0,
            referenceText: $text,
        );
    }

    /**
     * Whether a book has a single chapter, so a bare number in it names a verse.
     *
     * @param   int  $booknumber  Book number (101-173)
     *
     * @return  bool  True for Obadiah, Philemon, 2 John, 3 John and Jude
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function isSingleChapterBook(int $booknumber): bool
    {
        return \in_array($booknumber, self::SINGLE_CHAPTER_BOOKS, true);
    }

    /**
     * Verses of a single-chapter book's only chapter.
     *
     * @param   int     $booknumber  Book number of a single-chapter book
     * @param   int     $first       First verse
     * @param   int     $last        Last verse, the same as the first for one verse
     * @param   string  $text        The reference as written
     *
     * @return  ScriptureReference  Chapter 1, verses $first to $last
     *
     * @since   __DEPLOY_VERSION__
     */
    private static function singleChapterVerses(int $booknumber, int $first, int $last, string $text): ScriptureReference
    {
        return new ScriptureReference(
            booknumber:    $booknumber,
            chapterBegin:  1,
            verseBegin:    $first,
            chapterEnd:    1,
            verseEnd:      $last,
            referenceText: $text,
        );
    }

    /**
     * Read a bare book name as a reference to the whole book.
     *
     * @param   string  $text  Trimmed reference text, `+` already normalised
     *
     * @return  ScriptureReference|null  The book with chapter 0, or null when the text names no book
     *
     * @since   1.1.30
     */
    private static function parseBookOnly(string $text): ?ScriptureReference
    {
        $booknumber = self::getBookNumber($text);

        return $booknumber === 0 ? null : new ScriptureReference(
            booknumber:    $booknumber,
            chapterBegin:  0,
            verseBegin:    0,
            chapterEnd:    0,
            verseEnd:      0,
            referenceText: $text,
        );
    }

    /**
     * Format a scripture reference from structured data into a human-readable string.
     *
     * @param   int  $booknumber    Book number (101-173)
     * @param   int  $chapterBegin  Starting chapter
     * @param   int  $verseBegin    Starting verse (0 for chapter-only)
     * @param   int  $chapterEnd    Ending chapter
     * @param   int  $verseEnd      Ending verse (0 for chapter-only)
     *
     * @return  string  Formatted reference (e.g. "Luke 7:36-38")
     *
     * @since  1.0.0
     */
    public static function formatReference(
        int $booknumber,
        int $chapterBegin,
        int $verseBegin,
        int $chapterEnd,
        int $verseEnd
    ): string {
        $book = self::getBookName($booknumber);

        if ($book === '' || $chapterBegin === 0) {
            return '';
        }

        if ($verseBegin === 0) {
            return $chapterEnd > $chapterBegin
                ? $book . ' ' . $chapterBegin . '-' . $chapterEnd
                : $book . ' ' . $chapterBegin;
        }

        if (($verseEnd === 0 || $verseEnd === $verseBegin) && ($chapterEnd === 0 || $chapterEnd === $chapterBegin)) {
            return $book . ' ' . $chapterBegin . ':' . $verseBegin;
        }

        if ($chapterEnd === $chapterBegin || $chapterEnd === 0) {
            return $book . ' ' . $chapterBegin . ':' . $verseBegin . '-' . $verseEnd;
        }

        return $book . ' ' . $chapterBegin . ':' . $verseBegin . '-' . $chapterEnd . ':' . $verseEnd;
    }

    /**
     * Resolve a book name or abbreviation to its booknumber.
     *
     * Accepts English names and abbreviations, the active language's book names,
     * and that language's earlier names in LEGACY_BOOK_NAMES.
     *
     * @param   string  $name  Book name or abbreviation
     *
     * @return  int  Booknumber (101-173), or 0 if not found
     *
     * @since  1.0.0
     */
    public static function getBookNumber(string $name): int
    {
        // mb_strtolower, not strtolower: the latter folds ASCII only, so a
        // Cyrillic or Greek book name would have to arrive in exactly the casing
        // the language file uses to match. getTranslatedBookMap() folds the same
        // way — the two must always agree.
        $lower = mb_strtolower(trim($name), 'UTF-8');

        if (isset(self::ABBREVIATIONS[$lower])) {
            return self::ABBREVIATIONS[$lower];
        }

        $translatedMap = self::getTranslatedBookMap();

        if (isset($translatedMap[$lower])) {
            return $translatedMap[$lower];
        }

        return 0;
    }

    /**
     * Get the translated book name for a booknumber.
     *
     * @param   int  $booknumber  Book number (101-173)
     *
     * @return  string  Translated book name, or empty string if not found
     *
     * @since  1.0.0
     */
    public static function getBookName(int $booknumber): string
    {
        $key = array_search($booknumber, self::BOOK_KEYS, true);

        if ($key === false) {
            return '';
        }

        self::loadLanguage();

        return Text::_($key);
    }

    /**
     * Load this library's own language file.
     *
     * The book keys used to resolve only because com_proclaim's admin language
     * file happened to be loaded — by its site dispatcher, its system plugin or
     * its service provider, none of which this library can see or rely on. On a
     * site running ScriptureLinks or Living Word without Proclaim there was
     * nothing to load them at all, and every book came out as a raw key (#39).
     *
     * Joomla's Language::load() is itself idempotent and tracks what it has
     * already read, but it is called on a path that runs once per book in
     * getAllBooks(), so the flag saves 73 no-op calls rather than 73 file reads.
     *
     * @return  void
     *
     * @since   1.1.10
     */
    private static function loadLanguage(): void
    {
        $tag = self::activeLanguageTag();

        if (isset(self::$languageLoadAttempted[$tag])) {
            return;
        }

        self::$languageLoadAttempted[$tag] = true;

        try {
            Factory::getApplication()->getLanguage()
                ->load('lib_cwmscripture', JPATH_LIBRARIES . '/cwmscripture');
        } catch (\Throwable) {
            // No application (CLI), or the file is missing: Text::_() then
            // returns the key, which is exactly what happened before.
        }
    }

    /**
     * The language tag the caches are keyed by.
     *
     * Returns `*` when there is no application to ask (CLI), which is also the
     * bucket the untranslated fallback lands in — one bucket for "no language",
     * rather than a cache that never hits.
     *
     * @return  string  Language tag, e.g. `en-GB`
     *
     * @since   1.1.12
     */
    private static function activeLanguageTag(): string
    {
        try {
            return Factory::getApplication()->getLanguage()->getTag() ?: '*';
        } catch (\Throwable) {
            return '*';
        }
    }

    /**
     * Get all Bible books with their booknumber and translated names.
     *
     * @return  array  Array of ['booknumber' => int, 'name' => string, 'key' => string]
     *
     * @since  1.0.0
     */
    public static function getAllBooks(): array
    {
        self::loadLanguage();

        $books = [];

        foreach (self::BOOK_KEYS as $key => $booknumber) {
            $books[] = [
                'booknumber' => $booknumber,
                'name'       => Text::_($key),
                'key'        => $key,
            ];
        }

        return $books;
    }

    /**
     * Get the ABBREVIATIONS constant for external use (e.g. regex building).
     *
     * @return  array<string, int>
     *
     * @since  1.0.0
     */
    public static function getAbbreviations(): array
    {
        return self::ABBREVIATIONS;
    }

    /**
     * The active language's book names, each with its book number.
     *
     * Each name is lower-cased, as getBookNumber() compares it, and the
     * language's earlier names are included. English names and abbreviations
     * come from getAbbreviations(). Auto-detection needs both to find a
     * reference written the way the site names the book.
     *
     * @return  array<string, int>  Lower-cased name => book number
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function getTranslatedBookNames(): array
    {
        return self::getTranslatedBookMap();
    }

    /**
     * Build the translated book name to booknumber lookup map.
     *
     * Cached per language tag: the same request can render two languages, and a
     * map built under the first would resolve the second one's names to nothing.
     * The map includes the language's earlier names; a current name wins a clash.
     *
     * @return  array<string, int>
     *
     * @since  1.0.0
     */
    private static function getTranslatedBookMap(): array
    {
        $tag = self::activeLanguageTag();

        if (isset(self::$translatedBookCache[$tag])) {
            return self::$translatedBookCache[$tag];
        }

        self::loadLanguage();

        $map = [];

        // Earlier names go in first, so the current names below overwrite them.
        foreach (self::LEGACY_BOOK_NAMES[$tag] ?? [] as $key => $name) {
            $map[mb_strtolower($name, 'UTF-8')] = self::BOOK_KEYS[$key];
        }

        foreach (self::BOOK_KEYS as $key => $booknumber) {
            // Folded with mb_strtolower to match getBookNumber(); plain
            // strtolower would leave non-Latin names in whatever case the
            // language file used and only match that exact casing.
            $map[mb_strtolower(Text::_($key), 'UTF-8')] = $booknumber;
        }

        self::$translatedBookCache[$tag] = $map;

        return $map;
    }
}
