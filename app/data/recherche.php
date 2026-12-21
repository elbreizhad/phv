<?php
/**
 * Recherche commune à toute la bibliothèque du praticien : ressources,
 * fiches pathologies, protocoles, recettes, modèles de PHV et produits.
 *
 * Tolère les accents, les majuscules, le pluriel, une faute de frappe dans
 * un mot, la saisie en cours (début de mot) et quelques synonymes courants
 * (« insomnie » trouve le sommeil, « anxiété » le stress…). Les noms comptent
 * plus que le reste de la fiche.
 *
 * Chaque résultat sait aussi ce qu'il insère dans le PHV (section => texte).
 */
require_once __DIR__ . '/matiere-medicale.php';
require_once __DIR__ . '/fiches-biblio.php';
require_once __DIR__ . '/phv-beta.php';

const RECH_TYPES = [
    'ressource' => 'Ressource',
    'fiche' => 'Fiche pathologie',
    'protocole' => 'Protocole',
    'recette' => 'Recette',
    'modele' => 'Ensemble de conseils',
    'produit' => 'Produit',
];

const RECH_MOTS_VIDES = ['de', 'des', 'du', 'la', 'le', 'les', 'un', 'une', 'et', 'ou', 'en', 'au', 'aux', 'a', 'pour', 'par', 'sur',
    'avec', 'sans', 'dans', 'd', 'l', 'mon', 'ma', 'mes', 'son', 'sa', 'ses', 'qui', 'que'];

/** Groupes de mots équivalents (écrits sans accents ; un début de mot suffit). */
function rechSynonymes(): array
{
    return [
        ['sommeil', 'insomnie', 'endormissement', 'dormir', 'reveil', 'nuit'],
        ['stress', 'anxiete', 'angoisse', 'nervosite', 'nerveux', 'tension', 'emotion'],
        ['fatigue', 'energie', 'asthenie', 'epuisement', 'tonus', 'vitalite'],
        ['digestion', 'digestif', 'ballonnement', 'transit', 'estomac', 'intestin', 'colon'],
        ['constipation', 'transit'],
        ['diarrhee', 'transit'],
        ['reflux', 'brulure', 'acidite', 'gastrique'],
        ['foie', 'hepatique', 'hepato', 'biliaire', 'detox', 'drainage', 'depuratif'],
        ['peau', 'cutane', 'eczema', 'acne', 'psoriasis', 'dermato'],
        ['regle', 'menstruation', 'cycle', 'premenstruel', 'dysmenorrhee', 'hormonal'],
        ['menopause', 'bouffee', 'hormonal'],
        ['immunite', 'immunitaire', 'defense', 'rhume', 'hiver', 'infection'],
        ['articulation', 'articulaire', 'arthrose', 'rhumatisme', 'douleur', 'inflammation'],
        ['circulation', 'veineux', 'varice', 'jambe', 'hemorroide'],
        ['poids', 'surpoids', 'minceur', 'obesite', 'satiete'],
        ['glycemie', 'diabete', 'sucre', 'insuline'],
        ['cholesterol', 'lipide', 'triglyceride'],
        ['tension', 'hypertension', 'cardio', 'coeur'],
        ['memoire', 'concentration', 'cognitif', 'cerveau'],
        ['migraine', 'cephalee', 'tete'],
        ['urinaire', 'cystite', 'vessie', 'rein'],
        ['respiratoire', 'toux', 'bronche', 'sinus', 'orl'],
        ['allergie', 'allergique', 'histamine', 'rhinite'],
        ['bain', 'douche', 'hydrotherapie', 'hydrologie', 'eau'],
        ['sport', 'activite', 'marche', 'exercice', 'mouvement'],
        ['he', 'huile essentielle', 'aromatherapie', 'aromatologie'],
        ['vitamine', 'micronutrition', 'complement', 'mineraux', 'mineral', 'oligo'],
        ['champignon', 'mycotherapie'],
        ['plante', 'phytotherapie', 'phytologie', 'tisane', 'infusion'],
        ['respiration', 'coherence', 'relaxation', 'meditation', 'sophrologie'],
    ];
}

