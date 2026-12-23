Passages from API.Bible now follow its terms of use: they are cached for 30 days at most, and they credit API.Bible.

- API.Bible passages are cached for at most 30 days, whatever the cache setting says. Its terms require cached content to be refreshed at least every 30 days, and the setting accepts up to a year. Passages cached under a longer setting before this release are fetched again once they are older than 30 days. GetBible and local translations keep the full setting, and the setting's description now mentions the limit.
- API.Bible passages show "Scripture provided by API.Bible", linked to api.bible, after the copyright line. API.Bible asks for this on its free Starter plan, which is the plan the setup wizard's free key gives. Other sources look as before.
- The credit stays when a visitor changes the Bible version and changes back, and it shows in scripture tooltips. A passage that first loaded without a copyright line gets one when the new version has a copyright or credit.

For developers:
- `BiblePassageResult` has `creditName`, `creditUrl` and `hasCredit()`.
- `ScriptureRenderer::copyrightHtml()` renders the copyright line with the credit, and `ScriptureRenderer::creditHtml()` renders the credit alone.
- Passage replies for the tooltip and version switcher can carry a `credit` field with that markup. `copyright` stays plain text.
- A provider can override `AbstractBibleProvider::maxCacheAge()` to limit how long its passages are cached.
