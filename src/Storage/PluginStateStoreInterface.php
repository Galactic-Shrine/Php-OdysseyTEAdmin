<?php

declare(strict_types=1);

namespace GalacticShrine\Odyssey\Admin\Storage;

interface PluginStateStoreInterface
{
    /** @return array{revision:int,plugins:array<string,array{enabled:bool,settings:array<string,mixed>}>} */
    public function Load(): array;

    /** Compare-and-swap persistence. Returns the new revision.
     * @param array<string,array{enabled:bool,settings:array<string,mixed>}> $Plugins */
    public function Save(int $ExpectedRevision, array $Plugins): int;
}
