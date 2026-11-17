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

/**
 * Local JSON storage for trusted, non-secret plugin settings.
 * Atomic same-directory rename + exclusive sidecar lock + optimistic revision.
 * Intended for a single shared filesystem, not distributed/multi-host locking.
 * 
 * Stockage JSON local pour les paramètres de plugin fiables et non confidentiels.
 * Renommage atomique dans le même répertoire + verrouillage exclusif du fichier « sidecar » + révision optimiste.
 * Conçu pour un système de fichiers partagé unique, et non pour le verrouillage distribué ou multi-hôte.
 */
final readonly class JsonPluginStateStore implements PluginStateStoreInterface {

    private const MAX_BYTES = 524288;

    public function __construct(private string $Path) {

        if (!str_ends_with(strtolower($Path), '.json') || !is_dir(dirname($Path))) {

            throw new \InvalidArgumentException('State path must be a JSON file in an existing directory.');
        }

        if (is_link($Path) || is_link($Path . '.lock')) {

            throw new \InvalidArgumentException('Symlink state paths are not allowed.');
        }
    }

    public function Load(): array {

        $this->AssertSafePaths();

        if (!is_file($this->Path)) {
            
            return ['revision' => 0, 'plugins' => []];
        }

        $Size = filesize($this->Path);

        if ($Size === false || $Size > self::MAX_BYTES) {

            throw new \RuntimeException('Plugin state file too large.');
        }

        $Raw = file_get_contents($this->Path);

        if ($Raw === false) {

            throw new \RuntimeException('Cannot read plugin state.');
        }

        $State = json_decode($Raw, true, 64, JSON_THROW_ON_ERROR);

        if (!is_array($State) || !is_int($State['revision'] ?? null) || $State['revision'] < 0
            || !is_array($State['plugins'] ?? null)) {

            throw new \RuntimeException('Invalid persisted plugin state.');
        }

        return ['revision' => $State['revision'], 'plugins' => $State['plugins']];
    }

    public function Save(int $ExpectedRevision, array $Plugins): int {

        if ($ExpectedRevision < 0) {

            throw new \InvalidArgumentException('Invalid state revision.');
        }

        $this->AssertSafePaths();
        $Lock = fopen($this->Path . '.lock', 'c+');

        if ($Lock === false) {

            throw new \RuntimeException('Cannot open plugin state lock.');
        }

        try {

            if (!flock($Lock, LOCK_EX)) {

                throw new \RuntimeException('Cannot lock plugin state.');
            }

            $Actual = $this->Load();

            if ($Actual['revision'] !== $ExpectedRevision) {

                throw new StateConflictException('Plugin state changed concurrently.');
            }

            $Revision = $ExpectedRevision + 1;
            $Json = json_encode(['revision' => $Revision, 'plugins' => $Plugins],
                JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
                
            if (strlen($Json) > self::MAX_BYTES) {

                throw new \InvalidArgumentException('Plugin state exceeds size limit.');
            }
            $Temporary = tempnam(dirname($this->Path), '.odyssey-state-');

            if ($Temporary === false) {

                throw new \RuntimeException('Cannot create temporary state file.');
            }

            try {

                // Windows permissions must be enforced on the parent directory with NTFS ACLs.
                // Les autorisations Windows doivent être appliquées au répertoire parent à l'aide des listes de contrôle d'accès (ACL) NTFS.
                if (PHP_OS_FAMILY !== 'Windows' && !chmod($Temporary, 0600)) {

                    throw new \RuntimeException('Cannot restrict temporary state permissions.');
                }

                if (file_put_contents($Temporary, $Json, LOCK_EX) !== strlen($Json)) {

                    throw new \RuntimeException('Cannot write plugin state.');
                }

                if (!rename($Temporary, $this->Path)) {

                    throw new \RuntimeException('Cannot atomically replace plugin state.');
                }
            } 
            finally {

                if (is_file($Temporary)) { unlink($Temporary); }
            }

            return $Revision;
        } 
        finally {

            flock($Lock, LOCK_UN);
            fclose($Lock);
        }
    }

    private function AssertSafePaths(): void {

        if (is_link($this->Path) || is_link($this->Path . '.lock')) {
            
            throw new \RuntimeException('Plugin state path became a symlink.');
        }
    }
}
