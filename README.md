# Odyssey TE Admin - 0.1.0-alpha.3

Optional standalone administration library for **trusted, already installed** Odyssey plugins.

It includes:

- `PluginDashboard`: previous read-only catalog, preserved for backward compatibility.
- `EditablePluginDashboard`: HTML forms to enable/disable and configure typed non-secret settings, escaping plugin names/values.
- `PluginAdministration`: validates a candidate state, updates an optimistic store, then applies it to the live plugin manager.
- `JsonPluginStateStore`: JSON storage, revision compare-and-swap, sidecar file lock and same-directory atomic replacement; directory must preexist and be writable. **Not a multi-host distributed store**.
- `SqlitePluginStateStore`: optional `ext-pdo_sqlite` backend with atomic revision checks and independent state keys. Use a dedicated PDO connection to a private local database; caller-owned transactions are rejected. Single-host only.
- `PluginUpdateView`: shared read-only update report. Supply a trusted list of `PluginManifest` objects through the optional `Releases:` argument of either dashboard. `null` hides the section; `[]` reports no newer releases in the supplied catalog, without claiming the installation is globally up to date.

No routes, HTTP authentication, CSRF or plugin installation are automatically provided. The optional Ender bridge `ender/odyssey-admin-bridge` explicitly registers routes and handles authorization/CSRF. The UI must be behind TLS and a trusted session/authentication middleware stack. Store plugin **configuration only**, not secrets or credentials; use environment variables or a secret manager for those.

```php
use GalacticShrine\Odyssey\Admin\PluginAdministration;
use GalacticShrine\Odyssey\Admin\Storage\JsonPluginStateStore;

$Store = new JsonPluginStateStore(__DIR__ . '/var/odyssey-plugins.json'); // writable var/ exists
$Management = new PluginAdministration($Environment->Plugins(), $Store);
$Management->Refresh();
$Management->Apply('seo', 'enable', $Store->Load()['revision']);
```

The application is responsible for loading/registering trusted PHP filter closures **before** applying persisted state. Never expose `PluginAdministration::Apply()` without authorization and CSRF. Nothing here downloads Composer packages, loads arbitrary PHP from plugin manifests, or verifies release signatures.

```php
use GalacticShrine\Odyssey\Admin\EditablePluginDashboard;
use GalacticShrine\Odyssey\Admin\Storage\SqlitePluginStateStore;
use GalacticShrine\Odyssey\Plugin\PluginManifest;

$Store = new SqlitePluginStateStore(new PDO('sqlite:' . __DIR__ . '/var/odyssey.sqlite'), 'my-app');
$Management = new PluginAdministration($Environment->Plugins(), $Store);
$Snapshot = $Management->Refresh();
$Releases = [new PluginManifest('seo', '1.1.0')]; // Trusted metadata maintained by the host.
$View = new EditablePluginDashboard($Environment->Plugins(), Releases: $Releases);
// Only after authorization; the host generates a real session-bound CSRF token.
$Html = $View->Render('/_odyssey/plugins', $CsrfToken, $Snapshot['revision']);
```

The SQLite constructor creates `odyssey_plugin_states`, enables PDO exception mode and sets a 5-second busy timeout. A successful save advances the selected state revision; stale saves throw `StateConflictException`. SQLite I/O/lock failures propagate as PDO exceptions and do not publish candidate runtime state. JSON and SQLite do not migrate each other automatically. See the workspace `../Php-Ender-Documentation/MIGRATION-ALPHA10.md` for an explicit offline migration example.

### Ender alpha.11 optional general-storage adapter

Applications using Ender may install `ender/odyssey-storage` to use the common SQLite, JSON, MySQL or YAML backend with `PluginAdministration`. This is an optional external bridge; standalone Odyssey Admin remains independent of Ender. Existing JSON/SQLite stores are preserved. See the workspace `../Php-Ender-Documentation/STORAGE.md` and `../Php-Ender-Documentation/MIGRATION-ALPHA11.md`.