function rechNorm(string $t): string
{
    $t = str_replace(['œ', 'Œ', 'æ', 'Æ', '’'], ['oe', 'oe', 'ae', 'ae', "'"], $t);
    return trim(preg_replace('/[^a-z0-9]+/', ' ', mmSansAccents($t)));
}

function rechRacine(string $m): string
{
    $n = strlen($m);
    if ($n > 5 && str_ends_with($m, 'aux')) {
        return substr($m, 0, -3) . 'al';
    }
    if ($n > 3 && (str_ends_with($m, 's') || str_ends_with($m, 'x'))) {
        $m = substr($m, 0, -1);
    }
    return $m;
}

/** Mots d'un texte, ramenés à leur racine, sans doublons. */
function rechMots(string $t, bool $sansVides = true): array
{
    $mots = [];
    foreach (explode(' ', rechNorm($t)) as $m) {
        if ($m === '' || ($sansVides && in_array($m, RECH_MOTS_VIDES, true))) {
            continue;
        }
        $mots[rechRacine($m)] = true;
    }
    return array_keys($mots);
}

/** Mots équivalents d'un mot de la question (hors le mot lui-même). */
function rechEquivalents(string $mot): array
{
    static $index = null;
    if ($index === null) {
        $index = [];
        foreach (rechSynonymes() as $groupe) {
            $racines = array_map(fn($g) => implode(' ', rechMots($g, false)), $groupe);
            foreach ($racines as $r) {
                $index[$r] = array_merge($index[$r] ?? [], $racines);
            }
        }
    }
    $res = [];
    foreach ($index as $r => $groupe) {
        if ($r === $mot || (strlen($mot) >= 4 && str_starts_with($r, $mot))) {
            $res = array_merge($res, $groupe);
        }
    }
    return array_values(array_diff(array_unique($res), [$mot]));
}

/** Qualité de la correspondance entre un mot cherché et un mot du texte (0 à 1). */
function rechCorrespond(string $q, string $m): float
{
    if ($q === $m) {
        return 1.0;
    }
    $lq = strlen($q);
    if ($lq >= 2 && str_starts_with($m, $q)) {
        return $lq >= 4 ? 0.85 : 0.6;
    }
    if ($lq >= 5 && $q[0] === $m[0] && abs(strlen($m) - $lq) <= 2) {
        $d = levenshtein($q, $m);
        if ($d <= ($lq >= 8 ? 2 : 1)) {
            return 0.6;
        }
    }
    return 0.0;
}

/** Meilleure correspondance d'un mot cherché dans un champ. */
function rechDansChamp(string $q, array $mots): float
{
    $mieux = 0.0;
    foreach ($mots as $m) {
        $s = rechCorrespond($q, $m);
        if ($s > $mieux) {
            $mieux = $s;
            if ($s >= 1.0) {
                break;
            }
        }
    }
    return $mieux;
}

/**
 * Éléments cherchables du praticien. Chaque élément :
 * type, cle, nom, info, champs (liste de [mots, poids]), plus ses données propres.
 */
