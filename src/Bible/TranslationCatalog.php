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
use Joomla\CMS\Factory;
use Joomla\CMS\Log\Log;
use Joomla\Database\DatabaseInterface;
use Joomla\Registry\Registry;

/**
 * Which translations a site offers, and which copy serves each one.
 *
 * Some translations are carried by more than one source, under different
 * abbreviations: GetBible's "kjv" and API.Bible's "engkjv" are the same King
 * James text. A site offers each translation once. When several copies can
 * serve it, a copy downloaded to the site comes first, then GetBible, then
 * API.Bible, then Bible Brain.
 *
 * Lists of translations and passage lookups both go through this class, so the
 * rule is applied the same way everywhere.
 *
 * @since  1.1.35
 */
final class TranslationCatalog
{
    /**
     * Abbreviations that name the same text, one group per translation.
     *
     * Pairs are added only after comparing verses from both sources. Names are
     * not enough: API.Bible's "asvbt" adds the Byzantine text and the
     * Apocrypha to the ASV, and "db1885" is a later Diodati revision than
     * GetBible's "giovanni". API.Bible's copies include the Psalm titles
     * ("A Psalm of David") that GetBible's leave out; the verses match.
     *
     * @var  array<int, list<string>>
     * @since  1.1.35
     */
    public const array EQUIVALENTS = [
        // King James Version; API.Bible de4e12af7f28f599-01, which adds the Apocrypha.
        ['kjv', 'engkjv'],
        // World English Bible, American edition; API.Bible 32664dc3288a28df-03,
        // which API.Bible no longer serves. Its catalog row stays hidden behind GetBible's.
        ['web', 'engwebus'],
        // Douay-Rheims 1899 American edition; API.Bible 179568874c45066f-01.
        ['douayrheims', 'engdra'],
        // Reina Valera 1909; API.Bible 592420522e16049f-01.
        ['valera', 'rvr09'],
    ];

    /**
     * Preference of each source when several copies can serve a translation.
     * A copy downloaded to the site ranks above all of them.
     *
     * @var  array<string, int>
     * @since  1.1.35
     */
    private const array SOURCE_RANK = [
        'getbible'   => 1,
        'api_bible'  => 2,
        'biblebrain' => 3,
    ];

    /**
     * The catalog rows, loaded once per request.
     *
     * @var  list<object>|null
     * @since  1.1.35
     */
    private static ?array $rows = null;

    /**
     * The online sources that can serve passages with these settings.
     *
     * GDPR mode turns them all off. API.Bible and Bible Brain also need a key.
     *
     * @param   Registry  $params  Scripture settings (provider_*, gdpr_mode, *_api_key)
     *
     * @return  list<string>  Source names, as stored in the catalog's source column
     *
     * @since  1.1.35
     */
    public static function servableSources(Registry $params): array
    {
        if ((int) $params->get('gdpr_mode', 0) === 1) {
            return [];
        }

        $sources = [];

        if ((int) $params->get('provider_getbible', 1) === 1) {
            $sources[] = 'getbible';
        }

        if ((int) $params->get('provider_api_bible', 0) === 1 && (string) $params->get('api_bible_api_key', '') !== '') {
            $sources[] = 'api_bible';
        }

        if ((int) $params->get('provider_biblebrain', 0) === 1 && (string) $params->get('biblebrain_api_key', '') !== '') {
            $sources[] = 'biblebrain';
        }

        return $sources;
    }

    /**
     * How strongly a catalog row is preferred: 0 for a copy downloaded to the
     * site, then by source. Null when nothing can serve it, including an online
     * API.Bible row the site's key was refused.
     *
     * @param   object        $row      A catalog row with installed and source
     * @param   list<string>  $sources  The servable online sources
     *
     * @return  int|null
     *
     * @since  1.1.35
     */
    public static function rank(object $row, array $sources): ?int
    {
        if ((int) ($row->installed ?? 0) === 1) {
            return 0;
        }

        // An online API.Bible copy the site's key can't fetch serves nothing.
        if (ApiBibleAvailability::isUnavailable($row)) {
            return null;
        }

        $source = (string) ($row->source ?? '');

        if (\in_array($source, $sources, true)) {
            return self::SOURCE_RANK[$source] ?? \count(self::SOURCE_RANK) + 1;
        }

        return null;
    }

