<?php

/**
 * ApiKeyField's opt-in masking.
 *
 * A field declared with `masked="true"` renders empty with a "value saved"
 * hint and a Clear tick named `<field name>_clear`. A field without the
 * attribute renders exactly as before, and a subclass that does its own
 * masking (the shape Proclaim's wrapper has shipped since 10.7.21) gets one
 * Clear tick, not two.
 *
 * Renders against the PasswordField stub in tests/bootstrap.php.
 *
 * @package    CWM.Library.Scripture.Tests
 * @copyright  (C) 2026 CWM Team All rights reserved
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace CWM\Library\Scripture\Tests\Field;

use CWM\Library\Scripture\Field\ApiKeyField;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

/**
 * Renders ApiKeyField masked, unmasked and subclassed.
 *
 * @since  __DEPLOY_VERSION__
 */
class ApiKeyFieldMaskingTest extends TestCase
{
    /**
     * Render a field from its XML with a stored value.
     *
     * @param   ApiKeyField  $field  The field to set up
     * @param   string       $xml    The field's XML
     * @param   string       $value  The stored value
     *
     * @return  string  The rendered input
     *
     * @since   __DEPLOY_VERSION__
     */
    private static function render(ApiKeyField $field, string $xml, string $value): string
    {
        $field->setup(new \SimpleXMLElement($xml), $value, 'params');

        return (string) (new \ReflectionMethod($field, 'getInput'))->invoke($field);
    }

    /**
     * A masked field with a stored value renders no value, a hint and a Clear tick.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('a masked field withholds the stored value and offers a Clear tick')]
    public function testMaskedFieldWithholdsTheValue(): void
    {
        $html = self::render(
            new ApiKeyField(),
            '<field name="ai_api_key" type="ApiKey" masked="true"/>',
            'sk-secret-1234'
        );

        self::assertStringNotContainsString('sk-secret-1234', $html);
        self::assertStringContainsString('value=""', $html);
        self::assertStringContainsString('placeholder="LIB_CWMSCRIPTURE_APIKEY_SAVED"', $html);
        self::assertStringContainsString('name="jform[params][ai_api_key_clear]"', $html);
        self::assertStringContainsString('id="jform_params_ai_api_key_clear"', $html);
        self::assertStringContainsString('LIB_CWMSCRIPTURE_APIKEY_CLEAR', $html);
        self::assertSame('_clear', ApiKeyField::CLEAR_SUFFIX);
    }

    /**
     * A masked field with nothing stored has no hint and no Clear tick.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('a masked field with nothing stored shows no hint and no Clear tick')]
    public function testMaskedFieldWithNothingStored(): void
    {
        $html = self::render(new ApiKeyField(), '<field name="ai_api_key" type="ApiKey" masked="true"/>', '');

        self::assertStringContainsString('placeholder=""', $html);
        self::assertStringNotContainsString('_clear', $html);
    }

    /**
     * Without masked="true" the field renders exactly what PasswordField renders.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('an unmasked field renders the stored value exactly as before')]
    public function testUnmaskedFieldIsUnchanged(): void
    {
        $html = self::render(new ApiKeyField(), '<field name="ai_api_key" type="ApiKey"/>', 'sk-secret-1234');

        self::assertSame(
            '<input type="password" name="jform[params][ai_api_key]" id="jform_params_ai_api_key"'
            . ' value="sk-secret-1234" placeholder="">',
            $html
        );

        $html = self::render(new ApiKeyField(), '<field name="ai_api_key" type="ApiKey" masked="false"/>', 'sk-secret-1234');

        self::assertStringContainsString('value="sk-secret-1234"', $html);
        self::assertStringNotContainsString('_clear', $html);
    }

    /**
     * A subclass that masks on its own, as Proclaim's wrapper does, gets one tick.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('a subclass that masks on its own renders one Clear tick and its own hint')]
    public function testSubclassThatMasksItselfIsLeftAlone(): void
    {
        $field = new class () extends ApiKeyField {
            /**
             * Layout data, masked the way the subclass does it.
             *
             * @return  array
             *
             * @since   __DEPLOY_VERSION__
             */
            protected function getLayoutData()
            {
                $data = parent::getLayoutData();

                if ($this->isMasked()) {
                    if ((string) ($data['value'] ?? '') !== '') {
                        $data['hint'] = 'SUBCLASS_SAVED';
                    }

                    $data['value'] = '';
                }

                return $data;
            }

            /**
             * The input, with the subclass's own Clear tick.
             *
             * @return  string
             *
             * @since   __DEPLOY_VERSION__
             */
            protected function getInput()
            {
                $html = parent::getInput();

                if (!$this->isMasked() || (string) $this->value === '') {
                    return $html;
                }

                return $html . '<input type="checkbox" name="' . substr($this->name, 0, -1) . '_clear]" value="1">';
            }
        };

        $html = self::render($field, '<field name="ai_api_key" type="ApiKey" masked="true"/>', 'sk-secret-1234');

        self::assertSame(1, substr_count($html, 'type="checkbox"'));
        self::assertStringContainsString('placeholder="SUBCLASS_SAVED"', $html);
        self::assertStringNotContainsString('LIB_CWMSCRIPTURE_APIKEY', $html);
        self::assertStringNotContainsString('sk-secret-1234', $html);
    }

    /**
     * The class under test is this checkout's, not one reached through a symlink.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('the field under test is loaded from this checkout')]
    public function testLoadsThisCheckoutsField(): void
    {
        self::assertSame(
            realpath(\dirname(__DIR__, 3) . '/src/Field/ApiKeyField.php'),
            realpath((string) (new \ReflectionClass(ApiKeyField::class))->getFileName())
        );
    }
}
