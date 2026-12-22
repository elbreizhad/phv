<?php
/**
 * Mise en page du PHV propre à chaque praticien : modèle visuel, logo,
 * titre, couleurs, polices, coordonnées affichées, titres des parties,
 * mot de fin et pied de page. Appliquée au document imprimable et au lien
 * envoyé à la cliente. Auto-réparé à chaque déploiement.
 */

function syncPhvStyleSchema(PDO $db): array
{
    $db->exec("CREATE TABLE IF NOT EXISTS phv_style (
        user_id INT PRIMARY KEY,
        reglages TEXT NULL,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    return ['Table de mise en page du PHV vérifiée (phv_style).'];
}

/** Modèles proposés, avec leurs couleurs et polices de départ. */
function phvStyleModeles(): array
{
    return [
        'classique' => ['nom' => 'Classique', 'desc' => 'Bandeau de couleur, titres soulignés.', 'couleur' => '#2d5a3d', 'couleur2' => '#8fb996', 'police_titres' => 'georgia', 'police_texte' => 'georgia'],
        'moderne'   => ['nom' => 'Moderne', 'desc' => 'Barre latérale, titres en étiquettes de couleur.', 'couleur' => '#1f6f78', 'couleur2' => '#e8963a', 'police_titres' => 'helvetica', 'police_texte' => 'helvetica'],
        'epure'     => ['nom' => 'Épuré', 'desc' => 'Beaucoup de blanc, filets fins, petites capitales.', 'couleur' => '#3a6b52', 'couleur2' => '#9aa5a0', 'police_titres' => 'systeme', 'police_texte' => 'systeme'],
        'nature'    => ['nom' => 'Nature', 'desc' => 'Tons doux, encadrés arrondis, ornements végétaux.', 'couleur' => '#5b7f3a', 'couleur2' => '#c9a66b', 'police_titres' => 'garamond', 'police_texte' => 'georgia'],
        'elegant'   => ['nom' => 'Élégant', 'desc' => 'Centré, doubles filets, titres en italique.', 'couleur' => '#6b4f7a', 'couleur2' => '#b89b5e', 'police_titres' => 'palatino', 'police_texte' => 'palatino'],
    ];
}

/** Polices disponibles partout (aucun appel à un service extérieur). */
function phvStylePolices(): array
{
    return [
        'georgia'   => ['Georgia', "Georgia,'Times New Roman',serif"],
        'palatino'  => ['Palatino', "'Palatino Linotype','Book Antiqua',Palatino,serif"],
        'garamond'  => ['Garamond', "Garamond,'EB Garamond','Times New Roman',serif"],
        'helvetica' => ['Helvetica / Arial', "'Helvetica Neue',Helvetica,Arial,sans-serif"],
        'trebuchet' => ['Trebuchet', "'Trebuchet MS',Tahoma,sans-serif"],
        'verdana'   => ['Verdana', 'Verdana,Geneva,sans-serif'],
        'systeme'   => ['Moderne (système)', "system-ui,-apple-system,'Segoe UI',Roboto,sans-serif"],
    ];
}

/** Coordonnées que le praticien peut faire figurer en en-tête. */
function phvStyleInfos(): array
{
    return ['nom' => 'Mon nom', 'mention' => 'Ma mention (titre, certification)', 'cabinet' => 'Nom du cabinet', 'adresse' => 'Adresse', 'telephone' => 'Téléphone', 'email' => 'E-mail', 'site' => 'Site web'];
}

/** Titres des parties du document (modifiables). */
function phvStyleTitresDefaut(): array
{
    return [
        'objectifs'   => 'Objectifs',
        'alimentation' => 'Conseil alimentaire',
        'menu'        => 'Menu type',
        'activite'    => 'Activité physique',
        'stress'      => 'Gestion du stress & des émotions',
        'produits'    => 'Compléments et produits conseillés',
        'autres'      => 'Autres conseils',
    ];
}

function phvStyleDefaut(): array
{
    $m = phvStyleModeles()['classique'];
    return [
        'modele' => 'classique',
        'couleur' => $m['couleur'], 'couleur2' => $m['couleur2'],
        'police_titres' => $m['police_titres'], 'police_texte' => $m['police_texte'],
        'titre' => "Programme d'hygiène de vie",
        'sous_titre' => 'Conseils personnalisés en naturopathie',
        'logo' => null, 'logo_position' => 'gauche', 'logo_taille' => 'm',
        'citation_afficher' => 1,
        'citation' => 'Que ton alimentation soit ta première médecine.',
        'citation_auteur' => 'Hippocrate',
        'infos' => ['nom', 'telephone', 'email'],
        'mention' => '',
        'mot_fin' => '',
        'signature' => '',
        'pied' => '',
        'titres' => phvStyleTitresDefaut(),
        'modele_defaut' => 'base', // modèle de départ d'un nouveau PHV : base, vide ou identifiant d'un modèle enregistré
    ];
}

function phvStyleCouleur($v, string $defaut): string
{
    return is_string($v) && preg_match('/^#[0-9a-fA-F]{6}$/', $v) ? strtolower($v) : $defaut;
}

function phvStyleTexte($v, int $max): string
{
    $v = is_string($v) ? trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $v)) : '';
    return mb_substr($v, 0, $max);
}

