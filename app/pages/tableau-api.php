<?php
/**
 * Tableau de bord : actions faites sur place (« À faire ») et recherche rapide.
 * GET  ?q=…                       → résultats de recherche
 * POST JSON {op: vu|pasvu, cle}   → tâche écartée / remise
 *           {op: demande, id, statut}  → demande de rendez-vous nouvelle / traitée
 *           {op: facture_payee, id} | {op: facture_statut, id, statut} (annulation)
 */
require_once __DIR__ . '/../data/tableau.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
$rep = function (int $code, array $d): void {
    http_response_code($code);
    echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
};
// Requêtes venant d'un autre site : refusées (cookie de session SameSite, pas de jeton)
$origine = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($origine !== '') {
    $hote = parse_url($origine, PHP_URL_HOST) . (parse_url($origine, PHP_URL_PORT) ? ':' . parse_url($origine, PHP_URL_PORT) : '');
    if (strcasecmp($hote, $_SERVER['HTTP_HOST'] ?? '') !== 0) {
        $rep(403, ['erreur' => 'Origine non autorisée.']);
    }
}
$db = getDB();
$uid = (int)currentUserId();

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
    $rep(200, ['resultats' => tdbChercher($db, $uid, mb_substr((string)getGet('q'), 0, 80))]);
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    $rep(405, ['erreur' => 'Méthode non autorisée.']);
}
$in = json_decode((string)file_get_contents('php://input'), true) ?: [];
$op = (string)($in['op'] ?? '');
$id = (int)($in['id'] ?? 0);
try {
    switch ($op) {
        case 'vu':
        case 'pasvu':
            $cle = (string)($in['cle'] ?? '');
            if (!preg_match('/^[a-z]{1,4}-[0-9a-f-]{1,50}$/', $cle)) {
                $rep(400, ['erreur' => 'Tâche inconnue.']);
            }
            tdbSchema($db);
            if ($op === 'vu') {
                $db->prepare("INSERT IGNORE INTO tableau_vus (user_id, cle) VALUES (?, ?)")->execute([$uid, $cle]);
            } else {
                $db->prepare("DELETE FROM tableau_vus WHERE user_id = ? AND cle = ?")->execute([$uid, $cle]);
            }
            break;
        case 'demande':
            $statut = (string)($in['statut'] ?? '');
            if (!in_array($statut, ['nouvelle', 'traitee'], true)) {
                $rep(400, ['erreur' => 'Statut inconnu.']);
            }
            $db->prepare("UPDATE demandes_rdv SET statut = ? WHERE id = ? AND user_id = ?")->execute([$statut, $id, $uid]);
            break;
        case 'facture_payee':
            $db->prepare("UPDATE factures SET statut = 'payee', date_paiement = CURDATE() WHERE id = ? AND user_id = ? AND statut IN ('envoyee','en_retard')")
                ->execute([$id, $uid]);
            break;
        case 'facture_statut': // annulation de « Marquer payée »
            $statut = (string)($in['statut'] ?? '');
            if (!in_array($statut, ['envoyee', 'en_retard'], true)) {
                $rep(400, ['erreur' => 'Statut inconnu.']);
            }
            $db->prepare("UPDATE factures SET statut = ?, date_paiement = NULL WHERE id = ? AND user_id = ? AND statut = 'payee'")
                ->execute([$statut, $id, $uid]);
            break;
        default:
            $rep(400, ['erreur' => 'Demande inconnue.']);
    }
} catch (PDOException $e) {
    $rep(500, ['erreur' => "L'action n'a pas pu être enregistrée."]);
}
$rep(200, ['ok' => true]);