function rechIndex(PDO $db, ?int $userId): array
{
    static $cache = [];
    if (isset($cache[(int)$userId])) {
        return $cache[(int)$userId];
    }
    $items = [];
    $ajout = function (string $type, string $cle, string $nom, string $info, array $champs, array $extra = []) use (&$items) {
        $c = [];
        foreach ($champs as [$texte, $poids]) {
            $mots = rechMots((string)$texte);
            if ($mots) {
                $c[] = [$mots, $poids];
            }
        }
        $items[] = ['type' => $type, 'cle' => $cle, 'nom' => $nom, 'info' => $info, 'norm' => rechNorm($nom), 'champs' => $c] + $extra;
    };

    foreach (mmListe() as $cle => $r) {
        $section = MM_SECTIONS[$r['section']] ?? $r['section'];
        $ajout('ressource', $cle, $r['nom'], trim($section . ' · ' . $r['categorie'], ' ·'), [
            [$r['nom'], 3], [$r['categorie'] . ' ' . $section, 1.5], [($r['indication'] ?? '') . ' ' . ($r['proprietes'] ?? ''), 1.2],
            [($r['description'] ?? '') . ' ' . ($r['synergies'] ?? '') . ' ' . ($r['sources_alimentaires'] ?? ''), 0.8],
        ]);
    }

    require_once __DIR__ . '/fiches-lexique.php';
    $lexique = fichesLexique();
    foreach (fbListe('pathologie', $userId) as $cle => $f) {
        $ajout('fiche', $cle, $f['nom'], (string)($f['systeme'] ?? ''), [
            [$f['nom'], 3], [implode(' ', $lexique[$f['nom']] ?? []), 2.5], [(string)($f['systeme'] ?? ''), 1.5],
            [($f['description'] ?? '') . ' ' . ($f['causes'] ?? '') . ' ' . ($f['signes_cliniques'] ?? ''), 1],
        ]);
    }

    foreach ($userId ? phvBiblio($db, $userId) : [] as $type => $liste) {
        foreach ($liste as $id => $b) {
            $ajout($type, (string)$id, $b['nom'], $b['info'], [[$b['nom'], 3], [$b['mots_cles'], 1.5], [$b['voir'], 1]], ['biblio' => $b]);
        }
    }

    try {
        $st = $db->prepare("SELECT id, nom, laboratoire, categorie, fiches FROM produits WHERE user_id = ? AND actif = 1");
        $st->execute([$userId]);
        foreach ($st->fetchAll() as $p) {
            $fiches = implode(' ', json_decode((string)$p['fiches'], true) ?: []);
            $cat = ['complement' => 'Complément', 'phyto' => 'Phytothérapie', 'aroma' => 'Aromathérapie', 'autre' => 'Autre'][$p['categorie']] ?? '';
            $ajout('produit', (string)$p['id'], $p['nom'], trim(($p['laboratoire'] ?? '') . ' · ' . $cat, ' ·'), [
                [$p['nom'], 3], [($p['laboratoire'] ?? '') . ' ' . $cat, 1.5], [$fiches, 1.2],
            ]);
        }
    } catch (PDOException $e) {
    }
    return $cache[(int)$userId] = $items;
}

/**
 * Cherche dans les éléments. Une question vide liste tout (par nom) pour les types demandés.
 * @return array éléments triés, chacun avec 'score'
 */
function rechChercher(array $items, string $q, array $types = [], int $max = 30): array
{
    if ($types) {
        $items = array_values(array_filter($items, fn($i) => in_array($i['type'], $types, true)));
    }
    $mots = rechMots($q);
    if (!$mots) {
        if (trim($q) !== '' || !$types) {
            return [];
        }
        usort($items, fn($a, $b) => strcmp($a['norm'], $b['norm']));
        return array_slice($items, 0, $max);
    }
    $equiv = [];
    foreach ($mots as $m) {
        $equiv[$m] = rechEquivalents($m);
    }
    $phrase = rechNorm($q);
    $scores = [];
    $partiels = [];
    foreach ($items as $k => $it) {
        $total = 0.0;
        $trouves = 0;
        foreach ($mots as $m) {
            $mieux = 0.0;
            foreach ($it['champs'] as [$motsChamp, $poids]) {
                $s = rechDansChamp($m, $motsChamp) * $poids;
                foreach ($equiv[$m] as $e) {
                    if ($s >= $poids * 0.5) {
                        break;
                    }
                    $s = max($s, (str_contains($e, ' ') ? (str_contains(' ' . implode(' ', $motsChamp) . ' ', ' ' . $e . ' ') ? 1.0 : 0.0) : rechDansChamp($e, $motsChamp)) * $poids * 0.5);
                }
                $mieux = max($mieux, $s);
            }
            if ($mieux > 0) {
                $trouves++;
                $total += $mieux;
            }
        }
        if (!$trouves) {
            continue;
        }
        if (str_starts_with($it['norm'], $phrase)) {
            $total += 4;
        } elseif (str_contains($it['norm'], $phrase)) {
            $total += 2;
        }
        if ($trouves === count($mots)) {
            $scores[$k] = $total;
        } elseif ($trouves * 2 >= count($mots)) {
            $partiels[$k] = $total * $trouves / count($mots);
        }
    }
    // tous les mots d'abord ; à défaut, les éléments qui en contiennent au moins la moitié
    if (!$scores) {
        $scores = $partiels;
    }
    arsort($scores);
    $res = [];
    foreach (array_slice($scores, 0, $max, true) as $k => $s) {
        $res[] = $items[$k] + ['score' => round($s, 2)];
    }
    return $res;
}

