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

use CWM\Library\Scripture\Book\BookCodes;
use CWM\Library\Scripture\Helper\SafeText;
use CWM\Library\Scripture\Helper\ScriptureHelper;
use CWM\Library\Scripture\Helper\ScriptureReference;
use Joomla\CMS\Factory;
use Joomla\CMS\Log\Log;
use Joomla\Database\DatabaseInterface;
use Joomla\Http\HttpFactory;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Abstract base class for Bible providers.
 *
 * Provides shared utilities: book name mapping, cache read/write, HTTP fetching.
 *
 * @since  1.0.0
 */
abstract class AbstractBibleProvider implements BibleProviderInterface
{
    /**
     * How many times httpGet() attempts a request before giving up.
     *
     * Counts the first attempt, so 3 means one try and two retries.
     *
     * @var  int
     *
     * @since  1.0.0
     */
    private const int HTTP_MAX_RETRIES = 3;

    /**
     * Whether the cwmscripture.bible log category has been registered.
     *
     * @var  bool
     *
     * @since  1.0.0
     */
    private static bool $loggerRegistered = false;

    /**
     * How long a cached passage stays fresh, in seconds.
     *
     * ⚠️ Deleted by the 1.1.13 refactor while the code that reads it stayed.
     * An undeclared property reads as null, so `time() + $this->cacheTtl`
     * became `time()` and every cached passage expired the instant it was
     * written — the cache table filled up and never served a hit.
     *
     * @var  int
     *
     * @since  1.0.0
     */
    protected int $cacheTtl = 86400;

    /**
     * Whether the last httpGet() failure was transient, and so worth retrying.
     *
     * ⚠️ Also deleted by that refactor, while four assignments to it remained.
     * Writing to an undeclared property is deprecated in PHP 8.2 and becomes an
     * error in PHP 9, so this was a forward-compatibility break as well as a
     * behavioural one.
     *
     * @var  bool
     *
     * @since  1.0.0
     */
    protected bool $lastErrorTransient = false;

    /**
     * Get the database driver.
     *
     * ⚠️ Deleted by the 1.1.13 refactor even though this class calls it five
     * times. Every database-touching path — the passage cache, local verse
     * lookup — fataled from that release onward.
     *
     * @return  DatabaseInterface
     *
     * @since  1.0.0
     */
    protected function getDatabase(): DatabaseInterface
    {
        return Factory::getContainer()->get(DatabaseInterface::class);
    }

    /**
     * Whether the last error was transient (retryable).
     *
     * Public API: Proclaim's CwmscriptureLookupHelper asks this to decide
     * whether a lookup failure is worth reporting to the user.
     *
     * @return  bool
     *
     * @since  1.0.0
     */
    public function isLastErrorTransient(): bool
    {
        return $this->lastErrorTransient;
    }

    /**
     * Set the cache TTL in seconds.
     *
     * Public API: Proclaim sets this from its own cache-days setting, in both
     * Cwmshowscripture and CwmscriptureLookupHelper. The value is held to at
     * least an hour, and to at most the provider's {@see maxCacheAge()}.
     *
     * @param   int  $seconds  TTL in seconds
     *
     * @return  void
     *
     * @since  1.0.0
     */
    public function setCacheTtl(int $seconds): void
    {
        $this->cacheTtl = max(3600, $seconds);
        $maxAge         = $this->maxCacheAge();

        if ($maxAge !== null) {
            $this->cacheTtl = min($this->cacheTtl, $maxAge);
        }
    }

    /**
     * The longest a cached passage from this provider may be served, in
     * seconds, whatever the site's cache setting says.
     *
     * A provider whose terms limit caching returns that limit. It caps the
     * TTL new passages are written with, and readCache() refuses rows older
     * than it, including rows written before the limit applied.
     *
     * @return  ?int  The limit, or null for none
     *
     * @since  1.1.34
     */
    protected function maxCacheAge(): ?int
    {
        return null;
    }

    /**
     * Register the Joomla logger for the cwmscripture.bible category.
     *
     * Call once before any Log::add() calls. Safe to call multiple times.
     *
     * ⚠️ Removed by accident in 1.1.13, restored in 1.1.15. It is public API —
     * Proclaim calls it from two site helpers and the CWM Scripture content
     * plugin calls it twice — so its removal fataled any front-end page that
     * rendered scripture (Proclaim#1789 investigation). It also silently
     * stopped this class's own logging: the Log::add() calls below still name
     * the cwmscripture.bible category, and Joomla discards entries for a
     * category no logger is registered for, so two releases of scripture
     * diagnostics went nowhere.
     *
     * Do not remove without deprecating it first and giving consumers a
     * release to move.
     *
     * @return  void
     *
     * @since  1.0.0
     */
    public static function registerLogger(): void
    {
        if (!self::$loggerRegistered) {
            Log::addLogger(
                ['text_file' => 'cwmscripture.bible.php'],
                Log::ALL,
                ['cwmscripture.bible']
            );
            self::$loggerRegistered = true;
        }
    }

