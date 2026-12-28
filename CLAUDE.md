# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project Overview

This is **lib_cwmscripture**, a Joomla 5 library extension (`type="library"`) that provides Bible scripture retrieval, parsing, rendering, and translation management. It is the shared scripture engine used by the CWM Proclaim component and the CWM Scripture content plugin (`plg_content_cwmscripture`).

- **Namespace**: `CWM\Library\Scripture` (PSR-4 rooted at `src/`)
- **Manifest**: `cwmscripture.xml` (Joomla extension manifest)
- **PHP requirement**: 8.3+ until Proclaim 11 is released, then 8.4, as the CWM extensions move together (uses named arguments, `match`, promoted constructor properties, typed `const array`). Matches Proclaim's `"php": "^8.3.0"` requirement: Proclaim bundles this library, so the two floors move together. Development and CI run on PHP 8.5, and a second CI job runs the tests on 8.3. So don't use anything newer than 8.3: no 8.4 property hooks, asymmetric visibility, `new Foo()->bar()` without parentheses or `array_find()` / `array_any()`, and no 8.5 pipe operator (`|>`), `clone()` with properties or `array_first()` / `array_last()`.
- **Joomla requirement**: 5.0+ (`$minimumJoomla` in `script.php`). Keep it at or below the floor of every package that bundles the library: Proclaim (5.4.0) and Living Word (5.0.0). The CWM Scripture package declares none of its own, so this check is its floor too.
- **License**: GPL-2.0-or-later

## Architecture

### Bible Provider System (`src/Bible/`)

A strategy pattern for retrieving scripture passages from multiple sources:

- **`BibleProviderInterface`** — contract: `getPassage()`, `getAvailableTranslations()`, `returnsText()`, `isOfflineCapable()`
- **`AbstractBibleProvider`** — shared utilities: book name/number mappings, DB-backed cache (`#__bsms_scripture_cache`), HTTP with retry/backoff, HTML gatekeeper detection
- **`BibleProviderFactory`** — static factory with caching. `getProviderForTranslation()` resolves providers in priority order: local DB → API.Bible → GetBible.net → fallback. Respects `gdpr_mode` (disables external providers)
- **`TranslationCatalog`** — which translations a site offers, one per text, and which copy serves each. `EQUIVALENTS` lists abbreviations that are the same text in different sources (GetBible `kjv` = API.Bible `engkjv`); preference is a copy downloaded to the site, then GetBible, then API.Bible, then Bible Brain. Every version list (`offered()`) and the enabled-source rule (`servableSources()`) go through it — don't query `#__bsms_bible_translations` for a list anywhere else. Add a pair only after comparing verses from both sources: similar names are often different texts (`asv` vs `asvbt`).
- **`BibleProviderFactory::lookup()`** — the one passage lookup consumers call: the copies of the text in catalog order, each also tried from local verses, then (optionally) the default version and the KJV locally. Returns a `PassageLookup` saying which abbreviation and provider served it and whether it was a fallback to a different translation.
- **Providers**:
  - `LocalProvider` — reads from `#__bsms_bible_verses`, fully offline
  - `GetBibleProvider` — GetBible.net v2 API: `https://query.getbible.net/v2/{translation}/{reference}` for verses within one chapter, and `https://api.getbible.net/v2/{translation}/{book}/{chapter}.json` for chapter-shaped references (see Provider Gotchas)
  - `ApiBibleProvider` — API.Bible REST API with `api-key` header auth, OSIS passage IDs, mandatory FUMS tracking pings

### Book Numbering

Two numbering schemes coexist:
- **Standard (1-66)**: used by `AbstractBibleProvider`, `LocalProvider`, and the `#__bsms_bible_verses` table
- **Proclaim (101-173)**: used by `ScriptureHelper`, `ScriptureReference`, and the Proclaim component (101-166 canonical, 167-173 deuterocanonical)

`AbstractBibleProvider::proclaimToStandard()` / `standardToProclaim()` converts between them.

### Helpers (`src/Helper/`)

