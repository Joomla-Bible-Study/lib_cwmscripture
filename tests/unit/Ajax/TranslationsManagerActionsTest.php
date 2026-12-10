<?php

/**
 * Unit tests for TranslationsManagerActions' access rules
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
 * Who may run the translations manager's actions, whichever plugin hosts them.
 *
 * Ported from ScriptureLinks' content-plugin test when the actions moved here.
 * A system plugin loads on the site and in the API too, so the administrator
 * check matters more at its new host, not less.
 */
final class TranslationsManagerActionsTest extends TestCase
{
    /**
     * The two rights the gate asks for.
     */
    private const PLUGIN_EDITOR = ['core.manage com_plugins', 'core.edit com_plugins'];

    /**
     * Reset the token stub.
     */
    protected function tearDown(): void
    {
        Session::$tokenValid = false;
    }

    /**
     * Every management action, of both kinds.
     *
     * @return array<string, array{0: string}>
     */
    public static function managementActions(): array
    {
        $actions = [...TranslationsManagerActions::RESULT_ACTIONS, ...array_keys(TranslationsManagerActions::JSON_ACTIONS)];

        return array_combine($actions, array_map(static fn (string $action): array => [$action], $actions));
    }

    #[DataProvider('managementActions')]
    #[TestDox('A site visitor holding the token is refused: $action')]
    public function testSiteVisitorWithTheTokenIsRefused(string $action): void
    {
        Session::$tokenValid = true;
        self::assertRefused($action, self::dispatch($action, 'site', self::user(guest: true)));
    }

    #[DataProvider('managementActions')]
    #[TestDox('A logged-in site user is refused, even one who may edit plugins: $action')]
    public function testSiteUserIsRefusedWhateverTheirRights(string $action): void
    {
        Session::$tokenValid = true;
        self::assertRefused($action, self::dispatch($action, 'site', self::user(self::PLUGIN_EDITOR)));
    }

    #[DataProvider('managementActions')]
    #[TestDox('An API request is refused, even from a user who may edit plugins: $action')]
    public function testApiRequestIsRefused(string $action): void
    {
        Session::$tokenValid = true;
        self::assertRefused($action, self::dispatch($action, 'api', self::user(self::PLUGIN_EDITOR)));
    }

    #[DataProvider('managementActions')]
    #[TestDox('An administrator with no rights over plugins is refused: $action')]
    public function testAdministratorWithoutPluginRightsIsRefused(string $action): void
    {
        Session::$tokenValid = true;
        self::assertRefused($action, self::dispatch($action, 'administrator', self::user()));
    }

    /**
     * Rights that open only half the gate.
     *
     * @return array<string, array{0: list<string>}>
     */
    public static function partialRights(): array
    {
        return [
            // Joomla's default Manager group has core.edit site-wide but can't
            // open the plugin manager, so core.edit alone must not be enough.
            'edit only, as a default Manager' => [['core.edit com_plugins']],
            'manage only'                     => [['core.manage com_plugins']],
        ];
    }

    #[DataProvider('partialRights')]
    #[TestDox('An administrator who cannot both open and edit plugins is refused ($_dataName)')]
    public function testPartialPluginRightsAreRefused(array $grants): void
    {
        Session::$tokenValid = true;
        self::assertRefused('removeAllTranslations', self::dispatch('removeAllTranslations', 'administrator', self::user($grants)));
    }

    #[DataProvider('managementActions')]
    #[TestDox('An administrator who may edit plugins gets through, and the token is still checked: $action')]
    public function testAdministratorWhoMayEditPluginsReachesTheAction(string $action): void
    {
        // The token is invalid, so reaching the token check shows the gate let
        // the user through.
        Session::$tokenValid = false;
        $user                = self::user(self::PLUGIN_EDITOR);

        $reply = self::dispatch($action, 'administrator', $user);

        self::assertContains($reply['message'], ['JINVALID_TOKEN', 'Invalid token'], $action . ' must reach its token check: ' . json_encode($reply));
        self::assertSame([['core.manage', 'com_plugins'], ['core.edit', 'com_plugins']], $user->asked, 'The gate asks for both rights on com_plugins');
    }

