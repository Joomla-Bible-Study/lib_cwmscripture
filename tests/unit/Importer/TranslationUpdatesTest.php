<?php

/**
 * Which downloaded translations GetBible has changed.
 *
 * @package    CWM.Library.Scripture.Tests
 * @copyright  (C) 2026 CWM Team All rights reserved
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace CWM\Library\Scripture\Tests\Importer;

use CWM\Library\Scripture\Importer\BibleImporter;
use CWM\Library\Scripture\Importer\TranslationUpdates;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

/**
 * A copy's status comes from its stored checksum and GetBible's latest one.
 *
 * @since  1.1.36
 */
final class TranslationUpdatesTest extends TestCase
{
    /**
     * A downloaded GetBible row.
     *
     * @param   ?string  $sha     Checksum of the downloaded text
     * @param   ?string  $latest  Checksum GetBible last published
     *
     * @return  object
     *
     * @since   1.1.36
     */
    private static function row(?string $sha, ?string $latest): object
    {
        return (object) ['abbreviation' => 'kjv', 'installed' => 1, 'source' => 'getbible', 'sha' => $sha, 'latest_sha' => $latest];
    }

    /**
     * Matching checksums are current, different ones outdated.
     *
     * @return  void
     *
     * @since   1.1.36
     */
    #[TestDox('a copy is current when the checksums match and outdated when they differ')]
    public function testCurrentAndOutdated(): void
    {
        $a = str_repeat('a', 40);
        $b = str_repeat('b', 40);

        $this->assertSame(TranslationUpdates::CURRENT, TranslationUpdates::status(self::row($a, $a)));
        $this->assertSame(TranslationUpdates::CURRENT, TranslationUpdates::status(self::row(strtoupper($a), $a)), 'Case does not matter');
        $this->assertSame(TranslationUpdates::OUTDATED, TranslationUpdates::status(self::row($a, $b)));
    }

    /**
     * A copy without a stored checksum has an unknown version; one never
     * compared has no status yet.
     *
     * @return  void
     *
     * @since   1.1.36
     */
    #[TestDox('a copy without a checksum is unknown, and one never compared has no status')]
    public function testUnknownAndUncompared(): void
    {
        $this->assertSame(TranslationUpdates::UNKNOWN, TranslationUpdates::status(self::row(null, str_repeat('a', 40))));
        $this->assertSame(TranslationUpdates::UNKNOWN, TranslationUpdates::status(self::row('not-a-sha', null)));
        $this->assertSame('', TranslationUpdates::status(self::row(str_repeat('a', 40), null)));
    }

    /**
     * Only installed GetBible copies have a status.
     *
     * @return  void
     *
     * @since   1.1.36
     */
    #[TestDox('only installed GetBible copies have a status')]
    public function testOnlyDownloadedGetBibleCopies(): void
    {
        $this->assertSame('', TranslationUpdates::status((object) ['installed' => 0, 'source' => 'getbible', 'sha' => null]));
        $this->assertSame('', TranslationUpdates::status((object) ['installed' => 1, 'source' => 'api_bible', 'sha' => null]));
    }

    /**
     * Checksums are kept only in GetBible's form.
     *
     * @return  void
     *
     * @since   1.1.36
     */
    #[TestDox('checksums are kept only as 40 to 64 hex digits')]
    public function testNormaliseSha(): void
    {
        $this->assertSame('91287fccb61d23727204d11d72d2543241ff4862', BibleImporter::normaliseSha(" 91287FCCB61D23727204D11D72D2543241FF4862\n"));
        $this->assertNull(BibleImporter::normaliseSha('<html>Not Found</html>'));
        $this->assertNull(BibleImporter::normaliseSha(''));
        $this->assertNull(BibleImporter::normaliseSha(null));
        $this->assertNull(BibleImporter::normaliseSha(12345));
    }

    /**
     * The update check reads none of the provider settings: GDPR mode and the
     * GetBible switch govern live lookups, not keeping downloaded copies current.
     *
     * @return  void
     *
     * @since   1.1.38
     */
    #[TestDox('the update check ignores GDPR mode and the GetBible switch')]
    public function testCheckIgnoresProviderSettings(): void
    {
        $method = new \ReflectionMethod(TranslationUpdates::class, 'check');
        $lines  = file((string) $method->getFileName());
        $body   = implode('', \array_slice($lines, $method->getStartLine(), $method->getEndLine() - $method->getStartLine()));

        $this->assertStringNotContainsString('gdpr_mode', $body);
        $this->assertStringNotContainsString('provider_getbible', $body);
        $this->assertStringContainsString('hasUpdateColumns', $body);
    }
}
