<?php

/**
 * Part of CWM Scripture Library
 *
 * @package    CWM.Library.Scripture
 * @copyright  (C) 2026 CWM Team All rights reserved
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 * @link       https://www.christianwebministries.org
 */

namespace CWM\Library\Scripture\Ajax;

use CWM\Library\Scripture\Bible\AbstractBibleProvider;
use CWM\Library\Scripture\Bible\ApiBibleAvailability;
use CWM\Library\Scripture\Bible\TranslationCatalog;
use CWM\Library\Scripture\Helper\SafeText;
use CWM\Library\Scripture\Helper\ScriptureParamsHelper;
use CWM\Library\Scripture\Importer\BibleImporter;
use CWM\Library\Scripture\Importer\TranslationUpdates;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Session\Session;
use Joomla\Database\DatabaseInterface;
use Joomla\Http\HttpFactory;
use Joomla\Registry\Registry;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * The translations manager's actions, served by whichever extension hosts them.
 *
 * {@see \CWM\Library\Scripture\Field\TranslationsmanagerField} is the UI. A
 * library can't own a `com_ajax` endpoint, so a plugin hosts these: the
 * scripture package's system plugin, and the CWM Scripture content plugin, under its earlier element, for
 * sites whose field still posts there. Keeping the actions here means turning
 * off `{scripture}` tags no longer turns off translation management, and every
 * host answers the same way.
 *
 * Two kinds of action, with their contracts unchanged from the content plugin:
 *
 *   - {@see self::RESULT_ACTIONS} take a POST token and an abbreviation, and
 *     answer through com_ajax's result wrapper.
 *   - {@see self::JSON_ACTIONS} answer with their own JSON and close the
 *     request; each checks its own token.
 *
 * Both need {@see self::mayManage()}. `getPassage`, the tooltip's public
 * endpoint, is not one of these: it stays with the content plugin.
 *
 * The token travels in the POST body for every action that changes anything,
 * so it stays out of access logs and browser history, and a link or image
 * cannot trigger one. Only `getStatus` and `getTranslations`, which read, take
 * it from the query string. `syncApiBible` also takes the API key from the
 * body.
 *
 * @since  1.1.33
 */
final class TranslationsManagerActions
{
    /**
     * Actions answered through com_ajax's result wrapper.
     *
     * @var    list<string>
     * @since  1.1.33
     */
    public const RESULT_ACTIONS = ['download', 'refresh', 'remove'];

    /**
     * Actions that answer with their own JSON, and the method each runs.
     *
     * @var    array<string, string>
     * @since  1.1.33
     */
    public const JSON_ACTIONS = [
        'getStatus'             => 'ajaxGetStatus',
        'getTranslations'       => 'ajaxGetTranslations',
        'downloadTranslation'   => 'ajaxDownloadTranslation',
        'removeTranslation'     => 'ajaxRemoveTranslation',
        'removeAllTranslations' => 'ajaxRemoveAllTranslations',
        'updateAllTranslations' => 'ajaxUpdateAllTranslations',
        'syncApiBible'          => 'ajaxSyncApiBible',
        'cleanupProvider'       => 'ajaxCleanupProvider',
        'saveParams'            => 'ajaxSaveParams',
    ];

    /**
     * The scripture settings, read once per request.
     *
     * @var    Registry|null
     * @since  1.1.33
     */
    private ?Registry $params = null;

    /**
     * Answer one action: refuse it, run it, or say it is unknown.
     *
     * The order is the content plugin's: the user is checked before anything
     * else, then a result action's POST token. An unknown action from a user
     * who may manage translations gets "Unknown action" as JSON.
     *
     * @param   \Joomla\CMS\Application\CMSApplicationInterface  $app        Application
     * @param   string                                           $action     The `action` from the request
     * @param   callable(array): void                            $addResult  Adds a result to com_ajax's event
     *
     * @return  void
     *
     * @since   1.1.33
     * @throws  \RuntimeException  403 for a refused or untokened result action, 400 without an abbreviation
     */
    public function handle($app, string $action, callable $addResult): void
    {
        // Messages come from the library's own language file, whichever
        // extension hosts the request. Both paths load, as in the field: the
        // library's copy comes second, so it wins over an older admin copy.
        try {
            $app->getLanguage()->load('lib_cwmscripture', JPATH_ADMINISTRATOR);
            $app->getLanguage()->load('lib_cwmscripture', JPATH_LIBRARIES . '/cwmscripture');
        } catch (\Throwable) {
        }

        // A CSRF token is not a permission check: Joomla gives one to every
        // visitor. So the user is checked first, and the actions keep their
        // token checks as well.
        if (!self::mayManage($app)) {
            if (\in_array($action, self::RESULT_ACTIONS, true)) {
                throw new \RuntimeException(Text::_('JLIB_APPLICATION_ERROR_ACCESS_FORBIDDEN'), 403);
            }

            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'message' => Text::_('JLIB_APPLICATION_ERROR_ACCESS_FORBIDDEN')], JSON_THROW_ON_ERROR);
            $app->close();

