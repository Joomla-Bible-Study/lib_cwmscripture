<?php

/**
 * The translations panel's API.Bible key: opt-in masking and the "key saved" flag.
 *
 * renderScriptureTab() can withhold the stored key from its input. The script
 * then cannot tell from the input whether a key exists, so the config element
 * carries `data-api-key-saved`, and the script counts a key as present when
 * one is typed OR the flag is "1". Unmasked, the input still carries the key,
 * so the flag changes nothing there, and a page without the attribute leaves
 * the script reading the input alone, as before.
 *
 * @package    CWM.Library.Scripture.Tests
 * @copyright  (C) 2026 CWM Team All rights reserved
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace CWM\Library\Scripture\Tests\Field;

use CWM\Library\Scripture\Field\TranslationsmanagerField;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

/**
 * Covers the key input, the flag, and the script's reading of both.
 *
 * @since  __DEPLOY_VERSION__
 */
class ApiBibleKeySavedFlagTest extends TestCase
{
    /**
     * Call one of the field's private static helpers.
     *
     * @param   string  $method  The method name
     * @param   mixed   ...$args  Its arguments
     *
     * @return  string  What it returned
     *
     * @since   __DEPLOY_VERSION__
     */
    private static function call(string $method, mixed ...$args): string
    {
        return (string) (new \ReflectionMethod(TranslationsmanagerField::class, $method))->invoke(null, ...$args);
    }

    /**
     * The field's source.
     *
     * @return  string
     *
     * @since   __DEPLOY_VERSION__
     */
    private static function field(): string
    {
        return (string) file_get_contents(\dirname(__DIR__, 3) . '/src/Field/TranslationsmanagerField.php');
    }

    /**
     * The script's source.
     *
     * @return  string
     *
     * @since   __DEPLOY_VERSION__
     */
    private static function script(): string
    {
        return (string) file_get_contents(\dirname(__DIR__, 3) . '/build/media_source/js/bible-translations.es6.js');
    }

    /**
     * Unmasked, the input renders exactly the markup it always has.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('unmasked, the key input carries the stored key as before')]
    public function testUnmaskedInputIsUnchanged(): void
    {
        $html = self::call('renderApiBibleKeyInput', 'jform[params]', 'abcd1234wxyz', true, false);

        self::assertSame(
            '<div class="control-group" id="api-bible-key-group">'
            . '<div class="control-label"><label for="jform_params_api_bible_api_key">LIB_CWMSCRIPTURE_APIKEY_LABEL</label></div>'
            . '<div class="controls"><div class="input-group">'
            . '<input type="password" name="jform[params][api_bible_api_key]" id="jform_params_api_bible_api_key" '
            . 'value="abcd1234wxyz" placeholder="' . str_repeat("\u{2022}", 20) . 'wxyz" class="form-control" />'
            . '<button type="button" class="btn btn-secondary" id="jform_params_api_key_toggle" aria-label="Toggle visibility">'
            . '<span class="icon-eye" aria-hidden="true"></span></button>'
            . '</div>'
            . '<div class="form-text">LIB_CWMSCRIPTURE_APIKEY_DESC</div>'
            . '</div></div>',
            $html
        );

        self::assertStringContainsString(
            ' style="display:none;"',
            self::call('renderApiBibleKeyInput', 'jform[params]', '', false, false)
        );
    }

    /**
     * Masked, the input is empty, hints that a key is saved, and offers Clear.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('masked, the key input withholds the stored key and offers a Clear tick')]
    public function testMaskedInputWithholdsTheKey(): void
    {
        $html = self::call('renderApiBibleKeyInput', 'jform[params]', 'abcd1234wxyz', true, true);

        self::assertStringNotContainsString('abcd1234wxyz', $html);
        self::assertStringNotContainsString('wxyz', $html);
        self::assertStringContainsString('value=""', $html);
        self::assertStringContainsString('placeholder="LIB_CWMSCRIPTURE_APIKEY_SAVED"', $html);
        self::assertStringContainsString('name="jform[params][api_bible_api_key_clear]"', $html);
        self::assertStringContainsString('LIB_CWMSCRIPTURE_APIKEY_CLEAR', $html);

        $empty = self::call('renderApiBibleKeyInput', 'jform[params]', '', true, true);

        self::assertStringContainsString('placeholder=""', $empty);
        self::assertStringNotContainsString('_clear', $empty);
    }

    /**
     * Masking is opt-in: renderScriptureTab() masks nothing by default.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('renderScriptureTab() masks only when asked to')]
    public function testMaskingIsOptIn(): void
    {
        $parameters = (new \ReflectionMethod(TranslationsmanagerField::class, 'renderScriptureTab'))->getParameters();

        self::assertCount(2, $parameters);
        self::assertSame('maskApiKey', $parameters[1]->getName());
        self::assertFalse($parameters[1]->getDefaultValue());
        self::assertStringContainsString(
            'self::renderApiBibleKeyInput($fieldPrefix, $apiBibleKey, $providerApiBible !== 0, $maskApiKey)',
            self::field()
        );
    }

    /**
     * The config element carries the flag, "1" only when a key is stored.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('the config element carries data-api-key-saved from the stored key')]
    public function testConfigElementCarriesTheFlag(): void
    {
        self::assertSame('1', self::call('apiKeySavedFlag', 'abcd1234wxyz'));
        self::assertSame('0', self::call('apiKeySavedFlag', ''));
        self::assertSame('0', self::call('apiKeySavedFlag', '   '));

        self::assertMatchesRegularExpression(
            '/id="bible-translations-config".*\R\s*\. \' data-ajax-url="[^\n]*\R\s*\. \' data-api-key-saved="\' \. self::apiKeySavedFlag\(\$apiBibleKey\)/',
            self::field()
        );
    }

    /**
     * The script counts a typed key or the flag, and nothing else.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('the script treats API.Bible as usable when a key is typed or the flag is 1')]
    public function testScriptReadsTypedKeyOrFlag(): void
    {
        $script = self::script();

        self::assertStringContainsString(
            "const typedApiKey = apiKeyInput ? apiKeyInput.value.trim() !== '' : false;",
            $script
        );
        // Strict "1": a page without the attribute reads undefined, so only the
        // input counts there, exactly as before the flag existed.
        self::assertStringContainsString("config.dataset.apiKeySaved === '1'", $script);
        self::assertStringContainsString('const hasApiKey = typedApiKey || savedApiKey;', $script);
        self::assertStringContainsString('if (!isGdprEnabled && apiBibleOn && hasApiKey)', $script);
    }

    /**
     * Sync sends a typed key and otherwise nothing; the server uses the stored one.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('sync sends only a typed key, leaving the server to use the stored key')]
    public function testSyncSendsOnlyATypedKey(): void
    {
        self::assertStringContainsString("liveKey ? { api_key: liveKey } : {},", self::script());

        $actions = (string) file_get_contents(\dirname(__DIR__, 3) . '/src/Ajax/TranslationsManagerActions.php');

        self::assertStringContainsString(
            "\$apiKey  = !empty(\$liveKey) ? \$liveKey : (string) \$this->params()->get('api_bible_api_key', '');",
            $actions
        );
    }
}
