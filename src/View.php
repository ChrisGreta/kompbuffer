<?php
declare(strict_types=1);

final class View
{
    public static function e($value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }

    /** Decoupe un champ texte du RNCP en lignes utiles, sans puces ni numerotation. */
    public static function liste(?string $texte): array
    {
        $lignes = [];
        foreach (preg_split('/\r\n|\r|\n/', (string) $texte) ?: [] as $ligne) {
            $ligne = trim($ligne);
            $ligne = (string) preg_replace('/^[-–—•*·]+\s*/u', '', $ligne);
            $ligne = (string) preg_replace('/^\d{1,2}[.)\-]\s*/u', '', $ligne);
            $ligne = trim($ligne);
            if ($ligne === '') {
                continue;
            }
            // Competences collees dans un meme paragraphe : on coupe devant un verbe a
            // l infinitif (er, ir, re) qui commence par une majuscule.
            $morceaux = preg_split('/\s+(?=[A-ZÉÈÀÂÎÔÛÇ][a-zéèêàâîïôûùç-]+(?:er|ir|re)\b)/u', $ligne) ?: [$ligne];
            foreach ($morceaux as $morceau) {
                $morceau = trim($morceau, " \t,;.");
                if (mb_strlen($morceau) > 8 && !in_array($morceau, $lignes, true)) {
                    $lignes[] = $morceau;
                }
            }
        }
        return $lignes;
    }

