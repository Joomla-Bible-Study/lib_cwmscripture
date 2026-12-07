<?php

/**
 * Language folders must use the tags Joomla's language packs install.
 *
 * Joomla reads an extension's language file only from the folder named for the
 * active language tag, then falls back to en-GB. A folder under a tag no Joomla
 * pack uses is shipped and never read: Norwegian sat in no-NO, while Joomla's
 * Norwegian (Bokmål) pack is nb-NO, so Norwegian sites saw English.
 *
 * @package    CWM.Library.Scripture.Tests
 * @copyright  (C) 2026 CWM Team All rights reserved
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace CWM\Library\Scripture\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Guards the language folder names and the file names inside them.
 *
 * @since  __DEPLOY_VERSION__
 */
class LanguageTagTest extends TestCase
{
    /**
     * Tags no Joomla language pack uses, each with the tag that pack does use.
     *
     * @var array<string, string>
     * @since __DEPLOY_VERSION__
     */
    private const array UNPUBLISHED_TAGS = [
        'no-NO' => 'nb-NO',
    ];

    /**
     * Repository root.
     *
     * @return  string  Absolute path
     *
     * @since   __DEPLOY_VERSION__
     */
    private static function root(): string
    {
        return \dirname(__DIR__, 2);
    }

    /**
     * One case per shipped language folder.
     *
     * @return  array<string, array{0: string}>  Folder tag, keyed by itself
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function languageFolderProvider(): array
    {
        $cases = [];

        foreach (glob(self::root() . '/language/*', GLOB_ONLYDIR) ?: [] as $folder) {
            $cases[basename($folder)] = [basename($folder)];
        }

        self::assertArrayHasKey('en-GB', $cases, 'No en-GB folder found: has the language directory moved?');

        return $cases;
    }

    /**
     * A folder named for a tag no Joomla pack uses is never read.
     *
     * @param   string  $tag  Language folder name
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[DataProvider('languageFolderProvider')]
    public function testFolderUsesATagJoomlaInstalls(string $tag): void
    {
        $this->assertArrayNotHasKey(
            $tag,
            self::UNPUBLISHED_TAGS,
            "language/$tag is never loaded: Joomla's pack for this language is "
            . (self::UNPUBLISHED_TAGS[$tag] ?? '') . '.'
        );
    }

    /**
     * Each file carries its folder's tag, so a rename can't stop halfway.
     *
     * Joomla looks for "<tag>.lib_cwmscripture.ini" inside the tag's folder; a
     * file still prefixed with the old tag is in the right place and never read.
     *
     * @param   string  $tag  Language folder name
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[DataProvider('languageFolderProvider')]
    public function testEveryFileCarriesItsFolderTag(string $tag): void
    {
        $files = array_map('basename', glob(self::root() . "/language/$tag/*.ini") ?: []);

        $this->assertNotSame([], $files, "language/$tag has no .ini files.");

        foreach ($files as $file) {
            $this->assertStringStartsWith("$tag.", $file, "language/$tag/$file is named for another tag.");
        }
    }
}
