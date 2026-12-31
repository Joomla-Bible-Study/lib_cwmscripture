<?php

/**
 * Unit tests for how TranslationsManagerActions receives its token, key and permission
 *
 * @package    CWM.Library.Scripture.Tests
 * @copyright  (C) 2026 CWM Team All rights reserved
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace CWM\Library\Scripture\Tests\Ajax;

use CWM\Library\Scripture\Ajax\TranslationsManagerActions;
use Joomla\CMS\Session\Session;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

/**
 * The translations manager keeps its secrets out of the URL.
 *
 * A token or an API key in a query string is written to access logs and
 * browser history, and a link or an image can fire a GET. So every action that
 * changes something takes its token from the POST body, the API.Bible sync takes
 * the key from there too, and saving settings asks the same permission as the
 * other actions.
 */
final class TranslationsManagerTransportTest extends TestCase
{
    /**
     * The two rights the gate asks for.
     */
    private const PLUGIN_EDITOR = ['core.manage com_plugins', 'core.edit com_plugins'];

    /**
     * Put the token stub back.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function setUp(): void
    {
        Session::$tokenValid  = false;
        Session::$tokenOnlyIn = null;
        Session::$tokenAsked  = [];
    }

    /**
     * Leave the token stub as found.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function tearDown(): void
    {
        Session::$tokenValid  = false;
        Session::$tokenOnlyIn = null;
        Session::$tokenAsked  = [];
    }

    /**
     * The actions that change something.
     *
     * @return  array<string, array{0: string}>
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function changingActions(): array
    {
        $names = [
            'downloadTranslation',
            'removeTranslation',
            'removeAllTranslations',
            'updateAllTranslations',
            'syncApiBible',
            'cleanupProvider',
            'saveParams',
        ];

        return array_combine($names, array_map(static fn (string $name): array => [$name], $names));
    }

    /**
     * The actions that only read.
     *
     * @return  array<string, array{0: string}>
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function readingActions(): array
    {
        return ['getStatus' => ['getStatus'], 'getTranslations' => ['getTranslations']];
    }

    /**
     * Every action must be in exactly one of the two lists above.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('The two lists cover every JSON action, so a new action must pick a side')]
    public function testListsCoverEveryJsonAction(): void
    {
        $listed = [...array_keys(self::changingActions()), ...array_keys(self::readingActions())];

        self::assertEqualsCanonicalizing(array_keys(TranslationsManagerActions::JSON_ACTIONS), $listed);
    }

    /**
     * A changing action looks for its token in the POST body.
     *
     * @param   string  $action  The action
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[DataProvider('changingActions')]
    #[TestDox('$action takes its token from the POST body')]
    public function testChangingActionChecksThePostToken(string $action): void
    {
        $reply = self::dispatch($action, self::user(self::PLUGIN_EDITOR));

        self::assertSame('JINVALID_TOKEN', $reply['message']);
        self::assertSame(['post'], Session::$tokenAsked, $action . ' must check the POST token only');
    }

    /**
     * A token carried in the query string does not unlock a changing action.
     *
     * @param   string  $action  The action
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[DataProvider('changingActions')]
    #[TestDox('$action refuses a token that arrived in the query string')]
    public function testChangingActionRefusesAGetToken(string $action): void
    {
        Session::$tokenValid  = true;
        Session::$tokenOnlyIn = 'get';

        $reply = self::dispatch($action, self::user(self::PLUGIN_EDITOR));

        self::assertSame('JINVALID_TOKEN', $reply['message']);
    }

    /**
     * A read-only action keeps its token in the query string.
     *
     * @param   string  $action  The action
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[DataProvider('readingActions')]
    #[TestDox('$action, which only reads, still takes its token from the query string')]
    public function testReadingActionKeepsTheGetToken(string $action): void
    {
        $reply = self::dispatch($action, self::user(self::PLUGIN_EDITOR));

        self::assertSame('JINVALID_TOKEN', $reply['message']);
        self::assertSame(['get'], Session::$tokenAsked);
    }

    /**
     * The live key from the form is read from the POST body.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('The sync reads the live API key from the POST body')]
    public function testSyncReadsTheKeyFromThePostBody(): void
    {
        Session::$tokenValid = true;

        $reply = self::dispatch('syncApiBible', self::user(self::PLUGIN_EDITOR), post: ['api_key' => 'live-key']);

        self::assertNotSame('LIB_CWMSCRIPTURE_API_BIBLE_KEY_REQUIRED', $reply['message'], 'A key in the body must be used');
    }

    /**
     * A key in the URL is ignored.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('The sync ignores an API key in the query string')]
    public function testSyncIgnoresTheKeyInTheQueryString(): void
    {
        Session::$tokenValid = true;

        $reply = self::dispatch('syncApiBible', self::user(self::PLUGIN_EDITOR), query: ['api_key' => 'leaky-key']);

        self::assertSame('LIB_CWMSCRIPTURE_API_BIBLE_KEY_REQUIRED', $reply['message'], 'No stored key and none posted: the sync must ask for one');
    }

    /**
     * Saving settings asks for the plugin rights only.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('saveParams asks the same gate as the other actions, not global core.admin')]
    public function testSaveParamsUsesTheSameGate(): void
    {
        Session::$tokenValid = true;
        $user                = self::user(self::PLUGIN_EDITOR);

        $reply = self::dispatch('saveParams', $user);

        self::assertNotSame('JLIB_APPLICATION_ERROR_ACCESS_FORBIDDEN', $reply['message'], 'A plugin editor must be let through');
        self::assertNotContains(['core.admin', null], $user->asked, 'The global core.admin check must be gone');
    }

    /**
     * Saving settings still refuses a user without the plugin rights.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('saveParams refuses a user without the plugin rights, even a Super User check would not help')]
    public function testSaveParamsStillRefusesOthers(): void
    {
        Session::$tokenValid = true;

        $reply = self::dispatch('saveParams', self::user(['core.admin ']));

        self::assertSame('JLIB_APPLICATION_ERROR_ACCESS_FORBIDDEN', $reply['message']);
    }

    /**
     * Run one action as an administrator and report how it answered.
     *
     * @param   string               $action  The action
     * @param   object               $user    The signed-in user
     * @param   array<string, string>  $query   Values in the query string
     * @param   array<string, string>  $post    Values in the POST body
     *
     * @return  array{message: string}
     *
     * @since   __DEPLOY_VERSION__
     */
    private static function dispatch(string $action, object $user, array $query = [], array $post = []): array
    {
        $closed = new class ('closed') extends \RuntimeException {};
        $app    = new class ($user, $closed, $query, $post) {
            /**
             * Constructor.
             *
             * @param   object             $user    The signed-in user
             * @param   \RuntimeException  $closed  Thrown when the request is closed
             * @param   array              $query   Query string values
             * @param   array              $post    POST body values
             *
             * @since   __DEPLOY_VERSION__
             */
            public function __construct(
                private readonly object $user,
                private readonly \RuntimeException $closed,
                private readonly array $query,
                private readonly array $post
            ) {
            }

            /**
             * Whether this is the named client.
             *
             * @param   string  $name  Client name
             *
             * @return  bool
             *
             * @since   __DEPLOY_VERSION__
             */
            public function isClient(string $name): bool
            {
                return $name === 'administrator';
            }

            /**
             * The signed-in user.
             *
             * @return  object
             *
             * @since   __DEPLOY_VERSION__
             */
            public function getIdentity(): object
            {
                return $this->user;
            }

            /**
             * The request input, with its POST part.
             *
             * @return  object
             *
             * @since   __DEPLOY_VERSION__
             */
            public function getInput(): object
            {
                return new class ($this->query, $this->post) {
                    /**
                     * The POST part of the input.
                     *
                     * @var  object
                     */
                    public object $post;

                    /**
                     * Constructor.
                     *
                     * @param   array  $query  Query string values
                     * @param   array  $postValues  POST body values
                     *
                     * @since   __DEPLOY_VERSION__
                     */
                    public function __construct(private readonly array $query, array $postValues)
                    {
                        $this->post = new class ($postValues) {
                            /**
                             * Constructor.
                             *
                             * @param   array  $values  POST body values
                             *
                             * @since   __DEPLOY_VERSION__
                             */
                            public function __construct(private readonly array $values)
                            {
                            }

                            /**
                             * A string from the POST body.
                             *
                             * @param   string  $name     Field name
                             * @param   mixed   $default  Value when absent
                             *
                             * @return  mixed
                             *
                             * @since   __DEPLOY_VERSION__
                             */
                            public function getString(string $name, mixed $default = ''): mixed
                            {
                                return $this->values[$name] ?? $default;
                            }
                        };
                    }

                    /**
                     * A command-safe string from the request.
                     *
                     * @param   string  $name     Field name
                     * @param   string  $default  Value when absent
                     *
                     * @return  string
                     *
                     * @since   __DEPLOY_VERSION__
                     */
                    public function getCmd(string $name, string $default = ''): string
                    {
                        return $this->query[$name] ?? $default;
                    }

                    /**
                     * A string from the request, whichever way it came.
                     *
                     * @param   string  $name     Field name
                     * @param   mixed   $default  Value when absent
                     *
                     * @return  mixed
                     *
                     * @since   __DEPLOY_VERSION__
                     */
                    public function getString(string $name, mixed $default = ''): mixed
                    {
                        return $this->query[$name] ?? $this->post->getString($name, $default);
                    }

                    /**
                     * An integer from the request.
                     *
                     * @param   string  $name     Field name
                     * @param   int     $default  Value when absent
                     *
                     * @return  int
                     *
                     * @since   __DEPLOY_VERSION__
                     */
                    public function getInt(string $name, int $default = 0): int
                    {
                        return (int) ($this->query[$name] ?? $default);
                    }
                };
            }

            /**
             * Close the request.
             *
             * @param   int  $code  Exit code
             *
             * @return  void
             *
             * @since   __DEPLOY_VERSION__
             * @throws  \RuntimeException  Always, so the test can stop there
             */
            public function close($code = 0): void
            {
                throw $this->closed;
            }
        };

        $thrown = null;
        ob_start();

        try {
            (new TranslationsManagerActions())->handle($app, $action, static function (array $result): void {
            });
        } catch (\RuntimeException $e) {
            $thrown = $e;
        } finally {
            $output = (string) ob_get_clean();
        }

        self::assertSame($closed, $thrown, $action . ' must answer with JSON and close the request');

        // Some actions close the request inside their own try block. Here close()
        // throws, so the catch below it writes a second answer; Joomla's exits.
        // The first answer is the one that counts.
        $reply = json_decode(preg_split('/(?<=\})(?=\{)/', $output)[0] ?? '', true);
        self::assertIsArray($reply, $action . ' must answer with JSON: ' . $output);

        return ['message' => (string) ($reply['message'] ?? '')];
    }

    /**
     * A user with the given rights.
     *
     * @param   list<string>  $grants  "action asset" pairs the user holds
     *
     * @return  object
     *
     * @since   __DEPLOY_VERSION__
     */
    private static function user(array $grants = []): object
    {
        return new class ($grants) {
            /**
             * The rights asked about, in order.
             *
             * @var  list<array{0: string, 1: ?string}>
             */
            public array $asked = [];

            /**
             * Whether this is a guest.
             *
             * @var  bool
             */
            public bool $guest = false;

            /**
             * Constructor.
             *
             * @param   list<string>  $grants  "action asset" pairs held
             *
             * @since   __DEPLOY_VERSION__
             */
            public function __construct(private readonly array $grants)
            {
            }

            /**
             * Whether the user holds a right.
             *
             * @param   string       $action  The right
             * @param   string|null  $asset   The asset it is asked on
             *
             * @return  bool
             *
             * @since   __DEPLOY_VERSION__
             */
            public function authorise(string $action, ?string $asset = null): bool
            {
                $this->asked[] = [$action, $asset];

                return \in_array($action . ' ' . $asset, $this->grants, true);
            }
        };
    }
}
