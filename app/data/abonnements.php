<?php
/**
 * Abonnements des praticiens à NaturoVisio (Essentiel / Pro / Premium),
 * prélevés automatiquement par Stripe Billing sur le compte Stripe de la
 * plateforme (pas sur les comptes connectés des praticiens).
 *
 * - Réglages (Administration > Abonnements) dans config/abonnements.php :
 *   ouverture des inscriptions, formules proposées, essai gratuit, prix
 *   Stripe de chaque formule, secret du webhook « Votre compte ».
 *   Fichier hors de Git et refusé par le serveur web.
 * - Inscription publique : page « inscription » (création du compte puis
 *   Stripe Checkout en mode abonnement).
 * - Le praticien gère carte, formule, factures et résiliation sur l'espace
 *   client Stripe (billing portal).
 * - Le webhook (customer.subscription.*, checkout.session.completed) tient à
 *   jour la table subscriptions et la formule du praticien.
 */
require_once __DIR__ . '/paiements.php';
require_once __DIR__ . '/formules.php';

function aboPeriodicites(): array
{
    return ['mensuel' => 'Mensuel', 'annuel' => 'Annuel'];
}

/** Prix affichés par défaut (page publique /praticiens), en euros TTC. */
function aboPrixParDefaut(): array
{
    return [
        'essentiel' => ['mensuel' => 19, 'annuel' => 190],
        'pro'       => ['mensuel' => 35, 'annuel' => 350],
        'premium'   => ['mensuel' => 59, 'annuel' => 590],
    ];
}

function aboReglagesDefaut(): array
{
    $vide = ['essentiel' => ['mensuel' => '', 'annuel' => ''], 'pro' => ['mensuel' => '', 'annuel' => ''], 'premium' => ['mensuel' => '', 'annuel' => '']];
    return [
        'inscription_ouverte' => false,
        'formules' => ['essentiel', 'pro', 'premium'],
        'formule_conseillee' => 'pro',
        'periodicites' => ['mensuel', 'annuel'],
        'essai_jours' => 30,
        'carte_a_l_essai' => true,      // carte demandée dès l'inscription (prélevée à la fin de l'essai)
        'url_conditions' => '',
        'message_accueil' => '',
        'prix_test' => $vide,           // identifiants price_… par formule et périodicité
        'prix_reel' => $vide,
        'montants' => [],               // price_… => [centimes, intervalle] (relu chez Stripe à l'enregistrement)
        'webhook_compte_test' => '',    // secret du webhook « Votre compte »
        'webhook_compte_reel' => '',
    ];
}

function aboConfig(bool $relire = false): array
{
    static $cache = null;
    if ($cache !== null && !$relire) {
        return $cache;
    }
    $def = aboReglagesDefaut();
    $cfg = $def;
    $fichier = __DIR__ . '/../config/abonnements.php';
    if (is_file($fichier)) {
        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($fichier, true);
        }
        $lu = (static fn() => include $fichier)();
        if (is_array($lu)) {
            $cfg = array_merge($cfg, array_intersect_key($lu, $cfg));
        }
    }
    $formules = array_keys(formulesListe());
    $cfg['inscription_ouverte'] = (bool)$cfg['inscription_ouverte'];
    $cfg['carte_a_l_essai'] = (bool)$cfg['carte_a_l_essai'];
    $cfg['formules'] = array_values(array_intersect($formules, (array)$cfg['formules']));
    $cfg['formule_conseillee'] = in_array($cfg['formule_conseillee'], $formules, true) ? $cfg['formule_conseillee'] : 'pro';
    $cfg['periodicites'] = array_values(array_intersect(array_keys(aboPeriodicites()), (array)$cfg['periodicites'])) ?: ['mensuel'];
    $cfg['essai_jours'] = min(90, max(0, (int)$cfg['essai_jours']));
    $cfg['url_conditions'] = preg_match('#^https://#', (string)$cfg['url_conditions']) ? (string)$cfg['url_conditions'] : '';
    $cfg['message_accueil'] = mb_substr(trim((string)$cfg['message_accueil']), 0, 600);
    foreach (['prix_test', 'prix_reel'] as $k) {
        $p = $def[$k];
        foreach ($p as $f => $per) {
            foreach ($per as $pp => $_) {
                $v = (string)($cfg[$k][$f][$pp] ?? '');
                $p[$f][$pp] = preg_match('/^price_[A-Za-z0-9]{6,80}$/', $v) ? $v : '';
            }
        }
        $cfg[$k] = $p;
    }
    $cfg['montants'] = is_array($cfg['montants']) ? $cfg['montants'] : [];
    foreach (['webhook_compte_test', 'webhook_compte_reel'] as $k) {
        $cfg[$k] = trim((string)$cfg[$k]);
    }
    return $cache = $cfg;
}