- **`ScriptureHelper`** — parses human-readable references (e.g. "Luke 7:36-38") into `ScriptureReference` objects, formats references back to strings, resolves book names/abbreviations via `ABBREVIATIONS` map + Joomla language translations
- **`ScriptureReference`** — value object for a single reference (booknumber, chapter/verse range, version)
- **`ScriptureParamsHelper`** — reads/writes the CWM Scripture content plugin's params (`plg_content_cwmscripture`, or our earlier `plg_content_scripturelinks` build; see `ScriptureContentPlugin`) from `#__extensions`; syncs `gdpr_mode` to Proclaim's `#__bsms_admin` table

### Renderer (`src/Renderer/`)

`ScriptureRenderer` — generates HTML for scripture display in 4 modes: hidden, toggle (collapsible), visible (always shown), and popup (new window). Loads `lib_cwmscripture.scripture-text` web asset.

### Importer (`src/Importer/`)

`BibleImporter` — downloads entire Bible translations from GetBible.net v2 API book-by-book, batch-inserts into `#__bsms_bible_verses` (batch size 500). Core translations (KJV, WEB) are protected from removal. `seedGetBibleCatalog()` populates the translation catalog.

### Form Fields (`src/Field/`)

- `BibleTranslationField` — grouped select (`<optgroup>` by language) with `servable_only` attribute support
- `ApiKeyField` — masked password input with eye toggle
- `TranslationsmanagerField` — renders the full admin UI for scripture settings and translation management; also callable statically via `renderScriptureTab()`

### Frontend Assets (`media/lib_cwmscripture/`)

Web assets registered via `joomla.asset.json`. CSS for scripture text, tooltips, switcher, translations manager. JS for scripture switcher, tooltip, translations manager, and `cwm-fetch.js` utility.

## Database Tables

All tables use `#__bsms_` prefix (shared with Proclaim):
- `#__bsms_bible_translations` — translation catalog (abbreviation, name, language, source, installed status, verse count)
- `#__bsms_bible_verses` — locally stored verse text (translation, book, chapter, verse, text)
- `#__bsms_scripture_cache` — TTL-based cache for external provider responses

SQL files in `sql/`: `install.mysql.utf8.sql`, `uninstall.mysql.utf8.sql`, `updates/mysql/1.0.0.sql`.

## Key Integration Points

