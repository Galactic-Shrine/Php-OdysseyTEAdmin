<?php
declare(strict_types=1);

use GalacticShrine\Odyssey\Admin\PluginDashboard;
use GalacticShrine\Odyssey\Plugin\PluginManager;
use PHPUnit\Framework\TestCase;

final class AdminDashboardTest extends TestCase
{
    public function testAdminDashboardIsReadOnlyAndReflectsPluginStatus(): void
    {
        $Plugins = new PluginManager();
        $Plugins->Register('seo', ['seo_title' => static fn ($Value): string => (string)$Value]);
        $Dashboard = new PluginDashboard($Plugins);
        self::assertStringContainsString('Disabled', $Dashboard->Render());
        $Plugins->Enable('seo');
        $Html = $Dashboard->Render();
        self::assertStringContainsString('Enabled', $Html);
        self::assertStringContainsString('seo_title', $Html);
        self::assertStringNotContainsString('<form', $Html);
    }

    public function testCustomAdminLabelsAreTranslatedAndEscaped(): void
    {
        $Plugins = new PluginManager();
        $Html = (new PluginDashboard($Plugins, static fn (string $Key, string $Fallback): string =>
            $Key === 'admin.empty' ? '<unsafe>' : $Fallback))->Render();
        self::assertStringContainsString('&lt;unsafe&gt;', $Html);
    }
}
