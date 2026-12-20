<?php
/**
 * Recherche dans toute la bibliothèque (JSON).
 *   ?page=recherche-api&quoi=chercher&q=…&types=ressource,fiche&consultation_id=…
 *   ?page=recherche-api&quoi=detail&type=ressource&cle=…&consultation_id=…
 * Les alertes de contre-indications tiennent compte de la cliente de la consultation.
 */
require_once __DIR__ . '/../../data/recherche.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if (!isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'erreur' => 'Session expirée.']);
    exit;
}
$db = getDB();
$userId = (int)currentUserId();
$profil = null;
$consultId = (int)($_GET['consultation_id'] ?? 0);
if ($consultId) {
    $st = $db->prepare("SELECT client_id FROM consultations WHERE id = ? AND user_id = ?");
    $st->execute([$consultId, $userId]);
    if ($clientId = (int)$st->fetchColumn()) {
        $profil = mmProfil($db, $clientId, $userId);
    }
}
$types = array_values(array_intersect(array_filter(explode(',', (string)($_GET['types'] ?? ''))), array_keys(RECH_TYPES)));
$items = rechIndex($db, $userId);
$alerteDe = function (array $r) use ($profil): string {
    $al = $profil ? mmAlertes($r, $profil) : [];
    return in_array('fort', array_column($al, 'niveau'), true) ? 'fort' : ($al ? 'info' : '');
};

$quoi = $_GET['quoi'] ?? '';
if ($quoi === 'chercher') {
    $res = [];
    foreach (rechChercher($items, (string)($_GET['q'] ?? ''), $types, min(60, max(5, (int)($_GET['max'] ?? 30)))) as $it) {
        $res[] = ['type' => $it['type'], 'type_lib' => RECH_TYPES[$it['type']], 'cle' => $it['cle'], 'nom' => $it['nom'], 'info' => $it['info'],
            'alerte' => $it['type'] === 'ressource' ? $alerteDe(mmListe()[$it['cle']]) : ''];
    }
    $nb = [];
    foreach ($items as $it) {
        $nb[$it['type']] = ($nb[$it['type']] ?? 0) + 1;
    }
    echo json_encode(['ok' => true, 'resultats' => $res, 'nb' => $nb], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($quoi === 'detail') {
    $type = (string)($_GET['type'] ?? '');
    $cle = (string)($_GET['cle'] ?? '');
    $it = null;
    foreach ($items as $i) {
        if ($i['type'] === $type && $i['cle'] === $cle) {
            $it = $i;
            break;
        }
    }
    if (!$it) {
        echo json_encode(['ok' => false, 'erreur' => 'Élément introuvable.']);
        exit;
    }
    $d = ['type' => $type, 'type_lib' => RECH_TYPES[$type], 'cle' => $cle, 'nom' => $it['nom'], 'info' => $it['info'], 'blocs' => [], 'alertes' => [], 'source' => null, 'insertion' => []];
    if ($type === 'ressource') {
        $f = mmFiche($cle, $profil);
        $d['blocs'] = $f['blocs'];
        $d['alertes'] = $f['alertes'];
        $d['source'] = $f['source'];
        $d['insertion'] = rechInsertion($it, mmListe()[$cle]);
    } elseif ($type === 'fiche') {
        $f = fbListe('pathologie', $userId)[$cle] ?? [];
        foreach (fbChamps('pathologie') as $k => $lib) {
            if ($k !== 'source' && trim((string)($f[$k] ?? '')) !== '') {
                $d['blocs'][] = ['titre' => $lib, 'texte' => trim((string)$f[$k])];
            }
        }
        $d['source'] = trim((string)($f['source'] ?? ''));
        $d['insertion'] = rechInsertion($it, $f);
    } elseif ($type === 'produit') {
        $d['produit_id'] = (int)$cle;
    } else {
        if (trim($it['biblio']['voir']) !== '') {
            $d['blocs'][] = ['titre' => 'Contenu', 'texte' => $it['biblio']['voir']];
        }
        $d['insertion'] = rechInsertion($it);
    }
    echo json_encode(['ok' => true, 'detail' => $d], JSON_UNESCAPED_UNICODE);
    exit;
}

http_response_code(400);
echo json_encode(['ok' => false, 'erreur' => 'Demande inconnue.']);
