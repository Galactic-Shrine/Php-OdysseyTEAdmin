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

use GalacticShrine\Odyssey\Plugin\PluginManager;
use GalacticShrine\Odyssey\Plugin\PluginManifest;
use GalacticShrine\Odyssey\Plugin\PluginUpdateInspector;

/** 
 * Read-only release metadata view shared by the standalone dashboards.
 * 
 * Vue des métadonnées de publication en lecture seule, partagée par les tableaux de bord autonomes.
 */
final readonly class PluginUpdateView {

    public function __construct(private PluginManager $Plugins, private ?\Closure $Translator = null) {

    }

    /** 
     * null hides the section; an empty catalog explicitly reports no known newer releases.
     * 
     * « null » masque la section ; un catalogue vide indique explicitement qu'il n'existe aucune version plus récente connue.
     * @param list<PluginManifest>|null $Releases 
     */
    public function Render(?array $Releases): string {

        if ($Releases === null) {

            return '';
        }

        $Rows = '';

        foreach ((new PluginUpdateInspector($this->Plugins))->Check($Releases) as $Update) {

            $Reason = match ($Update['reason']) {
                'compatible' => 'Compatible with the current installation',
                'platform_incompatible' => 'PHP or Odyssey version is incompatible',
                'missing_dependency' => 'A required plugin is missing',
                'dependency_version_incompatible' => 'A required plugin version is incompatible',
                'dependent_version_incompatible' => 'Another installed plugin requires a different version',
            };

            $Rows .= '<tr><th scope="row">' . $this->Esc($Update['name']) . '</th><td>'
                . $this->Esc($Update['installed']) . '</td><td>' . $this->Esc($Update['available'])
                . '</td><td>' . $this->Label('admin.updates.' . $Update['reason'], $Reason) . '</td></tr>';
        }

        if ($Rows === '') {

            $Rows = '<tr><td colspan="4">' . $this->Label('admin.updates.empty', 'No newer releases in the supplied catalog.') . '</td></tr>';
        }

        return '<section aria-labelledby="odyssey-updates"><h2 id="odyssey-updates">'
            . $this->Label('admin.updates.heading', 'Available plugin updates') . '</h2><p>'
            . $this->Label('admin.updates.notice', 'Based on the release catalog supplied by this application. Updates are informational only.')
            . '</p><table><thead><tr><th scope="col">' . $this->Label('admin.plugin', 'Plugin')
            . '</th><th scope="col">' . $this->Label('admin.updates.installed', 'Installed')
            . '</th><th scope="col">' . $this->Label('admin.updates.available', 'Available')
            . '</th><th scope="col">' . $this->Label('admin.updates.compatibility', 'Compatibility')
            . '</th></tr></thead><tbody>' . $Rows . '</tbody></table></section>';
    }

    private function Label(string $Key, string $Fallback): string {

        return $this->Esc($this->Translator === null ? $Fallback : ($this->Translator)($Key, $Fallback));
    }

    private function Esc(string $Value): string {
        
        return htmlspecialchars($Value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }
}
