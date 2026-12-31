<?php

/**
 * Part of CWM Scripture Library
 *
 * @package    CWM.Library.Scripture
 * @copyright  (C) 2026 CWM Team All rights reserved
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 * @link       https://www.christianwebministries.org
 */

namespace CWM\Library\Scripture\Importer;

use CWM\Library\Scripture\Bible\TranslationCatalog;
use CWM\Library\Scripture\Helper\SafeText;
use Joomla\CMS\Factory;
use Joomla\CMS\Log\Log;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomla\Http\HttpFactory;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Bible data importer.
 *
 * Downloads translation data from the GetBible.net v2 API (book-by-book)
 * and batch-inserts verses into #__bsms_bible_verses.
 *
 * @since  1.0.0
 */
class BibleImporter
{
    /**
     * GetBible.net v2 API base URL.
     *
     * @var  string
     * @since  1.0.0
     */
    private const API_BASE_URL = 'https://api.getbible.net/v2/';

    /**
     * Batch insert size.
     *
     * @var  int
     * @since  1.0.0
     */
    private const BATCH_SIZE = 500;

    /**
     * HTTP request timeout in seconds.
     *
     * @var  int
     * @since  1.0.0
     */
    private const HTTP_TIMEOUT = 120;

    /**
     * Seconds to wait for a checksum, which is small.
     *
     * @var    int
     * @since  1.1.36
     */
    private const CHECK_TIMEOUT = 15;

    /**
     * Whether the translations table has the update-tracking columns, once checked.
     *
     * @var    bool|null
     * @since  1.1.36
     */
    private static ?bool $hasUpdateColumns = null;

