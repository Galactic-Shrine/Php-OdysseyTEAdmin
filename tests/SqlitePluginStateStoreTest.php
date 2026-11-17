<?php

declare(strict_types=1);

use GalacticShrine\Odyssey\Admin\Exception\StateConflictException;
use GalacticShrine\Odyssey\Admin\PluginAdministration;
use GalacticShrine\Odyssey\Admin\Storage\PluginStateStoreInterface;
use GalacticShrine\Odyssey\Admin\Storage\SqlitePluginStateStore;
use GalacticShrine\Odyssey\Plugin\PluginManager;
use GalacticShrine\Odyssey\Plugin\PluginManifest;
use PHPUnit\Framework\TestCase;

final class SqlitePluginStateStoreTest extends TestCase
{
    protected function setUp(): void
    {
        if (!extension_loaded('pdo_sqlite')) { $this->markTestSkipped('ext-pdo_sqlite is not installed'); }
    }

    public function testIndependentConnectionsRejectStaleInitialAndSubsequentWrites(): void
    {
        $this->WithDatabase(static function (string $Path): void {
            $A = new SqlitePluginStateStore(new PDO('sqlite:' . $Path));
            $B = new SqlitePluginStateStore(new PDO('sqlite:' . $Path));
            self::assertSame(['revision' => 0, 'plugins' => []], $A->Load());
            self::assertSame(0, $B->Load()['revision']);
            $Plugins = ['theme' => ['enabled' => true, 'settings' => ['title' => 'Étoiles', 'count' => 7, 'show' => false]]];
            self::assertSame(1, $A->Save(0, $Plugins));
            try { $B->Save(0, []); self::fail('A competing initial insert must fail.'); }
            catch (StateConflictException) { self::assertSame($Plugins, $B->Load()['plugins']); }
            self::assertSame(2, $B->Save(1, []));
            try { $A->Save(1, $Plugins); self::fail('A stale update must fail.'); }
            catch (StateConflictException) { self::assertSame(['revision' => 2, 'plugins' => []], $A->Load()); }
            $Fresh = new SqlitePluginStateStore(new PDO('sqlite:' . $Path));
            self::assertSame(['revision' => 2, 'plugins' => []], $Fresh->Load());
        }, SharedMemory: true);
    }

    public function testStatePersistsAfterAllConnectionsAreClosed(): void
    {
        $this->WithDatabase(static function (string $Path): void {
            $A = new SqlitePluginStateStore(new PDO('sqlite:' . $Path));
            $B = new SqlitePluginStateStore(new PDO('sqlite:' . $Path));
            $Plugins = ['theme' => ['enabled' => true, 'settings' => ['title' => 'Étoiles']]];
            self::assertSame(1, $A->Save(0, $Plugins));
            self::assertSame($Plugins, $B->Load()['plugins']);
            unset($A, $B);
            $Reopened = new SqlitePluginStateStore(new PDO('sqlite:' . $Path));
            self::assertSame(['revision' => 1, 'plugins' => $Plugins], $Reopened->Load());
            unset($Reopened);
        });
    }

    public function testStateKeysAreIsolatedAndMissingRevisionsAreNotCreated(): void
    {
        $Database = new PDO('sqlite::memory:');
        $A = new SqlitePluginStateStore($Database, 'app-a');
        $B = new SqlitePluginStateStore($Database, 'app-b');
        self::assertSame(1, $A->Save(0, []));
        self::assertSame(0, $B->Load()['revision']);
        try { $B->Save(1, []); self::fail('A missing revision must fail.'); }
        catch (StateConflictException) { self::assertSame(0, $B->Load()['revision']); }
        self::assertSame(1, $B->Save(0, []));
        self::assertSame(1, $A->Load()['revision']);
    }

    public function testInvalidAndOversizedStateDoesNotChangeTheStoredRevision(): void
    {
        $Store = new SqlitePluginStateStore(new PDO('sqlite::memory:'));
        $Store->Save(0, []);
        $Oversized = [];
        for ($Index = 0; $Index < 140; ++$Index) {
            $Oversized['plugin' . $Index] = ['enabled' => false, 'settings' => ['title' => str_repeat('x', 4096)]];
        }
        foreach ([['theme' => ['enabled' => 'true', 'settings' => []]],
            ['theme' => ['enabled' => true, 'settings' => ['nested' => []]]], $Oversized] as $Invalid) {
            try { $Store->Save(1, $Invalid); self::fail('Invalid state must be rejected.'); }
            catch (InvalidArgumentException) { self::assertSame(['revision' => 1, 'plugins' => []], $Store->Load()); }
        }
        foreach ([-1, PHP_INT_MAX] as $InvalidRevision) {
            try { $Store->Save($InvalidRevision, []); self::fail('Invalid revision must be rejected.'); }
            catch (InvalidArgumentException) { self::assertSame(1, $Store->Load()['revision']); }
        }
    }

