<?php

/**
 * Part of CWM Scripture Library
 *
 * @package    CWM.Library.Scripture
 * @copyright  (C) 2026 CWM Team All rights reserved
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 * @link       https://www.christianwebministries.org
 */

namespace CWM\Library\Scripture\Bible\Provider;

use CWM\Library\Scripture\Bible\AbstractBibleProvider;
use CWM\Library\Scripture\Bible\AudioPassageResult;
use CWM\Library\Scripture\Bible\AudioProviderInterface;
use CWM\Library\Scripture\Bible\BiblePassageResult;
use CWM\Library\Scripture\Book\BookCodes;
use CWM\Library\Scripture\Helper\SafeText;
use CWM\Library\Scripture\Helper\ScriptureHelper;
use CWM\Library\Scripture\Helper\ScriptureReference;
use Joomla\CMS\Log\Log;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Bible Brain (Digital Bible Platform v4) provider.
 *
 * Retrieves scripture text and audio from Faith Comes By Hearing's
 * Bible Brain API. Supports 2,500+ languages with text, audio, and
 * verse-level timing data for synchronized playback.
 *
 * Privacy: All requests are server-side. Visitor IPs are never exposed.
 * License: Free for ministry and religious/charitable purposes.
 *
 * API docs: https://www.faithcomesbyhearing.com/bible-brain/developer-documentation
 *
 * @since  1.2.0
 */
class BibleBrainProvider extends AbstractBibleProvider implements AudioProviderInterface
{
    /**
     * API base URL for Bible Brain v4.
     *
     * @var  string
     * @since  1.2.0
     */
    private const API_BASE = 'https://4.dbt.io/api';

    /**
     * The most chapters one reference may span, at one request each, as in
     * GetBibleProvider.
     *
     * @var  int
     * @since  1.1.30
     */
    private const int MAX_CHAPTERS = 30;

    /**
     * Common translation abbreviation to Bible Brain Bible ID mapping.
     *
     * Bible Brain uses compound IDs like "ENGKJV" (language + version).
     * This maps common abbreviations used by the scripture library.
     *
     * @var  array<string, string>
     * @since  1.2.0
     */
    private const TRANSLATION_MAP = [
        'kjv'  => 'ENGKJV',
        'web'  => 'ENGWEB',
        'asv'  => 'ENGASV',
        'esv'  => 'ENGESV',
        'nkjv' => 'ENGNKJ',
        'nlt'  => 'ENGNLT',
        'niv'  => 'ENGNIV',
        'nasb' => 'ENGNAS',
    ];

    /**
     * The API key for authentication.
     *
     * @var  string
     * @since  1.2.0
     */
    private string $apiKey;

    /**
     * Bible Brain's text is plain text, stored as it came.
     *
     * @return  bool
     *
     * @since   __DEPLOY_VERSION__
     */
    #[\Override]
    protected function cacheHoldsHtml(): bool
    {
        return false;
    }

    /**
     * The API key, so no log line can carry it.
     *
     * @return  list<string>
     *
     * @since   __DEPLOY_VERSION__
     */
    #[\Override]
    protected function logSecrets(): array
    {
        return [$this->apiKey];
    }

    /**
     * The key travels in the query string of every request, so a redirect must
     * not be followed: it would carry the key to whatever host it names.
     *
     * Nothing in this repository says the API accepts the key in a header, so
     * it stays in the query and the logs are redacted instead.
     *
     * @return  array<string, mixed>
     *
     * @since   __DEPLOY_VERSION__
     */
    #[\Override]
    protected function httpOptions(): array
    {
        return ['follow_location' => false];
    }

