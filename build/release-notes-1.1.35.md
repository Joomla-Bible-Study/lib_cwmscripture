Each Bible translation is offered once, and passages are looked up in one place for every extension that uses the library.

- **Version lists show each translation once,** even when more than one source carries it. A translation saved under another source's abbreviation stays selectable, so saving a form doesn't change it.
- **A passage comes from the best copy of its translation:** the site's downloaded copy first, then GetBible, then API.Bible, then the site's default version if none has it.
- **The library recognises the CWM Scripture content plugin under its new name,** and its earlier name only for CWM's own build. It never reads another extension's settings or posts to it.

For developers:
- `TranslationCatalog` lists the catalog with one entry per translation: `offered()`, `preferred()`, `rows()` and `candidates()`.
- `BibleProviderFactory::lookup()` returns a `PassageLookup` that names the version and provider that answered, and whether it fell back.
- `ScriptureContentPlugin` says which content plugin is installed and whether it is enabled: `element()`, `isEnabled()` and `isOurs()`.
- `ScriptureParamsHelper::save()` now throws when the content plugin isn't installed, instead of saving nothing.
