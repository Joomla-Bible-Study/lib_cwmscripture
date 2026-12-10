<?php

/**
 * Stands in for a scripture package system plugin that hosts the translations
 * manager's actions: TranslationsmanagerField looks for this class and method.
 *
 * Loaded only by the tests that need it. Once loaded it stays for the rest of
 * the process, so those tests run in a separate process.
 *
 * @package    CWM.Library.Scripture.Tests
 * @copyright  (C) 2026 CWM Team All rights reserved
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace CWM\Plugin\System\Cwmscripture\Extension;

/**
 * The plugin, reduced to the method the field checks for.
 */
final class Cwmscripture
{
    /**
     * Not called: the field checks only that it exists.
     *
     * @param   object  $event  com_ajax's event
     *
     * @return  void
     */
    public function onAjaxCwmscripture(object $event): void
    {
    }
}
