The message shown when translation management has nothing serving its requests now names the plugin to enable by its real title.

- In English it named "Content - CWM Scripture Links", a title the ScriptureLinks plugin doesn't have. It now names "Content - ScriptureLinks".
- In Czech, German, Norwegian and Dutch it named the plugin by a machine-translated title, such as "Inhalt – Bibelstellenlinks", which no longer matches the plugin list. Each now uses that language's title, such as "Inhalt - ScriptureLinks".

For developers: translation syncs now keep ScriptureLinks, Proclaim and CWM as written, through `languages.protectedTerms` and cwm-build-tools 1.45.0.