/** @throws RuntimeException */
function aboEnregistrerConfig(array $cfg): void
{
    $cfg = array_merge(aboReglagesDefaut(), array_intersect_key($cfg, aboReglagesDefaut()));
    $dossier = __DIR__ . '/../config';
    $fichier = $dossier . '/abonnements.php';
    $contenu = "<?php\n// Réglages des abonnements (Administration > Abonnements). Ne jamais mettre ce fichier dans Git.\nreturn " . var_export($cfg, true) . ";\n";
    $tmp = $dossier . '/abonnements.php.tmp' . bin2hex(random_bytes(4));
    if (!is_writable($dossier) || file_put_contents($tmp, $contenu, LOCK_EX) === false || !rename($tmp, $fichier)) {
        @unlink($tmp);
        throw new RuntimeException("Impossible d'écrire config/abonnements.php sur le serveur (droits du dossier config/).");
    }
    @chmod($fichier, 0640);
    aboConfig(true);
}

/** Identifiant du prix Stripe d'une formule dans le mode en cours ('' = non réglé). */
function aboPrix(string $formule, string $periodicite): string
{
    return (string)(aboConfig()['prix_' . payConfig()['mode']][$formule][$periodicite] ?? '') ?: '';
}

/** Formule et périodicité correspondant à un prix Stripe (mode en cours). */
function aboFormuleDuPrix(string $prixId): ?array
{
    foreach (aboConfig()['prix_' . payConfig()['mode']] as $f => $per) {
        foreach ($per as $p => $id) {
            if ($id !== '' && $id === $prixId) {
                return [$f, $p];
            }
        }
    }
    return null;
}

/** Montant affiché d'une formule (euros), relu chez Stripe si possible. */
function aboMontant(string $formule, string $periodicite): ?float
{
    $id = aboPrix($formule, $periodicite);
    $m = aboConfig()['montants'][$id] ?? null;
    if ($id !== '' && is_array($m) && isset($m[0])) {
        return $m[0] / 100;
    }
    return aboPrixParDefaut()[$formule][$periodicite] ?? null;
}

/** Stripe Billing utilisable : clé du mode en cours et au moins un prix réglé. */
function aboStripePret(): bool
{
    if (payCle() === null || !function_exists('curl_init')) {
        return false;
    }
    foreach (aboConfig()['prix_' . payConfig()['mode']] as $per) {
        foreach ($per as $id) {
            if ($id !== '') {
                return true;
            }
        }
    }
    return false;
}

/** Formules réellement proposées (ouvertes ET avec un prix, ou sans Stripe : essai seul). */
function aboFormulesProposees(): array
{
    $cfg = aboConfig();
    $out = [];
    foreach ($cfg['formules'] as $f) {
        foreach ($cfg['periodicites'] as $p) {
            if (!aboStripePret() || aboPrix($f, $p) !== '') {
                $out[$f][] = $p;
            }
        }
    }
    return $out;
}

/* ------------------------------------------------------------------ */
/* Base de données                                                    */
/* ------------------------------------------------------------------ */