    public static function header(string $title, bool $authenticated = true, string $page = ''): void
    {
        header('X-Frame-Options: DENY');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: no-referrer');
        header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data:");
        echo '<!doctype html><html lang="fr"><head><meta charset="utf-8">';
        echo '<meta name="viewport" content="width=device-width,initial-scale=1">';
        echo '<title>' . self::e($title) . ' — Base tampon RNCP</title>';
        echo '<style>'
            . 'body{font-family:system-ui,-apple-system,sans-serif;margin:0;background:#f6f8fb;color:#1b2430}'
            . 'header{background:#14304a;color:#fff;padding:.9rem 1.5rem;display:flex;gap:1.2rem;align-items:center;flex-wrap:wrap}'
            . 'header a{color:#cfe0f0;text-decoration:none;font-size:14px}header a:hover,header a.on{color:#fff}'
            . 'header .brand{font-weight:600;font-size:16px;color:#fff;margin-right:.5rem}'
            . 'main{max-width:1180px;margin:1.5rem auto;padding:0 1.2rem}'
            . 'h1{font-size:20px;margin:.2rem 0 1rem}h2{font-size:16px;margin:1.6rem 0 .6rem}'
            . 'table{border-collapse:collapse;width:100%;background:#fff;font-size:14px;box-shadow:0 1px 2px rgba(20,48,74,.08)}'
            . 'th,td{border-bottom:1px solid #e3e9f0;padding:.5rem .6rem;text-align:left;vertical-align:top}'
            . 'th{background:#eef3f8;font-weight:600}tr:hover td{background:#fafcfe}'
            . 'form.filters{display:flex;gap:.5rem;flex-wrap:wrap;margin-bottom:1rem}'
            . '@media(max-width:640px){'
            . 'form.filters{display:grid;grid-template-columns:1fr 1fr;gap:.4rem}'
            . 'form.filters input[name="q"]{grid-column:1/-1}'
            . 'form.filters select,form.filters input,form.filters button{width:100%}'
            . 'table:not(.at-cp){display:block;overflow-x:auto;-webkit-overflow-scrolling:touch}'
            . '}'
            . 'input,select,button{font-size:14px;padding:.4rem .55rem;border:1px solid #c7d3e0;border-radius:4px;background:#fff}'
            . 'button{background:#14304a;color:#fff;border-color:#14304a;cursor:pointer}'
            . 'button.ghost{background:#fff;color:#14304a}button.danger{background:#8a2a2a;border-color:#8a2a2a}'
            . 'button.small{padding:.15rem .45rem;font-size:12px}'
            . '.cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:.8rem;margin-bottom:1.2rem}'
            . '.card{background:#fff;border:1px solid #e3e9f0;border-radius:6px;padding:.8rem}'
            . '.card .n{font-size:24px;font-weight:600;color:#14304a}.card .l{font-size:12px;color:#5b6b7c;text-transform:uppercase;letter-spacing:.03em}'
            . '.tag{display:inline-block;padding:.08rem .4rem;border-radius:3px;background:#eef2f7;font-size:12px}'
            . '.tag.ok{background:#e3f3e6;color:#20602c}.tag.warn{background:#fdf0dc;color:#7a5211}.tag.ko{background:#f7e3e3;color:#7a2222}'
            . '.msg{background:#e3f3e6;border-left:3px solid #2f7a3f;padding:.6rem .8rem;margin-bottom:1rem;font-size:14px}'
            . '.err{background:#f7e3e3;border-left:3px solid #8a2a2a;padding:.6rem .8rem;margin-bottom:1rem;font-size:14px}'
            . '.muted{color:#5b6b7c;font-size:13px}'
            . '.login{max-width:380px;margin:12vh auto;background:#fff;padding:1.6rem;border-radius:8px;box-shadow:0 4px 18px rgba(20,48,74,.12)}'
            . 'ul.items{margin:.2rem 0 .6rem 1.1rem;padding:0}ul.items li{margin:.15rem 0;font-size:13px}'
            . 'pre.journal{background:#101820;color:#dfe8f0;padding:.9rem 1rem;border-radius:6px;overflow:auto;max-height:70vh;font-size:12px;line-height:1.45;white-space:pre-wrap;word-break:break-word;margin:0}'
            . '.card.tint-reac{border-left:4px solid #2f7a3f;background:#f6fbf7}'
            . '.card.tint-propose{border-left:4px dashed #c8871c;background:#fffaf1}'
            . '.card.tint-none{border-left:4px solid #c7d3e0}'
            . 'ul.items li.src{list-style:none;margin-left:-1.1rem;padding:.15rem .45rem;background:#eef7ef;border-left:2px solid #2f7a3f;border-radius:2px}'
            . 'ul.items li.src.propose{background:#fdf4e6;border-left-color:#c8871c}'
            . '.tag.src{background:#dbefdf;color:#20602c;margin-right:.35rem;font-size:11px}'
            . '.tag.src.propose{background:#fbeacd;color:#7a5211}'
            . '.legende{display:flex;gap:1rem;flex-wrap:wrap;margin:.1rem 0 .8rem;font-size:12px;color:#5b6b7c}'
            . '.legende span::before{content:"";display:inline-block;width:.65rem;height:.65rem;border-radius:2px;margin-right:.32rem;vertical-align:middle}'
            . '.legende .l-reac::before{background:#2f7a3f}'
            . '.legende .l-propose::before{background:#c8871c}'
            . '.legende .l-rncp::before{background:#c7d3e0}'
            . '.card>summary{cursor:pointer;font-size:14px}.card[open]>summary{margin-bottom:.2rem}'
            . 'tr.reac-oui td{background:#f1f8f2}tr.reac-oui:hover td{background:#e8f3ea}'
            . 'tr.etat-valide td{background:#e7f6ec}tr.etat-valide:hover td{background:#dcefe2}'
            . 'tr.etat-encours td{background:#fff6e5}tr.etat-encours:hover td{background:#ffefd2}'
            . 'tr.etat-bloquant td{background:#fdecea}tr.etat-bloquant:hover td{background:#f9ddd9}'
            . '.pager{display:flex;gap:.35rem;align-items:center;flex-wrap:wrap;margin:.9rem 0;font-size:13px}'
            . '.pager a{padding:.15rem .5rem;border:1px solid #c7d3e0;border-radius:4px;background:#fff;text-decoration:none;color:#14304a}'
            . '.pager .cur{padding:.15rem .55rem;background:#14304a;color:#fff;border-radius:4px}'
            . 'dialog#reac-apercu{width:min(1100px,94vw);max-width:94vw;border:1px solid #c7d3e0;border-radius:8px;padding:.8rem;box-shadow:0 10px 40px rgba(20,48,74,.25)}'
            . 'dialog#reac-apercu::backdrop{background:rgba(20,48,74,.45)}'
            . '.fiche-tete{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:1.2rem;align-items:start;margin-bottom:1rem}'
            . '.fiche-tete .col-gauche .card{margin:0}'
            . '.fiche-tete .col-gauche h2,.fiche-tete .col-droite h2{margin-top:0}'
            . '@media(max-width:860px){.fiche-tete{grid-template-columns:1fr}}'
            . 'table.at-cp{width:100%;border-collapse:collapse;table-layout:fixed}'
            . 'table.at-cp th,table.at-cp td{border:1px solid #9aa7b4;padding:.5rem .6rem;vertical-align:top}'
            . 'table.at-cp thead th{background:#fff;text-align:center;font-size:.8rem;line-height:1.15}'
            . 'table.at-cp th.c-at,table.at-cp td.c-at{width:56px;text-align:center;background:#cdf3c7}'
            . 'table.at-cp td.c-at-lib{width:38%;background:#cdf3c7}'
            . 'table.at-cp th.c-cp,table.at-cp td.c-cp{width:56px;text-align:center;background:#fbf9a3}'
            . 'table.at-cp td.c-cp-lib{background:#fbf9a3}'
            . '.at-bascule{display:none}'
            . '.at-fermer{display:none}'
            . '@media(max-width:860px){'
            . 'table.at-cp{table-layout:auto}'
            . 'table.at-cp th.c-at,table.at-cp td.c-at{width:34px;padding:.25rem .1rem;font-size:12px;text-align:center}'
            . 'table.at-cp th.c-at-lib,table.at-cp td.c-at-lib{display:none}'
            . 'table.at-cp tr:has(.at-bascule:checked) td.c-at-lib{display:table-cell;width:auto;padding:.35rem;font-size:12px;background:#cdf3c7}'
            . 'table.at-cp th.c-cp,table.at-cp td.c-cp{width:22px;padding:.25rem .1rem;font-size:11px}'
            . 'table.at-cp td.c-at .at-volet{display:block;cursor:pointer;color:#20602c;font-weight:700;padding:.35rem 0;border-radius:3px}'
            . 'table.at-cp tr:has(.at-bascule:checked) td.c-at .at-volet{background:#cdf3c7}'
            . 'table.at-cp td.c-at .at-volet::after{content:" \25B8";font-size:10px;color:#5b6b7c}'
            . 'table.at-cp td.c-at-lib .at-fermer{display:none}'
            . 'table.at-cp tr:has(.at-bascule:checked) td.c-at-lib .at-fermer{display:inline-block;float:right;margin:0 0 .2rem .5rem;padding:.1rem .35rem;border:1px solid #9aa7b4;border-radius:3px;font-size:11px;color:#5b6b7c;cursor:pointer;background:#fff}'
            . 'table.at-cp tr:has(.at-bascule:checked) td.c-at .at-volet::after{content:" \25BE"}'
            . '}'
            . 'table.at-cp details.detail-cp{margin-top:.35rem}'
            . 'table.at-cp ul.items{margin:.2rem 0 .2rem 1rem}'
            . 'button.succes{background:#2f7a3f;border-color:#2f7a3f}'
            . '.reac-ligne{display:flex;align-items:center;gap:.6rem;flex-wrap:wrap}'
            . '.reac-mini{font-size:11px;color:#5b6b7c;line-height:1.35}'
            . '.titre-ligne{display:flex;align-items:flex-start;justify-content:space-between;gap:1rem;flex-wrap:wrap;margin-bottom:.8rem}'
            . '.titre-texte{min-width:0}'
            . '.titre-ligne h1{margin:0 0 .15rem}'
            . '.titre-ligne .card{margin:0;padding:.35rem .6rem;align-self:center}'
            . 'header{gap:.55rem}'
            . 'header a.avec-icone,header summary.avec-icone{display:flex;align-items:center;gap:.4rem}'
            . 'header svg{width:15px;height:15px;flex:0 0 15px;stroke:currentColor;fill:none;stroke-width:1.8;stroke-linecap:round;stroke-linejoin:round}'
            . 'nav.menu-groupe{position:relative}'
            . 'nav.menu-groupe>details>summary{list-style:none;cursor:pointer;padding:.35rem .55rem;border-radius:5px;color:#cfe0f0;font-size:14px}'
            . 'nav.menu-groupe>details>summary::-webkit-details-marker{display:none}'
            . 'nav.menu-groupe>details>summary:hover,nav.menu-groupe>details[open]>summary,nav.menu-groupe.actif>details>summary{background:rgba(255,255,255,.12);color:#fff}'
            . 'nav.menu-groupe.actif>details>summary{box-shadow:inset 0 -2px 0 #7fb2e0}'
            . 'nav.menu-groupe .sous-menu{position:absolute;top:calc(100% + .45rem);left:0;background:#fff;border:1px solid #c7d3e0;border-radius:7px;box-shadow:0 10px 28px rgba(20,48,74,.22);min-width:250px;padding:.3rem;z-index:30}'
            . 'nav.menu-groupe .sous-menu a{display:flex;align-items:center;gap:.55rem;padding:.45rem .6rem;border-radius:5px;color:#1b2430;font-size:14px;text-decoration:none}'
            . 'nav.menu-groupe .sous-menu a:hover,nav.menu-groupe .sous-menu a.on{background:#eef3f8;color:#14304a;font-weight:600}'
            . 'nav.menu-groupe .sous-menu svg{color:#5b6b7c}'
            . 'nav.menu-groupe .sous-menu a.on svg,nav.menu-groupe .sous-menu a:hover svg{color:#14304a}'
            . '.version-pill{font-size:11px;font-weight:600;padding:.1rem .42rem;border-radius:10px;background:rgba(255,255,255,.18);color:#eaf2fa;letter-spacing:.02em;white-space:nowrap}'
            . 'header a.deconnexion{margin-left:auto;display:flex;align-items:center;gap:.4rem}'
            . ".basculeur{position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden}.burger{display:none;align-items:center;gap:.4rem;background:rgba(255,255,255,.14);border-radius:6px;padding:.4rem .55rem;color:#fff;font-size:14px;cursor:pointer}.burger svg{width:18px;height:18px;flex:0 0 18px}#voile,#tiroir{display:none}.tiroir-tete{display:flex;align-items:center;justify-content:space-between;gap:.5rem;padding-bottom:.4rem;border-bottom:1px solid #e3e9f0;margin-bottom:.4rem}#tiroir h3{margin:1rem 0 .35rem;font-size:11px;text-transform:uppercase;letter-spacing:.07em;color:#5b6b7c}#tiroir a{display:flex;align-items:center;gap:.6rem;padding:.6rem .5rem;border-radius:6px;color:#1b2430;text-decoration:none;font-size:15px}#tiroir a.on,#tiroir a:active{background:#eef3f8;font-weight:600}#tiroir svg{width:18px;height:18px;flex:0 0 18px;stroke:#5b6b7c;fill:none;stroke-width:1.8;stroke-linecap:round;stroke-linejoin:round}#tiroir .fermer{font-size:24px;line-height:1;color:#5b6b7c;cursor:pointer;padding:0 .3rem}@media(max-width:860px){header nav,header>a.deconnexion{display:none}.burger{display:inline-flex}#voile{display:block;position:fixed;inset:0;background:rgba(12,28,44,.45);opacity:0;pointer-events:none;transition:opacity .18s;z-index:60}#tiroir{display:block;position:fixed;top:0;left:0;bottom:0;width:84%;max-width:330px;background:#fff;z-index:70;transform:translateX(-102%);transition:transform .2s ease;overflow-y:auto;padding:1rem 1rem 2rem;box-shadow:2px 0 18px rgba(20,48,74,.25)}.basculeur:checked ~ #voile{opacity:1;pointer-events:auto}.basculeur:checked ~ #tiroir{transform:none}}"
            . "header{gap:.6rem}.brand{display:inline-flex;align-items:center;gap:.45rem}.brand svg{width:20px;height:20px;flex:0 0 20px;stroke:#fff;fill:none;stroke-width:1.7;stroke-linecap:round;stroke-linejoin:round}.mobile-actions{display:none;margin-left:auto;align-items:center;gap:.35rem}.mobile-actions a{display:inline-flex;align-items:center;justify-content:center;width:36px;height:36px;border-radius:8px;background:rgba(255,255,255,.14)}.mobile-actions a:active{background:rgba(255,255,255,.3)}.mobile-actions svg{width:19px;height:19px;flex:0 0 19px;stroke:#fff;fill:none;stroke-width:1.9;stroke-linecap:round;stroke-linejoin:round}@media(max-width:860px){header{padding:.45rem .7rem;gap:.4rem;flex-wrap:nowrap}.brand .brand-texte{display:none}.brand svg{width:24px;height:24px;flex:0 0 24px}.mobile-actions{display:flex}.burger{padding:.45rem;font-size:0;gap:0;line-height:0}.burger svg{width:22px;height:22px;flex:0 0 22px}}"
            . '.processus{display:flex;flex-wrap:wrap;gap:.45rem;margin:.1rem 0 .7rem}
.processus form{margin:0}
.proc-etape{display:inline-flex;align-items:center;gap:.35rem;border:1px solid #c7d3e0;border-radius:999px;padding:.32rem .7rem;background:#fff;font-size:13px;margin:0}
.proc-bouton{cursor:pointer}
.proc-ico{font-size:15px;line-height:1}
</style></head><body><input type="checkbox" id="basculeur-tiroir" class="basculeur" aria-hidden="true">';

        if ($authenticated) {
            $pages = [
                'dashboard' => 'Tableau de bord',
                'certifications' => 'Certifications',
                'liens' => 'Liens REAC',
                'etiquettes' => 'Étiquettes',
                'documents' => 'Documents',
                'imports' => 'Imports',
                'maj' => 'Mise à jour',
                'deploiement' => 'Déploiement',
                'mail' => 'Mail',
                'journal' => 'Journal',
                'diag' => 'Diagnostic',
                'favoris' => 'Favoris',
            ];
            $icones = [
                'dashboard' => '<rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/>',
                'certifications' => '<path d="M6 3h9l4 4v14H6z"/><path d="M15 3v4h4"/><path d="M9 13h6M9 17h6"/>',
                'favoris' => '<path d="M12 3.5l2.6 5.4 5.9.8-4.3 4.2 1 5.9-5.2-2.8-5.2 2.8 1-5.9L3.5 9.7l5.9-.8z"/>',
                'liens' => '<path d="M9.5 14.5l5-5"/><path d="M8 12l-1.6 1.6a3.9 3.9 0 105.5 5.5L13.5 17"/><path d="M16 12l1.6-1.6a3.9 3.9 0 10-5.5-5.5L10.5 7"/>',
                'etiquettes' => '<path d="M3 12.5V4h8.5L21 13.5 13.5 21z"/><circle cx="7.5" cy="7.5" r="1.3"/>',
                'imports' => '<path d="M12 3v11"/><path d="M8 10l4 4 4-4"/><path d="M4 17v3h16v-3"/>',
                'maj' => '<path d="M20 12a8 8 0 10-2.6 5.9"/><path d="M20 4v5h-5"/>',
                'journal' => '<path d="M5 4h11l3 3v13H5z"/><path d="M8 9h8M8 13h8M8 17h5"/>',
                'mail' => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/>',
                'deploiement' => '<circle cx="12" cy="5.5" r="2"/><circle cx="12" cy="18.5" r="2"/><path d="M12 7.5v9"/>',
                'diag' => '<path d="M3 12h4l2.5-6 4 12 2.5-6h5"/>',
                'documents' => '<path d="M7 3h7l4 4v14H7z"/><path d="M14 3v4h4"/><path d="M4 7v14"/><path d="M9 12h6M9 16h4"/>',
                'logout' => '<path d="M10 4H5v16h5"/><path d="M14 8l4 4-4 4"/><path d="M18 12H9"/>',
            ];
            $groupes = [
                ['cle' => 'gestion', 'libelle' => 'Gestion France Compétences', 'icone' => 'certifications',
                    'pages' => ['certifications', 'favoris', 'liens', 'etiquettes', 'documents']],
                ['cle' => 'admin', 'libelle' => 'Administration', 'icone' => 'maj',
                    'pages' => ['imports', 'maj', 'deploiement', 'journal', 'mail', 'diag']],
            ];
            $fichierVersion = dirname(__DIR__) . '/version.txt';
            $versionBadge = is_file($fichierVersion) ? trim((string) file_get_contents($fichierVersion)) : '';
            $logoBase = '<ellipse cx="9" cy="5" rx="6" ry="2.5"/>'
                . '<path d="M3 5v6c0 1.4 2.7 2.5 6 2.5s6-1.1 6-2.5V5"/>'
                . '<path d="M3 11v6c0 1.4 2.7 2.5 6 2.5s6-1.1 6-2.5v-6"/>'
                . '<path d="M18.5 9.5l2.2 2.5-2.2 2.5"/><path d="M22.3 9.5L20.1 12l2.2 2.5"/>';
            echo '<header><span class="brand"><svg viewBox="0 0 24 24" aria-hidden="true">' . $logoBase . '</svg>'
                . '<span class="brand-texte">Base tampon RNCP</span></span>'
                . ($versionBadge !== '' ? '<span class="version-pill" title="Version en cours">v' . View::e($versionBadge) . '</span>' : '')
                . '<label for="basculeur-tiroir" class="burger" aria-label="Ouvrir le menu">'
                . '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/></svg>Menu</label>';
            echo '<nav><a class="avec-icone' . ($page === 'dashboard' ? ' on' : '') . '" href="?p=dashboard">'
                . '<svg viewBox="0 0 24 24" aria-hidden="true">' . $icones['dashboard'] . '</svg>Tableau de bord</a></nav>';
            foreach ($groupes as $groupe) {
                $actifGroupe = in_array($page, $groupe['pages'], true);
                echo '<nav class="menu-groupe' . ($actifGroupe ? ' actif' : '') . '"><details' . ($actifGroupe ? ' open' : '') . '>'
                    . '<summary class="avec-icone"><svg viewBox="0 0 24 24" aria-hidden="true">' . $icones[$groupe['icone']] . '</svg>'
                    . View::e($groupe['libelle']) . '</summary><div class="sous-menu">';
                foreach ($groupe['pages'] as $cle) {
                    $label = $pages[$cle] ?? $cle;
                    $icone = $icones[$cle] ?? $icones['liens'];
                    echo '<a href="?p=' . View::e($cle) . '"' . ($page === $cle ? ' class="on"' : '') . '>'
                        . '<svg viewBox="0 0 24 24" aria-hidden="true">' . $icone . '</svg>' . View::e($label) . '</a>';
                }
                echo '</div></details></nav>';
            }
            echo '<a class="deconnexion" href="?logout=1"><svg viewBox="0 0 24 24" aria-hidden="true">' . $icones['logout'] . '</svg>Déconnexion</a></header>';
            echo '<div class="mobile-actions">'
                . '<a href="?p=dashboard" aria-label="Tableau de bord" title="Tableau de bord"><svg viewBox="0 0 24 24" aria-hidden="true">'
                . '<rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/>'
                . '<rect x="3" y="14" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/></svg></a>'
                . '<a href="?logout=1" aria-label="Déconnexion" title="Déconnexion"><svg viewBox="0 0 24 24" aria-hidden="true">'
                . '<path d="M10 4H5v16h5"/><path d="M14 8l4 4-4 4"/><path d="M18 12H9"/></svg></a></div>';
            echo '<label for="basculeur-tiroir" id="voile" aria-label="Fermer le menu"></label>';
            echo '<aside id="tiroir" aria-label="Menu principal">';
            echo '<div class="tiroir-tete"><strong style="font-size:15px">Base tampon RNCP</strong>'
                . '<label for="basculeur-tiroir" class="fermer" aria-label="Fermer">×</label></div>';
            echo '<a href="?p=dashboard"' . ($page === 'dashboard' ? ' class="on"' : '') . '>'
                . '<svg viewBox="0 0 24 24" aria-hidden="true">' . $icones['dashboard'] . '</svg>Tableau de bord</a>';
            foreach ($groupes as $groupe) {
                echo '<h3>' . View::e($groupe['libelle']) . '</h3>';
                foreach ($groupe['pages'] as $cle) {
                    echo '<a href="?p=' . View::e($cle) . '"' . ($page === $cle ? ' class="on"' : '') . '>'
                        . '<svg viewBox="0 0 24 24" aria-hidden="true">' . ($icones[$cle] ?? $icones['liens']) . '</svg>'
                        . View::e($pages[$cle] ?? $cle) . '</a>';
                }
            }
            echo '<h3>Compte</h3><a href="?logout=1"><svg viewBox="0 0 24 24" aria-hidden="true">'
                . $icones['logout'] . '</svg>Déconnexion</a></aside>';
        }
        echo '<main>';
    }

    public static function footer(): void
    {
        echo '</main></body></html>';
    }

    public static function csrfField(string $token): string
    {
        return '<input type="hidden" name="csrf" value="' . self::e($token) . '">';
    }

    /**
     * Couleur d alerte sur une date de fin d enregistrement :
     * 1 mois rouge, 3 mois orange, 6 mois jaune.
     */
    public static function couleurFin(string $date): string
    {
        if ($date === '' || $date === '0000-00-00') {
            return '';
        }
        $fin = strtotime($date);
        if ($fin === false) {
            return '';
        }
        $jours = (int) floor(($fin - strtotime(date('Y-m-d'))) / 86400);
        if ($jours < 0) {
            return 'color:#6b7280';
        }
        if ($jours <= 30) {
            return 'color:#b00020;font-weight:600';
        }
        if ($jours <= 91) {
            return 'color:#c2410c;font-weight:600';
        }
        if ($jours <= 182) {
            return 'color:#8a6d00;font-weight:600';
        }
        return '';
    }
}
