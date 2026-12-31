<?php

/**
 * @package    CWM.Library.Scripture.Tests
 * @copyright  (C) 2026 CWM Team All rights reserved
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace CWM\Library\Scripture\Tests\Bible;

use CWM\Library\Scripture\Bible\BiblePassageResult;
use CWM\Library\Scripture\Bible\Provider\ApiBibleProvider;
use CWM\Library\Scripture\Bible\Provider\BibleBrainProvider;
use CWM\Library\Scripture\Bible\Provider\GetBibleProvider;
use CWM\Library\Scripture\Bible\Provider\LocalProvider;
use Joomla\Database\DatabaseInterface;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

/**
 * Every consumer prints a passage's text as it is, so no provider's text may
 * reach a result unescaped, fresh or from the cache.
 *
 * @since  __DEPLOY_VERSION__
 */
class PassageEscapingTest extends TestCase
{
    /**
     * Text that is markup if printed raw.
     *
     * @var    string
     * @since  __DEPLOY_VERSION__
     */
    private const string HOSTILE = 'Tom & Jerry <script>alert(1)</script> <sup>2</sup> "q"';

    /**
     * Where a cache write lands, as the fake database's next read.
     *
     * Wires a provider's writeCache() to the row its readCache() reads, so a
     * second call reads exactly what the first stored.
     *
     * @param   FakeCacheDatabase  $db    The fake database
     * @param   string             $text  The text written
     * @param   string             $copy  The copyright written
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function store(FakeCacheDatabase $db, string $text, string $copy): void
    {
        $db->row = (object) ['text' => $text, 'copyright' => $copy];
    }

    /**
     * A GetBible provider backed by a fake database and a canned response.
     *
     * @param   FakeCacheDatabase  $db    The fake database
     * @param   string             $url   The URL it answers
     * @param   string             $body  The body it answers with
     *
     * @return  GetBibleProvider
     *
     * @since   __DEPLOY_VERSION__
     */
    private static function getBible(FakeCacheDatabase $db, string $url, string $body): GetBibleProvider
    {
        return new class ($db, $url, $body) extends GetBibleProvider {
            /**
             * Keep the doubles.
             *
             * @param   FakeCacheDatabase  $db    The fake database
             * @param   string             $url   The URL answered
             * @param   string             $body  The body answered
             *
             * @since   __DEPLOY_VERSION__
             */
            public function __construct(private FakeCacheDatabase $db, private string $url, private string $body)
            {
            }

            /**
             * The fake database.
             *
             * @return  DatabaseInterface
             *
             * @since   __DEPLOY_VERSION__
             */
            protected function getDatabase(): DatabaseInterface
            {
                return $this->db;
            }

            /**
             * The canned response.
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
                return $url === $this->url ? $this->body : null;
            }

            /**
             * Store what the real method would, where the fake database reads it.
             *
             * @param   string  $provider     Provider
             * @param   string  $translation  Translation
             * @param   string  $reference    Cache key
             * @param   string  $text         Text
             * @param   string  $copyright    Copyright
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
                PassageEscapingTest::store($this->db, $text, $copyright);
            }
        };
    }

    /**
     * GetBible escapes, and the escape survives the cache with its flag.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('GetBible text is escaped, and a cached copy is the same HTML and still flagged HTML')]
    public function testGetBibleRoundTrip(): void
    {
        $db   = new FakeCacheDatabase();
        $body = json_encode([['verses' => [['verse' => 16, 'text' => self::HOSTILE]]]], JSON_THROW_ON_ERROR);
        $get  = self::getBible($db, 'https://query.getbible.net/v2/kjv/John%203:16', $body);

        $fresh = $get->getPassage('John 3:16', 'kjv');
        $again = $get->getPassage('John 3:16', 'kjv');

        $this->assertSame(
            '<sup>16</sup>Tom &amp; Jerry &lt;script&gt;alert(1)&lt;/script&gt; &lt;sup&gt;2&lt;/sup&gt; &quot;q&quot;',
            $fresh->text
        );
        $this->assertTrue($fresh->isHtml);
        $this->assertSame($fresh->text, $again->text, 'the cache hands back what was stored, escaped once');
        $this->assertTrue($again->isHtml, 'the flag round-trips through the cache');
    }

    /**
     * API.Bible's plain text is escaped, fresh and cached, and never twice.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('⚠️ API.Bible text is escaped fresh and from the cache, and not twice')]
    public function testApiBibleRoundTrip(): void
    {
        $db   = new FakeCacheDatabase();
        $body = json_encode(
            ['data' => ['content' => '[16] ' . self::HOSTILE, 'reference' => 'John 3:16', 'copyright' => 'c'], 'meta' => []],
            JSON_THROW_ON_ERROR
        );
        $api  = new class ($db, $body) extends ApiBibleProvider {
            /**
             * Keep the doubles.
             *
             * @param   FakeCacheDatabase  $db    The fake database
             * @param   string             $body  The body answered
             *
             * @since   __DEPLOY_VERSION__
             */
            public function __construct(private FakeCacheDatabase $db, private string $body)
            {
                parent::__construct('key');
            }

            /**
             * The fake database.
             *
             * @return  DatabaseInterface
             *
             * @since   __DEPLOY_VERSION__
             */
            protected function getDatabase(): DatabaseInterface
            {
                return $this->db;
            }

            /**
             * Every translation has an id.
             *
             * @param   string  $abbreviation  Ignored
             *
             * @return  string|null
             *
             * @since   __DEPLOY_VERSION__
             */
            protected function getBibleId(string $abbreviation): ?string
            {
                return 'bible-id';
            }

            /**
             * The canned response.
             *
             * @param   string  $url      Ignored
             * @param   int     $timeout  Ignored
             *
             * @return  string|null
             *
             * @since   __DEPLOY_VERSION__
             */
            protected function httpGetWithApiKey(string $url, int $timeout = 15): ?string
            {
                return $this->body;
            }

            /**
             * Store what the real method would, where the fake database reads it.
             *
             * @param   string  $provider     Provider
             * @param   string  $translation  Translation
             * @param   string  $reference    Cache key
             * @param   string  $text         Text
             * @param   string  $copyright    Copyright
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
                PassageEscapingTest::store($this->db, $text, $copyright);
            }
        };

        $fresh = $api->getPassage('John 3:16', 'engkjv');

        $this->assertSame(
            '[16] Tom &amp; Jerry &lt;script&gt;alert(1)&lt;/script&gt; &lt;sup&gt;2&lt;/sup&gt; &quot;q&quot;',
            $fresh->text
        );
        $this->assertTrue($fresh->isHtml);
        $this->assertSame('[16] ' . self::HOSTILE, $db->row->text, 'the cache keeps the plain text');

        $again = $api->getPassage('John 3:16', 'engkjv');

        $this->assertSame($fresh->text, $again->text, 'a cached copy is escaped the same, and once');
        $this->assertTrue($again->isHtml);
        $this->assertTrue($again->hasCredit());

        // A row cached before the escaping existed holds the raw text.
        $db->row = (object) ['text' => 'A & B <b>x</b>', 'copyright' => ''];

        $this->assertSame('A &amp; B &lt;b&gt;x&lt;/b&gt;', $api->getPassage('John 3:16', 'engkjv')->text);
    }

    /**
     * Bible Brain's plain text, verse numbers included, is escaped.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('⚠️ Bible Brain text and verse numbers are escaped fresh and from the cache')]
    public function testBibleBrainRoundTrip(): void
    {
        $db    = new FakeCacheDatabase();
        $brain = new class ($db) extends BibleBrainProvider {
            /**
             * Keep the fake database.
             *
             * @param   FakeCacheDatabase  $db  The fake database
             *
             * @since   __DEPLOY_VERSION__
             */
            public function __construct(private FakeCacheDatabase $db)
            {
                parent::__construct('key');
            }

            /**
             * The fake database.
             *
             * @return  DatabaseInterface
             *
             * @since   __DEPLOY_VERSION__
             */
            protected function getDatabase(): DatabaseInterface
            {
                return $this->db;
            }

            /**
             * Verses, one with a hostile number.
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
                return [
                    'verses' => [
                        ['verse_start' => '1<i>', 'verse_text' => 'Tom & <script>x</script>'],
                        ['verse_start' => 2, 'verse_text' => 'ok'],
                    ],
                    'data'   => ['meta' => ['copyright' => 'c']],
                ];
            }

            /**
             * Store what the real method would, where the fake database reads it.
             *
             * @param   string  $provider     Provider
             * @param   string  $translation  Translation
             * @param   string  $reference    Cache key
             * @param   string  $text         Text
             * @param   string  $copyright    Copyright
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
                PassageEscapingTest::store($this->db, $text, $copyright);
            }
        };

        $fresh = $brain->getPassage('John 3:1-2', 'ENGKJV');
        $again = $brain->getPassage('John 3:1-2', 'ENGKJV');

        $this->assertSame('[1&lt;i&gt;] Tom &amp; &lt;script&gt;x&lt;/script&gt; [2] ok', $fresh->text);
        $this->assertTrue($fresh->isHtml);
        $this->assertSame($fresh->text, $again->text);
        $this->assertTrue($again->isHtml);
    }

    /**
     * Imported verses keep their `<sup>` and nothing else that is markup.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('⚠️ local verses are allow-listed at render time: <sup> and plain text only')]
    public function testLocalVersesAreSanitised(): void
    {
        $db        = new FakeCacheDatabase();
        $db->rows  = [
            (object) ['book' => 43, 'chapter' => 3, 'verse' => 16, 'text' => 'Tom & Jerry <script>alert(1)</script> a<sup>2</sup>'],
            (object) ['book' => 43, 'chapter' => 3, 'verse' => 17, 'text' => '<img src=x onerror=alert(1)> &amp; fine'],
        ];
        $db->value = '';
        $local     = new class ($db) extends LocalProvider {
            /**
             * Keep the fake database.
             *
             * @param   FakeCacheDatabase  $db  The fake database
             *
             * @since   __DEPLOY_VERSION__
             */
            public function __construct(private FakeCacheDatabase $db)
            {
            }

            /**
             * The fake database.
             *
             * @return  DatabaseInterface
             *
             * @since   __DEPLOY_VERSION__
             */
            protected function getDatabase(): DatabaseInterface
            {
                return $this->db;
            }
        };

        $result = $local->getPassage('John 3:16-17', 'kjv');

        $this->assertSame(
            '<sup>16</sup>Tom &amp; Jerry &lt;script&gt;alert(1)&lt;/script&gt; a<sup>2</sup> '
            . '<sup>17</sup>&lt;img src=x onerror=alert(1)&gt; &amp; fine',
            $result->text
        );
        $this->assertTrue($result->isHtml);
    }
}