    /**
     * Convert Proclaim book number (101-166) to standard (1-66).
     *
     * @param   int  $proclaimBook  Proclaim book number
     *
     * @return  int  Standard book number, or 0 if invalid
     *
     * @since  1.0.0
     */
    public static function proclaimToStandard(int $proclaimBook): int
    {
        return BookCodes::toStandard($proclaimBook);
    }

    /**
     * Convert standard book number (1-66) to Proclaim (101-166).
     *
     * @param   int  $standardBook  Standard book number
     *
     * @return  int  Proclaim book number
     *
     * @since  1.0.0
     */
    public static function standardToProclaim(int $standardBook): int
    {
        return BookCodes::toProclaim($standardBook);
    }

    /**
     * The OSIS/USFM code for a standard book number.
     *
     * @param   int  $standardBook  Standard book number (1-66)
     *
     * @return  string  Book code, or an empty string when out of range
     *
     * @since  1.1.11
     */
    public static function bookCode(int $standardBook): string
    {
        return BookCodes::code($standardBook);
    }

    /**
     * The OSIS/USFM code for a Proclaim book number (101-173).
     *
     * @param   int  $proclaimBook  Proclaim book number
     *
     * @return  string  Book code, or an empty string when there is no standard equivalent
     *
     * @since  1.1.11
     */
    public static function bookCodeForProclaim(int $proclaimBook): string
    {
        return BookCodes::forProclaim($proclaimBook);
    }

    /**
     * Serve a single-chapter book's verse written without its chapter, such as
     * "Jude 5", through the structured path.
     *
     * Each provider's own string path reads "Jude 5" as chapter 5, which the book
     * doesn't have. The structured path formats it as "Jude 1:5" first, and a
     * reference with a colon never comes back here.
     *
     * @param   string  $reference    Human-readable reference
     * @param   string  $translation  Translation abbreviation
     *
     * @return  BiblePassageResult|null  The passage, labelled with the caller's reference, or null for any other reference
     *
     * @since   1.1.32
     */
    protected function singleChapterPassage(string $reference, string $translation): ?BiblePassageResult
    {
        if (str_contains($reference, ':')) {
            return null;
        }

        $ref = ScriptureHelper::parseReference($reference);

        if ($ref === null || $ref->verseBegin === 0 || !ScriptureHelper::isSingleChapterBook($ref->booknumber)) {
            return null;
        }

        $result = $this->getPassageFor($ref, $translation);

        return new BiblePassageResult(
            text: $result->text,
            reference: $reference,
            translation: $result->translation,
            copyright: $result->copyright,
            isHtml: $result->isHtml
        );
    }

    /**
     * Fetch a passage from an already-structured reference.
     *
     * The structured entry point. `getPassage()` takes a string, so a caller
     * holding a parsed reference had to render it to a name and hand that over,
     * and the provider then recovered the book from that name by string
     * matching — a round trip through the least reliable representation
     * available, and the reason scripture broke on translated sites (#1688).
     *
     * This default preserves that behaviour exactly, so a provider that has not
     * been converted is unaffected: it renders the reference and calls the
     * string method. A converted provider overrides this with the real fetch and
     * reduces its own `getPassage()` to parse-and-delegate, which is what
     * removes the round trip rather than routing around it.
     *
     * Deliberately **not** declared on `BibleProviderInterface`. Every provider
     * extends this class, so they all inherit it; adding it to the interface is
     * the one change that would break an implementor outside this repository,
     * and it buys nothing until every provider has been converted.
     *
     * @param   ScriptureReference  $ref          Parsed reference
     * @param   string              $translation  Translation abbreviation
     *
     * @return  BiblePassageResult
     *
     * @since   1.1.13
     */
    public function getPassageFor(ScriptureReference $ref, string $translation): BiblePassageResult
    {
        $reference = ScriptureHelper::formatReference(
            $ref->booknumber,
            $ref->chapterBegin,
            $ref->verseBegin,
            $ref->chapterEnd,
            $ref->verseEnd
        );

        // formatReference() returns '' for an unknown book or a missing chapter.
        // Passing that on would have the provider fail against an empty string
        // and report it as the reference, so answer with what the caller gave us.
        if ($reference === '') {
            return new BiblePassageResult(
                reference: $ref->referenceText,
                translation: $translation
            );
        }

        return $this->getPassage($reference, $translation);
    }