function syncAbonnementsSchema(PDO $db): array
{
    if (!$db->query("SHOW TABLES LIKE 'subscriptions'")->fetch()) {
        return ['Abonnements Stripe : table subscriptions absente, relancez le déploiement.'];
    }
    $cols = $db->query("SHOW COLUMNS FROM subscriptions")->fetchAll(PDO::FETCH_COLUMN);
    $ajouts = [
        'formule' => "VARCHAR(10) NULL",
        'periodicite' => "VARCHAR(10) NULL",
        'stripe_mode' => "VARCHAR(5) NULL",
        'stripe_client' => "VARCHAR(64) NULL",
        'stripe_abonnement' => "VARCHAR(64) NULL",
        'stripe_statut' => "VARCHAR(30) NULL",
        'prochain_prelevement' => "DATE NULL",
        'fin_programmee' => "TINYINT(1) NOT NULL DEFAULT 0",
        'essai_utilise' => "TINYINT(1) NOT NULL DEFAULT 0",
        'stripe_session' => "VARCHAR(255) NULL",
    ];
    $log = [];
    foreach ($ajouts as $col => $def) {
        if (!in_array($col, $cols, true)) {
            $db->exec("ALTER TABLE subscriptions ADD COLUMN $col $def");
            $log[] = "Colonne subscriptions.$col ajoutée.";
        }
    }
    $idx = $db->query("SHOW INDEX FROM subscriptions WHERE Key_name = 'idx_stripe_abonnement'")->fetch();
    if (!$idx) {
        $db->exec("ALTER TABLE subscriptions ADD INDEX idx_stripe_abonnement (stripe_abonnement)");
    }
    // Liens d'essai : formule offerte et destinataire
    if ($db->query("SHOW TABLES LIKE 'trial_codes'")->fetch()) {
        $colsEssai = $db->query("SHOW COLUMNS FROM trial_codes")->fetchAll(PDO::FETCH_COLUMN);
        foreach (['formule' => 'VARCHAR(10) NULL', 'invite_prenom' => 'VARCHAR(100) NULL', 'invite_email' => 'VARCHAR(190) NULL', 'envoye_at' => 'DATETIME NULL'] as $col => $def) {
            if (!in_array($col, $colsEssai, true)) {
                $db->exec("ALTER TABLE trial_codes ADD COLUMN $col $def");
                $log[] = "Colonne trial_codes.$col ajoutée.";
            }
        }
    }
    $log[] = 'Abonnements Stripe vérifiés (colonnes de subscriptions).';
    return $log;
}

function aboLigne(PDO $db, int $userId): ?array
{
    $st = $db->prepare("SELECT * FROM subscriptions WHERE user_id = ?");
    $st->execute([$userId]);
    return $st->fetch() ?: null;
}

function aboMaj(PDO $db, int $userId, array $champs): void
{
    if (!aboLigne($db, $userId)) {
        $db->prepare("INSERT INTO subscriptions (user_id, statut) VALUES (?, 'aucun')")->execute([$userId]);
    }
    $sets = [];
    $vals = [];
    foreach ($champs as $k => $v) {
        $sets[] = "`$k` = ?";
        $vals[] = $v;
    }
    $vals[] = $userId;
    $db->prepare("UPDATE subscriptions SET " . implode(', ', $sets) . " WHERE user_id = ?")->execute($vals);
}

/** L'abonnement est-il géré par Stripe dans le mode en cours ? */
function aboGereParStripe(?array $ligne): bool
{
    return $ligne && !empty($ligne['stripe_abonnement']) && ($ligne['stripe_mode'] ?? '') === payConfig()['mode'];
}

/* ------------------------------------------------------------------ */
/* Stripe Billing                                                     */
/* ------------------------------------------------------------------ */

/**
 * Page de paiement Stripe (Checkout, mode abonnement) pour une formule.
 * Essai gratuit seulement à la première souscription.
 * @throws RuntimeException
 */
