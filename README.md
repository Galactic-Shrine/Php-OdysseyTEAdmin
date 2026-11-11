# Odyssey TE Admin - 0.1.0-alpha.2

Optional standalone administration library for **trusted, already installed** Odyssey plugins.

It includes:

- `PluginDashboard`: previous read-only catalog, preserved for backward compatibility.
- `EditablePluginDashboard`: HTML forms to enable/disable and configure typed non-secret settings, escaping plugin names/values.
- `PluginAdministration`: validates a candidate state, updates an optimistic store, then applies it to the live plugin manager.
- `JsonPluginStateStore`: JSON storage, revision compare-and-swap, sidecar file lock and same-directory atomic replacement; directory must preexist and be writable. **Not a multi-host distributed store**.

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
