<?php

/**
 * @package    CWM.Library.Scripture.Tests
 * @copyright  (C) 2026 CWM Team All rights reserved
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace CWM\Library\Scripture\Tests\Bible;

use CWM\Library\Scripture\Bible\BiblePassageResult;
use CWM\Library\Scripture\Bible\BibleProviderFactory;
use CWM\Library\Scripture\Bible\Provider\ApiBibleProvider;
use CWM\Library\Scripture\Bible\Provider\BibleBrainProvider;
use CWM\Library\Scripture\Bible\Provider\GetBibleProvider;
use CWM\Library\Scripture\Bible\Provider\LocalProvider;
use Joomla\CMS\Log\Log;
use Joomla\Database\DatabaseInterface;
use Joomla\Http\HttpFactory;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

/**
 * What the providers log and what their requests may do with a key.
 *
 * A reference, version or error message can come from a visitor or a remote
 * host. None of it may forge or flood a log line, and no key may reach a log
 * or follow a redirect.
 *
 * @since  __DEPLOY_VERSION__
 */
class LogAndKeyHygieneTest extends TestCase
{
    /**
     * A reference that tries to forge a log entry and to flood the log.
     *
     * @var    string
     * @since  __DEPLOY_VERSION__
     */
    private const string HOSTILE = "Nope 1:1\r\n2026-01-01 00:00:00 ERROR forged entry\x00";

    /**
     * Start each test with an empty log and no HTTP double.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function setUp(): void
    {
        Log::$entries         = [];
        HttpFactory::$options = [];
        HttpFactory::$responder = null;
        BibleProviderFactory::reset();
    }

    /**
     * Drop the HTTP double.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function tearDown(): void
    {
        HttpFactory::$responder = null;
    }

    /**
     * Assert that nothing logged could forge or flood a log.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    private function assertLogIsClean(): void
    {
        $this->assertNotSame([], Log::$entries, 'the test must have provoked a log line');

        foreach (Log::$entries as $entry) {
            $this->assertDoesNotMatchRegularExpression('/[\x00-\x1f\x7f]/', $entry, 'one line per entry');
            $this->assertLessThan(700, mb_strlen($entry), 'a visitor cannot make an entry long');
        }
    }

    /**
     * A response with a status and a body.
     *
     * @param   int     $code  Status
     * @param   string  $body  Body
     *
     * @return  object
     *
     * @since   __DEPLOY_VERSION__
     */
    private static function response(int $code, string $body = ''): object
    {
        return new class ($code, $body) {
            /**
             * Keep the status and body.
             *
             * @param   int     $code  Status
             * @param   string  $body  Body
             *
             * @since   __DEPLOY_VERSION__
             */
            public function __construct(private int $code, private string $body)
            {
            }

            /**
             * The status.
             *
             * @return  int
             *
             * @since   __DEPLOY_VERSION__
             */
            public function getStatusCode(): int
            {
                return $this->code;
            }

            /**
             * The body.
             *
             * @return  string
             *
             * @since   __DEPLOY_VERSION__
             */
            public function getBody(): string
            {
                return $this->body;
            }
        };
    }

    /**
     * Every provider's log lines about a reference are one short line.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('⚠️ a hostile reference forges and floods no log line in any provider')]
    public function testHostileReferenceCannotForgeALogLine(): void
    {
        $reference = self::HOSTILE . str_repeat('y', 5000);
        $db        = new FakeCacheDatabase();

        $local = new class ($db) extends LocalProvider {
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

        $api = new class ($db) extends ApiBibleProvider {
            /**
             * Keep the fake database.
             *
             * @param   FakeCacheDatabase  $db  The fake database
             *
             * @since   __DEPLOY_VERSION__
             */
            public function __construct(private FakeCacheDatabase $db)
            {
                parent::__construct('k');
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
                parent::__construct('k');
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

        $local->getPassage($reference, 'kjv');
        $api->getPassage($reference, "kjv\nx");
        $brain->getPassage($reference, 'kjv');

        $this->assertLogIsClean();
    }

