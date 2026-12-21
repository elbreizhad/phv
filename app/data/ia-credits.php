<?php
/**
 * Crédits IA achetés en plus de ceux de la formule (à l'unité, quantité libre, ou en pack).
 *
 * - Paiement unique par Stripe Checkout sur le compte NaturoVisio (pas Connect).
 * - Une ligne « attente » est créée avec la session ; elle passe « paye » au
 *   retour de Checkout ou par le webhook (une seule fois : UPDATE conditionnel).
 * - Le nombre de crédits et le prix viennent de nos réglages et de notre base,
 *   jamais de ce que renvoie le navigateur.
 * - Les crédits achetés n'expirent pas ; ils servent une fois les crédits du mois épuisés
 *   (ia_mouvements.source = 'achat').
 * Prix réglables dans Administration › IA.
 */
require_once __DIR__ . '/paiements.php';
require_once __DIR__ . '/ia.php';

function syncIaCreditsSchema(PDO $db): array
{
    $db->exec("CREATE TABLE IF NOT EXISTS ia_credits (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        seances INT NOT NULL,
        montant_cts INT NOT NULL,
        session_id VARCHAR(255) NOT NULL,
        mode VARCHAR(4) NOT NULL DEFAULT 'test',
        statut VARCHAR(10) NOT NULL DEFAULT 'attente',
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        paye_at DATETIME NULL,
        UNIQUE KEY uniq_session (session_id),
        KEY idx_user (user_id, statut)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $cols = $db->query("SHOW COLUMNS FROM ia_seances")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('credit', $cols, true)) {
        $db->exec("ALTER TABLE ia_seances ADD COLUMN credit TINYINT NOT NULL DEFAULT 0");
    }
    $cols = $db->query("SHOW COLUMNS FROM ia_credits")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('credits', $cols, true)) {
        // passage aux crédits : une séance achetée valait IA_CREDITS_PAR_SEANCE crédits
        $db->exec("ALTER TABLE ia_credits ADD COLUMN credits INT NULL AFTER seances");
        $db->exec("UPDATE ia_credits SET credits = seances * " . IA_CREDITS_PAR_SEANCE . " WHERE credits IS NULL");
    }
    return ['Crédits IA achetés vérifiés (ia_credits).'];
}

/** Prix d'un crédit à l'unité (€ TTC), minimum de crédits par achat, et le pack (null si pas de pack). */
function iaCreditsTarifs(): array
{
    $cfg = iaConfig();
    $min = max(1, (int)$cfg['credit_min_achat']);
    // Stripe refuse les paiements de moins de 0,50 €
    if ($cfg['credit_prix_eur'] > 0) {
        $min = max($min, (int)ceil(0.5 / $cfg['credit_prix_eur']));
    }
    $pack = ($cfg['credit_pack_credits'] > 1 && $cfg['credit_pack_eur'] >= 0.5) ? [(int)$cfg['credit_pack_credits'], (float)$cfg['credit_pack_eur']] : null;
    return ['prix' => (float)$cfg['credit_prix_eur'], 'min' => $min, 'max' => 5000, 'pack' => $pack];
}

/** Offres proposées : clé => [nombre de crédits, prix en euros] (à l'unité : prix d'un crédit, quantité choisie). */
function iaCreditsOffres(): array
{
    $t = iaCreditsTarifs();
    $offres = [];
    if ($t['prix'] > 0) {
        $offres['unite'] = [1, $t['prix']];
    }
    if ($t['pack']) {
        $offres['pack'] = $t['pack'];
    }
    return $offres;
}

/** L'achat est-il possible ? (Stripe réglé, au moins une offre) */
function iaCreditsDispo(): bool
{
    return payCle() !== null && function_exists('curl_init') && iaCreditsOffres() !== [];
}

function iaFormatEuros(float $e): string
{
    return number_format($e, (floor($e) == $e) ? 0 : 2, ',', ' ') . ' €';
}