    public function testCorruptedPersistenceIsNotSilentlyReset(): void
    {
        $Database = new PDO('sqlite::memory:');
        $Store = new SqlitePluginStateStore($Database);
        $Store->Save(0, []);
        foreach (['{', 'null', '{"theme":{"enabled":1,"settings":[]}}', str_repeat('x', 524289)] as $Invalid) {
            $Database->prepare('UPDATE odyssey_plugin_states SET plugins = ?')->execute([$Invalid]);
            try { $Store->Load(); self::fail('Corruption must fail closed.'); }
            catch (RuntimeException $Error) { self::assertSame('Invalid persisted plugin state.', $Error->getMessage()); }
            self::assertSame(1, (int)$Database->query('SELECT revision FROM odyssey_plugin_states')->fetchColumn());
        }
    }

    public function testCallerTransactionIsRejectedWithoutCommittingOrRollingItBack(): void
    {
        $Database = new PDO('sqlite::memory:');
        $Store = new SqlitePluginStateStore($Database);
        $Database->beginTransaction();
        try {
            foreach ([static fn () => $Store->Save(0, []), static fn () => $Store->Load(),
                static fn () => new SqlitePluginStateStore($Database)] as $Operation) {
                try { $Operation(); self::fail('Caller-owned transaction must be rejected.'); }
                catch (LogicException) { self::assertTrue($Database->inTransaction()); }
            }
        } finally { $Database->rollBack(); }
        self::assertSame(0, $Store->Load()['revision']);
    }

    public function testDatabaseLockFailureLeavesRuntimeUnchangedAndCanBeRetried(): void
    {
        $this->WithDatabase(static function (string $Path): void {
            $DatabaseA = new PDO('sqlite:' . $Path);
            $DatabaseB = new PDO('sqlite:' . $Path);
            $A = new SqlitePluginStateStore($DatabaseA);
            $B = new SqlitePluginStateStore($DatabaseB);
            $DatabaseB->exec('PRAGMA busy_timeout = 1');
            $Manager = new PluginManager();
            $Manager->RegisterManifest(new PluginManifest('theme', '1.0.0'));
            $A->Save(0, $Manager->ExportStates());
            $Admin = new PluginAdministration($Manager, $B);
            $DatabaseA->beginTransaction();
            try {
                $DatabaseA->exec('UPDATE odyssey_plugin_states SET revision = revision + 1');
                try { $Admin->Apply('theme', 'enable', 1); self::fail('Locked database must reject the write.'); }
                catch (PDOException $Error) {
                    self::assertSame(6, $Error->errorInfo[1]); // SQLITE_LOCKED (shared-cache table lock)
                    self::assertFalse($Manager->IsEnabled('theme'));
                }
            } finally { $DatabaseA->rollBack(); }
            self::assertSame(1, $B->Load()['revision']);
            self::assertSame(2, $Admin->Apply('theme', 'enable', 1));
            self::assertTrue($Manager->IsEnabled('theme'));
        }, SharedMemory: true);
    }

    public function testConflictBetweenLoadAndSaveDoesNotPublishCandidateRuntimeState(): void
    {
        $Database = new PDO('sqlite::memory:');
        $Store = new SqlitePluginStateStore($Database);
        $Manager = new PluginManager();
        $Manager->RegisterManifest(new PluginManifest('theme', '1.0.0'));
        $Store->Save(0, $Manager->ExportStates());
        $RacingStore = new class($Store) implements PluginStateStoreInterface {
            public function __construct(private PluginStateStoreInterface $Store) {}
            public function Load(): array { return $this->Store->Load(); }
            public function Save(int $ExpectedRevision, array $Plugins): int
            {
                $this->Store->Save($ExpectedRevision, $this->Store->Load()['plugins']);
                return $this->Store->Save($ExpectedRevision, $Plugins);
            }
        };
        try { (new PluginAdministration($Manager, $RacingStore))->Apply('theme', 'enable', 1); self::fail('Expected conflict.'); }
        catch (StateConflictException) {
            self::assertFalse($Manager->IsEnabled('theme'));
            self::assertSame(2, $Store->Load()['revision']);
            self::assertFalse($Store->Load()['plugins']['theme']['enabled']);
        }
    }

    private function WithDatabase(Closure $Test, bool $SharedMemory = false): void
    {
        if ($SharedMemory) {
            // Separate real PDO connections share a named memory database. Exception traces
            // retained by PHPUnit cannot keep an NTFS database file locked during cleanup.
            $Test('file:odyssey-' . bin2hex(random_bytes(6)) . '?mode=memory&cache=shared');
            return;
        }
        $Directory = sys_get_temp_dir() . '/odyssey-sqlite-' . bin2hex(random_bytes(6));
        mkdir($Directory, 0700);
        try { $Test($Directory . '/state.sqlite'); }
        finally {
            gc_collect_cycles();
            foreach (glob($Directory . '/*') ?: [] as $File) { unlink($File); }
            rmdir($Directory);
        }
    }
}
