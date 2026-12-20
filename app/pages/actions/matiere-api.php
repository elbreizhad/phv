<?php
/**
 * Matière médicale (JSON) : recherche et fiche, avec les alertes de
 * contre-indications pour la cliente de la consultation donnée.
 *   ?page=matiere-api&quoi=chercher&q=…&consultation_id=…
 *   ?page=matiere-api&quoi=fiche&cle=phytologie:3&consultation_id=…
 */
require_once __DIR__ . '/../../data/matiere-medicale.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if (!isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'erreur' => 'Session expirée.']);
    exit;
}
$db = getDB();
$userId = currentUserId();
$profil = null;
$consultId = (int)($_GET['consultation_id'] ?? 0);
if ($consultId) {
    $st = $db->prepare("SELECT client_id FROM consultations WHERE id = ? AND user_id = ?");
    $st->execute([$consultId, $userId]);
    if ($clientId = (int)$st->fetchColumn()) {
        $profil = mmProfil($db, $clientId, $userId);
    }
}

$quoi = $_GET['quoi'] ?? '';
if ($quoi === 'chercher') {
    $res = [];
    foreach (mmRechercher((string)($_GET['q'] ?? '')) as $cle) {
        $r = mmListe()[$cle];
        $al = $profil ? mmAlertes($r, $profil) : [];
        $res[] = ['cle' => $cle, 'nom' => $r['nom'], 'section' => MM_SECTIONS[$r['section']] ?? $r['section'], 'categorie' => $r['categorie'],
            'alerte' => in_array('fort', array_column($al, 'niveau'), true) ? 'fort' : ($al ? 'info' : '')];
    }
    echo json_encode(['ok' => true, 'resultats' => $res], JSON_UNESCAPED_UNICODE);
} elseif ($quoi === 'fiche') {
    $f = mmFiche((string)($_GET['cle'] ?? ''), $profil);
    echo json_encode($f ? ['ok' => true, 'fiche' => $f] : ['ok' => false, 'erreur' => 'Fiche introuvable.'], JSON_UNESCAPED_UNICODE);
} elseif ($quoi === 'verifier' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    // Plantes et compléments cités dans le programme, et leurs alertes pour la cliente
    $citees = mmCiteesDans(mb_substr((string)($_POST['texte'] ?? ''), 0, 60000), mmSectionsConseil());
    $alertes = [];
    foreach ($citees as $r) {
        foreach ($profil ? mmAlertes($r, $profil) : [] as $a) {
            $alertes[mmNomCourt($r['nom']) . '|' . $a['situation']] ??= ['nom' => mmNomCourt($r['nom']), 'niveau' => $a['niveau'], 'texte' => $a['texte']];
        }
    }
    $alertes = array_values($alertes);
    usort($alertes, fn($a, $b) => strcmp($a['niveau'], $b['niveau'])); // « fort » avant « info »
    echo json_encode(['ok' => true, 'citees' => count($citees), 'alertes' => $alertes], JSON_UNESCAPED_UNICODE);
} else {
    http_response_code(400);
    echo json_encode(['ok' => false, 'erreur' => 'Demande inconnue.']);
}