            return;
        }

        if (\in_array($action, self::RESULT_ACTIONS, true)) {
            Session::checkToken('post') || throw new \RuntimeException('Invalid token', 403);

            $abbr = $app->getInput()->getCmd('abbreviation', '');

            if (empty($abbr)) {
                throw new \RuntimeException('Missing translation abbreviation', 400);
            }

            AbstractBibleProvider::registerLogger();

            $addResult(match ($action) {
                'download' => $this->handlePluginDownload($abbr, false),
                'refresh'  => $this->handlePluginDownload($abbr, true),
                'remove'   => $this->handlePluginRemove($abbr),
            });

            return;
        }

        header('Content-Type: application/json; charset=utf-8');

        if (!isset(self::JSON_ACTIONS[$action])) {
            echo json_encode(['success' => false, 'message' => 'Unknown action'], JSON_THROW_ON_ERROR);
            $app->close();

            return;
        }

        $this->{self::JSON_ACTIONS[$action]}($app);
    }

    /**
     * Whether the current user may manage the site's Bible translations.
     *
     * Only in the administrator, and only for users who can open and edit this
     * plugin's settings, since the translations are part of its configuration:
     * `core.manage` and `core.edit` on com_plugins.
     * - That admits the plugin editors who see the Translations Manager tab in
     *   the plugin's settings.
     * - It also admits Super Users, the only users Proclaim's Admin Center
     *   lets in.
     * - `core.edit` alone is not enough. Joomla's default Manager group
     *   inherits it site-wide, but can't open the plugin manager.
     *
     * @param   \Joomla\CMS\Application\CMSApplicationInterface  $app  Application
     *
     * @return  bool
     *
     * @since  1.1.33
     */
    public static function mayManage($app): bool
    {
        if (!$app->isClient('administrator')) {
            return false;
        }

        $user = $app->getIdentity();

        return $user !== null
            && !$user->guest
            && $user->authorise('core.manage', 'com_plugins')
            && $user->authorise('core.edit', 'com_plugins');
    }

    /**
     * The scripture settings: the CWM Scripture content plugin's row in
     * `#__extensions`, read whether or not that plugin is enabled.
     *
     * @return  Registry
     *
     * @since   1.1.33
     */
    private function params(): Registry
    {
        return $this->params ??= ScriptureParamsHelper::getParams();
    }

    /**
     * Handle download/refresh for the plugin's translations manager tab.
     *
     * @param   string  $abbreviation  Translation abbreviation
     * @param   bool    $force         Force re-download
     *
     * @return  array  Result data for com_ajax response
     *
     * @since  1.1.33
     */
    private function handlePluginDownload(string $abbreviation, bool $force): array
    {
        $count = BibleImporter::downloadAndImport($abbreviation, $force);

        if ($count < 0) {
            throw new \RuntimeException(
                \sprintf('Failed to download translation "%s". Check the log file for details.', strtoupper($abbreviation)),
                500
            );
        }

        $db    = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->createQuery()
            ->select($db->quoteName(['installed', 'verse_count', 'data_size']))
            ->from($db->quoteName('#__bsms_bible_translations'))
            ->where($db->quoteName('abbreviation') . ' = :abbr')
            ->bind(':abbr', $abbreviation);
        $db->setQuery($query);
        $row = $db->loadObject();

        return [
            'abbreviation' => $abbreviation,
            'installed'    => (int) ($row->installed ?? 1),
            'verse_count'  => (int) ($row->verse_count ?? $count),
            'data_size'    => (int) ($row->data_size ?? 0),
            'message'      => \sprintf(
                '%s: %s verses downloaded successfully.',
                strtoupper($abbreviation),
                number_format($count)
            ),
        ];
    }

    /**
     * Handle removal for the plugin's translations manager tab.
     *
     * @param   string  $abbreviation  Translation abbreviation
     *
     * @return  array  Result data for com_ajax response
     *
     * @since  1.1.33
     */
    private function handlePluginRemove(string $abbreviation): array
    {
        BibleImporter::removeTranslation($abbreviation);

        return [
            'abbreviation' => $abbreviation,
            'installed'    => 0,
            'verse_count'  => 0,
            'data_size'    => 0,
            'message'      => \sprintf('%s: translation removed.', strtoupper($abbreviation)),
        ];
    }

    /**
     * Get count of locally installed translations.
     *
     * @param   \Joomla\CMS\Application\CMSApplicationInterface  $app  Application
     *
     * @return  void
     *
     * @since  1.1.33
     */
    private function ajaxGetStatus($app): void
    {
        if (!Session::checkToken('get')) {
            echo json_encode(['success' => false, 'message' => Text::_('JINVALID_TOKEN')], JSON_THROW_ON_ERROR);
            $app->close();

            return;
        }

        session_write_close();

        try {
            $db    = Factory::getContainer()->get(DatabaseInterface::class);
            $query = $db->createQuery()
                ->select('COUNT(*)')
                ->from($db->quoteName('#__bsms_bible_translations'))
                ->where($db->quoteName('installed') . ' = 1');
            $db->setQuery($query);
            $localCount = (int) $db->loadResult();

            echo json_encode([
                'success'     => true,
                'local_count' => $localCount,
            ], JSON_THROW_ON_ERROR);
        } catch (\Throwable $e) {
            echo json_encode([
                'success'     => true,
                'local_count' => 0,
            ], JSON_THROW_ON_ERROR);
        }

        $app->close();
    }

    /**
     * Get list of available translations with install status.
     *
     * @param   \Joomla\CMS\Application\CMSApplicationInterface  $app  Application
     *
     * @return  void
     *
     * @since  1.1.33
     */
    private function ajaxGetTranslations($app): void
    {
        if (!Session::checkToken('get')) {
            echo json_encode(['success' => false, 'message' => Text::_('JINVALID_TOKEN')], JSON_THROW_ON_ERROR);
            $app->close();

            return;
        }

        session_write_close();

        try {
            // Auto-seed GetBible catalog if provider is enabled but catalog is depleted
            $pluginParams    = $this->params();
            $getbibleEnabled = (int) $pluginParams->get('provider_getbible', 1) === 1
                && (int) $pluginParams->get('gdpr_mode', 0) !== 1;

            if ($getbibleEnabled) {
                BibleImporter::seedGetBibleCatalog();
            }

            // At most once a day: whether GetBible has changed any downloaded copy.
            $updateCheck = TranslationUpdates::check($pluginParams);

            $db = Factory::getContainer()->get(DatabaseInterface::class);

            // data_size and downloaded_at are columns added in 10.1.0 — may not
            // exist yet if the migrations haven't run.  Detect and fall back.
            $colCheck = $db->setQuery(
                'SHOW COLUMNS FROM ' . $db->quoteName('#__bsms_bible_translations')
                . ' WHERE ' . $db->quoteName('Field') . ' IN ('
                . $db->quote('data_size') . ', ' . $db->quote('downloaded_at') . ')'
            )->loadObjectList('Field');

            $hasDataSize   = isset($colCheck['data_size']);
            $hasDownloaded = isset($colCheck['downloaded_at']);

            $cols = ['t.abbreviation', 't.name', 't.language', 't.installed', 't.verse_count', 't.source', 't.bundled', 't.estimated_size'];

            if ($hasDataSize) {
                $cols[] = 't.data_size';
            }

            if ($hasDownloaded) {
                $cols[] = 't.downloaded_at';
            }

            $hasUpdates = BibleImporter::hasUpdateColumns($db);

            if ($hasUpdates) {
                $cols[] = 't.sha';
                $cols[] = 't.latest_sha';
            }

            $hasFlag = ApiBibleAvailability::hasColumn($db);

            if ($hasFlag) {
                $cols[] = 't.' . ApiBibleAvailability::COLUMN;
            }

            $query = $db->createQuery()
                ->select($db->quoteName($cols))
                ->from($db->quoteName('#__bsms_bible_translations', 't'))
                ->order($db->quoteName('t.name') . ' ASC');
            $db->setQuery($query);
            $translations = $db->loadObjectList();

            // How many scripture references use each translation. It reads the
            // message scripture table; the counts are empty when it can't.
            $usageCounts = ApiBibleAvailability::usageCounts($db) ?? [];

            // Quick reconciliation: if a bundled translation shows installed=0
            // but already has verses in the DB, update the flag
            foreach ($translations as $t) {
                if ((int) ($t->bundled ?? 0) === 1 && (int) ($t->installed ?? 0) === 0) {
                    $countQ = $db->createQuery()
                        ->select('COUNT(*)')
                        ->from($db->quoteName('#__bsms_bible_verses'))
                        ->where($db->quoteName('translation') . ' = ' . $db->quote($t->abbreviation));
                    $db->setQuery($countQ);
                    $vcnt = (int) $db->loadResult();

                    if ($vcnt > 0) {
                        $upQ = $db->createQuery()
                            ->update($db->quoteName('#__bsms_bible_translations'))
                            ->set($db->quoteName('installed') . ' = 1')
                            ->set($db->quoteName('verse_count') . ' = ' . $vcnt)
                            ->where($db->quoteName('abbreviation') . ' = ' . $db->quote($t->abbreviation));
                        $db->setQuery($upQ);
                        $db->execute();

                        $t->installed   = 1;
                        $t->verse_count = $vcnt;
                    }
                }
            }

            // Sum total installed size; attach usage counts
            // One entry per text, as the version lists show them. A copy that
            // messages still use stays, so its usage is visible.
            $offered = array_map(
                static fn ($row) => $row->abbreviation,
                TranslationCatalog::filter($translations, TranslationCatalog::servableSources($pluginParams), false)
            );
            $translations = array_values(array_filter(
                $translations,
                static fn ($t) => \in_array($t->abbreviation, $offered, true) || isset($usageCounts[strtolower((string) $t->abbreviation)])
            ));

            $totalSize = 0;

            foreach ($translations as $t) {
                $totalSize += (int) ($t->data_size ?? 0);
                $t->usage_count  = $usageCounts[strtolower((string) $t->abbreviation)] ?? 0;

                // current, outdated, unknown, or empty when not compared.
                $t->update_status = $hasUpdates ? TranslationUpdates::status($t) : '';
                $t->unavailable   = ApiBibleAvailability::isUnavailable($t) ? 1 : 0;
                unset($t->sha, $t->latest_sha, $t->{ApiBibleAvailability::COLUMN});
            }

            echo json_encode([
                'success'      => true,
                'translations' => $translations,
                'total_size'   => $totalSize,
                'update_check' => $updateCheck,
            ], JSON_THROW_ON_ERROR);
        } catch (\Throwable $e) {
            echo json_encode([
                'success' => false,
                'message' => SafeText::redact($e->getMessage()),
            ], JSON_THROW_ON_ERROR);
        }

        $app->close();
    }

    /**
     * Download and install a Bible translation locally.
     *
     * @param   \Joomla\CMS\Application\CMSApplicationInterface  $app  Application
     *
     * @return  void
     *
     * @since  1.1.33
     */
    private function ajaxDownloadTranslation($app): void
    {
        if (!Session::checkToken('post')) {
            echo json_encode(['success' => false, 'message' => Text::_('JINVALID_TOKEN')], JSON_THROW_ON_ERROR);
            $app->close();

            return;
        }

        session_write_close();

        $abbreviation = $app->getInput()->getCmd('abbreviation', '');
        $force        = (bool) $app->getInput()->getInt('force', 0);

        if (empty($abbreviation)) {
            echo json_encode(['success' => false, 'message' => 'No abbreviation provided'], JSON_THROW_ON_ERROR);
            $app->close();

            return;
        }

        try {
            @set_time_limit(600);

            $count = BibleImporter::downloadAndImport($abbreviation, $force);

            if ($count < 0) {
                echo json_encode([
                    'success' => false,
                    'message' => Text::sprintf('LIB_CWMSCRIPTURE_BIBLE_DOWNLOAD_FAILED', strtoupper($abbreviation)),
                ], JSON_THROW_ON_ERROR);
            } else {
                echo json_encode([
                    'success'     => true,
                    'verse_count' => $count,
                    'message'     => Text::sprintf('LIB_CWMSCRIPTURE_BIBLE_DOWNLOAD_SUCCESS', strtoupper($abbreviation), $count),
                ], JSON_THROW_ON_ERROR);
            }
        } catch (\Throwable $e) {
            echo json_encode([
                'success' => false,
                'message' => SafeText::redact($e->getMessage()),
            ], JSON_THROW_ON_ERROR);
        }

        $app->close();
    }

    /**
     * Remove a locally installed Bible translation.
     *
     * @param   \Joomla\CMS\Application\CMSApplicationInterface  $app  Application
     *
     * @return  void
     *
     * @since  1.1.33
     */
    private function ajaxRemoveTranslation($app): void
    {
        if (!Session::checkToken('post')) {
            echo json_encode(['success' => false, 'message' => Text::_('JINVALID_TOKEN')], JSON_THROW_ON_ERROR);
            $app->close();

            return;
        }

        session_write_close();

        $abbreviation = $app->getInput()->getCmd('abbreviation', '');

        if (empty($abbreviation)) {
            echo json_encode(['success' => false, 'message' => 'No abbreviation provided'], JSON_THROW_ON_ERROR);
            $app->close();

            return;
        }

        try {
            BibleImporter::removeTranslation($abbreviation);

            echo json_encode([
                'success' => true,
                'message' => Text::sprintf('LIB_CWMSCRIPTURE_BIBLE_REMOVED', strtoupper($abbreviation)),
            ], JSON_THROW_ON_ERROR);
        } catch (\Throwable $e) {
            echo json_encode([
                'success' => false,
                'message' => SafeText::redact($e->getMessage()),
            ], JSON_THROW_ON_ERROR);
        }

        $app->close();
    }

    /**
     * Remove all installed translations and their verses.
     *
     * @param   \Joomla\CMS\Application\CMSApplicationInterface  $app  Application
     *
     * @return  void
     *
     * @since  1.1.33
     */
    private function ajaxRemoveAllTranslations($app): void
    {
        if (!Session::checkToken('post')) {
            echo json_encode(['success' => false, 'message' => Text::_('JINVALID_TOKEN')], JSON_THROW_ON_ERROR);
            $app->close();

            return;
        }

        session_write_close();

        try {
            $count = BibleImporter::removeAllTranslations();

            echo json_encode([
                'success' => true,
                'message' => Text::sprintf('LIB_CWMSCRIPTURE_BIBLE_REMOVED_ALL', $count),
            ], JSON_THROW_ON_ERROR);
        } catch (\Throwable $e) {
            echo json_encode([
                'success' => false,
                'message' => SafeText::redact($e->getMessage()),
            ], JSON_THROW_ON_ERROR);
        }

        $app->close();
    }

    /**
     * Re-download all installed getbible translations from the API.
     *
     * @param   \Joomla\CMS\Application\CMSApplicationInterface  $app  Application
     *
     * @return  void
     *
     * @since  1.1.33
     */
    private function ajaxUpdateAllTranslations($app): void
    {
        if (!Session::checkToken('post')) {
            echo json_encode(['success' => false, 'message' => Text::_('JINVALID_TOKEN')], JSON_THROW_ON_ERROR);
            $app->close();

            return;
        }

        session_write_close();

        try {
            @set_time_limit(0);

            $db = Factory::getContainer()->get(DatabaseInterface::class);

            if (BibleImporter::hasUpdateColumns($db)) {
                // Only the copies GetBible has changed, and the ones whose
                // version isn't known, are fetched again.
                TranslationUpdates::check($this->params());
                $rows = TranslationUpdates::needingUpdate();
            } else {
                $query = $db->createQuery()
                    ->select($db->quoteName('abbreviation'))
                    ->from($db->quoteName('#__bsms_bible_translations'))
                    ->where($db->quoteName('installed') . ' = 1')
                    ->where($db->quoteName('source') . ' = ' . $db->quote('getbible'));
                $db->setQuery($query);
                $rows = $db->loadColumn();
            }

            $updated = 0;
            $failed  = 0;
            $total   = \count($rows);

            foreach ($rows as $abbr) {
                $count = BibleImporter::downloadAndImport($abbr, true);

                if ($count > 0) {
                    $updated++;
                } else {
                    $failed++;
                }
            }

            echo json_encode([
                'success' => true,
                'updated' => $updated,
                'failed'  => $failed,
                'total'   => $total,
                'message' => $total === 0
                    ? Text::_('LIB_CWMSCRIPTURE_BIBLE_UPDATE_ALL_NONE')
                    : Text::sprintf('LIB_CWMSCRIPTURE_BIBLE_UPDATE_ALL_COMPLETE', $updated, $failed),
            ], JSON_THROW_ON_ERROR);
        } catch (\Throwable $e) {
            echo json_encode([
                'success' => false,
                'message' => SafeText::redact($e->getMessage()),
            ], JSON_THROW_ON_ERROR);
        }

        $app->close();
    }

    /**
     * Sync translations from API.Bible using the configured API key.
     *
     * @param   \Joomla\CMS\Application\CMSApplicationInterface  $app  Application
     *
     * @return  void
     *
     * @since  1.1.33
     */
    private function ajaxSyncApiBible($app): void
    {
        if (!Session::checkToken('post')) {
            echo json_encode(['success' => false, 'message' => Text::_('JINVALID_TOKEN')], JSON_THROW_ON_ERROR);
            $app->close();

            return;
        }

        session_write_close();

        try {
            // Prefer the live key from the form (user may not have saved yet).
            // It is read from the POST body only: a key in the query string
            // would be written to access logs and browser history.
            $liveKey = $app->getInput()->post->getString('api_key', '');
            $apiKey  = !empty($liveKey) ? $liveKey : (string) $this->params()->get('api_bible_api_key', '');

            if (empty($apiKey)) {
                echo json_encode([
                    'success' => false,
                    'message' => Text::_('LIB_CWMSCRIPTURE_API_BIBLE_KEY_REQUIRED'),
                ], JSON_THROW_ON_ERROR);
                $app->close();

                return;
            }

            $http     = (new HttpFactory())->getHttp();
            $response = $http->get(
                'https://rest.api.bible/v1/bibles',
                ['api-key' => $apiKey],
                30
            );

            $httpCode = $response->getStatusCode();
            $httpBody = (string) $response->getBody();

            if ($httpCode !== 200) {
                $apiError = '';

                try {
                    $decoded = json_decode($httpBody, true, 512, JSON_THROW_ON_ERROR);
                } catch (\JsonException) {
                    $decoded = null;
                }

                if (\is_array($decoded) && isset($decoded['message'])) {
                    $apiError = $decoded['message'];
                } elseif (\is_array($decoded) && isset($decoded['error'])) {
                    $apiError = $decoded['error'];
                }

                $detail = $apiError
                    ? Text::sprintf('LIB_CWMSCRIPTURE_API_BIBLE_SYNC_FAILED_DETAIL', $httpCode, $apiError)
                    : Text::sprintf('LIB_CWMSCRIPTURE_API_BIBLE_SYNC_FAILED_CODE', $httpCode);

                echo json_encode([
                    'success' => false,
                    'message' => $detail,
                ], JSON_THROW_ON_ERROR);
                $app->close();

                return;
            }

            try {
                $data = json_decode($httpBody, true, 512, JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                $data = null;
            }

            if (!\is_array($data) || !isset($data['data'])) {
                $snippet = substr($httpBody, 0, 200);

                echo json_encode([
                    'success' => false,
                    'message' => Text::sprintf(
                        'LIB_CWMSCRIPTURE_API_BIBLE_SYNC_FAILED_DETAIL',
                        $httpCode,
                        'Unexpected response format: ' . $snippet
                    ),
                ], JSON_THROW_ON_ERROR);
                $app->close();

                return;
            }

            $db      = Factory::getContainer()->get(DatabaseInterface::class);
            $count   = 0;
            $listed  = [];
            $hasFlag = ApiBibleAvailability::hasColumn($db);

            foreach ($data['data'] as $bible) {
                $abbr = $this->saveApiBibleRow($db, \is_array($bible) ? $bible : [], $hasFlag);

                if ($abbr === null) {
                    continue;
                }

                $listed[] = $abbr;
                $count++;
            }

            [$removed, $flagged] = $listed !== [] ? $this->pruneApiBible($db, $listed) : [0, 0];
            TranslationCatalog::reset();

            $message = Text::sprintf('LIB_CWMSCRIPTURE_API_BIBLE_SYNC_COMPLETE', $count);

            if ($removed > 0 || $flagged > 0) {
                $message .= ' ' . Text::sprintf('LIB_CWMSCRIPTURE_API_BIBLE_SYNC_PRUNED', $removed, $flagged);
            }

            echo json_encode([
                'success' => true,
                'count'   => $count,
                'removed' => $removed,
                'flagged' => $flagged,
                'message' => $message,
            ], JSON_THROW_ON_ERROR);
        } catch (\Throwable $e) {
            echo json_encode([
                'success' => false,
                'message' => Text::sprintf(
                    'LIB_CWMSCRIPTURE_API_BIBLE_SYNC_FAILED_DETAIL',
                    0,
                    SafeText::redact($e->getMessage())
                ),
            ], JSON_THROW_ON_ERROR);
        }

        $app->close();
    }

    /**
     * Add or update the catalog row for one Bible in the key's list.
     *
     * The mark of a refused Bible is cleared, since the key's list includes it
     * again. A Bible with no id, abbreviation or name is skipped, and so is an
     * abbreviation another source owns.
     *
     * @param   DatabaseInterface     $db       Database driver
     * @param   array<string, mixed>  $bible    One entry of the key's Bible list
     * @param   bool                  $hasFlag  Whether the table has the unavailable column
     *
     * @return  ?string  The abbreviation saved, or null when the Bible was skipped
     *
     * @since   __DEPLOY_VERSION__
     */
    private function saveApiBibleRow(DatabaseInterface $db, array $bible, bool $hasFlag): ?string
    {
        $bibleId  = $bible['id'] ?? '';
        $name     = $bible['name'] ?? ($bible['nameLocal'] ?? '');
        $abbr     = strtolower($bible['abbreviation'] ?? $bible['abbreviationLocal'] ?? '');
        $language = $bible['language']['id'] ?? 'en';

        if (empty($bibleId) || empty($abbr) || empty($name)) {
            return null;
        }

        $abbr = substr($abbr, 0, 20);

        $query = $db->createQuery()
            ->select($db->quoteName(['id', 'source']))
            ->from($db->quoteName('#__bsms_bible_translations'))
            ->where($db->quoteName('abbreviation') . ' = :abbr')
            ->bind(':abbr', $abbr);
        $db->setQuery($query);
        $existing = $db->loadObject();

        if ($existing && $existing->source !== 'api_bible') {
            return null;
        }

        if ($existing) {
            $query = $db->createQuery()
                ->update($db->quoteName('#__bsms_bible_translations'))
                ->set($db->quoteName('name') . ' = :name')
                ->set($db->quoteName('language') . ' = :lang')
                ->set($db->quoteName('provider_id') . ' = :pid')
                ->where($db->quoteName('id') . ' = ' . (int) $existing->id)
                ->bind(':name', $name)
                ->bind(':lang', $language)
                ->bind(':pid', $bibleId);

            // The key's list includes it, so it can be fetched again.
            if ($hasFlag) {
                $query->set($db->quoteName(ApiBibleAvailability::COLUMN) . ' = NULL');
            }

            $db->setQuery($query);
            $db->execute();
        } else {
            $source = 'api_bible';
            $query  = $db->createQuery()
                ->insert($db->quoteName('#__bsms_bible_translations'))
                ->columns($db->quoteName(['abbreviation', 'name', 'language', 'source', 'provider_id']))
                ->values(':abbr2, :name2, :lang2, :source2, :pid2')
                ->bind(':abbr2', $abbr)
                ->bind(':name2', $name)
                ->bind(':lang2', $language)
                ->bind(':source2', $source)
                ->bind(':pid2', $bibleId);
            $db->setQuery($query);
            $db->execute();
        }

        return $abbr;
    }

    /**
     * Remove or flag the API.Bible rows the key's list no longer includes.
     *
     * Runs only after a full, non-empty list came back, so a failed or empty
     * reply never empties the catalog. Rows messages use, and the default
     * version, are kept and flagged; so is every row when usage can't be read.
     *
     * @param   DatabaseInterface  $db      Database driver
     * @param   list<string>       $listed  Abbreviations the key's list includes
     *
     * @return  array{0: int, 1: int}  Rows removed, rows flagged
     *
     * @since   __DEPLOY_VERSION__
     */
    private function pruneApiBible(DatabaseInterface $db, array $listed): array
    {
        $query = $db->createQuery()
            ->select($db->quoteName(['id', 'abbreviation', 'source', 'installed']))
            ->from($db->quoteName('#__bsms_bible_translations'))
            ->where($db->quoteName('source') . ' = ' . $db->quote('api_bible'))
            ->where($db->quoteName('installed') . ' = 0');
        $rows = $db->setQuery($query)->loadObjectList() ?: [];

        $usage     = ApiBibleAvailability::usageCounts($db);
        $protected = array_filter([(string) $this->params()->get('default_version', '')]);
        $plan      = ApiBibleAvailability::plan($rows, $listed, $usage === null ? null : array_keys($usage), $protected);

        ApiBibleAvailability::apply($db, $plan);

        return [\count($plan['delete']), ApiBibleAvailability::hasColumn($db) ? \count($plan['flag']) : 0];
    }

    /**
     * Remove non-installed translation records from a provider.
     *
     * @param   \Joomla\CMS\Application\CMSApplicationInterface  $app  Application
     *
     * @return  void
     *
     * @since  1.1.33
     */
    private function ajaxCleanupProvider($app): void
    {
        if (!Session::checkToken('post')) {
            echo json_encode(['success' => false, 'message' => Text::_('JINVALID_TOKEN')], JSON_THROW_ON_ERROR);
            $app->close();

            return;
        }

        $source = $app->getInput()->getCmd('source', '');

        if (empty($source)) {
            echo json_encode(['success' => false, 'message' => 'No source provided'], JSON_THROW_ON_ERROR);
            $app->close();

            return;
        }

        try {
            $count = BibleImporter::removeProviderEntries($source);

            echo json_encode([
                'success' => true,
                'count'   => $count,
                'message' => Text::sprintf('LIB_CWMSCRIPTURE_PROVIDER_CLEANUP_DONE', $count),
            ], JSON_THROW_ON_ERROR);
        } catch (\Throwable $e) {
            echo json_encode([
                'success' => false,
                'message' => SafeText::redact($e->getMessage()),
            ], JSON_THROW_ON_ERROR);
        }

        $app->close();
    }

    /**
     * Save scripture params to the plugin's #__extensions row.
     *
     * @param   \Joomla\CMS\Application\CMSApplicationInterface  $app  Application
     *
     * @return  void
     *
     * @since  1.1.33
     */
    private function ajaxSaveParams($app): void
    {
        if (!Session::checkToken('post')) {
            echo json_encode(['success' => false, 'message' => Text::_('JINVALID_TOKEN')], JSON_THROW_ON_ERROR);
            $app->close();

            return;
        }

        // The same gate as every other action. handle() has already applied it;
        // it is repeated here so this method does not rely on its caller.
        if (!self::mayManage($app)) {
            echo json_encode(['success' => false, 'message' => Text::_('JLIB_APPLICATION_ERROR_ACCESS_FORBIDDEN')], JSON_THROW_ON_ERROR);
            $app->close();

            return;
        }

        try {
            $input  = $app->getInput();
            $params = ScriptureParamsHelper::getParams();

            // Update only known scripture keys
            $keys = ['provider_getbible', 'gdpr_mode', 'provider_api_bible', 'api_bible_api_key', 'cache_days', 'default_version'];

            foreach ($keys as $key) {
                $value = $input->getString($key, null);

                if ($value !== null) {
                    $params->set($key, $value);
                }
            }

            ScriptureParamsHelper::save($params);

            echo json_encode(['success' => true], JSON_THROW_ON_ERROR);
        } catch (\Throwable $e) {
            echo json_encode([
                'success' => false,
                'message' => SafeText::redact($e->getMessage()),
            ], JSON_THROW_ON_ERROR);
        }

        $app->close();
    }
}
