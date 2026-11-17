<?php declare(strict_types=1);
/*
 * This file is part of Galactic-Shrine\Odyssey.
 *
 * Copyright (c) Galactic-Shrine <support@galactic-shrine.com> and Contributors
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace GalacticShrine\Odyssey\Admin\Storage;

use GalacticShrine\Odyssey\Admin\Exception\StateConflictException;
use GalacticShrine\Odyssey\Plugin\PluginManifest;
use PDO;

/** 
 * Optional single-host SQLite store. Use a dedicated connection and a private local database.
 * 
 * Stockage SQLite sur un seul hôte (facultatif). Utilisez une connexion dédiée et une base de données locale privée.
 */
final readonly class SqlitePluginStateStore implements PluginStateStoreInterface {

    private const MAX_BYTES = 524288;

    public function __construct(private PDO $Database, private string $StateKey = 'default') {

        if ($Database->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'sqlite') {

            throw new \InvalidArgumentException('SQLite PDO connection required.');
        }

        if (preg_match('/\A[a-zA-Z0-9_.-]{1,100}\z/D', $StateKey) !== 1) {

            throw new \InvalidArgumentException('Invalid plugin state key.');
        }

        $this->AssertAutocommit();
        $Database->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $Database->exec('PRAGMA busy_timeout = 5000');
        $Database->exec('CREATE TABLE IF NOT EXISTS odyssey_plugin_states (
            state_key TEXT PRIMARY KEY NOT NULL,
            revision INTEGER NOT NULL CHECK (revision > 0),
            plugins TEXT NOT NULL
        )');
    }

    public function Load(): array {

        $this->AssertAutocommit();
        $Statement = $this->Database->prepare('SELECT revision, plugins FROM odyssey_plugin_states WHERE state_key = :key');
        $Statement->execute(['key' => $this->StateKey]);
        $Row = $Statement->fetch(PDO::FETCH_ASSOC);
        $Statement->closeCursor();

        if ($Row === false) {
            
            return ['revision' => 0, 'plugins' => []];
        }

        $Revision = filter_var($Row['revision'], FILTER_VALIDATE_INT);

        if ($Revision === false || $Revision < 1 || !is_string($Row['plugins']) || strlen($Row['plugins']) > self::MAX_BYTES) {

            throw new \RuntimeException('Invalid persisted plugin state.');
        }

        try {

            $Plugins = json_decode($Row['plugins'], true, 64, JSON_THROW_ON_ERROR);

            if (!is_array($Plugins)) {
                
                throw new \InvalidArgumentException('Plugin states must be an object.');
            }

            $this->ValidatePlugins($Plugins);
        } 
        catch (\JsonException|\InvalidArgumentException $Error) {

            throw new \RuntimeException('Invalid persisted plugin state.', 0, $Error);
        }

        return ['revision' => $Revision, 'plugins' => $Plugins];
    }

    public function Save(int $ExpectedRevision, array $Plugins): int {

        if ($ExpectedRevision < 0 || $ExpectedRevision === PHP_INT_MAX) {

            throw new \InvalidArgumentException('Invalid state revision.');
        }

        $this->AssertAutocommit();
        $this->ValidatePlugins($Plugins);
        $Json = json_encode($Plugins, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        if (strlen($Json) > self::MAX_BYTES) {
            
            throw new \InvalidArgumentException('Plugin state exceeds size limit.');
        }

        // Each write is one atomic statement. Never overwrite a competing initial insert.
        // Chaque écriture correspond à une instruction atomique. Ne remplacez jamais un insert initial en cours d'exécution.
        if ($ExpectedRevision === 0) {
            
            $Statement = $this->Database->prepare('INSERT OR IGNORE INTO odyssey_plugin_states (state_key, revision, plugins)
                VALUES (:key, 1, :plugins)');
            $Statement->execute(['key' => $this->StateKey, 'plugins' => $Json]);
        } 
        else {

            $Statement = $this->Database->prepare('UPDATE odyssey_plugin_states SET revision = revision + 1, plugins = :plugins
                WHERE state_key = :key AND revision = :expected');
            $Statement->execute(['key' => $this->StateKey, 'plugins' => $Json, 'expected' => $ExpectedRevision]);
        }

        $Changed = $Statement->rowCount();
        $Statement->closeCursor();

        if ($Changed !== 1) {
            
            throw new StateConflictException('Plugin state changed concurrently.');
        }

        return $ExpectedRevision + 1;
    }

    private function AssertAutocommit(): void {

        if ($this->Database->inTransaction()) {

            throw new \LogicException('Plugin state storage requires a connection without an active transaction.');
        }
    }

    private function ValidatePlugins(array $Plugins): void {

        foreach ($Plugins as $Name => $State) {

            if (!is_string($Name)) {
                
                throw new \InvalidArgumentException('Invalid plugin state name.');
            }

            PluginManifest::CheckName($Name);

            if (!is_array($State) || !is_bool($State['enabled'] ?? null) || !is_array($State['settings'] ?? null)
                || array_diff(array_keys($State), ['enabled', 'settings']) !== []) {

                throw new \InvalidArgumentException('Invalid plugin state.');
            }

            foreach ($State['settings'] as $Key => $Value) {

                if (!is_string($Key) || preg_match('/\A[a-z][a-z0-9_]*\z/D', $Key) !== 1
                    || !(is_string($Value) && strlen($Value) <= 4096 || is_int($Value) || is_bool($Value))) {

                    throw new \InvalidArgumentException('Invalid plugin setting.');
                }
            }
        }
    }
}
