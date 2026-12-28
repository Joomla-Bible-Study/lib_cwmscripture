<?php

/**
 * Part of CWM Scripture Library
 *
 * @package    CWM.Library.Scripture
 * @copyright  (C) 2026 CWM Team All rights reserved
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 * @link       https://www.christianwebministries.org
 */

namespace CWM\Library\Scripture\Helper;

use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * The CWM Scripture content plugin: which installed plugin it is, and whether
 * it is enabled.
 *
 * The plugin is `plg_content_cwmscripture`. Earlier releases installed it as
 * `plg_content_scripturelinks`, an element another, unrelated extension also
 * uses. A plugin under that older element counts only when its manifest names
 * a CWM namespace, so this library never reads another extension's settings,
 * calls its endpoints or enables it.
 *
 * @since  __DEPLOY_VERSION__
 */
final class ScriptureContentPlugin
{
    /**
     * The plugin group.
     *
     * @var    string
     * @since  __DEPLOY_VERSION__
     */
    public const FOLDER = 'content';

    /**
     * The plugin's element.
     *
     * @var    string
     * @since  __DEPLOY_VERSION__
     */
    public const ELEMENT = 'cwmscripture';

    /**
     * The element earlier releases installed the plugin under.
     *
     * @var    string
     * @since  __DEPLOY_VERSION__
     */
    public const LEGACY_ELEMENT = 'scripturelinks';

    /**
     * The namespace prefix every CWM extension's manifest declares.
     *
     * @var    string
     * @since  __DEPLOY_VERSION__
     */
    public const NAMESPACE_PREFIX = 'CWM\\';

    /**
     * The plugin's `#__extensions` row, once read; false when none is ours.
     *
     * @var    array<string, mixed>|false|null
     * @since  __DEPLOY_VERSION__
     */
    private static array|false|null $row = null;

    /**
     * The element the installed CWM Scripture content plugin has.
     *
     * @return  string|null  ELEMENT, LEGACY_ELEMENT, or null when it isn't installed
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function element(): ?string
    {
        $row = self::row();

        return $row === null ? null : (string) $row['element'];
    }

    /**
     * Whether the installed plugin still has its earlier element.
     *
     * @return  bool
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function isLegacy(): bool
    {
        return self::element() === self::LEGACY_ELEMENT;
    }

    /**
     * Whether the CWM Scripture content plugin is installed and enabled.
     *
     * @return  bool
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function isEnabled(): bool
    {
        $element = self::element();

        return $element !== null && PluginHelper::isEnabled(self::FOLDER, $element);
    }

    /**
     * The plugin's `#__extensions` row: element, enabled, params and
     * manifest_cache.
     *
     * @return  array<string, mixed>|null  The row, or null when it isn't installed or can't be read
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function row(): ?array
    {
        if (self::$row === null) {
            try {
                $db    = Factory::getContainer()->get(DatabaseInterface::class);
                $query = $db->createQuery()
                    ->select($db->quoteName(['element', 'enabled', 'params', 'manifest_cache']))
                    ->from($db->quoteName('#__extensions'))
                    ->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
                    ->where($db->quoteName('folder') . ' = ' . $db->quote(self::FOLDER))
                    ->whereIn($db->quoteName('element'), [self::ELEMENT, self::LEGACY_ELEMENT], ParameterType::STRING);
                $db->setQuery($query);

                self::$row = self::choose($db->loadAssocList() ?: []) ?? false;
            } catch (\Throwable) {
                return null;
            }
        }

        return self::$row === false ? null : self::$row;
    }

    /**
     * Pick the CWM Scripture content plugin from rows of either element.
     *
     * The current element wins. A row under the older element is taken only
     * when it is a CWM build.
     *
     * @param   list<array<string, mixed>>  $rows  `#__extensions` rows with element and manifest_cache
     *
     * @return  array<string, mixed>|null  The row, or null when neither is ours
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function choose(array $rows): ?array
    {
        $legacy = null;

        foreach ($rows as $row) {
            if (($row['element'] ?? '') === self::ELEMENT) {
                return $row;
            }

            if (($row['element'] ?? '') === self::LEGACY_ELEMENT && self::isOurs((string) ($row['manifest_cache'] ?? ''))) {
                $legacy = $row;
            }
        }

        return $legacy;
    }

    /**
     * Whether an extension's manifest cache names a CWM namespace.
     *
     * @param   string  $manifestCache  The `manifest_cache` JSON from `#__extensions`
     *
     * @return  bool
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function isOurs(string $manifestCache): bool
    {
        $cache = json_decode($manifestCache, true);

        return \is_array($cache)
            && \is_string($cache['namespace'] ?? null)
            && str_starts_with(ltrim($cache['namespace'], '\\'), self::NAMESPACE_PREFIX);
    }

    /**
     * Forget the row read, so the next call reads it again.
     *
     * For installers that change the row, and for tests.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function reset(): void
    {
        self::$row = null;
    }
}