/** Ce que l'élément insère dans le PHV : section => texte. */
function rechInsertion(array $it, ?array $donnees = null): array
{
    switch ($it['type']) {
        case 'ressource':
            $r = $donnees ?? (mmListe()[$it['cle']] ?? null);
            if (!$r) {
                return [];
            }
            if (in_array($r['section'], mmSectionsConseil(), true)) {
                return ['autres' => mmLignePhv($r)];
            }
            $cible = ['activite_physique' => 'activite', 'stress' => 'stress', 'alimentation' => 'privilegier'][$r['section']] ?? 'autres';
            $conseil = trim((string)($r['conseil_du_moment'] ?? ''));
            if ($conseil === '') {
                $lignes = array_filter(array_map('trim', preg_split('/\R|\s+\/\s+/u', (string)($r['posologie'] ?? ''))));
                $conseil = implode("\n", array_slice($lignes, 0, 3));
            }
            return [$cible => mmNomCourt($r['nom']) . ($conseil !== '' ? " :\n" . $conseil : '')];
        case 'fiche':
            $f = $donnees ?? null;
            $res = [];
            foreach (phvBetaFicheMap() as $champ => $sec) {
                if ($f && trim((string)($f[$champ] ?? '')) !== '') {
                    $res[$sec] = trim(($res[$sec] ?? '') . "\n" . trim((string)$f[$champ]));
                }
            }
            return $res;
        case 'protocole':
        case 'recette':
        case 'modele':
            return $it['biblio']['sec'] ?? [];
    }
    return [];
}

/**
 * Bibliothèque du praticien pour le PHV : modèles, protocoles, recettes,
 * indexés par id. Chaque entrée : nom, info, voir (texte à lire), sec
 * (section du PHV => texte à insérer), mots_cles.
 */
