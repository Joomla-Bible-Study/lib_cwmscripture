<?php

/**
 * Part of CWM Scripture Library
 *
 * @package    CWM.Library.Scripture
 * @copyright  (C) 2026 CWM Team All rights reserved
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 * @link       https://www.christianwebministries.org
 */

namespace CWM\Library\Scripture\Field;

use Joomla\CMS\Factory;
use Joomla\CMS\Form\Field\PasswordField;
use Joomla\CMS\Language\Text;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * API Key Field - masked text input with reveal toggle
 *
 * Extends core's PasswordField rather than hand-building a masked input: the
 * same visible result (dots + an eye-toggle button), but with an accessible,
 * translated label (JSHOWPASSWORD/JHIDEPASSWORD in a visually-hidden span,
 * not a hardcoded English aria-label) and the toggle wired through core's
 * own asset-managed `field.passwordview` script instead of an inline script
 * tag duplicated on every field instance.
 *
 * With `masked="true"` the stored value never reaches the page: the input
 * renders empty with a hint that a value is saved, and a Clear tick named
 * `<field name>_clear` lets the user empty it. The form's model must keep the
 * stored value when the field arrives blank and empty it when the tick is set.
 * Without the attribute the field renders exactly as before.
 *
 * @since  1.1.0
 */
class ApiKeyField extends PasswordField
{
    /**
     * The form field type.
     *
     * @var    string
     * @since  1.1.0
     */
    protected $type = 'ApiKey';

    /**
     * Suffix of the Clear tick's name, appended to the field's own name.
     *
     * @var    string
     * @since  __DEPLOY_VERSION__
     */
    public const CLEAR_SUFFIX = '_clear';

    /**
     * Method to attach a Form object to the field.
     *
     * @param   \SimpleXMLElement  $element  The SimpleXMLElement object representing the `<field>` tag.
     * @param   mixed              $value    The form field value to validate.
     * @param   string             $group    The field name group control value.
     *
     * @return  bool  True on success.
     *
     * @since   1.1.23
     */
    #[\Override]
    public function setup(\SimpleXMLElement $element, $value, $group = null)
    {
        $return = parent::setup($element, $value, $group);

        if ($return) {
            // PasswordField::setup() defaults maxLength to 99, tuned for a
            // user password. This field stores third-party API credentials
            // of many shapes, not a password -- a real Anthropic key
            // (sk-ant-api03-..., ~108 characters, the configured default
            // provider in admin.xml's ai_provider list) would be silently
            // truncated by the browser's own maxlength enforcement. Only
            // applies when the field's own XML doesn't set maxlength itself.
            if (!$this->element['maxlength']) {
                $this->maxLength = 255;
            }

            // FormField defaults autocomplete to 'on' when the XML doesn't
            // set it; an API key is exactly the kind of one-off credential
            // a browser should never offer to save or autofill.
            if ((string) $this->element['autocomplete'] === '') {
                $this->autocomplete = 'new-password';
            }
        }

        return $return;
    }

    /**
     * Whether this field withholds its stored value from the page.
     *
     * @return  bool
     *
     * @since   __DEPLOY_VERSION__
     */
    public function isMasked(): bool
    {
        return filter_var((string) $this->element['masked'], FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * Layout data, with the stored value withheld when the field is masked.
     *
     * A subclass that overrides this method does its own masking, so the
     * data passes through untouched for it.
     *
     * @return  array  The layout data.
     *
     * @since   __DEPLOY_VERSION__
     */
    #[\Override]
    protected function getLayoutData()
    {
        $data = parent::getLayoutData();

        if (!$this->isMasked() || $this->overriddenBySubclass('getLayoutData')) {
            return $data;
        }

        if ((string) ($data['value'] ?? '') !== '') {
            self::loadLanguage();
            $data['hint'] = Text::_('LIB_CWMSCRIPTURE_APIKEY_SAVED');
        }

        $data['value'] = '';

        return $data;
    }

    /**
     * The input, with a Clear tick beside it when a masked field holds a stored value.
     *
     * A subclass that overrides this method adds its own tick, so none is
     * added here for it.
     *
     * @return  string  The field input markup.
     *
     * @since   __DEPLOY_VERSION__
     */
    #[\Override]
    protected function getInput()
    {
        $html = parent::getInput();

        if (
            !$this->isMasked()
            || (string) $this->value === ''
            || $this->overriddenBySubclass('getInput')
        ) {
            return $html;
        }

        self::loadLanguage();

        $name = str_ends_with((string) $this->name, ']')
            ? substr((string) $this->name, 0, -1) . self::CLEAR_SUFFIX . ']'
            : $this->name . self::CLEAR_SUFFIX;
        $id   = $this->id . self::CLEAR_SUFFIX;

        return $html
            . '<div class="form-check mt-2">'
            . '<input type="checkbox" class="form-check-input" id="' . htmlspecialchars($id, ENT_QUOTES) . '"'
            . ' name="' . htmlspecialchars($name, ENT_QUOTES) . '" value="1">'
            . '<label class="form-check-label" for="' . htmlspecialchars($id, ENT_QUOTES) . '">'
            . htmlspecialchars(Text::_('LIB_CWMSCRIPTURE_APIKEY_CLEAR'), ENT_QUOTES) . '</label></div>';
    }

    /**
     * Whether a subclass declares its own version of a method of this class.
     *
     * @param   string  $method  The method name.
     *
     * @return  bool
     *
     * @since   __DEPLOY_VERSION__
     */
    private function overriddenBySubclass(string $method): bool
    {
        return (new \ReflectionMethod($this, $method))->getDeclaringClass()->getName() !== self::class;
    }

    /**
     * Load the library's language file, which holds the hint and the Clear label.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    private static function loadLanguage(): void
    {
        try {
            $language = Factory::getApplication()->getLanguage();
            $language->load('lib_cwmscripture', JPATH_ADMINISTRATOR);
            $language->load('lib_cwmscripture', JPATH_LIBRARIES . '/cwmscripture');
        } catch (\Throwable) {
            // No application (a test, or the CLI): the keys render as they are.
        }
    }
}