    /**
     * Constructor.
     *
     * @param   string  $apiKey  Bible Brain API key
     *
     * @since  1.2.0
     */
    public function __construct(string $apiKey = '')
    {
        $this->apiKey = $apiKey;
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function getPassage(string $reference, string $translation): BiblePassageResult
    {
        if (empty($this->apiKey)) {
            Log::add('BibleBrain: No API key configured', Log::WARNING, 'cwmscripture.bible');

            return new BiblePassageResult(
                reference: $reference,
                translation: $translation
            );
        }

        $single = $this->singleChapterPassage($reference, $translation);

        if ($single !== null) {
            return $single;
        }

        // The endpoint serves one chapter per request, so a reference spanning
        // chapters goes through the structured path, which makes one per chapter.
        $ref = ScriptureHelper::parseReference($reference);

        if ($ref !== null && $ref->chapterEnd > $ref->chapterBegin) {
            $result = $this->getPassageFor($ref, $translation);

            // Labelled with the caller's reference, as the string path always was.
            return new BiblePassageResult(
                text: $result->text,
                reference: $reference,
                translation: $result->translation,
                copyright: $result->copyright,
                isHtml: $result->isHtml
            );
        }

        // One row per passage, however the caller spelled it.
        $cacheKey = self::cacheKeyFor($reference);
        $cached   = $this->readCache('biblebrain', $translation, $cacheKey);

        if ($cached) {
            return $this->relabel($this->htmlFromPlain($cached), $reference);
        }

        $parsed = $this->parseReference($reference);

        if ($parsed === null) {
            Log::add(
                'BibleBrain: Failed to parse reference "' . SafeText::forLog($reference) . '"',
                Log::WARNING,
                'cwmscripture.bible'
            );

            return new BiblePassageResult(
                reference: $reference,
                translation: $translation
            );
        }

        // The formatted reference is the cache key; the caller's own spelling stays the label.
        return $this->relabel($this->fetchParsed($parsed, $cacheKey, $translation), $reference);
    }

    /**
     * Fetch a passage from an already-structured reference.
     *
     * parseReference() exists to recover a USFM code from a book name. A
     * ScriptureReference already carries the number the code comes from, so the
     * name never enters it.
     *
     * @param   ScriptureReference  $ref          Parsed reference
     * @param   string              $translation  Translation abbreviation
     *
     * @return  BiblePassageResult
     *
     * @since   1.1.13
     */
    #[\Override]
    public function getPassageFor(ScriptureReference $ref, string $translation): BiblePassageResult
    {
        // The cache key stays the rendered reference, so entries written through
        // either entry point match.
        $reference = ScriptureHelper::formatReference(
            $ref->booknumber,
            $ref->chapterBegin,
            $ref->verseBegin,
            $ref->chapterEnd,
            $ref->verseEnd
        );

        if (empty($this->apiKey)) {
            Log::add('BibleBrain: No API key configured', Log::WARNING, 'cwmscripture.bible');

            return new BiblePassageResult(reference: $reference, translation: $translation);
        }

        $cached = $this->readCache('biblebrain', $translation, $reference);

        if ($cached) {
            return $this->htmlFromPlain($cached);
        }

        $code = BookCodes::forProclaim($ref->booknumber);

        if ($code === '' || $ref->chapterBegin === 0) {
            Log::add(
                'BibleBrain: no book code for book ' . $ref->booknumber,
                Log::WARNING,
                'cwmscripture.bible'
            );

            return new BiblePassageResult(reference: $reference, translation: $translation);
        }

        if ($ref->chapterEnd > $ref->chapterBegin) {
            return $this->fetchChapterRange($ref, $code, $reference, $translation);
        }

        // Within one chapter, a single request, as parseReference() describes it.
        $parsed = [
            'book'        => $code,
            'chapter'     => $ref->chapterBegin,
            'verse_start' => $ref->verseBegin,
            'verse_end'   => $ref->verseEnd,
        ];

        return $this->fetchParsed($parsed, $reference, $translation);
    }

    /**
     * Request a parsed reference and turn the response into a result.
     *
     * Shared by both entry points so there is one fetch: they differ only in how
     * they arrive at the book code.
     *
     * @param   array<string, mixed>  $parsed       Book code, chapter and verse range
     * @param   string                $reference    Human-readable reference, for cache and display
     * @param   string                $translation  Translation abbreviation
     *
     * @return  BiblePassageResult
     *
     * @since   1.1.13
     */
    protected function fetchParsed(array $parsed, string $reference, string $translation): BiblePassageResult
    {
        $response = $this->requestVerses($parsed, $reference, $translation);

        if ($response === null) {
            return new BiblePassageResult(
                reference: $reference,
                translation: $translation
            );
        }

        $text      = $this->assembleVerseText($response['verses']);
        $copyright = $this->extractCopyright($response['data']);

        // Verses whose text is all empty assemble to nothing. That is a failed
        // lookup, and caching it would serve an empty passage until it expires.
        if ($text === '') {
            return new BiblePassageResult(reference: $reference, translation: $translation);
        }

        // The cache keeps the plain text. The result is HTML, because every
        // consumer prints a passage's text as it is.
        $this->writeCache('biblebrain', $translation, $reference, $text, $copyright);

        return new BiblePassageResult(
            text: SafeText::plainToHtml($text),
            reference: $reference,
            translation: $translation,
            copyright: $copyright,
            isHtml: true
        );
    }

    /**
     * Request one chapter, or part of one, and decode the verses. Caches nothing.
     *
     * @param   array<string, mixed>  $parsed       Book code, chapter and verse range
     * @param   string                $reference    Human-readable reference, for log messages
     * @param   string                $translation  Translation abbreviation
     *
     * @return  array{verses: array, data: array}|null  The verse objects and the whole response, or
     *                                                   null when there is no fileset, no response,
     *                                                   invalid JSON or no verses
     *
     * @since   1.1.30
     */
    protected function requestVerses(array $parsed, string $reference, string $translation): ?array
    {
        $bibleId   = $this->resolveBibleId($translation);
        $filesetId = $this->resolveTextFileset($bibleId);

        if (empty($filesetId)) {
            Log::add(
                'BibleBrain: No text fileset for translation "' . SafeText::forLog($translation)
                    . '" (Bible ID: ' . SafeText::forLog($bibleId) . ')',
                Log::WARNING,
                'cwmscripture.bible'
            );

            return null;
        }

        $url = self::API_BASE . '/bibles/filesets/' . urlencode($filesetId)
            . '/' . urlencode($parsed['book']) . '/' . $parsed['chapter']
            . '?v=' . 4 . '&key=' . urlencode($this->apiKey);

        if ($parsed['verse_start'] > 0) {
            $url .= '&verse_start=' . $parsed['verse_start'];

            if ($parsed['verse_end'] > 0) {
                $url .= '&verse_end=' . $parsed['verse_end'];
            }
        }

        $body = $this->httpGet($url, 15);

        if ($body === null) {
            return null;
        }

        try {
            $data = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            Log::add(
                'BibleBrain: Invalid JSON response for "' . SafeText::forLog($reference) . '"',
                Log::ERROR,
                'cwmscripture.bible'
            );

            return null;
        }

        $verses = $data['data'] ?? [];

        return empty($verses) ? null : ['verses' => $verses, 'data' => $data];
    }

    /**
     * Assemble a reference that spans chapters, one request per chapter.
     *
     * Each chapter is requested whole and sliced here, as GetBibleProvider does:
     * a start verse applies to the first chapter only and an end verse to the
     * last, and with no start verse the reference means whole chapters.
     *
     * Stops at the first chapter that fails and returns an empty result, caching
     * nothing, because partial text would misquote the passage.
     *
     * @param   ScriptureReference  $ref          Reference whose chapterEnd is after its chapterBegin
     * @param   string              $code         USFM book code
     * @param   string              $reference    Formatted reference, for cache and display
     * @param   string              $translation  Translation abbreviation
     *
     * @return  BiblePassageResult
     *
     * @since   1.1.30
     */
    private function fetchChapterRange(
        ScriptureReference $ref,
        string $code,
        string $reference,
        string $translation
    ): BiblePassageResult {
        $first = $ref->chapterBegin;
        $count = $ref->chapterEnd - $first + 1;

        if ($count > self::MAX_CHAPTERS) {
            Log::add(
                'BibleBrain: "' . SafeText::forLog($reference) . '" spans more than ' . self::MAX_CHAPTERS . ' chapters; not fetched',
                Log::WARNING,
                'cwmscripture.bible'
            );

            return new BiblePassageResult(reference: $reference, translation: $translation);
        }

        $bounded   = $ref->verseBegin > 0;
        $parts     = [];
        $copyright = '';

        for ($offset = 0; $offset < $count; $offset++) {
            $chapter  = $first + $offset;
            $response = $this->requestVerses(
                ['book' => $code, 'chapter' => $chapter, 'verse_start' => 0, 'verse_end' => 0],
                $reference,
                $translation
            );

            if ($response === null) {
                return new BiblePassageResult(reference: $reference, translation: $translation);
            }

            $from = $bounded && $offset === 0 ? $ref->verseBegin : 1;
            $to   = $bounded && $offset === $count - 1 && $ref->verseEnd > 0 ? $ref->verseEnd : PHP_INT_MAX;

            $verses = array_values(array_filter(
                $response['verses'],
                static function (array $verse) use ($from, $to): bool {
                    $number = (int) ($verse['verse_start'] ?? $verse['verse'] ?? 0);

                    return $number >= $from && $number <= $to;
                }
            ));

            $parts[]   = $this->assembleVerseText($verses);
            $copyright = $copyright !== '' ? $copyright : $this->extractCopyright($response['data']);
        }

        $text = trim(implode(' ', array_filter($parts, static fn (string $part): bool => $part !== '')));

        if ($text === '') {
            return new BiblePassageResult(reference: $reference, translation: $translation);
        }

        $this->writeCache('biblebrain', $translation, $reference, $text, $copyright);

        return new BiblePassageResult(
            text: SafeText::plainToHtml($text),
            reference: $reference,
            translation: $translation,
            copyright: $copyright,
            isHtml: true
        );
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function getAudio(string $book, int $chapter, string $translation): AudioPassageResult
    {
        if (empty($this->apiKey)) {
            Log::add('BibleBrain: No API key configured for audio', Log::WARNING, 'cwmscripture.bible');

            return new AudioPassageResult(
                book: $book,
                chapter: $chapter,
                translation: $translation
            );
        }

        $bibleId   = $this->resolveBibleId($translation);
        $filesetId = $this->resolveAudioFileset($bibleId);

        if (empty($filesetId)) {
            Log::add(
                'BibleBrain: No audio fileset for "' . SafeText::forLog($translation)
                    . '" (Bible ID: ' . SafeText::forLog($bibleId) . ')',
                Log::WARNING,
                'cwmscripture.bible'
            );

            return new AudioPassageResult(
                book: $book,
                chapter: $chapter,
                translation: $translation
            );
        }

        $url = self::API_BASE . '/bibles/filesets/' . urlencode($filesetId)
            . '/' . urlencode($book) . '/' . $chapter
            . '?v=' . 4 . '&key=' . urlencode($this->apiKey);

        $body = $this->httpGet($url, 15);

        if ($body === null) {
            return new AudioPassageResult(
                book: $book,
                chapter: $chapter,
                translation: $translation
            );
        }

        try {
            $data = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            Log::add(
                'BibleBrain: Invalid JSON for audio ' . SafeText::forLog($book) . ' ' . $chapter,
                Log::ERROR,
                'cwmscripture.bible'
            );

            return new AudioPassageResult(
                book: $book,
                chapter: $chapter,
                translation: $translation
            );
        }

        $audioData  = $data['data'] ?? [];
        $audioFiles = [];

        foreach ($audioData as $item) {
            $audioFiles[] = [
                'url'         => $item['path'] ?? '',
                'verse_start' => (int) ($item['verse_start'] ?? 0),
                'verse_end'   => (int) ($item['verse_end'] ?? 0),
                'duration'    => (float) ($item['duration'] ?? 0.0),
            ];
        }

        $verseTiming = $this->fetchVerseTiming($filesetId, $book, $chapter);
        $copyright   = $this->extractCopyright($data);

        return new AudioPassageResult(
            audioFiles: $audioFiles,
            book: $book,
            chapter: $chapter,
            translation: $translation,
            verseTiming: $verseTiming,
            copyright: $copyright
        );
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function supportsVerseTiming(): bool
    {
        return true;
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function getAvailableAudioTranslations(): array
    {
        if (empty($this->apiKey)) {
            return [];
        }

        $url  = self::API_BASE . '/bibles?v=4&media=audio&language_code=ENG&key=' . urlencode($this->apiKey);
        $body = $this->httpGet($url, 20);

        if ($body === null) {
            return [];
        }

        try {
            $data = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return [];
        }

        $translations = [];

        foreach ($data['data'] ?? [] as $bible) {
            $translations[] = [
                'id'       => $bible['abbr'] ?? '',
                'name'     => $bible['name'] ?? '',
                'language' => $bible['language']['name'] ?? 'English',
                'type'     => str_contains($bible['abbr'] ?? '', 'DA') ? 'audio_drama' : 'audio',
            ];
        }

        return $translations;
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function getAvailableTranslations(): array
    {
        if (empty($this->apiKey)) {
            return [];
        }

        $url  = self::API_BASE . '/bibles?v=4&media=text_plain&language_code=ENG&key=' . urlencode($this->apiKey);
        $body = $this->httpGet($url, 20);

        if ($body === null) {
            return [];
        }

        try {
            $data = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return [];
        }

        $translations = [];

        foreach ($data['data'] ?? [] as $bible) {
            $translations[] = [
                'abbreviation' => strtolower($bible['abbr'] ?? ''),
                'name'         => $bible['name'] ?? '',
                'language'     => $bible['language']['name'] ?? 'English',
            ];
        }

        return $translations;
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function returnsText(): bool
    {
        return true;
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function isOfflineCapable(): bool
    {
        return false;
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function getName(): string
    {
        return 'biblebrain';
    }

    /**
     * Get the USFM book codes mapping.
     *
     * @return  array<int, string>
     *
     * @since  1.2.0
     */
    public static function getUsfmCodes(): array
    {
        return BookCodes::codes();
    }

    /**
     * Resolve a common translation abbreviation to a Bible Brain Bible ID.
     *
     * First checks the built-in map, then queries the translations table.
     *
     * @param   string  $abbreviation  Translation abbreviation (e.g. "kjv")
     *
     * @return  string  Bible Brain Bible ID (e.g. "ENGKJV")
     *
     * @since  1.2.0
     */
    private function resolveBibleId(string $abbreviation): string
    {
        $lower = strtolower(trim($abbreviation));

        if (isset(self::TRANSLATION_MAP[$lower])) {
            return self::TRANSLATION_MAP[$lower];
        }

        // Check translations table for a biblebrain provider_id
        try {
            $db    = $this->getDatabase();
            $query = $db->createQuery()
                ->select($db->quoteName('provider_id'))
                ->from($db->quoteName('#__bsms_bible_translations'))
                ->where($db->quoteName('abbreviation') . ' = :abbr')
                ->where($db->quoteName('source') . ' = ' . $db->quote('biblebrain'))
                ->bind(':abbr', $lower);
            $db->setQuery($query);
            $result = $db->loadResult();

            if ($result) {
                return $result;
            }
        } catch (\Throwable $e) {
            // Fall through to uppercase guess
        }

        // Last resort: uppercase the abbreviation as a guess
        return strtoupper($abbreviation);
    }

    /**
     * Resolve the text fileset ID for a Bible Brain Bible ID.
     *
     * Queries the API for available filesets and returns the first
     * plain text fileset found.
     *
     * @param   string  $bibleId  Bible Brain Bible ID (e.g. "ENGKJV")
     *
     * @return  string  Fileset ID or empty string
     *
     * @since  1.2.0
     */
    private function resolveTextFileset(string $bibleId): string
    {
        return $this->resolveFileset($bibleId, 'text_plain');
    }

    /**
     * Resolve the audio fileset ID for a Bible Brain Bible ID.
     *
     * Prefers dramatized audio ('audio_drama') over plain audio ('audio').
     *
     * @param   string  $bibleId  Bible Brain Bible ID (e.g. "ENGKJV")
     *
     * @return  string  Fileset ID or empty string
     *
     * @since  1.2.0
     */
    private function resolveAudioFileset(string $bibleId): string
    {
        // Prefer dramatized audio
        $fileset = $this->resolveFileset($bibleId, 'audio_drama');

        if (!empty($fileset)) {
            return $fileset;
        }

        return $this->resolveFileset($bibleId, 'audio');
    }

    /**
     * Resolve a fileset ID of a given type for a Bible Brain Bible ID.
     *
     * @param   string  $bibleId   Bible Brain Bible ID
     * @param   string  $mediaType Media type: 'text_plain', 'audio', 'audio_drama'
     *
     * @return  string  Fileset ID or empty string
     *
     * @since  1.2.0
     */
    private function resolveFileset(string $bibleId, string $mediaType): string
    {
        // Check cache first
        $cacheKey = 'fileset_' . $bibleId . '_' . $mediaType;
        $cached   = $this->readCache('biblebrain', $cacheKey, 'fileset');

        if ($cached && $cached->hasText()) {
            return $cached->text;
        }

        $url  = self::API_BASE . '/bibles/' . urlencode($bibleId)
            . '?v=4&key=' . urlencode($this->apiKey);
        $body = $this->httpGet($url, 15);

        if ($body === null) {
            return '';
        }

        try {
            $data = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return '';
        }

        $filesets = $data['data']['filesets'] ?? [];

        // The filesets structure can be nested by type
        foreach ($filesets as $bucket => $sets) {
            if (!\is_array($sets)) {
                continue;
            }

            foreach ($sets as $set) {
                if (!\is_array($set)) {
                    continue;
                }

                $type = $set['type'] ?? ($set['codec'] ?? '');
                $id   = $set['id'] ?? '';

                if ($type === $mediaType && !empty($id)) {
                    // Cache the fileset resolution for 7 days
                    $this->writeCache('biblebrain', $cacheKey, 'fileset', $id);

                    return $id;
                }
            }
        }

        return '';
    }

    /**
     * Parse a scripture reference string into components.
     *
     * Handles formats like "John+3:16-18", "Genesis 1", "Psalms 23:1-6".
     *
     * @param   string  $reference  Reference string
     *
     * @return  array{book: string, chapter: int, verse_start: int, verse_end: int}|null
     *
     * @since  1.2.0
     */
    private function parseReference(string $reference): ?array
    {
        $ref = str_replace('+', ' ', trim($reference));

        // Match "Book Chapter:VerseStart-VerseEnd" or "Book Chapter"
        if (!preg_match('/^(.+?)\s+(\d+)(?::(\d+)(?:\s*-\s*(?:(\d+):)?(\d+))?)?$/i', $ref, $m)) {
            return null;
        }

        $bookName   = trim($m[1]);
        $chapter    = (int) $m[2];
        $verseStart = !empty($m[3]) ? (int) $m[3] : 0;
        $verseEnd   = !empty($m[5]) ? (int) $m[5] : 0;

        $usfmCode = self::resolveBookCode($bookName);

        if (empty($usfmCode)) {
            return null;
        }

        return [
            'book'        => $usfmCode,
            'chapter'     => $chapter,
            'verse_start' => $verseStart,
            'verse_end'   => $verseEnd,
        ];
    }

    /**
     * Assemble verse objects into a single text string.
     *
     * @param   array  $verses  Array of verse objects from the API
     *
     * @return  string  Assembled passage text
     *
     * @since  1.2.0
     */
    private function assembleVerseText(array $verses): string
    {
        $parts = [];

        foreach ($verses as $verse) {
            $verseNum  = $verse['verse_start'] ?? $verse['verse'] ?? '';
            $verseText = trim($verse['verse_text'] ?? '');

            if (!empty($verseText)) {
                $parts[] = '[' . $verseNum . '] ' . $verseText;
            }
        }

        return implode(' ', $parts);
    }

    /**
     * Fetch verse-level timing data for synchronized playback.
     *
     * @param   string  $filesetId  Audio fileset ID
     * @param   string  $book       USFM book code
     * @param   int     $chapter    Chapter number
     *
     * @return  array  Per-verse timing data
     *
     * @since  1.2.0
     */
    private function fetchVerseTiming(string $filesetId, string $book, int $chapter): array
    {
        $url = self::API_BASE . '/bibles/filesets/' . urlencode($filesetId)
            . '/' . urlencode($book) . '/' . $chapter . '/timestamps'
            . '?v=4&key=' . urlencode($this->apiKey);

        $body = $this->httpGet($url, 10);

        if ($body === null) {
            return [];
        }

        try {
            $data = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return [];
        }

        $timing = [];

        foreach ($data['data'] ?? [] as $item) {
            $timing[] = [
                'verse'           => (int) ($item['verse_start'] ?? 0),
                'timestamp_start' => (float) ($item['timestamp'] ?? 0.0),
                'timestamp_end'   => (float) ($item['timestamp_end'] ?? 0.0),
            ];
        }

        return $timing;
    }

    /**
     * Extract copyright information from an API response.
     *
     * @param   array  $data  Decoded API response
     *
     * @return  string  Copyright text
     *
     * @since  1.2.0
     */
    private function extractCopyright(array $data): string
    {
        $meta = $data['meta'] ?? [];

        return $meta['copyright'] ?? $meta['attribution'] ?? '';
    }
}
