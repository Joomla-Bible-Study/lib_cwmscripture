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

use CWM\Library\Scripture\Bible\Provider\ApiBibleProvider;
use CWM\Library\Scripture\Bible\Provider\BibleBrainProvider;
use CWM\Library\Scripture\Bible\Provider\GetBibleProvider;
use CWM\Library\Scripture\Bible\Provider\LocalProvider;
use CWM\Library\Scripture\Helper\SafeText;
use CWM\Library\Scripture\Helper\ScriptureReference;
use Joomla\CMS\Factory;
use Joomla\CMS\Log\Log;
use Joomla\Database\DatabaseInterface;
use Joomla\Registry\Registry;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Factory for creating Bible provider instances.
 *
 * @since  1.0.0
 */
class BibleProviderFactory
{
    /**
     * Cached provider instances.
     *
     * @var  array<string, BibleProviderInterface>
     * @since  1.0.0
     */
    private static array $instances = [];

    /**
     * Get a Bible provider by name.
     *
     * @param   string  $name    Provider name: "local", "getbible", "api_bible", or "biblebrain"
     * @param   string  $apiKey  Optional API key (required for api_bible)
     *
     * @return  BibleProviderInterface
     *
     * @throws  \InvalidArgumentException  If provider name is unknown
     *
     * @since  1.0.0
     */
    public static function getProvider(string $name, string $apiKey = ''): BibleProviderInterface
    {
        if (isset(self::$instances[$name])) {
            return self::$instances[$name];
        }

        $provider = match ($name) {
            'local'      => new LocalProvider(),
            'getbible'   => new GetBibleProvider(),
            'api_bible'  => new ApiBibleProvider($apiKey),
            'biblebrain' => new BibleBrainProvider($apiKey),
            default      => throw new \InvalidArgumentException(
                \sprintf('Unknown Bible provider: %s', $name)
            ),
        };

        self::$instances[$name] = $provider;

        return $provider;
    }

    /**
     * Find a suitable provider for a given Bible translation abbreviation.
     *
     * Checks enabled providers in priority order:
     *   1. Local (always enabled, offline)
     *   2. API.Bible (if enabled and translation has source='api_bible')
     *   3. GetBible (if enabled and translation has source='getbible')
     *   4. Fallback: first enabled external provider, then local
     *
     * @param   string    $version      Translation abbreviation (e.g. "kjv", "nlt")
     * @param   Registry  $params       Params with provider_* settings
     *
     * @return  BibleProviderInterface  The best matching provider
     *
     * @since  1.0.0
     */
    public static function getProviderForTranslation(string $version, Registry $params): BibleProviderInterface
    {
        $gdprMode           = (int) $params->get('gdpr_mode', 0) === 1;
        $getbibleEnabled    = !$gdprMode && (int) $params->get('provider_getbible', 1) === 1;
        $apiBibleEnabled    = !$gdprMode && (int) $params->get('provider_api_bible', 0) === 1;
        $apiBibleKey        = (string) $params->get('api_bible_api_key', '');
        $bibleBrainEnabled  = !$gdprMode && (int) $params->get('provider_biblebrain', 0) === 1;
        $bibleBrainKey      = (string) $params->get('biblebrain_api_key', '');

        // Check if version is locally installed
        try {
            $db    = Factory::getContainer()->get(DatabaseInterface::class);
            $query = $db->createQuery()
                ->select('COUNT(*)')
                ->from($db->quoteName('#__bsms_bible_verses'))
                ->where($db->quoteName('translation') . ' = :version')
                ->bind(':version', $version);
            $db->setQuery($query);

            if ((int) $db->loadResult() > 0) {
                return self::getProvider('local');
            }
        } catch (\Throwable $e) {
            Log::add('DB error checking local verses: ' . SafeText::exception($e), Log::ERROR, 'cwmscripture.bible');
        }

        // Check if biblebrain supports this version
        if ($bibleBrainEnabled && !empty($bibleBrainKey)) {
            try {
                $db    = Factory::getContainer()->get(DatabaseInterface::class);
                $query = $db->createQuery()
                    ->select('COUNT(*)')
                    ->from($db->quoteName('#__bsms_bible_translations'))
                    ->where($db->quoteName('abbreviation') . ' = :version')
                    ->where($db->quoteName('source') . ' = ' . $db->quote('biblebrain'))
                    ->bind(':version', $version);
                $db->setQuery($query);

                if ((int) $db->loadResult() > 0) {
                    return self::getProvider('biblebrain', $bibleBrainKey);
                }
            } catch (\Throwable $e) {
                Log::add('DB error checking biblebrain: ' . SafeText::exception($e), Log::ERROR, 'cwmscripture.bible');
            }
        }

        // Check if api_bible supports this version
        if ($apiBibleEnabled && !empty($apiBibleKey)) {
            try {
                $db    = Factory::getContainer()->get(DatabaseInterface::class);
                $query = $db->createQuery()
                    ->select('COUNT(*)')
                    ->from($db->quoteName('#__bsms_bible_translations'))
                    ->where($db->quoteName('abbreviation') . ' = :version')
                    ->where($db->quoteName('source') . ' = ' . $db->quote('api_bible'))
                    ->bind(':version', $version);
                $db->setQuery($query);

                if ((int) $db->loadResult() > 0) {
                    return self::getProvider('api_bible', $apiBibleKey);
                }
            } catch (\Throwable $e) {
                Log::add('DB error checking api_bible: ' . SafeText::exception($e), Log::ERROR, 'cwmscripture.bible');
            }
        }

        // Check if getbible supports this version
        if ($getbibleEnabled) {
            try {
                $db    = Factory::getContainer()->get(DatabaseInterface::class);
                $query = $db->createQuery()
                    ->select('COUNT(*)')
                    ->from($db->quoteName('#__bsms_bible_translations'))
                    ->where($db->quoteName('abbreviation') . ' = :version')
                    ->where($db->quoteName('source') . ' = ' . $db->quote('getbible'))
                    ->bind(':version', $version);
                $db->setQuery($query);

                if ((int) $db->loadResult() > 0) {
                    return self::getProvider('getbible');
                }
            } catch (\Throwable $e) {
                Log::add('DB error checking getbible: ' . SafeText::exception($e), Log::ERROR, 'cwmscripture.bible');
            }
        }

        // Fallback
        Log::add(
            'No provider matched "' . SafeText::forLog($version) . '", falling back to ' . ($getbibleEnabled ? 'getbible' : 'local'),
            Log::WARNING,
            'cwmscripture.bible'
        );

        if ($getbibleEnabled) {
            return self::getProvider('getbible');
        }

        return self::getProvider('local');
    }

