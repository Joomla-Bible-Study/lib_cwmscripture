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

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Makes untrusted strings safe to log and to print.
 *
 * References, translation abbreviations and provider text all come from a
 * visitor or from a remote service. This class is the one place that decides
 * how each is neutralised: for a log line, for an HTML page, and for a message
 * that might carry an API key.
 *
 * @since  __DEPLOY_VERSION__
 */
final class SafeText
{
    /**
     * The longest a value gets in a log line, in characters.
     *
     * @var    int
     * @since  __DEPLOY_VERSION__
     */
    public const int LOG_LENGTH = 200;

    /**
     * What replaces a secret in a message.
     *
     * @var    string
     * @since  __DEPLOY_VERSION__
     */
    private const string REDACTED = '[redacted]';

    /**
     * Collapse a value to one short, printable line for a log.
     *
     * A reference or version comes from the visitor, so it can hold a line
     * break that starts a forged log entry, or be long enough to flood the
     * log. Control and format characters, line and paragraph separators and
     * runs of whitespace become one space, invalid UTF-8 is replaced, and the
     * result is cut to LOG_LENGTH characters.
     *
     * @param   string  $value  The untrusted value
     * @param   int     $max    The most characters to keep
     *
     * @return  string
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function forLog(string $value, int $max = self::LOG_LENGTH): string
    {
        $clean = mb_scrub($value, 'UTF-8');
        $clean = (string) preg_replace('/[\p{Cc}\p{Cf}\p{Zl}\p{Zp}]+/u', ' ', $clean);
        $clean = trim((string) preg_replace('/\s+/u', ' ', $clean));

        if (mb_strlen($clean, 'UTF-8') > $max) {
            $clean = mb_substr($clean, 0, $max, 'UTF-8') . '...';
        }

        return $clean;
    }

    /**
     * Take API keys out of a message.
     *
     * Covers `key=` and `api_key=` values in a URL, an `api-key` header, a
     * bearer token, and any literal secret the caller knows, both as given and
     * URL-encoded. A transport error often quotes the whole request URL, which
     * for Bible Brain carries the key.
     *
     * @param   string        $message  The message
     * @param   list<string>  $secrets  Secrets to remove wherever they appear
     *
     * @return  string
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function redact(string $message, array $secrets = []): string
    {
        foreach ($secrets as $secret) {
            if ($secret === '') {
                continue;
            }

            $message = str_replace([$secret, urlencode($secret), rawurlencode($secret)], self::REDACTED, $message);
        }

        $message = (string) preg_replace(
            '/\b((?:api[_-]?)?key|access[_-]?token|token|secret|password)=[^&\s"\'<>]+/i',
            '$1=' . self::REDACTED,
            $message
        );
        $message = (string) preg_replace(
            '/\b(api-key|authorization|x-api-key)(["\']?\s*[:=]\s*["\']?)(?:bearer\s+)?[^\s"\',&]+/i',
            '$1$2' . self::REDACTED,
            $message
        );

        return (string) preg_replace('/\bbearer\s+[A-Za-z0-9._~+\/=-]{8,}/i', 'Bearer ' . self::REDACTED, $message);
    }

    /**
     * An exception's message, ready for a log line.
     *
     * @param   \Throwable    $e        The exception
     * @param   list<string>  $secrets  Secrets to remove wherever they appear
     *
     * @return  string
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function exception(\Throwable $e, array $secrets = []): string
    {
        return self::forLog(self::redact($e->getMessage(), $secrets));
    }

    /**
     * Plain text as HTML: every character that could start markup is escaped.
     *
     * For text a provider sends as plain text, such as API.Bible's and Bible
     * Brain's. Call it once, where the text becomes part of a result.
     *
     * @param   string  $text  Plain text
     *
     * @return  string  HTML
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function plainToHtml(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * Stored text with every tag but `<sup>` neutralised.
     *
     * For verses a site imported and keeps: they are plain text with a verse
     * number's `<sup>` added around it. A literal `<sup>` and `</sup>` pair
     * with no attributes passes; every other `<`, `>` and bare `&` is escaped,
     * so the text shows as typed and can start no element. Entities already in
     * the text are left alone, so `&amp;` is not escaped twice. An unmatched
     * `<sup>` is closed and a stray `</sup>` dropped, so the passage cannot
     * open an element that swallows the page after it.
     *
     * @param   string  $text  Stored verse text, with `<sup>` markers
     *
     * @return  string  HTML
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function supOnly(string $text): string
    {
        $parts = preg_split('#(<sup>|</sup>)#i', $text, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [];
        $out   = '';
        $open  = false;

        foreach ($parts as $part) {
            $tag = strtolower($part);

            if ($tag === '<sup>') {
                if (!$open) {
                    $out .= '<sup>';
                    $open  = true;
                }

                continue;
            }

            if ($tag === '</sup>') {
                if ($open) {
                    $out .= '</sup>';
                    $open  = false;
                }

                continue;
            }

            $out .= htmlspecialchars($part, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', false);
        }

        return $open ? $out . '</sup>' : $out;
    }
}
