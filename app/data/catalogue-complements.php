<?php
/**
 * Catalogue officiel des compléments alimentaires déclarés en France.
 *
 * Source : « Déclarations de compléments alimentaires » (DGAL / DGCCRF,
 * plateforme Compl'Alim), publiée sur data.gouv.fr sous Licence Ouverte v2.
 * Seuls les produits encore commercialisables sont gardés (les « Retiré du
 * marché » sont ignorés). Pas de prix, de photo ni de lien : le praticien les
 * ajoute quand il copie un produit dans SON catalogue (table produits).
 *
 * L'import se fait par l'administration, en plusieurs étapes courtes
 * (téléchargement par morceaux, puis lecture par morceaux) pour tenir dans
 * les limites d'un hébergement mutualisé.
 */

const CATALOGUE_SOURCE_URL = 'https://cellar-c2.services.clever-cloud.com/compl-alim-prod/media/declarations.csv';
const CATALOGUE_SOURCE_PAGE = 'https://www.data.gouv.fr/fr/datasets/declarations-de-complements-alimentaires/';
const CATALOGUE_MENTION = "Source : déclarations de compléments alimentaires (DGAL / DGCCRF), data.gouv.fr, Licence Ouverte v2.0. Informations déclarées par les fabricants, non vérifiées par l'administration.";

