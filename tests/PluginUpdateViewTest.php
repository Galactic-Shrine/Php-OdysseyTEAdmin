<?php

declare(strict_types=1);

use GalacticShrine\Odyssey\Admin\EditablePluginDashboard;
use GalacticShrine\Odyssey\Admin\PluginDashboard;
use GalacticShrine\Odyssey\Admin\PluginUpdateView;
use GalacticShrine\Odyssey\Plugin\PluginManager;
use GalacticShrine\Odyssey\Plugin\PluginManifest;
use PHPUnit\Framework\TestCase;

final class PluginUpdateViewTest extends TestCase
{
    public function testCatalogReportsAllCompatibilityReasonsWithoutChangingInstalledPlugins(): void
    {
        $Manager = new PluginManager();
        $Manager->RegisterManifest(new PluginManifest('theme', '1.0.0'));
        $Manager->RegisterManifest(new PluginManifest('seo', '1.0.0', Dependencies: ['theme' => '^1.0']));
        $Before = $Manager->Catalog();
        $Releases = [
            new PluginManifest('theme', '1.1.0'),
            new PluginManifest('theme', '1.2.0', PhpConstraint: '>=99.0'),
            new PluginManifest('theme', '1.3.0', Dependencies: ['missing' => '^1.0']),
            new PluginManifest('theme', '1.4.0', Dependencies: ['seo' => '^2.0']),
            new PluginManifest('theme', '2.0.0'),
            new PluginManifest('uninstalled', '7.0.0'),
            new PluginManifest('theme', '0.9.0'),
        ];
        $Html = (new PluginUpdateView($Manager))->Render($Releases);
        foreach (['Compatible with the current installation', 'PHP or Odyssey version is incompatible',
            'A required plugin is missing', 'A required plugin version is incompatible',
            'Another installed plugin requires a different version'] as $Reason) {
            self::assertStringContainsString($Reason, $Html);
        }
        self::assertStringNotContainsString('uninstalled', $Html);
        self::assertStringNotContainsString('0.9.0', $Html);
        self::assertStringNotContainsString('<form', $Html);
        self::assertStringNotContainsString('<button', $Html);
        self::assertSame($Before, $Manager->Catalog());
    }

    public function testOptInPreservesExistingDashboardsAndEmptyCatalogDoesNotClaimUpToDate(): void
    {
        $Manager = new PluginManager();
        self::assertStringNotContainsString('odyssey-updates', (new PluginDashboard($Manager))->Render());
        self::assertStringNotContainsString('odyssey-updates', (new EditablePluginDashboard($Manager))->Render('/admin/plugins', str_repeat('a', 64), 0));
        self::assertStringContainsString('No newer releases in the supplied catalog.', (new PluginDashboard($Manager, Releases: []))->Render());
        $Manager->RegisterManifest(new PluginManifest('theme', '1.0.0'));
        $Releases = [new PluginManifest('theme', '1.1.0')];
        foreach ([(new PluginDashboard($Manager, Releases: $Releases))->Render(),
            (new EditablePluginDashboard($Manager, Releases: $Releases))->Render('/admin/plugins', str_repeat('a', 64), 0)] as $Html) {
            self::assertStringContainsString('Available plugin updates', $Html);
            self::assertStringContainsString('1.1.0', $Html);
        }
    }

    public function testTranslatedUpdateLabelsAreEscaped(): void
    {
        $Manager = new PluginManager();
        $Manager->RegisterManifest(new PluginManifest('theme', '1.0.0'));
        $Html = (new PluginUpdateView($Manager, static fn (string $Key, string $Fallback): string =>
            $Key === 'admin.updates.compatible' ? '<script>alert(1)</script>' : $Fallback))
            ->Render([new PluginManifest('theme', '1.1.0')]);
        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $Html);
        self::assertStringNotContainsString('<script>', $Html);
    }
}
