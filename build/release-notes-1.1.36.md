Downloaded Bible translations can now be kept up to date.

- **The translations manager shows an Update button on a translation GetBible has changed** since it was downloaded. It also appears on a copy downloaded before versions were recorded, and an **Updates available** filter lists them. The check runs at most once a day, and never with GDPR mode on or GetBible turned off.
- **Update All downloads only the translations that need it,** and says so when none do.
- **An update can't leave a translation half-downloaded.** Every book is fetched first, then the new copy replaces the old one at once. If anything fails, the site keeps the copy it had.

The library adds three columns to the translations table when it updates. Existing rows and older consumers keep working without them.

For developers:
- `TranslationUpdates` compares downloaded copies with GetBible: `check()` runs the daily comparison, and `status()`, `outdated()` and `needingUpdate()` read only what is stored.
