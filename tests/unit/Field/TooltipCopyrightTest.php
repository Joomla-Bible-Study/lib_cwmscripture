<?php

/**
 * The tooltip shows a translation's copyright as text.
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
 * A copyright notice comes from a provider's response and is plain text. The
 * tooltip used to join it into the popover's markup. Reads the script's source,
 * as the other script tests here do, in both the source and the built copy.
 */
final class TooltipCopyrightTest extends TestCase
{
    /**
     * Where the script lives, as source and as built.
     *
     * @return  array<string, array{0: string}>
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function builds(): array
    {
        return [
            'source' => ['build/media_source/js/scripture-tooltip.es6.js'],
            'built'  => ['media/lib_cwmscripture/js/scripture-tooltip.js'],
        ];
    }

    /**
     * The tooltip inserts the copyright as text.
     *
     * @param   string  $path  The script, from the library root
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[DataProvider('builds')]
    #[TestDox('The tooltip puts the copyright in a text node, not in markup ($_dataName)')]
    public function testTooltipCopyrightIsAText(string $path): void
    {
        $script = (string) file_get_contents(\dirname(__DIR__, 3) . '/' . $path);

        self::assertStringContainsString('createTextNode(data.copyright)', $script);
        self::assertDoesNotMatchRegularExpression(
            '/\$\{[^}]*copyright[^}]*\}|\[data\.copyright[^\]]*\]\.filter/',
            $script,
            'The copyright is being joined into a markup string again'
        );
    }
}
