<?php

/**
 * Which plugin the translations manager posts to, and which one its warning
 * names when neither is serving.
 *
 * @package    CWM.Library.Scripture.Tests
 * @copyright  (C) 2026 CWM Team All rights reserved
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace CWM\Library\Scripture\Tests\Field;

use CWM\Library\Scripture\Field\TranslationsmanagerField;
use CWM\Library\Scripture\Helper\ScriptureContentPlugin;
use Joomla\CMS\Plugin\PluginHelper;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

/**
 * The field's endpoint follows what is installed and enabled.
 *
 * Each test runs in its own process: whether the system plugin's class exists
 * is part of what is tested, and a class can't be unloaded.
 */
final class TranslationsEndpointChoiceTest extends TestCase
{
    private const SYSTEM_URL  = 'index.php?option=com_ajax&plugin=cwmscripture&group=system&format=json&action=';
    private const CONTENT_URL = 'index.php?option=com_ajax&plugin=scripturelinks&group=content&format=json&action=';

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    #[TestDox('With a system plugin that predates the actions, the content plugin serves them and the warning names it')]
    public function testAnOlderSystemPluginLeavesTheContentPluginServing(): void
    {
        self::installContentPlugin('scripturelinks', 'CWM\\Plugin\\Content\\ScriptureLinks');
        PluginHelper::$enabled = ['system/cwmscripture', 'content/scripturelinks'];
        self::assertSame(self::CONTENT_URL, self::call('ajaxUrl'));
        self::assertTrue(self::call('endpointIsServed'));

        PluginHelper::$enabled = ['system/cwmscripture'];
        self::assertFalse(self::call('endpointIsServed'), 'An enabled system plugin without the actions serves nothing');
        self::assertSame('LIB_CWMSCRIPTURE_TRANSLATIONS_ENDPOINT_UNAVAILABLE', self::call('unavailableMessage'));
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    #[TestDox('With a system plugin that hosts the actions, it serves them while enabled, and the warning names it')]
    public function testASystemPluginThatHostsTheActionsServesThem(): void
    {
        require_once \dirname(__DIR__, 2) . '/fixtures/SystemPluginHostingActions.php';
        self::installContentPlugin('scripturelinks', 'CWM\\Plugin\\Content\\ScriptureLinks');

        PluginHelper::$enabled = ['system/cwmscripture'];
        self::assertSame(self::SYSTEM_URL, self::call('ajaxUrl'), 'The content plugin is off, and the panel still works');
        self::assertTrue(self::call('endpointIsServed'));

        PluginHelper::$enabled = ['system/cwmscripture', 'content/scripturelinks'];
        self::assertSame(self::SYSTEM_URL, self::call('ajaxUrl'), 'The system plugin is preferred');

        PluginHelper::$enabled = ['content/scripturelinks'];
        self::assertSame(self::CONTENT_URL, self::call('ajaxUrl'), 'A disabled system plugin answers nothing, so the content plugin serves');
        self::assertTrue(self::call('endpointIsServed'));

        PluginHelper::$enabled = [];
        self::assertFalse(self::call('endpointIsServed'));
        self::assertSame('LIB_CWMSCRIPTURE_TRANSLATIONS_ENDPOINT_UNAVAILABLE_SYSTEM', self::call('unavailableMessage'));
    }

    /**
     * The content plugin under its current element never hosts the actions,
     * so the panel posts to the system plugin.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    #[TestDox('The content plugin under its current element leaves the actions to the system plugin')]
    public function testTheRenamedContentPluginNeverServes(): void
    {
        self::installContentPlugin('cwmscripture', 'CWM\\Plugin\\Content\\Cwmscripture');

        PluginHelper::$enabled = ['system/cwmscripture', 'content/cwmscripture'];
        self::assertSame(self::SYSTEM_URL, self::call('ajaxUrl'));
        self::assertFalse(self::call('endpointIsServed'), 'A system plugin without the actions serves nothing');
    }

    /**
     * Another extension's plugin under the earlier element is not ours, so the
     * panel never posts to it.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    #[TestDox('Another extension under the earlier element is never posted to')]
    public function testAnotherExtensionsPluginIsNeverPostedTo(): void
    {
        self::installContentPlugin('scripturelinks', 'Joomla\\Plugin\\Content\\ScriptureLinks');

        PluginHelper::$enabled = ['content/scripturelinks'];
        self::assertSame(self::SYSTEM_URL, self::call('ajaxUrl'));
        self::assertFalse(self::call('endpointIsServed'));
    }

    #[TestDox('Both warnings are in the en-GB language file')]
    public function testBothWarningsAreTranslated(): void
    {
        $ini = (string) file_get_contents(\dirname(__DIR__, 3) . '/language/en-GB/en-GB.lib_cwmscripture.ini');

        self::assertStringContainsString("\nLIB_CWMSCRIPTURE_TRANSLATIONS_ENDPOINT_UNAVAILABLE=", $ini);
        self::assertStringContainsString("\nLIB_CWMSCRIPTURE_TRANSLATIONS_ENDPOINT_UNAVAILABLE_SYSTEM=", $ini);
    }

    /**
     * Stand in for the content plugin's `#__extensions` row.
     *
     * @param   string  $element    The plugin's element
     * @param   string  $namespace  The namespace its manifest declares
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    private static function installContentPlugin(string $element, string $namespace): void
    {
        $row = ScriptureContentPlugin::choose([[
            'element'        => $element,
            'enabled'        => 1,
            'params'         => '{}',
            'manifest_cache' => json_encode(['namespace' => $namespace]),
        ]]);

        (new \ReflectionProperty(ScriptureContentPlugin::class, 'row'))->setValue(null, $row ?? false);
    }

    /**
     * Call one of the field's private static helpers.
     */
    private static function call(string $method): mixed
    {
        return (new \ReflectionMethod(TranslationsmanagerField::class, $method))->invoke(null);
    }
}
