<?php
/**
 * Webhook Stripe (page publique, appelée par Stripe uniquement).
 * La signature est vérifiée avec le secret du mode test ou réel : sans elle,
 * la requête est rejetée. Deux webhooks arrivent ici :
 * - « Comptes connectés » : comptes des praticiens (account.updated),
 *   règlements des séances (checkout.session.completed), remboursements ;
 * - « Votre compte » : abonnements des praticiens à NaturoVisio
 *   (checkout.session.completed en mode abonnement, customer.subscription.*).
 */
require_once __DIR__ . '/../../data/paiements.php';
require_once __DIR__ . '/../../data/abonnements.php';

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

// Quel secret a signé l'événement ? Il indique le mode (test ou réel) et le webhook.
$aboCfg = aboConfig();
$modeEvt = null;
$webhookCompte = false;
foreach (['test', 'reel'] as $m) {
    if (stripeSignatureValide($corps, $entete, $cfg['webhook_' . $m])) {
        $modeEvt = $m;
        break;
    }
    if (stripeSignatureValide($corps, $entete, $aboCfg['webhook_compte_' . $m])) {
        $modeEvt = $m;
        $webhookCompte = true;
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
    // Abonnements des praticiens (événements de votre propre compte Stripe, sans « account »)
    if (empty($evt['account']) && str_starts_with((string)$evt['type'], 'customer.subscription.')) {
        if ($modeEvt !== $cfg['mode']) {
            webhookFin(200, 'Autre mode');
        }
        $sub = (array)($evt['data']['object'] ?? []);
        // les événements peuvent arriver dans le désordre : l'état du moment, relu chez Stripe, fait foi
        if (preg_match('/^sub_[A-Za-z0-9]{6,80}$/', (string)($sub['id'] ?? ''))) {
            try {
                $relu = stripeAppel('GET', '/v1/subscriptions/' . rawurlencode($sub['id']));
                $sub = ($relu['id'] ?? '') === $sub['id'] ? $relu : $sub;
            } catch (RuntimeException $e) {
                // Stripe injoignable : l'événement reçu
            }
        }
        webhookFin(200, aboAppliquerAbonnement($db, $sub) ? 'Abonnement mis à jour' : 'Abonnement inconnu');
    }
    if (empty($evt['account']) && $evt['type'] === 'checkout.session.completed'
        && (($evt['data']['object']['mode'] ?? '') === 'subscription')) {
        if ($modeEvt !== $cfg['mode']) {
            webhookFin(200, 'Autre mode');
        }
        webhookFin(200, aboAppliquerSession($db, (array)$evt['data']['object']) ? 'Abonnement enregistré' : 'Session ignorée');
    }
    // Crédits IA achetés par un praticien (paiement unique sur votre compte)
    if (empty($evt['account']) && in_array($evt['type'], ['checkout.session.completed', 'checkout.session.async_payment_succeeded'], true)
        && (($evt['data']['object']['metadata']['nv_credits'] ?? '') === '1')) {
        if ($modeEvt !== $cfg['mode']) {
            webhookFin(200, 'Autre mode');
        }
        require_once __DIR__ . '/../../data/ia.php';
        require_once __DIR__ . '/../../data/ia-credits.php';
        webhookFin(200, iaCreditsAppliquerSession($db, (array)$evt['data']['object']) ? 'Crédits ajoutés' : 'Déjà ajoutés ou non payés');
    }
    if ($webhookCompte) {
        webhookFin(200, 'Événement non traité');
    }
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
    // Remboursement fait par le praticien depuis Stripe : complet (avoir) ou partiel (montant noté)
    if ($evt['type'] === 'charge.refunded') {
        $charge = (array)($evt['data']['object'] ?? []);
        $pi = (string)($charge['payment_intent'] ?? '');
        if ($pi !== '' && !empty($charge['refunded'])) {
            $st = $db->prepare("SELECT * FROM paiements_seance WHERE stripe_paiement = ? AND stripe_compte = ? AND statut = 'paye'");
            $st->execute([$pi, (string)($evt['account'] ?? '')]);
            foreach ($st->fetchAll() as $rembourse) {
                // la facture est annulée par un avoir : le chiffre d'affaires suit
                if ($rembourse['facture_id']) {
                    require_once __DIR__ . '/../../data/factures.php';
                    try {
                        factureAvoir($db, (int)$rembourse['facture_id'], (int)$rembourse['user_id']);
                    } catch (RuntimeException $e) {
                        error_log('Avoir du remboursement : ' . $e->getMessage());
                    }
                }
                $db->prepare("UPDATE paiements_seance SET statut = 'rembourse' WHERE id = ?")->execute([$rembourse['id']]);
            }
        }
        $partiel = (int)($charge['amount_refunded'] ?? 0);
        // remboursement arrivé avant le paiement lui-même : Stripe le renverra
        if ($pi !== '' && ($attendu = paySeanceParId($db, (int)($charge['metadata']['paiement_id'] ?? 0))) && in_array($attendu['statut'], ['a_payer', 'annule'], true)
            && (string)$attendu['stripe_compte'] === (string)($evt['account'] ?? '')) {
            webhookFin(500, 'Paiement pas encore reçu');
        }
        if ($pi !== '' && empty($charge['refunded']) && $partiel > 0) {
            $db->prepare("UPDATE paiements_seance SET rembourse_cents = LEAST(?, montant_cents), rembourse_at = NOW()
                WHERE stripe_paiement = ? AND stripe_compte = ? AND statut = 'paye' AND rembourse_cents < ?")
                ->execute([$partiel, $pi, (string)($evt['account'] ?? ''), $partiel]);
        }
        webhookFin(200, 'Remboursement noté');
    }
    webhookFin(200, 'Événement non traité');
} catch (Throwable $e) {
    // 500 : Stripe renverra l'événement plus tard
    webhookFin(500, 'Erreur temporaire');
}