    /**
     * The abbreviations that name the same text as this one, itself included.
     *
     * @param   string  $abbreviation  A translation abbreviation
     *
     * @return  list<string>  The group, lower case, or just the abbreviation
     *
     * @since  1.1.35
     */
    public static function equivalentsOf(string $abbreviation): array
    {
        $abbreviation = strtolower($abbreviation);

        foreach (self::EQUIVALENTS as $group) {
            if (\in_array($abbreviation, $group, true)) {
                return $group;
            }
        }

        return [$abbreviation];
    }

    /**
     * Drop the rows a site should not offer.
     *
     * A row is dropped when another copy of the same text is in the list and
     * is preferred. With $servableOnly, rows nothing can serve are dropped
     * too; without it they stay, and never push another copy out.
     *
     * @param   list<object>  $rows          Catalog rows with abbreviation, installed and source
     * @param   list<string>  $sources       The servable online sources
     * @param   bool          $servableOnly  Whether to drop rows nothing can serve
     *
     * @return  list<object>  The rows kept, in their original order
     *
     * @since  1.1.35
     */
    public static function filter(array $rows, array $sources, bool $servableOnly = true): array
    {
        $best = [];

        foreach ($rows as $row) {
            $rank = self::rank($row, $sources);

            if ($rank === null) {
                continue;
            }

            $abbreviation = strtolower((string) $row->abbreviation);
            $group        = self::groupKey($abbreviation);
            $key          = [$rank, self::positionInGroup($abbreviation)];

            if (!isset($best[$group]) || $key < $best[$group]) {
                $best[$group] = $key;
            }
        }

        $kept = [];

        foreach ($rows as $row) {
            $abbreviation = strtolower((string) $row->abbreviation);
            $rank         = self::rank($row, $sources);

            if ($rank === null) {
                if (!$servableOnly) {
                    $kept[] = $row;
                }

                continue;
            }

            if ($best[self::groupKey($abbreviation)] === [$rank, self::positionInGroup($abbreviation)]) {
                $kept[] = $row;
            }
        }

        return $kept;
    }

    /**
     * The abbreviations to ask for, in order, to serve a requested version.
     *
     * The servable copies of the same text come first, preferred first. The
     * requested abbreviation always ends the list if it isn't already in it, so
     * a version missing from the catalog is still tried as before. A lookup
     * for a visitor passes $appendRequested false for a version the site doesn't
     * list, so it never becomes a request of its own.
     *
     * @param   string        $version          The requested abbreviation
     * @param   list<object>  $rows             Catalog rows with abbreviation, installed and source
     * @param   list<string>  $sources          The servable online sources
     * @param   bool          $appendRequested  Whether the requested abbreviation ends the list when no copy of it is servable
     *
     * @return  list<string>
     *
     * @since  1.1.35
     */
    public static function candidates(string $version, array $rows, array $sources, bool $appendRequested = true): array
    {
        $group  = self::equivalentsOf($version);
        $ranked = [];

        foreach ($rows as $row) {
            $abbreviation = strtolower((string) $row->abbreviation);

            if (!\in_array($abbreviation, $group, true)) {
                continue;
            }

            $rank = self::rank($row, $sources);

            if ($rank !== null) {
                $ranked[$abbreviation] = [$rank, self::positionInGroup($abbreviation)];
            }
        }

        asort($ranked);

        $candidates = array_map('strval', array_keys($ranked));

        if ($appendRequested && !\in_array(strtolower($version), $candidates, true)) {
            $candidates[] = $version;
        }

        return $candidates;
    }

