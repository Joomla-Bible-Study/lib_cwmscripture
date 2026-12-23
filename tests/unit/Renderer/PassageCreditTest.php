<?php

/**
 * API.Bible passages credit API.Bible, with a link, next to the copyright.
 *
 * API.Bible's terms require apps on its free Starter plan to show a visible
 * citation and link to API.Bible. The provider marks its passages with the
 * credit, and the renderer shows it inside the copyright block; passages from
 * other sources render as before.
 *
 * @package    Lib_cwmscripture.Tests
 * @copyright  (C) 2026 CWM Team All rights reserved
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 *
 * @since  1.1.34
 */

namespace CWM\Library\Scripture\Tests\Renderer;

use CWM\Library\Scripture\Bible\BiblePassageResult;
use CWM\Library\Scripture\Bible\Provider\ApiBibleProvider;
use CWM\Library\Scripture\Renderer\ScriptureRenderer;
use Joomla\CMS\Language\Text;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

/**
 * The credit is added by API.Bible alone and rendered in the copyright block.
 *
 * @since  1.1.34
 */
class PassageCreditTest extends TestCase
{
    /**
     * Clear any language strings a test set.
     *
     * @return  void
     *
     * @since   1.1.34
     */
    protected function tearDown(): void
    {
        Text::$strings = [];

        parent::tearDown();
    }

    /**
     * Run ApiBibleProvider's credited() on a passage.
     *
     * @param   BiblePassageResult  $result  The passage.
     *
     * @return  BiblePassageResult  The same passage.
     *
     * @since   1.1.34
     */
    private function credit(BiblePassageResult $result): BiblePassageResult
    {
        return (new \ReflectionMethod(ApiBibleProvider::class, 'credited'))
            ->invoke(new ApiBibleProvider('key'), $result);
    }

    /**
     * An API.Bible passage with text carries the credit.
     *
     * @return  void
     *
     * @since   1.1.34
     */
    #[TestDox('API.Bible passages are credited to API.Bible')]
    public function testApiBiblePassageIsCredited(): void
    {
        $result = $this->credit(new BiblePassageResult(text: 'For God so loved the world'));

        $this->assertTrue($result->hasCredit());
        $this->assertSame('API.Bible', $result->creditName);
        $this->assertSame('https://api.bible', $result->creditUrl);
    }

    /**
     * An empty result, such as a failed lookup, has no credit.
     *
     * @return  void
     *
     * @since   1.1.34
     */
    #[TestDox('A failed API.Bible lookup carries no credit')]
    public function testEmptyResultIsNotCredited(): void
    {
        $this->assertFalse($this->credit(new BiblePassageResult())->hasCredit());
    }

    /**
     * Without a key the provider returns no text, and so no credit.
     *
     * @return  void
     *
     * @since   1.1.34
     */
    #[TestDox('getPassage() without a key returns no credit')]
    public function testNoKeyMeansNoCredit(): void
    {
        $this->assertFalse((new ApiBibleProvider())->getPassage('John 3:16', 'KJV')->hasCredit());
    }

    /**
     * The credit sits in the copyright block, after the copyright, linked.
     *
     * @return  void
     *
     * @since   1.1.34
     */
    #[TestDox('The copyright block shows the copyright, then the linked credit')]
    public function testCopyrightAndCreditRenderTogether(): void
    {
        $result = $this->credit(new BiblePassageResult(text: 'Text', copyright: 'Public Domain'));

        $this->assertSame(
            '<div class="scripture-copyright">Public Domain <span class="scripture-credit">Scripture provided by '
            . '<a href="https://api.bible" target="_blank" rel="noopener">API.Bible</a></span></div>',
            ScriptureRenderer::copyrightHtml($result)
        );
    }

    /**
     * A credited passage without a copyright line still shows the credit.
     *
     * @return  void
     *
     * @since   1.1.34
     */
    #[TestDox('The credit shows even without a copyright line')]
    public function testCreditWithoutCopyright(): void
    {
        $html = ScriptureRenderer::copyrightHtml($this->credit(new BiblePassageResult(text: 'Text')));

        $this->assertStringStartsWith('<div class="scripture-copyright"><span class="scripture-credit">', $html);
    }

    /**
     * Other sources render the copyright as before, escaped, with no credit.
     *
     * @return  void
     *
     * @since   1.1.34
     */
    #[TestDox('Passages from other sources keep the plain copyright line')]
    public function testOtherSourcesAreUnchanged(): void
    {
        $result = new BiblePassageResult(text: 'Text', copyright: 'A & B <Bible>');

        $this->assertSame(
            '<div class="scripture-copyright">A &amp; B &lt;Bible&gt;</div>',
            ScriptureRenderer::copyrightHtml($result)
        );
        $this->assertSame('', ScriptureRenderer::copyrightHtml(new BiblePassageResult(text: 'Text')));
    }

    /**
     * A translation of the credit is used when the language is loaded.
     *
     * @return  void
     *
     * @since   1.1.34
     */
    #[TestDox('The credit uses the translated string when one is loaded')]
    public function testCreditIsTranslatable(): void
    {
        Text::$strings['LIB_CWMSCRIPTURE_PROVIDED_BY'] = 'Bibeltext von %s';

        $html = ScriptureRenderer::creditHtml($this->credit(new BiblePassageResult(text: 'Text')));

        $this->assertStringContainsString('Bibeltext von <a href="https://api.bible"', $html);
    }
}