function syncCatalogueSchema(PDO $db): array
{
    $db->exec("CREATE TABLE IF NOT EXISTS catalogue_complements (
        id INT PRIMARY KEY,
        nom VARCHAR(255) NOT NULL,
        marque VARCHAR(255) NULL,
        gamme VARCHAR(255) NULL,
        forme VARCHAR(255) NULL,
        dose VARCHAR(500) NULL,
        mode_emploi TEXT NULL,
        mises_en_garde TEXT NULL,
        objectifs VARCHAR(1000) NULL,
        risques VARCHAR(1000) NULL,
        populations VARCHAR(500) NULL,
        composition MEDIUMTEXT NULL,
        recherche TEXT NOT NULL,
        date_decision DATE NULL,
        lot INT NOT NULL DEFAULT 0,
        INDEX idx_lot (lot),
        INDEX idx_nom (nom(40))
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // Index plein texte : recherche rapide sur 140 000 produits
    try {
        $idx = $db->query("SHOW INDEX FROM catalogue_complements WHERE Key_name = 'ft_recherche'")->fetch();
        if (!$idx) {
            $db->exec("ALTER TABLE catalogue_complements ADD FULLTEXT INDEX ft_recherche (recherche)");
        }
    } catch (PDOException $e) {
        // Sans index plein texte, la recherche passe par LIKE (plus lente)
    }

    // Lien entre un produit du praticien et sa fiche officielle
    $log = ['Table du catalogue officiel vérifiée (catalogue_complements).'];
    try {
        $col = $db->query("SHOW COLUMNS FROM produits LIKE 'catalogue_id'")->fetch();
        if (!$col) {
            $db->exec("ALTER TABLE produits ADD COLUMN catalogue_id INT NULL AFTER fiches");
            $log[] = 'Colonne produits.catalogue_id ajoutée.';
        }
    } catch (PDOException $e) {
        $log[] = 'produits.catalogue_id : ' . $e->getMessage();
    }
    return $log;
}

/* ------------------------------------------------------------------ */
/*  Outils texte                                                      */
/* ------------------------------------------------------------------ */

/** Minuscules sans accents. */
function catNorm(string $t): string
{
    $t = mb_strtolower($t);
    if (class_exists('Normalizer')) {
        $t = preg_replace('/\p{Mn}+/u', '', Normalizer::normalize($t, Normalizer::FORM_D));
    } else {
        $t = strtr($t, ['à' => 'a', 'â' => 'a', 'ä' => 'a', 'ç' => 'c', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'î' => 'i', 'ï' => 'i', 'ô' => 'o', 'ö' => 'o', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ÿ' => 'y']);
    }
    return strtr($t, ['œ' => 'oe', 'æ' => 'ae', '’' => "'"]);
}

/** Liste JSON du fichier (["a","b"]) → tableau de textes. */
function catListe(?string $json): array
{
    $v = json_decode((string)$json, true);
    if (!is_array($v)) {
        return [];
    }
    return array_values(array_filter(array_map(fn($x) => is_string($x) ? trim($x) : '', $v), 'strlen'));
}

/**
 * Noms français des plantes les plus courantes (la base donne le nom latin).
 * Clé : début du nom latin, sans accents, en minuscules.
 */
function catNomsCommuns(): array
{
    return [
        'hypericum' => 'millepertuis', 'rhodiola' => 'rhodiola', 'valeriana' => 'valériane', 'passiflora' => 'passiflore',
        'eschscholzia' => 'pavot de Californie', 'melissa' => 'mélisse', 'crataegus' => 'aubépine', 'ginkgo' => 'ginkgo',
        'curcuma' => 'curcuma', 'zingiber' => 'gingembre', 'harpagophytum' => 'harpagophytum', 'cynara' => 'artichaut',
        'silybum' => 'chardon-Marie', 'taraxacum' => 'pissenlit', 'desmodium' => 'desmodium', 'echinacea' => 'échinacée',
        'sambucus' => 'sureau', 'withania' => 'ashwagandha', 'panax' => 'ginseng', 'eleutherococcus' => 'éleuthérocoque',
        'griffonia' => 'griffonia', 'lavandula' => 'lavande', 'matricaria' => 'camomille', 'chamaemelum' => 'camomille romaine',
        'tilia' => 'tilleul', 'humulus' => 'houblon', 'vaccinium macrocarpon' => 'canneberge', 'vaccinium myrtillus' => 'myrtille',
        'serenoa' => 'palmier nain', 'urtica' => 'ortie', 'equisetum' => 'prêle', 'salix' => 'saule', 'filipendula' => 'reine-des-prés',
        'glycyrrhiza' => 'réglisse', 'foeniculum' => 'fenouil', 'mentha' => 'menthe', 'rosmarinus' => 'romarin', 'salvia rosmarinus' => 'romarin',
        'salvia officinalis' => 'sauge', 'thymus' => 'thym', 'camellia sinensis' => 'thé vert', 'paullinia' => 'guarana',
        'arthrospira' => 'spiruline', 'spirulina' => 'spiruline', 'chlorella' => 'chlorelle', 'vitex' => 'gattilier',
        'cimicifuga' => 'actée à grappes', 'actaea racemosa' => 'actée à grappes', 'trigonella' => 'fenugrec', 'allium sativum' => 'ail',
        'olea' => 'olivier', 'cinnamomum' => 'cannelle', 'piper nigrum' => 'poivre noir', 'boswellia' => 'boswellia',
        'ribes nigrum' => 'cassis', 'lepidium meyenii' => 'maca', 'bacopa' => 'bacopa', 'centella' => 'centella',
        'ganoderma' => 'reishi', 'hericium' => 'hericium', 'aloe' => 'aloe vera', 'plantago' => 'psyllium / plantain',
        'fucus' => 'fucus', 'ascophyllum' => 'algue (iode)', 'raphanus' => 'radis noir', 'peumus' => 'boldo',
        'berberis' => 'épine-vinette (berbérine)', 'glycine max' => 'soja', 'trifolium pratense' => 'trèfle rouge',
        'linum' => 'lin', 'cassia' => 'séné', 'senna' => 'séné', 'rhamnus' => 'bourdaine', 'frangula' => 'bourdaine',
        'avena' => 'avoine', 'hibiscus' => 'hibiscus', 'orthosiphon' => 'orthosiphon', 'solidago' => 'verge d\'or',
        'arctium' => 'bardane', 'viola tricolor' => 'pensée sauvage', 'cupressus' => 'cyprès', 'vitis vinifera' => 'vigne rouge',
        'hamamelis' => 'hamamélis', 'aesculus' => 'marronnier d\'Inde', 'ruscus' => 'fragon', 'melilotus' => 'mélilot',
        'ballota' => 'ballote', 'leonurus' => 'agripaume', 'scutellaria' => 'scutellaire', 'piper methysticum' => 'kava',
        'morinda' => 'noni', 'garcinia' => 'garcinia', 'momordica' => 'margose', 'gymnema' => 'gymnema', 'coffea' => 'café vert',
        'citrus aurantium' => 'oranger amer', 'tribulus' => 'tribulus', 'ilex paraguariensis' => 'maté', 'astragalus' => 'astragale',
        'cordyceps' => 'cordyceps', 'lentinula' => 'shiitake', 'grifola' => 'maitake', 'nigella' => 'nigelle',
        'borago' => 'bourrache', 'oenothera' => 'onagre', 'cucurbita' => 'courge', 'pygeum' => 'prunier d\'Afrique', 'prunus africana' => 'prunier d\'Afrique',
    ];
}

/** Noms français trouvés pour un nom latin. */
function catNomFrancais(string $latin): string
{
    $n = catNorm($latin);
    foreach (catNomsCommuns() as $cle => $fr) {
        if (strncmp($n, $cle, strlen($cle)) === 0) {
            return $fr;
        }
    }
    return '';
}

/**
 * Composition compacte : [[type, nom, détail], …]
 * type : p = plante, m = micro-organisme, n = nutriment, s = substance, a = autre actif.
 */
function catComposition(array $ligne): array
{
    $out = [];
    foreach (json_decode((string)($ligne['plantes'] ?? ''), true) ?: [] as $p) {
        if (!is_array($p) || empty($p['nom'])) {
            continue;
        }
        $d = array_filter([$p['partie'] ?? '', $p['preparation'] ?? '']);
        $q = catQuantite($p['quantité_par_djr'] ?? null, $p['unite'] ?? '');
        if ($q) {
            $d[] = $q . ' / jour';
        }
        $out[] = ['p', trim($p['nom']), implode(', ', $d)];
    }
    foreach (json_decode((string)($ligne['micro_organismes'] ?? ''), true) ?: [] as $m) {
        if (!is_array($m)) {
            continue;
        }
        $nom = trim(($m['genre'] ?? '') . ' ' . mb_strtolower($m['espece'] ?? ''));
        if ($nom === '') {
            continue;
        }
        $q = isset($m['quantité_par_djr']) && is_numeric($m['quantité_par_djr']) ? catUfc((float)$m['quantité_par_djr']) : '';
        $out[] = ['m', $nom, trim(($m['souche'] ?? '') . ($q ? ' — ' . $q : ''), ' —')];
    }
    foreach (catListe($ligne['nutriments'] ?? '') as $n) {
        $out[] = ['n', $n, ''];
    }
    foreach (json_decode((string)($ligne['substances'] ?? ''), true) ?: [] as $s) {
        if (is_array($s) && !empty($s['nom'])) {
            $out[] = ['s', trim($s['nom']), catQuantite($s['quantité_par_djr'] ?? null, $s['unite'] ?? '')];
        } elseif (is_string($s) && trim($s) !== '') {
            $out[] = ['s', trim($s), ''];
        }
    }
    foreach (catListe($ligne['autres_ingredients_actifs'] ?? '') as $a) {
        $out[] = ['a', $a, ''];
    }
    return $out;
}

function catQuantite($q, $unite): string
{
    if (!is_numeric($q) || (float)$q <= 0) {
        return '';
    }
    $q = (float)$q;
    $txt = $q == floor($q) ? number_format($q, 0, ',', ' ') : rtrim(rtrim(number_format($q, 3, ',', ' '), '0'), ',');
    return trim($txt . ' ' . $unite);
}

function catUfc(float $q): string
{
    if ($q >= 1e9) {
        return rtrim(rtrim(number_format($q / 1e9, 1, ',', ''), '0'), ',') . ' milliard(s) UFC / jour';
    }
    if ($q >= 1e6) {
        return rtrim(rtrim(number_format($q / 1e6, 1, ',', ''), '0'), ',') . ' million(s) UFC / jour';
    }
    return $q > 0 ? number_format($q, 0, ',', ' ') . ' UFC / jour' : '';
}

/** Ligne du fichier → valeurs à enregistrer (null si le produit est à ignorer). */
function catLigneVersProduit(array $l, int $lot): ?array
{
    $decision = catNorm($l['decision'] ?? '');
    if ($decision === '' || strpos($decision, 'retire') !== false || trim($l['date_retrait'] ?? '') !== '') {
        return null;
    }
    $id = (int)($l['id'] ?? 0);
    $nom = trim((string)($l['nom_commercial'] ?? ''));
    if ($id <= 0 || $nom === '') {
        return null;
    }
    $compo = catComposition($l);
    $objectifs = catListe($l['objectif_effet'] ?? '');
    $risques = catListe($l['facteurs_risques'] ?? '');
    $populations = catListe($l['populations_cibles'] ?? '');

    // Texte de recherche : nom d'abord (tri), puis marque, objectifs, ingrédients et noms français
    $mots = [$nom, $l['marque'] ?? '', $l['gamme'] ?? '', implode(' ', $objectifs)];
    foreach ($compo as [$t, $n]) {
        $mots[] = $n;
        if ($t === 'p' && ($fr = catNomFrancais($n))) {
            $mots[] = $fr;
        }
    }
    $date = substr((string)($l['date_decision'] ?? ''), 0, 10);

    return [
        $id,
        mb_substr($nom, 0, 255),
        mb_substr(trim((string)($l['marque'] ?? '')), 0, 255) ?: null,
        mb_substr(trim((string)($l['gamme'] ?? '')), 0, 255) ?: null,
        mb_substr(trim((string)($l['forme_galenique'] ?? '')), 0, 255) ?: null,
        mb_substr(trim((string)($l['dose_journaliere'] ?? '')), 0, 500) ?: null,
        mb_substr(trim((string)($l['mode_emploi'] ?? '')), 0, 3000) ?: null,
        mb_substr(trim((string)($l['mises_en_garde'] ?? '')), 0, 3000) ?: null,
        mb_substr(implode(' · ', $objectifs), 0, 1000) ?: null,
        mb_substr(implode(' · ', $risques), 0, 1000) ?: null,
        mb_substr(implode(' · ', $populations), 0, 500) ?: null,
        $compo ? json_encode($compo, JSON_UNESCAPED_UNICODE) : null,
        mb_substr(catNorm(implode(' | ', array_filter($mots))), 0, 6000),
        preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? $date : null,
        $lot,
    ];
}

/** Enregistre un paquet de produits (insertion ou mise à jour). */
function catEnregistrer(PDO $db, array $lignes): void
{
    if (!$lignes) {
        return;
    }
    $cols = ['id', 'nom', 'marque', 'gamme', 'forme', 'dose', 'mode_emploi', 'mises_en_garde', 'objectifs', 'risques',
        'populations', 'composition', 'recherche', 'date_decision', 'lot'];
    $place = '(' . implode(',', array_fill(0, count($cols), '?')) . ')';
    $maj = implode(',', array_map(fn($c) => "$c = VALUES($c)", array_slice($cols, 1)));
    $sql = 'INSERT INTO catalogue_complements (' . implode(',', $cols) . ') VALUES '
        . implode(',', array_fill(0, count($lignes), $place)) . " ON DUPLICATE KEY UPDATE $maj";
    $db->prepare($sql)->execute(array_merge(...$lignes));
}

/* ------------------------------------------------------------------ */
/*  Import par étapes (administration)                                */
/* ------------------------------------------------------------------ */

/** Dossier de travail, hors d'atteinte du web. */
function catDossier(): string
{
    $dir = dirname(__DIR__) . '/storage/catalogue';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    $ht = dirname($dir) . '/.htaccess';
    if (!is_file($ht)) {
        @file_put_contents($ht, "Require all denied\n");
    }
    return $dir;
}

function catEtat(): array
{
    $f = catDossier() . '/etat.json';
    $e = is_file($f) ? json_decode((string)file_get_contents($f), true) : null;
    return is_array($e) ? $e : ['etape' => 'aucune'];
}

function catEtatEcrire(array $e): void
{
    $f = catDossier() . '/etat.json';
    file_put_contents($f . '.tmp', json_encode($e, JSON_UNESCAPED_UNICODE));
    rename($f . '.tmp', $f);
}

/** Démarre une mise à jour : interroge la taille du fichier officiel. */
function catImportDemarrer(): array
{
    $ch = curl_init(CATALOGUE_SOURCE_URL);
    curl_setopt_array($ch, [CURLOPT_NOBODY => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT => 30, CURLOPT_USERAGENT => 'NaturoVisio-catalogue']);
    curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $taille = (int)curl_getinfo($ch, CURLINFO_CONTENT_LENGTH_DOWNLOAD);
    $err = curl_error($ch);
    curl_close($ch);
    if ($code !== 200 || $taille <= 0) {
        throw new RuntimeException('Fichier officiel inaccessible (' . ($err ?: 'HTTP ' . $code) . ').');
    }
    @unlink(catDossier() . '/declarations.csv');
    $etat = ['etape' => 'telechargement', 'taille' => $taille, 'recu' => 0, 'offset' => 0, 'lot' => time(),
        'lues' => 0, 'gardees' => 0, 'debut' => date('Y-m-d H:i:s'), 'fin' => null, 'erreur' => null];
    catEtatEcrire($etat);
    return $etat;
}

/** Télécharge le morceau suivant (8 Mo). */
function catImportTelecharger(array $etat): array
{
    $morceau = 8 * 1024 * 1024;
    $fin = min($etat['taille'], $etat['recu'] + $morceau) - 1;
    $fichier = catDossier() . '/declarations.csv';
    $fh = fopen($fichier, 'ab');
    $ch = curl_init(CATALOGUE_SOURCE_URL);
    curl_setopt_array($ch, [CURLOPT_FILE => $fh, CURLOPT_RANGE => $etat['recu'] . '-' . $fin, CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT => 90, CURLOPT_USERAGENT => 'NaturoVisio-catalogue']);
    $ok = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    fclose($fh);
    clearstatcache(true, $fichier);
    if (!$ok || $code !== 206) {
        // Revenir à la dernière position sûre
        $h = fopen($fichier, 'r+b');
        ftruncate($h, $etat['recu']);
        fclose($h);
        throw new RuntimeException('Téléchargement interrompu (HTTP ' . $code . '). Relancez : il reprendra où il s\'était arrêté.');
    }
    $etat['recu'] = filesize($fichier);
    if ($etat['recu'] >= $etat['taille']) {
        $etat['etape'] = 'lecture';
    }
    catEtatEcrire($etat);
    return $etat;
}

/** Lit et enregistre les lignes suivantes pendant quelques secondes. */
function catImportLire(PDO $db, array $etat, float $duree = 8.0): array
{
    $t0 = microtime(true);
    $fh = fopen(catDossier() . '/declarations.csv', 'rb');
    $entetes = fgetcsv($fh, 0, ';', '"', '');
    if (!$entetes) {
        throw new RuntimeException('Fichier illisible.');
    }
    $entetes[0] = preg_replace('/^\xEF\xBB\xBF/', '', $entetes[0]);
    if ($etat['offset'] > 0) {
        fseek($fh, $etat['offset']);
    }
    $paquet = [];
    $fini = false;
    while (microtime(true) - $t0 < $duree) {
        $row = fgetcsv($fh, 0, ';', '"', '');
        if ($row === false) {
            $fini = true;
            break;
        }
        if (count($row) !== count($entetes)) {
            continue; // ligne vide ou abîmée
        }
        $etat['lues']++;
        $p = catLigneVersProduit(array_combine($entetes, $row), (int)$etat['lot']);
        if ($p) {
            $paquet[] = $p;
            if (count($paquet) >= 200) {
                catEnregistrer($db, $paquet);
                $etat['gardees'] += count($paquet);
                $paquet = [];
            }
        }
    }
    catEnregistrer($db, $paquet);
    $etat['gardees'] += count($paquet);
    $etat['offset'] = ftell($fh);
    fclose($fh);

    if ($fini) {
        // Produits absents du nouveau fichier (retirés depuis) : supprimés
        $db->prepare("DELETE FROM catalogue_complements WHERE lot <> ?")->execute([(int)$etat['lot']]);
        @unlink(catDossier() . '/declarations.csv');
        $etat['etape'] = 'fini';
        $etat['fin'] = date('Y-m-d H:i:s');
    }
    catEtatEcrire($etat);
    return $etat;
}

/** Une étape de l'import, quelle qu'elle soit. */
function catImportEtape(PDO $db): array
{
    @set_time_limit(120);
    $etat = catEtat();
    $etat['erreur'] = null;
    if ($etat['etape'] === 'telechargement') {
        return catImportTelecharger($etat);
    }
    if ($etat['etape'] === 'lecture') {
        return catImportLire($db, $etat);
    }
    return $etat;
}

function catNombre(PDO $db): int
{
    try {
        return (int)$db->query("SELECT COUNT(*) FROM catalogue_complements")->fetchColumn();
    } catch (PDOException $e) {
        return -1; // table pas encore créée
    }
}

/* ------------------------------------------------------------------ */
/*  Recherche et fiche                                                */
/* ------------------------------------------------------------------ */

/** Recherche : chaque mot doit apparaître (nom, marque, objectif, plante…). */
function catChercher(PDO $db, string $q, int $limite = 30): array
{
    $mots = array_values(array_unique(array_filter(preg_split('/[^a-z0-9]+/', catNorm(trim($q))), fn($m) => strlen($m) >= 2)));
    if (!$mots) {
        return [];
    }
    $mots = array_slice($mots, 0, 6);
    $debut = addcslashes($mots[0], '%_\\') . '%';

    // 1. Index plein texte (mots de 3 lettres et plus, en début de mot)
    $longs = array_filter($mots, fn($m) => strlen($m) >= 3);
    if ($longs) {
        $where = ['MATCH(recherche) AGAINST (? IN BOOLEAN MODE)'];
        $params = [implode(' ', array_map(fn($m) => '+' . $m . '*', $longs))];
        foreach (array_diff($mots, $longs) as $m) {
            $where[] = 'recherche LIKE ?';
            $params[] = '%' . $m . '%';
        }
        $params[] = $debut;
        try {
            $st = $db->prepare('SELECT * FROM catalogue_complements WHERE ' . implode(' AND ', $where)
                . ' ORDER BY (recherche LIKE ?) DESC, date_decision DESC LIMIT ' . (int)$limite);
            $st->execute($params);
            $res = $st->fetchAll();
            if ($res) {
                return $res;
            }
        } catch (PDOException $e) {
            // pas d'index plein texte : on passe à LIKE
        }
    }

    // 2. Recherche simple, à l'intérieur des mots (plus lente)
    $where = [];
    $params = [];
    foreach ($mots as $m) {
        $where[] = 'recherche LIKE ?';
        $params[] = '%' . $m . '%';
    }
    $params[] = $debut;
    $st = $db->prepare('SELECT * FROM catalogue_complements WHERE ' . implode(' AND ', $where)
        . ' ORDER BY (recherche LIKE ?) DESC, date_decision DESC LIMIT ' . (int)$limite);
    $st->execute($params);
    return $st->fetchAll();
}

function catParId(PDO $db, int $id): ?array
{
    $st = $db->prepare("SELECT * FROM catalogue_complements WHERE id = ?");
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

/** Dose journalière lisible : « 3 » devient « 3 gélules par jour ». */
function catDose(array $r): string
{
    $d = trim((string)$r['dose']);
    if (!preg_match('/^\d+([.,]\d+)?$/', $d)) {
        return $d;
    }
    $forme = mb_strtolower(trim((string)$r['forme']));
    if ($forme !== '' && mb_strlen($forme) <= 20 && strpos($forme, ':') === false) {
        $pluriel = ((float)str_replace(',', '.', $d) > 1 && !preg_match('/[sx]$/u', $forme)) ? 's' : '';
        return $d . ' ' . $forme . $pluriel . ' par jour';
    }
    return $d . ' par jour';
}

/** Fiche prête pour l'affichage (JSON vers le navigateur). */
function catFiche(array $r): array
{
    $compo = json_decode((string)$r['composition'], true) ?: [];
    $types = ['p' => 'Plante', 'm' => 'Micro-organisme', 'n' => 'Nutriment', 's' => 'Substance', 'a' => 'Autre actif'];
    return [
        'id' => (int)$r['id'],
        'nom' => $r['nom'],
        'marque' => (string)$r['marque'],
        'gamme' => (string)$r['gamme'],
        'forme' => (string)$r['forme'],
        'dose' => catDose($r),
        'mode_emploi' => (string)$r['mode_emploi'],
        'mises_en_garde' => (string)$r['mises_en_garde'],
        'objectifs' => $r['objectifs'] ? explode(' · ', $r['objectifs']) : [],
        'risques' => $r['risques'] ? explode(' · ', $r['risques']) : [],
        'populations' => $r['populations'] ? explode(' · ', $r['populations']) : [],
        'composition' => array_map(fn($c) => [
            'type' => $types[$c[0]] ?? '',
            'nom' => $c[1] . ($c[0] === 'p' && ($fr = catNomFrancais($c[1])) ? ' (' . $fr . ')' : ''),
            'detail' => $c[2],
        ], $compo),
        'date' => $r['date_decision'] ? date('d/m/Y', strtotime($r['date_decision'])) : '',
    ];
}

/* ------------------------------------------------------------------ */
/*  Vigilances pour une cliente                                       */
/* ------------------------------------------------------------------ */

/**
 * Alertes d'un produit pour une cliente.
 * $client : grossesse, allaitement, age (int|null), texte (traitements, antécédents,
 * notes de séance… déjà sans accents, en minuscules), traitements (texte brut).
 * Retourne [[niveau 'stop'|'vigilance', texte], …].
 */
function catAlertes(array $r, array $client): array
{
    $out = [];
    $risques = catNorm((string)$r['risques'] . ' ' . (string)$r['mises_en_garde']);

    if (!empty($client['grossesse']) && preg_match('/enceinte|grossesse/u', $risques)) {
        $out[] = ['stop', 'Déconseillé pendant la grossesse (déclaration du fabricant).'];
    }
    if (!empty($client['allaitement']) && preg_match('/allait/u', $risques)) {
        $out[] = ['stop', "Déconseillé pendant l'allaitement (déclaration du fabricant)."];
    }
    $age = $client['age'] ?? null;
    if ($age !== null && $age < 18 && preg_match('/enfant|adolescent|moins de 1[0-8] ans/u', $risques)) {
        $out[] = ['stop', 'Déconseillé aux enfants ou adolescents (déclaration du fabricant).'];
    }
    if (trim((string)($client['traitements'] ?? '')) !== '' && preg_match('/traitement|medicament/u', $risques)) {
        $out[] = ['vigilance', 'Le client a un traitement en cours : le fabricant demande un avis médical.'];
    }

    // Populations à risque déclarées par le fabricant × situation de la cliente
    $texteClient = (string)($client['texte'] ?? '');
    if ($texteClient !== '') {
        foreach (catRisquesClient() as [$motifRisque, $motifClient, $texte]) {
            if (preg_match('/' . $motifRisque . '/u', $risques) && preg_match('/' . $motifClient . '/u', $texteClient)) {
                $out[] = ['stop', $texte];
            }
        }
    }

    // Interactions connues : ingrédient du produit × médicament de la cliente
    if ($texteClient !== '') {
        require_once __DIR__ . '/interactions.php';
        $ingredients = [];
        foreach (json_decode((string)$r['composition'], true) ?: [] as $c) {
            $ingredients[] = $c[1];
            if ($c[0] === 'p') {
                $ingredients[] = catNomFrancais($c[1]);
            }
        }
        $texteProduit = catNorm($r['nom'] . ' ' . implode(' ', $ingredients));
        $vues = [];
        foreach (interactionsBase() as $i) {
            if (isset($vues[$i[0]])) {
                continue;
            }
            if (preg_match('/' . $i[2] . '/u', $texteProduit) && preg_match('/' . $i[4] . '/u', $texteClient)) {
                $vues[$i[0]] = true;
                $out[] = ['stop', $i[1] . ' × ' . $i[3] . ' : ' . $i[5] . ' ' . $i[6]];
            }
        }
    }
    return $out;
}

/**
 * Populations à risque du fichier officiel, reconnues dans la fiche ou les notes de la cliente.
 * [motif dans les risques du produit, motif chez la cliente, alerte]
 */
function catRisquesClient(): array
{
    return [
        ['anticoagul', 'anticoagul|antiagreg|kardegic|aspirine|previscan|fluindione|coumadine|warfarin|sintrom|acenocoumarol|xarelto|rivaroxaban|eliquis|apixaban|pradaxa|dabigatran|plavix|clopidogrel|heparine|lovenox',
            'Déconseillé sous anticoagulant ou antiagrégant (déclaration du fabricant).'],
        ['antidiabet', 'diabet|metformine|glucophage|stagid|insuline|januvia|trulicity|ozempic|victoza|gliclazide|diamicron|glimepiride|amarel',
            'Déconseillé sous traitement antidiabétique (déclaration du fabricant).'],
        ['antidepress', 'antidepress|sertraline|zoloft|fluoxetine|prozac|paroxetine|deroxat|escitalopram|seroplex|citalopram|venlafaxine|effexor|duloxetine|cymbalta|mirtazapine|norset|amitriptyline|laroxyl',
            'Déconseillé sous antidépresseur (déclaration du fabricant).'],
        ['thyroide', 'levothyrox|thyrox|euthyral|l-thyroxine|thyroid|hypothyro|hyperthyro|hashimoto|basedow',
            'Déconseillé en cas de traitement ou de trouble de la thyroïde (déclaration du fabricant).'],
        ['antihypertens', 'hypertension|antihypertens|tension arterielle|amlodipine|ramipril|perindopril|bisoprolol|losartan|valsartan|irbesartan|candesartan|hydrochlorothiazide|indapamide',
            'Déconseillé sous traitement antihypertenseur (déclaration du fabricant).'],
        ['cancer du sein', 'cancer[^.\n]{0,25}sein|sein[^.\n]{0,25}cancer|tamoxif|letrozol|anastrozol|hormonotherapie',
            'Déconseillé en cas d\'antécédent de cancer du sein (déclaration du fabricant).'],
        ['insuffisance renale', 'insuffisance renale|dialys|reins? malade',
            'Déconseillé en cas d\'insuffisance rénale (déclaration du fabricant).'],
        ['problemes de foie', 'hepat|cirrhos|insuffisance hepatique|maladie du foie',
            'Déconseillé en cas de problème de foie (déclaration du fabricant).'],
        ['problemes cardiaques', 'cardiaque|arythmi|insuffisance cardiaque|infarctus|coronar',
            'Déconseillé en cas de problème cardiaque (déclaration du fabricant).'],
        ['ulcere', 'ulcere',
            'Déconseillé en cas d\'ulcère (déclaration du fabricant).'],
        ['salicyl', 'allergi[^.\n]{0,30}(aspirine|salicyl)|(aspirine|salicyl)[^.\n]{0,30}allergi',
            'Contient des dérivés salicylés : le client y est allergique.'],
    ];
}

/** Données de vigilance d'une cliente à partir de la consultation. */
function catClientDeConsultation(PDO $db, int $consultId, int $userId): ?array
{
    $st = $db->prepare("SELECT cl.grossesse, cl.allaitement, cl.date_naissance, cl.age, cl.traitements_en_cours, cl.antecedents_medicaux, cl.allergies
        FROM consultations c JOIN clients cl ON cl.id = c.client_id WHERE c.id = ? AND c.user_id = ?");
    $st->execute([$consultId, $userId]);
    $c = $st->fetch();
    if (!$c) {
        return null;
    }
    $age = $c['age'] !== null ? (int)$c['age'] : null;
    if ($c['date_naissance']) {
        try {
            $age = (new DateTime($c['date_naissance']))->diff(new DateTime())->y;
        } catch (Exception $e) {
        }
    }
    $texte = [$c['traitements_en_cours'], $c['antecedents_medicaux'], $c['allergies']];
    // Notes de séance et réponses (médicaments cités en consultation)
    require_once __DIR__ . '/phv-beta.php';
    try {
        $cons = phvBetaConsultation($db, $consultId, $userId);
        if ($cons) {
            $texte[] = $cons['client_sante'];
            $texte[] = (string)(phvBetaTexteConsultation($db, $cons)[0] ?? '');
        }
    } catch (Throwable $e) {
    }
    return [
        'grossesse' => (int)$c['grossesse'] === 1,
        'allaitement' => (int)$c['allaitement'] === 1,
        'age' => $age,
        'traitements' => (string)$c['traitements_en_cours'],
        'texte' => catNorm(implode("\n", array_map('strval', $texte))),
    ];
}

/* ------------------------------------------------------------------ */
/*  Copie dans le catalogue du praticien                              */
/* ------------------------------------------------------------------ */

/** Copie un produit officiel dans les produits du praticien. Retourne l'id du produit. */
function catCopierVersProduits(PDO $db, int $userId, array $r): int
{
    // Déjà copié ? On renvoie l'existant.
    try {
        $st = $db->prepare("SELECT id FROM produits WHERE user_id = ? AND catalogue_id = ? LIMIT 1");
        $st->execute([$userId, (int)$r['id']]);
        if ($id = $st->fetchColumn()) {
            return (int)$id;
        }
    } catch (PDOException $e) {
    }

    $compo = json_decode((string)$r['composition'], true) ?: [];
    $types = array_unique(array_column($compo, 0));
    $categorie = ($types === ['p']) ? 'phyto' : 'complement';

    $lignesCompo = array_map(function ($c) {
        $nom = $c[1] . ($c[0] === 'p' && ($fr = catNomFrancais($c[1])) ? ' (' . $fr . ')' : '');
        return '- ' . $nom . ($c[2] !== '' ? ' : ' . $c[2] : '');
    }, $compo);
    $notes = array_filter([
        $r['forme'] ? 'Forme : ' . $r['forme'] : '',
        $r['mode_emploi'] ? "Mode d'emploi : " . $r['mode_emploi'] : '',
        $r['risques'] ? 'Populations à risque : ' . $r['risques'] : '',
        $r['mises_en_garde'] ? 'Mises en garde : ' . $r['mises_en_garde'] : '',
        $lignesCompo ? "Composition (dose journalière) :\n" . implode("\n", $lignesCompo) : '',
        'Fiche officielle n° ' . (int)$r['id'] . ' — ' . CATALOGUE_MENTION,
    ]);

    $vals = [$userId, mb_substr($r['nom'], 0, 150), $r['marque'] ? mb_substr($r['marque'], 0, 150) : null, $categorie,
        $r['dose'] ? mb_substr(catDose($r), 0, 255) : null, mb_substr(implode("\n\n", $notes), 0, 60000)];
    try {
        $db->prepare("INSERT INTO produits (user_id, nom, laboratoire, categorie, posologie, notes, catalogue_id) VALUES (?,?,?,?,?,?,?)")
            ->execute(array_merge($vals, [(int)$r['id']]));
    } catch (PDOException $e) {
        // Colonne catalogue_id pas encore créée
        $db->prepare("INSERT INTO produits (user_id, nom, laboratoire, categorie, posologie, notes) VALUES (?,?,?,?,?,?)")
            ->execute($vals);
    }
    return (int)$db->lastInsertId();
}

/* ------------------------------------------------------------------ */
/*  Idées pour cette cliente (formule Pro) et suggestions IA (Premium) */
/* ------------------------------------------------------------------ */

/**
 * Objectifs déclarés dans le fichier officiel, reconnus dans la consultation.
 * libellé => [motif dans le texte de la consultation (sans accents), phrase cherchée dans le catalogue]
 */
function catThemes(): array
{
    return [
        'Sommeil'                => ['sommeil|insomni|endorm|reveils? nocturne|dort mal|dormir', 'sommeil'],
        'Système nerveux'        => ['stress|anxi|angoiss|nervos|irritab|surmenage|burn.?out|surrenal', 'systeme nerveux'],
        'Humeur'                 => ['humeur|deprim|moral|tristesse|blues', 'humeur'],
        'Fatigue'                => ['fatigue|epuis|manque d.energie|coup de pompe|asthenie', 'fatigue'],
        'Digestion'              => ['digest|ballonn|reflux|rgo|brulure|estomac|aigreur|nausee|oesophag|gastri|lourdeur', 'digestion'],
        'Transit'                => ['transit|constip|diarrh|colon|intestin|sii\\b|dysbios', 'transit'],
        'Détoxifiant / Draineur' => ['detox|drain|foie|hepat|vesicul|emonctoire', 'detoxifiant'],
        'Immunité'               => ['immunit|rhume|infection|orl|defenses|grippe|herpes', 'immunite'],
        'Voies respiratoires'    => ['respirat|toux|bronch|sinus|asthm|allergie saisonniere', 'voies respiratoires'],
        'Peau'                   => ['peau|acne|bouton|eczema|psoriasis|dermat|rosacee', 'peau'],
        'Cheveux et ongles'      => ['cheveu|ongle', 'cheveux'],
        'Articulations'          => ['articul|arthr|rhumat|tendin|lombalg|douleurs? (au|aux|du) (genou|dos|hanche)', 'articulations'],
        'Circulation sanguine et lymphatique' => ['circulat|jambes lourdes|varic|retention d.eau|hemorroi', 'circulation sanguine'],
        'Artères et cholestérol' => ['cholesterol|triglycer|hypertension|tension arterielle', 'cholesterol'],
        'Minceur / Glycémie'     => ['glycem|diabet|hypoglyc|fringale|envies? de sucre', 'glycemie'],
        'Gestion du poids / minceur' => ['poids|mincir|surpoids|maigrir|kilos', 'gestion du poids'],
        'Cycles féminins'        => ['regles|cycle|sopk|endometri|premenstr|spm\\b|dysmenorr', 'cycles feminins'],
        'Ménopause'              => ['menopaus|bouffees de chaleur', 'menopause'],
        'Mémoire'                => ['memoire|oubli', 'memoire'],
        'Concentration'          => ['concentrat|attention', 'concentration'],
        'Sport'                  => ['sport|muscul|recuperation|courbature', 'sport'],
        'Système urinaire'       => ['urinaire|cystite|vessie|prostat', 'systeme urinaire'],
        'Œil / Vision'           => ['yeux|vision|\\boeil|\\bvue\\b', 'vision'],
        'Tonus sexuel'           => ['libido|sexuel', 'tonus sexuel'],
    ];
}

/** Thèmes de la consultation, du plus présent au moins présent (4 au plus). */
function catThemesConsultation(PDO $db, int $consultId, int $userId, array $fiches): array
{
    require_once __DIR__ . '/phv-beta.php';
    $cons = phvBetaConsultation($db, $consultId, $userId);
    if (!$cons) {
        return [];
    }
    $texte = catNorm((string)(phvBetaTexteConsultation($db, $cons)[0] ?? '') . "\n" . (string)$cons['motif']);
    $texteFiches = catNorm(implode("\n", $fiches));
    $scores = [];
    foreach (catThemes() as $libelle => [$motif]) {
        // les fiches cochées comptent double : c'est le choix du praticien
        $n = preg_match_all('/' . $motif . '/u', $texte) + 2 * preg_match_all('/' . $motif . '/u', $texteFiches);
        if ($n > 0) {
            $scores[$libelle] = $n;
        }
    }
    arsort($scores);
    return array_slice(array_keys($scores), 0, 4);
}

/**
 * Produits candidats pour des thèmes, sans contre-indication pour la cliente,
 * classés (plusieurs thèmes couverts, déjà dans mes produits, fiche complète).
 * @return array [[ligne, score, themes couverts], …]
 */
function catCandidats(PDO $db, int $userId, array $themes, ?array $client, int $parTheme = 80): array
{
    $deja = [];
    try {
        $st = $db->prepare("SELECT catalogue_id, id FROM produits WHERE user_id = ? AND catalogue_id IS NOT NULL");
        $st->execute([$userId]);
        $deja = $st->fetchAll(PDO::FETCH_KEY_PAIR);
    } catch (PDOException $e) {
    }
    $tous = catThemes();
    $lignes = [];
    foreach ($themes as $t) {
        $phrase = $tous[$t][1] ?? null;
        if (!$phrase) {
            continue;
        }
        try {
            $st = $db->prepare("SELECT * FROM catalogue_complements WHERE MATCH(recherche) AGAINST (? IN BOOLEAN MODE)
                ORDER BY date_decision DESC LIMIT " . (int)$parTheme);
            $st->execute(['"' . $phrase . '"']);
        } catch (PDOException $e) {
            $st = $db->prepare("SELECT * FROM catalogue_complements WHERE recherche LIKE ? ORDER BY date_decision DESC LIMIT " . (int)$parTheme);
            $st->execute(['%' . $phrase . '%']);
        }
        foreach ($st->fetchAll() as $r) {
            $lignes[(int)$r['id']] = $r;
        }
    }
    $out = [];
    $nomsVus = [];
    foreach ($lignes as $id => $r) {
        $alertes = $client ? catAlertes($r, $client) : [];
        if (array_filter($alertes, fn($a) => $a[0] === 'stop')) {
            continue; // jamais proposé s'il est contre-indiqué
        }
        $obj = catNorm((string)$r['objectifs'] . ' ' . $r['nom']);
        $couverts = array_values(array_filter($themes, fn($t) => strpos($obj, $tous[$t][1]) !== false));
        if (!$couverts) {
            continue;
        }
        // le premier besoin pèse le plus ; un produit « fourre-tout » (beaucoup d'objectifs) est pénalisé
        $score = 0;
        foreach ($couverts as $t) {
            $score += 4 - min(3, (int)array_search($t, $themes, true));
        }
        $nbObjectifs = $r['objectifs'] ? count(explode(' · ', $r['objectifs'])) : 0;
        $score += -1.5 * max(0, $nbObjectifs - count($couverts)) + (isset($deja[$id]) ? 4 : 0)
            + ($r['dose'] ? 1 : 0) + ($r['composition'] ? 1 : 0) - count($alertes);
        // un même nom commercial n'apparaît qu'une fois
        $cleNom = catNorm($r['nom'] . '|' . $r['marque']);
        if (isset($nomsVus[$cleNom])) {
            continue;
        }
        $nomsVus[$cleNom] = true;
        $out[] = [$r, $score, $couverts];
    }
    usort($out, fn($a, $b) => $b[1] <=> $a[1]);
    return $out;
}

/** Composition en une ligne courte (pour l'IA). */
function catCompositionCourte(array $r, int $max = 6): string
{
    $c = json_decode((string)$r['composition'], true) ?: [];
    $noms = array_map(fn($x) => $x[1] . ($x[0] === 'p' && ($fr = catNomFrancais($x[1])) ? " ($fr)" : ''), array_slice($c, 0, $max));
    return implode(', ', $noms) . (count($c) > $max ? '…' : '');
}

/**
 * Suggestions de l'IA (Premium) : 3 à 5 produits choisis dans une présélection
 * du catalogue officiel, avec une phrase d'explication chacun.
 * @return array [['id' => int, 'pourquoi' => string], …]
 * @throws RuntimeException
 */
function catSuggestionsIa(PDO $db, int $userId, array $consultation, array $seance, array $candidats): array
{
    require_once __DIR__ . '/ia.php';
    $liste = [];
    foreach (array_slice($candidats, 0, 40) as [$r, , $couverts]) {
        $liste[] = '- id ' . (int)$r['id'] . ' : ' . $r['nom'] . ($r['marque'] ? ' (' . $r['marque'] . ')' : '')
            . ($r['forme'] ? ' ; ' . $r['forme'] : '') . ' ; objectifs : ' . ($r['objectifs'] ?: implode(', ', $couverts))
            . ($r['composition'] ? ' ; composition : ' . catCompositionCourte($r) : '')
            . ($r['dose'] ? ' ; dose : ' . catDose($r) : '');
    }
    $consigne = iaContexteSeance($consultation, $seance, 8000) . "\n\n"
        . "Présélection de compléments alimentaires du catalogue officiel français (les SEULS que tu peux proposer, par leur id ; déjà filtrés pour écarter les contre-indications connues du client) :\n"
        . implode("\n", $liste) . "\n\n"
        . "Choisis de 3 à 5 produits de cette liste les plus adaptés à la situation du client, en évitant les doublons (deux produits pour le même besoin). "
        . "Pour chacun, une phrase courte à l'intention de la naturopathe : pourquoi ce produit, et la précaution éventuelle. "
        . "Si aucun ne convient, renvoie une liste vide. Dans points_a_verifier, ce que la naturopathe doit vérifier avant de conseiller ces produits.";
    $schema = [
        'type' => 'object',
        'properties' => [
            'produits' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => [
                'id' => ['type' => 'integer'], 'pourquoi' => ['type' => 'string'],
            ], 'required' => ['id', 'pourquoi'], 'additionalProperties' => false]],
            'points_a_verifier' => ['type' => 'array', 'items' => ['type' => 'string']],
        ],
        'required' => ['produits', 'points_a_verifier'],
        'additionalProperties' => false,
    ];
    $json = iaAppeler($userId, (int)$consultation['id'], 'suggestion_produits', $consigne, $schema, 'medium', 4000);
    $permis = array_flip(array_map(fn($c) => (int)$c[0]['id'], array_slice($candidats, 0, 40)));
    $out = [];
    foreach ((array)($json['produits'] ?? []) as $p) {
        $id = (int)($p['id'] ?? 0);
        if (isset($permis[$id]) && !isset($out[$id])) {
            $out[$id] = ['id' => $id, 'pourquoi' => mb_substr(trim((string)($p['pourquoi'] ?? '')), 0, 400)];
        }
    }
    return ['produits' => array_values(array_slice($out, 0, 5)), 'points' => array_slice(array_map('strval', (array)($json['points_a_verifier'] ?? [])), 0, 6)];
}