- Settings are stored in the `plg_content_cwmscripture` plugin params (accessed via `ScriptureParamsHelper`)
- `TranslationsmanagerField::renderScriptureTab()` can be embedded in any Joomla admin view (used by both the plugin settings page and Proclaim's Admin Center)
- All PHP files are guarded with `\defined('_JEXEC') or die;`
- Logging uses Joomla's `Log` class with category `cwmscripture.bible` → file `cwmscripture.bible.php`

## Installer Gotchas

### Never declare `<uninstall><sql>` in the manifest

Joomla's `LibraryAdapter::checkExtensionInFilesystem()` **uninstalls the installed
library before installing the new one** on every upgrade. Anything in
`<uninstall><sql>` therefore runs on updates, not just on removal. This library
used to point that block at `DROP TABLE` statements, so every upgrade destroyed
`#__bsms_bible_verses` / `#__bsms_bible_translations` — every locally downloaded
translation, gone, with the Local Translations panel coming back empty.

Consequences to keep in mind:

- Table removal belongs in `script.php::uninstall()`, which can check
  `$adapter->getParent()->isPackageUninstall()` (true during the upgrade cycle)
  and refuse to drop tables that `com_proclaim` / `plg_content_cwmscripture`
  still share.
- `sql/uninstall.mysql.utf8.sql` is kept as a statement-free no-op: sites still
  carrying an older manifest reference it by path, and `parseSQLFiles()` resolves
  it against the *installed* extension root.
- After the internal uninstall the route is `update`, so the manifest's
  `<install><sql>` never runs — `script.php::ensureTables()` is what recreates
  the tables on an upgraded site.
- `tests/unit/ManifestTest.php` guards all of the above.

### Update SQL is replayed on every upgrade

`sql/updates/mysql/*.sql` is **not** applied incrementally for this extension.
The upgrade deletes the `#__extensions` row and stores a new one, so when
`InstallerAdapter::parseQueries()` calls `parseSchemaUpdates()` with that new
`extension_id`, no `#__schemas` row exists for it yet and Joomla runs *every*
file, every time.

Consequence: library migrations must be idempotent. `CREATE TABLE IF NOT EXISTS`
and `INSERT IGNORE` are fine; a bare `ALTER TABLE ADD COLUMN` fails on the second
upgrade and takes the whole install with it, because `parseQueries()` throws on a
failed update. Put anything conditional in `script.php`, which can consult
`information_schema` first. `ManifestTest::testUpdateSqlIsIdempotent()` enforces
this.

(Do not conclude from this that `<update><schemas>` is dead for libraries — it is
the live path, and it is what creates `#__bsms_scripture_consumers` on sites
upgrading from 1.1.5. `ensureTables()` cannot do it: that returns early whenever
`#__bsms_bible_translations` already exists.)

### Consumers integrate through `src/consumer.php`, not the class

Install scripts cannot rely on `CWM\Library\Scripture\*` being autoloadable —
Joomla builds its PSR-4 map at request start, and in a package install this
library lands in the same request one step ahead of the consumer. `src/consumer.php`
exists so consumers do not each reinvent the workaround: it self-registers the
namespace, tolerates older library versions, and swallows its own errors.

It lives in `src/` because the packager ships directories only; a loose file at
the library root would be silently omitted from the zip. Callers must use
`require`, not `require_once` — several consumers run in one request, and
`require_once` returns `true` to all but the first.

## Provider Gotchas

### GetBible URL encoding

The GetBible v2 endpoint is `https://query.getbible.net/v2/{translation}/{reference}` where `{reference}` looks like `Luke 7:36-38`. The colon between chapter and verse must be left literal — GetBible does **not** accept `%3A`.

```php
// WRONG — urlencode() converts spaces to + and breaks colons differently than rawurlencode
$ref = urlencode($reference);

// WRONG — rawurlencode() correctly encodes spaces as %20 but also encodes the colon to %3A
$ref = rawurlencode($reference);

// CORRECT — rawurlencode for the rest, then put the colon back
$ref = str_replace('%3A', ':', rawurlencode($reference));
```

Use this pattern in `GetBibleProvider` when building request URLs. Other providers (API.Bible) accept either form, so this is GetBible-specific.

### GetBible: chapters come from the chapter endpoint

The query endpoint serves a verse, or a verse range within one chapter. It gets every chapter-shaped reference wrong, without an error you'd notice:

| Request to `query.getbible.net/v2/kjv/…` | Response |
|---|---|
| `Genesis 1` | **verse 1 only** |
| `Genesis 1-3` | 404 `invalid_reference` |
| `John 3:16-4:2` | 404 `invalid_reference` |
| `Psalm 23:1-99` | 404 (an end verse past the chapter's last verse is an error) |

So `GetBibleProvider` sends whole chapters, chapter ranges and cross-chapter ranges to `https://api.getbible.net/v2/{translation}/{book 1-66}/{chapter}.json`. That's one request per chapter, capped at `MAX_CHAPTERS`, and the verses are sliced to the reference's bounds. Those results are cached under the provider tag `getbible-chapter`, never `getbible`. The query path's old one-verse answers are still sitting under `getbible`, keyed by the same reference strings.

`getPassage()` only takes the chapter route for strings `ScriptureHelper::parseReference()` can read. A verse-less chapter range like `John 3-4` keeps its original path, because what that form means is still an open decision. See `ReferenceParseCompatibilityTest::testChapterRangeIsStillUnsupported()`.

## Code Style

- Joomla Coding Standards (PHPCS with PSR1.Files.SideEffects suppressed for `_JEXEC` guard)
- PHPDoc `@since` tags on all public/protected methods
- Named arguments used in constructor calls (e.g. `new BiblePassageResult(text: ..., reference: ...)`)
- Rendered markup must meet WCAG 2.2 AA. Proclaim's `@axe-core/playwright` suite scans this library's output, and violations are fixed here — Proclaim will not carry exclusions for CWM-owned code. See the Accessibility section in `README.md`.