    /**
     * Resolve a book name, or an unambiguous abbreviation of one, to its code.
     *
     * ⚠️ BOOK_NAMES is English, and callers hand this the name a site displays.
     * `ScriptureHelper::getBookName()` returns `Text::_()` of the book's key, so
     * on any of the thirteen translated languages that name arrives as "Žalm" or
     * "Juan" and matched nothing here — every remote provider then had no code
     * to send and returned an empty passage (#1688).
     *
     * ScriptureHelper is asked first: it holds the 187-entry abbreviation table
     * and a map of the *translated* names, both exact-match. Only when it has no
     * answer does the English table below run, so a site whose language pack is
     * missing behaves exactly as it did before.
     *
     * Exact match before prefix match. The prefix pass is what makes typed
     * abbreviations work, but it must only answer when exactly one book matches:
     * five books begin "Jo", and returning whichever came first in the table
     * meant "Jo" silently resolved to Joshua and never John (#1688).
     *
     * @param   string  $bookName  A book name or abbreviation, in any language
     *
     * @return  string  Book code, or an empty string when unknown or ambiguous
     *
     * @since  1.1.11
     */
    public static function resolveBookCode(string $bookName): string
    {
        $normalized = strtolower(trim($bookName));

        if ($normalized === '') {
            return '';
        }

        $proclaimBook = ScriptureHelper::getBookNumber($bookName);

        if ($proclaimBook > 0) {
            $code = self::bookCodeForProclaim($proclaimBook);

            if ($code !== '') {
                return $code;
            }
        }

        foreach (BookCodes::names() as $num => $name) {
            if (strtolower($name) === $normalized) {
                return self::bookCode($num);
            }
        }

        $matches = [];

        foreach (BookCodes::names() as $num => $name) {
            if (str_starts_with(strtolower($name), $normalized)) {
                $matches[] = $num;
            }
        }

        return \count($matches) === 1 ? self::bookCode($matches[0]) : '';
    }

    /**
     * Get a book name by standard book number.
     *
     * @param   int  $bookNumber  Standard book number (1-66)
     *
     * @return  string  Book name or empty string
     *
     * @since  1.0.0
     */
    public static function getBookName(int $bookNumber): string
    {
        return BookCodes::name($bookNumber);
    }

    /**
     * Every English book name, keyed by standard book number.
     *
     * `getBookName()` answers for one book, and until `BookCodes` existed
     * nothing returned the table. A consumer that wanted to scan it had only
     * one option — reflection against `BOOK_NAMES`, then a `protected` constant
     * — and CWMLivingWord took it, which is how moving the constant into
     * `BookCodes` broke a consumer with no deprecation signal (CWMLivingWord#118).
     *
     * `BookCodes::names()` is the canonical accessor and new code should call it
     * directly. This delegate exists so the whole book API stays reachable from
     * one class, matching `bookCode()`, `getBookName()` and the rest.
     *
     * ⚠️ English. To resolve a name a site displays, use `resolveBookCode()`,
     * which consults the translated names and abbreviations first (#1688).
     *
     * @return  array<int, string>
     *
     * @since  1.1.13
     */
    public static function bookNames(): array
    {
        return BookCodes::names();
    }

    /**
     * Read a cached passage from the scripture_cache table.
     *
     * @param   string  $provider     Provider name
     * @param   string  $translation  Translation abbreviation
     * @param   string  $reference    Reference string
     *
     * @return  BiblePassageResult|null  Cached result or null if not found/expired
     *
     * @since  1.0.0
     */
    protected function readCache(string $provider, string $translation, string $reference): ?BiblePassageResult
    {
        $db    = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName(['text', 'copyright']))
            ->from($db->quoteName('#__bsms_scripture_cache'))
            ->where($db->quoteName('provider') . ' = :provider')
            ->where($db->quoteName('translation') . ' = :translation')
            ->where($db->quoteName('reference') . ' = :reference')
            ->where($db->quoteName('expires_at') . ' > NOW()')
            ->bind(':provider', $provider)
            ->bind(':translation', $translation)
            ->bind(':reference', $reference);

        $maxAge = $this->maxCacheAge();

        if ($maxAge !== null) {
            $query->where($db->quoteName('created_at') . ' > NOW() - INTERVAL ' . (int) $maxAge . ' SECOND');
        }

        $db->setQuery($query);
        $row = $db->loadObject();

