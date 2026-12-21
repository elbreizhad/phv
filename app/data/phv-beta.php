<?php
/**
 * PHV bêta : nouvelle mise en forme du programme d'hygiène de vie, au format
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
    foreach (['partage_token' => 'CHAR(32) NULL UNIQUE', 'partage_at' => 'DATETIME NULL'] as $col => $def) {
        if (!$db->query("SHOW COLUMNS FROM phv_beta LIKE " . $db->quote($col))->fetch()) {
            $db->exec("ALTER TABLE phv_beta ADD COLUMN $col $def");
            $log[] = "Colonne phv_beta.$col ajoutée.";
        }
    }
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

/** Modules libres (mode constructeur) : type => libellé. */
function phvBetaTypesLibres(): array
{
    return ['texte' => 'Texte libre', 'citation' => 'Citation'];
}

/**
 * Liste ordonnée des modules du PHV. Les anciens PHV (sans liste) reçoivent
 * l'ordre historique : le document est imprimé exactement comme avant.
 * Module standard : {id, type:'std', cle, titre?, masque?}
 * Module libre    : {id, type:'texte'|'citation', titre, texte, auteur?}
 * Chaque partie standard figure une et une seule fois (ajoutée en fin si absente).
 */
function phvBetaModules(array $contenu): array
{
    $groupes = phvBetaGroupes();
    $out = [];
    $vus = [];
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
                      'masque' => !empty($m['masque'])];
        } elseif (isset(phvBetaTypesLibres()[$type])) {
            $id = preg_replace('/[^a-z0-9_]/', '', (string)($m['id'] ?? ''));
            if ($id === '' || isset($groupes[$id]) || isset($vus[$id])) {
                $id = 'm' . bin2hex(random_bytes(4));
            }
            $vus[$id] = true;
            $out[] = ['id' => $id, 'type' => $type,
                      'titre' => mb_substr(trim((string)($m['titre'] ?? '')), 0, 150),
                      'texte' => mb_substr(trim((string)($m['texte'] ?? '')), 0, 20000),
                      'auteur' => mb_substr(trim((string)($m['auteur'] ?? '')), 0, 150)];
        }
        if (count($out) >= 60) {
            break;
        }
    }
    foreach (array_keys($groupes) as $cle) {
        if (!isset($vus[$cle])) {
            $out[] = ['id' => $cle, 'type' => 'std', 'cle' => $cle, 'titre' => '', 'masque' => false];
        }
    }
    return $out;
}

/** Façon de rédiger proposée par défaut (réglage « Modèles de PHV »). */
function phvBetaModeDefaut(PDO $db, int $userId): string
{
    require_once __DIR__ . '/phv-style.php';
    return phvStyleCharger($db, $userId)['editeur'] ?? 'classique';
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
    unset($donnees['nouveau'], $donnees['repris']);
    if (isset($donnees['modules'])) {
        $donnees['modules'] = phvBetaModules($donnees);
    }
    if ($json !== false) {
        $avant = json_decode((string)$json, true) ?: [];
        $tout = array_merge($avant, $donnees);
        $db->prepare("UPDATE phv_beta SET contenu = ? WHERE consultation_id = ? AND user_id = ?")
            ->execute([json_encode($tout, JSON_UNESCAPED_UNICODE), $consultId, $userId]);
    } else {
        $db->prepare("INSERT INTO phv_beta (consultation_id, user_id, contenu) VALUES (?, ?, ?)")
            ->execute([$consultId, $userId, json_encode($donnees, JSON_UNESCAPED_UNICODE)]);
    }
}

/** Charge la consultation (du praticien connecté) avec le client. */
function phvBetaConsultation(PDO $db, int $consultId, int $userId): ?array
{
    $st = $db->prepare("SELECT c.*, cl.prenom AS client_prenom, cl.nom AS client_nom, cl.date_naissance AS client_dob,
            cl.profession AS client_profession, cl.traitements_en_cours AS client_traitements, cl.antecedents_medicaux AS client_antecedents
        FROM consultations c JOIN clients cl ON cl.id = c.client_id WHERE c.id = ? AND c.user_id = ?");
    $st->execute([$consultId, $userId]);
    return $st->fetch() ?: null;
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
                continue; // une question posée n'est pas une réponse de la cliente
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