    /**
     * Download and import a translation from GetBible.net API.
     *
     * @param   string  $abbreviation  Translation abbreviation (e.g. "kjv", "web")
     * @param   bool    $force         Re-download even if verses already exist locally
     *
     * @return  int  Number of verses imported, or -1 on failure
     *
     * @since  1.0.0
     */
    public static function downloadAndImport(string $abbreviation, bool $force = false): int
    {
        Log::addLogger(
            ['text_file' => 'cwmscripture.bible.php'],
            Log::ALL,
            ['cwmscripture.bible']
        );

        if (!$force) {
            $db     = Factory::getContainer()->get(DatabaseInterface::class);
            $checkQ = $db->createQuery()
                ->select('COUNT(*)')
                ->from($db->quoteName('#__bsms_bible_verses'))
                ->where($db->quoteName('translation') . ' = :abbr')
                ->bind(':abbr', $abbreviation);
            $db->setQuery($checkQ);
            $existing = (int) $db->loadResult();

            if ($existing > 0) {
                self::updateTranslationRecord($abbreviation, $existing, [], 0);
                Log::add(
                    'BibleImporter: skipped download for "' . SafeText::forLog($abbreviation) . '" — ' . $existing . ' verses already present',
                    Log::INFO,
                    'cwmscripture.bible'
                );

                return $existing;
            }
        }

        $factory = new HttpFactory();
        $http    = $factory->getHttp();
        $headers = ['Accept' => 'application/json'];

        // The checksum of the text about to be fetched. It is read again
        // afterwards and kept only if it didn't change during the download.
        $shaBefore = self::fetchSha($http, $abbreviation);

        $booksUrl = self::API_BASE_URL . $abbreviation . '/books.json';

        try {
            $response = $http->get($booksUrl, $headers, self::HTTP_TIMEOUT);

            if ($response->getStatusCode() !== 200) {
                Log::add('BibleImporter: HTTP ' . $response->getStatusCode() . ' fetching book list for "' . SafeText::forLog($abbreviation) . '"', Log::ERROR, 'cwmscripture.bible');

                return -1;
            }

            try {
                $books = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                $books = null;
            }

            if (!\is_array($books) || empty($books)) {
                Log::add('BibleImporter: Invalid or empty book list for "' . SafeText::forLog($abbreviation) . '"', Log::ERROR, 'cwmscripture.bible');

                return -1;
            }
        } catch (\Exception $e) {
            Log::add('BibleImporter: Error fetching book list: ' . SafeText::exception($e), Log::ERROR, 'cwmscripture.bible');

            return -1;
        }

        // Every book is fetched before the stored copy is touched. A book
        // that can't be fetched stops the download and leaves the copy the
        // site already has, so a failed update never leaves a partial Bible.
        $rows      = [];
        $totalSize = 0;
        $metadata  = [];

        foreach ($books as $bookInfo) {
            if (!\is_array($bookInfo) || !isset($bookInfo['nr'])) {
                continue;
            }

            $bookNr   = (int) $bookInfo['nr'];
            $bookData = self::fetchBook($http, $abbreviation, $bookNr);

            if ($bookData === null) {
                Log::add(
                    'BibleImporter: book ' . $bookNr . ' of "' . SafeText::forLog($abbreviation) . '" could not be fetched; the stored copy is unchanged',
                    Log::ERROR,
                    'cwmscripture.bible'
                );

                return -1;
            }

            if (empty($metadata)) {
                $metadata = [
                    'translation' => $bookData['translation'] ?? strtoupper($abbreviation),
                    'lang'        => $bookData['lang'] ?? 'en',
                ];
            }

            foreach ($bookData['chapters'] as $chapterData) {
                if (!\is_array($chapterData) || !isset($chapterData['verses'])) {
                    continue;
                }

                $chapterNumber = (int) ($chapterData['chapter'] ?? 0);

                foreach ($chapterData['verses'] as $verseData) {
                    if (!\is_array($verseData) || !isset($verseData['verse'], $verseData['text'])) {
                        continue;
                    }

                    $totalSize += \strlen($verseData['text']);
                    $rows[]     = [
                        'translation' => $abbreviation,
                        'book'        => $bookNr,
                        'chapter'     => $chapterNumber,
                        'verse'       => (int) $verseData['verse'],
                        'text'        => $verseData['text'],
                    ];
                }
            }
        }

        if ($rows === []) {
            Log::add('BibleImporter: no verses found for "' . SafeText::forLog($abbreviation) . '"; the stored copy is unchanged', Log::ERROR, 'cwmscripture.bible');

            return -1;
        }

        $shaAfter = self::fetchSha($http, $abbreviation);
        $sha      = ($shaBefore !== null && $shaBefore === $shaAfter) ? $shaBefore : null;

        // Replace the copy in one transaction: lookups read the old verses
        // until the new ones are committed, and an error puts the old back.
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $db->transactionStart();

        try {
            self::removeTranslationVerses($abbreviation);

            foreach (array_chunk($rows, self::BATCH_SIZE) as $batch) {
                self::insertBatch($db, $batch);
            }

            self::updateTranslationRecord($abbreviation, \count($rows), $metadata, $totalSize, true, $sha);
            $db->transactionCommit();
        } catch (\Throwable $e) {
            $db->transactionRollback();
            TranslationCatalog::reset();

            Log::add(
                'BibleImporter: storing "' . SafeText::forLog($abbreviation) . '" failed, so the earlier copy was kept: ' . SafeText::exception($e),
                Log::ERROR,
                'cwmscripture.bible'
            );

            return -1;
        }

        return \count($rows);
    }

    /**
     * Fetch one book of a translation from GetBible.
     *
     * @param   \Joomla\Http\Http  $http          HTTP client
     * @param   string             $abbreviation  Translation abbreviation
     * @param   int                $bookNr        Book number
     *
     * @return  array<string, mixed>|null  The book, with its chapters, or null when it can't be fetched
     *
     * @since   1.1.36
     */
    private static function fetchBook($http, string $abbreviation, int $bookNr): ?array
    {
        try {
            $response = $http->get(self::API_BASE_URL . $abbreviation . '/' . $bookNr . '.json', [], self::HTTP_TIMEOUT);

            if ($response->getStatusCode() !== 200) {
                return null;
            }

            $book = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            return null;
        }

        return \is_array($book) && isset($book['chapters']) && \is_array($book['chapters']) ? $book : null;
    }

