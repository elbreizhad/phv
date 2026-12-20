<?php
/**
 * Webhook Stripe (page publique, appelée par Stripe uniquement).
 * La signature est vérifiée avec le secret du mode test ou réel : sans elle,
 * la requête est rejetée. Suivi des comptes des praticiens (account.updated),
 * règlements des séances (checkout.session.completed) et remboursements.
 */
require_once __DIR__ . '/../../data/paiements.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function webhookFin(int $code, string $msg): void
{
    http_response_code($code);
    echo json_encode(['ok' => $code < 300, 'message' => $msg]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    webhookFin(405, 'POST attendu');
}
$corps = (string)file_get_contents('php://input', false, null, 0, 512 * 1024);
$entete = (string)($_SERVER['HTTP_STRIPE_SIGNATURE'] ?? '');
$cfg = payConfig();

// Quel secret a signé l'événement ? Il indique le mode (test ou réel).
$modeEvt = null;
foreach (['test', 'reel'] as $m) {
    if (stripeSignatureValide($corps, $entete, $cfg['webhook_' . $m])) {
        $modeEvt = $m;
        break;
    }
}
if ($modeEvt === null) {
    webhookFin(400, 'Signature invalide');
}
$evt = json_decode($corps, true);
if (!is_array($evt) || !isset($evt['type'])) {
    webhookFin(400, 'Événement illisible');
}

try {
    $db = getDB();
    if ($evt['type'] === 'account.updated') {
        $compte = (array)($evt['data']['object'] ?? []);
        $id = (string)($compte['id'] ?? '');
        if (!preg_match('/^acct_[A-Za-z0-9]{8,60}$/', $id)) {
            webhookFin(200, 'Compte ignoré');
        }
        $col = $modeEvt === 'reel' ? 'stripe_compte_reel' : 'stripe_compte_test';
        $st = $db->prepare("SELECT user_id FROM praticien_paiements WHERE $col = ?");
        $st->execute([$id]);
        $userId = (int)$st->fetchColumn();
        // l'état affiché suit le mode en cours : un événement de l'autre mode est noté mais pas appliqué
        if ($userId && $modeEvt === $cfg['mode']) {
            stripeEnregistrerEtat($db, $userId, $compte);
            webhookFin(200, 'Compte mis à jour');
        }
        webhookFin(200, 'Compte inconnu ou autre mode');
    }
    // Règlement d'une séance terminé (paiement direct sur le compte du praticien)
    if (in_array($evt['type'], ['checkout.session.completed', 'checkout.session.async_payment_succeeded'], true)) {
        $session = (array)($evt['data']['object'] ?? []);
        $paiement = paySeanceParId($db, (int)($session['metadata']['paiement_id'] ?? 0));
        if (!$paiement || (string)$paiement['stripe_session'] !== (string)($session['id'] ?? '')
            || (string)$paiement['stripe_compte'] !== (string)($evt['account'] ?? '')) {
            webhookFin(200, 'Session inconnue');
        }
        webhookFin(200, stripeAppliquerSession($db, $paiement, $session) ? 'Règlement enregistré' : 'Session non payée');
    }
    // Remboursement complet fait par le praticien depuis Stripe
    if ($evt['type'] === 'charge.refunded') {
        $charge = (array)($evt['data']['object'] ?? []);
        $pi = (string)($charge['payment_intent'] ?? '');
        if ($pi !== '' && !empty($charge['refunded'])) {
            $db->prepare("UPDATE paiements_seance SET statut = 'rembourse' WHERE stripe_paiement = ? AND stripe_compte = ? AND statut = 'paye'")
                ->execute([$pi, (string)($evt['account'] ?? '')]);
        }
        webhookFin(200, 'Remboursement noté');
    }
    webhookFin(200, 'Événement non traité');
} catch (Throwable $e) {
    // 500 : Stripe renverra l'événement plus tard
    webhookFin(500, 'Erreur temporaire');
}
