<?php

/**
 * Which installed plugin is the CWM Scripture content plugin.
 *
 * @package    CWM.Library.Scripture.Tests
 * @copyright  (C) 2026 CWM Team All rights reserved
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace CWM\Library\Scripture\Tests\Helper;

use CWM\Library\Scripture\Helper\ScriptureContentPlugin;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

/**
 * The plugin's current element wins, and the earlier element counts only for
 * a CWM build.
 *
 * @since  __DEPLOY_VERSION__
 */
final class ScriptureContentPluginTest extends TestCase
{
    /**
     * An `#__extensions` row for a content plugin.
     *
     * @param   string  $element    The element
     * @param   string  $namespace  The namespace its manifest declares
     *
     * @return  array<string, mixed>
     *
     * @since   __DEPLOY_VERSION__
     */
    private static function row(string $element, string $namespace): array
    {
        return ['element' => $element, 'enabled' => 1, 'params' => '{}', 'manifest_cache' => json_encode(['namespace' => $namespace])];
    }

    /**
     * The current element is chosen over the earlier one.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('the current element wins over the earlier one')]
    public function testCurrentElementWins(): void
    {
        $chosen = ScriptureContentPlugin::choose([
            self::row('scripturelinks', 'CWM\\Plugin\\Content\\ScriptureLinks'),
            self::row('cwmscripture', 'CWM\\Plugin\\Content\\Cwmscripture'),
        ]);

        $this->assertSame('cwmscripture', $chosen['element'] ?? null);
    }

    /**
     * Our build under the earlier element is still found.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('our build under the earlier element is found')]
    public function testOurEarlierBuildIsFound(): void
    {
        $chosen = ScriptureContentPlugin::choose([self::row('scripturelinks', 'CWM\\Plugin\\Content\\ScriptureLinks')]);

        $this->assertSame('scripturelinks', $chosen['element'] ?? null);
    }

    /**
     * Another extension's plugin under the earlier element is never taken.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('another extension under the earlier element is ignored')]
    public function testAnotherExtensionIsIgnored(): void
    {
        $this->assertNull(ScriptureContentPlugin::choose([self::row('scripturelinks', 'Joomla\\Plugin\\Content\\ScriptureLinks')]));
        $this->assertNull(ScriptureContentPlugin::choose([['element' => 'scripturelinks', 'manifest_cache' => '']]));
        $this->assertNull(ScriptureContentPlugin::choose([]));
    }

    /**
     * Only a manifest cache naming a CWM namespace is ours.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('only a CWM namespace is ours')]
    public function testIsOurs(): void
    {
        $this->assertTrue(ScriptureContentPlugin::isOurs('{"namespace":"CWM\\\\Plugin\\\\Content\\\\ScriptureLinks"}'));
        $this->assertTrue(ScriptureContentPlugin::isOurs('{"namespace":"\\\\CWM\\\\Plugin\\\\Content\\\\Cwmscripture"}'));
        $this->assertFalse(ScriptureContentPlugin::isOurs('{"namespace":"Joomla\\\\Plugin\\\\Content\\\\ScriptureLinks"}'));
        $this->assertFalse(ScriptureContentPlugin::isOurs('{"namespace":"CWMX\\\\Other"}'));
        $this->assertFalse(ScriptureContentPlugin::isOurs('{}'));
        $this->assertFalse(ScriptureContentPlugin::isOurs('not json'));
    }
}