    /**
     * Whether the catalog has a row for exactly this abbreviation.
     *
     * @param   string        $version  The abbreviation
     * @param   list<object>  $rows     Catalog rows with abbreviation
     *
     * @return  bool
     *
     * @since   1.1.39
     */
    public static function hasRow(string $version, array $rows): bool
    {
        $version = strtolower($version);

        foreach ($rows as $row) {
            if (strtolower((string) $row->abbreviation) === $version) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether the site offers a version: it is the site's default, or the
     * catalog lists it, or lists another copy of the same text.
     *
     * The rule the CWM Scripture content plugin applies to its public endpoint,
     * for lookups that can be started by a visitor.
     *
     * @param   string        $version  The requested abbreviation
     * @param   string        $default  The site's default version
     * @param   list<object>  $rows     Catalog rows with abbreviation; none when the catalog can't be read
     *
     * @return  bool
     *
     * @since   1.1.39
     */
    public static function offers(string $version, string $default, array $rows): bool
    {
        if (strtolower($version) === strtolower($default)) {
            return true;
        }

        foreach (self::equivalentsOf($version) as $abbreviation) {
            if (self::hasRow($abbreviation, $rows)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The abbreviation a site offers for a requested version: the preferred
     * servable copy of the same text, or the version itself.
     *
     * A version switcher uses it to select the entry a saved reference maps
     * to, when the saved abbreviation is no longer listed.
     *
     * @param   string    $version  The requested abbreviation
     * @param   Registry  $params   Scripture settings
     *
     * @return  string
     *
     * @since  1.1.35
     */
    public static function preferred(string $version, Registry $params): string
    {
        return self::candidates($version, self::rows(), self::servableSources($params))[0];
    }

    /**
     * The translations a site offers, one per text.
     *
     * @param   Registry  $params        Scripture settings
     * @param   bool      $servableOnly  Whether to drop rows nothing can serve
     *
     * @return  list<object>  Rows with abbreviation, name, language, installed and source, by language then name
     *
     * @since  1.1.35
     */
    public static function offered(Registry $params, bool $servableOnly = true): array
    {
        return self::filter(self::rows(), self::servableSources($params), $servableOnly);
    }

    /**
     * Every catalog row, loaded once per request.
     *
     * @return  list<object>  Rows with every catalog column, by language then name
     *
     * @since  1.1.35
     */
    public static function rows(): array
    {
        if (self::$rows !== null) {
            return self::$rows;
        }

        try {
            $db    = Factory::getContainer()->get(DatabaseInterface::class);
            // Every column: unavailable_at is read when the table has it, and
            // a site that hasn't added it yet still gets its catalog.
            $query = $db->createQuery()
                ->select('*')
                ->from($db->quoteName('#__bsms_bible_translations'))
                ->order($db->quoteName('language') . ' ASC, ' . $db->quoteName('name') . ' ASC');

            self::$rows = $db->setQuery($query)->loadObjectList() ?: [];
        } catch (\Throwable $e) {
            // The catalog may not exist yet during install.
            Log::add('Could not read the translation catalog: ' . SafeText::exception($e), Log::WARNING, 'cwmscripture.bible');

            return [];
        }

        return self::$rows;
    }

    /**
     * Forget the loaded rows, after the catalog changes or between tests.
     *
     * @return  void
     *
     * @since  1.1.35
     */
    public static function reset(): void
    {
        self::$rows = null;
    }

    /**
     * A key shared by every abbreviation for the same text.
     *
     * @param   string  $abbreviation  Lower-case abbreviation
     *
     * @return  string
     *
     * @since  1.1.35
     */
    private static function groupKey(string $abbreviation): string
    {
        return self::equivalentsOf($abbreviation)[0];
    }

    /**
     * Where an abbreviation sits in its group, which breaks ties between
     * copies of the same rank.
     *
     * @param   string  $abbreviation  Lower-case abbreviation
     *
     * @return  int
     *
     * @since  1.1.35
     */
    private static function positionInGroup(string $abbreviation): int
    {
        return (int) array_search($abbreviation, self::equivalentsOf($abbreviation), true);
    }
}
