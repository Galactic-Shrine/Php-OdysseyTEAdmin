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

interface PluginStateStoreInterface {
    
    /** @return array{revision:int,plugins:array<string,array{enabled:bool,settings:array<string,mixed>}>} */
    public function Load(): array;

    /** 
     * Compare-and-swap persistence. Returns the new revision.
     * 
     * Persistance « compare-and-swap ». Renvoie la nouvelle révision.
     * @param array<string,array{enabled:bool,settings:array<string,mixed>}> $Plugins
     */
    public function Save(int $ExpectedRevision, array $Plugins): int;
}
