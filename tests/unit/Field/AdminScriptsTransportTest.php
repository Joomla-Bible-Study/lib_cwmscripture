<?php

/**
 * The translations manager script keeps its token and API key out of URLs.
 *
 * @package    CWM.Library.Scripture.Tests
 * @copyright  (C) 2026 CWM Team All rights reserved
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace CWM\Library\Scripture\Tests\Field;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

/**
 * Reads the scripts' source, as the other script tests here do: there is no
 * browser in this suite. Each rule is checked in the source under
 * `build/media_source` and in the built copy that is committed, so a change
 * that was not rebuilt fails.
 */
final class AdminScriptsTransportTest extends TestCase
{
    /**
     * Where each script lives, as source and as built.
     *
     * @return  array<string, array{0: string}>
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function builds(): array
    {
        return [
            'source' => ['build/media_source/js/%s.es6.js'],
            'built'  => ['media/lib_cwmscripture/js/%s.js'],
        ];
    }

    /**
     * A script's text.
     *
     * @param   string  $pattern  Path with the script name as %s
     * @param   string  $name     The script's name
     *
     * @return  string
     *
     * @since   __DEPLOY_VERSION__
     */
    private static function script(string $pattern, string $name): string
    {
        return (string) file_get_contents(\dirname(__DIR__, 3) . '/' . sprintf($pattern, $name));
    }

    /**
     * Only the read-only actions put the token in the URL.
     *
     * @param   string  $pattern  Path with the script name as %s
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[DataProvider('builds')]
    #[TestDox('Only getStatus and getTranslations carry the token in the URL ($_dataName)')]
    public function testOnlyReadsCarryTheTokenInTheUrl(string $pattern): void
    {
        $script = self::script($pattern, 'bible-translations');

        preg_match_all('/\$\{baseUrl\}(\w+)&\$\{token\}=1/', $script, $matches);

        $inUrl = array_unique($matches[1]);
        sort($inUrl);

        self::assertSame(
            ['getStatus', 'getTranslations'],
            $inUrl,
            'An action that changes something is still sent with its token in a GET URL'
        );
    }

    /**
     * Every changing action is posted.
     *
     * @param   string  $pattern  Path with the script name as %s
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[DataProvider('builds')]
    #[TestDox('Every changing action is sent by POST ($_dataName)')]
    public function testChangingActionsArePosted(string $pattern): void
    {
        $script = self::script($pattern, 'bible-translations');

        self::assertStringContainsString("method: 'POST'", $script);

        preg_match_all("/postAction\\(\\s*'(\\w+)'/", $script, $matches);

        $posted = array_unique($matches[1]);
        sort($posted);

        self::assertSame(
            [
                'cleanupProvider',
                'downloadTranslation',
                'removeAllTranslations',
                'removeTranslation',
                'syncApiBible',
                'updateAllTranslations',
            ],
            $posted
        );
    }

    /**
     * The API key never goes in a URL.
     *
     * @param   string  $pattern  Path with the script name as %s
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[DataProvider('builds')]
    #[TestDox('The API key is sent in the POST body, never the URL ($_dataName)')]
    public function testTheKeyIsNotInTheUrl(string $pattern): void
    {
        $script = self::script($pattern, 'bible-translations');

        self::assertStringNotContainsString('&api_key=', $script);
        self::assertStringNotContainsString('keyParam', $script);
        self::assertMatchesRegularExpression('/api_key:\s*liveKey/', $script, 'The live key must be a body field');
    }
}
