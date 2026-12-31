<?php

/**
 * @package    CWM.Library.Scripture.Tests
 * @copyright  (C) 2026 CWM Team All rights reserved
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace CWM\Library\Scripture\Tests\Bible;

use CWM\Library\Scripture\Bible\BiblePassageResult;
use CWM\Library\Scripture\Bible\BibleProviderFactory;
use CWM\Library\Scripture\Bible\Provider\BibleBrainProvider;
use CWM\Library\Scripture\Bible\Provider\GetBibleProvider;
use CWM\Library\Scripture\Bible\TranslationCatalog;
use Joomla\CMS\Log\Log;
use Joomla\Registry\Registry;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

/**
 * A lookup a visitor can start spends only what the site has chosen to offer.
 *
 * The content plugin's passage endpoint is public. A version nobody listed must
 * not reach a provider or add a cache row, and one passage must be one cache
 * row however it is spelled.
 *
 * @since  __DEPLOY_VERSION__
 */
class LookupBudgetTest extends TestCase
{
    /**
     * Start each test with no catalog rows and an empty log.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function setUp(): void
    {
        BibleProviderFactory::reset();
        $this->seedCatalog([]);
        Log::$entries = [];
    }

    /**
     * Forget the rows a test seeded.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function tearDown(): void
    {
        TranslationCatalog::reset();
        BibleProviderFactory::reset();
    }

    /**
     * Put catalog rows where TranslationCatalog::rows() will find them.
     *
     * @param   list<string>  $abbreviations  Versions the catalog lists, all from GetBible
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    private function seedCatalog(array $abbreviations): void
    {
        $rows = array_map(
            static fn (string $abbreviation): object => (object) [
                'abbreviation' => $abbreviation,
                'name'         => strtoupper($abbreviation),
                'language'     => 'en',
                'installed'    => 0,
                'source'       => 'getbible',
            ],
            $abbreviations
        );

        (new \ReflectionProperty(TranslationCatalog::class, 'rows'))->setValue(null, $rows);
    }

    /**
     * Whether the library tried to reach a provider, judged by what it logged.
     *
     * Choosing a provider reads the database, and the unit environment has none,
     * so any attempt leaves a "DB error" or "Lookup of" line.
     *
     * @return  bool
     *
     * @since   __DEPLOY_VERSION__
     */
    private function reachedAProvider(): bool
    {
        foreach (Log::$entries as $entry) {
            if (str_contains($entry, 'DB error') || str_contains($entry, 'Lookup of') || str_contains($entry, 'No provider matched')) {
                return true;
            }
        }

        return false;
    }

