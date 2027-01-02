<?php

/**
 * @package    CWM.Library.Scripture.Tests
 * @copyright  (C) 2026 CWM Team All rights reserved
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace CWM\Library\Scripture\Tests\Bible;

use CWM\Library\Scripture\Bible\ApiBibleAvailability;
use CWM\Library\Scripture\Bible\TranslationCatalog;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

/**
 * The API.Bible rows a sync removes or flags, and how a flagged row is offered.
 *
 * @since  __DEPLOY_VERSION__
 */
class ApiBibleAvailabilityTest extends TestCase
{
    /**
     * A catalog row.
     *
     * @param   int      $id            Row id
     * @param   string   $abbreviation  Abbreviation
     * @param   string   $source        Source
     * @param   int      $installed     1 when downloaded
     * @param   ?string  $unavailable   When the key was refused, or null
     *
     * @return  object
     *
     * @since   __DEPLOY_VERSION__
     */
    private static function row(int $id, string $abbreviation, string $source = 'api_bible', int $installed = 0, ?string $unavailable = null): object
    {
        return (object) [
            'id'             => $id,
            'abbreviation'   => $abbreviation,
            'source'         => $source,
            'installed'      => $installed,
            'unavailable_at' => $unavailable,
        ];
    }

    /**
     * A row the key no longer lists is removed when nothing uses it, and kept
     * and flagged when messages use it or it is the default version.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('an unlisted row is removed unless messages use it or it is the default version')]
    public function testUnlistedRowsAreRemovedOrFlagged(): void
    {
        $rows = [
            self::row(1, 'engkjv'),
            self::row(2, 'engwebus'),
            self::row(3, 'asvbt'),
            self::row(4, 'engnasb'),
        ];

        $plan = ApiBibleAvailability::plan($rows, ['engkjv'], ['asvbt'], ['engnasb']);

        $this->assertSame([2], $plan['delete']);
        $this->assertSame([3, 4], $plan['flag']);
    }

    /**
     * When usage can't be read, nothing is removed.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('⚠️ when usage can not be read, unlisted rows are flagged, never removed')]
    public function testUnknownUsageOnlyFlags(): void
    {
        $plan = ApiBibleAvailability::plan([self::row(1, 'engkjv'), self::row(2, 'engwebus')], ['engkjv'], null, []);

        $this->assertSame([], $plan['delete']);
        $this->assertSame([2], $plan['flag']);
    }

    /**
     * Downloaded copies and other sources are never touched, and the match
     * ignores case.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('downloaded copies and other sources are left alone, and abbreviations match in any case')]
    public function testOnlyOnlineApiBibleRowsAreConsidered(): void
    {
        $rows = [
            self::row(1, 'engwebus', 'api_bible', 1),
            self::row(2, 'kjv', 'getbible'),
            self::row(3, 'ENGKJV'),
            self::row(4, 'asvbt'),
        ];

        $plan = ApiBibleAvailability::plan($rows, ['engkjv'], ['ASVBT'], []);

        $this->assertSame([], $plan['delete']);
        $this->assertSame([4], $plan['flag']);
    }

    /**
     * Only an online API.Bible row with the time set counts as unavailable.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('only an online API.Bible row with unavailable_at set is unavailable')]
    public function testIsUnavailable(): void
    {
        $this->assertTrue(ApiBibleAvailability::isUnavailable(self::row(1, 'asvbt', 'api_bible', 0, '2027-01-02 00:00:00')));
        $this->assertFalse(ApiBibleAvailability::isUnavailable(self::row(1, 'asvbt')));
        $this->assertFalse(ApiBibleAvailability::isUnavailable(self::row(1, 'asvbt', 'api_bible', 1, '2027-01-02 00:00:00')));
        $this->assertFalse(ApiBibleAvailability::isUnavailable(self::row(1, 'kjv', 'getbible', 0, '2027-01-02 00:00:00')));
        $this->assertFalse(ApiBibleAvailability::isUnavailable((object) ['abbreviation' => 'asvbt', 'source' => 'api_bible', 'installed' => 0]));
    }

    /**
     * The version lists stop offering a flagged row, but the manager's full
     * list still shows it.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('the version lists drop a flagged API.Bible row; the full list keeps it')]
    public function testCatalogDropsFlaggedRows(): void
    {
        $rows = [
            self::row(1, 'engkjv'),
            self::row(2, 'asvbt', 'api_bible', 0, '2027-01-02 00:00:00'),
        ];

        $this->assertNull(TranslationCatalog::rank($rows[1], ['api_bible']));
        $this->assertNotNull(TranslationCatalog::rank($rows[0], ['api_bible']));

        $offered = array_map(static fn ($row) => $row->abbreviation, TranslationCatalog::filter($rows, ['api_bible']));
        $all     = array_map(static fn ($row) => $row->abbreviation, TranslationCatalog::filter($rows, ['api_bible'], false));

        $this->assertSame(['engkjv'], $offered);
        $this->assertSame(['engkjv', 'asvbt'], $all);
    }
}