    /**
     * Fetch the checksum GetBible publishes for a translation.
     *
     * @param   \Joomla\Http\Http  $http          HTTP client
     * @param   string             $abbreviation  Translation abbreviation
     *
     * @return  string|null  The checksum, or null when it can't be read
     *
     * @since   1.1.36
     */
    private static function fetchSha($http, string $abbreviation): ?string
    {
        try {
            $response = $http->get(self::API_BASE_URL . $abbreviation . '.sha', [], self::CHECK_TIMEOUT);

            if ($response->getStatusCode() !== 200) {
                return null;
            }

            return self::normaliseSha((string) $response->getBody());
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * A checksum as GetBible writes it, or null for anything else.
     *
     * @param   mixed  $sha  The value read
     *
     * @return  string|null  The lowercase hex checksum, or null
     *
     * @since   1.1.36
     */
    public static function normaliseSha(mixed $sha): ?string
    {
        if (!\is_string($sha)) {
            return null;
        }

        $sha = strtolower(trim($sha));

        return preg_match('/^[0-9a-f]{40,64}$/', $sha) === 1 ? $sha : null;
    }

    /**
     * Import verses from a JSON string (single book format).
     *
     * @param   string  $json          Raw JSON string (book-level from GetBible v2 API)
     * @param   string  $abbreviation  Translation abbreviation
     *
     * @return  int  Number of verses imported, or -1 on failure
     *
     * @since  1.0.0
     */
    public static function importFromJson(string $json, string $abbreviation): int
    {
        try {
            $data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return -1;
        }

        if (!\is_array($data)) {
            return -1;
        }

        $db         = Factory::getContainer()->get(DatabaseInterface::class);
        $totalCount = 0;
        $totalSize  = 0;
        $batch      = [];

        self::removeTranslationVerses($abbreviation);

        if (isset($data['chapters'])) {
            $bookNr = (int) ($data['nr'] ?? $data['book_nr'] ?? 1);

            foreach ($data['chapters'] as $chapterData) {
                if (!\is_array($chapterData) || !isset($chapterData['verses'])) {
                    continue;
                }

                $chapterNumber = (int) ($chapterData['chapter'] ?? 0);

                foreach ($chapterData['verses'] as $verseData) {
                    if (!\is_array($verseData) || !isset($verseData['verse'], $verseData['text'])) {
                        continue;
                    }

                    $totalSize += \strlen($verseData['text']);
                    $batch[]    = [
                        'translation' => $abbreviation,
                        'book'        => $bookNr,
                        'chapter'     => $chapterNumber,
                        'verse'       => (int) $verseData['verse'],
                        'text'        => $verseData['text'],
                    ];

                    if (\count($batch) >= self::BATCH_SIZE) {
                        self::insertBatch($db, $batch);
                        $totalCount += \count($batch);
                        $batch = [];
                    }
                }
            }
        }

        if (!empty($batch)) {
            self::insertBatch($db, $batch);
            $totalCount += \count($batch);
        }

        $metadata = [
            'translation' => $data['translation'] ?? strtoupper($abbreviation),
            'lang'        => $data['lang'] ?? 'en',
        ];
        // Imported from a file, so which GetBible version it is isn't known.
        self::updateTranslationRecord($abbreviation, $totalCount, $metadata, $totalSize, true, null);

        return $totalCount;
    }

    /**
     * Check whether a translation is a protected core translation.
     *
     * @param   string  $abbreviation  Translation abbreviation
     *
     * @return  bool
     *
     * @since  1.0.0
     */
    public static function isCoreTranslation(string $abbreviation): bool
    {
        return \in_array(strtolower($abbreviation), ['kjv', 'web'], true);
    }

    /**
     * Check if a translation is installed (has verses).
     *
     * @param   string  $abbreviation  Translation abbreviation
     *
     * @return  bool
     *
     * @since  1.0.0
     */
    public static function isInstalled(string $abbreviation): bool
    {
        $db    = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->createQuery()
            ->select($db->quoteName('installed'))
            ->from($db->quoteName('#__bsms_bible_translations'))
            ->where($db->quoteName('abbreviation') . ' = :abbr')
            ->bind(':abbr', $abbreviation);
        $db->setQuery($query);

        return (int) $db->loadResult() === 1;
    }

    /**
     * Remove a translation and its verses (non-core only).
     *
     * @param   string  $abbreviation  Translation abbreviation
     *
     * @return  void
     *
     * @throws  \RuntimeException  If the translation is a core translation
     *
     * @since  1.0.0
     */
    public static function removeTranslation(string $abbreviation): void
    {
        // The catalog's rows change, so lists and lookups re-read them.
        TranslationCatalog::reset();

        if (self::isCoreTranslation($abbreviation)) {
            throw new \RuntimeException(
                \sprintf('Cannot remove core translation %s', strtoupper($abbreviation))
            );
        }

        self::removeTranslationVerses($abbreviation);

        $db    = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->createQuery()
            ->update($db->quoteName('#__bsms_bible_translations'))
            ->set($db->quoteName('installed') . ' = 0')
            ->set($db->quoteName('verse_count') . ' = 0')
            ->set($db->quoteName('data_size') . ' = 0')
            ->where($db->quoteName('abbreviation') . ' = :abbr')
            ->bind(':abbr', $abbreviation);

        if (self::hasUpdateColumns($db)) {
            $query->set($db->quoteName('sha') . ' = NULL');
        }

        $db->setQuery($query);
        $db->execute();
    }

    /**
     * Remove every installed translation except the protected core ones.
     *
     * Backs the "Remove all" button in the translations manager. Core
     * translations are skipped rather than reported as failures — removeTranslation()
     * throws for them by design, and the button is not an attempt to remove them.
     *
     * @return  int  Number of translations removed
     *
     * @since  1.1.21
     */
    public static function removeAllTranslations(): int
    {
        // The catalog's rows change, so lists and lookups re-read them.
        TranslationCatalog::reset();

        $db    = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->createQuery()
            ->select($db->quoteName('abbreviation'))
            ->from($db->quoteName('#__bsms_bible_translations'))
            ->where($db->quoteName('installed') . ' = 1');
        $db->setQuery($query);

        $removed = 0;

        foreach ($db->loadColumn() ?: [] as $abbreviation) {
            if (self::isCoreTranslation($abbreviation)) {
                continue;
            }

            self::removeTranslation($abbreviation);
            $removed++;
        }

        return $removed;
    }

    /**
     * Drop catalog entries for a provider that are not installed locally.
     *
     * Runs when a provider is switched off. Only entries with no local verses
     * go: an installed translation keeps working offline no matter which
     * provider first advertised it, so removing it here would destroy usable
     * data on a settings change.
     *
     * @param   string  $source  Provider source key, e.g. "api_bible"
     *
     * @return  int  Number of catalog entries removed
     *
     * @since  1.1.21
     */
    public static function removeProviderEntries(string $source): int
    {
        // The catalog's rows change, so lists and lookups re-read them.
        TranslationCatalog::reset();

        $db    = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->createQuery()
            ->delete($db->quoteName('#__bsms_bible_translations'))
            ->where($db->quoteName('source') . ' = :source')
            ->where($db->quoteName('installed') . ' = 0')
            ->bind(':source', $source);
        $db->setQuery($query);
        $db->execute();

        return (int) $db->getAffectedRows();
    }

    /**
     * Seed the GetBible translation catalog if depleted.
     *
     * @return  int  Number of rows inserted
     *
     * @since  1.0.0
     */
    public static function seedGetBibleCatalog(): int
    {
        // The catalog's rows change, so lists and lookups re-read them.
        TranslationCatalog::reset();

        $db = Factory::getContainer()->get(DatabaseInterface::class);

        $query = $db->createQuery()
            ->select('COUNT(*)')
            ->from($db->quoteName('#__bsms_bible_translations'))
            ->where($db->quoteName('source') . ' = ' . $db->quote('getbible'));
        $db->setQuery($query);
        $existing = (int) $db->loadResult();

        if ($existing >= \count(self::GETBIBLE_SEED)) {
            return 0;
        }

        $inserted = 0;

        foreach (self::GETBIBLE_SEED as [$abbr, $name, $lang, $bundled, $size]) {
            $query = $db->createQuery()
                ->select('COUNT(*)')
                ->from($db->quoteName('#__bsms_bible_translations'))
                ->where($db->quoteName('abbreviation') . ' = :abbr')
                ->bind(':abbr', $abbr);
            $db->setQuery($query);

            if ((int) $db->loadResult() > 0) {
                continue;
            }

            $query = $db->createQuery()
                ->insert($db->quoteName('#__bsms_bible_translations'))
                ->columns($db->quoteName(['abbreviation', 'name', 'language', 'source', 'installed', 'bundled', 'estimated_size']))
                ->values(':abbr, :name, :lang, ' . $db->quote('getbible') . ', 0, :bundled, :size')
                ->bind(':abbr', $abbr)
                ->bind(':name', $name)
                ->bind(':lang', $lang)
                ->bind(':bundled', $bundled, ParameterType::INTEGER)
                ->bind(':size', $size, ParameterType::INTEGER);
            $db->setQuery($query);
            $db->execute();
            $inserted++;
        }

        return $inserted;
    }

    /**
     * Default GetBible translation catalog entries.
     *
     * @var  array
     * @since  1.0.0
     */
    private const GETBIBLE_SEED = [
        ['kjv',          'King James Version',          'en', 1, 4000000],
        ['akjv',         'American King James Version', 'en', 0, 4000000],
        ['web',          'World English Bible',         'en', 1, 4300000],
        ['asv',          'American Standard Version',   'en', 0, 4100000],
        ['ylt',          "Young's Literal Translation", 'en', 0, 4000000],
        ['basicenglish', 'Bible in Basic English',      'en', 0, 3500000],
        ['douayrheims',  'Douay-Rheims Bible',          'en', 0, 4200000],
        ['wb',           'Webster Bible',               'en', 0, 4000000],
        ['darby',        'Darby Translation',           'en', 0, 4000000],
        ['vulgate',      'Vulgata Clementina',          'la', 0, 3800000],
        ['almeida',      'Almeida Atualizada',          'pt', 0, 4000000],
        ['luther1545',   'Luther (1545)',               'de', 0, 4200000],
        ['ls1910',       'Louis Segond 1910',           'fr', 0, 4100000],
        ['synodal',      'Synodal Translation',         'ru', 0, 4500000],
        ['valera',       'Reina Valera (1909)',         'es', 0, 4100000],
        ['karoli',       'Karoli Bible',                'hu', 0, 4000000],
        ['giovanni',     'Giovanni Diodati Bible',      'it', 0, 4100000],
        ['cornilescu',   'Cornilescu Bible',            'ro', 0, 3900000],
        ['korean',       'Korean Bible',                'ko', 0, 3800000],
        ['cus',          'Chinese Union Simplified',    'zh', 0, 2500000],
    ];

    /**
     * Delete all verses for a translation.
     *
     * @param   string  $abbreviation  Translation abbreviation
     *
     * @return  void
     *
     * @since  1.0.0
     */
    private static function removeTranslationVerses(string $abbreviation): void
    {
        $db    = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->createQuery()
            ->delete($db->quoteName('#__bsms_bible_verses'))
            ->where($db->quoteName('translation') . ' = :abbr')
            ->bind(':abbr', $abbreviation);
        $db->setQuery($query);
        $db->execute();
    }

    /**
     * Batch-insert verse rows.
     *
     * @param   DatabaseInterface  $db     Database driver
     * @param   array              $batch  Array of verse row data
     *
     * @return  void
     *
     * @since  1.0.0
     */
    private static function insertBatch(DatabaseInterface $db, array $batch): void
    {
        // Use INSERT ... ON DUPLICATE KEY UPDATE so existing verses get
        // their text refreshed (e.g. formatting corrections from the API)
        // while new verses are inserted normally.
        $columns = $db->quoteName(['translation', 'book', 'chapter', 'verse', 'text']);
        $rows    = [];

        foreach ($batch as $row) {
            $rows[] = $db->quote($row['translation']) . ', '
                . (int) $row['book'] . ', '
                . (int) $row['chapter'] . ', '
                . (int) $row['verse'] . ', '
                . $db->quote($row['text']);
        }

        $sql = 'INSERT INTO ' . $db->quoteName('#__bsms_bible_verses')
            . ' (' . implode(', ', $columns) . ') VALUES '
            . '(' . implode('), (', $rows) . ')'
            . ' ON DUPLICATE KEY UPDATE ' . $db->quoteName('text') . ' = VALUES(' . $db->quoteName('text') . ')';

        $db->setQuery($sql);
        $db->execute();
    }

    /**
     * Update or create the translation record in #__bsms_bible_translations.
     *
     * @param   string  $abbreviation  Translation abbreviation
     * @param   int     $verseCount    Number of verses imported
     * @param   array   $metadata      Metadata with 'translation' and 'lang' keys
     * @param   int     $dataSize      Total stored text size in bytes
     * @param   bool    $setSha        Whether the verses were replaced, so the stored checksum is set
     * @param   ?string $sha           GetBible's checksum of the verses stored, or null when it isn't known
     *
     * @return  void
     *
     * @since  1.0.0
     */
    private static function updateTranslationRecord(
        string $abbreviation,
        int $verseCount,
        array $metadata,
        int $dataSize = 0,
        bool $setSha = false,
        ?string $sha = null
    ): void {
        // The catalog's rows change, so lists and lookups re-read them.
        TranslationCatalog::reset();

        $db = Factory::getContainer()->get(DatabaseInterface::class);

        $name      = $metadata['translation'] ?? strtoupper($abbreviation);
        $language  = $metadata['lang'] ?? 'en';
        $copyright = $metadata['translation_note'] ?? '';

        $query = $db->createQuery()
            ->select('COUNT(*)')
            ->from($db->quoteName('#__bsms_bible_translations'))
            ->where($db->quoteName('abbreviation') . ' = :abbr')
            ->bind(':abbr', $abbreviation);
        $db->setQuery($query);
        $exists = (int) $db->loadResult() > 0;

        if ($exists) {
            $now   = Factory::getDate()->toSql();
            $query = $db->createQuery()
                ->update($db->quoteName('#__bsms_bible_translations'))
                ->set($db->quoteName('installed') . ' = 1')
                ->set($db->quoteName('verse_count') . ' = :count')
                ->set($db->quoteName('name') . ' = :name')
                ->set($db->quoteName('language') . ' = :lang')
                ->set($db->quoteName('copyright') . ' = :copy')
                ->set($db->quoteName('data_size') . ' = :size')
                ->set($db->quoteName('downloaded_at') . ' = :dlat')
                ->where($db->quoteName('abbreviation') . ' = :abbr')
                ->bind(':count', $verseCount, ParameterType::INTEGER)
                ->bind(':name', $name)
                ->bind(':lang', $language)
                ->bind(':copy', $copyright)
                ->bind(':size', $dataSize, ParameterType::INTEGER)
                ->bind(':dlat', $now)
                ->bind(':abbr', $abbreviation);

            if ($setSha && self::hasUpdateColumns($db)) {
                $query->set($db->quoteName('sha') . ' = ' . ($sha === null ? 'NULL' : $db->quote($sha)));

                // What was just fetched is GetBible's latest, as of now.
                if ($sha !== null) {
                    $query->set($db->quoteName('latest_sha') . ' = ' . $db->quote($sha))
                        ->set($db->quoteName('latest_checked_at') . ' = ' . $db->quote($now));
                }
            }
        } else {
            $now    = Factory::getDate()->toSql();
            $query  = $db->createQuery()
                ->insert($db->quoteName('#__bsms_bible_translations'))
                ->columns($db->quoteName([
                    'abbreviation', 'name', 'language', 'source', 'installed',
                    'verse_count', 'copyright', 'data_size', 'downloaded_at',
                ]))
                ->values(
                    $db->quote($abbreviation) . ', '
                    . $db->quote($name) . ', '
                    . $db->quote($language) . ', '
                    . $db->quote('getbible') . ', '
                    . '1, '
                    . (int) $verseCount . ', '
                    . $db->quote($copyright) . ', '
                    . (int) $dataSize . ', '
                    . $db->quote($now)
                );
        }

        $db->setQuery($query);
        $db->execute();

        // A new row has no checksum column in its insert; set it after.
        if (!$exists && $setSha && $sha !== null && self::hasUpdateColumns($db)) {
            $db->setQuery(
                $db->createQuery()
                    ->update($db->quoteName('#__bsms_bible_translations'))
                    ->set($db->quoteName('sha') . ' = ' . $db->quote($sha))
                    ->set($db->quoteName('latest_sha') . ' = ' . $db->quote($sha))
                    ->set($db->quoteName('latest_checked_at') . ' = ' . $db->quote($now))
                    ->where($db->quoteName('abbreviation') . ' = ' . $db->quote($abbreviation))
            )->execute();
        }
    }

    /**
     * Whether the translations table has the update-tracking columns.
     *
     * They arrive with this library's schema update, so a site that hasn't
     * run it yet, or a table another extension created, may lack them.
     *
     * @param   DatabaseInterface  $db  Database driver
     *
     * @return  bool
     *
     * @since   1.1.36
     */
    public static function hasUpdateColumns(DatabaseInterface $db): bool
    {
        if (self::$hasUpdateColumns === null) {
            try {
                $columns = $db->getTableColumns('#__bsms_bible_translations', false);

                self::$hasUpdateColumns = isset($columns['sha'], $columns['latest_sha'], $columns['latest_checked_at']);
            } catch (\Throwable) {
                return false;
            }
        }

        return self::$hasUpdateColumns;
    }
}