    /**
     * An unlisted version stops at the door.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('a version with no catalog row and not the default is refused before any provider')]
    public function testUnlistedVersionIsRefused(): void
    {
        $this->seedCatalog(['kjv', 'web']);

        $lookup = BibleProviderFactory::lookup('John 3:16', 'zz-made-up', new Registry(['default_version' => 'kjv']), null, false);

        $this->assertFalse($lookup->hasText());
        $this->assertSame('zz-made-up', $lookup->requested);
        $this->assertSame('zz-made-up', $lookup->version);
        $this->assertFalse($lookup->fallback, 'nothing is served in its place');
        $this->assertFalse($lookup->transient);
        $this->assertFalse($this->reachedAProvider(), 'no provider was chosen, so nothing was fetched or cached');
    }

    /**
     * With a fallback asked for, an unlisted version is still answered locally.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('an unlisted version may still be answered from the local verses, and only from them')]
    public function testUnlistedVersionKeepsTheLocalFallback(): void
    {
        $this->seedCatalog(['kjv']);

        BibleProviderFactory::lookup('John 3:16', 'zz-made-up', new Registry(['default_version' => 'kjv']));

        $this->assertFalse($this->reachedAProvider(), 'no provider was chosen for the unlisted version');
        $this->assertStringContainsString('Local fallback', implode(' ', Log::$entries), 'the local verses were asked');
    }

    /**
     * The catalog failing closed leaves only the default.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('with the catalog unreadable only the default version is offered')]
    public function testUnreadableCatalogOffersOnlyTheDefault(): void
    {
        $this->seedCatalog([]);

        $refused = BibleProviderFactory::lookup('John 3:16', 'web', new Registry(['default_version' => 'kjv']), null, false);

        $this->assertFalse($refused->hasText());
        $this->assertFalse($this->reachedAProvider());

        BibleProviderFactory::lookup('John 3:16', 'KJV', new Registry(['default_version' => 'kjv']));

        $this->assertTrue($this->reachedAProvider(), 'the default is still looked up');
    }

    /**
     * A listed version is looked up.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('a listed version, whatever its case, is looked up')]
    public function testListedVersionIsLookedUp(): void
    {
        $this->seedCatalog(['web']);

        BibleProviderFactory::lookup('John 3:16', 'WEB', new Registry(['default_version' => 'kjv']));

        $this->assertTrue($this->reachedAProvider());
    }

    /**
     * Another copy of the same text counts as listed.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('an abbreviation for a text the catalog lists under another is offered')]
    public function testEquivalentAbbreviationIsOffered(): void
    {
        $rows = [(object) ['abbreviation' => 'kjv', 'installed' => 0, 'source' => 'getbible']];

        $this->assertTrue(TranslationCatalog::offers('engkjv', 'web', $rows));
        $this->assertFalse(TranslationCatalog::offers('asv', 'web', $rows));
        $this->assertTrue(TranslationCatalog::offers('web', 'WEB', []));
    }

    /**
     * An abbreviation the catalog lacks is not added to the list to ask for.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('the requested abbreviation is appended only when asked for')]
    public function testRequestedAbbreviationIsNotAppended(): void
    {
        $rows = [(object) ['abbreviation' => 'kjv', 'installed' => 0, 'source' => 'getbible']];

        $this->assertSame(['kjv'], TranslationCatalog::candidates('engkjv', $rows, ['getbible'], false));
        $this->assertSame([], TranslationCatalog::candidates('zzz', $rows, ['getbible'], false));
        $this->assertSame(['kjv', 'engkjv'], TranslationCatalog::candidates('engkjv', $rows, ['getbible']));
        $this->assertSame(['zzz'], TranslationCatalog::candidates('zzz', $rows, ['getbible']));
    }

    /**
     * Build a GetBible provider whose HTTP and cache live in memory.
     *
     * @param   array<string, string>  $responses  URL => response body
     *
     * @return  GetBibleProvider
     *
     * @since   __DEPLOY_VERSION__
     */
    private static function getBible(array $responses): GetBibleProvider
    {
        return new class ($responses) extends GetBibleProvider {
            /**
             * Rows written, keyed "provider|translation|reference".
             *
             * @var    array<string, string>
             * @since  __DEPLOY_VERSION__
             */
            public array $store = [];

            /**
             * Requests made.
             *
             * @var    list<string>
             * @since  __DEPLOY_VERSION__
             */
            public array $requested = [];

            /**
             * Keep the canned responses.
             *
             * @param   array<string, string>  $responses  URL => response body
             *
             * @since   __DEPLOY_VERSION__
             */
            public function __construct(private array $responses)
            {
            }

            /**
             * Answer from the canned responses.
             *
             * @param   string  $url      URL
             * @param   int     $timeout  Ignored
             *
             * @return  string|null
             *
             * @since   __DEPLOY_VERSION__
             */
            protected function httpGet(string $url, int $timeout = 10): ?string
            {
                $this->requested[] = $url;

                return $this->responses[$url] ?? null;
            }

            /**
             * Read the in-memory cache.
             *
             * @param   string  $provider     Provider
             * @param   string  $translation  Translation
             * @param   string  $reference    Cache key
             *
             * @return  BiblePassageResult|null
             *
             * @since   __DEPLOY_VERSION__
             */
            protected function readCache(string $provider, string $translation, string $reference): ?BiblePassageResult
            {
                $key = $provider . '|' . $translation . '|' . $reference;

                return isset($this->store[$key])
                    ? new BiblePassageResult($this->store[$key], $reference, $translation, '', true)
                    : null;
            }

            /**
             * Write the in-memory cache.
             *
             * @param   string  $provider     Provider
             * @param   string  $translation  Translation
             * @param   string  $reference    Cache key
             * @param   string  $text         Text
             * @param   string  $copyright    Ignored
             *
             * @return  void
             *
             * @since   __DEPLOY_VERSION__
             */
            protected function writeCache(
                string $provider,
                string $translation,
                string $reference,
                string $text,
                string $copyright = ''
            ): void {
                $this->store[$provider . '|' . $translation . '|' . $reference] = $text;
            }
        };
    }