function aboCheckout(PDO $db, int $userId, string $formule, string $periodicite): string
{
    $cfg = aboConfig();
    if (!in_array($formule, $cfg['formules'], true) || !in_array($periodicite, $cfg['periodicites'], true)) {
        throw new RuntimeException('Cette formule n\'est pas proposée.');
    }
    $prix = aboPrix($formule, $periodicite);
    if ($prix === '') {
        throw new RuntimeException('Le prix de cette formule n\'est pas encore réglé (Administration > Abonnements).');
    }
    $ligne = aboLigne($db, $userId);
    if (aboGereParStripe($ligne) && in_array($ligne['stripe_statut'], ['trialing', 'active', 'past_due'], true)) {
        throw new RuntimeException('Vous avez déjà un abonnement : changez de formule depuis « Gérer mon abonnement ».');
    }
    // page de souscription restée ouverte dans un autre onglet : fermée, pour ne pas souscrire deux fois
    if ($ligne && !empty($ligne['stripe_session'])) {
        try {
            stripeAppel('POST', '/v1/checkout/sessions/' . rawurlencode($ligne['stripe_session']) . '/expire');
        } catch (RuntimeException $e) {
            $souscrit = false;
            try {
                $souscrit = aboVerifierSession($db, $userId, (string)$ligne['stripe_session']);
            } catch (RuntimeException $e2) {
                // page inconnue ou déjà fermée
            }
            $ligne = aboLigne($db, $userId);
            if ($souscrit && in_array($ligne['stripe_statut'] ?? '', ['trialing', 'active', 'past_due'], true)) {
                throw new RuntimeException('Votre abonnement vient d\'être activé : inutile d\'en prendre un second.');
            }
        }
    }
    $st = $db->prepare("SELECT email, prenom, nom FROM users WHERE id = ?");
    $st->execute([$userId]);
    $u = $st->fetch() ?: [];

    $mode = payConfig()['mode'];
    $donnees = [
        'mode' => 'subscription',
        'line_items' => [['price' => $prix, 'quantity' => 1]],
        'client_reference_id' => (string)$userId,
        'metadata' => ['nv_abonnement' => '1', 'user_id' => (string)$userId, 'formule' => $formule],
        'subscription_data' => ['metadata' => ['nv_abonnement' => '1', 'user_id' => (string)$userId, 'formule' => $formule]],
        'allow_promotion_codes' => 'true',
        'locale' => 'fr',
        'success_url' => payUrlAbsolue('abonnement', ['stripe' => 'ok']) . '&session={CHECKOUT_SESSION_ID}',
        'cancel_url' => payUrlAbsolue('abonnement', ['stripe' => 'annule']),
    ];
    if ($ligne && !empty($ligne['stripe_client']) && ($ligne['stripe_mode'] ?? '') === $mode) {
        $donnees['customer'] = $ligne['stripe_client'];
    } elseif (!empty($u['email']) && filter_var($u['email'], FILTER_VALIDATE_EMAIL)) {
        $donnees['customer_email'] = $u['email'];
    }
    $essai = $cfg['essai_jours'] > 0 && !($ligne && (int)$ligne['essai_utilise'] === 1);
    if ($essai) {
        $donnees['subscription_data']['trial_period_days'] = $cfg['essai_jours'];
        if (!$cfg['carte_a_l_essai']) {
            // essai sans carte : si aucune carte n'est ajoutée avant la fin, l'abonnement s'arrête
            $donnees['payment_method_collection'] = 'if_required';
            $donnees['subscription_data']['trial_settings'] = ['end_behavior' => ['missing_payment_method' => 'cancel']];
        }
    }
    $s = stripeAppel('POST', '/v1/checkout/sessions', $donnees);
    $url = (string)($s['url'] ?? '');
    if (!preg_match('#^https?://#', $url)) {
        throw new RuntimeException('Stripe n\'a pas renvoyé de page de paiement.');
    }
    aboMaj($db, $userId, ['formule' => $formule, 'periodicite' => $periodicite, 'stripe_session' => preg_match('/^cs_[A-Za-z0-9_]{8,200}$/', (string)($s['id'] ?? '')) ? $s['id'] : null]);
    return $url;
}

/**
 * Espace client Stripe (carte, formule, factures, résiliation).
 * $but ouvre directement un écran : 'carte', 'formule' ou 'resilier'. S'il
 * n'est pas activé dans Stripe, l'accueil de l'espace client s'ouvre.
 * @throws RuntimeException
 */
function aboPortail(PDO $db, int $userId, string $but = ''): string
{
    $ligne = aboLigne($db, $userId);
    if (!$ligne || empty($ligne['stripe_client']) || ($ligne['stripe_mode'] ?? '') !== payConfig()['mode']) {
        throw new RuntimeException('Aucun abonnement Stripe pour ce compte.');
    }
    $demande = [
        'customer' => $ligne['stripe_client'],
        'return_url' => payUrlAbsolue('abonnement'),
        'locale' => 'fr',
    ];
    $abo = (string)($ligne['stripe_abonnement'] ?? '');
    $ecran = match (true) {
        $but === 'carte' => ['type' => 'payment_method_update'],
        $but === 'formule' && $abo !== '' => ['type' => 'subscription_update', 'subscription_update' => ['subscription' => $abo]],
        $but === 'resilier' && $abo !== '' => ['type' => 'subscription_cancel', 'subscription_cancel' => ['subscription' => $abo]],
        default => null,
    };
    try {
        $s = stripeAppel('POST', '/v1/billing_portal/sessions', $demande + ($ecran ? ['flow_data' => $ecran] : []));
    } catch (RuntimeException $e) {
        if (!$ecran) {
            throw $e;
        }
        $s = stripeAppel('POST', '/v1/billing_portal/sessions', $demande);
    }
    $url = (string)($s['url'] ?? '');
    if (!preg_match('#^https?://#', $url)) {
        throw new RuntimeException('Stripe n\'a pas ouvert l\'espace client.');
    }
    return $url;
}

