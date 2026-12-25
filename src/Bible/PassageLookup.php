<?php

/**
 * Part of CWM Scripture Library
 *
 * @package    CWM.Library.Scripture
 * @copyright  (C) 2026 CWM Team All rights reserved
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 * @link       https://www.christianwebministries.org
 */

namespace CWM\Library\Scripture\Bible;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * The answer to a passage lookup: the passage, and which copy served it.
 *
 * @since  __DEPLOY_VERSION__
 */
final class PassageLookup
{
    /**
     * Record a lookup's answer.
     *
     * @param   BiblePassageResult  $result     The passage; without text when nothing served it
     * @param   string              $requested  The abbreviation asked for
     * @param   string              $version    The abbreviation that served the text, or the requested one
     * @param   string              $provider   The provider that served the text, or the last one tried
     * @param   bool                $transient  Whether the last failure may succeed on a retry
     * @param   bool                $fallback   Whether a different translation was served, not a copy of the same text
     *
     * @since   __DEPLOY_VERSION__
     */
    public function __construct(
        public readonly BiblePassageResult $result,
        public readonly string $requested,
        public readonly string $version,
        public readonly string $provider,
        public readonly bool $transient = false,
        public readonly bool $fallback = false,
    ) {
    }

    /**
     * Whether the lookup found text.
     *
     * @return  bool
     *
     * @since   __DEPLOY_VERSION__
     */
    public function hasText(): bool
    {
        return $this->result->hasText();
    }
}