        if (!$row) {
            return null;
        }

        return new BiblePassageResult(
            text: $row->text,
            reference: $reference,
            translation: $translation,
            copyright: $row->copyright ?? '',
            isHtml: $this->cacheHoldsHtml()
        );
    }

    /**
     * Whether the text this provider keeps in the cache is already HTML.
     *
     * GetBible's is: its verses are escaped before they are written. A provider
     * that caches plain text, as API.Bible and Bible Brain do, overrides this to
     * return false and runs what readCache() returns through htmlFromPlain(), so
     * a row written before the escaping existed is escaped on its way out too.
     *
     * @return  bool
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function cacheHoldsHtml(): bool
    {
        return true;
    }

    /**
     * A plain-text result as an HTML one.
     *
     * Every consumer puts a passage's text into the page as it is, so text a
     * provider sends as plain text is escaped here, once, where the result is
     * built. The same applies to a result read back from the cache, which keeps
     * the plain text.
     *
     * @param   BiblePassageResult  $result  A result whose text is plain text
     *
     * @return  BiblePassageResult  A copy whose text is escaped HTML
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function htmlFromPlain(BiblePassageResult $result): BiblePassageResult
    {
        $html            = new BiblePassageResult(
            text: SafeText::plainToHtml($result->text),
            reference: $result->reference,
            translation: $result->translation,
            copyright: $result->copyright,
            isHtml: true
        );
        $html->creditName = $result->creditName;
        $html->creditUrl  = $result->creditUrl;

        return $html;
    }

    /**
     * A copy of a result labelled with the caller's reference.
     *
     * A cached result carries the key it was stored under, which is the
     * formatted reference, not the string the caller typed.
     *
     * @param   BiblePassageResult  $result     The result
     * @param   string              $reference  The reference to show
     *
     * @return  BiblePassageResult
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function relabel(BiblePassageResult $result, string $reference): BiblePassageResult
    {
        $copy            = new BiblePassageResult(
            text: $result->text,
            reference: $reference,
            translation: $result->translation,
            copyright: $result->copyright,
            isHtml: $result->isHtml
        );
        $copy->creditName = $result->creditName;
        $copy->creditUrl  = $result->creditUrl;

        return $copy;
    }

    /**
     * The key a passage is cached under: the formatted reference when the
     * string parses, so "john 3:16", "John  3:16" and "Jn 3:16" share one row
     * instead of each adding their own. A string that doesn't parse keeps its
     * own key.
     *
     * @param   string  $reference  The reference as the caller wrote it
     *
     * @return  string
     *
     * @since   __DEPLOY_VERSION__
     */
    protected static function cacheKeyFor(string $reference): string
    {
        $ref = ScriptureHelper::parseReference($reference);

        if ($ref === null || $ref->booknumber < 1) {
            return $reference;
        }

        $formatted = ScriptureHelper::formatReference(
            $ref->booknumber,
            $ref->chapterBegin,
            $ref->verseBegin,
            $ref->chapterEnd,
            $ref->verseEnd
        );

        return $formatted !== '' ? $formatted : $reference;
    }

    /**
     * Secrets this provider sends, so a log line can never carry one.
     *
     * @return  list<string>
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function logSecrets(): array
    {
        return [];
    }

    /**
     * Options for the HTTP client httpGet() uses.
     *
     * A provider that sends a credential overrides this to turn redirects off,
     * so a redirect cannot carry the key to another host.
     *
     * @return  array<string, mixed>
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function httpOptions(): array
    {
        return [];
    }

    /**
     * Write a passage to the scripture_cache table.
     *
     * @param   string  $provider     Provider name
     * @param   string  $translation  Translation abbreviation
     * @param   string  $reference    Reference string
     * @param   string  $text         The passage text
     * @param   string  $copyright    Copyright notice
     *
     * @return  void
     *
     * @since  1.0.0
     */
    protected function writeCache(
        string $provider,
        string $translation,
        string $reference,
        string $text,
        string $copyright = ''
    ): void {
        $db        = $this->getDatabase();
        $expiresAt = date('Y-m-d H:i:s', time() + $this->cacheTtl);

        // Upsert: delete old entry then insert new
        $query = $db->createQuery()
            ->delete($db->quoteName('#__bsms_scripture_cache'))
            ->where($db->quoteName('provider') . ' = :provider')
            ->where($db->quoteName('translation') . ' = :translation')
            ->where($db->quoteName('reference') . ' = :reference')
            ->bind(':provider', $provider)
            ->bind(':translation', $translation)
            ->bind(':reference', $reference);
        $db->setQuery($query);
        $db->execute();

        $columns = ['provider', 'translation', 'reference', 'text', 'copyright', 'expires_at'];
        $values  = ':provider2, :translation2, :reference2, :text, :copyright, :expires_at';

        $query = $db->createQuery()
            ->insert($db->quoteName('#__bsms_scripture_cache'))
            ->columns($db->quoteName($columns))
            ->values($values)
            ->bind(':provider2', $provider)
            ->bind(':translation2', $translation)
            ->bind(':reference2', $reference)
            ->bind(':text', $text)
            ->bind(':copyright', $copyright)
            ->bind(':expires_at', $expiresAt);
        $db->setQuery($query);
        $db->execute();
    }

    /**
     * Detect HTML responses (DDoS gatekeeper pages).
     *
     * @param   string  $body  Response body to check
     *
     * @return  bool  True if the body appears to be HTML
     *
     * @since  1.0.0
     */
    protected static function isHtmlResponse(string $body): bool
    {
        $trimmed = ltrim($body);

        return str_starts_with($trimmed, '<!') || str_starts_with(strtolower($trimmed), '<html');
    }

    /**
     * Wait between two attempts of a request.
     *
     * @param   int  $seconds  How long
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function pause(int $seconds): void
    {
        sleep($seconds);
    }

    /**
     * Perform an HTTP GET request with retry and backoff.
     *
     * Retries on transient errors (429, 503, timeouts, HTML gatekeeper pages).
     * Non-retryable errors (400, 404) fail immediately.
     *
     * @param   string  $url      The URL to fetch
     * @param   int     $timeout  Timeout in seconds
     *
     * @return  string|null  Response body or null on failure
     *
     * @since  1.0.0
     */
    protected function httpGet(string $url, int $timeout = 10): ?string
    {
        $this->lastErrorTransient = false;
        $factory                  = new HttpFactory();
        $http                     = $factory->getHttp($this->httpOptions());
        $host                     = SafeText::forLog((string) strtok($url, '?'));

        for ($attempt = 1; $attempt <= self::HTTP_MAX_RETRIES; $attempt++) {
            if ($attempt > 1) {
                $delay = (int) pow(2, $attempt - 1);
                Log::add(
                    'Retry ' . ($attempt - 1) . '/' . (self::HTTP_MAX_RETRIES - 1) . ' for ' . $host . ' (waiting ' . $delay . 's)',
                    Log::WARNING,
                    'cwmscripture.bible'
                );
                $this->pause($delay);
            }

            try {
                $response = $http->get($url, [], $timeout);
            } catch (\Exception $e) {
                Log::add(
                    'HTTP request failed (attempt ' . $attempt . '): ' . SafeText::exception($e, $this->logSecrets()),
                    Log::WARNING,
                    'cwmscripture.bible'
                );
                $this->lastErrorTransient = true;

                continue;
            }

            $code = $response->getStatusCode();
            $body = (string) $response->getBody();

            if (\in_array($code, [400, 404], true)) {
                Log::add('HTTP ' . $code . ' from ' . $host . ' (not retryable)', Log::WARNING, 'cwmscripture.bible');
                $this->lastErrorTransient = false;

                return null;
            }

            // A redirect isn't followed when httpOptions() turns that off. Retrying
            // it would only wait and ask again, and its Location is never logged.
            if ($code >= 300 && $code < 400) {
                Log::add('HTTP ' . $code . ' redirect from ' . $host . ' (not followed)', Log::WARNING, 'cwmscripture.bible');
                $this->lastErrorTransient = false;

                return null;
            }

            if (\in_array($code, [429, 503], true)) {
                Log::add('HTTP ' . $code . ' from ' . $host . ' (attempt ' . $attempt . ')', Log::WARNING, 'cwmscripture.bible');
                $this->lastErrorTransient = true;

                continue;
            }

            if ($code === 200) {
                if (self::isHtmlResponse($body)) {
                    Log::add('HTML gatekeeper detected from ' . $host . ' (attempt ' . $attempt . ')', Log::WARNING, 'cwmscripture.bible');
                    $this->lastErrorTransient = true;

                    continue;
                }

                return $body;
            }

            Log::add('HTTP ' . $code . ' from ' . $host . ' (attempt ' . $attempt . ')', Log::WARNING, 'cwmscripture.bible');
            $this->lastErrorTransient = true;
        }

        Log::add('All ' . self::HTTP_MAX_RETRIES . ' attempts exhausted for ' . $host, Log::ERROR, 'cwmscripture.bible');

        return null;
    }
}
