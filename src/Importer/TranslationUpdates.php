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

use Joomla\CMS\Factory;
use Joomla\CMS\Http\HttpFactory;
use Joomla\Database\DatabaseInterface;
use Joomla\Registry\Registry;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Whether the site's downloaded GetBible translations are the latest text.
 *
 * A download stores GetBible's checksum of the text it fetched. check()
 * compares those with the checksums GetBible publishes, at most once a day,
 * and stores what it found; status(), outdated() and needingUpdate() read
 * only what is stored, so they make no request.
 *
 * @since  __DEPLOY_VERSION__
 */
final class TranslationUpdates
{
    /**
     * A copy whose checksum matches GetBible's.
     *
     * @var    string
     * @since  __DEPLOY_VERSION__
     */
    public const CURRENT = 'current';

    /**
     * A copy whose checksum no longer matches GetBible's.
     *
     * @var    string
     * @since  __DEPLOY_VERSION__
     */
    public const OUTDATED = 'outdated';

    /**
     * A copy with no stored checksum: downloaded before checksums were kept,
     * or imported from a file.
     *
     * @var    string
     * @since  __DEPLOY_VERSION__
     */
    public const UNKNOWN = 'unknown';

    /**
     * check() compared the checksums now.
     *
     * @var    string
     * @since  __DEPLOY_VERSION__
     */
    public const CHECKED = 'checked';

    /**
     * check() found a comparison from the last day and made no request.
     *
     * @var    string
     * @since  __DEPLOY_VERSION__
     */
    public const RECENT = 'recent';

    /**
     * check() made no request: GDPR mode is on, GetBible is off, or the
     * table lacks the tracking columns.
     *
     * @var    string
     * @since  __DEPLOY_VERSION__
     */
    public const SKIPPED = 'skipped';

    /**
     * check() could not read GetBible's checksums; nothing stored changed.
     *
     * @var    string
     * @since  __DEPLOY_VERSION__
     */
    public const FAILED = 'failed';

    /**
     * Every translation's checksum, in one file.
     *
     * @var    string
     * @since  __DEPLOY_VERSION__
     */
    private const CHECKSUM_URL = 'https://api.getbible.net/v2/checksum.json';

    /**
     * Seconds between comparisons.
     *
     * @var    int
     * @since  __DEPLOY_VERSION__
     */
    private const MAX_AGE = 86400;

    /**
     * Seconds to wait for the checksum file.
     *
     * @var    int
     * @since  __DEPLOY_VERSION__
     */
    private const TIMEOUT = 15;