    /**
     * GetBible logs the API reference it was asked for.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('GetBible log lines about a hostile reference are one short line')]
    public function testGetBibleLogLines(): void
    {
        $provider = new class () extends GetBibleProvider {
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
             * Nothing answers.
             *
             * @param   string  $url      Ignored
             * @param   int     $timeout  Ignored
             *
             * @return  string|null
             *
             * @since   __DEPLOY_VERSION__
             */
            protected function httpGet(string $url, int $timeout = 10): ?string
            {
                return null;
            }
        };

        $provider->getPassage(self::HOSTILE . str_repeat('y', 5000), "kjv\r\nforged entry");

        $this->assertLogIsClean();
    }

    /**
     * The lookup logs the reference, version and the failure.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('⚠️ the lookup log line for a failing provider is clean and holds no key')]
    public function testLookupLogLineIsCleanAndRedacted(): void
    {
        BibleProviderFactory::lookupThrough(
            self::HOSTILE,
            'kjv',
            null,
            ["kjv\nforged entry"],
            ["web\nforged entry"],
            static function (): never {
                throw new \RuntimeException("cURL error\nGET https://4.dbt.io/api/bibles?v=4&key=SECRETKEY1 failed");
            },
            static function (): never {
                throw new \RuntimeException('local api_key=SECRETKEY2');
            }
        );

        $this->assertLogIsClean();
        $this->assertStringContainsString('failed', implode(' ', Log::$entries));

        foreach (Log::$entries as $entry) {
            $this->assertStringNotContainsString('SECRETKEY', $entry);
        }
    }

    /**
     * A transport error that quotes the URL must not carry the key to the log.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('⚠️ a Bible Brain transport error that quotes the key is logged without it')]
    public function testBibleBrainTransportErrorIsRedacted(): void
    {
        HttpFactory::$responder = static function (string $url): never {
            throw new \RuntimeException('Could not resolve host for ' . $url);
        };

        $brain = new class ('LIVEKEY-123') extends BibleBrainProvider {
            /**
             * Don't wait between attempts.
             *
             * @param   int  $seconds  Ignored
             *
             * @return  void
             *
             * @since   __DEPLOY_VERSION__
             */
            protected function pause(int $seconds): void
            {
            }

            /**
             * Reach httpGet().
             *
             * @param   string  $url  URL
             *
             * @return  string|null
             *
             * @since   __DEPLOY_VERSION__
             */
            public function get(string $url): ?string
            {
                return $this->httpGet($url);
            }
        };

        $this->assertNull($brain->get('https://4.dbt.io/api/bibles?v=4&key=LIVEKEY-123'));
        $this->assertNotSame([], Log::$entries);

        foreach (Log::$entries as $entry) {
            $this->assertStringNotContainsString('LIVEKEY-123', $entry);
        }

        $this->assertStringContainsString('key=[redacted]', implode(' ', Log::$entries));
    }

    /**
     * API.Bible's own transport path logs through the same redaction.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('an API.Bible transport error is logged without the key')]
    public function testApiBibleTransportErrorIsRedacted(): void
    {
        HttpFactory::$responder = static function (string $url, array $headers): never {
            throw new \RuntimeException('failed with ' . json_encode($headers));
        };

        $api = new class ('LIVEKEY-456') extends ApiBibleProvider {
            /**
             * Reach httpGetWithApiKey().
             *
             * @param   string  $url  URL
             *
             * @return  string|null
             *
             * @since   __DEPLOY_VERSION__
             */
            public function get(string $url): ?string
            {
                return $this->httpGetWithApiKey($url);
            }
        };

        $this->assertNull($api->get('https://rest.api.bible/v1/bibles'));

        foreach (Log::$entries as $entry) {
            $this->assertStringNotContainsString('LIVEKEY-456', $entry);
        }
    }

    /**
     * Requests that carry a key do not follow redirects.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('⚠️ requests that carry a key turn redirects off; GetBible keeps them')]
    public function testCredentialedRequestsDoNotFollowRedirects(): void
    {
        HttpFactory::$responder = static fn (string $url, array $headers): object => self::response(200, '{}');

        $api = new class ('k') extends ApiBibleProvider {
            /**
             * Reach httpGetWithApiKey().
             *
             * @param   string  $url  URL
             *
             * @return  string|null
             *
             * @since   __DEPLOY_VERSION__
             */
            public function get(string $url): ?string
            {
                return $this->httpGetWithApiKey($url);
            }

            /**
             * Reach httpGet(), as the FUMS ping does.
             *
             * @param   string  $url  URL
             *
             * @return  string|null
             *
             * @since   __DEPLOY_VERSION__
             */
            public function ping(string $url): ?string
            {
                return $this->httpGet($url);
            }
        };
        $brain = new class ('k') extends BibleBrainProvider {
            /**
             * Reach httpGet().
             *
             * @param   string  $url  URL
             *
             * @return  string|null
             *
             * @since   __DEPLOY_VERSION__
             */
            public function get(string $url): ?string
            {
                return $this->httpGet($url);
            }
        };
        $get = new class () extends GetBibleProvider {
            /**
             * Reach httpGet().
             *
             * @param   string  $url  URL
             *
             * @return  string|null
             *
             * @since   __DEPLOY_VERSION__
             */
            public function get(string $url): ?string
            {
                return $this->httpGet($url);
            }
        };

        $api->get('https://rest.api.bible/v1/bibles');
        $brain->get('https://4.dbt.io/api/bibles?key=k');
        $get->get('https://api.getbible.net/v2/kjv/43/3.json');
        $api->ping('https://fums.api.bible/f3?t=x');

        $this->assertCount(4, HttpFactory::$options);
        $this->assertFalse(HttpFactory::$options[0]['follow_location'] ?? true, 'API.Bible');
        $this->assertFalse(HttpFactory::$options[1]['follow_location'] ?? true, 'Bible Brain');
        $this->assertTrue(HttpFactory::$options[2]['follow_location'] ?? true, 'GetBible follows redirects as before');
        $this->assertTrue(HttpFactory::$options[3]['follow_location'] ?? true, 'the FUMS ping carries no key');
    }

    /**
     * A redirect that isn't followed is final.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('a redirect that is not followed fails at once, without retries or its Location')]
    public function testUnfollowedRedirectFailsAtOnce(): void
    {
        $calls                  = 0;
        HttpFactory::$responder = static function () use (&$calls): object {
            $calls++;

            return self::response(302, '');
        };

        $brain = new class ('k') extends BibleBrainProvider {
            /**
             * Reach httpGet().
             *
             * @param   string  $url  URL
             *
             * @return  string|null
             *
             * @since   __DEPLOY_VERSION__
             */
            public function get(string $url): ?string
            {
                return $this->httpGet($url);
            }

            /**
             * Fail the test if it waits.
             *
             * @param   int  $seconds  How long
             *
             * @return  void
             *
             * @since   __DEPLOY_VERSION__
             */
            protected function pause(int $seconds): void
            {
                throw new \LogicException('a redirect must not be retried');
            }
        };

        $this->assertNull($brain->get('https://4.dbt.io/api/bibles?v=4&key=k'));
        $this->assertSame(1, $calls);
        $this->assertFalse($brain->isLastErrorTransient());
    }

    /**
     * The translations manager's error replies go through the key redaction,
     * since an exception from a provider request can carry the key in its URL.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function testManagerErrorRepliesAreRedacted(): void
    {
        $source = (string) file_get_contents(\dirname(__DIR__, 3) . '/src/Ajax/TranslationsManagerActions.php');
        $raw    = preg_match_all('/(?<!redact\()\$e->getMessage\(\)/', $source);
        $safe   = substr_count($source, 'SafeText::redact($e->getMessage())');

        $this->assertSame(0, $raw, 'An error reply sends an exception message without redaction');
        $this->assertGreaterThan(0, $safe);
    }
}
