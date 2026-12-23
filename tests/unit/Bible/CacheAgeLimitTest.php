<?php

/**
 * API.Bible content is never cached for more than 30 days.
 *
 * API.Bible's Terms of Use require cached content to be refreshed at least
 * every 30 days, but the cache lifetime comes from one site-wide setting that
 * accepts up to 365 days. The provider caps what it writes, and refuses rows
 * older than 30 days on read, so passages cached before the cap are covered.
 *
 * @package    Lib_cwmscripture.Tests
 * @copyright  (C) 2026 CWM Team All rights reserved
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 *
 * @since  1.1.34
 */

namespace CWM\Library\Scripture\Tests\Bible;

use CWM\Library\Scripture\Bible\AbstractBibleProvider;
use CWM\Library\Scripture\Bible\Provider\ApiBibleProvider;
use CWM\Library\Scripture\Bible\Provider\GetBibleProvider;
use Joomla\Database\DatabaseInterface;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

/**
 * The 30-day cap applies to API.Bible alone, on write and on read.
 *
 * @since  1.1.34
 */
class CacheAgeLimitTest extends TestCase
{
    /**
     * A year, in seconds: the most the cache setting accepts.
     *
     * @var    int
     * @since  1.1.34
     */
    private const int YEAR = 365 * 86400;

    /**
     * Read a provider's cache TTL.
     *
     * @param   AbstractBibleProvider  $provider  The provider.
     *
     * @return  int  The TTL in seconds.
     *
     * @since   1.1.34
     */
    private function ttlOf(AbstractBibleProvider $provider): int
    {
        return (new \ReflectionProperty(AbstractBibleProvider::class, 'cacheTtl'))->getValue($provider);
    }

    /**
     * A longer setting is held to 30 days for API.Bible.
     *
     * @return  void
     *
     * @since   1.1.34
     */
    #[TestDox('API.Bible caches for at most 30 days, whatever the setting')]
    public function testApiBibleTtlIsCappedAtThirtyDays(): void
    {
        $provider = new ApiBibleProvider('key');
        $provider->setCacheTtl(self::YEAR);

        $this->assertSame(30 * 86400, ApiBibleProvider::MAX_CACHE_AGE);
        $this->assertSame(ApiBibleProvider::MAX_CACHE_AGE, $this->ttlOf($provider));
    }

    /**
     * A setting under 30 days is used as it is.
     *
     * @return  void
     *
     * @since   1.1.34
     */
    #[TestDox('A shorter setting still applies to API.Bible')]
    public function testShorterTtlIsKept(): void
    {
        $provider = new ApiBibleProvider('key');
        $provider->setCacheTtl(7 * 86400);

        $this->assertSame(7 * 86400, $this->ttlOf($provider));
    }

    /**
     * Other providers keep the full setting.
     *
     * @return  void
     *
     * @since   1.1.34
     */
    #[TestDox('GetBible keeps the full cache setting')]
    public function testOtherProvidersAreNotCapped(): void
    {
        $provider = new GetBibleProvider();
        $provider->setCacheTtl(self::YEAR);

        $this->assertSame(self::YEAR, $this->ttlOf($provider));
    }

    /**
     * Reading API.Bible's cache refuses rows older than 30 days.
     *
     * @return  void
     *
     * @since   1.1.34
     */
    #[TestDox('API.Bible cache reads skip rows created more than 30 days ago')]
    public function testApiBibleReadRefusesOldRows(): void
    {
        $wheres = $this->readCacheWheres(new class ('key') extends ApiBibleProvider {
            /**
             * The fake database.
             *
             * @var    ?DatabaseInterface
             * @since  1.1.34
             */
            public ?DatabaseInterface $db = null;

            /**
             * Return the fake database.
             *
             * @return  DatabaseInterface
             *
             * @since   1.1.34
             */
            protected function getDatabase(): DatabaseInterface
            {
                return $this->db;
            }

            /**
             * Expose readCache().
             *
             * @return  void
             *
             * @since   1.1.34
             */
            public function read(): void
            {
                $this->readCache('api_bible', 'KJV', 'John 3:16');
            }
        });

        $this->assertContains('created_at > NOW() - INTERVAL 2592000 SECOND', $wheres);
    }

