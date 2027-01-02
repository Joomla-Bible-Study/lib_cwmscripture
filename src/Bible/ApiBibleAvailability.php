<?php

/**
 * Part of CWM Scripture Library
 *
 * @package    CWM.Library.Scripture
 * @copyright  (C) 2026 CWM Team All rights reserved
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 * @link       https://www.christianwebministries.org
 */

namespace CWM\Library\Scripture\Bible;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

use CWM\Library\Scripture\Helper\SafeText;
use Joomla\CMS\Log\Log;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

/**
 * Which API.Bible catalog rows the site's key can still fetch.
 *
 * API.Bible drops Bibles, and a key may lose access to one. A row the key can
 * no longer fetch is removed when nothing uses it, or kept and marked with the
 * time it was refused, so the version lists stop offering it.
 *
 * @since  __DEPLOY_VERSION__
 */
final class ApiBibleAvailability
{
    /**
     * The column holding when API.Bible refused the Bible for the site's key.
     *
     * @var    string
     *
     * @since  __DEPLOY_VERSION__
     */
    public const COLUMN = 'unavailable_at';

    /**
     * Whether the translations table has the column, once read.
     *
     * @var    bool|null
     *
     * @since  __DEPLOY_VERSION__
     */
    private static ?bool $hasColumn = null;

    /**
     * Decide what to do with the API.Bible rows the key's list no longer includes.
     *
     * Only online rows from API.Bible are considered; a downloaded copy is
     * never touched. A row that messages use, or that is protected (the default
     * version), is kept and flagged. So is every row when usage couldn't be
     * read. The rest are removed.
     *
     * @param   list<object>   $rows       Catalog rows with id, abbreviation, source and installed
     * @param   list<string>   $listed     Abbreviations the key's list includes
     * @param   ?list<string>  $inUse      Abbreviations messages use, or null when that couldn't be read
     * @param   list<string>   $protected  Abbreviations always kept
     *
     * @return  array{delete: list<int>, flag: list<int>}  Row ids to remove and to flag
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function plan(array $rows, array $listed, ?array $inUse, array $protected): array
    {
        $listed = array_map('strtolower', $listed);
        $keep   = array_map('strtolower', array_merge($inUse ?? [], $protected));
        $plan   = ['delete' => [], 'flag' => []];

        foreach ($rows as $row) {
            $abbreviation = strtolower((string) ($row->abbreviation ?? ''));

            if (
                (string) ($row->source ?? '') !== 'api_bible'
                || (int) ($row->installed ?? 0) === 1
                || $abbreviation === ''
                || \in_array($abbreviation, $listed, true)
            ) {
                continue;
            }

            if ($inUse === null || \in_array($abbreviation, $keep, true)) {
                $plan['flag'][] = (int) $row->id;
            } else {
                $plan['delete'][] = (int) $row->id;
            }
        }

        return $plan;
    }

    /**
     * Whether a catalog row is an online API.Bible row the key can't fetch.
     *
     * @param   object  $row  A catalog row
     *
     * @return  bool
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function isUnavailable(object $row): bool
    {
        return (string) ($row->source ?? '') === 'api_bible'
            && (int) ($row->installed ?? 0) !== 1
            && !empty($row->{self::COLUMN});
    }

    /**
     * How many messages use each translation.
     *
     * Reads Proclaim's message scripture table. A site without it has no uses.
     *
     * @param   DatabaseInterface  $db  Database driver
     *
     * @return  ?array<string, int>  Messages per lower-case abbreviation, or null when it couldn't be read
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function usageCounts(DatabaseInterface $db): ?array
    {
        try {
            $table = $db->replacePrefix('#__bsms_study_scriptures');

            if (!\in_array($table, $db->getTableList(), true)) {
                return [];
            }

            $query = $db->createQuery()
                ->select('LOWER(' . $db->quoteName('bible_version') . ') AS ' . $db->quoteName('abbr'))
                ->select('COUNT(DISTINCT ' . $db->quoteName('study_id') . ') AS ' . $db->quoteName('cnt'))
                ->from($db->quoteName('#__bsms_study_scriptures'))
                ->where($db->quoteName('bible_version') . ' != ' . $db->quote(''))
                ->group('LOWER(' . $db->quoteName('bible_version') . ')');

            $counts = [];

            foreach ($db->setQuery($query)->loadObjectList() as $row) {
                $counts[(string) $row->abbr] = (int) $row->cnt;
            }

            return $counts;
        } catch (\Throwable $e) {
            Log::add('Could not read translation usage: ' . SafeText::exception($e), Log::WARNING, 'cwmscripture.bible');

            return null;
        }
    }

    /**
     * Whether the translations table has the column.
     *
     * It arrives with this library's install script, so a site that hasn't
     * run it yet, or a table another extension created, may lack it.
     *
     * @param   DatabaseInterface  $db  Database driver
     *
     * @return  bool
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function hasColumn(DatabaseInterface $db): bool
    {
        if (self::$hasColumn === null) {
            try {
                self::$hasColumn = isset($db->getTableColumns('#__bsms_bible_translations', false)[self::COLUMN]);
            } catch (\Throwable) {
                return false;
            }
        }

        return self::$hasColumn;
    }

    /**
     * Mark an online API.Bible row as refused for the site's key.
     *
     * @param   DatabaseInterface  $db            Database driver
     * @param   string             $abbreviation  Translation abbreviation
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function markUnavailable(DatabaseInterface $db, string $abbreviation): void
    {
        if (!self::hasColumn($db)) {
            return;
        }

        $now   = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s');
        $query = $db->createQuery()
            ->update($db->quoteName('#__bsms_bible_translations'))
            ->set($db->quoteName(self::COLUMN) . ' = :now')
            ->where($db->quoteName('abbreviation') . ' = :abbr')
            ->where($db->quoteName('source') . ' = ' . $db->quote('api_bible'))
            ->where($db->quoteName('installed') . ' = 0')
            ->bind(':now', $now)
            ->bind(':abbr', $abbreviation);

        $db->setQuery($query)->execute();
        TranslationCatalog::reset();
    }

    /**
     * Apply a plan from plan(): remove rows and flag the rest.
     *
     * @param   DatabaseInterface                          $db    Database driver
     * @param   array{delete: list<int>, flag: list<int>}  $plan  Row ids to remove and to flag
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function apply(DatabaseInterface $db, array $plan): void
    {
        if ($plan['delete'] !== []) {
            $query = $db->createQuery()
                ->delete($db->quoteName('#__bsms_bible_translations'))
                ->whereIn($db->quoteName('id'), $plan['delete'], ParameterType::INTEGER)
                ->where($db->quoteName('source') . ' = ' . $db->quote('api_bible'))
                ->where($db->quoteName('installed') . ' = 0');
            $db->setQuery($query)->execute();
        }

        if ($plan['flag'] !== [] && self::hasColumn($db)) {
            $now   = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s');
            $query = $db->createQuery()
                ->update($db->quoteName('#__bsms_bible_translations'))
                ->set($db->quoteName(self::COLUMN) . ' = :now')
                ->whereIn($db->quoteName('id'), $plan['flag'], ParameterType::INTEGER)
                ->bind(':now', $now);
            $db->setQuery($query)->execute();
        }

        TranslationCatalog::reset();
    }

    /**
     * Forget the column check, between tests.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function reset(): void
    {
        self::$hasColumn = null;
    }
}
