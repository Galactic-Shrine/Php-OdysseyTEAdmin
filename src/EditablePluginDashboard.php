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
 * Optional management UI. Only render after the host has authorized the request.
 * No auth, routing or session bootstrap occurs inside this standalone package.
 * 
 * Interface utilisateur de gestion facultative. Ne s'affiche qu'une fois que l'hôte a autorisé la requête.
 * Aucune authentification, aucun routage ni aucune initialisation de session n'ont lieu au sein de ce module autonome.
 */
final readonly class EditablePluginDashboard {

    /** 
     * Optional localization callback: fn(string $Key, string $Fallback): string.
     * 
     * Fonction de rappel de localisation facultative : fn(string $Key, string $Fallback) : string.
     * @param list<\GalacticShrine\Odyssey\Plugin\PluginManifest>|null $Releases Trusted local release catalog.
     */
    public function __construct(private PluginManager $Plugins, private ?\Closure $Translator = null,
        private string $Locale = 'en', private ?array $Releases = null) {

    }

    public function Render(string $PostPath, string $CsrfToken, int $Revision): string {

        if (preg_match('/\A[a-z]{2}(?:-[A-Za-z]{2})?\z/D', $this->Locale) !== 1) {

            throw new \InvalidArgumentException('Invalid admin locale.');
        }

        if (preg_match('#\A/(?!/)[a-zA-Z0-9/_-]{1,160}\z#', $PostPath) !== 1
            || preg_match('/\A[a-f0-9]{64}\z/D', $CsrfToken) !== 1 || $Revision < 0) {

            throw new \InvalidArgumentException('Invalid administration page options.');
        }

        $Rows = '';

        foreach ($this->Plugins->Catalog() as $Plugin) {
            
            $Name = $this->Esc($Plugin['name']);
            $Version = $this->Esc($Plugin['version']);
            $Status = $this->Esc($this->Tr($Plugin['enabled'] ? 'admin.enabled' : 'admin.disabled',
                $Plugin['enabled'] ? 'Enabled' : 'Disabled'));
            $Dependencies = $this->Esc($Plugin['dependencies'] === [] ? '-' : implode(', ', array_keys($Plugin['dependencies'])));
            $Operation = $Plugin['enabled'] ? 'disable' : 'enable';
            $Caption = $this->Esc($this->Tr('admin.' . $Operation, ucfirst($Operation)));
            $Controls = '<form method="post" action="' . $this->Esc($PostPath) . '">'
                . $this->Hidden($Plugin['name'], $Operation, $CsrfToken, $Revision)
                . '<button type="submit">' . $Caption . '</button></form>';

            if ($Plugin['settings_schema'] !== []) {

                $Controls .= '<form method="post" action="' . $this->Esc($PostPath) . '">'
                    . $this->Hidden($Plugin['name'], 'configure', $CsrfToken, $Revision);

                foreach ($Plugin['settings_schema'] as $Key => $Definition) {

                    $Value = $Plugin['settings'][$Key] ?? ($Definition['default'] ?? '');
                    $Controls .= '<label>' . $this->Esc($Key) . ' ';

                    if ($Definition['type'] === 'boolean') {

                        $Controls .= '<select name="settings[' . $this->Esc($Key) . ']">'
                            . '<option value="true"' . ($Value === true ? ' selected' : '') . '>' . $this->Esc($this->Tr('admin.yes', 'Yes')) . '</option>'
                            . '<option value="false"' . ($Value === false ? ' selected' : '') . '>' . $this->Esc($this->Tr('admin.no', 'No')) . '</option></select>';
                    } 
                    else {

                        $Controls .= '<input name="settings[' . $this->Esc($Key) . ']" type="'
                            . ($Definition['type'] === 'integer' ? 'number' : 'text')
                            . '" maxlength="4096" value="' . $this->Esc((string)$Value) . '">';
                    }

                    $Controls .= '</label>';
                }

                $Controls .= '<button type="submit">' . $this->Esc($this->Tr('admin.save', 'Save settings'))
                    . '</button></form>';
            }

            $Rows .= '<tr><th scope="row">' . $Name . '</th><td>' . $Version . '</td><td>' . $Status
                . '</td><td>' . $Dependencies . '</td><td>' . $Controls . '</td></tr>';
        }

        if ($Rows === '') {

            $Rows = '<tr><td colspan="5">' . $this->Esc($this->Tr('admin.empty', 'No registered plugins.')) . '</td></tr>';
        }

        return '<!doctype html><html lang="' . $this->Esc($this->Locale) . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<title>' . $this->Esc($this->Tr('admin.title', 'Odyssey TE | Plugin Administration')) . '</title>'
            . '<style>body{font:15px system-ui;background:#100d19;color:#efeaf7;margin:0;padding:2rem}'
            . 'main{max-width:1150px;margin:auto}h1{color:#bd96ff}table{width:100%;border-collapse:collapse}'
            . 'th,td{text-align:left;padding:1rem;border-bottom:1px solid #403451;vertical-align:top}'
            . 'form{margin:0 0 .6rem;display:flex;flex-wrap:wrap;align-items:center;gap:.6rem}'
            . 'button{border:1px solid #a97bfb;border-radius:.5rem;padding:.55rem .9rem;background:#6536ad;color:white;cursor:pointer}'
            . 'input,select{max-width:160px;border-radius:.35rem;border:1px solid #77618c;background:#261b35;color:white;padding:.4rem}'
            . 'label{display:flex;flex-direction:column;gap:.25rem}p{color:#baafcb}</style></head><body><main>'
            . '<h1>' . $this->Esc($this->Tr('admin.heading', 'Odyssey TE - Plugin Administration')) . '</h1>'
            . '<p>' . $this->Esc($this->Tr('admin.warning', 'Trusted registered plugins only. No remote code installation or automatic updates.')) . '</p>'
             . '<table><thead><tr><th>' . $this->Esc($this->Tr('admin.plugin', 'Plugin'))
            . '</th><th>' . $this->Esc($this->Tr('admin.version', 'Version'))
            . '</th><th>' . $this->Esc($this->Tr('admin.status', 'Status'))
            . '</th><th>' . $this->Esc($this->Tr('admin.dependencies', 'Dependencies'))
            . '</th><th>' . $this->Esc($this->Tr('admin.actions', 'Actions')) . '</th></tr></thead><tbody>'
            . $Rows . '</tbody></table>'
            . (new PluginUpdateView($this->Plugins, $this->Translator))->Render($this->Releases)
            . '</main></body></html>';
    }

    private function Hidden(string $Name, string $Operation, string $Token, int $Revision): string {

        return '<input type="hidden" name="plugin" value="' . $this->Esc($Name) . '">'
            . '<input type="hidden" name="operation" value="' . $this->Esc($Operation) . '">'
            . '<input type="hidden" name="revision" value="' . $Revision . '">'
            . '<input type="hidden" name="_csrf_token" value="' . $this->Esc($Token) . '">';
    }

    private function Tr(string $Key, string $Fallback): string {

        return $this->Translator === null ? $Fallback : ($this->Translator)($Key, $Fallback);
    }

    private function Esc(string $Value): string {

        return htmlspecialchars($Value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }
}
