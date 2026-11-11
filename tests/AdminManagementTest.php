<?php

declare(strict_types=1);

use GalacticShrine\Odyssey\Admin\EditablePluginDashboard;
use GalacticShrine\Odyssey\Admin\Exception\StateConflictException;
use GalacticShrine\Odyssey\Admin\PluginAdministration;
use GalacticShrine\Odyssey\Admin\Storage\JsonPluginStateStore;
use GalacticShrine\Odyssey\Plugin\PluginManager;
use GalacticShrine\Odyssey\Plugin\PluginManifest;
use PHPUnit\Framework\TestCase;

final class AdminManagementTest extends TestCase
{
    public function testPersistedStateCanBeReopenedAndStaleRevisionRejected(): void
    {
        $Directory = sys_get_temp_dir() . '/odyssey-admin-' . bin2hex(random_bytes(6));
        mkdir($Directory, 0700);
        try {
            $Store = new JsonPluginStateStore($Directory . '/plugins.json');
            $Manager = $this->Manager();
            $Admin = new PluginAdministration($Manager, $Store);
            self::assertSame(0, $Admin->Refresh()['revision']);
            self::assertSame(1, $Admin->Apply('theme', 'enable', 0));
            self::assertSame(2, $Admin->Apply('theme', 'configure', 1, ['title' => '<unsafe>', 'show' => true]));
            self::assertTrue($Manager->IsEnabled('theme'));
            $Fresh = $this->Manager();
            (new PluginAdministration($Fresh, $Store))->Refresh();
            self::assertTrue($Fresh->IsEnabled('theme'));
            self::assertSame('<unsafe>', $Fresh->Settings('theme')['title']);
            try {
                $Admin->Apply('theme', 'disable', 1);
                self::fail('Expected stale revision conflict.');
            } catch (StateConflictException) {
                self::assertTrue($Fresh->IsEnabled('theme'));
            }
        } finally {
            foreach (glob($Directory . '/*') ?: [] as $File) { unlink($File); }
            rmdir($Directory);
        }
    }

    public function testInvalidOperationDoesNotMutateStateOrRevision(): void
    {
        $Directory = sys_get_temp_dir() . '/odyssey-admin-' . bin2hex(random_bytes(6));
        mkdir($Directory, 0700);
        try {
            $Store = new JsonPluginStateStore($Directory . '/state.json');
            $Manager = $this->Manager();
            $Admin = new PluginAdministration($Manager, $Store);
            try {
                $Admin->Apply('theme', 'configure', 0, ['unknown' => 'bad']);
                self::fail('Expected unknown settings rejection.');
            } catch (\InvalidArgumentException) {
                self::assertSame(0, $Store->Load()['revision']);
                self::assertFalse($Manager->IsEnabled('theme'));
            }
        } finally {
            foreach (glob($Directory . '/*') ?: [] as $File) { unlink($File); }
            rmdir($Directory);
        }
    }

    public function testManagementDashboardRendersEscapedValuesWithPostForms(): void
    {
        $Manager = $this->Manager();
        $Manager->Configure('theme', ['title' => '<script>']);
        $View = (new EditablePluginDashboard($Manager))->Render('/_odyssey/plugins', str_repeat('a', 64), 3);
        self::assertStringContainsString('method="post"', $View);
        self::assertStringContainsString('name="_csrf_token"', $View);
        self::assertStringContainsString('value="3"', $View);
        self::assertStringContainsString('&lt;script&gt;', $View);
        self::assertStringNotContainsString('value="<script>"', $View);
        self::assertStringNotContainsString('system(', $View);
    }

    private function Manager(): PluginManager
    {
        $Manager = new PluginManager();
        $Manager->RegisterManifest(new PluginManifest('theme', '1.0.0', SettingsSchema: [
            'title' => ['type' => 'string', 'default' => 'Hello'],
            'show' => ['type' => 'boolean', 'default' => false],
        ]));
        return $Manager;
    }
}