/** Valide des réglages venus d'un formulaire ou de la base (tout est borné). */
function phvStyleNettoyer(array $in, ?array $base = null): array
{
    $d = $base ?? phvStyleDefaut();
    $modeles = phvStyleModeles();
    $polices = phvStylePolices();
    $s = $d;
    if (isset($in['modele']) && isset($modeles[$in['modele']])) {
        $s['modele'] = $in['modele'];
    }
    $s['couleur'] = phvStyleCouleur($in['couleur'] ?? null, $d['couleur']);
    $s['couleur2'] = phvStyleCouleur($in['couleur2'] ?? null, $d['couleur2']);
    foreach (['police_titres', 'police_texte'] as $k) {
        if (isset($in[$k]) && isset($polices[$in[$k]])) {
            $s[$k] = $in[$k];
        }
    }
    foreach (['titre' => 120, 'sous_titre' => 160, 'citation' => 300, 'citation_auteur' => 80, 'mention' => 120, 'mot_fin' => 400, 'signature' => 120, 'pied' => 300] as $k => $max) {
        if (array_key_exists($k, $in)) {
            $s[$k] = phvStyleTexte($in[$k], $max);
        }
    }
    if (array_key_exists('citation_afficher', $in)) {
        $s['citation_afficher'] = !empty($in['citation_afficher']) ? 1 : 0;
    }
    if (isset($in['modele_defaut']) && is_string($in['modele_defaut']) && preg_match('/^(base|vide|\d{1,10})$/', $in['modele_defaut'])) {
        $s['modele_defaut'] = $in['modele_defaut'];
    }
    if (isset($in['logo_position']) && in_array($in['logo_position'], ['gauche', 'centre', 'droite'], true)) {
        $s['logo_position'] = $in['logo_position'];
    }
    if (isset($in['logo_taille']) && in_array($in['logo_taille'], ['s', 'm', 'l'], true)) {
        $s['logo_taille'] = $in['logo_taille'];
    }
    if (array_key_exists('logo', $in)) {
        $s['logo'] = is_string($in['logo']) && preg_match('#^phv/\d+/[a-f0-9]{24}\.(jpg|png|webp)$#', $in['logo']) ? $in['logo'] : null;
    }
    if (isset($in['infos']) && is_array($in['infos'])) {
        $s['infos'] = array_values(array_intersect(array_keys(phvStyleInfos()), $in['infos']));
    }
    if (isset($in['titres']) && is_array($in['titres'])) {
        foreach (phvStyleTitresDefaut() as $k => $defaut) {
            $t = phvStyleTexte($in['titres'][$k] ?? '', 80);
            $s['titres'][$k] = $t !== '' ? $t : $defaut;
        }
    }
    return $s;
}

function phvStyleCharger(PDO $db, int $userId): array
{
    try {
        $st = $db->prepare("SELECT reglages FROM phv_style WHERE user_id = ?");
        $st->execute([$userId]);
        $json = $st->fetchColumn();
    } catch (PDOException $e) {
        $json = null;
    }
    $r = $json ? (json_decode($json, true) ?: []) : [];
    return phvStyleNettoyer($r);
}

function phvStyleEnregistrer(PDO $db, int $userId, array $s): void
{
    $db->prepare("INSERT INTO phv_style (user_id, reglages) VALUES (?, ?) ON DUPLICATE KEY UPDATE reglages = VALUES(reglages)")
        ->execute([$userId, json_encode($s, JSON_UNESCAPED_UNICODE)]);
}

