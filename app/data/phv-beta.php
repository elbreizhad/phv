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
    return ['Table du PHV bêta vérifiée (phv_beta).'];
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
function phvBetaSuggestFiches(string $texte, array $liees): array
{
    $vides = ['syndrome', 'maladie', 'maladies', 'chronique', 'troubles', 'trouble', 'accompagnement', 'naturopathique',
              'personnes', 'infection', 'infections', 'pathologies', 'effets', 'secondaires', 'traitements', 'contraception', 'exposition'];
    $res = [];
    foreach (getFichesPathologies() as $f) {
        $score = in_array(mb_strtolower($f['nom']), $liees, true) ? 100 : 0;
        $mots = [];
        foreach (preg_split('/[^\p{L}]+/u', mb_strtolower($f['nom'])) as $m) {
            if (mb_strlen($m) < 5 || in_array($m, $vides, true)) {
                continue;
            }
            $racine = mb_substr($m, 0, 6);
            if (mb_strpos($texte, $racine) !== false) {
                $score += 10;
                $mots[] = $m;
            }
        }
        if ($score > 0) {
            $res[] = ['fiche' => $f, 'score' => $score, 'mots' => array_unique($mots)];
        }
    }
    usort($res, fn($a, $b) => $b['score'] <=> $a['score']);
    return array_slice($res, 0, 8);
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
