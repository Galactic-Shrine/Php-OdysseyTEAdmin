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

/** 
 * Read-only admin view. Route registration and authorization belong to the host app.
 * 
 * Vue d'administration en lecture seule. L'enregistrement et l'autorisation des routes relèvent de l'application hôte.
 */
final readonly class PluginDashboard {

    /** 
     * Optional localization callback: fn(string $Key, string $Fallback): string.
     * 
     * Fonction de rappel de localisation facultative : fn(string $Key, string $Fallback) : string.
     * @param list<\GalacticShrine\Odyssey\Plugin\PluginManifest>|null $Releases Trusted local release catalog.
     */
    public function __construct(private PluginManager $Plugins, private ?\Closure $Translator = null, private ?array $Releases = null) {

    }

    public function Render(): string {

        $Rows = '';

        foreach ($this->Plugins->Catalog() as $Item) {

            $Name = $this->Escape($Item['name']);
            $Filters = $this->Escape(implode(', ', $Item['filters']));
            $State = $this->Escape(
                $this->Translate(
                    Key: $Item['enabled'] ? 'admin.enabled' : 'admin.disabled', 
                    Fallback: $Item['enabled'] ? 'Enabled' : 'Disabled'
                )
            );
            $Rows .= '<tr><th scope="row">' . $Name . '</th><td>' . $State . '</td><td>' . $Filters . '</td></tr>';
        }

        if ($Rows === '') {

            $Rows = '<tr><td colspan="3">' . $this->Escape($this->Translate('admin.empty', 'No plugins registered.')) . '</td></tr>';
        }

        return '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<title>' . $this->Escape($this->Translate('admin.title', 'Odyssey TE | Plugins')) 
            . '</title><style>body{font:16px system-ui,sans-serif;background:#171323;color:#f6f4fb;margin:0;padding:3rem}'
            . 'main{max-width:850px;margin:auto}h1{color:#c5a5ff}table{border-collapse:collapse;width:100%}'
            . 'td,th{padding:.9rem;text-align:left;border-bottom:1px solid #514466}p{color:#b4a6c9}</style></head>'
            . '<body><main><h1>' . $this->Escape($this->Translate('admin.heading', 'Odyssey TE - Plugins')) 
            . '</h1><p>' . $this->Escape($this->Translate(
                    Key: 'admin.notice', 
                    Fallback: 'Installed plugins (read only). The host application must protect this page.'
                    )
                ) . '</p>'
            . '<table><thead><tr><th scope="col">' . $this->Escape($this->Translate('admin.plugin', 'Plugin')) 
            . '</th><th scope="col">' . $this->Escape($this->Translate('admin.status', 'Status')) 
            . '</th><th scope="col">' . $this->Escape($this->Translate('admin.filters', 'Filters')) . '</th></tr></thead><tbody>'
            . $Rows . '</tbody></table>'
            . (new PluginUpdateView($this->Plugins, $this->Translator))->Render($this->Releases)
            . '</main></body></html>';
    }

    private function Translate(string $Key, string $Fallback): string {

        return $this->Translator === null ? $Fallback : ($this->Translator)($Key, $Fallback);
    }

    private function Escape(string $Value): string {

        return htmlspecialchars($Value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }
}
