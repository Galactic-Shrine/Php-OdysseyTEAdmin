<?php declare(strict_types=1);
/*
 * This file is part of Galactic-Shrine\Odyssey.
 *
 * Copyright (c) Galactic-Shrine <support@galactic-shrine.com> and Contributors
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace GalacticShrine\Odyssey\Admin;

use GalacticShrine\Odyssey\Admin\Exception\StateConflictException;
use GalacticShrine\Odyssey\Admin\Storage\PluginStateStoreInterface;
use GalacticShrine\Odyssey\Plugin\PluginManager;

/**
 * Coordinates validated runtime state and optimistic durable state.
 * Authorization and CSRF are intentionally the responsibility of the host bridge.
 * 
 * Coordonne l'état validé à l'exécution et l'état optimiste durable.
 * L'autorisation et la protection contre les attaques CSRF relèvent délibérément de la responsabilité du pont hôte.
 */
final readonly class PluginAdministration {

    public function __construct(private PluginManager $Plugins, private PluginStateStoreInterface $Store,) {

    }

    /** @return array{revision:int,plugins:array<string,array{enabled:bool,settings:array<string,mixed>}>} */
    public function Refresh(): array {

        $Snapshot = $this->Store->Load();

        if ($Snapshot['plugins'] !== []) {

            $this->Plugins->ImportStates($Snapshot['plugins']);
        }

        return $Snapshot;
    }

    /** 
     * Supported operations: enable, disable and configure (no code installation).
     * 
     * Opérations prises en charge : activation, désactivation et configuration (sans installation de code).
     * @param array<string,mixed> $Settings */
    public function Apply(string $Name, string $Operation, int $ExpectedRevision, array $Settings = []): int {

        $Snapshot = $this->Store->Load();

        if ($Snapshot['revision'] !== $ExpectedRevision) {

            throw new StateConflictException('Plugin state revision conflict.');
        }

        $Candidate = clone $this->Plugins;

        if ($Snapshot['plugins'] !== []) {

            $Candidate->ImportStates($Snapshot['plugins']);
        }
        match ($Operation) {

            'enable' => $Candidate->Enable($Name),
            'disable' => $Candidate->Disable($Name),
            'configure' => $Candidate->Configure($Name, $Settings),
            default => throw new \InvalidArgumentException('Unsupported plugin administration operation.'),
        };

        $States = $Candidate->ExportStates();
        $Revision = $this->Store->Save($ExpectedRevision, $States);
        $this->Plugins->ImportStates($States);

        return $Revision;
    }
}
