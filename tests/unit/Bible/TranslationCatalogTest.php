<?php

/**
 * One entry per translation, and which copy serves it.
 *
 * GetBible and API.Bible both carry some translations under different
 * abbreviations, so a site with both enabled listed "King James Version" next
 * to "King James (Authorised) Version". These tests hold the catalog to one
 * entry per text, preferring a copy downloaded to the site, then GetBible,
 * then API.Bible.
 *
 * @package    CWM.Library.Scripture.Tests
 * @copyright  (C) 2026 CWM Team All rights reserved
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace CWM\Library\Scripture\Tests\Bible;

use CWM\Library\Scripture\Bible\TranslationCatalog;
use Joomla\Registry\Registry;
use PHPUnit\Framework\TestCase;

/**
 * Tests for TranslationCatalog's pure functions, with synthetic catalog rows.
 *
 * @since  __DEPLOY_VERSION__
 */
class TranslationCatalogTest extends TestCase
{
    /**
     * A catalog row.
     *
     * @param   string  $abbreviation  Abbreviation
     * @param   string  $source        Source column
     * @param   int     $installed     Whether a copy is downloaded to the site
     *
     * @return  object
     *
     * @since   __DEPLOY_VERSION__
     */
    private static function row(string $abbreviation, string $source, int $installed = 0): object
    {
        return (object) ['abbreviation' => $abbreviation, 'source' => $source, 'installed' => $installed, 'name' => $abbreviation, 'language' => 'en'];
    }

    /**
     * The abbreviations in a list of rows.
     *
     * @param   list<object>  $rows  Rows
     *
     * @return  list<string>
     *
     * @since   __DEPLOY_VERSION__
     */
    private static function abbreviations(array $rows): array
    {
        return array_map(static fn ($row) => $row->abbreviation, $rows);
    }

    /**
     * A catalog shaped like a site with both providers' catalogs synced.
     *
     * @return  list<object>
     *
     * @since   __DEPLOY_VERSION__
     */
    private static function catalog(): array
    {
        return [
            self::row('asv', 'getbible', 1),
            self::row('asvbt', 'api_bible'),
            self::row('douayrheims', 'getbible'),
            self::row('engdra', 'api_bible'),
            self::row('engkjv', 'api_bible'),
            self::row('kjv', 'getbible', 1),
            self::row('rvr09', 'api_bible'),
            self::row('valera', 'getbible', 1),
            self::row('nlt', 'api_bible'),
        ];
    }

    /**
     * With both providers on, each text is listed once and different texts
     * with similar names all stay.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function testEachTextIsListedOnce(): void
    {
        $kept = self::abbreviations(TranslationCatalog::filter(self::catalog(), ['getbible', 'api_bible']));

        $this->assertSame(['asv', 'asvbt', 'douayrheims', 'kjv', 'valera', 'nlt'], $kept);
    }

    /**
     * When GetBible is off, an API.Bible copy stays unless the site has its
     * own download of the same text.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function testApiBibleCopyStaysWhenNothingBetterCanServe(): void
    {
        $kept = self::abbreviations(TranslationCatalog::filter(self::catalog(), ['api_bible']));

        // douayrheims isn't downloaded and GetBible is off, so engdra serves it.
        // kjv and valera are downloaded, so their API.Bible copies go.
        $this->assertSame(['asv', 'asvbt', 'engdra', 'kjv', 'valera', 'nlt'], $kept);
    }

    /**
     * Without servable_only, rows nothing can serve stay, and never push a
     * servable copy out.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function testUnservableRowsStayWithoutServableOnly(): void
    {
        $kept = self::abbreviations(TranslationCatalog::filter(self::catalog(), ['api_bible'], false));

        $this->assertContains('douayrheims', $kept);
        $this->assertContains('engdra', $kept);
        $this->assertNotContains('engkjv', $kept);
    }

    /**
     * A downloaded copy outranks every online source, whichever source it
     * came from.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function testDownloadedCopyComesFirst(): void
    {
        $rows = [self::row('kjv', 'getbible'), self::row('engkjv', 'api_bible', 1)];

        $this->assertSame(['engkjv'], self::abbreviations(TranslationCatalog::filter($rows, ['getbible', 'api_bible'])));
        $this->assertSame(['engkjv', 'kjv'], TranslationCatalog::candidates('kjv', $rows, ['getbible', 'api_bible']));
    }

    /**
     * A saved API.Bible abbreviation is served by the site's own copy first,
     * with API.Bible kept as the fallback for passages that copy lacks.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function testSavedAliasIsServedByThePreferredCopy(): void
    {
        $this->assertSame(['kjv', 'engkjv'], TranslationCatalog::candidates('engkjv', self::catalog(), ['getbible', 'api_bible']));
        $this->assertSame(['kjv', 'engkjv'], TranslationCatalog::candidates('ENGKJV', self::catalog(), ['getbible', 'api_bible']));
    }

    /**
     * A copy no source can serve is left out of the candidates, but the
     * requested abbreviation is always tried.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function testRequestedVersionIsAlwaysTried(): void
    {
        $this->assertSame(['kjv', 'engkjv'], TranslationCatalog::candidates('engkjv', self::catalog(), []));
        $this->assertSame(['nlt'], TranslationCatalog::candidates('nlt', self::catalog(), []));
        $this->assertSame(['xyz'], TranslationCatalog::candidates('xyz', self::catalog(), ['getbible']));
    }

    /**
     * GDPR mode turns every online source off, and API.Bible needs a key.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function testServableSourcesFollowTheSettings(): void
    {
        $this->assertSame(['getbible'], TranslationCatalog::servableSources(new Registry()));
        $this->assertSame(['getbible'], TranslationCatalog::servableSources(new Registry(['provider_api_bible' => 1])));
        $this->assertSame(
            ['getbible', 'api_bible'],
            TranslationCatalog::servableSources(new Registry(['provider_api_bible' => 1, 'api_bible_api_key' => 'k']))
        );
        $this->assertSame(
            [],
            TranslationCatalog::servableSources(new Registry(['gdpr_mode' => 1, 'provider_api_bible' => 1, 'api_bible_api_key' => 'k']))
        );
    }

    /**
     * Every abbreviation belongs to at most one group, and every group has
     * more than one member.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function testEquivalenceGroupsAreWellFormed(): void
    {
        $seen = [];

        foreach (TranslationCatalog::EQUIVALENTS as $group) {
            $this->assertGreaterThan(1, \count($group));

            foreach ($group as $abbreviation) {
                $this->assertSame(strtolower($abbreviation), $abbreviation);
                $this->assertArrayNotHasKey($abbreviation, $seen, $abbreviation . ' is in two groups');
                $seen[$abbreviation] = true;
            }
        }
    }
}
