# Odyssey TE Admin - alpha.2

Optional read-only plugin dashboard. No routes, remote plugin downloads, installs, enable/disable endpoints, authentication, sessions, or settings mutation are provided here. The host must implement authenticated authorization before exposing the dashboard.

```php
$Dashboard = new \GalacticShrine\Odyssey\Admin\PluginDashboard($Environment->Plugins());
$Html = $Dashboard->Render();
```

An optional localization callback can be injected: `new PluginDashboard($Plugins, fn(string $Key, string $Fallback): string => $Translator->Translate($Key, [], $Locale, 'odyssey_admin'))`. All labels are HTML-escaped.
