<?php
/**
 * Séances IA supplémentaires, achetées quand le quota du mois est atteint.
 *
 * - Paiement unique par Stripe Checkout sur le compte NaturoVisio (pas Connect).
 * - Une ligne « attente » est créée avec la session ; elle passe « paye » au
 *   retour de Checkout ou par le webhook (une seule fois : UPDATE conditionnel).
 * - Le nombre de séances vient de notre base, jamais de ce que renvoie le navigateur.
 * - Les séances achetées n'expirent pas ; elles servent une fois le quota du mois épuisé
 *   (ia_seances.credit = 1 pour chaque séance prise sur ces crédits).
 * Prix réglables dans Administration › IA.
 */
require_once __DIR__ . '/paiements.php';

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
    return ['Séances IA supplémentaires vérifiées (ia_credits).'];
}

/** Offres proposées : clé => [nombre de séances, prix en euros]. */
function iaCreditsOffres(): array
{
    $cfg = iaConfig();
    $offres = [];
    if ($cfg['credit_unite_eur'] > 0) {
        $offres['unite'] = [1, $cfg['credit_unite_eur']];
    }
    if ($cfg['credit_pack_nb'] > 1 && $cfg['credit_pack_eur'] > 0) {
        $offres['pack'] = [$cfg['credit_pack_nb'], $cfg['credit_pack_eur']];
    }
    return $offres;
}

/** L'achat est-il possible ? (Stripe réglé, au moins une offre) */
function iaCreditsDispo(): bool
{
    return payCle() !== null && function_exists('curl_init') && iaCreditsOffres() !== [];
}

/** Séances achetées et pas encore utilisées. */
function iaCreditsRestants(PDO $db, int $userId): int
{
    try {
        $st = $db->prepare("SELECT COALESCE(SUM(seances), 0) FROM ia_credits WHERE user_id = ? AND statut = 'paye'");
        $st->execute([$userId]);
        $achetees = (int)$st->fetchColumn();
        if ($achetees === 0) {
            return 0;
        }
        $st = $db->prepare("SELECT COUNT(*) FROM ia_seances WHERE user_id = ? AND credit = 1");
        $st->execute([$userId]);
        return max(0, $achetees - (int)$st->fetchColumn());
    } catch (PDOException $e) {
        return 0; // tables pas encore créées
    }
}

function iaFormatEuros(float $e): string
{
    return number_format($e, (floor($e) == $e) ? 0 : 2, ',', ' ') . ' €';
}

/** Page de paiement Stripe pour une offre. @throws RuntimeException */
function iaCreditsCheckout(PDO $db, int $userId, string $offre): string
{
    $offres = iaCreditsOffres();
    if (!isset($offres[$offre]) || !iaCreditsDispo()) {
        throw new RuntimeException("L'achat de séances n'est pas disponible pour le moment.");
    }
    [$nb, $prix] = $offres[$offre];
    $cts = (int)round($prix * 100);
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
                'product_data' => ['name' => $nb > 1 ? "$nb séances avec l'assistant IA" : "1 séance avec l'assistant IA"],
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
    $db->prepare("INSERT INTO ia_credits (user_id, seances, montant_cts, session_id, mode) VALUES (?, ?, ?, ?, ?)")
        ->execute([$userId, $nb, $cts, $sid, payConfig()['mode']]);
    return $url;
}

/** Session Checkout payée : crédite les séances (une seule fois). */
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

/** Retour de Checkout : vérifie la session chez Stripe. Renvoie true si les séances sont (déjà) créditées. */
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
        $st = $db->prepare("SELECT seances, montant_cts, paye_at FROM ia_credits WHERE user_id = ? AND statut = 'paye' ORDER BY paye_at DESC LIMIT 10");
        $st->execute([$userId]);
        return $st->fetchAll();
    } catch (PDOException $e) {
        return [];
    }
}