/**
 * Applique un objet Subscription de Stripe au praticien :
 * statut d'accès, formule, prochaine échéance.
 */
function aboAppliquerAbonnement(PDO $db, array $sub, ?int $userId = null): bool
{
    $subId = (string)($sub['id'] ?? '');
    if (!preg_match('/^sub_[A-Za-z0-9]{6,80}$/', $subId)) {
        return false;
    }
    if (!$userId) {
        $st = $db->prepare("SELECT user_id FROM subscriptions WHERE stripe_abonnement = ?");
        $st->execute([$subId]);
        $userId = (int)$st->fetchColumn();
    }
    if (!$userId) {
        $userId = (int)($sub['metadata']['user_id'] ?? 0);
        if (($sub['metadata']['nv_abonnement'] ?? '') !== '1') {
            return false;
        }
    }
    $st = $db->prepare("SELECT id FROM users WHERE id = ?");
    $st->execute([$userId]);
    if (!$st->fetchColumn()) {
        return false;
    }
    $ligne = aboLigne($db, $userId);
    // un ancien abonnement (remplacé) ne doit pas écraser le nouveau
    if ($ligne && !empty($ligne['stripe_abonnement']) && $ligne['stripe_abonnement'] !== $subId
        && ($ligne['stripe_mode'] ?? '') === payConfig()['mode']
        && in_array($ligne['stripe_statut'], ['trialing', 'active', 'past_due'], true)
        && !in_array((string)($sub['status'] ?? ''), ['trialing', 'active', 'past_due'], true)) {
        return true;
    }

    $statutStripe = (string)($sub['status'] ?? '');
    // pause depuis le portail client : l'abonnement reste « active » chez Stripe mais n'est plus facturé
    if (!empty($sub['pause_collection']) && in_array($statutStripe, ['active', 'past_due', 'trialing'], true)) {
        $statutStripe = 'paused';
    }
    $statut = match ($statutStripe) {
        'trialing' => 'essai',
        'active', 'past_due' => 'actif',
        'canceled' => 'annule',
        'unpaid', 'incomplete_expired', 'paused' => 'expire',
        default => 'aucun',            // incomplete : paiement pas encore confirmé
    };
    $prixId = (string)($sub['items']['data'][0]['price']['id'] ?? '');
    $fp = $prixId !== '' ? aboFormuleDuPrix($prixId) : null;
    $finPeriode = (int)($sub['items']['data'][0]['current_period_end'] ?? $sub['current_period_end'] ?? 0);
    $finEssai = (int)($sub['trial_end'] ?? 0);
    $prochain = $statutStripe === 'trialing' && $finEssai ? $finEssai : $finPeriode;

    $champs = [
        'statut' => $statut,
        'plan_id' => null,
        'date_fin' => null,                         // l'accès suit Stripe, pas une date locale
        'source' => 'stripe',
        'stripe_mode' => payConfig()['mode'],
        'stripe_abonnement' => $subId,
        'stripe_statut' => mb_substr($statutStripe, 0, 30),
        'prochain_prelevement' => $prochain ? date('Y-m-d', $prochain) : null,
        'fin_programmee' => !empty($sub['cancel_at_period_end']) || !empty($sub['cancel_at']) ? 1 : 0,
    ];
    if (!empty($sub['customer']) && is_string($sub['customer'])) {
        $champs['stripe_client'] = $sub['customer'];
    }
    if ($finEssai) {
        $champs['essai_utilise'] = 1;
    }
    if (!$ligne || empty($ligne['date_debut'])) {
        $champs['date_debut'] = date('Y-m-d', (int)($sub['start_date'] ?? time()) ?: time());
    }
    if ($fp) {
        $champs['formule'] = $fp[0];
        $champs['periodicite'] = $fp[1];
    }
    aboMaj($db, $userId, $champs);
    // la formule ne change que si l'abonnement donne accès (une résiliation coupe l'accès, pas la formule)
    if ($fp && in_array($statut, ['essai', 'actif'], true)) {
        formuleEnregistrer($db, $userId, $fp[0]);
    }
    return true;
}

