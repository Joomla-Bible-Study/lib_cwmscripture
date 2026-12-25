<?php

/**
 * The shared passage lookup: copies of the same text in order, then the local
 * fallbacks.
 *
 * Proclaim's page and its lookup reply each carried their own copy of this
 * chain, and ScriptureLinks a shorter one. These tests hold the one in the
 * library to the order they all used, with the copies of a text tried first.
 *
 * @package    CWM.Library.Scripture.Tests
 * @copyright  (C) 2026 CWM Team All rights reserved
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace CWM\Library\Scripture\Tests\Bible;

use CWM\Library\Scripture\Bible\BiblePassageResult;
use CWM\Library\Scripture\Bible\BibleProviderFactory;
use CWM\Library\Scripture\Bible\BibleProviderInterface;
use PHPUnit\Framework\TestCase;

/**
 * Tests for BibleProviderFactory::lookupThrough() with fake providers.
 *
 * @since  __DEPLOY_VERSION__
 */
class PassageLookupTest extends TestCase
{
    /**
     * A provider that has text only for the given versions.
     *
     * @param   string                 $name   Provider name
     * @param   array<string, string>  $texts  Version => text
     *
     * @return  BibleProviderInterface
     *
     * @since   __DEPLOY_VERSION__
     */
    private static function provider(string $name, array $texts): BibleProviderInterface
    {
        return new class ($name, $texts) implements BibleProviderInterface {
            /**
             * Hold the provider's name and texts.
             *
             * @param   string                 $name   Provider name
             * @param   array<string, string>  $texts  Version => text
             *
             * @since   __DEPLOY_VERSION__
             */
            public function __construct(private string $name, private array $texts)
            {
            }

            /**
             * The text for the version, or none.
             *
             * @param   string  $reference    Reference
             * @param   string  $translation  Version
             *
             * @return  BiblePassageResult
             *
             * @since   __DEPLOY_VERSION__
             */
            public function getPassage(string $reference, string $translation): BiblePassageResult
            {
                return new BiblePassageResult($this->texts[$translation] ?? '', $reference, $translation);
            }

            /**
             * No translations to list.
             *
             * @return  array
             *
             * @since   __DEPLOY_VERSION__
             */
            public function getAvailableTranslations(): array
            {
                return [];
            }

            /**
             * It returns text.
             *
             * @return  bool
             *
             * @since   __DEPLOY_VERSION__
             */
            public function returnsText(): bool
            {
                return true;
            }

            /**
             * Offline only when local.
             *
             * @return  bool
             *
             * @since   __DEPLOY_VERSION__
             */
            public function isOfflineCapable(): bool
            {
                return $this->name === 'local';
            }

            /**
             * The provider's name.
             *
             * @return  string
             *
             * @since   __DEPLOY_VERSION__
             */
            public function getName(): string
            {
                return $this->name;
            }
        };
    }

    /**
     * A saved API.Bible abbreviation is answered by the local copy of the
     * same text, and isn't reported as a fallback.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function testAliasIsServedByTheLocalCopy(): void
    {
        $local = self::provider('local', ['kjv' => 'For God so loved the world']);
        $api   = self::provider('api_bible', ['engkjv' => 'For God so loved the world']);

        $lookup = BibleProviderFactory::lookupThrough(
            'John 3:16',
            'engkjv',
            null,
            ['kjv', 'engkjv'],
            ['kjv'],
            static fn (string $v) => $v === 'kjv' ? $local : $api,
            static fn () => $local
        );

        $this->assertTrue($lookup->hasText());
        $this->assertSame('kjv', $lookup->version);
        $this->assertSame('engkjv', $lookup->requested);
        $this->assertSame('local', $lookup->provider);
        $this->assertFalse($lookup->fallback);
    }

    /**
     * A passage the preferred copy lacks comes from the next copy: the local
     * KJV has no Apocrypha, API.Bible's does.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function testNextCopyServesWhatThePreferredOneLacks(): void
    {
        $local = self::provider('local', []);
        $api   = self::provider('api_bible', ['engkjv' => 'Tobit 1:1']);

        $lookup = BibleProviderFactory::lookupThrough(
            'Tobit 1:1',
            'engkjv',
            null,
            ['kjv', 'engkjv'],
            ['kjv'],
            static fn (string $v) => $v === 'kjv' ? $local : $api,
            static fn () => $local
        );

        $this->assertSame('engkjv', $lookup->version);
        $this->assertSame('api_bible', $lookup->provider);
        $this->assertFalse($lookup->fallback);
    }

    /**
     * When no copy of the text has the passage, the default version is tried
     * locally and the answer is marked as a fallback.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function testDefaultVersionIsAFallback(): void
    {
        $local  = self::provider('local', ['web' => 'In the beginning']);
        $online = self::provider('getbible', []);

        $lookup = BibleProviderFactory::lookupThrough(
            'Genesis 1:1',
            'nlt',
            null,
            ['nlt'],
            ['web', 'kjv'],
            static fn () => $online,
            static fn () => $local
        );

        $this->assertSame('web', $lookup->version);
        $this->assertTrue($lookup->fallback);
    }

    /**
     * Without fallbacks, a passage nothing serves comes back without text,
     * for the requested version.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function testNoTextWithoutFallbacks(): void
    {
        $local  = self::provider('local', ['kjv' => 'text']);
        $online = self::provider('getbible', []);

        $lookup = BibleProviderFactory::lookupThrough(
            'John 3:16',
            'nlt',
            null,
            ['nlt'],
            [],
            static fn () => $online,
            static fn () => $local
        );

        $this->assertFalse($lookup->hasText());
        $this->assertSame('nlt', $lookup->version);
        $this->assertSame('getbible', $lookup->provider);
    }

    /**
     * A provider that throws doesn't stop the next copy being tried.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function testThrowingProviderIsSkipped(): void
    {
        $local = self::provider('local', []);
        $api   = self::provider('api_bible', ['engkjv' => 'text']);

        $lookup = BibleProviderFactory::lookupThrough(
            'John 3:16',
            'kjv',
            null,
            ['kjv', 'engkjv'],
            [],
            static function (string $v) use ($api) {
                if ($v === 'kjv') {
                    throw new \RuntimeException('down');
                }

                return $api;
            },
            static fn () => $local
        );

        $this->assertSame('engkjv', $lookup->version);
    }
}