    /**
     * Reading another provider's cache has no age limit.
     *
     * @return  void
     *
     * @since   1.1.34
     */
    #[TestDox('GetBible cache reads have no age limit')]
    public function testOtherProviderReadHasNoAgeLimit(): void
    {
        $wheres = $this->readCacheWheres(new class () extends GetBibleProvider {
            /**
             * The fake database.
             *
             * @var    ?DatabaseInterface
             * @since  1.1.34
             */
            public ?DatabaseInterface $db = null;

            /**
             * Return the fake database.
             *
             * @return  DatabaseInterface
             *
             * @since   1.1.34
             */
            protected function getDatabase(): DatabaseInterface
            {
                return $this->db;
            }

            /**
             * Expose readCache().
             *
             * @return  void
             *
             * @since   1.1.34
             */
            public function read(): void
            {
                $this->readCache('getbible', 'KJV', 'John 3:16');
            }
        });

        foreach ($wheres as $where) {
            $this->assertStringNotContainsString('created_at', $where);
        }
    }

    /**
     * Run a provider's readCache() against a fake database and return the
     * WHERE conditions its query was given.
     *
     * @param   object  $provider  A provider with a public `$db` and `read()`.
     *
     * @return  list<string>  The conditions.
     *
     * @since   1.1.34
     */
    private function readCacheWheres(object $provider): array
    {
        $db = new class () implements DatabaseInterface {
            /**
             * The conditions passed to where().
             *
             * @var    list<string>
             * @since  1.1.34
             */
            public array $wheres = [];

            /**
             * Return a new query.
             *
             * @param   bool  $new  Ignored.
             *
             * @return  object  The query.
             *
             * @since   1.1.34
             */
            public function getQuery($new = false)
            {
                return $this->createQuery();
            }

            /**
             * Return a query that records its WHERE conditions.
             *
             * @return  object  The query.
             *
             * @since   1.1.34
             */
            public function createQuery()
            {
                return new class ($this) {
                    /**
                     * Keep the database the conditions are recorded on.
                     *
                     * @param   object  $db  The fake database.
                     *
                     * @since   1.1.34
                     */
                    public function __construct(private $db)
                    {
                    }

                    /**
                     * Record a condition.
                     *
                     * @param   string  $condition  The condition.
                     *
                     * @return  self
                     *
                     * @since   1.1.34
                     */
                    public function where($condition): self
                    {
                        $this->db->wheres[] = $condition;

                        return $this;
                    }

                    /**
                     * Accept a bound value by reference, as Joomla does.
                     *
                     * @param   string  $name   The placeholder.
                     * @param   mixed   $value  The value.
                     * @param   mixed   $type   The type.
                     *
                     * @return  self
                     *
                     * @since   1.1.34
                     */
                    public function bind($name, &$value, $type = null): self
                    {
                        return $this;
                    }

                    /**
                     * Accept any other builder call.
                     *
                     * @param   string  $name  The method.
                     * @param   array   $args  Its arguments.
                     *
                     * @return  self
                     *
                     * @since   1.1.34
                     */
                    public function __call($name, $args): self
                    {
                        return $this;
                    }
                };
            }

            /**
             * Return a name unquoted, so conditions read plainly.
             *
             * @param   mixed  $name  A name or names.
             * @param   mixed  $as    Ignored.
             *
             * @return  string  The name.
             *
             * @since   1.1.34
             */
            public function quoteName($name, $as = null)
            {
                return \is_array($name) ? implode(',', $name) : (string) $name;
            }

            /**
             * Accept the query.
             *
             * @param   mixed  $query   The query.
             * @param   int    $offset  Ignored.
             * @param   int    $limit   Ignored.
             *
             * @return  self
             *
             * @since   1.1.34
             */
            public function setQuery($query, $offset = 0, $limit = 0)
            {
                return $this;
            }

            /**
             * Find nothing.
             *
             * @param   string  $class  Ignored.
             *
             * @return  null
             *
             * @since   1.1.34
             */
            public function loadObject($class = \stdClass::class)
            {
                return null;
            }

            /**
             * Find nothing.
             *
             * @param   string  $key    Ignored.
             * @param   string  $class  Ignored.
             *
             * @return  array  An empty list.
             *
             * @since   1.1.34
             */
            public function loadObjectList($key = '', $class = \stdClass::class)
            {
                return [];
            }
        };

        $provider->db = $db;
        $provider->read();

        return $db->wheres;
    }
}