    /**
     * One passage, one cache row.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('every spelling of a passage that parses shares one cache row')]
    public function testSpellingsShareOneCacheRow(): void
    {
        $url      = 'https://query.getbible.net/v2/kjv/Luke%207:36-38';
        $body     = json_encode([['name' => 'Luke 7:36-38', 'verses' => [['verse' => 36, 'text' => 'one']]]], JSON_THROW_ON_ERROR);
        $provider = self::getBible([$url => $body]);

        $first = $provider->getPassage('Luke 7:36-38', 'kjv');

        $this->assertTrue($first->hasText());

        foreach (['luke 7:36-38', 'LUKE   7:36-38', 'Luke 7:36 - 38'] as $spelling) {
            $again = $provider->getPassage($spelling, 'kjv');

            $this->assertSame($first->text, $again->text, $spelling);
            $this->assertSame($spelling, $again->reference, 'the label stays what the caller typed');
        }

        $this->assertCount(1, $provider->store, 'one row, not one per spelling');
        $this->assertCount(1, $provider->requested, 'and the spellings after the first never reached GetBible');
    }

    /**
     * A reference that parses to nothing still keeps its own key, so the
     * providers that accept more than the parser does still work.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('a string the parser cannot read keeps its own cache key')]
    public function testUnparsedStringKeepsItsOwnKey(): void
    {
        $provider = self::getBible([
            'https://query.getbible.net/v2/kjv/John%203:16%2C18' => json_encode(
                [['name' => 'John 3:16,18', 'verses' => [['verse' => 16, 'text' => 'x']]]],
                JSON_THROW_ON_ERROR
            ),
        ]);

        $provider->getPassage('John 3:16,18', 'kjv');

        $this->assertSame(['getbible|kjv|John 3:16,18'], array_keys($provider->store));
    }

    /**
     * A Bible Brain answer with no verse text is a failed lookup.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('⚠️ a Bible Brain answer with no verse text is not cached')]
    public function testEmptyBibleBrainAnswerIsNotCached(): void
    {
        $provider = new class ('key') extends BibleBrainProvider {
            /**
             * Rows written.
             *
             * @var    list<string>
             * @since  __DEPLOY_VERSION__
             */
            public array $written = [];

            /**
             * Verses with nothing in them.
             *
             * @param   array<string, mixed>  $parsed       Ignored
             * @param   string                $reference    Ignored
             * @param   string                $translation  Ignored
             *
             * @return  array<string, mixed>|null
             *
             * @since   __DEPLOY_VERSION__
             */
            protected function requestVerses(array $parsed, string $reference, string $translation): ?array
            {
                return ['verses' => [['verse_start' => 1, 'verse_text' => '  ']], 'data' => []];
            }

            /**
             * No cache.
             *
             * @param   string  $provider     Ignored
             * @param   string  $translation  Ignored
             * @param   string  $reference    Ignored
             *
             * @return  BiblePassageResult|null
             *
             * @since   __DEPLOY_VERSION__
             */
            protected function readCache(string $provider, string $translation, string $reference): ?BiblePassageResult
            {
                return null;
            }

            /**
             * Record a write.
             *
             * @param   string  $provider     Provider
             * @param   string  $translation  Translation
             * @param   string  $reference    Cache key
             * @param   string  $text         Ignored
             * @param   string  $copyright    Ignored
             *
             * @return  void
             *
             * @since   __DEPLOY_VERSION__
             */
            protected function writeCache(
                string $provider,
                string $translation,
                string $reference,
                string $text,
                string $copyright = ''
            ): void {
                $this->written[] = $provider . '|' . $translation . '|' . $reference;
            }
        };

        $result = $provider->getPassage('John 3:16', 'ENGKJV');

        $this->assertFalse($result->hasText());
        $this->assertSame([], $provider->written);
    }
}