/** Session Checkout terminée : rattache le client et l'abonnement. */
function aboAppliquerSession(PDO $db, array $session): bool
{
    if (($session['mode'] ?? '') !== 'subscription' || ($session['metadata']['nv_abonnement'] ?? '') !== '1') {
        return false;
    }
    $userId = (int)($session['client_reference_id'] ?? 0);
    if ($userId <= 0) {
        return false;
    }
    $sub = $session['subscription'] ?? null;
    if (is_string($sub) && $sub !== '') {
        $sub = stripeAppel('GET', '/v1/subscriptions/' . rawurlencode($sub));
    }
    if (!is_array($sub)) {
        return false;
    }
    if (!empty($session['customer']) && is_string($session['customer'])) {
        aboMaj($db, $userId, ['stripe_client' => $session['customer'], 'stripe_mode' => payConfig()['mode']]);
    }
    return aboAppliquerAbonnement($db, $sub, $userId);
}

/** Retour de Checkout : on n'attend pas le webhook pour ouvrir l'accès. */
function aboVerifierSession(PDO $db, int $userId, string $sessionId): bool
{
    if (!preg_match('/^cs_(test|live)_[A-Za-z0-9]{10,200}$/', $sessionId)) {
        return false;
    }
    $s = stripeAppel('GET', '/v1/checkout/sessions/' . rawurlencode($sessionId), ['expand' => ['subscription']]);
    if ((int)($s['client_reference_id'] ?? 0) !== $userId) {
        return false;
    }
    return aboAppliquerSession($db, $s);
}

/** Relit l'abonnement chez Stripe (bouton « Actualiser », retour du portail). */
function aboActualiser(PDO $db, int $userId): bool
{
    $ligne = aboLigne($db, $userId);
    if (!aboGereParStripe($ligne)) {
        return false;
    }
    $sub = stripeAppel('GET', '/v1/subscriptions/' . rawurlencode($ligne['stripe_abonnement']));
    return aboAppliquerAbonnement($db, $sub, $userId);
}

/**
 * Pied du menu : l'abonnement en une ligne, et de quoi le gérer.
 * Renvoie formule, ligne (sous le nom), etiquette, alerte (bool), phrase,
 * credits (null : pas de jauge, sinon reste / mois / achetes),
 * bouton (null ou une action, toujours visible) et actions [[libellé, lien] ou
 * [libellé, null, écran de l'espace client Stripe], …].
 */
