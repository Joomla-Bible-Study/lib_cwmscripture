API.Bible Bibles the site's key can't fetch are no longer offered.

- **Syncing API.Bible translations removes the Bibles the key no longer offers.** A Bible that messages use, or the default version, is kept and marked unavailable instead, so existing references stay readable in the editor. A failed sync changes nothing.
- **A lookup that API.Bible refuses marks the Bible unavailable.** Only a refusal of the Bible itself counts, confirmed with API.Bible; a missing passage, rate limit or outage changes nothing. The mark clears when a sync finds the Bible in the key's list again.
- **Version lists skip a Bible marked unavailable,** and the translations manager shows it with an "Unavailable" badge.
- **The translations manager's "in use" counts work again.** They counted messages from a table Proclaim changed in 10.1.0 and always showed none; the in-use badges, filter and suggestions now appear.
- Adds an `unavailable_at` column to the translations table, added on update when it's missing.