    #[TestDox('getPassage is not one of these: the tooltip stays with the content plugin')]
    public function testGetPassageIsNotServedHere(): void
    {
        Session::$tokenValid = true;

        self::assertSame(['kind' => 'json', 'message' => 'Unknown action', 'code' => 200], self::dispatch('getPassage', 'administrator', self::user(self::PLUGIN_EDITOR)));
        self::assertSame('JLIB_APPLICATION_ERROR_ACCESS_FORBIDDEN', self::dispatch('getPassage', 'site', self::user(guest: true))['message']);
    }

    #[TestDox('The action list covers both kinds of action')]
    public function testActionListIsNotVacuous(): void
    {
        self::assertSame(['download', 'refresh', 'remove'], TranslationsManagerActions::RESULT_ACTIONS);
        self::assertCount(9, TranslationsManagerActions::JSON_ACTIONS);

        foreach (TranslationsManagerActions::JSON_ACTIONS as $action => $method) {
            self::assertTrue(method_exists(TranslationsManagerActions::class, $method), "$action runs $method, which must exist");
        }
    }

    /**
     * A refusal: a 403 for a result action, forbidden JSON for the others.
     *
     * @param array{kind: string, message: string, code: int} $reply
     */
    private static function assertRefused(string $action, array $reply): void
    {
        if (\in_array($action, TranslationsManagerActions::RESULT_ACTIONS, true)) {
            self::assertSame(['kind' => 'exception', 'message' => 'JLIB_APPLICATION_ERROR_ACCESS_FORBIDDEN', 'code' => 403], $reply, $action);

            return;
        }

        self::assertSame(['kind' => 'json', 'message' => 'JLIB_APPLICATION_ERROR_ACCESS_FORBIDDEN', 'code' => 200], $reply, $action);
    }

    /**
     * A user with the given rights.
     *
     * @param list<string> $grants  "action asset" pairs the user holds
     */
    private static function user(array $grants = [], bool $guest = false): object
    {
        return new class ($grants, $guest) {
            /** @var list<array{0: string, 1: ?string}> */
            public array $asked = [];

            public function __construct(private readonly array $grants, public readonly bool $guest)
            {
            }

            public function authorise(string $action, ?string $asset = null): bool
            {
                $this->asked[] = [$action, $asset];

                return \in_array($action . ' ' . $asset, $this->grants, true);
            }
        };
    }

    /**
     * Run one action and report how it answered.
     *
     * @return array{kind: string, message: string, code: int}
     */
    private static function dispatch(string $action, string $client, ?object $user): array
    {
        $closed = new class ('closed') extends \RuntimeException {};
        $app    = new class ($action, $client, $user, $closed) {
            public function __construct(
                private readonly string $action,
                private readonly string $client,
                private readonly ?object $user,
                private readonly \RuntimeException $closed
            ) {
            }

            public function isClient(string $name): bool
            {
                return $name === $this->client;
            }

            public function getIdentity(): ?object
            {
                return $this->user;
            }

            public function getInput(): object
            {
                return new class ($this->action) {
                    public function __construct(private readonly string $action)
                    {
                    }

                    public function getCmd(string $name, string $default = ''): string
                    {
                        return $name === 'action' ? $this->action : ($name === 'abbreviation' ? 'kjv' : $default);
                    }

                    public function getString(string $name, string $default = ''): string
                    {
                        return $default;
                    }
                };
            }

            public function close($code = 0): void
            {
                throw $this->closed;
            }
        };

        $results = [];
        $thrown  = null;
        ob_start();

        try {
            (new TranslationsManagerActions())->handle($app, $action, static function (array $result) use (&$results): void {
                $results[] = $result;
            });
        } catch (\RuntimeException $e) {
            $thrown = $e;
        } finally {
            $output = (string) ob_get_clean();
        }

        self::assertNotNull($thrown, $action . ' returned without answering: the request must be closed, or refused');

        if ($thrown !== $closed) {
            return ['kind' => 'exception', 'message' => $thrown->getMessage(), 'code' => (int) $thrown->getCode()];
        }

        $reply = json_decode($output, true);
        self::assertIsArray($reply, $action . ' must answer with JSON: ' . $output);

        return ['kind' => 'json', 'message' => (string) ($reply['message'] ?? ''), 'code' => 200];
    }
}