function aboPiedMenu(PDO $db, int $userId): array
{
    if (isAdmin()) {
        return ['formule' => 'Administrateur', 'ligne' => 'Administrateur · accès complet', 'etiquette' => '', 'alerte' => false,
            'phrase' => 'Aucun abonnement : votre compte gère la plateforme.', 'credits' => null, 'bouton' => null,
            'actions' => [['Comptes des praticiens', url('admin-users')], ['Réglages des abonnements', url('admin-abonnements')]]];
    }
    $mois = ['', 'janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];
    $court = static function (?string $d) use ($mois): string {
        $t = $d ? strtotime($d) : false;
        return $t ? date('j', $t) . ' ' . $mois[(int)date('n', $t)] . (date('Y', $t) !== date('Y') && $t > strtotime('+10 months') ? ' ' . date('Y', $t) : '') : '';
    };
    $actif = hasActiveSubscription($userId); // d'abord : fige le statut s'il vient d'expirer
    $sub = getSubscription($userId);
    $stripe = aboGereParStripe($sub);
    $client = $sub && !empty($sub['stripe_client']) && ($sub['stripe_mode'] ?? '') === payConfig()['mode'];
    $etat = $stripe ? (string)$sub['stripe_statut'] : '';
    $page = url('abonnement');
    $nom = formulesListe()[formuleDe($userId)] ?? '';
    $r = ['formule' => $nom, 'etiquette' => 'Actif', 'alerte' => false, 'credits' => null, 'bouton' => null];

    if (!$actif) {
        $jamais = !$sub || $sub['statut'] === 'aucun';
        $attente = $etat === 'incomplete';
        $choisir = [$attente ? 'Voir mon abonnement' : 'Choisir une formule', $page];
        return ['formule' => $jamais ? 'Sans abonnement' : 'Lecture seule', 'etiquette' => $attente ? 'À confirmer' : ($jamais ? '' : 'Terminé'), 'alerte' => true,
            'ligne' => $attente ? 'Paiement à confirmer' : ($jamais ? 'Aucun abonnement' : 'Terminé · lecture seule'),
            'phrase' => $attente ? 'Le paiement doit encore être confirmé auprès de votre banque.' : ($jamais ? 'Choisissez une formule pour commencer.' : 'Votre agenda et vos dossiers restent consultables.'),
            'bouton' => $choisir, 'actions' => array_merge([$choisir], $client ? [['Factures', null, '']] : [])] + $r;
    }

    $fin = $stripe ? $sub['prochain_prelevement'] : $sub['date_fin'];
    $essai = $stripe ? $etat === 'trialing' : $sub['statut'] === 'essai';
    $arret = $stripe && (int)$sub['fin_programmee'] === 1;
    if ($etat === 'past_due') {
        $carte = ['Mettre ma carte à jour', null, 'carte'];
        $r = ['ligne' => 'Paiement refusé', 'etiquette' => 'À régler', 'alerte' => true, 'bouton' => $carte,
            'phrase' => 'Le dernier prélèvement a échoué. Mettez votre carte à jour pour garder l\'accès.',
            'actions' => [$carte, ['Factures', null, ''], ['Changer de formule', null, 'formule'], ['Résilier', null, 'resilier']]] + $r;
    } elseif ($arret) {
        $r = ['ligne' => $nom . ($fin ? ' · jusqu\'au ' . $court($fin) : ' · résilié'), 'etiquette' => 'Résilié', 'alerte' => true,
            'phrase' => 'Accès complet' . ($fin ? ' jusqu\'au ' . formatDate($fin) : '') . '. Plus rien ne sera prélevé.',
            'actions' => [['Reprendre l\'abonnement', null, ''], ['Factures', null, '']]] + $r;
    } elseif ($essai) {
        $jours = $fin ? max(0, (int)round((strtotime(substr($fin, 0, 10)) - strtotime(date('Y-m-d'))) / 86400)) : null;
        $r = ['ligne' => 'Essai ' . $nom . ($jours === null ? '' : ($jours === 0 ? ' · dernier jour' : ' · encore ' . $jours . ' jour' . ($jours > 1 ? 's' : ''))), 'etiquette' => 'Essai',
            'phrase' => ($fin ? 'Gratuit jusqu\'au ' . formatDate($fin) . '.' : 'Essai gratuit.') . ($stripe ? ' Premier prélèvement à cette date.' : ' Rien ne sera prélevé.')] + $r;
    } else {
        $r = ['ligne' => $nom . ($fin ? ($stripe ? ' · renouvelé le ' : ' · jusqu\'au ') . $court($fin) : ' · actif'),
            'phrase' => $fin ? ($stripe ? 'Prochain prélèvement le ' . formatDate($fin) . '.' : 'Valable jusqu\'au ' . formatDate($fin) . '.') : 'Votre abonnement est actif.'] + $r;
    }
    $r['actions'] ??= $stripe && $client
        ? [[$nom === 'Essentiel' ? 'Passer à Pro ou Premium' : 'Changer de formule', null, 'formule'], ['Carte bancaire et factures', null, ''], ['Résilier', null, 'resilier']]
        : [['Voir mon abonnement', $page]];

    // Crédits IA : ce qui reste ce mois-ci
    require_once __DIR__ . '/ia.php';
    if (iaAccesBrouillon($userId) && ($s = iaSolde($db, $userId))['mois'] > 0) {
        $r['credits'] = ['reste' => (int)$s['reste_mois'], 'mois' => (int)$s['mois'], 'achetes' => (int)$s['achetes']];
        array_splice($r['actions'], -1, 0, [['Crédits IA', $page . '#ia-credits']]);
    }
    return $r;
}

/** Libellé lisible du statut Stripe. */
function aboStatutStripe(?string $s): array
{
    return match ((string)$s) {
        'trialing' => ['badge-info', 'Essai gratuit'],
        'active' => ['badge-success', 'Actif'],
        'past_due' => ['badge-warning', 'Paiement en retard'],
        'unpaid' => ['badge-danger', 'Impayé'],
        'canceled' => ['badge-secondary', 'Résilié'],
        'incomplete' => ['badge-warning', 'Paiement à confirmer'],
        'incomplete_expired' => ['badge-secondary', 'Non abouti'],
        'paused' => ['badge-secondary', 'En pause'],
        default => ['badge-secondary', '—'],
    };
}

/* ------------------------------------------------------------------ */
/* Inscription publique                                               */
/* ------------------------------------------------------------------ */

/** Identifiant libre tiré du nom (marie.durand, marie.durand2…) : la connexion se fait avec l'e-mail. */
function aboIdentifiantLibre(PDO $db, string $prenom, string $nom): string
{
    require_once __DIR__ . '/site-public.php';
    $base = mb_substr(trim(pagePubliqueSlug($prenom) . '.' . pagePubliqueSlug($nom), '.-'), 0, 40);
    $base = strlen($base) < 3 ? 'praticien' : $base;
    $st = $db->prepare('SELECT 1 FROM users WHERE username = ?');
    for ($i = 1; $i < 60; $i++) {
        $essai = $base . ($i > 1 ? $i : '');
        $st->execute([$essai]);
        if (!$st->fetch()) {
            return $essai;
        }
    }
    return $base . '-' . bin2hex(random_bytes(4));
}

/**
 * Crée le compte d'un praticien inscrit depuis la page publique.
 * @return int identifiant du nouveau compte
 * @throws RuntimeException message lisible
 */
function aboCreerCompte(PDO $db, array $d): int
{
    $prenom = trim((string)($d['prenom'] ?? ''));
    $nom = trim((string)($d['nom'] ?? ''));
    $email = mb_strtolower(trim((string)($d['email'] ?? '')));
    $username = trim((string)($d['username'] ?? ''));
    $mdp = (string)($d['password'] ?? '');

    if ($prenom === '' || $nom === '' || mb_strlen($prenom) > 100 || mb_strlen($nom) > 100) {
        throw new RuntimeException('Indiquez votre prénom et votre nom.');
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 255) {
        throw new RuntimeException('Adresse e-mail invalide.');
    }
    if (!preg_match('/^[A-Za-z0-9._-]{3,50}$/', $username)) {
        throw new RuntimeException('Identifiant : 3 à 50 caractères, lettres, chiffres, point, tiret ou soulignement.');
    }
    if (mb_strlen($mdp) < 10 || mb_strlen($mdp) > 200) {
        throw new RuntimeException('Mot de passe : au moins 10 caractères.');
    }
    $st = $db->prepare("SELECT id FROM users WHERE username = ?");
    $st->execute([$username]);
    if ($st->fetch()) {
        throw new RuntimeException('Cet identifiant est déjà pris : choisissez-en un autre.');
    }
    $st = $db->prepare("SELECT id FROM users WHERE LOWER(email) = ?");
    $st->execute([$email]);
    if ($st->fetch()) {
        throw new RuntimeException('Un compte existe déjà avec cette adresse e-mail : connectez-vous ou écrivez-nous.');
    }
    $db->prepare("INSERT INTO users (prenom, nom, username, email, role, password_hash, actif, conditions_version, conditions_at) VALUES (?, ?, ?, ?, 'praticien', ?, 1, ?, NOW())")
        ->execute([$prenom, $nom, $username, $email, password_hash($mdp, PASSWORD_DEFAULT), CONDITIONS_VERSION]);
    $id = (int)$db->lastInsertId();
    $db->prepare("INSERT IGNORE INTO subscriptions (user_id, statut, source) VALUES (?, 'aucun', 'inscription')")->execute([$id]);
    return $id;
}

/** Essai gratuit sans Stripe (prix pas encore réglés) : accès local limité dans le temps. */
function aboEssaiLocal(PDO $db, int $userId, string $formule): void
{
    $jours = aboConfig()['essai_jours'];
    if ($jours <= 0) {
        return;
    }
    aboMaj($db, $userId, [
        'statut' => 'essai', 'plan_id' => null, 'date_debut' => date('Y-m-d'),
        'date_fin' => date('Y-m-d', strtotime('+' . $jours . ' days')),
        'source' => 'inscription', 'formule' => $formule, 'essai_utilise' => 1,
    ]);
    formuleEnregistrer($db, $userId, $formule);
}
