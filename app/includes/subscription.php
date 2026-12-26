<?php
/**
 * Statut d'abonnement du praticien : essai via code, ou abonnement payant
 * (packs futurs, paiement à intégrer). Tant qu'aucun des deux n'est actif,
 * l'accès au site est verrouillé sur la page Abonnement (voir index.php).
 * Les administrateurs ne sont jamais soumis à ce verrou.
 */

function getSubscription(int $userId): ?array {
    $stmt = getDB()->prepare(
        "SELECT s.*, p.nom AS plan_nom, p.prix_mensuel
         FROM subscriptions s
         LEFT JOIN subscription_plans p ON p.id = s.plan_id
         WHERE s.user_id = ?"
    );
    $stmt->execute([$userId]);
    $sub = $stmt->fetch();
    return $sub ?: null;
}

function hasActiveSubscription(int $userId): bool {
    $sub = getSubscription($userId);
    if (!$sub || !in_array($sub['statut'], ['essai', 'actif'], true)) {
        return false;
    }
    if ($sub['date_fin'] !== null && $sub['date_fin'] < date('Y-m-d')) {
        // Expiration passée : on fige le statut pour que l'historique soit clair.
        getDB()->prepare("UPDATE subscriptions SET statut = 'expire' WHERE user_id = ?")->execute([$userId]);
        return false;
    }
    return true;
}

/** Ce compte n'a-t-il jamais eu d'essai ni d'abonnement ? */
function abonnementJamais(int $userId): bool {
    $sub = getSubscription($userId);
    return !$sub || $sub['statut'] === 'aucun';
}

/** Un essai offert remplace un abonnement Stripe terminé : ses restes ne comptent plus (la fiche client Stripe est gardée). */
function abonnementOublierStripe(int $userId): void {
    try {
        getDB()->prepare("UPDATE subscriptions SET stripe_abonnement = NULL, stripe_statut = NULL, prochain_prelevement = NULL, fin_programmee = 0 WHERE user_id = ?")->execute([$userId]);
    } catch (PDOException $e) {
        // colonnes créées à la prochaine mise à niveau
    }
}

/** Code (ou lien) d'essai, quel que soit son état ; null s'il n'existe pas. */
function essaiLire(string $code): ?array {
    $code = strtoupper(trim($code));
    if ($code === '' || strlen($code) > 50) {
        return null;
    }
    $stmt = getDB()->prepare("SELECT * FROM trial_codes WHERE code = ?");
    $stmt->execute([$code]);
    return $stmt->fetch() ?: null;
}

/** Ce qui empêche d'utiliser ce code (null = utilisable). */
function essaiRefus(?array $essai): ?string {
    if (!$essai || !(int) $essai['actif']) {
        return 'Cet essai n\'est pas valable : vérifiez le lien ou le code, ou écrivez-nous.';
    }
    if ((int) $essai['usage_count'] >= (int) $essai['usage_max']) {
        return 'Cet essai a déjà été utilisé.';
    }
    if ($essai['expires_at'] !== null && $essai['expires_at'] < date('Y-m-d')) {
        return 'Cet essai a expiré le ' . formatDate($essai['expires_at']) . '.';
    }
    return null;
}

/** Formule offerte par le code ('' : anciens codes, la formule du compte ne change pas). */
function essaiFormule(array $essai): string {
    require_once __DIR__ . '/../data/formules.php';
    $f = (string) ($essai['formule'] ?? '');
    return isset(formulesListe()[$f]) ? $f : '';
}

/** Lien à envoyer au praticien. */
function essaiLien(string $code): string {
    require_once __DIR__ . '/../data/comptes.php';
    return compteUrlBase() . '/index.php?page=inscription&essai=' . rawurlencode($code);
}

/** Le lien d'essai suivi pendant cette visite, s'il est encore utilisable. */
function essaiEnAttente(): ?array {
    $essai = essaiLire((string) ($_SESSION['essai_code'] ?? ''));
    return essaiRefus($essai) === null ? $essai : null;
}

/** Pourquoi ce compte ne peut pas prendre d'essai maintenant (null = il peut). */
function essaiCompteRefus(int $userId): ?string {
    $sub = getSubscription($userId);
    if ($sub && in_array($sub['stripe_statut'] ?? '', ['trialing', 'active', 'past_due'], true) && !empty($sub['stripe_abonnement'])) {
        return 'Vous avez déjà un abonnement en cours : l\'essai offert ne s\'y ajoute pas.';
    }
    if ($sub && $sub['statut'] === 'actif' && hasActiveSubscription($userId)) {
        return 'Votre accès est déjà actif : vous n\'avez pas besoin de cet essai.';
    }
    return null;
}

