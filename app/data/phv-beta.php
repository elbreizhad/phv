<?php
/**
 * PHV bêta : nouvelle mise en forme du programme d'hygiène vitale, au format
 * « document cabinet » (objectifs, conseil alimentaire, menu type, activité,
 * stress, tableaux produits avec photo et lien).
 * Totalement séparé du PHV actuel (table phv) : rien n'y est modifié.
 */
require_once __DIR__ . '/produits-schema.php';
require_once __DIR__ . '/fiches-pathologies.php';

function syncPhvBetaSchema(PDO $db): array
{
    $db->exec("CREATE TABLE IF NOT EXISTS phv_beta (
        id INT AUTO_INCREMENT PRIMARY KEY,
        consultation_id INT NOT NULL UNIQUE,
        user_id INT NOT NULL,
        contenu JSON NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        FOREIGN KEY (consultation_id) REFERENCES consultations(id) ON DELETE CASCADE,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $log = ['Table du PHV bêta vérifiée (phv_beta).'];
    // Programme partagé avec la cliente (lien à jeton, après validation)
    foreach (['partage_token' => 'CHAR(32) NULL UNIQUE', 'partage_at' => 'DATETIME NULL', 'envoye_at' => 'DATETIME NULL'] as $col => $def) {
        if (!$db->query("SHOW COLUMNS FROM phv_beta LIKE " . $db->quote($col))->fetch()) {
            $db->exec("ALTER TABLE phv_beta ADD COLUMN $col $def");
            $log[] = "Colonne phv_beta.$col ajoutée.";
        }
    }
    // Modèles de PHV enregistrés par la praticienne (composition et textes réutilisables)
    $db->exec("CREATE TABLE IF NOT EXISTS phv_modeles (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        nom VARCHAR(120) NOT NULL,
        contenu JSON NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX (user_id),
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $log[] = 'Table des modèles de PHV vérifiée (phv_modeles).';
    return $log;
}

/** Sections texte du PHV bêta : clé => [titre, sous-titre éventuel, aide]. Une ligne = une puce. */
function phvBetaSections(): array
{
    return [
        'objectifs'      => ['Objectifs', null, 'Un objectif par ligne'],
        'rappels'        => ['Conseil alimentaire', 'Petit rappel', 'Mastication, calme, horaires…'],
        'limiter'        => ['Conseil alimentaire', 'Aliments à limiter / éviter', ''],
        'privilegier'    => ['Conseil alimentaire', 'Aliments à privilégier', ''],
        'menu_petitdej'  => ['Menu type', 'Petit-déjeuner', ''],
        'menu_dejeuner'  => ['Menu type', 'Déjeuner', ''],
        'menu_collation' => ['Menu type', 'Collation', ''],
        'menu_diner'     => ['Menu type', 'Dîner', ''],
        'activite'       => ['Activité physique', null, ''],
        'stress'         => ['Gestion du stress & des émotions', null, 'Cohérence cardiaque, respiration…'],
        'routine_soir'   => ['Gestion du stress & des émotions', 'Routine du soir et sommeil', ''],
        'autres'         => ['Autres conseils', null, ''],
    ];
}

/** Quel champ de fiche pathologie alimente quelle section. */
function phvBetaFicheMap(): array
{
    return [
        'conseils_alimentation' => 'rappels',
        'aliments_eviter'       => 'limiter',
        'aliments_privilegier'  => 'privilegier',
        'conseils_activite'     => 'activite',
        'conseils_stress'       => 'stress',
        'conseils_routine'      => 'routine_soir',
    ];
}

/**
 * Parties du document (modules standards) : clé => [sous-sections [clé => sous-titre imprimé|null]].
 * Le titre imprimé vient des réglages de mise en page (phvStyleTitresDefaut).
 */
function phvBetaGroupes(): array
{
    return [
        'objectifs'    => ['objectifs' => null],
        'alimentation' => ['rappels' => 'Petit rappel :', 'limiter' => 'Aliments à limiter / éviter :', 'privilegier' => 'Aliments à privilégier :'],
        'menu'         => ['menu_petitdej' => 'Petit-déjeuner :', 'menu_dejeuner' => 'Déjeuner :', 'menu_collation' => 'Collation :', 'menu_diner' => 'Dîner :'],
        'activite'     => ['activite' => null],
        'stress'       => ['stress' => null, 'routine_soir' => 'Routine du soir :'],
        'produits'     => [],
        'autres'       => ['autres' => null],
    ];
}

/** Blocs ajoutés au document (constructeur) : type => libellé. */
function phvBetaTypesLibres(): array
{
    return [
        'texte' => 'Texte libre', 'citation' => 'Citation', 'sep' => 'Séparateur',
        'journee' => 'Ma journée type', 'assiette' => 'Mon assiette', 'eau' => 'Hydratation',
        'cure' => 'Calendrier de la cure', 'priorites' => 'À retenir',
        'suivi' => 'Mon suivi', 'remplacer' => 'Remplacer… par…', 'courses' => 'Liste de courses', 'rdv' => 'Prochain rendez-vous',
    ];
}

/** Palette du constructeur : groupe => [type => description]. */
function phvBetaPalette(): array
{
    return [
        'Visuels' => ['journee' => 'Frise heure par heure', 'assiette' => 'Proportions en image', 'eau' => 'Verres à boire par jour',
                      'cure' => 'Quel produit, quelle semaine', 'priorites' => 'Les 3 priorités en grand'],
        'Pratique' => ['suivi' => 'Grille à cocher semaine par semaine', 'remplacer' => 'Les échanges faciles',
                       'courses' => 'À cocher au magasin', 'rdv' => 'Date et modalité'],
        'Blocs libres' => ['texte' => 'Un paragraphe à vous', 'citation' => 'Une phrase qui motive', 'sep' => 'Une respiration entre deux parties'],
    ];
}

/** Contenu de départ d'un bloc visuel ou pratique. */
function phvBetaDonneesDefaut(string $type): array
{
    switch ($type) {
        case 'journee':
            return ['items' => [['h' => '7 h', 't' => "Lever, grand verre d'eau tiède"], ['h' => '7 h 30', 't' => 'Petit-déjeuner'],
                ['h' => '12 h 30', 't' => 'Déjeuner puis quelques minutes de marche'], ['h' => '16 h 30', 't' => 'Collation'],
                ['h' => '19 h 30', 't' => 'Dîner léger'], ['h' => '21 h 30', 't' => 'Écrans éteints'], ['h' => '22 h 30', 't' => 'Coucher']]];
        case 'assiette':
            return ['parts' => [['n' => 'Légumes', 'p' => 50], ['n' => 'Protéines', 'p' => 25], ['n' => 'Féculents complets', 'p' => 25]]];
        case 'eau':
            return ['verres' => 8, 'note' => '1,5 L par jour, surtout entre les repas'];
        case 'cure':
            return ['semaines' => 6, 'items' => [['n' => 'Produit 1', 'de' => 1, 'a' => 4], ['n' => 'Pause', 'de' => 5, 'a' => 6]]];
        case 'priorites':
            return ['items' => ['Première priorité', 'Deuxième priorité', 'Troisième priorité']];
        case 'suivi':
            return ['semaines' => 4, 'items' => ['Habitude 1', 'Habitude 2', 'Habitude 3']];
        case 'remplacer':
            return ['items' => [['Café après 14 h', 'Infusion'], ['Biscuits le soir', "Une poignée d'amandes"]]];
        case 'courses':
            return ['items' => ['Légumes de saison', 'Oléagineux']];
        case 'rdv':
            return ['jour' => '', 'mois' => '', 'quand' => '', 'note' => ''];
    }
    return [];
}

/** Données d'un bloc, nettoyées (longueurs, nombres, nombre de lignes). */
function phvBetaNettoyerDonnees(string $type, $d): array
{
    $d = is_array($d) ? $d : [];
    $txt = fn($v, int $max = 200) => mb_substr(trim(str_replace(["\r", "\n"], ' ', (string)(is_scalar($v) ? $v : ''))), 0, $max);
    $int = fn($v, int $min, int $max) => max($min, min($max, (int)(is_scalar($v) ? $v : 0)));
    $liste = fn($v, int $n) => array_slice(array_values(array_filter((array)$v, 'is_array')), 0, $n);
    $chaines = fn($v, int $n) => array_slice(array_values(array_filter(array_map(fn($x) => $txt($x), (array)$v), 'strlen')), 0, $n);
    switch ($type) {
        case 'journee':
            return ['items' => array_map(fn($x) => ['h' => $txt($x['h'] ?? '', 20), 't' => $txt($x['t'] ?? '')], $liste($d['items'] ?? [], 16))];
        case 'assiette':
            return ['parts' => array_map(fn($x) => ['n' => $txt($x['n'] ?? '', 60), 'p' => $int($x['p'] ?? 0, 0, 100)], $liste($d['parts'] ?? [], 5))];
        case 'eau':
            return ['verres' => $int($d['verres'] ?? 8, 1, 15), 'note' => $txt($d['note'] ?? '', 300)];
        case 'cure':
            $sem = $int($d['semaines'] ?? 6, 1, 16);
            return ['semaines' => $sem, 'items' => array_map(function ($x) use ($txt, $int, $sem) {
                $de = $int($x['de'] ?? 1, 1, $sem);
                return ['n' => $txt($x['n'] ?? '', 80), 'de' => $de, 'a' => $int($x['a'] ?? $de, $de, $sem)];
            }, $liste($d['items'] ?? [], 10))];
        case 'priorites':
            return ['items' => $chaines($d['items'] ?? [], 5)];
        case 'suivi':
            return ['semaines' => $int($d['semaines'] ?? 4, 1, 8), 'items' => $chaines($d['items'] ?? [], 10)];
        case 'remplacer':
            return ['items' => array_map(fn($x) => [$txt($x[0] ?? ''), $txt($x[1] ?? '')], $liste($d['items'] ?? [], 12))];
        case 'courses':
            return ['items' => $chaines($d['items'] ?? [], 40)];
        case 'rdv':
            return ['jour' => $txt($d['jour'] ?? '', 4), 'mois' => $txt($d['mois'] ?? '', 12), 'quand' => $txt($d['quand'] ?? ''), 'note' => $txt($d['note'] ?? '', 300)];
    }
    return [];
}

/**
 * Liste ordonnée des modules du PHV. Les anciens PHV (sans liste) reçoivent
 * l'ordre historique : le document est imprimé exactement comme avant.
 * Module standard : {id, type:'std', cle, titre?, masque?, ia?}
 * Bloc ajouté     : {id, type, titre, texte, auteur, d (données du bloc), masque?, ia?}
 * Chaque partie standard figure une et une seule fois (ajoutée en fin, masquée, si absente
 * d'une liste enregistrée ; visible pour un PHV qui n'a jamais eu de liste).
 */
function phvBetaModules(array $contenu): array
{
    $groupes = phvBetaGroupes();
    $types = phvBetaTypesLibres();
    $out = [];
    $vus = [];
    $avecListe = !empty($contenu['modules']) && is_array($contenu['modules']);
    foreach ((array)($contenu['modules'] ?? []) as $m) {
        if (!is_array($m)) {
            continue;
        }
        $type = (string)($m['type'] ?? '');
        if ($type === 'std') {
            $cle = (string)($m['cle'] ?? '');
            if (!isset($groupes[$cle]) || isset($vus[$cle])) {
                continue;
            }
            $vus[$cle] = true;
            $out[] = ['id' => $cle, 'type' => 'std', 'cle' => $cle,
                      'titre' => mb_substr(trim((string)($m['titre'] ?? '')), 0, 150),
                      'masque' => !empty($m['masque']), 'ia' => !empty($m['ia'])];
        } elseif (isset($types[$type])) {
            $id = preg_replace('/[^a-z0-9_]/', '', (string)($m['id'] ?? ''));
            if ($id === '' || isset($groupes[$id]) || isset($vus[$id])) {
                $id = 'm' . bin2hex(random_bytes(4));
            }
            $vus[$id] = true;
            $out[] = ['id' => $id, 'type' => $type,
                      'titre' => mb_substr(trim((string)($m['titre'] ?? '')), 0, 150),
                      'texte' => mb_substr(trim((string)($m['texte'] ?? '')), 0, 20000),
                      'auteur' => mb_substr(trim((string)($m['auteur'] ?? '')), 0, 150),
                      'd' => phvBetaNettoyerDonnees($type, $m['d'] ?? []),
                      'masque' => !empty($m['masque']), 'ia' => !empty($m['ia'])];
        }
        if (count($out) >= 80) {
            break;
        }
    }
    foreach (array_keys($groupes) as $cle) {
        if (!isset($vus[$cle])) {
            $out[] = ['id' => $cle, 'type' => 'std', 'cle' => $cle, 'titre' => '', 'masque' => $avecListe, 'ia' => false];
        }
    }
    return $out;
}

/** Rendu d'un bloc ajouté dans le document remis à la cliente (impression, lien). */
function phvBetaRenduBloc(array $m): string
{
    $d = $m['d'] ?? [];
    $titre = $m['titre'] !== '' ? $m['titre'] : (phvBetaTypesLibres()[$m['type']] ?? '');
    $h2 = $titre !== '' ? '<h2>' . e($titre) . '</h2>' : '';
    $coul = ['var(--c1)', 'var(--c2)', '#d9a441', '#7c9cbf', '#b08bbb'];
    switch ($m['type']) {
        case 'sep':
            return '<div class="b-sep" aria-hidden="true"><span>❦</span></div>';
        case 'journee':
            if (!$d['items']) {
                return '';
            }
            $h = '';
            foreach ($d['items'] as $x) {
                $h .= '<div><b>' . e($x['h']) . '</b><i></i><span>' . e($x['t']) . '</span></div>';
            }
            return $h2 . '<div class="b-jt">' . $h . '</div>';
        case 'assiette':
            if (!$d['parts']) {
                return '';
            }
            $total = array_sum(array_column($d['parts'], 'p')) ?: 1;
            $a = -M_PI / 2;
            $svg = '';
            $leg = '';
            foreach ($d['parts'] as $i => $x) {
                $b = $a + 2 * M_PI * $x['p'] / $total;
                $c = $coul[$i % 5];
                if ($x['p'] >= $total) {
                    $svg .= '<circle cx="50" cy="50" r="46" fill="' . $c . '"/>';
                } elseif ($x['p'] > 0) {
                    $svg .= sprintf('<path d="M50 50L%.2f %.2fA46 46 0 %d 1 %.2f %.2fZ" fill="%s" stroke="#fff" stroke-width="1.5"/>',
                        50 + 46 * cos($a), 50 + 46 * sin($a), $b - $a > M_PI ? 1 : 0, 50 + 46 * cos($b), 50 + 46 * sin($b), $c);
                }
                $leg .= '<li><span class="pt" style="background:' . $c . '"></span>' . e($x['n']) . ' · <b>' . (int)$x['p'] . ' %</b></li>';
                $a = $b;
            }
            return $h2 . '<div class="b-ass"><svg viewBox="0 0 100 100" role="img" aria-label="' . e($titre) . '">' . $svg . '</svg><ul>' . $leg . '</ul></div>';
        case 'eau':
            $verre = '<svg viewBox="0 0 24 30" aria-hidden="true"><path d="M4 2h16l-2 25H6z" fill="#e3effa" stroke="#5b9bd5" stroke-width="1.5" stroke-linejoin="round"/><path d="M5.2 11h13.6l-1.3 15H6.5z" fill="#8dbbe6"/></svg>';
            return $h2 . '<div class="b-eau" role="img" aria-label="' . (int)$d['verres'] . ' verres par jour">' . str_repeat($verre, (int)$d['verres']) . '</div>'
                . ($d['note'] !== '' ? '<p class="libre">' . e($d['note']) . '</p>' : '');
        case 'cure':
            if (!$d['items']) {
                return '';
            }
            $n = (int)$d['semaines'];
            $col = 'grid-template-columns:repeat(' . $n . ',minmax(0,1fr))';
            $h = '<div class="r h"><span></span><div class="g" style="' . $col . '">';
            for ($i = 1; $i <= $n; $i++) {
                $h .= '<span>S' . $i . '</span>';
            }
            $h .= '</div></div>';
            foreach ($d['items'] as $x) {
                $pause = mb_strtolower($x['n']) === 'pause';
                $h .= '<div class="r"><span>' . e($x['n']) . '</span><div class="g" style="' . $col . '">' . str_repeat('<span></span>', $n)
                    . '<em class="' . ($pause ? 'pause' : '') . '" style="left:' . round(($x['de'] - 1) / $n * 100, 2) . '%;right:' . round(($n - $x['a']) / $n * 100, 2) . '%">'
                    . 'S' . $x['de'] . ($x['a'] > $x['de'] ? ' → S' . $x['a'] : '') . '</em></div></div>';
            }
            return $h2 . '<div class="b-cure">' . $h . '</div>';
        case 'priorites':
            if (!$d['items']) {
                return '';
            }
            $h = '';
            foreach ($d['items'] as $i => $x) {
                $h .= '<div><b>' . ($i + 1) . '</b>' . e($x) . '</div>';
            }
            return $h2 . '<div class="b-prio">' . $h . '</div>';
        case 'suivi':
            if (!$d['items']) {
                return '';
            }
            $h = '<tr><th></th>';
            for ($i = 1; $i <= $d['semaines']; $i++) {
                $h .= '<th>Semaine ' . $i . '</th>';
            }
            $h .= '</tr>';
            foreach ($d['items'] as $x) {
                $h .= '<tr><td>' . e($x) . '</td>' . str_repeat('<td><span class="dots">' . str_repeat('<i></i>', 7) . '</span></td>', (int)$d['semaines']) . '</tr>';
            }
            return $h2 . '<table class="b-suivi">' . $h . '</table>';
        case 'remplacer':
            if (!$d['items']) {
                return '';
            }
            $h = '';
            foreach ($d['items'] as $x) {
                $h .= '<div><s>' . e($x[0]) . '</s><span aria-label="remplacer par">→</span><b>' . e($x[1]) . '</b></div>';
            }
            return $h2 . '<div class="b-rpl">' . $h . '</div>';
        case 'courses':
            if (!$d['items']) {
                return '';
            }
            return $h2 . '<ul class="b-crs">' . implode('', array_map(fn($x) => '<li>' . e($x) . '</li>', $d['items'])) . '</ul>';
        case 'rdv':
            if ($d['quand'] === '' && $d['note'] === '') {
                return '';
            }
            return $h2 . '<div class="b-rdv">' . ($d['jour'] !== '' ? '<div class="cal"><small>' . e($d['mois']) . '</small><b>' . e($d['jour']) . '</b></div>' : '')
                . '<div><b>' . e($d['quand']) . '</b>' . ($d['note'] !== '' ? '<br>' . e($d['note']) : '') . '</div></div>';
    }
    return '';
}

/** Styles des blocs visuels dans le document (couleurs de la mise en page : --c1, --c2). */
function phvBetaCssBlocs(): string
{
    return '.b-sep{text-align:center;color:var(--c1);margin:14px 0;display:flex;align-items:center;gap:12px}.b-sep::before,.b-sep::after{content:"";flex:1;height:1px;background:#ddd}'
        . '.b-jt{margin:6px 0 4px}.b-jt div{display:grid;grid-template-columns:62px 16px minmax(0,1fr);gap:8px;align-items:start;padding:2px 0;break-inside:avoid}'
        . '.b-jt b{text-align:right;color:var(--c1)}.b-jt i{width:10px;height:10px;border-radius:50%;border:3px solid var(--c2);margin-top:4px;background:#fff}'
        . '.b-ass{display:flex;gap:18px;align-items:center;flex-wrap:wrap;break-inside:avoid}.b-ass svg{width:140px;height:140px;flex:none}'
        . '.b-ass ul{list-style:none;padding:0;margin:0}.b-ass li{margin:4px 0}.b-ass .pt{display:inline-block;width:12px;height:12px;border-radius:3px;margin-right:8px;vertical-align:-1px}'
        . '.b-eau{display:flex;gap:6px;flex-wrap:wrap;margin:6px 0}.b-eau svg{width:24px;height:31px}'
        . '.b-cure{display:grid;gap:4px;font-size:.92em;break-inside:avoid}.b-cure .r{display:grid;grid-template-columns:minmax(90px,150px) minmax(0,1fr);gap:10px;align-items:center}'
        . '.b-cure .g{display:grid;gap:3px;position:relative;height:22px}.b-cure .g span{background:#f2f2ee;border-radius:4px}'
        . '.b-cure .g em{position:absolute;top:3px;bottom:3px;border-radius:99px;background:var(--c1);color:#fff;font:600 11px/16px sans-serif;font-style:normal;padding:0 8px;white-space:nowrap;overflow:hidden;-webkit-print-color-adjust:exact;print-color-adjust:exact}'
        . '.b-cure .g em.pause{background:#ddd;color:#555}.b-cure .h{color:#777;font-size:11px}.b-cure .h .g{height:auto}.b-cure .h .g span{background:none;text-align:center}'
        . '.b-prio{display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:10px;margin:6px 0;break-inside:avoid}'
        . '.b-prio div{background:#f4f7f2;border-radius:10px;padding:12px;font-weight:500;-webkit-print-color-adjust:exact;print-color-adjust:exact}.b-prio b{display:block;font:700 24px/1 var(--ft);color:var(--c2);margin-bottom:6px}'
        . '.b-suivi{width:100%;border-collapse:collapse;font-size:.85em;break-inside:avoid}.b-suivi td,.b-suivi th{border-bottom:1px solid #e5e5e0;padding:5px 4px;text-align:left}.b-suivi th{color:#777;font-weight:600}'
        . '.b-suivi .dots{display:inline-flex;gap:3px}.b-suivi .dots i{width:10px;height:10px;border:1.5px solid var(--c1);border-radius:50%}'
        . '.b-rpl{display:grid;gap:5px;margin:6px 0}.b-rpl div{display:grid;grid-template-columns:minmax(0,1fr) 24px minmax(0,1fr);gap:8px;align-items:center}'
        . '.b-rpl s{color:#888;text-decoration-color:var(--c2)}.b-rpl>div>span{color:var(--c2);font-weight:700;text-align:center;font-size:1.15em}.b-rpl b{color:var(--c1)}'
        . '.b-crs{columns:2;column-gap:2rem;list-style:none;padding:0;margin:6px 0}.b-crs li{margin:0;padding:3px 0;break-inside:avoid}.b-crs li::before{content:"";display:inline-block;width:11px;height:11px;border:1.5px solid #888;border-radius:3px;margin-right:8px;vertical-align:-1px}'
        . '.b-rdv{display:flex;gap:14px;align-items:center;background:#f4f7f2;border-radius:12px;padding:12px 14px;break-inside:avoid;-webkit-print-color-adjust:exact;print-color-adjust:exact}'
        . '.b-rdv .cal{width:52px;text-align:center;background:#fff;border-radius:8px;overflow:hidden;flex:none;box-shadow:0 1px 3px rgba(0,0,0,.12)}'
        . '.b-rdv .cal small{display:block;background:var(--c2);color:#fff;font-size:11px;font-weight:600;padding:2px}.b-rdv .cal b{display:block;font:700 22px/1.4 var(--ft)}'
        . '@media(max-width:560px){.b-crs{columns:1}.b-cure .r{grid-template-columns:minmax(70px,100px) minmax(0,1fr)}}';
}

/** Prochain rendez-vous de la cliente (pour le bloc « Prochain rendez-vous »). */
function phvBetaProchainRdv(PDO $db, int $userId, int $clientId): array
{
    $vide = phvBetaDonneesDefaut('rdv');
    try {
        $st = $db->prepare("SELECT * FROM rendez_vous WHERE user_id = ? AND client_id = ? AND date_rdv > CURDATE()
            AND statut IN ('planifie','confirme') ORDER BY date_rdv, heure_debut LIMIT 1");
        $st->execute([$userId, $clientId]);
        $r = $st->fetch();
    } catch (PDOException $e) {
        $r = false;
    }
    if (!$r) {
        return $vide;
    }
    $ts = strtotime($r['date_rdv'] . ' ' . $r['heure_debut']);
    $jours = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];
    $mois = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
    $court = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];
    $m = (int)date('n', $ts) - 1;
    $heure = (int)date('G', $ts) . ' h' . (date('i', $ts) !== '00' ? ' ' . date('i', $ts) : '');
    $lieu = trim((string)$r['lieu']);
    $note = match (true) {
        !empty($r['visio_enabled']) || $r['type_rdv'] === 'visio' || $lieu === 'En visio' => 'En visio : le lien vous est envoyé avant le rendez-vous.',
        $r['type_rdv'] === 'telephone' || $lieu === 'Par téléphone' => 'Par téléphone.',
        $lieu === '' => '',
        in_array(mb_strtolower($lieu), ['cabinet', 'au cabinet'], true) => 'Au cabinet.',
        default => 'Au cabinet : ' . rtrim($lieu, '.') . '.',
    };
    return ['jour' => date('j', $ts), 'mois' => $court[$m],
            'quand' => ucfirst($jours[(int)date('w', $ts)]) . ' ' . date('j', $ts) . ' ' . $mois[$m] . ' ' . date('Y', $ts) . ' · ' . $heure,
            'note' => $note];
}

/**
 * Enregistre le contenu du PHV. Les clés non fournies (ordre des modules,
 * brouillon IA…) sont conservées : un enregistrement partiel (fiches retenues
 * en séance, brouillon IA) ne défait pas la mise en forme choisie.
 */
function phvBetaEnregistrer(PDO $db, int $consultId, int $userId, array $donnees): void
{
    $st = $db->prepare("SELECT contenu FROM phv_beta WHERE consultation_id = ? AND user_id = ?");
    $st->execute([$consultId, $userId]);
    $json = $st->fetchColumn();
    unset($donnees['nouveau'], $donnees['repris'], $donnees['sans_modules']);
    if (isset($donnees['modules'])) {
        $donnees['modules'] = phvBetaModules($donnees);
    }
    if ($json !== false) {
        $avant = json_decode((string)$json, true) ?: [];
        $tout = array_merge($avant, $donnees);
        // Brouillon de l'IA pas encore relu : le client garde la dernière version validée
        if (empty($tout['ia']['a_verifier'])) {
            unset($tout['version_client']);
        } elseif (empty($avant['ia']['a_verifier']) && !isset($avant['version_client'])) {
            $tout['version_client'] = array_diff_key($avant, ['precedent' => 1, 'version_client' => 1]);
        }
        $db->prepare("UPDATE phv_beta SET contenu = ? WHERE consultation_id = ? AND user_id = ?")
            ->execute([json_encode($tout, JSON_UNESCAPED_UNICODE), $consultId, $userId]);
    } else {
        $db->prepare("INSERT INTO phv_beta (consultation_id, user_id, contenu) VALUES (?, ?, ?)")
            ->execute([$consultId, $userId, json_encode($donnees, JSON_UNESCAPED_UNICODE)]);
    }
}

/** Repère de la version enregistrée : change dès que le PHV est modifié ailleurs. */
function phvBetaVersion(PDO $db, int $consultId): string
{
    $st = $db->prepare('SELECT contenu FROM phv_beta WHERE consultation_id = ?');
    $st->execute([$consultId]);
    return md5((string)$st->fetchColumn());
}

/** Contenu à garder pour « revenir à la version d'avant ». */
function phvBetaGarder(array $contenu): array
{
    return ['modules' => $contenu['modules'] ?? [], 'sections' => $contenu['sections'], 'produits' => $contenu['produits'], 'le' => date('Y-m-d H:i:s')];
}

/**
 * Rien à lire pour la personne qui recevrait ce PHV ? Compte les blocs
 * visibles qui portent un contenu : ni les séparateurs, ni le rappel du
 * prochain rendez-vous ne font un programme.
 */
function phvBetaVide(array $contenu): bool
{
    $groupes = phvBetaGroupes();
    foreach (phvBetaModules($contenu) as $m) {
        if ($m['masque'] || in_array($m['type'], ['sep', 'rdv'], true)) {
            continue;
        }
        if ($m['type'] === 'std') {
            if ($m['cle'] === 'produits') {
                if (!empty($contenu['produits'])) {
                    return false;
                }
                continue;
            }
            foreach (array_keys($groupes[$m['cle']]) as $sec) {
                if (trim((string)($contenu['sections'][$sec] ?? '')) !== '') {
                    return false;
                }
            }
        } elseif (in_array($m['type'], ['texte', 'citation'], true)) {
            if ($m['texte'] !== '') {
                return false;
            }
        } elseif (phvBetaRenduBloc($m) !== '') {
            return false;
        }
    }
    return true;
}

const PHV_MESSAGE_VIDE = "ce PHV est vide. Écrivez au moins un conseil ou ajoutez un produit avant de l'envoyer.";

/**
 * Blocs visibles qui contiennent encore les textes d'exemple du constructeur
 * (« Première priorité », « Habitude 1 »…) : ils ne doivent pas partir au client.
 */
function phvBetaExemplesRestants(array $contenu): array
{
    $noms = phvBetaTypesLibres();
    $exemples = [];
    foreach (['priorites', 'suivi'] as $t) {
        $exemples[$t] = phvBetaDonneesDefaut($t)['items'];
    }
    $exemples['cure'] = ['Produit 1'];
    $out = [];
    foreach (phvBetaModules($contenu) as $m) {
        if ($m['masque'] || !isset($exemples[$m['type']])) {
            continue;
        }
        $textes = array_map(fn($x) => trim(is_array($x) ? (string)($x['n'] ?? '') : (string)$x), $m['d']['items'] ?? []);
        if (array_intersect($textes, $exemples[$m['type']])) {
            $nom = $noms[$m['type']];
            $out[] = $m['titre'] !== '' ? $m['titre'] : (is_array($nom) ? (string)($nom['nom'] ?? $nom['titre'] ?? $nom[0] ?? $m['type']) : (string)$nom);
        }
    }
    return array_values(array_unique($out));
}

/** Refus de partage à cause d'exemples restants (null : rien à redire). */
function phvBetaRefusExemples(array $contenu): ?string
{
    $r = phvBetaExemplesRestants($contenu);
    return $r ? 'il reste des textes d\'exemple dans ' . implode(', ', array_map(fn($x) => '« ' . $x . ' »', $r)) . '. Remplacez-les ou retirez le bloc.' : null;
}

/** Partage le PHV (lien à jeton) : la séance est alors terminée. */
function phvBetaPartager(PDO $db, int $consultId, int $userId): void
{
    $db->prepare("UPDATE phv_beta SET partage_token = COALESCE(partage_token, ?), partage_at = NOW() WHERE consultation_id = ? AND user_id = ?")
        ->execute([bin2hex(random_bytes(16)), $consultId, $userId]);
    $db->prepare("UPDATE consultations SET statut = 'terminee' WHERE id = ? AND user_id = ?")->execute([$consultId, $userId]);
}

/** Retire le partage : la séance repasse à l'étape PHV. */
function phvBetaRetirerPartage(PDO $db, int $consultId, int $userId): void
{
    $db->prepare("UPDATE phv_beta SET partage_token = NULL, partage_at = NULL WHERE consultation_id = ? AND user_id = ?")->execute([$consultId, $userId]);
    $db->prepare("UPDATE consultations SET statut = 'phv' WHERE id = ? AND user_id = ? AND statut = 'terminee'")->execute([$consultId, $userId]);
}

/** Mise à niveau : les séances dont le PHV est déjà partagé passent à « Terminée ». */
function syncStatutsPhvPartages(PDO $db): array
{
    $n = $db->exec("UPDATE consultations c JOIN phv_beta p ON p.consultation_id = c.id
        SET c.statut = 'terminee', c.updated_at = c.updated_at WHERE p.partage_token IS NOT NULL AND c.statut <> 'terminee'");
    return ["Séances au PHV partagé marquées terminées : $n."];
}

/** Charge la consultation (du praticien connecté) avec le client. */
function phvBetaConsultation(PDO $db, int $consultId, int $userId): ?array
{
    $st = $db->prepare("SELECT c.*, cl.prenom AS client_prenom, cl.nom AS client_nom, cl.adresse AS client_adresse, cl.date_naissance AS client_dob,
            cl.profession AS client_profession, cl.traitements_en_cours AS client_traitements, cl.antecedents_medicaux AS client_antecedents,
            cl.allergies AS client_allergies, cl.grossesse AS client_grossesse, cl.allaitement AS client_allaitement
        FROM consultations c JOIN clients cl ON cl.id = c.client_id WHERE c.id = ? AND c.user_id = ?");
    $st->execute([$consultId, $userId]);
    $c = $st->fetch() ?: null;
    if ($c) {
        // Traitements et antécédents cités à une autre séance, pas encore recopiés dans la fiche
        require_once __DIR__ . '/profil-sante.php';
        $c['client_reprise'] = santeReprise($db, $userId, (int)$c['client_id'], $consultId);
        $c['client_sante'] = trim(implode("\n", array_filter([(string)$c['client_traitements'], (string)$c['client_antecedents'], santeTexte($c['client_reprise'])])));
    }
    return $c;
}

/** Ce que voit le client : la dernière version relue (null : rien de validé à montrer). */
function phvBetaContenuClient(PDO $db, int $consultId): ?array
{
    $c = phvBetaContenu($db, $consultId);
    if (empty($c['ia']['a_verifier'])) {
        return $c;
    }
    if (empty($c['version_client']['sections'])) {
        return null;
    }
    $v = $c['version_client'];
    $v['sections'] = array_merge(array_fill_keys(array_keys(phvBetaSections()), ''), (array)$v['sections']);
    $v['produits'] = (array)($v['produits'] ?? []);
    $v['fiches'] = (array)($v['fiches'] ?? []);
    $v['modules'] = phvBetaModules($v);
    $v['nouveau'] = false;
    return $v;
}

/** Contenu enregistré, ou pré-rempli depuis le PHV actuel s'il existe. */
function phvBetaContenu(PDO $db, int $consultId): array
{
    $vide = ['sections' => array_fill_keys(array_keys(phvBetaSections()), ''), 'produits' => [], 'fiches' => [], 'nouveau' => true];
    $st = $db->prepare("SELECT contenu FROM phv_beta WHERE consultation_id = ?");
    $st->execute([$consultId]);
    $json = $st->fetchColumn();
    if ($json) {
        $c = json_decode($json, true) ?: [];
        $c['sections'] = array_merge($vide['sections'], array_intersect_key((array)($c['sections'] ?? []), $vide['sections']));
        $c['produits'] = (array)($c['produits'] ?? []);
        $c['fiches'] = (array)($c['fiches'] ?? []);
        $c['sans_modules'] = empty($c['modules']); // jamais composé : le modèle de départ s'applique à l'ouverture
        $c['modules'] = phvBetaModules($c);
        $c['nouveau'] = false;
        return $c;
    }
    // Reprise du PHV actuel (lecture seule) pour ne rien ressaisir
    try {
        $st = $db->prepare("SELECT * FROM phv WHERE consultation_id = ?");
        $st->execute([$consultId]);
        if ($phv = $st->fetch()) {
            $map = ['objectifs' => 'objectifs', 'alimentation' => 'rappels', 'alimentation_eviter' => 'limiter',
                    'alimentation_privilegier' => 'privilegier', 'activite_physique' => 'activite',
                    'gestion_stress' => 'stress', 'routine_soir' => 'routine_soir', 'menu_type' => 'autres'];
            foreach ($map as $col => $sec) {
                if (!empty($phv[$col]) && is_string($phv[$col])) {
                    $vide['sections'][$sec] = trim($vide['sections'][$sec] . "\n" . trim(strip_tags($phv[$col])));
                }
            }
            $vide['repris'] = true;
        }
    } catch (PDOException $e) {
    }
    $vide['modules'] = phvBetaModules($vide);
    $vide['sans_modules'] = true;
    return $vide;
}

/** Texte de la consultation (motif, réponses, synthèse, traitements) pour classer les fiches. */
function phvBetaTexteConsultation(PDO $db, array $consultation): array
{
    $morceaux = [$consultation['motif'] ?? '', $consultation['motif_categorie'] ?? '', $consultation['client_traitements'] ?? '', $consultation['client_antecedents'] ?? ''];
    $liees = [];
    $st = $db->prepare("SELECT question_key, reponse FROM consultation_reponses WHERE consultation_id = ?");
    $st->execute([$consultation['id']]);
    foreach ($st->fetchAll() as $r) {
        $morceaux[] = (string)$r['reponse'];
        if ($r['question_key'] === 'motif_pathologies_liees') {
            $liees = array_merge($liees, array_map('trim', explode(',', (string)$r['reponse'])));
        }
    }
    try {
        $st = $db->prepare("SELECT priorite_1, priorite_2, priorite_3, observations FROM consultation_synthese WHERE consultation_id = ?");
        $st->execute([$consultation['id']]);
        if ($s = $st->fetch()) {
            $morceaux = array_merge($morceaux, array_values(array_map('strval', $s)));
        }
    } catch (PDOException $e) {
    }
    // Notes prises pendant une consultation bêta
    try {
        $st = $db->prepare("SELECT notes FROM consultation_beta WHERE consultation_id = ?");
        $st->execute([$consultation['id']]);
        foreach (json_decode((string)$st->fetchColumn(), true) ?: [] as $n) {
            if (($n['qui'] ?? '') === 'naturo') {
                continue; // une question posée n'est pas une réponse du client
            }
            $morceaux[] = (string)($n['texte'] ?? '');
        }
    } catch (PDOException $e) {
    }
    return [mb_strtolower(implode(' ', $morceaux)), array_map('mb_strtolower', array_filter($liees))];
}

/** Classe les fiches pathologies d'après la consultation. Retourne [[fiche, score, mots], …]. */
/** Minuscules sans accents (comparaisons du lexique des fiches). */
function phvBetaSansAccents(string $t): string
{
    $t = mb_strtolower($t);
    if (class_exists('Normalizer')) {
        return preg_replace('/\p{Mn}+/u', '', Normalizer::normalize($t, Normalizer::FORM_D));
    }
    return strtr($t, ['à' => 'a', 'â' => 'a', 'ä' => 'a', 'ç' => 'c', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
        'î' => 'i', 'ï' => 'i', 'ô' => 'o', 'ö' => 'o', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ÿ' => 'y', 'œ' => 'oe', 'æ' => 'ae']);
}

/**
 * Fiches à suggérer d'après le texte de la consultation.
 * Score : fiche reliée au motif (100), mot du nom de la fiche (6),
 * expression du lexique des mots de tous les jours (4 par expression trouvée).
 */
function phvBetaSuggestFiches(string $texte, array $liees): array
{
    require_once __DIR__ . '/fiches-lexique.php';
    $vides = ['syndrome', 'maladie', 'maladies', 'chronique', 'troubles', 'trouble', 'accompagnement', 'naturopathique',
              'personnes', 'infection', 'infections', 'pathologies', 'effets', 'secondaires', 'traitements', 'contraception', 'exposition', 'jeune', 'enfant', 'sante', 'feminine', 'sexuelle', 'courants', 'humeur', 'personnalite'];
    $t = ' ' . preg_replace('/[^a-z0-9]+/', ' ', phvBetaSansAccents($texte)) . ' ';
    $lexique = fichesLexique();
    $res = [];
    foreach (getFichesPathologies() as $f) {
        $score = in_array(mb_strtolower($f['nom']), $liees, true) ? 100 : 0;
        $mots = [];
        foreach (preg_split('/[^a-z]+/', phvBetaSansAccents($f['nom'])) as $m) {
            if (strlen($m) < 5 || in_array($m, $vides, true)) {
                continue;
            }
            if (str_contains($t, ' ' . substr($m, 0, 6))) {
                $score += 6;
                $mots[] = $m;
            }
        }
        foreach ($lexique[$f['nom']] ?? [] as $expr) {
            $e = ' ' . preg_replace('/[^a-z0-9]+/', ' ', $expr);
            // mots courts (sigles) : mot entier ; sinon début de mot
            if (str_contains($t, strlen($expr) <= 4 ? $e . ' ' : $e)) {
                $score += 4;
                $mots[] = $expr;
            }
        }
        if ($score > 0) {
            // « fatigu » est déjà dit par « fatigue » : on n'affiche que la forme la plus longue
            $mots = array_values(array_filter(array_unique($mots), fn($m) => !array_filter($mots, fn($x) => $x !== $m && str_starts_with($x, $m))));
            $res[] = ['fiche' => $f, 'score' => $score, 'mots' => $mots];
        }
    }
    usort($res, fn($a, $b) => [$b['score'], count($b['mots'])] <=> [$a['score'], count($a['mots'])]);
    return array_slice($res, 0, 6);
}

/** Âge à partir d'une date de naissance. */
function phvBetaAge(?string $dob): ?int
{
    if (!$dob) {
        return null;
    }
    try {
        return (new DateTime($dob))->diff(new DateTime())->y;
    } catch (Exception $e) {
        return null;
    }
}

/* ------------------------------------------------------------------ */
/* Modèles de PHV : « Modèle de base », « Document vide » et les siens */
/* ------------------------------------------------------------------ */

/** Modèles enregistrés par la praticienne : [id => nom]. */
function phvModeles(PDO $db, int $userId): array
{
    try {
        $st = $db->prepare("SELECT id, nom FROM phv_modeles WHERE user_id = ? ORDER BY nom");
        $st->execute([$userId]);
        return array_column($st->fetchAll(), 'nom', 'id');
    } catch (PDOException $e) {
        return []; // table créée au prochain déploiement
    }
}

/** Mise à niveau : colonnes et tables du PHV, puis statut des séances déjà partagées. */
function syncPhvEnvoi(PDO $db): array
{
    return array_merge(syncPhvBetaSchema($db), syncStatutsPhvPartages($db));
}

/**
 * Envoie au client, par e-mail, le lien de son programme (déjà partagé).
 * @return string|null message d'erreur, ou null si l'e-mail est parti
 */
function phvBetaEnvoyer(PDO $db, int $consultId, int $userId): ?string
{
    require_once __DIR__ . '/email.php';
    require_once __DIR__ . '/questionnaires.php'; // appUrlAbsolue()
    if (!emailPret()) {
        return "l'envoi d'e-mails n'est pas encore configuré. Copiez le lien pour le transmettre.";
    }
    $st = $db->prepare("SELECT p.partage_token, p.envoye_at, c.prenom, c.nom, c.email, u.prenom AS p_prenom, u.nom AS p_nom, u.email AS p_email
        FROM phv_beta p JOIN consultations s ON s.id = p.consultation_id JOIN clients c ON c.id = s.client_id JOIN users u ON u.id = p.user_id
        WHERE p.consultation_id = ? AND p.user_id = ? AND p.partage_token IS NOT NULL");
    $st->execute([$consultId, $userId]);
    $r = $st->fetch();
    if (!$r) {
        return "le programme n'est pas partagé.";
    }
    if (!emailAdresseValide((string)$r['email'])) {
        return "le client n'a pas d'adresse e-mail valide dans sa fiche.";
    }
    $nomP = trim($r['p_prenom'] . ' ' . $r['p_nom']);
    $maj = !empty($r['envoye_at']);
    $ok = emailEnvoyer((string)$r['email'], $maj ? "Votre programme d'hygiène vitale a été mis à jour" : "Votre programme d'hygiène vitale", emailGabarit($maj ? 'Votre programme est à jour' : 'Votre programme est prêt', [
        'Bonjour ' . $r['prenom'] . ',',
        $nomP . ($maj ? ' a mis à jour votre' : ' a préparé votre') . " programme d'hygiène vitale à la suite de votre séance. Il s'ouvre sur votre téléphone ou votre ordinateur, sans compte, et vous pouvez l'imprimer.",
        'Gardez ce message : le lien montre toujours la dernière version. Une question ? Répondez simplement à ce message.',
    ], ['texte' => 'Ouvrir mon programme', 'url' => appUrlAbsolue() . '/index.php?page=programme&t=' . $r['partage_token']], 'Message envoyé par ' . APP_NAME . ' pour ' . $nomP . '.'), [
        'nom_destinataire' => trim($r['prenom'] . ' ' . $r['nom']),
        'nom_expediteur' => $nomP !== '' ? $nomP . ' via ' . APP_NAME : APP_NAME,
        'repondre_a' => (string)$r['p_email'],
    ]);
    if (!$ok) {
        return "l'envoi a échoué. Réessayez, ou copiez le lien.";
    }
    $db->prepare('UPDATE phv_beta SET envoye_at = NOW(), updated_at = updated_at WHERE consultation_id = ? AND user_id = ?')->execute([$consultId, $userId]);
    return null;
}

/** Dernier PHV de ce client avant cette séance : ['id' => consultation, 'date'] ou null. */
function phvBetaPrecedent(PDO $db, int $userId, array $consultation): ?array
{
    $st = $db->prepare("SELECT s.id, s.date_consultation AS date FROM phv_beta p JOIN consultations s ON s.id = p.consultation_id
        WHERE p.user_id = ? AND s.client_id = ? AND s.id <> ? AND (s.date_consultation < ? OR (s.date_consultation = ? AND s.id < ?))
        ORDER BY s.date_consultation DESC, s.id DESC LIMIT 1");
    $st->execute([$userId, (int)$consultation['client_id'], (int)$consultation['id'], $consultation['date_consultation'], $consultation['date_consultation'], (int)$consultation['id']]);
    return $st->fetch() ?: null;
}

/** Modèles proposés d'office. */
function phvModelesFixes(): array
{
    return ['base' => 'Modèle de base', 'vide' => 'Document vide'];
}

/**
 * Charge un modèle : 'base', 'vide' ou l'identifiant d'un modèle de la praticienne.
 * @return array|null ['nom', 'modules', 'sections', 'produits']
 */
function phvModeleCharger(PDO $db, int $userId, string $cle): ?array
{
    $groupes = array_keys(phvBetaGroupes());
    if ($cle === 'base' || $cle === 'vide') {
        return ['nom' => phvModelesFixes()[$cle], 'sections' => [], 'produits' => [],
                'modules' => array_map(fn($c) => ['type' => 'std', 'cle' => $c, 'masque' => $cle === 'vide'], $groupes)];
    }
    $seance = preg_match('/^seance-(\d{1,10})$/', $cle, $m) ? (int)$m[1] : 0; // PHV d'une séance passée
    if (!$seance && !ctype_digit($cle)) {
        return null;
    }
    try {
        $st = $db->prepare($seance
            ? "SELECT CONCAT('PHV du ', DATE_FORMAT(s.date_consultation, '%d/%m/%Y')) AS nom, p.contenu FROM phv_beta p JOIN consultations s ON s.id = p.consultation_id WHERE p.consultation_id = ? AND p.user_id = ?"
            : "SELECT nom, contenu FROM phv_modeles WHERE id = ? AND user_id = ?");
        $st->execute([$seance ?: (int)$cle, $userId]);
        $r = $st->fetch();
    } catch (PDOException $e) {
        return null;
    }
    if (!$r) {
        return null;
    }
    $c = json_decode((string)$r['contenu'], true) ?: [];
    return ['nom' => $r['nom'], 'modules' => (array)($c['modules'] ?? []),
            'sections' => array_intersect_key((array)($c['sections'] ?? []), phvBetaSections()),
            'produits' => array_values(array_filter((array)($c['produits'] ?? []), 'is_array'))];
}

/** Enregistre la composition d'un PHV comme modèle (avec ou sans les textes et produits). Retourne l'identifiant. */
function phvModeleEnregistrer(PDO $db, int $userId, string $nom, array $contenu, bool $avecTextes, ?int $remplacerId = null): int
{
    $nom = mb_substr(trim($nom), 0, 120) ?: 'Mon modèle';
    $modules = array_map(function ($m) {
        unset($m['ia']);
        return $m;
    }, phvBetaModules($contenu));
    $data = ['modules' => $modules];
    if ($avecTextes) {
        $data['sections'] = array_map(fn($t) => mb_substr((string)$t, 0, 20000), array_intersect_key((array)($contenu['sections'] ?? []), phvBetaSections()));
        $data['produits'] = array_values((array)($contenu['produits'] ?? []));
    }
    $json = json_encode($data, JSON_UNESCAPED_UNICODE);
    if ($remplacerId) {
        $st = $db->prepare("UPDATE phv_modeles SET nom = ?, contenu = ? WHERE id = ? AND user_id = ?");
        $st->execute([$nom, $json, $remplacerId, $userId]);
        if ($st->rowCount() || phvModeleCharger($db, $userId, (string)$remplacerId)) {
            return $remplacerId;
        }
    }
    $db->prepare("INSERT INTO phv_modeles (user_id, nom, contenu) VALUES (?, ?, ?)")->execute([$userId, $nom, $json]);
    return (int)$db->lastInsertId();
}

/**
 * Applique un modèle à un PHV.
 * $remplacer = true : la composition, les textes et les produits du modèle remplacent ceux du PHV
 *   (la version d'avant est gardée dans « precedent » pour pouvoir y revenir) ;
 * false (nouveau PHV) : la composition du modèle est reprise, ses textes et produits s'ajoutent à ceux déjà là.
 */
function phvModeleAppliquer(array $contenu, array $modele, bool $remplacer): array
{
    $sectionsVides = array_fill_keys(array_keys(phvBetaSections()), '');
    $avant = array_merge($sectionsVides, (array)($contenu['sections'] ?? []));
    $modules = array_map(function ($m) {
        if (is_array($m) && ($m['type'] ?? '') !== 'std') {
            $m['id'] = ''; // nouveaux identifiants
        }
        unset($m['ia']);
        return $m;
    }, $modele['modules']);
    $out = ['modules' => phvBetaModules(['modules' => $modules])];
    if ($remplacer) {
        $out['precedent'] = ['modules' => $contenu['modules'] ?? [], 'sections' => $avant, 'produits' => $contenu['produits'] ?? [], 'le' => date('Y-m-d H:i:s')];
        $out['sections'] = array_merge($sectionsVides, array_map('strval', $modele['sections']));
        $out['produits'] = $modele['produits'];
        return $out;
    }
    foreach ($modele['sections'] as $k => $texte) {
        $deja = array_map('trim', preg_split('/\R/u', $avant[$k]));
        $ajout = array_filter(array_map('trim', preg_split('/\R/u', (string)$texte)), fn($l) => $l !== '' && !in_array($l, $deja, true));
        if ($ajout) {
            $avant[$k] = trim($avant[$k] . "\n" . implode("\n", $ajout));
        }
    }
    $out['sections'] = $avant;
    $out['produits'] = array_values((array)($contenu['produits'] ?? []));
    $ids = array_map(fn($p) => (int)($p['id'] ?? 0), $out['produits']);
    foreach ($modele['produits'] as $p) {
        if (!in_array((int)($p['id'] ?? 0), $ids, true)) {
            $out['produits'][] = $p;
        }
    }
    return $out;
}

/** Modèle de départ des nouveaux PHV (réglage « Modèles de PHV »). */
function phvModeleDefaut(PDO $db, int $userId): string
{
    require_once __DIR__ . '/phv-style.php';
    $cle = (string)(phvStyleCharger($db, $userId)['modele_defaut'] ?? 'base');
    return $cle !== '' && phvModeleCharger($db, $userId, $cle) ? $cle : 'base';
}