/** Dossier des logos d'un praticien (créé au besoin). */
function phvStyleLogoDir(int $userId): string
{
    $dir = dirname(__DIR__) . '/uploads/phv/' . $userId;
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    return $dir;
}

function phvStyleLogoUrl(?string $logo): ?string
{
    if (!$logo || !preg_match('#^phv/\d+/[a-f0-9]{24}\.(jpg|png|webp)$#', $logo)) {
        return null;
    }
    return APP_URL . '/uploads/' . $logo;
}

/** Coordonnées du praticien, dans l'ordre d'affichage, filtrées par ses choix. */
function phvStylePraticien(PDO $db, int $userId, array $s): array
{
    $u = [];
    $c = [];
    try {
        $st = $db->prepare("SELECT prenom, nom, email, telephone, adresse FROM users WHERE id = ?");
        $st->execute([$userId]);
        $u = $st->fetch() ?: [];
        $st = $db->prepare("SELECT nom_cabinet, adresse_cabinet, telephone_cabinet, email_cabinet, site_web FROM user_settings WHERE user_id = ?");
        $st->execute([$userId]);
        $c = $st->fetch() ?: [];
    } catch (PDOException $e) {
    }
    $valeurs = [
        'nom'       => trim(($u['prenom'] ?? '') . ' ' . ($u['nom'] ?? '')),
        'mention'   => $s['mention'],
        'cabinet'   => (string)($c['nom_cabinet'] ?? ''),
        'adresse'   => trim(preg_replace('/\s*\R\s*/u', ', ', (string)(($c['adresse_cabinet'] ?? '') ?: ($u['adresse'] ?? '')))),
        'telephone' => (string)(($c['telephone_cabinet'] ?? '') ?: ($u['telephone'] ?? '')),
        'email'     => (string)(($c['email_cabinet'] ?? '') ?: ($u['email'] ?? '')),
        'site'      => preg_replace('#^https?://#', '', (string)($c['site_web'] ?? '')),
    ];
    $lignes = [];
    foreach (array_keys(phvStyleInfos()) as $k) {
        if (in_array($k, $s['infos'], true) && trim($valeurs[$k]) !== '') {
            $lignes[$k] = $valeurs[$k];
        }
    }
    return ['lignes' => $lignes, 'nom' => $valeurs['nom'], 'toutes' => $valeurs];
}

