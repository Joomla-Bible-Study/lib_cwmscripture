Translation management no longer depends on the ScriptureLinks content plugin being enabled.

- The Bible translations panel, in Proclaim's Admin Center and in the ScriptureLinks settings, sends its requests to the scripture package's system plugin once a ScriptureLinks release that hosts them is installed. Turning off the content plugin to stop {scripture} tags in articles then leaves translation management working. Until that release, the panel keeps using the content plugin, as before.
- The messages from downloading, updating and removing translations come from this library's own language files. Before, they used Proclaim's, and showed as raw language keys wherever Proclaim's language wasn't loaded, such as the ScriptureLinks settings page.
- When nothing can serve the panel, its warning names the plugin to enable. With a ScriptureLinks release that hosts the panel, that is the system plugin, and enabling it doesn't turn tags back on.
- The count under the translations list reads, for example, "Showing 36 of 245 translations", and the usage badge's tooltip shows its number. Both showed "%d" before.

For developers: `CWM\Library\Scripture\Ajax\TranslationsManagerActions` holds the translations manager's AJAX actions. A plugin hosts them by calling `handle($app, $action, $addResult)` from its com_ajax event. The class checks the user first: the administrator application, with `core.manage` and `core.edit` on `com_plugins`.