/** Page de paiement Stripe pour une offre. @throws RuntimeException */
function iaCreditsCheckout(PDO $db, int $userId, string $offre, int $quantite = 0): string
{
    $offres = iaCreditsOffres();
    if (!isset($offres[$offre]) || !iaCreditsDispo()) {
        throw new RuntimeException("L'achat de crédits n'est pas disponible pour le moment.");
    }
    if ($offre === 'unite') {
        $t = iaCreditsTarifs();
        if ($quantite < $t['min'] || $quantite > $t['max']) {
            throw new RuntimeException("Choisissez entre {$t['min']} et {$t['max']} crédits.");
        }
        $nb = $quantite;
        $cts = (int)round($quantite * $t['prix'] * 100);
    } else {
        [$nb, $prix] = $offres[$offre];
        $cts = (int)round($prix * 100);
    }
    $st = $db->prepare("SELECT email FROM users WHERE id = ?");
    $st->execute([$userId]);
    $email = (string)$st->fetchColumn();
    $donnees = [
        'mode' => 'payment',
        'line_items' => [[
            'quantity' => 1,
            'price_data' => [
                'currency' => 'eur',
                'unit_amount' => $cts,
                'product_data' => ['name' => "$nb crédits IA NaturoVisio"],
            ],
        ]],
        'client_reference_id' => (string)$userId,
        'metadata' => ['nv_credits' => '1', 'user_id' => (string)$userId],
        'locale' => 'fr',
        'success_url' => payUrlAbsolue('abonnement', ['credits' => 'ok']) . '&session={CHECKOUT_SESSION_ID}#ia-credits',
        'cancel_url' => payUrlAbsolue('abonnement', ['credits' => 'annule']) . '#ia-credits',
    ];
    if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $donnees['customer_email'] = $email;
    }
    $s = stripeAppel('POST', '/v1/checkout/sessions', $donnees);
    $url = (string)($s['url'] ?? '');
    $sid = (string)($s['id'] ?? '');
    if (!preg_match('#^https?://#', $url) || $sid === '') {
        throw new RuntimeException("Stripe n'a pas renvoyé de page de paiement.");
    }
    $db->prepare("INSERT INTO ia_credits (user_id, seances, credits, montant_cts, session_id, mode) VALUES (?, 0, ?, ?, ?, ?)")
        ->execute([$userId, $nb, $cts, $sid, payConfig()['mode']]);
    return $url;
}

/** Session Checkout payée : ajoute les crédits (une seule fois). */
function iaCreditsAppliquerSession(PDO $db, array $session): bool
{
    if (($session['mode'] ?? '') !== 'payment' || ($session['metadata']['nv_credits'] ?? '') !== '1'
        || ($session['payment_status'] ?? '') !== 'paid') {
        return false;
    }
    $st = $db->prepare("UPDATE ia_credits SET statut = 'paye', paye_at = NOW()
        WHERE session_id = ? AND user_id = ? AND statut = 'attente'");
    $st->execute([(string)($session['id'] ?? ''), (int)($session['client_reference_id'] ?? 0)]);
    return $st->rowCount() > 0;
}

/** Retour de Checkout : vérifie la session chez Stripe. Renvoie true si les crédits sont (déjà) ajoutés. */
function iaCreditsVerifierSession(PDO $db, int $userId, string $sessionId): bool
{
    if (!preg_match('/^cs_(test|live)_[A-Za-z0-9]{10,200}$/', $sessionId)) {
        return false;
    }
    $s = stripeAppel('GET', '/v1/checkout/sessions/' . rawurlencode($sessionId));
    if ((int)($s['client_reference_id'] ?? 0) !== $userId) {
        return false;
    }
    iaCreditsAppliquerSession($db, $s);
    $st = $db->prepare("SELECT statut FROM ia_credits WHERE session_id = ? AND user_id = ?");
    $st->execute([$sessionId, $userId]);
    return $st->fetchColumn() === 'paye';
}

/** Achats payés du praticien (les plus récents d'abord). */
function iaCreditsHistorique(PDO $db, int $userId): array
{
    try {
        $st = $db->prepare("SELECT COALESCE(credits, seances * " . IA_CREDITS_PAR_SEANCE . ") AS credits, montant_cts, paye_at FROM ia_credits WHERE user_id = ? AND statut = 'paye' ORDER BY paye_at DESC LIMIT 10");
        $st->execute([$userId]);
        return $st->fetchAll();
    } catch (PDOException $e) {
        return [];
    }
}
