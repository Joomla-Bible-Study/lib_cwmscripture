Security hardening for passage lookups and the translations manager.

### Security

- **Passage lookups answer only versions the site serves.** A request for an unknown version no longer reaches a provider or adds a cache row, and lookups are cached under the parsed reference, so differently written references share one entry. Failed lookups are not cached.
- **Text from API.Bible and Bible Brain is escaped before it is shown.** Downloaded verses keep only verse-number markup.
- **The translations manager sends the API.Bible key and its security token in the request body, not the URL,** so they stay out of server and proxy logs. Actions that change data all use the same permission check.
- **Provider keys are removed from logged and returned error messages,** and requests that carry a key no longer follow redirects.
- **Log lines keep visitor-supplied references and versions on one short line.**

### Fixes

- **The tooltip shows a translation's copyright as plain text.**