    /**
     * Look up a passage the way every consumer should: one copy per text, then
     * the local fallbacks.
     *
     * The copies of the requested text are tried in the catalog's order (a
     * copy downloaded to the site, then GetBible, then API.Bible), so a saved
     * "engkjv" reference is served by the site's own KJV. A copy with no text
     * for the passage hands over to the next one: the local KJV has no
     * Apocrypha, so Tobit still comes from API.Bible. Each copy is also tried
     * from the local verses when its provider has no text.
     *
     * With $fallbackToDefault, a passage no copy serves is then tried locally
     * in the default version and in the bundled KJV, and the answer is marked
     * as a fallback.
     *
     * A version that is neither the default nor in the translation catalog is
     * never requested from a provider and nothing is cached for it. With
     * $fallbackToDefault it is still answered from the local verses, marked as
     * a fallback; without, the result is the empty "unavailable" one, which is
     * what the content plugin's own check gives.
     *
     * @param   string                   $reference          Reference string, e.g. "John 3:16"
     * @param   string                   $version            Requested abbreviation
     * @param   Registry                 $params             Scripture settings (provider_*, keys, gdpr_mode, cache_days, default_version)
     * @param   ScriptureReference|null  $ref                Parsed reference, used by providers that support it
     * @param   bool                     $fallbackToDefault  Whether to fall back to the default version and the KJV
     *
     * @return  PassageLookup
     *
     * @since   1.1.35
     */
    public static function lookup(
        string $reference,
        string $version,
        Registry $params,
        ?ScriptureReference $ref = null,
        bool $fallbackToDefault = true
    ): PassageLookup {
        $default = (string) $params->get('default_version', 'kjv');
        $default = $default !== '' ? $default : 'kjv';
        $rows    = TranslationCatalog::rows();

        // The caller may be a visitor. A version the site doesn't offer reaches no
        // provider and adds no cache row, so a visitor can't spend the site's API
        // quota or grow the cache by naming versions at random. Only the local
        // fallbacks below can answer for it. It fails closed: with the catalog
        // unreadable, only the default is offered.
        $candidates = [];

        if (TranslationCatalog::offers($version, $default, $rows)) {
            $candidates = TranslationCatalog::candidates(
                $version,
                $rows,
                TranslationCatalog::servableSources($params),
                strtolower($version) === strtolower($default) || TranslationCatalog::hasRow($version, $rows)
            );
        }

        $fallbacks = [];

        if ($fallbackToDefault) {
            $fallbacks = array_values(array_unique(array_filter([$default, 'kjv'])));
        }

        $cacheTtl = max(0, (int) $params->get('cache_days', 30)) * 86400;

        return self::lookupThrough(
            $reference,
            $version,
            $ref,
            $candidates,
            $fallbacks,
            static fn (string $abbreviation): BibleProviderInterface => self::getProviderForTranslation($abbreviation, $params),
            static fn (): BibleProviderInterface => self::getProvider('local'),
            $cacheTtl
        );
    }

