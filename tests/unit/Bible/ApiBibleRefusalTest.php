<?php

/**
 * @package    CWM.Library.Scripture.Tests
 * @copyright  (C) 2026 CWM Team All rights reserved
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace CWM\Library\Scripture\Tests\Bible;

use CWM\Library\Scripture\Bible\Provider\ApiBibleProvider;
use Joomla\Database\DatabaseInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

/**
 * A lookup marks a translation unavailable only when API.Bible refuses the
 * Bible itself, never on a passage error, a rate limit or an outage.
 *
 * @since  __DEPLOY_VERSION__
 */
class ApiBibleRefusalTest extends TestCase
{
    /**
     * The passage reply, the Bible reply, and whether the row is marked.
     *
     * @return  array<string, array{0: int, 1: int, 2: bool}>  Passage status, Bible status, marked
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function replies(): array
    {
        return [
            'Bible refused (403)'             => [403, 403, true],
            'Bible gone (404)'                => [404, 404, true],
            'passage not found, Bible fine'   => [404, 200, false],
            'passage refused, Bible fine'     => [403, 200, false],
            'server error'                    => [500, 0, false],
            'rate limited'                    => [429, 0, false],
            'bad key'                         => [401, 0, false],
            'no answer'                       => [0, 0, false],
            'Bible check times out'           => [404, 0, false],
        ];
    }

    /**
     * Run one lookup against the canned replies.
     *
     * @param   int   $passageStatus  Status of the passage request
     * @param   int   $bibleStatus    Status of the Bible request, 0 for none
     * @param   bool  $marked         Whether the row should be marked
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[DataProvider('replies')]
    #[TestDox('$_dataName')]
    public function testMarksOnlyARefusedBible(int $passageStatus, int $bibleStatus, bool $marked): void
    {
        $api = new class ($passageStatus, $bibleStatus) extends ApiBibleProvider {
            /**
             * Translations marked unavailable.
             *
             * @var    list<string>
             *
             * @since  __DEPLOY_VERSION__
             */
            public array $marked = [];

            /**
             * URLs requested.
             *
             * @var    list<string>
             *
             * @since  __DEPLOY_VERSION__
             */
            public array $requested = [];

            /**
             * Keep the canned statuses.
             *
             * @param   int  $passageStatus  Status of the passage request
             * @param   int  $bibleStatus    Status of the Bible request
             *
             * @since   __DEPLOY_VERSION__
             */
            public function __construct(private int $passageStatus, private int $bibleStatus)
            {
                parent::__construct('key');
            }

            /**
             * A fake database with an empty cache.
             *
             * @return  DatabaseInterface
             *
             * @since   __DEPLOY_VERSION__
             */
            protected function getDatabase(): DatabaseInterface
            {
                return new FakeCacheDatabase();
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
             * Answer the passage and Bible requests with the canned statuses.
             *
             * @param   string  $url      The URL requested
             * @param   int     $timeout  Ignored
             *
             * @return  string|null
             *
             * @since   __DEPLOY_VERSION__
             */
            protected function httpGetWithApiKey(string $url, int $timeout = 15): ?string
            {
                $this->requested[] = $url;
                $this->lastStatus  = str_contains($url, '/passages/') ? $this->passageStatus : $this->bibleStatus;

                return $this->lastStatus === 200 ? '{"data":{}}' : null;
            }

            /**
             * Record the mark instead of writing it.
             *
             * @param   string  $abbreviation  Translation abbreviation
             *
             * @return  void
             *
             * @since   __DEPLOY_VERSION__
             */
            protected function markUnavailable(string $abbreviation): void
            {
                $this->marked[] = $abbreviation;
            }
        };

        $result = $api->getPassage('John 3:16', 'asvbt');

        $this->assertSame('', $result->text);
        $this->assertSame($marked ? ['asvbt'] : [], $api->marked);

        $bibleChecks = \count(array_filter($api->requested, static fn ($url) => !str_contains($url, '/passages/')));
        $this->assertSame(\in_array($passageStatus, [403, 404], true) ? 1 : 0, $bibleChecks, 'the Bible is asked about only after a 403 or 404');
    }
}
