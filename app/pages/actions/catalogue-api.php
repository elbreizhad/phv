<?php
/**
 * API JSON du catalogue officiel des compléments alimentaires :
 * recherche (avec vigilances pour la cliente de la consultation),
 * copie dans les produits du praticien, import par étapes (administration).
 */
require_once __DIR__ . '/../../data/catalogue-complements.php';
require_once __DIR__ . '/../../data/produits-schema.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function catApiFin(int $code, array $data): void
{
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    catApiFin(405, ['ok' => false, 'erreur' => 'Méthode non autorisée.']);
}
// En-tête impossible à poser depuis un formulaire d'un autre site (CSRF)
if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'phv-catalogue') {
    catApiFin(403, ['ok' => false, 'erreur' => 'Requête refusée.']);
}
$in = json_decode((string)file_get_contents('php://input'), true);
if (!is_array($in)) {
    catApiFin(400, ['ok' => false, 'erreur' => 'Données illisibles.']);
}

$db = getDB();
$userId = currentUserId();
$faire = (string)($in['faire'] ?? '');

try {
    switch ($faire) {
        case 'chercher':
        case 'suggerer':
        case 'fiche':
            $client = null;
            if (!empty($in['consultation_id'])) {
                $client = catClientDeConsultation($db, (int)$in['consultation_id'], $userId);
            }
            $deja = [];
            try {
                $st = $db->prepare("SELECT catalogue_id, id FROM produits WHERE user_id = ? AND catalogue_id IS NOT NULL");
                $st->execute([$userId]);
                $deja = $st->fetchAll(PDO::FETCH_KEY_PAIR);
            } catch (PDOException $e) {
            }
            if ($faire === 'fiche') {
                $r = catParId($db, (int)($in['id'] ?? 0));
                $lignes = $r ? [$r] : [];
            } else {
                $q = mb_substr(trim((string)($in['q'] ?? '')), 0, 100);
                $lignes = catChercher($db, $q, $faire === 'suggerer' ? 8 : 30);
            }
            $out = [];
            foreach ($lignes as $r) {
                $alertes = $client ? catAlertes($r, $client) : [];
                if ($faire === 'suggerer') {
                    // Liste légère pour l'autocomplétion
                    $out[] = ['id' => (int)$r['id'], 'nom' => $r['nom'], 'marque' => (string)$r['marque'], 'forme' => (string)$r['forme'],
                        'objectifs' => $r['objectifs'] ? array_slice(explode(' · ', $r['objectifs']), 0, 2) : [],
                        'stop' => (bool)array_filter($alertes, fn($a) => $a[0] === 'stop'), 'deja' => isset($deja[$r['id']])];
                    continue;
                }
                $f = catFiche($r);
                $f['alertes'] = $alertes;
                $f['produit_id'] = isset($deja[$r['id']]) ? (int)$deja[$r['id']] : null;
                $out[] = $f;
            }
            catApiFin(200, ['ok' => true, 'resultats' => $out]);

        case 'idees':
        case 'idees_ia':
            require_once __DIR__ . '/../../data/formules.php';
            $consultId = (int)($in['consultation_id'] ?? 0);
            $fiches = array_slice(array_map('strval', (array)($in['fiches'] ?? [])), 0, 20);
            if ($faire === 'idees' && !formuleAuMoins($userId, 'pro')) {
                catApiFin(403, ['ok' => false, 'erreur' => 'Les idées de produits sont incluses dans les formules Pro et Premium.']);
            }
            $client = catClientDeConsultation($db, $consultId, $userId);
            if (!$client) {
                catApiFin(404, ['ok' => false, 'erreur' => 'Consultation introuvable.']);
            }
            $themes = catThemesConsultation($db, $consultId, $userId, $fiches);
            if (!$themes) {
                catApiFin(200, ['ok' => true, 'themes' => [], 'resultats' => [],
                    'message' => "Aucun besoin reconnu pour l'instant : cochez des fiches pathologies ou complétez les notes de séance."]);
            }
            $candidats = catCandidats($db, $userId, $themes, $client);
            $deja = [];
            try {
                $st = $db->prepare("SELECT catalogue_id, id FROM produits WHERE user_id = ? AND catalogue_id IS NOT NULL");
                $st->execute([$userId]);
                $deja = $st->fetchAll(PDO::FETCH_KEY_PAIR);
            } catch (PDOException $e) {
            }
            $fiche = function (array $r, string $pourquoi) use ($client, $deja) {
                $f = catFiche($r);
                $f['alertes'] = catAlertes($r, $client);
                $f['produit_id'] = isset($deja[$r['id']]) ? (int)$deja[$r['id']] : null;
                $f['pourquoi'] = $pourquoi;
                return $f;
            };

            if ($faire === 'idees') {
                $out = [];
                foreach (array_slice($candidats, 0, 8) as [$r, , $couverts]) {
                    $out[] = $fiche($r, 'Répond à : ' . implode(', ', $couverts));
                }
                catApiFin(200, ['ok' => true, 'themes' => $themes, 'resultats' => $out]);
            }

            // Suggestions par l'IA (Premium) : accord de la cliente obligatoire
            require_once __DIR__ . '/../../data/ia.php';
            if (!iaAcces($userId)) {
                catApiFin(403, ['ok' => false, 'erreur' => "Les suggestions par l'IA sont incluses dans la formule Premium."]);
            }
            $consultation = phvBetaConsultation($db, $consultId, $userId);
            $seance = consultBetaCharger($db, $consultId, $userId);
            if ($refus = iaRefusSeance($seance)) {
                catApiFin(403, ['ok' => false, 'erreur' => $refus . " L'IA n'est donc pas utilisée pour cette cliente."]);
            }
            if (!$candidats) {
                catApiFin(200, ['ok' => true, 'themes' => $themes, 'resultats' => [], 'message' => 'Aucun produit sans contre-indication trouvé pour ces besoins.']);
            }
            session_write_close(); // l'appel peut durer : ne bloque pas les autres onglets
            $ia = catSuggestionsIa($db, $userId, $consultation, $seance, $candidats);
            $parId = [];
            foreach ($candidats as [$r]) {
                $parId[(int)$r['id']] = $r;
            }
            $out = [];
            foreach ($ia['produits'] as $p) {
                $out[] = $fiche($parId[$p['id']], $p['pourquoi']);
            }
            catApiFin(200, ['ok' => true, 'themes' => $themes, 'resultats' => $out, 'points' => $ia['points'],
                'message' => $out ? '' : "L'IA n'a retenu aucun produit de la présélection."]);

        case 'ajouter':
            $r = catParId($db, (int)($in['id'] ?? 0));
            if (!$r) {
                catApiFin(404, ['ok' => false, 'erreur' => 'Produit introuvable dans le catalogue officiel.']);
            }
            $pid = catCopierVersProduits($db, $userId, $r);
            $st = $db->prepare("SELECT id, nom, laboratoire, categorie, posologie, duree, photo, fiches FROM produits WHERE id = ? AND user_id = ?");
            $st->execute([$pid, $userId]);
            $p = $st->fetch();
            catApiFin(200, ['ok' => true, 'produit' => [
                'id' => (int)$p['id'], 'nom' => $p['nom'], 'labo' => (string)$p['laboratoire'], 'cat' => $p['categorie'],
                'poso' => (string)$p['posologie'], 'duree' => (string)$p['duree'], 'img' => produitPhotoUrl($p['photo']),
                'fiches' => $p['fiches'] ? (json_decode($p['fiches'], true) ?: []) : [],
            ]]);

        case 'import_demarrer':
        case 'import_etape':
            if (!isAdmin()) {
                catApiFin(403, ['ok' => false, 'erreur' => 'Réservé à l\'administration.']);
            }
            $etat = $faire === 'import_demarrer' ? catImportDemarrer() : catImportEtape($db);
            catApiFin(200, ['ok' => true, 'etat' => $etat, 'nombre' => catNombre($db)]);

        default:
            catApiFin(400, ['ok' => false, 'erreur' => 'Action inconnue.']);
    }
} catch (RuntimeException $e) {
    if (isset($etat) || str_starts_with($faire, 'import')) {
        $e2 = catEtat();
        $e2['erreur'] = $e->getMessage();
        catEtatEcrire($e2);
    }
    catApiFin(500, ['ok' => false, 'erreur' => $e->getMessage()]);
} catch (PDOException $e) {
    catApiFin(500, ['ok' => false, 'erreur' => 'Catalogue indisponible : la table sera créée au prochain déploiement.']);
}