    /**
     * Compare the downloaded copies with GetBible's checksums, at most once a day.
     *
     * @param   Registry  $params  The scripture settings
     * @param   bool      $force   Compare even when the last comparison is recent
     *
     * @return  string  One of CHECKED, RECENT, SKIPPED or FAILED
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function check(Registry $params, bool $force = false): string
    {
        $db = Factory::getContainer()->get(DatabaseInterface::class);

        if (
            (int) $params->get('gdpr_mode', 0) === 1
            || (int) $params->get('provider_getbible', 1) !== 1
            || !BibleImporter::hasUpdateColumns($db)
        ) {
            return self::SKIPPED;
        }

        if (!$force && self::checkedWithin($db, self::MAX_AGE)) {
            return self::RECENT;
        }

        try {
            $response = (new HttpFactory())->getHttp()->get(self::CHECKSUM_URL, ['Accept' => 'application/json'], self::TIMEOUT);

            if ($response->getStatusCode() !== 200) {
                return self::FAILED;
            }

            $checksums = json_decode((string) $response->getBody(), true, 8, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            return self::FAILED;
        }

        if (!\is_array($checksums) || $checksums === []) {
            return self::FAILED;
        }

        self::store($db, $checksums);

        return self::CHECKED;
    }

    /**
     * Store GetBible's checksums against the downloaded GetBible copies.
     *
     * @param   DatabaseInterface      $db         Database driver
     * @param   array<string, mixed>   $checksums  Checksum by abbreviation, as checksum.json gives it
     *
     * @return  int  Rows stored
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function store(DatabaseInterface $db, array $checksums): int
    {
        $now    = Factory::getDate()->toSql();
        $stored = 0;

        foreach (self::downloaded($db) as $row) {
            $latest = BibleImporter::normaliseSha($checksums[$row->abbreviation] ?? null);

            $db->setQuery(
                $db->createQuery()
                    ->update($db->quoteName('#__bsms_bible_translations'))
                    ->set($db->quoteName('latest_sha') . ' = ' . ($latest === null ? 'NULL' : $db->quote($latest)))
                    ->set($db->quoteName('latest_checked_at') . ' = ' . $db->quote($now))
                    ->where($db->quoteName('abbreviation') . ' = ' . $db->quote($row->abbreviation))
            )->execute();

            $stored++;
        }

        return $stored;
    }

    /**
     * A downloaded copy's status, from what is stored.
     *
     * @param   object  $row  A translations row with sha and latest_sha
     *
     * @return  string  OUTDATED, UNKNOWN or CURRENT; empty when the copy isn't
     *                  a downloaded GetBible translation, or hasn't been compared
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function status(object $row): string
    {
        if ((int) ($row->installed ?? 0) !== 1 || ($row->source ?? '') !== 'getbible') {
            return '';
        }

        $sha    = BibleImporter::normaliseSha($row->sha ?? null);
        $latest = BibleImporter::normaliseSha($row->latest_sha ?? null);

        if ($sha === null) {
            return self::UNKNOWN;
        }

        if ($latest === null) {
            return '';
        }

        return $sha === $latest ? self::CURRENT : self::OUTDATED;
    }

    /**
     * The downloaded copies GetBible has since changed, from what is stored.
     *
     * Makes no request, so it suits checks that run on every page load.
     *
     * @return  list<object>  Rows with abbreviation and name
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function outdated(): array
    {
        return self::withStatus([self::OUTDATED]);
    }

    /**
     * The downloaded copies an update should fetch again: outdated ones, and
     * ones whose version isn't known.
     *
     * @return  list<string>  Abbreviations
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function needingUpdate(): array
    {
        return array_map(
            static fn (object $row): string => (string) $row->abbreviation,
            self::withStatus([self::OUTDATED, self::UNKNOWN])
        );
    }

    /**
     * Downloaded GetBible copies with one of the given statuses.
     *
     * @param   list<string>  $statuses  Statuses to keep
     *
     * @return  list<object>  Rows with abbreviation and name
     *
     * @since   __DEPLOY_VERSION__
     */
    private static function withStatus(array $statuses): array
    {
        try {
            $db = Factory::getContainer()->get(DatabaseInterface::class);

            if (!BibleImporter::hasUpdateColumns($db)) {
                return [];
            }

            return array_values(array_filter(
                self::downloaded($db),
                static fn (object $row): bool => \in_array(self::status($row), $statuses, true)
            ));
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * The downloaded GetBible copies, with their checksums.
     *
     * @param   DatabaseInterface  $db  Database driver
     *
     * @return  list<object>
     *
     * @since   __DEPLOY_VERSION__
     */
    private static function downloaded(DatabaseInterface $db): array
    {
        $db->setQuery(
            $db->createQuery()
                ->select($db->quoteName(['abbreviation', 'name', 'source', 'installed', 'sha', 'latest_sha']))
                ->from($db->quoteName('#__bsms_bible_translations'))
                ->where($db->quoteName('installed') . ' = 1')
                ->where($db->quoteName('source') . ' = ' . $db->quote('getbible'))
                ->order($db->quoteName('abbreviation'))
        );

        return $db->loadObjectList() ?: [];
    }

    /**
     * Whether the copies were compared within the given number of seconds.
     *
     * @param   DatabaseInterface  $db       Database driver
     * @param   int                $seconds  The window
     *
     * @return  bool
     *
     * @since   __DEPLOY_VERSION__
     */
    private static function checkedWithin(DatabaseInterface $db, int $seconds): bool
    {
        $db->setQuery(
            $db->createQuery()
                ->select('MAX(' . $db->quoteName('latest_checked_at') . ')')
                ->from($db->quoteName('#__bsms_bible_translations'))
                ->where($db->quoteName('installed') . ' = 1')
                ->where($db->quoteName('source') . ' = ' . $db->quote('getbible'))
        );

        $last = $db->loadResult();

        return $last !== null && $last !== '' && strtotime((string) $last . ' UTC') > time() - $seconds;
    }
}