/** Feuille de style du document : base commune + modèle + couleurs/polices. */
function phvStyleCss(array $s): string
{
    $polices = phvStylePolices();
    $ft = $polices[$s['police_titres']][1];
    $fb = $polices[$s['police_texte']][1];
    $vars = ':root{--c1:' . $s['couleur'] . ';--c2:' . $s['couleur2'] . ';--ft:' . $ft . ';--fb:' . $fb . '}';
    $base = <<<CSS
@page{size:A4;margin:16mm 15mm}
*{box-sizing:border-box}
body{font-family:var(--fb);color:#1d2a21;margin:0;background:#eef1ec;font-size:11.5pt;line-height:1.5}
.page{max-width:210mm;margin:20px auto;background:#fff;padding:18mm 16mm;box-shadow:0 10px 30px #0002}
.barre{max-width:210mm;margin:16px auto 0;display:flex;gap:10px;justify-content:flex-end;flex-wrap:wrap;font-family:system-ui,sans-serif}
.barre a,.barre button{font:600 14px system-ui,sans-serif;padding:9px 16px;border-radius:8px;border:1px solid #2d5a3d;background:#2d5a3d;color:#fff;cursor:pointer;text-decoration:none}
.barre a{background:#fff;color:#2d5a3d}
.ent{display:flex;align-items:center;gap:16px}
.ent-logo img{display:block;max-height:var(--logo-h);max-width:60mm;object-fit:contain}
.logo-s{--logo-h:14mm}.logo-m{--logo-h:22mm}.logo-l{--logo-h:34mm}
.logo-droite .ent{flex-direction:row-reverse}
.logo-centre .ent{flex-direction:column;text-align:center}
.ent-txt{flex:1;min-width:0}
.ent-txt strong{display:block;font-family:var(--ft);font-size:20pt;line-height:1.2}
.ent-txt em{display:block}
.prat{font-size:9.5pt;line-height:1.4;margin:10px 0 0}
.prat span{white-space:nowrap}
.prat span+span::before{content:" · ";opacity:.6}
.prat .p-nom{font-weight:bold}
.citation{text-align:center;font-style:italic;margin:16px 0 2px;font-weight:bold}
.auteur{text-align:center;font-weight:bold;margin:0 0 14px}
.libre{margin:4px 0}
.cliente{font-weight:bold;margin:14px 0 0}
.date{margin:2px 0 6px}
h2{font-family:var(--ft);font-size:13pt;margin:18px 0 6px;color:var(--c1);break-after:avoid}
.st,h3{font-weight:bold;margin:10px 0 4px;font-size:11.5pt;break-after:avoid}
ul{margin:0 0 6px;padding-left:20px}li{margin:2px 0}
li::marker{color:var(--c1)}
table{width:100%;border-collapse:collapse;margin:6px 0 10px;font-size:10.5pt;break-inside:auto}
tr{break-inside:avoid}
th{background:color-mix(in srgb,var(--c1) 12%,#fff);text-align:left;font-family:system-ui,sans-serif;font-size:9.5pt;letter-spacing:.02em}
th,td{border:1px solid #cfd8d1;padding:6px 8px;vertical-align:top}
td.photo{width:88px;text-align:center}td.photo img{width:76px;height:76px;object-fit:contain}
a{color:var(--c1)}
.fin{margin-top:22px;break-inside:avoid}
.fin p{margin:0;white-space:pre-line}
.fin .sign{margin-top:6px;font-family:var(--ft);font-style:italic;font-size:13pt;color:var(--c1)}
.pied{margin-top:16px;font-size:10pt;text-align:center;color:#444;white-space:pre-line}
.avert{margin-top:18px;font-size:9.5pt;color:#555;border-top:1px solid #ddd;padding-top:8px}
@media print{body{background:#fff}.page{box-shadow:none;margin:0;padding:0;max-width:none}.barre,.no-print{display:none}*{-webkit-print-color-adjust:exact;print-color-adjust:exact}}
@media (max-width:640px){.page{padding:18px 16px;margin:10px 0}.ent{flex-direction:column;text-align:center}.ent-txt strong{font-size:17pt}}
CSS;
    $modeles = [
        'classique' => <<<CSS
.ent{background:var(--c1);color:#fff;padding:16px 18px;border-radius:4px}
.ent-txt{text-align:center}.ent-txt strong{letter-spacing:.02em}.ent-txt em{opacity:.9}
.ent-logo{background:#fff;border-radius:4px;padding:4px}
.prat{text-align:center}
h2{text-decoration:underline;text-underline-offset:3px}
.st,h3{text-decoration:underline}
.cliente{text-decoration:underline}
CSS,
        'moderne' => <<<CSS
.ent{border-left:9px solid var(--c1);padding:6px 0 6px 16px}
.logo-centre .ent{border-left:0;border-top:9px solid var(--c1);padding:14px 0 0}
.ent-txt strong{color:var(--c1);text-transform:uppercase;letter-spacing:.04em;font-size:18pt}
.ent-txt em{color:var(--c2);font-style:normal;font-weight:600}
.prat{border-left:9px solid var(--c2);padding-left:16px}
.logo-centre .prat{border-left:0;padding-left:0;text-align:center}
h2{display:inline-block;background:var(--c1);color:#fff;padding:3px 12px;border-radius:4px;font-size:11.5pt;text-transform:uppercase;letter-spacing:.05em;margin-top:22px}
.st,h3{color:var(--c1)}
li::marker{color:var(--c2)}
.citation{border-left:4px solid var(--c2);text-align:left;padding-left:12px;font-weight:normal}
.auteur{text-align:left;padding-left:16px;font-weight:normal;color:#555}
th{background:var(--c1);color:#fff;border-color:var(--c1)}
.cliente{color:var(--c1)}
CSS,
        'epure' => <<<CSS
body{color:#2b2b2b}
.ent{border-bottom:1px solid #d6d6d6;padding-bottom:14px}
.ent-txt strong{font-weight:300;font-size:22pt;letter-spacing:.01em;color:#222}
.ent-txt em{font-style:normal;color:var(--c1);letter-spacing:.08em;text-transform:uppercase;font-size:9pt;margin-top:4px}
.prat{color:#666}
.citation{font-weight:normal;color:#555}
.auteur{font-weight:normal;color:#888;font-size:10pt}
h2{font-size:10.5pt;text-transform:uppercase;letter-spacing:.16em;border-bottom:1px solid var(--c2);padding-bottom:4px;margin-top:26px;font-weight:600}
.st,h3{font-weight:600;color:#444}
li::marker{color:var(--c2)}
th{background:transparent;border-color:#e2e2e2;color:#666;text-transform:uppercase}
td{border-color:#e2e2e2}
.page{padding:22mm 20mm}
CSS,
        'nature' => <<<CSS
body{background:color-mix(in srgb,var(--c2) 18%,#f4f1ea)}
.page{background:#fffdf8}
.ent{background:color-mix(in srgb,var(--c1) 11%,#fff);border-radius:16px;padding:16px 20px}
.ent-txt strong{color:var(--c1)}
.ent-txt em{color:color-mix(in srgb,var(--c1) 70%,#000)}
.citation{color:var(--c1)}
.citation::before,.citation::after{content:" ✿ ";color:var(--c2);font-style:normal}
h2{background:color-mix(in srgb,var(--c2) 22%,#fff);border-radius:999px;padding:4px 16px;font-size:12.5pt;margin-top:22px}
h2::before{content:"✿ ";color:var(--c2)}
.st,h3{color:var(--c1);font-style:italic}
li::marker{content:"• ";color:var(--c2)}
th{background:color-mix(in srgb,var(--c2) 22%,#fff);border-color:color-mix(in srgb,var(--c2) 45%,#fff)}
td{border-color:color-mix(in srgb,var(--c2) 45%,#fff)}
.fin{background:color-mix(in srgb,var(--c1) 8%,#fff);border-radius:14px;padding:12px 16px}
CSS,
        'elegant' => <<<CSS
.ent{border-top:4px double var(--c2);border-bottom:4px double var(--c2);padding:14px 0}
.ent-txt{text-align:center}
.ent-txt strong{color:var(--c1);font-variant:small-caps;letter-spacing:.1em;font-weight:normal;font-size:22pt}
.ent-txt em{color:var(--c2)}
.prat{text-align:center;color:#555}
.citation{font-weight:normal;color:var(--c1)}
.auteur{font-weight:normal;font-variant:small-caps;letter-spacing:.06em;color:var(--c2)}
h2{text-align:center;font-style:italic;font-weight:normal;font-size:15pt;margin-top:24px}
h2::before,h2::after{content:"";display:inline-block;width:28px;height:1px;background:var(--c2);vertical-align:middle;margin:0 12px}
.st,h3{font-variant:small-caps;letter-spacing:.04em;color:var(--c1)}
li::marker{color:var(--c2)}
th{background:transparent;border-color:color-mix(in srgb,var(--c2) 55%,#fff);font-variant:small-caps;color:var(--c1)}
td{border-color:color-mix(in srgb,var(--c2) 55%,#fff)}
.cliente{text-align:center}.date{text-align:center}
.fin{text-align:center}
CSS,
    ];
    return $vars . "\n" . $base . "\n" . ($modeles[$s['modele']] ?? '');
}

/** En-tête du document (logo, titre, sous-titre, coordonnées). */
function phvStyleEntete(array $s, array $praticien): string
{
    $logo = phvStyleLogoUrl($s['logo']);
    $h = '<header class="ent">';
    if ($logo) {
        $h .= '<div class="ent-logo"><img src="' . e($logo) . '" alt="Logo"></div>';
    }
    $h .= '<div class="ent-txt"><strong>' . e($s['titre']) . '</strong>';
    if ($s['sous_titre'] !== '') {
        $h .= '<em>' . e($s['sous_titre']) . '</em>';
    }
    $h .= '</div></header>';
    if ($praticien['lignes']) {
        $h .= '<p class="prat">';
        foreach ($praticien['lignes'] as $k => $v) {
            $h .= '<span class="p-' . e($k) . '">' . e($v) . '</span>';
        }
        $h .= '</p>';
    }
    return $h;
}

/**
 * En-tête complet du document (logo, titre, coordonnées, citation) :
 * le même HTML dans le PDF et dans le constructeur.
 */
function phvStyleRenduEntete(array $s, array $praticien): string
{
    $h = phvStyleEntete($s, $praticien);
    if ($s['citation_afficher'] && $s['citation'] !== '') {
        $h .= '<p class="citation">« ' . e(preg_replace('/^[\s«»"“”]+|[\s«»"“”]+$/u', '', $s['citation'])) . ' »</p>';
        if ($s['citation_auteur'] !== '') {
            $h .= '<p class="auteur">— ' . e($s['citation_auteur']) . '</p>';
        }
    }
    return $h;
}

/** Fin du document : mot de fin, signature, pied de page et avertissement. */
function phvStyleRenduFin(array $s): string
{
    $h = '';
    if ($s['mot_fin'] !== '' || $s['signature'] !== '') {
        $h .= '<div class="fin">';
        if ($s['mot_fin'] !== '') {
            $h .= '<p>' . e($s['mot_fin']) . '</p>';
        }
        if ($s['signature'] !== '') {
            $h .= '<p class="sign">' . e($s['signature']) . '</p>';
        }
        $h .= '</div>';
    }
    if ($s['pied'] !== '') {
        $h .= '<p class="pied">' . e($s['pied']) . '</p>';
    }
    return $h . '<p class="avert">Ces conseils d\'hygiène de vie ne remplacent pas un avis, un diagnostic ou un traitement médical. Ne modifiez jamais un traitement sans l\'accord de votre médecin.</p>';
}

/** Classes à poser sur le document (modèle visuel, position et taille du logo). */
function phvStyleClasses(array $s): string
{
    return 'm-' . $s['modele'] . ' logo-' . $s['logo_position'] . ' logo-' . $s['logo_taille'];
}

/**
 * La feuille de style du PDF, ramenée au document du constructeur ($portee) :
 * mêmes couleurs, polices, en-tête, titres et fin que le PDF.
 * Titres des parties : h2 du PDF = titre d'un bloc du constructeur ; h3 = sous-titre.
 */
function phvStyleCssPortee(array $s, string $portee = '.pc-page', bool $titresConstructeur = true): string
{
    $css = preg_replace('#/\*.*?\*/#s', '', phvStyleCss($s));
    $out = '';
    $n = strlen($css);
    $i = 0;
    while ($i < $n) {
        $acc = strpos($css, '{', $i);
        if ($acc === false) {
            break;
        }
        $sel = trim(substr($css, $i, $acc - $i));
        if ($sel !== '' && $sel[0] === '@') {
            // @page, @media : sans objet dans le constructeur
            $prof = 0;
            for ($j = $acc; $j < $n; $j++) {
                if ($css[$j] === '{') {
                    $prof++;
                } elseif ($css[$j] === '}' && --$prof === 0) {
                    break;
                }
            }
            $i = $j + 1;
            continue;
        }
        $fin = strpos($css, '}', $acc);
        $decl = substr($css, $acc + 1, $fin - $acc - 1);
        $i = $fin + 1;
        $sels = [];
        $racine = false;
        foreach (explode(',', $sel) as $x) {
            $x = trim($x);
            if ($x === '' || $x === '*') {
                continue;
            }
            if (in_array($x, [':root', 'body', '.page'], true)) {
                $sels[] = $portee;
                $racine = true;
                continue;
            }
            // Titres : h2 du PDF → titre de bloc ; h3 → sous-titre (constructeur seulement)
            if ($titresConstructeur) {
                $x = preg_replace('/(?<![\w.#-])h3\b/', '.pb-corps h4', $x);
                $x = preg_replace('/(?<![\w.#-])h2\b/', '.pb-tete h3', $x);
                $x = preg_replace('/^\.st\b/', '.pb-corps h4', $x);
            }
            // Classes posées sur le document lui-même
            if (preg_match('/^\.(m|logo)-[a-z]+/', $x)) {
                $sels[] = $portee . $x;
            } else {
                $sels[] = $portee . ' ' . $x;
            }
        }
        if (!$sels) {
            continue;
        }
        if ($racine) {
            // Fond, marges et ombre restent ceux du constructeur
            $decl = implode(';', array_filter(array_map('trim', explode(';', $decl)), fn($d) => $d !== '' && !preg_match('/^(background|margin|padding|max-width|box-shadow)\s*:/', $d)));
            if ($decl === '') {
                continue;
            }
        }
        $out .= implode(',', array_unique($sels)) . '{' . $decl . "}\n";
    }
    return $out;
}