function phvBiblio(PDO $db, int $userId): array
{
    static $cache = [];
    if (isset($cache[$userId])) {
        return $cache[$userId];
    }
    $biblio = ['modele' => [], 'protocole' => [], 'recette' => []];
    $titreLigne = static fn(string $titre, ?string $texte) => trim((string)$texte) !== '' ? $titre . " :\n" . trim((string)$texte) : '';
    try {
        $st = $db->prepare("SELECT * FROM phv_templates WHERE user_id = ? AND (actif = 1 OR actif IS NULL) ORDER BY nom");
        $st->execute([$userId]);
        foreach ($st->fetchAll() as $t) {
            $biblio['modele'][$t['id']] = ['nom' => $t['nom'], 'info' => (string)($t['motif_categorie'] ?? ''), 'voir' => (string)$t['description'],
                'mots_cles' => (string)($t['motif_categorie'] ?? ''), 'sec' => array_filter([
                'rappels' => (string)$t['alimentation'],
                'limiter' => (string)$t['alimentation_eviter'],
                'privilegier' => (string)$t['alimentation_privilegier'],
                'activite' => (string)$t['activite_physique'],
                'stress' => (string)$t['gestion_stress'],
                'routine_soir' => (string)$t['routine_soir'],
                'autres' => implode("\n", array_filter([
                    $titreLigne('Menu type', $t['menu_type']),
                    $titreLigne('Routine du matin', $t['routine_matin']),
                    $titreLigne('Compléments', implode("\n", array_map(
                        static fn($c) => trim(($c['nom'] ?? '') . (!empty($c['posologie']) ? ' : ' . $c['posologie'] : '') . (!empty($c['duree']) ? ' (' . $c['duree'] . ')' : '')),
                        array_filter((array)(json_decode((string)$t['complements'], true) ?: []), 'is_array')
                    ))),
                    $titreLigne('Soins naturels', $t['soins_naturels']),
                    trim((string)$t['recommandations_complementaires']),
                ])),
            ], fn($v) => trim($v) !== '')];
        }
    } catch (PDOException $e) {
    }
    try {
        $st = $db->prepare("SELECT * FROM protocoles WHERE (user_id = ? OR user_id IS NULL) AND actif = 1 ORDER BY nom");
        $st->execute([$userId]);
        foreach ($st->fetchAll() as $pr) {
            $phases = json_decode((string)$pr['phases'], true) ?: [];
            $lignesPhases = [];
            foreach ($phases as $ph) {
                $lignesPhases[] = trim(($ph['nom'] ?? 'Phase') . (!empty($ph['duree']) ? ' (' . (int)$ph['duree'] . ' jours)' : '') . ' : ' . ($ph['description'] ?? ''));
            }
            $comp = [];
            foreach (json_decode((string)$pr['complements'], true) ?: [] as $c) {
                $comp[] = '- ' . ($c['nom'] ?? '') . (!empty($c['posologie']) ? ' — ' . $c['posologie'] : '') . (!empty($c['duree']) ? ' (' . $c['duree'] . ')' : '');
            }
            $biblio['protocole'][$pr['id']] = [
                'nom' => $pr['nom'] . ($pr['duree_jours'] ? ' — ' . (int)$pr['duree_jours'] . ' j' : ''),
                'info' => ucfirst(str_replace(['detox', 'remineralisation', 'immunite'], ['détox', 'reminéralisation', 'immunité'], (string)($pr['type_protocole'] ?? ''))),
                'mots_cles' => ($pr['type_protocole'] ?? '') . ' ' . ($pr['description'] ?? '') . ' ' . ($pr['objectifs'] ?? ''),
                'voir' => implode("\n\n", array_filter([
                    trim((string)$pr['objectifs']) !== '' ? 'Objectifs : ' . trim((string)$pr['objectifs']) : '',
                    $lignesPhases ? "Phases :\n" . implode("\n", $lignesPhases) : '',
                    trim((string)$pr['alimentation']) !== '' ? 'Alimentation : ' . trim((string)$pr['alimentation']) : '',
                    $comp ? "Compléments (à choisir dans vos produits) :\n" . implode("\n", $comp) : '',
                    trim((string)$pr['contre_indications']) !== '' ? 'Précautions : ' . trim((string)$pr['contre_indications']) : '',
                ])),
                'sec' => array_filter([
                    'autres' => $lignesPhases ? 'Programme « ' . $pr['nom'] . " » :\n" . implode("\n", $lignesPhases) : '',
                    'rappels' => (string)$pr['alimentation'],
                ], fn($v) => trim($v) !== ''),
            ];
        }
    } catch (PDOException $e) {
    }
    try {
        $st = $db->prepare("SELECT id, nom, categorie, ingredients FROM recettes WHERE user_id = ? OR user_id IS NULL ORDER BY nom");
        $st->execute([$userId]);
        $repas = ['petit_dejeuner' => 'menu_petitdej', 'collation' => 'menu_collation', 'boisson' => 'menu_collation', 'dessert' => 'menu_collation'];
        $libRepas = ['petit_dejeuner' => 'Petit-déjeuner', 'entree' => 'Entrée', 'plat' => 'Plat', 'dessert' => 'Dessert', 'boisson' => 'Boisson', 'collation' => 'Collation'];
        foreach ($st->fetchAll() as $r) {
            $ingr = preg_replace('/\s+/', ' ', trim((string)$r['ingredients']));
            $biblio['recette'][$r['id']] = ['nom' => $r['nom'], 'info' => $libRepas[$r['categorie']] ?? '', 'mots_cles' => ($libRepas[$r['categorie']] ?? '') . ' ' . $ingr,
                'voir' => $ingr !== '' ? 'Ingrédients : ' . $ingr : '',
                'sec' => [$repas[$r['categorie']] ?? 'menu_dejeuner' => 'Idée recette : ' . $r['nom'] . ($ingr !== '' ? ' (' . mb_strimwidth($ingr, 0, 140, '…') . ')' : '')]];
        }
    } catch (PDOException $e) {
    }
    return $cache[$userId] = $biblio;
}
