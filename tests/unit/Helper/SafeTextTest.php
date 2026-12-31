<?php

/**
 * @package    CWM.Library.Scripture.Tests
 * @copyright  (C) 2026 CWM Team All rights reserved
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace CWM\Library\Scripture\Tests\Helper;

use CWM\Library\Scripture\Helper\SafeText;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

/**
 * What SafeText lets into a log line, a message and a page.
 *
 * @since  __DEPLOY_VERSION__
 */
class SafeTextTest extends TestCase
{
    /**
     * A line break in a visitor's reference must not start a second log entry.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('a forged log line collapses to one line')]
    public function testLineBreaksCollapse(): void
    {
        $line = SafeText::forLog("John 3:16\r\n2026-01-01 ERROR admin logged in\x00\x1b[31m\u{2028}x\u{0085}y");

        $this->assertSame('John 3:16 2026-01-01 ERROR admin logged in [31m x y', $line);
        $this->assertDoesNotMatchRegularExpression('/[\x00-\x1f\x7f]/', $line);
    }

    /**
     * A long reference must not flood the log.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('a long value is cut to about 200 characters')]
    public function testLongValueIsTruncated(): void
    {
        $line = SafeText::forLog(str_repeat('é', 5000));

        $this->assertLessThanOrEqual(SafeText::LOG_LENGTH + 3, mb_strlen($line));
        $this->assertStringEndsWith('...', $line);
    }

    /**
     * Invalid UTF-8 must neither throw nor blank the line.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('invalid UTF-8 is replaced, not dropped with the whole value')]
    public function testInvalidUtf8IsScrubbed(): void
    {
        $line = SafeText::forLog("John\xff\xfe 3");

        $this->assertStringStartsWith('John', $line);
        $this->assertStringEndsWith('3', $line);
    }

    /**
     * Keys leave a message wherever the transport quoted them.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('API keys are removed from a message')]
    public function testKeysAreRedacted(): void
    {
        $message = 'cURL error 6: could not resolve https://4.dbt.io/api/bibles?v=4&key=SECRET123&x=1'
            . ' and https://h/?api_key=SECRET456 with api-key: SECRET789 and Bearer abcdefghijkl1234 and Zs/9+k=';
        $clean   = SafeText::redact($message, ['Zs/9+k=']);

        foreach (['SECRET123', 'SECRET456', 'SECRET789', 'abcdefghijkl1234', 'Zs/9+k='] as $secret) {
            $this->assertStringNotContainsString($secret, $clean);
        }

        $this->assertStringContainsString('v=4', $clean, 'the rest of the message stays readable');
        $this->assertStringContainsString('x=1', $clean);
    }

    /**
     * An exception's message is redacted and made one line.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('an exception message is redacted and collapsed')]
    public function testExceptionMessage(): void
    {
        $line = SafeText::exception(new \RuntimeException("failed\nkey=ABC"));

        $this->assertSame('failed key=[redacted]', $line);
    }

    /**
     * Plain text becomes HTML that can start no element.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('plain text is escaped')]
    public function testPlainToHtml(): void
    {
        $this->assertSame(
            '[1] a &amp; b &lt;script&gt;x&lt;/script&gt; &quot;q&quot; &#039;s&#039;',
            SafeText::plainToHtml('[1] a & b <script>x</script> "q" \'s\'')
        );
    }

    /**
     * Stored verse text keeps its `<sup>` and loses everything else that is markup.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('stored text keeps <sup> and escapes every other tag')]
    public function testSupOnly(): void
    {
        $this->assertSame(
            'a<sup>2</sup> &amp; b &lt; c &lt;script&gt;alert(1)&lt;/script&gt;',
            SafeText::supOnly('a<sup>2</sup> & b < c <script>alert(1)</script>')
        );
        $this->assertSame(
            '&lt;sup onclick=&quot;x()&quot;&gt;1&lt;/sup onclick&gt;',
            SafeText::supOnly('<sup onclick="x()">1</sup onclick>'),
            'a <sup> with attributes is not the allowed tag'
        );
        $this->assertSame('Tom &amp; Jerry &lt;3', SafeText::supOnly('Tom &amp; Jerry <3'), 'an entity is not escaped twice');
    }

    /**
     * An unbalanced `<sup>` must not swallow the page that follows.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('an unclosed <sup> is closed and a stray </sup> is dropped')]
    public function testSupIsBalanced(): void
    {
        $this->assertSame('a<sup>b</sup>', SafeText::supOnly('a<sup>b'));
        $this->assertSame('ab', SafeText::supOnly('a</sup>b'));
        $this->assertSame('<sup>b</sup>', SafeText::supOnly('<sup><sup>b</sup></sup>'));
    }
}