function redeemTrialCode(int $userId, string $code): array {
    $non = fn(string $m): array => ['success' => false, 'message' => $m];
    $code = strtoupper(trim($code));
    if ($code === '') {
        return $non('Merci de saisir un code.');
    }
    $essai = essaiLire($code);
    $sub = getSubscription($userId);
    if ($essai && $sub && $sub['source'] === 'code:' . $essai['code']) {
        return $non('Vous avez déjà utilisé cet essai.');
    }
    $refus = essaiRefus($essai) ?? essaiCompteRefus($userId);
    if ($refus !== null) {
        return $non($refus);
    }
    $code = $essai['code'];
    $dateFin = date('Y-m-d', strtotime('+' . (int) $essai['duree_jours'] . ' days'));
    if ($sub && $sub['statut'] === 'essai' && $sub['date_fin'] !== null && $sub['date_fin'] >= $dateFin) {
        return $non('Votre essai en cours va déjà jusqu\'au ' . formatDate($sub['date_fin']) . ' : gardez celui-ci pour plus tard.');
    }

    require_once __DIR__ . '/../data/abonnements.php';
    $db = getDB();
    $seul = !$db->inTransaction(); // l'inscription crée le compte et l'essai ensemble
    if ($seul) {
        $db->beginTransaction();
    }
    try {
        // La place est prise en une seule requête : deux personnes ne peuvent pas prendre la dernière
        $prise = $db->prepare("UPDATE trial_codes SET usage_count = usage_count + 1
            WHERE id = ? AND actif = 1 AND usage_count < usage_max AND (expires_at IS NULL OR expires_at >= ?)");
        $prise->execute([$essai['id'], date('Y-m-d')]);
        if ($prise->rowCount() !== 1) {
            if ($seul) {
                $db->rollBack();
            }
            return $non('Cet essai a déjà été utilisé.');
        }
        $formule = essaiFormule($essai);
        aboMaj($db, $userId, ['statut' => 'essai', 'plan_id' => null, 'date_debut' => date('Y-m-d'), 'date_fin' => $dateFin,
            'source' => 'code:' . $code, 'essai_utilise' => 1] + ($formule !== '' ? ['formule' => $formule] : []));
        abonnementOublierStripe($userId);
        if ($formule !== '') {
            formuleEnregistrer($db, $userId, $formule);
        }
        if ($seul) {
            $db->commit();
        }
    } catch (Throwable $e) {
        if ($seul && $db->inTransaction()) {
            $db->rollBack();
        }
        throw $e;
    }
    unset($_SESSION['essai_code']);

    return ['success' => true, 'message' => "Votre essai est ouvert jusqu'au " . formatDate($dateFin) . '.'];
}

/**
 * Nouveau code d'essai, à envoyer sous forme de lien.
 * $d : duree_jours, usage_max, expires_at, formule, prenom, email.
 */
function essaiCreer(int $createdBy, array $d): int {
    $db = getDB();
    $lettres = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789'; // sans 0, O, 1, I, L : faciles à confondre
    do {
        $code = '';
        for ($i = 0; $i < 10; $i++) {
            $code .= $lettres[random_int(0, strlen($lettres) - 1)];
        }
    } while (essaiLire($code));

    $db->prepare("INSERT INTO trial_codes (code, duree_jours, usage_max, expires_at, formule, invite_prenom, invite_email, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)")
        ->execute([$code, $d['duree_jours'], $d['usage_max'], $d['expires_at'], $d['formule'], $d['prenom'] ?: null, $d['email'] ?: null, $createdBy]);
    return (int) $db->lastInsertId();
}

/** Message prêt à envoyer avec le lien (modifiable avant l'envoi). */
function essaiMessage(array $essai): string {
    $formule = essaiFormule($essai);
    $jours = (int) $essai['duree_jours'];
    $contenu = $formule === 'essentiel' ? 'dossiers clients, agenda, programmes d\'hygiène vitale et factures au même endroit'
        : 'dossiers clients, agenda, visio, programmes d\'hygiène vitale et factures au même endroit';
    $seul = (int) $essai['usage_max'] === 1;
    return 'Bonjour' . (!empty($essai['invite_prenom']) ? ' ' . $essai['invite_prenom'] : '') . ",\n\n"
        . "Voici votre accès d'essai à " . APP_NAME . ", l'appli des naturopathes : $contenu.\n\n"
        . "$jours jour" . ($jours > 1 ? 's' : '') . " offert" . ($jours > 1 ? 's' : '') . ($formule !== '' ? ', formule ' . formulesListe()[$formule] : '')
        . ". Pas de carte bancaire, rien n'est prélevé à la fin.\n\n"
        . essaiLien($essai['code']) . "\n\n"
        . ($seul ? 'Ce lien est personnel' . ($essai['expires_at'] ? ' et reste valable jusqu\'au ' . formatDate($essai['expires_at']) : '') . '. ' : ($essai['expires_at'] ? 'Lien valable jusqu\'au ' . formatDate($essai['expires_at']) . '. ' : ''))
        . "Pour découvrir l'appli, commencez avec un client inventé plutôt qu'un vrai dossier.\n\n"
        . 'Une question ? Répondez simplement à ce message.';
}