    /**
     * The lookup itself, with the providers supplied by the caller.
     *
     * @param   string                   $reference   Reference string
     * @param   string                   $requested   Requested abbreviation
     * @param   ScriptureReference|null  $ref         Parsed reference
     * @param   list<string>             $candidates  Copies of the requested text, in order
     * @param   list<string>             $fallbacks   Other versions to try locally, in order
     * @param   callable                 $providerFor  fn(string $abbreviation): BibleProviderInterface
     * @param   callable                 $local        fn(): BibleProviderInterface, the local provider
     * @param   int                      $cacheTtl    Cache lifetime in seconds; 0 keeps each provider's own
     *
     * @return  PassageLookup
     *
     * @since   1.1.35
     */
    public static function lookupThrough(
        string $reference,
        string $requested,
        ?ScriptureReference $ref,
        array $candidates,
        array $fallbacks,
        callable $providerFor,
        callable $local,
        int $cacheTtl = 0
    ): PassageLookup {
        $last         = new BiblePassageResult('', $reference, $requested);
        $lastProvider = '';
        $transient    = false;
        $tried        = [];

        foreach ($candidates as $abbreviation) {
            $abbreviation = (string) $abbreviation;
            $tried[]      = strtolower($abbreviation);

            try {
                $provider = $providerFor($abbreviation);

                if ($cacheTtl > 0 && $provider instanceof AbstractBibleProvider) {
                    $provider->setCacheTtl($cacheTtl);
                }

                $result       = self::fetchFrom($provider, $reference, $ref, $abbreviation);
                $lastProvider = $provider->getName();

                if ($result->hasText()) {
                    return new PassageLookup($result, $requested, $abbreviation, $lastProvider);
                }

                $last      = $result;
                $transient = $provider instanceof AbstractBibleProvider && $provider->isLastErrorTransient();

                if ($provider->getName() !== 'local') {
                    $localResult = self::fetchFrom($local(), $reference, $ref, $abbreviation);

                    if ($localResult->hasText()) {
                        return new PassageLookup($localResult, $requested, $abbreviation, 'local');
                    }
                }
            } catch (\Throwable $e) {
                Log::add(
                    'Lookup of "' . SafeText::forLog($reference) . '" (' . SafeText::forLog($abbreviation) . ') failed: '
                        . SafeText::exception($e),
                    Log::WARNING,
                    'cwmscripture.bible'
                );
            }
        }

        foreach ($fallbacks as $fallback) {
            $fallback = (string) $fallback;

            if (\in_array(strtolower($fallback), $tried, true)) {
                continue;
            }

            $tried[] = strtolower($fallback);

            try {
                $result = self::fetchFrom($local(), $reference, $ref, $fallback);

                if ($result->hasText()) {
                    return new PassageLookup($result, $requested, $fallback, 'local', false, true);
                }
            } catch (\Throwable $e) {
                Log::add(
                    'Local fallback for "' . SafeText::forLog($reference) . '" (' . SafeText::forLog($fallback) . ') failed: '
                        . SafeText::exception($e),
                    Log::WARNING,
                    'cwmscripture.bible'
                );
            }
        }

        return new PassageLookup($last, $requested, $requested, $lastProvider, $transient);
    }

    /**
     * Ask a provider for a passage, by the parsed reference when it can take one.
     *
     * @param   BibleProviderInterface   $provider      The provider
     * @param   string                   $reference     Reference string
     * @param   ScriptureReference|null  $ref           Parsed reference
     * @param   string                   $abbreviation  Translation abbreviation
     *
     * @return  BiblePassageResult
     *
     * @since   1.1.35
     */
    private static function fetchFrom(
        BibleProviderInterface $provider,
        string $reference,
        ?ScriptureReference $ref,
        string $abbreviation
    ): BiblePassageResult {
        if ($ref !== null && $ref->booknumber > 0 && method_exists($provider, 'getPassageFor')) {
            return $provider->getPassageFor($ref, $abbreviation);
        }

        return $provider->getPassage($reference, $abbreviation);
    }

    /**
     * Get all available provider names.
     *
     * @return  array<string>
     *
     * @since  1.0.0
     */
    public static function getProviderNames(): array
    {
        return ['local', 'getbible', 'api_bible', 'biblebrain'];
    }

    /**
     * Reset cached instances (useful for testing).
     *
     * @return  void
     *
     * @since  1.0.0
     */
    public static function reset(): void
    {
        self::$instances = [];
    }
}
