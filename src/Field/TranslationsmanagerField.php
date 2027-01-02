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

use CWM\Library\Scripture\Bible\ApiBibleAvailability;
use CWM\Library\Scripture\Helper\ScriptureContentPlugin;
use CWM\Library\Scripture\Helper\ScriptureParamsHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\FormField;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseInterface;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Renders the complete Scripture management UI.
 *
 * Used as a Joomla form field on the plugin settings page, and also
 * callable via the static `renderScriptureTab()` method from any
 * template (e.g. Proclaim's Admin Center).
 *
 * @since  1.0.0
 */
class TranslationsmanagerField extends FormField
{
    /**
     * @var  string
     * @since  1.0.0
     */
    protected $type = 'Translationsmanager';

    /**
     * @inheritDoc
     */
    protected function getInput(): string
    {
        // Load library language file
        Factory::getApplication()->getLanguage()->load('lib_cwmscripture', JPATH_ADMINISTRATOR);
        Factory::getApplication()->getLanguage()->load('lib_cwmscripture', JPATH_LIBRARIES . '/cwmscripture');

        $prefix = $this->formControl
            ? $this->formControl . '[' . $this->group . ']'
            : 'jform[params]';

        $mediaBase = Uri::root(true) . '/media/lib_cwmscripture';

        // Register library assets via WebAssetManager
        $wa = Factory::getApplication()->getDocument()->getWebAssetManager();
        $wa->registerAndUseScript('lib_cwmscripture.cwm-fetch', 'media/lib_cwmscripture/js/cwm-fetch.js');
        $wa->registerAndUseScript('lib_cwmscripture.bible-translations', 'media/lib_cwmscripture/js/bible-translations.js', [], [], ['lib_cwmscripture.cwm-fetch']);
        $wa->registerAndUseStyle('lib_cwmscripture.translations-manager', 'media/lib_cwmscripture/css/translations-manager.css');

        $switcherCss = Uri::root(true) . '/media/system/css/fields/switcher.css';
        $html        = '<link rel="stylesheet" href="' . self::esc($switcherCss) . '" />';

        $html .= self::renderScriptureTab($prefix);

        return $html;
    }

    /**
     * @inheritDoc
     */
    protected function getLabel(): string
    {
        return '';
    }

    /**
     * Render the complete Scripture tab UI.
     *
     * Can be called from any template. Outputs the same HTML for both
     * the plugin settings page and Proclaim's Admin Center.
     *
     * With `$maskApiKey` the API.Bible key input renders empty, with a hint
     * that a key is saved and a Clear tick named `api_bible_api_key_clear`.
     * Only pass it from a form whose save keeps the stored key when the field
     * arrives blank, and empties it when the tick is set.
     *
     * @param   string  $fieldPrefix  Form field name prefix (e.g. "jform[params]")
     * @param   bool    $maskApiKey   Withhold the stored API.Bible key from the page
     *
     * @return  string  HTML output
     *
     * @since  1.1.0
     */
    public static function renderScriptureTab(string $fieldPrefix = 'jform[params]', bool $maskApiKey = false): string
    {
        // Load library language file
        Factory::getApplication()->getLanguage()->load('lib_cwmscripture', JPATH_ADMINISTRATOR);
        Factory::getApplication()->getLanguage()->load('lib_cwmscripture', JPATH_LIBRARIES . '/cwmscripture');

        $params             = ScriptureParamsHelper::getParams();
        $token              = Session::getFormToken();
        $providerGetbible   = (int) $params->get('provider_getbible', 1);
        $providerApiBible   = (int) $params->get('provider_api_bible', 0);
        $apiBibleKey        = (string) $params->get('api_bible_api_key', '');
        $providerBibleBrain = (int) $params->get('provider_biblebrain', 0);
        $bibleBrainKey      = (string) $params->get('biblebrain_api_key', '');
        $gdprMode           = (int) $params->get('gdpr_mode', 0);
        $defaultVersion     = (string) $params->get('default_version', 'kjv');
        $cacheDays          = (int) $params->get('cache_days', 30);
        $adminLang          = 'en-GB';

        try {
            $adminLang = Factory::getApplication()->getLanguage()->getTag();
        } catch (\Throwable) {
        }

        $html = '';

        // Every action on this panel posts to the com_ajax endpoint ajaxUrl()
        // names. Say so when nothing can answer, rather than leaving a spinner
        // that never resolves.
        if (!self::endpointIsServed()) {
            $html .= '<div class="alert alert-warning" role="alert">'
                . '<span class="icon-warning" aria-hidden="true"></span> '
                . Text::_(self::unavailableMessage())
                . '</div>';
        }

        // ── Two-column panels: Providers (left) + Settings (right) ──
        $html .= '<div class="row" id="scripture-settings">';

        // Left column: Providers
        $html .= '<div class="col-12 col-lg-6">';
        $html .= '<div class="cwmadmin-panel mb-4">';
        $html .= '<h3 class="tab-description">' . Text::_('LIB_CWMSCRIPTURE_PROVIDERS_TITLE') . '</h3>';
        $html .= '<p class="text-muted">' . Text::_('LIB_CWMSCRIPTURE_PROVIDERS_DESC') . '</p>';

        $html .= self::renderSwitcher(
            $fieldPrefix . '[provider_getbible]',
            'jform_params_provider_getbible',
            Text::_('LIB_CWMSCRIPTURE_GETBIBLE_LABEL'),
            Text::_('LIB_CWMSCRIPTURE_GETBIBLE_DESC'),
            $providerGetbible
        );

        $html .= self::renderSwitcher(
            $fieldPrefix . '[provider_api_bible]',
            'jform_params_provider_api_bible',
            Text::_('LIB_CWMSCRIPTURE_APIBIBLE_LABEL'),
            Text::_('LIB_CWMSCRIPTURE_APIBIBLE_DESC'),
            $providerApiBible
        );

        // API Key
        $html .= self::renderApiBibleKeyInput($fieldPrefix, $apiBibleKey, $providerApiBible !== 0, $maskApiKey);

        // Get API Key + Sync buttons
        $html .= '<div id="api-bible-key-row" class="mb-3" style="display:none;">';
        $html .= '<a href="https://api.bible/sign-in" target="_blank" rel="noopener noreferrer" '
            . 'class="btn btn-sm btn-outline-secondary">'
            . '<i class="icon-key" aria-hidden="true"></i> '
            . Text::_('LIB_CWMSCRIPTURE_GET_API_KEY') . '</a>';
        $html .= '</div>';

        $html .= '<div id="api-bible-sync-row" class="mb-3" style="display:none;">';
        $html .= '<button type="button" class="btn btn-sm btn-primary" id="btn-sync-api-bible">'
            . '<i class="icon-refresh" aria-hidden="true"></i> '
            . Text::_('LIB_CWMSCRIPTURE_SYNC_TRANSLATIONS') . '</button>';
        $html .= '<span id="api-bible-sync-status" class="ms-2 small"></span>';
        $html .= '</div>';

        // ── Bible Brain (Faith Comes By Hearing) ──
        $html .= '<hr class="my-3">';

        $html .= self::renderSwitcher(
            $fieldPrefix . '[provider_biblebrain]',
            'jform_params_provider_biblebrain',
            Text::_('LIB_CWMSCRIPTURE_BIBLEBRAIN_LABEL'),
            Text::_('LIB_CWMSCRIPTURE_BIBLEBRAIN_DESC'),
            $providerBibleBrain
        );

        // Bible Brain API Key
        $maskedBbKey = $bibleBrainKey !== ''
            ? str_repeat("\u{2022}", 20) . substr($bibleBrainKey, -4)
            : '';

        $bbKeyHidden = $providerBibleBrain ? '' : ' style="display:none;"';
        $html .= '<div class="control-group" id="biblebrain-key-group"' . $bbKeyHidden . '>';
        $html .= '<div class="control-label"><label for="jform_params_biblebrain_api_key">'
            . Text::_('LIB_CWMSCRIPTURE_BIBLEBRAIN_APIKEY_LABEL') . '</label></div>';
        $html .= '<div class="controls"><div class="input-group">';
        $html .= '<input type="password" name="' . self::esc($fieldPrefix . '[biblebrain_api_key]') . '" '
            . 'id="jform_params_biblebrain_api_key" '
            . 'value="' . self::esc($bibleBrainKey) . '" '
            . 'placeholder="' . self::esc($maskedBbKey) . '" '
            . 'class="form-control" />';
        $html .= '<button type="button" class="btn btn-secondary" id="jform_params_biblebrain_key_toggle" '
            . 'aria-label="Toggle visibility">'
            . '<span class="icon-eye" aria-hidden="true"></span></button>';
        $html .= '</div>';
        $html .= '<div class="form-text">' . Text::_('LIB_CWMSCRIPTURE_BIBLEBRAIN_APIKEY_DESC') . '</div>';
        $html .= '</div></div>';

        // Get Bible Brain API Key button
        $html .= '<div id="biblebrain-key-row" class="mb-3" style="display:none;">';
        $html .= '<a href="https://4.dbt.io/api/sign-up" target="_blank" rel="noopener noreferrer" '
            . 'class="btn btn-sm btn-outline-secondary">'
            . '<i class="icon-key" aria-hidden="true"></i> '
            . Text::_('LIB_CWMSCRIPTURE_BIBLEBRAIN_GET_KEY') . '</a>';
        $html .= '</div>';

        $html .= '</div></div>'; // end panel, end left column

        // Right column: Settings
        $html .= '<div class="col-12 col-lg-6">';
        $html .= '<div class="cwmadmin-panel mb-4">';
        $html .= '<h3 class="tab-description">' . Text::_('LIB_CWMSCRIPTURE_SETTINGS_TITLE') . '</h3>';

        // Default version
        $html .= '<div class="control-group">';
        $html .= '<div class="control-label"><label for="jform_params_default_version">'
            . Text::_('LIB_CWMSCRIPTURE_VERSION_LABEL') . '</label></div>';
        $html .= '<div class="controls">';
        $html .= self::renderVersionSelect(
            $fieldPrefix . '[default_version]',
            'jform_params_default_version',
            $defaultVersion
        );
        $html .= '<div class="form-text">' . Text::_('LIB_CWMSCRIPTURE_VERSION_DESC') . '</div>';
        $html .= '</div></div>';

        // Cache days
        $html .= '<div class="control-group">';
        $html .= '<div class="control-label"><label for="jform_params_cache_days">'
            . Text::_('LIB_CWMSCRIPTURE_CACHE_LABEL') . '</label></div>';
        $html .= '<div class="controls">';
        $html .= '<input type="number" name="' . self::esc($fieldPrefix . '[cache_days]') . '" '
            . 'id="jform_params_cache_days" value="' . $cacheDays . '" '
            . 'min="1" max="365" class="form-control" />';
        $html .= '<div class="form-text">' . Text::_('LIB_CWMSCRIPTURE_CACHE_DESC') . '</div>';
        $html .= '</div></div>';

        $html .= '</div></div>'; // end panel, end right column
        $html .= '</div>'; // end row

        // ── Local Translations panel ──
        $html .= '<div class="row"><div class="col-12"><div class="cwmadmin-panel mb-4">';
        $html .= '<div class="d-flex justify-content-between align-items-center mb-3">';
        $html .= '<h3 class="tab-description mb-0" id="translations-card-header">'
            . Text::_('LIB_CWMSCRIPTURE_LOCAL_TRANSLATIONS') . '</h3>';
        $html .= '<div class="btn-group btn-group-sm">';
        $html .= '<button type="button" class="btn btn-primary d-none" id="btn-update-all-translations">'
            . '<i class="icon-download" aria-hidden="true"></i> '
            . Text::_('LIB_CWMSCRIPTURE_STR_BIBLE_UPDATE_ALL') . '</button>';
        $html .= '<button type="button" class="btn btn-danger d-none" id="btn-remove-all-translations">'
            . '<i class="icon-trash" aria-hidden="true"></i> '
            . Text::_('LIB_CWMSCRIPTURE_STR_REMOVE_ALL') . '</button>';
        $html .= '<button type="button" class="btn btn-outline-secondary" id="btn-refresh-translations">'
            . '<i class="icon-refresh" aria-hidden="true"></i></button>';
        $html .= '</div></div>';
        $html .= '<p class="text-muted">' . Text::_('LIB_CWMSCRIPTURE_LOCAL_TRANSLATIONS_DESC') . '</p>';

        $html .= '<div id="translations-list">';
        $html .= '<div class="text-center py-3">'
            . '<span class="spinner-border spinner-border-sm" role="status"></span> '
            . Text::_('LIB_CWMSCRIPTURE_STR_LOADING') . '</div>';
        $html .= '</div>';
        $html .= '</div></div></div>';

        // ── Config div for bible-translations.js ──
        $html .= '<div id="bible-translations-config" class="d-none"'
            . ' data-ajax-url="' . self::esc(self::ajaxUrl()) . '"'
            . ' data-api-key-saved="' . self::apiKeySavedFlag($apiBibleKey) . '"'
            . ' data-gdpr-mode="' . $gdprMode . '"'
            . ' data-token="' . $token . '"'
            . ' data-str-loading="' . self::esc(Text::_('LIB_CWMSCRIPTURE_STR_LOADING')) . '"'
            . ' data-str-no-translations="' . self::esc(Text::_('LIB_CWMSCRIPTURE_STR_NO_TRANSLATIONS')) . '"'
            . ' data-str-load-error="' . self::esc(Text::_('LIB_CWMSCRIPTURE_STR_LOAD_ERROR')) . '"'
            . ' data-str-title="' . self::esc(Text::_('LIB_CWMSCRIPTURE_STR_TITLE')) . '"'
            . ' data-str-abbreviation="' . self::esc(Text::_('LIB_CWMSCRIPTURE_STR_ABBREVIATION')) . '"'
            . ' data-str-source="' . self::esc(Text::_('LIB_CWMSCRIPTURE_STR_SOURCE')) . '"'
            . ' data-str-status="' . self::esc(Text::_('LIB_CWMSCRIPTURE_STR_STATUS')) . '"'
            . ' data-str-verses="' . self::esc(Text::_('LIB_CWMSCRIPTURE_STR_VERSES')) . '"'
            . ' data-str-installed="' . self::esc(Text::_('LIB_CWMSCRIPTURE_STR_INSTALLED')) . '"'
            . ' data-str-not-installed="' . self::esc(Text::_('LIB_CWMSCRIPTURE_STR_NOT_INSTALLED')) . '"'
            . ' data-str-download="' . self::esc(Text::_('LIB_CWMSCRIPTURE_STR_DOWNLOAD')) . '"'
            . ' data-str-downloading="' . self::esc(Text::_('LIB_CWMSCRIPTURE_STR_DOWNLOADING')) . '"'
            . ' data-str-remove="' . self::esc(Text::_('LIB_CWMSCRIPTURE_STR_REMOVE')) . '"'
            . ' data-str-download-failed="' . self::esc(Text::_('LIB_CWMSCRIPTURE_STR_DOWNLOAD_FAILED')) . '"'
            . ' data-str-confirm-remove="' . self::esc(Text::_('LIB_CWMSCRIPTURE_STR_CONFIRM_REMOVE')) . '"'
            . ' data-str-bundled-done="' . self::esc(Text::_('LIB_CWMSCRIPTURE_STR_BUNDLED_DONE')) . '"'
            . ' data-str-status-ready="' . self::esc(Text::_('LIB_CWMSCRIPTURE_STR_STATUS_READY')) . '"'
            . ' data-str-status-installed="' . self::esc(Text::_('LIB_CWMSCRIPTURE_STR_STATUS_INSTALLED')) . '"'
            . ' data-str-status-none="' . self::esc(Text::_('LIB_CWMSCRIPTURE_STR_STATUS_NONE')) . '"'
            . ' data-str-status-unknown="' . self::esc(Text::_('LIB_CWMSCRIPTURE_STR_STATUS_UNKNOWN')) . '"'
            . ' data-str-remove-all="' . self::esc(Text::_('LIB_CWMSCRIPTURE_STR_REMOVE_ALL')) . '"'
            . ' data-str-confirm-remove-all="' . self::esc(Text::_('LIB_CWMSCRIPTURE_STR_CONFIRM_REMOVE_ALL')) . '"'
            . ' data-str-size="' . self::esc(Text::_('LIB_CWMSCRIPTURE_STR_SIZE')) . '"'
            . ' data-str-total-size="' . self::esc(Text::_('LIB_CWMSCRIPTURE_STR_TOTAL_SIZE')) . '"'
            . ' data-str-syncing="' . self::esc(Text::_('LIB_CWMSCRIPTURE_STR_SYNCING')) . '"'
            . ' data-str-sync-complete="' . self::esc(Text::_('LIB_CWMSCRIPTURE_STR_SYNC_COMPLETE')) . '"'
            . ' data-str-sync-failed="' . self::esc(Text::_('LIB_CWMSCRIPTURE_STR_SYNC_FAILED')) . '"'
            . ' data-str-gdpr-disabled="' . self::esc(Text::_('LIB_CWMSCRIPTURE_STR_GDPR_DISABLED')) . '"'
            . ' data-str-online="' . self::esc(Text::_('LIB_CWMSCRIPTURE_STR_ONLINE')) . '"'
            . ' data-str-language="' . self::esc(Text::_('LIB_CWMSCRIPTURE_STR_LANGUAGE')) . '"'
            . ' data-str-all-languages="' . self::esc(Text::_('LIB_CWMSCRIPTURE_STR_ALL_LANGUAGES')) . '"'
            . ' data-str-filter-all="' . self::esc(Text::_('LIB_CWMSCRIPTURE_STR_FILTER_ALL')) . '"'
            . ' data-str-filter-installed="' . self::esc(Text::_('LIB_CWMSCRIPTURE_STR_FILTER_INSTALLED')) . '"'
            . ' data-str-filter-not-installed="' . self::esc(Text::_('LIB_CWMSCRIPTURE_STR_FILTER_NOT_INSTALLED')) . '"'
            . ' data-str-filter-in-use="' . self::esc(Text::_('LIB_CWMSCRIPTURE_STR_FILTER_IN_USE')) . '"'
            . ' data-str-search-placeholder="' . self::esc(Text::_('LIB_CWMSCRIPTURE_STR_SEARCH_PLACEHOLDER')) . '"'
            . ' data-str-usage-count="' . self::esc(Text::_('LIB_CWMSCRIPTURE_STR_USAGE_COUNT')) . '"'
            . ' data-str-usage-badge="' . self::esc(Text::_('LIB_CWMSCRIPTURE_STR_USAGE_BADGE')) . '"'
            . ' data-str-suggested="' . self::esc(Text::_('LIB_CWMSCRIPTURE_STR_SUGGESTED')) . '"'
            . ' data-str-showing-count="' . self::esc(Text::_('LIB_CWMSCRIPTURE_STR_SHOWING_COUNT')) . '"'
            . ' data-admin-language="' . self::esc($adminLang) . '"'
            . ' data-str-core-translation="' . self::esc(Text::_('LIB_CWMSCRIPTURE_STR_CORE_TRANSLATION')) . '"'
            . ' data-str-core-cannot-remove="' . self::esc(Text::_('LIB_CWMSCRIPTURE_STR_CORE_CANNOT_REMOVE')) . '"'
            . ' data-str-suggested-desc="' . self::esc(Text::_('LIB_CWMSCRIPTURE_STR_SUGGESTED_DESC')) . '"'
            . ' data-str-online-only="' . self::esc(Text::_('LIB_CWMSCRIPTURE_STR_ONLINE_ONLY')) . '"'
            . ' data-str-online-only-desc="' . self::esc(Text::_('LIB_CWMSCRIPTURE_STR_ONLINE_ONLY_DESC')) . '"'
            . ' data-str-unavailable="' . self::esc(Text::_('LIB_CWMSCRIPTURE_STR_UNAVAILABLE')) . '"'
            . ' data-str-unavailable-desc="' . self::esc(Text::_('LIB_CWMSCRIPTURE_STR_UNAVAILABLE_DESC')) . '"'
            . ' data-str-provider-disable-confirm="' . self::esc(Text::_('LIB_CWMSCRIPTURE_STR_PROVIDER_DISABLE_CONFIRM')) . '"'
            . ' data-str-provider-cleanup-done="' . self::esc(Text::_('LIB_CWMSCRIPTURE_STR_PROVIDER_CLEANUP_DONE')) . '"'
            . ' data-str-bible-refresh="' . self::esc(Text::_('LIB_CWMSCRIPTURE_STR_BIBLE_REFRESH')) . '"'
            . ' data-str-bible-refreshing="' . self::esc(Text::_('LIB_CWMSCRIPTURE_STR_BIBLE_REFRESHING')) . '"'
            . ' data-str-update-available-desc="' . self::esc(Text::_('LIB_CWMSCRIPTURE_STR_UPDATE_AVAILABLE_DESC')) . '"'
            . ' data-str-update="' . self::esc(Text::_('LIB_CWMSCRIPTURE_STR_UPDATE')) . '"'
            . ' data-str-filter-updates="' . self::esc(Text::_('LIB_CWMSCRIPTURE_STR_FILTER_UPDATES')) . '"'
            . ' data-str-update-check-failed="' . self::esc(Text::_('LIB_CWMSCRIPTURE_STR_UPDATE_CHECK_FAILED')) . '"'
            . ' data-str-bible-update-all="' . self::esc(Text::_('LIB_CWMSCRIPTURE_STR_BIBLE_UPDATE_ALL')) . '"'
            . ' data-str-bible-update-all-desc="' . self::esc(Text::_('LIB_CWMSCRIPTURE_STR_BIBLE_UPDATE_ALL_DESC')) . '"'
            . ' data-str-bible-updating-all="' . self::esc(Text::_('LIB_CWMSCRIPTURE_STR_BIBLE_UPDATING_ALL')) . '"'
            . ' data-str-bible-update-all-complete="' . self::esc(Text::_('LIB_CWMSCRIPTURE_STR_BIBLE_UPDATE_ALL_COMPLETE')) . '"'
            . ' data-str-bible-downloaded-at="' . self::esc(Text::_('LIB_CWMSCRIPTURE_STR_BIBLE_DOWNLOADED_AT')) . '"'
            . '></div>';

        // Inline JS for eye toggles + provider show/hide
        $html .= '<script>'
            . '(function(){'
            // API.Bible eye toggle
            . 'var t=document.getElementById("jform_params_api_key_toggle");'
            . 'if(t){t.addEventListener("click",function(){'
            . 'var i=document.getElementById("jform_params_api_bible_api_key");'
            . 'var s=this.querySelector("span");'
            . 'if(i.type==="password"){i.type="text";s.className="icon-eye-close";}'
            . 'else{i.type="password";s.className="icon-eye";}});}'
            // Bible Brain eye toggle
            . 'var t2=document.getElementById("jform_params_biblebrain_key_toggle");'
            . 'if(t2){t2.addEventListener("click",function(){'
            . 'var i=document.getElementById("jform_params_biblebrain_api_key");'
            . 'var s=this.querySelector("span");'
            . 'if(i.type==="password"){i.type="text";s.className="icon-eye-close";}'
            . 'else{i.type="password";s.className="icon-eye";}});}'
            // API.Bible provider toggle — show/hide key group + button rows
            . 'var radios=document.querySelectorAll("input[name=\\"jform[params][provider_api_bible]\\"]");'
            . 'var keyGrp=document.getElementById("api-bible-key-group");'
            . 'var keyRow=document.getElementById("api-bible-key-row");'
            . 'var syncRow=document.getElementById("api-bible-sync-row");'
            . 'function toggleApi(){'
            . 'var c=document.querySelector("input[name=\\"jform[params][provider_api_bible]\\"]:checked");'
            . 'var on=c&&c.value==="1";'
            . 'if(keyGrp)keyGrp.style.display=on?"":"none";'
            . 'if(keyRow)keyRow.style.display=on?"":"none";'
            . 'if(syncRow)syncRow.style.display=on?"":"none";'
            . '}'
            . 'radios.forEach(function(r){r.addEventListener("change",toggleApi);});'
            . 'toggleApi();'
            // Bible Brain provider toggle — show/hide key group + button row
            . 'var bbRadios=document.querySelectorAll("input[name=\\"jform[params][provider_biblebrain]\\"]");'
            . 'var bbKeyGrp=document.getElementById("biblebrain-key-group");'
            . 'var bbKeyRow=document.getElementById("biblebrain-key-row");'
            . 'function toggleBb(){'
            . 'var c=document.querySelector("input[name=\\"jform[params][provider_biblebrain]\\"]:checked");'
            . 'var on=c&&c.value==="1";'
            . 'if(bbKeyGrp)bbKeyGrp.style.display=on?"":"none";'
            . 'if(bbKeyRow)bbKeyRow.style.display=on?"":"none";'
            . '}'
            . 'bbRadios.forEach(function(r){r.addEventListener("change",toggleBb);});'
            . 'toggleBb();'
            . '})();'
            . '</script>';

        return $html;
    }

    /**
     * Render the API.Bible key input.
     *
     * Unmasked, the input carries the stored key, with its last four
     * characters in the placeholder. Masked, it renders empty with a hint that
     * a key is saved, and a Clear tick beside it when one is.
     *
     * @param   string  $fieldPrefix  Form field name prefix (e.g. "jform[params]")
     * @param   string  $apiBibleKey  The stored key
     * @param   bool    $visible      Whether the API.Bible provider is enabled
     * @param   bool    $mask         Withhold the stored key from the page
     *
     * @return  string  HTML output
     *
     * @since   1.1.40
     */
    private static function renderApiBibleKeyInput(string $fieldPrefix, string $apiBibleKey, bool $visible, bool $mask): string
    {
        $saved = trim($apiBibleKey) !== '';

        if ($mask) {
            $value       = '';
            $placeholder = $saved ? Text::_('LIB_CWMSCRIPTURE_APIKEY_SAVED') : '';
        } else {
            $value       = $apiBibleKey;
            $placeholder = $apiBibleKey !== ''
                ? str_repeat("\u{2022}", 20) . substr($apiBibleKey, -4)
                : '';
        }

        $apiKeyHidden = $visible ? '' : ' style="display:none;"';
        $html         = '<div class="control-group" id="api-bible-key-group"' . $apiKeyHidden . '>';
        $html .= '<div class="control-label"><label for="jform_params_api_bible_api_key">'
            . Text::_('LIB_CWMSCRIPTURE_APIKEY_LABEL') . '</label></div>';
        $html .= '<div class="controls"><div class="input-group">';
        $html .= '<input type="password" name="' . self::esc($fieldPrefix . '[api_bible_api_key]') . '" '
            . 'id="jform_params_api_bible_api_key" '
            . 'value="' . self::esc($value) . '" '
            . 'placeholder="' . self::esc($placeholder) . '" '
            . 'class="form-control" />';
        $html .= '<button type="button" class="btn btn-secondary" id="jform_params_api_key_toggle" '
            . 'aria-label="Toggle visibility">'
            . '<span class="icon-eye" aria-hidden="true"></span></button>';
        $html .= '</div>';

        if ($mask && $saved) {
            $clearId = 'jform_params_api_bible_api_key' . ApiKeyField::CLEAR_SUFFIX;
            $html .= '<div class="form-check mt-2">'
                . '<input type="checkbox" class="form-check-input" id="' . self::esc($clearId) . '"'
                . ' name="' . self::esc($fieldPrefix . '[api_bible_api_key' . ApiKeyField::CLEAR_SUFFIX . ']') . '" value="1">'
                . '<label class="form-check-label" for="' . self::esc($clearId) . '">'
                . self::esc(Text::_('LIB_CWMSCRIPTURE_APIKEY_CLEAR')) . '</label></div>';
        }

        $html .= '<div class="form-text">' . Text::_('LIB_CWMSCRIPTURE_APIKEY_DESC') . '</div>';
        $html .= '</div></div>';

        return $html;
    }

    /**
     * The value of the config element's `data-api-key-saved` attribute.
     *
     * Tells the script that an API.Bible key is stored even when its input
     * renders empty.
     *
     * @param   string  $apiBibleKey  The stored key
     *
     * @return  string  "1" when a key is stored, otherwise "0"
     *
     * @since   1.1.40
     */
    private static function apiKeySavedFlag(string $apiBibleKey): string
    {
        return trim($apiBibleKey) !== '' ? '1' : '0';
    }

    /**
     * Render a Joomla-style radio switcher.
     *
     * @param   string  $name   Form input name
     * @param   string  $id     Element ID
     * @param   string  $label  Label text
     * @param   string  $desc   Description text
     * @param   int     $value  Current value (0 or 1)
     *
     * @return  string
     *
     * @since  1.1.0
     */
    private static function renderSwitcher(string $name, string $id, string $label, string $desc, int $value): string
    {
        $noAttr  = !$value ? ' checked class="active"' : '';
        $yesAttr = $value ? ' checked class="active"' : '';

        $html = '<div class="control-group">';
        $html .= '<div class="control-label"><label>' . self::esc($label) . '</label></div>';
        $html .= '<div class="controls">';
        $html .= '<fieldset id="' . $id . '">';
        $html .= '<legend class="visually-hidden">' . self::esc($label) . '</legend>';
        $html .= '<div class="switcher">';
        $html .= '<input type="radio" id="' . $id . '0" name="' . self::esc($name) . '" value="0"' . $noAttr . '>';
        $html .= '<label for="' . $id . '0">' . Text::_('JNO') . '</label>';
        $html .= '<input type="radio" id="' . $id . '1" name="' . self::esc($name) . '" value="1"' . $yesAttr . '>';
        $html .= '<label for="' . $id . '1">' . Text::_('JYES') . '</label>';
        $html .= '<span class="toggle-outside"><span class="toggle-inside"></span></span>';
        $html .= '</div>';
        $html .= '</fieldset>';

        if ($desc) {
            $html .= '<div class="form-text">' . self::esc($desc) . '</div>';
        }

        $html .= '</div></div>';

        return $html;
    }

    /**
     * Render the default version select dropdown.
     *
     * @param   string  $name     Form input name
     * @param   string  $id       Element ID
     * @param   string  $current  Currently selected abbreviation
     *
     * @return  string
     *
     * @since  1.1.0
     */
    private static function renderVersionSelect(string $name, string $id, string $current): string
    {
        $options = [];

        try {
            $db    = Factory::getContainer()->get(DatabaseInterface::class);
            // Every column: unavailable_at is read when the table has it.
            $query = $db->createQuery()
                ->select('*')
                ->from($db->quoteName('#__bsms_bible_translations'))
                ->order($db->quoteName('name') . ' ASC');
            $db->setQuery($query);

            foreach ($db->loadObjectList() as $row) {
                // A Bible the key was refused isn't offered, unless it's the saved choice.
                if (ApiBibleAvailability::isUnavailable($row) && strtolower((string) $row->abbreviation) !== strtolower($current)) {
                    continue;
                }

                $label = $row->name . ' (' . strtoupper($row->abbreviation) . ')';

                if ((int) $row->installed === 1) {
                    $label .= ' ✓';
                }

                $options[] = (object) ['value' => $row->abbreviation, 'text' => $label];
            }
        } catch (\Throwable) {
        }

        if (empty($options)) {
            $options = [
                (object) ['value' => 'kjv', 'text' => 'King James Version (KJV)'],
                (object) ['value' => 'web', 'text' => 'World English Bible (WEB)'],
            ];
        }

        $html = '<select name="' . self::esc($name) . '" id="' . $id . '" class="form-select">';

        foreach ($options as $opt) {
            $sel = $opt->value === $current ? ' selected' : '';
            $html .= '<option value="' . self::esc($opt->value) . '"' . $sel . '>'
                . self::esc($opt->text) . '</option>';
        }

        $html .= '</select>';

        return $html;
    }

    /**
     * The endpoint this UI posts its actions to.
     *
     * A library cannot own a `com_ajax` endpoint — only a component or a plugin
     * can — so the URL has to name whichever extension is actually serving it.
     * Passing it as data rather than hardcoding it in the JS is the same
     * arrangement the passage renderer already uses for `getPassage`, and it
     * means a consumer can serve these actions itself without this field
     * changing again.
     *
     * The scripture package's system plugin serves them once it has
     * {@see \CWM\Library\Scripture\Ajax\TranslationsManagerActions}; its
     * installer enables it, and turning off `{scripture}` tags doesn't touch
     * it. Until a site has that version, the content plugin under its earlier
     * element still serves them.
     *
     * @return  string  Endpoint URL, ending in `action=` for the JS to append to
     *
     * @since   1.1.18
     */
    private static function ajaxUrl(): string
    {
        return self::legacyContentPluginServes()
            ? 'index.php?option=com_ajax&plugin=' . ScriptureContentPlugin::LEGACY_ELEMENT . '&group=content&format=json&action='
            : 'index.php?option=com_ajax&plugin=cwmscripture&group=system&format=json&action=';
    }

    /**
     * Whether anything is actually listening on that endpoint.
     *
     * ⚠️ `com_ajax` dispatches only to **enabled** plugins. Where the content
     * plugin is the host, disabling it to stop `{scripture}` tags in articles
     * leaves this whole panel issuing requests that resolve to nothing — a
     * spinner that never resolves, with no error to explain it.
     *
     * @return  bool  True when the endpoint's host is installed and enabled
     *
     * @since   1.1.18
     */
    private static function endpointIsServed(): bool
    {
        return self::systemPluginServes() || self::legacyContentPluginServes();
    }

    /**
     * Whether the content plugin, under its earlier element, is what serves the
     * endpoint: a site with that plugin and a system plugin too old to host
     * the actions. The content plugin under its current element never hosts
     * them.
     *
     * @return  bool
     *
     * @since   1.1.35
     */
    private static function legacyContentPluginServes(): bool
    {
        return !self::systemPluginServes() && ScriptureContentPlugin::isLegacy() && ScriptureContentPlugin::isEnabled();
    }

    /**
     * Whether the scripture package's system plugin is enabled and serves the
     * translations manager's actions.
     *
     * @return  bool
     *
     * @since   1.1.33
     */
    private static function systemPluginServes(): bool
    {
        return PluginHelper::isEnabled('system', 'cwmscripture') && self::systemPluginHostsActions();
    }

    /**
     * Whether the installed system plugin is a version that hosts the
     * translations manager's actions, enabled or not.
     *
     * Checked by the event it answers, not by its version: a site can have
     * this library before the plugin version that hosts the actions. Joomla
     * maps a plugin's namespace whether or not it's enabled, so a disabled
     * plugin's class still loads here.
     *
     * @return  bool
     *
     * @since   1.1.33
     */
    private static function systemPluginHostsActions(): bool
    {
        return method_exists('CWM\\Plugin\\System\\Cwmscripture\\Extension\\Cwmscripture', 'onAjaxCwmscripture');
    }

    /**
     * The warning shown when nothing serves the endpoint, naming the plugin to
     * enable.
     *
     * Where the system plugin can host the actions it's the one to name: the
     * content plugin would serve them too, but enabling it brings back the
     * `{scripture}` tags a site may have turned off on purpose.
     *
     * @return  string  Language key
     *
     * @since   1.1.33
     */
    private static function unavailableMessage(): string
    {
        return self::systemPluginHostsActions()
            ? 'LIB_CWMSCRIPTURE_TRANSLATIONS_ENDPOINT_UNAVAILABLE_SYSTEM'
            : 'LIB_CWMSCRIPTURE_TRANSLATIONS_ENDPOINT_UNAVAILABLE';
    }

    /**
     * Escape a string for safe HTML attribute/content output.
     *
     * @param   string  $s  String to escape
     *
     * @return  string
     *
     * @since  1.1.0
     */
    private static function esc(string $s): string
    {
        return htmlspecialchars($s, ENT_COMPAT, 'UTF-8');
    }
}
