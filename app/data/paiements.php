<?php
/**
 * Paiements des séances (Stripe Connect).
 *
 * - Réglage général (Administration > Paiements) dans config/paiements.php :
 *   mode test ou réel, clés Stripe, secret du webhook, commissions, et
 *   moyens de paiement que les praticiens ont le droit de proposer.
 *   Fichier hors de Git (dépôt public) et refusé par le serveur web.
 * - Chaque praticien choisit ses moyens (Paramètres > Paiements) : carte
 *   en ligne via son propre compte Stripe, lien de paiement personnel,
 *   virement, règlement au cabinet. L'argent des séances va directement
 *   sur son compte : NaturoVisio n'encaisse rien pour le compte d'autrui ;
 *   la commission est prélevée par Stripe sur chaque paiement.
 * - Appels à l'API Stripe en cURL (pas de SDK à embarquer).
 */

const STRIPE_API = 'https://api.stripe.com';
const STRIPE_VERSION_V2 = '2026-12-16.endive'; // version imposée par l'API v2 (comptes des praticiens)

/** Moyens de paiement qu'un praticien peut proposer. */
function payModes(): array
{
    return [
        'stripe'    => ['Carte bancaire en ligne', 'Le client paie par carte, Apple Pay ou Google Pay. L\'argent arrive sur votre compte Stripe.'],
        'lien'      => ['Mon lien de paiement', 'Un lien que vous avez déjà (SumUp, PayPal, Lydia Pro, lien Stripe…).'],
        'virement'  => ['Virement bancaire', 'Le client reçoit votre IBAN et fait le virement lui-même.'],
        'sur_place' => ['Au cabinet', 'Espèces, chèque ou carte sur votre terminal, lors d\'une séance en présentiel.'],
    ];
}

/** Moments où la cliente peut payer par carte en ligne. */
function payMoments(): array
{
    return [
        'reservation' => ['À la réservation', 'Avec la confirmation d\'un rendez-vous demandé sur votre page publique (formules Pro et Premium) : moins de rendez-vous manqués.'],
        'avant_visio' => ['Avant d\'entrer en visio', 'Dans la salle d\'attente (formules Pro et Premium) : rien à rembourser si la séance est déplacée.'],
        'apres'       => ['Après la séance', 'Vous lui envoyez un lien de paiement avec sa facture.'],
    ];
}

function payMoyensCabinet(): array
{
    return ['especes' => 'Espèces', 'cheque' => 'Chèque', 'carte' => 'Carte bancaire (terminal)'];
}

/* ------------------------------------------------------------------ */
/* Réglage général (administrateur)                                   */
/* ------------------------------------------------------------------ */

function payReglagesDefaut(): array
{
    return [
        'actif' => false,
        'mode' => 'test',                       // test | reel
        'cle_secrete_test' => '', 'cle_publique_test' => '', 'webhook_test' => '',
        'cle_secrete_reel' => '', 'cle_publique_reel' => '', 'webhook_reel' => '',
        'commission_site' => 0.0,               // % sur les clients venus par naturovisio.fr
        'commission_autres' => 0.0,             // % sur les autres clients du praticien
        'modes_autorises' => ['stripe', 'lien', 'virement', 'sur_place'],
    ];
}

function payConfig(bool $relire = false): array
{
    static $cache = null;
    if ($cache !== null && !$relire) {
        return $cache;
    }
    $cfg = payReglagesDefaut();
    $fichier = __DIR__ . '/../config/paiements.php';
    if (is_file($fichier)) {
        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($fichier, true);
        }
        $lu = (static fn() => include $fichier)();
        if (is_array($lu)) {
            $cfg = array_merge($cfg, array_intersect_key($lu, $cfg));
        }
    }
    $cfg['actif'] = (bool)$cfg['actif'];
    $cfg['mode'] = $cfg['mode'] === 'reel' ? 'reel' : 'test';
    foreach (['cle_secrete_test', 'cle_publique_test', 'webhook_test', 'cle_secrete_reel', 'cle_publique_reel', 'webhook_reel'] as $k) {
        $cfg[$k] = trim((string)$cfg[$k]);
    }
    foreach (['commission_site', 'commission_autres'] as $k) {
        $cfg[$k] = min(50.0, max(0.0, round((float)$cfg[$k], 2)));
    }
    $cfg['modes_autorises'] = array_values(array_intersect(array_keys(payModes()), (array)$cfg['modes_autorises']));
    return $cache = $cfg;
}

/** @throws RuntimeException */
function payEnregistrerConfig(array $cfg): void
{
    $cfg = array_merge(payReglagesDefaut(), array_intersect_key($cfg, payReglagesDefaut()));
    $dossier = __DIR__ . '/../config';
    $fichier = $dossier . '/paiements.php';
    $contenu = "<?php\n// Réglages des paiements (Administration > Paiements). Ne jamais mettre ce fichier dans Git.\nreturn " . var_export($cfg, true) . ";\n";
    $tmp = $dossier . '/paiements.php.tmp' . bin2hex(random_bytes(4));
    if (!is_writable($dossier) || file_put_contents($tmp, $contenu, LOCK_EX) === false || !rename($tmp, $fichier)) {
        @unlink($tmp);
        throw new RuntimeException("Impossible d'écrire config/paiements.php sur le serveur (droits du dossier config/).");
    }
    @chmod($fichier, 0640);
    payConfig(true);
}

/** Clé secrète du mode en cours (null = non réglée). */
function payCle(): ?string
{
    $cfg = payConfig();
    $cle = $cfg['cle_secrete_' . $cfg['mode']];
    return $cle !== '' ? $cle : null;
}

function payCleMasquee(string $cle): string
{
    return $cle === '' ? '' : substr($cle, 0, 8) . '…' . substr($cle, -4);
}

/** La carte en ligne est-elle disponible pour les praticiens ? */
function payStripeDispo(): bool
{
    $cfg = payConfig();
    return $cfg['actif'] && payCle() !== null && in_array('stripe', $cfg['modes_autorises'], true) && function_exists('curl_init');
}

/** Vérifie le format d'une clé : sk_test_… / rk_test_… / pk_test_… / whsec_… */
function payFormatCle(string $cle, string $type, string $mode): bool
{
    $m = $mode === 'reel' ? 'live' : 'test';
    return match ($type) {
        'secrete' => (bool)preg_match('/^(sk|rk)_' . $m . '_[A-Za-z0-9]{16,250}$/', $cle),
        'publique' => (bool)preg_match('/^pk_' . $m . '_[A-Za-z0-9]{16,250}$/', $cle),
        'webhook' => (bool)preg_match('/^whsec_[A-Za-z0-9+\/=]{16,250}$/', $cle),
        default => false,
    };
}

/* ------------------------------------------------------------------ */
/* Base de données                                                    */
/* ------------------------------------------------------------------ */

function syncPaiementsSchema(PDO $db): array
{
    $db->exec("CREATE TABLE IF NOT EXISTS praticien_paiements (
        user_id INT PRIMARY KEY,
        modes VARCHAR(100) NOT NULL DEFAULT '',
        moments VARCHAR(100) NOT NULL DEFAULT '',
        stripe_compte_test VARCHAR(64) NULL,
        stripe_compte_reel VARCHAR(64) NULL,
        stripe_pret TINYINT(1) NOT NULL DEFAULT 0,
        stripe_infos_ok TINYINT(1) NOT NULL DEFAULT 0,
        stripe_a_fournir INT NOT NULL DEFAULT 0,
        stripe_etat_mode VARCHAR(5) NULL,
        stripe_maj_at DATETIME NULL,
        lien_paiement VARCHAR(500) NULL,
        virement_titulaire VARCHAR(140) NULL,
        virement_iban VARCHAR(40) NULL,
        virement_bic VARCHAR(11) NULL,
        cabinet_moyens VARCHAR(100) NOT NULL DEFAULT '',
        instructions TEXT NULL,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $db->exec("CREATE TABLE IF NOT EXISTS paiements_seance (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        token CHAR(32) NOT NULL,
        libelle VARCHAR(200) NOT NULL,
        montant_cents INT NOT NULL,
        contexte VARCHAR(20) NOT NULL DEFAULT 'apres',
        origine VARCHAR(20) NOT NULL DEFAULT 'praticien',
        client_id INT NULL,
        consultation_id INT NULL,
        facture_id INT NULL,
        demande_id INT NULL,
        email VARCHAR(255) NULL,
        statut VARCHAR(20) NOT NULL DEFAULT 'a_payer',
        moyen VARCHAR(20) NULL,
        mode_stripe VARCHAR(5) NULL,
        stripe_compte VARCHAR(64) NULL,
        stripe_session VARCHAR(120) NULL,
        stripe_paiement VARCHAR(120) NULL,
        commission_cents INT NOT NULL DEFAULT 0,
        payee_at DATETIME NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uniq_token (token),
        INDEX idx_user (user_id, created_at),
        INDEX idx_consult (consultation_id),
        INDEX idx_facture (facture_id),
        INDEX idx_session (stripe_session),
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // Avoir : lien vers la facture annulée
    if (!in_array('avoir_de', $db->query('SHOW COLUMNS FROM factures')->fetchAll(PDO::FETCH_COLUMN), true)) {
        $db->exec('ALTER TABLE factures ADD COLUMN avoir_de INT NULL, ADD UNIQUE KEY uniq_avoir (avoir_de)');
    }
    if (!in_array('rembourse_cents', $db->query('SHOW COLUMNS FROM paiements_seance')->fetchAll(PDO::FETCH_COLUMN), true)) {
        $db->exec('ALTER TABLE paiements_seance ADD COLUMN rembourse_cents INT NOT NULL DEFAULT 0, ADD COLUMN rembourse_at DATETIME NULL');
    }
    return ['Tables des paiements vérifiées (praticien_paiements, paiements_seance).'];
}

/** Réglages de paiement d'un praticien (valeurs par défaut s'il n'a rien choisi). */
function payPraticien(PDO $db, int $userId): array
{
    $st = $db->prepare("SELECT * FROM praticien_paiements WHERE user_id = ?");
    $st->execute([$userId]);
    $r = $st->fetch() ?: [];
    $liste = fn($v) => array_values(array_filter(explode(',', (string)$v)));
    $mode = payConfig()['mode'];
    $etatOk = !empty($r['stripe_compte_' . $mode]) && ($r['stripe_etat_mode'] ?? '') === $mode;
    return [
        'modes' => $liste($r['modes'] ?? ''),
        'moments' => $liste($r['moments'] ?? '') ?: ['avant_visio'],
        'compte' => $r['stripe_compte_' . $mode] ?? null,
        // l'état enregistré ne vaut que pour le compte du mode en cours (test ou réel)
        'pret' => $etatOk && (bool)$r['stripe_pret'],
        'infos_ok' => $etatOk && (bool)$r['stripe_infos_ok'],
        'a_fournir' => $etatOk ? (int)$r['stripe_a_fournir'] : 0,
        'maj' => $r['stripe_maj_at'] ?? null,
        'lien' => (string)($r['lien_paiement'] ?? ''),
        'titulaire' => (string)($r['virement_titulaire'] ?? ''),
        'iban' => (string)($r['virement_iban'] ?? ''),
        'bic' => (string)($r['virement_bic'] ?? ''),
        'cabinet' => $liste($r['cabinet_moyens'] ?? ''),
        'instructions' => (string)($r['instructions'] ?? ''),
        'existe' => (bool)$r,
    ];
}

/** Crée la ligne si besoin puis met à jour les colonnes données. */
function payPraticienMaj(PDO $db, int $userId, array $champs): void
{
    $db->prepare("INSERT IGNORE INTO praticien_paiements (user_id) VALUES (?)")->execute([$userId]);
    if (!$champs) {
        return;
    }
    $sets = implode(', ', array_map(fn($k) => "`$k` = ?", array_keys($champs)));
    $db->prepare("UPDATE praticien_paiements SET $sets WHERE user_id = ?")->execute([...array_values($champs), $userId]);
}

/**
 * Contrôle et enregistre les moyens de paiement choisis (champs du formulaire
 * « Paiements »). Un moyen incomplet n'est pas proposé.
 * @return array{modes: string[], avertir: string[], erreur: bool} erreur : saisie refusée
 */
function payChoixEnregistrer(PDO $db, int $userId, array $in): array
{
    $autorises = payConfig()['modes_autorises'];
    $modes = array_values(array_intersect($autorises, (array)($in['modes'] ?? [])));
    $moments = array_values(array_intersect(array_keys(payMoments()), (array)($in['moments'] ?? [])));
    $cabinet = array_values(array_intersect(array_keys(payMoyensCabinet()), (array)($in['cabinet'] ?? [])));
    $avertir = [];

    $lien = trim((string)($in['lien_paiement'] ?? ''));
    if ($lien !== '' && (!filter_var($lien, FILTER_VALIDATE_URL) || !preg_match('#^https://#i', $lien) || strlen($lien) > 500)) {
        $avertir[] = 'Le lien de paiement doit être une adresse complète en https://.';
        $lien = null;
    }
    $ibanSaisi = trim((string)($in['virement_iban'] ?? ''));
    $iban = $ibanSaisi === '' ? '' : payIbanValide($ibanSaisi);
    if ($iban === null) {
        $avertir[] = "L'IBAN saisi n'est pas valide (vérifiez les chiffres).";
    }
    $bic = strtoupper(preg_replace('/\s+/', '', (string)($in['virement_bic'] ?? '')));
    if ($bic !== '' && !preg_match('/^[A-Z]{6}[A-Z0-9]{2}([A-Z0-9]{3})?$/', $bic)) {
        $avertir[] = "Le BIC n'est pas valide (8 ou 11 caractères).";
        $bic = null;
    }
    $titulaire = mb_substr(trim((string)($in['virement_titulaire'] ?? '')), 0, 140);

    // un moyen coché mais incomplet n'est pas proposé aux clientes
    if (in_array('lien', $modes, true) && !$lien) {
        $modes = array_values(array_diff($modes, ['lien']));
        $avertir[] = $lien === null ? 'Il n\'est donc pas proposé pour l\'instant.' : 'Lien de paiement non proposé : adresse manquante.';
    }
    if (in_array('virement', $modes, true) && (!$iban || $titulaire === '')) {
        $modes = array_values(array_diff($modes, ['virement']));
        $avertir[] = 'Virement non proposé : titulaire et IBAN valides nécessaires.';
    }
    if (in_array('stripe', $modes, true) && !$moments) {
        $moments = ['avant_visio'];
    }

    $champs = [
        'modes' => implode(',', $modes),
        'moments' => implode(',', $moments),
        'cabinet_moyens' => implode(',', $cabinet),
        'instructions' => mb_substr(trim((string)($in['instructions'] ?? '')), 0, 1000),
        'virement_titulaire' => $titulaire,
    ];
    if ($lien !== null) {
        $champs['lien_paiement'] = $lien;
    }
    if ($iban !== null) {
        $champs['virement_iban'] = $iban;
    }
    if ($bic !== null) {
        $champs['virement_bic'] = $bic;
    }
    payPraticienMaj($db, $userId, $champs);

    return ['modes' => $modes, 'avertir' => $avertir, 'erreur' => $iban === null || $lien === null || $bic === null];
}

/** IBAN valide (clé de contrôle modulo 97) ? Renvoie l'IBAN normalisé ou null. */
function payIbanValide(string $iban): ?string
{
    $iban = strtoupper(preg_replace('/[\s-]+/', '', $iban));
    if (!preg_match('/^[A-Z]{2}\d{2}[A-Z0-9]{11,30}$/', $iban)) {
        return null;
    }
    $num = '';
    foreach (str_split(substr($iban, 4) . substr($iban, 0, 4)) as $c) {
        $num .= ctype_alpha($c) ? (string)(ord($c) - 55) : $c;
    }
    $reste = 0;
    foreach (str_split($num, 7) as $bloc) {
        $reste = (int)($reste . $bloc) % 97;
    }
    return $reste === 1 ? $iban : null;
}

/* ------------------------------------------------------------------ */
/* API Stripe                                                         */
/* ------------------------------------------------------------------ */

/**
 * Appel à l'API Stripe. $donnees : tableau imbriqué, encodé comme Stripe
 * l'attend (a[b]=c). @throws RuntimeException message lisible
 */
function stripeAppel(string $methode, string $chemin, array $donnees = [], ?string $cle = null, ?string $compteConnecte = null): array
{
    $cle ??= payCle();
    if ($cle === null) {
        throw new RuntimeException('Stripe n\'est pas configuré (Administration > Paiements).');
    }
    if (!function_exists('curl_init')) {
        throw new RuntimeException("L'extension PHP cURL est absente du serveur.");
    }
    $url = STRIPE_API . $chemin;
    // API v2 (comptes des praticiens) : corps JSON et version datée obligatoire
    $v2 = str_starts_with($chemin, '/v2/');
    $corps = $v2 && $methode !== 'GET'
        ? json_encode($donnees, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
        : http_build_query($donnees, '', '&', PHP_QUERY_RFC3986);
    $ch = curl_init();
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_HTTPHEADER => array_merge(['Authorization: Bearer ' . $cle, 'Stripe-Version: ' . ($v2 ? STRIPE_VERSION_V2 : '2024-06-20')],
            $v2 && $methode !== 'GET' ? ['Content-Type: application/json'] : [],
            // appel « au nom » du compte du praticien (paiement direct sur son compte)
            $compteConnecte ? ['Stripe-Account: ' . $compteConnecte] : []),
    ];
    if ($methode === 'GET') {
        $opts[CURLOPT_URL] = $url . ($corps !== '' ? '?' . $corps : '');
    } else {
        $opts[CURLOPT_URL] = $url;
        $methode === 'POST' ? $opts[CURLOPT_POST] = true : $opts[CURLOPT_CUSTOMREQUEST] = $methode;
        $opts[CURLOPT_POSTFIELDS] = $corps;
    }
    curl_setopt_array($ch, $opts);
    $rep = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    if ($rep === false) {
        throw new RuntimeException('Stripe injoignable : ' . $err);
    }
    $json = json_decode((string)$rep, true);
    if (!is_array($json)) {
        throw new RuntimeException('Réponse de Stripe illisible (code ' . $code . ').');
    }
    if ($code === 401) {
        throw new RuntimeException('Clé Stripe refusée : vérifiez-la dans Administration > Paiements.');
    }
    if ($code < 200 || $code >= 300) {
        $msg = (string)($json['error']['message'] ?? 'erreur ' . $code);
        throw new RuntimeException('Stripe : ' . mb_substr($msg, 0, 300));
    }
    return $json;
}

/** Teste une clé secrète : renvoie un message (nom du compte, mode). @throws RuntimeException */
function stripeTesterCle(string $cle): string
{
    $compte = stripeAppel('GET', '/v1/account', [], $cle);
    $nom = $compte['settings']['dashboard']['display_name'] ?? $compte['business_profile']['name'] ?? $compte['email'] ?? $compte['id'] ?? '?';
    $mode = str_contains($cle, '_live_') ? 'réel' : 'test';
    return 'Clé Stripe valide (compte « ' . $nom . ' », mode ' . $mode . ').';
}

/** Adresse absolue d'une page de l'appli (Stripe en a besoin pour revenir). */
function payUrlAbsolue(string $page, array $params = []): string
{
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $hote = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $u = url($page, $params);
    if (preg_match('#^https?://#', $u)) {
        return $u;
    }
    if ($u === '' || $u[0] !== '/') {
        $dossier = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
        $u = $dossier . '/' . ltrim($u, '/');
    }
    return ($https ? 'https://' : 'http://') . $hote . $u;
}

/**
 * Compte Stripe du praticien (créé au besoin) et lien d'inscription Stripe.
 * Créé avec l'API Accounts v2 (Stripe n'accepte plus la v1 pour les nouvelles
 * plateformes) : tableau de bord Stripe complet, frais Stripe et pertes à la
 * charge de Stripe et du praticien, paiements par carte. Le compte reste lisible
 * par l'API v1 (/v1/accounts/acct_…) et émet toujours account.updated.
 * @throws RuntimeException
 */
function stripeLienInscription(PDO $db, int $userId): string
{
    $cfg = payConfig();
    $p = payPraticien($db, $userId);
    $compte = $p['compte'];
    if (!$compte) {
        // Plateforme basée en France : Stripe impose un « account token » (créé dans le
        // navigateur) pour identity, display_name, contact_email et contact_phone.
        // On n'envoie donc que le pays : le praticien saisit le reste sur la page Stripe.
        $donnees = [
            'dashboard' => 'full',
            'identity' => ['country' => 'fr'],
            'defaults' => ['responsibilities' => ['fees_collector' => 'stripe', 'losses_collector' => 'stripe']],
            'configuration' => ['merchant' => ['capabilities' => ['card_payments' => ['requested' => true]]]],
            'metadata' => ['naturovisio_user_id' => (string)$userId],
        ];
        $c = stripeAppel('POST', '/v2/core/accounts', $donnees);
        $compte = (string)($c['id'] ?? '');
        if (!preg_match('/^acct_[A-Za-z0-9]{8,60}$/', $compte)) {
            throw new RuntimeException('Stripe n\'a pas créé le compte.');
        }
        payPraticienMaj($db, $userId, ['stripe_compte_' . $cfg['mode'] => $compte, 'stripe_pret' => 0, 'stripe_infos_ok' => 0, 'stripe_etat_mode' => $cfg['mode']]);
    }
    $lien = stripeAppel('POST', '/v2/core/account_links', [
        'account' => $compte,
        'use_case' => [
            'type' => 'account_onboarding',
            'account_onboarding' => [
                'collection_options' => ['fields' => 'eventually_due'],
                'refresh_url' => payUrlAbsolue('paiements', ['stripe' => 'relancer']),
                'return_url' => payUrlAbsolue('paiements', ['stripe' => 'retour']),
            ],
        ],
    ]);
    $url = (string)($lien['url'] ?? '');
    if (!preg_match('#^https?://#', $url)) {
        throw new RuntimeException('Stripe n\'a pas fourni de lien d\'inscription.');
    }
    return $url;
}

/** Met à jour l'état du compte Stripe du praticien à partir d'un objet « account ». */
function stripeEnregistrerEtat(PDO $db, int $userId, array $compte): void
{
    $aFournir = count((array)($compte['requirements']['currently_due'] ?? [])) + count((array)($compte['requirements']['past_due'] ?? []));
    payPraticienMaj($db, $userId, [
        'stripe_pret' => !empty($compte['charges_enabled']) ? 1 : 0,
        'stripe_infos_ok' => !empty($compte['details_submitted']) ? 1 : 0,
        'stripe_a_fournir' => $aFournir,
        'stripe_etat_mode' => payConfig()['mode'],
        'stripe_maj_at' => date('Y-m-d H:i:s'),
    ]);
}

/** Relit l'état du compte Stripe du praticien. @throws RuntimeException */
function stripeActualiser(PDO $db, int $userId): array
{
    $p = payPraticien($db, $userId);
    if (!$p['compte']) {
        return $p;
    }
    stripeEnregistrerEtat($db, $userId, stripeAppel('GET', '/v1/accounts/' . rawurlencode($p['compte'])));
    return payPraticien($db, $userId);
}

/**
 * Vérifie la signature d'un webhook Stripe (en-tête Stripe-Signature).
 * Tolérance de 5 minutes pour éviter le rejeu.
 */
function stripeSignatureValide(string $corps, string $entete, string $secret, int $tolerance = 300): bool
{
    if ($secret === '' || $entete === '') {
        return false;
    }
    $t = null;
    $signatures = [];
    foreach (explode(',', $entete) as $morceau) {
        [$k, $v] = array_pad(explode('=', trim($morceau), 2), 2, '');
        if ($k === 't') {
            $t = ctype_digit($v) ? (int)$v : null;
        } elseif ($k === 'v1') {
            $signatures[] = $v;
        }
    }
    if ($t === null || !$signatures || abs(time() - $t) > $tolerance) {
        return false;
    }
    $attendu = hash_hmac('sha256', $t . '.' . $corps, $secret);
    foreach ($signatures as $s) {
        if (hash_equals($attendu, $s)) {
            return true;
        }
    }
    return false;
}

/* ------------------------------------------------------------------ */
/* Règlement d'une séance par la cliente                               */
/* ------------------------------------------------------------------ */

/** Statuts d'une demande de règlement : libellé, classe du badge. */
function payStatuts(): array
{
    return ['a_payer' => ['À régler', 'badge-warning'], 'paye' => ['Réglé', 'badge-success'],
            'annule' => ['Annulé', 'badge-secondary'], 'rembourse' => ['Remboursé', 'badge-info']];
}

function payEuros(int $cents): string
{
    return number_format($cents / 100, 2, ',', ' ') . ' €';
}

/** Le praticien propose-t-il au moins un moyen de paiement ? */
function payPraticienActif(array $p): bool
{
    return (bool)array_intersect($p['modes'], payConfig()['modes_autorises']);
}

/** La carte est-elle proposée pour ce règlement (moyen coché, compte prêt, moment choisi) ? */
function payCarteOfferte(array $p, string $contexte): bool
{
    return payStripeDispo() && in_array('stripe', $p['modes'], true) && $p['pret'] && $p['compte']
        && in_array($contexte, $p['moments'], true);
}

/**
 * Crée (ou réutilise) une demande de règlement. Une seule demande « à régler »
 * par consultation, facture ou demande de RDV : on met à jour son montant.
 * $o : libelle, montant_cents, contexte (reservation|avant_visio|apres), origine,
 *      client_id, consultation_id, facture_id, demande_id, rdv_id, email
 */
function paySeanceCreer(PDO $db, int $userId, array $o): array
{
    $montant = (int)$o['montant_cents'];
    if ($montant < 100 || $montant > 500000) {
        throw new RuntimeException('Montant invalide (entre 1 € et 5 000 €).');
    }
    if (!empty($o['consultation_id'])) {
        payRelierSeance($db, $userId, (int)$o['consultation_id']); // demande faite à la réservation : la même, pas une deuxième
    }
    $contexte = isset(payMoments()[$o['contexte'] ?? '']) ? $o['contexte'] : 'apres';
    $libelle = mb_substr(trim((string)($o['libelle'] ?? '')), 0, 200) ?: 'Séance de naturopathie';
    foreach (['facture_id', 'consultation_id', 'demande_id', 'rdv_id'] as $lien) {
        if (!empty($o[$lien])) {
            $st = $db->prepare("SELECT * FROM paiements_seance WHERE user_id = ? AND $lien = ? AND statut = 'a_payer' ORDER BY id DESC LIMIT 1");
            $st->execute([$userId, (int)$o[$lien]]);
            if ($ex = $st->fetch()) {
                // le prix a changé : la page de paiement en cours est fermée
                $change = (int)$ex['montant_cents'] !== $montant;
                if ($change && payFermerSession($db, $ex)) {
                    return paySeanceParId($db, (int)$ex['id']);
                }
                $db->prepare("UPDATE paiements_seance SET montant_cents = ?, libelle = ?, contexte = ?" . ($change ? ', stripe_session = NULL' : '') . " WHERE id = ?")
                    ->execute([$montant, $libelle, $contexte, $ex['id']]);
                return paySeanceParId($db, (int)$ex['id']);
            }
            break;
        }
    }
    $db->prepare("INSERT INTO paiements_seance (user_id, token, libelle, montant_cents, contexte, origine, client_id, consultation_id, facture_id, demande_id, email)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")->execute([
        $userId, bin2hex(random_bytes(16)), $libelle, $montant, $contexte, ($o['origine'] ?? '') === 'site' ? 'site' : 'praticien',
        $o['client_id'] ?? null, $o['consultation_id'] ?? null, $o['facture_id'] ?? null, $o['demande_id'] ?? null,
        filter_var($o['email'] ?? '', FILTER_VALIDATE_EMAIL) ?: null,
    ]);
    $id = (int)$db->lastInsertId();
    if (!empty($o['rdv_id'])) {
        $db->prepare('UPDATE paiements_seance SET rdv_id = ? WHERE id = ?')->execute([(int)$o['rdv_id'], $id]);
    }
    return paySeanceParId($db, $id);
}

function paySeanceParId(PDO $db, int $id): ?array
{
    $st = $db->prepare("SELECT * FROM paiements_seance WHERE id = ?");
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

/**
 * Ferme la page de paiement Stripe encore ouverte d'une demande, pour que le
 * client ne puisse pas payer deux fois. Renvoie true s'il venait justement de
 * payer : le règlement est alors enregistré.
 */
function payFermerSession(PDO $db, array $paiement): bool
{
    if (empty($paiement['stripe_session']) || empty($paiement['stripe_compte']) || $paiement['statut'] !== 'a_payer') {
        return false;
    }
    $chemin = '/v1/checkout/sessions/' . rawurlencode($paiement['stripe_session']);
    try {
        stripeAppel('POST', $chemin . '/expire', [], null, $paiement['stripe_compte']);
        return false;
    } catch (RuntimeException $e) {
        try {
            return stripeAppliquerSession($db, $paiement, stripeAppel('GET', $chemin, [], null, $paiement['stripe_compte']));
        } catch (RuntimeException $e2) {
            error_log('Page de paiement non fermée : ' . $e2->getMessage());
            return false;
        }
    }
}

/** Annule les demandes de règlement encore ouvertes d'une facture. true : le client venait de payer en ligne. */
function payFermerDemandes(PDO $db, int $userId, int $factureId): bool
{
    try {
        $st = $db->prepare("SELECT * FROM paiements_seance WHERE user_id = ? AND facture_id = ? AND statut = 'a_payer'");
        $st->execute([$userId, $factureId]);
        foreach ($st->fetchAll() as $p) {
            if (payFermerSession($db, $p)) {
                return true;
            }
            $db->prepare("UPDATE paiements_seance SET statut = 'annule' WHERE id = ? AND statut = 'a_payer'")->execute([$p['id']]);
        }
    } catch (PDOException $e) {
        // table créée à la prochaine mise à niveau
    }
    return false;
}

/**
 * Règlement (p) et facture (f) de la même séance ? Séance connue des deux
 * côtés : elle doit être la même. Facture sans séance : même montant depuis
 * moins de 30 jours, et séance du règlement déjà faite au jour de la facture.
 * Un client régulier paie souvent le même prix : le montant seul ne suffit pas.
 */
const PAY_MEME_SEANCE = "(
    (f.consultation_id IS NOT NULL AND f.consultation_id = COALESCE(p.consultation_id, r.consultation_id))
    OR (f.consultation_id IS NULL AND ROUND(f.montant_ttc * 100) = p.montant_cents AND p.created_at >= NOW() - INTERVAL 30 DAY
        AND COALESCE(r.date_rdv, co.date_consultation, DATE(p.created_at)) <= f.date_facture))";
const PAY_MEME_SEANCE_JOIN = 'LEFT JOIN rendez_vous r ON r.id = p.rdv_id AND r.user_id = p.user_id LEFT JOIN consultations co ON co.id = p.consultation_id';

/**
 * Rattache à une facture la demande de règlement déjà envoyée pour la même
 * séance (faite pendant la visio, sans facture). Une séance, un seul règlement.
 */
function payRelierFacture(PDO $db, int $userId, int $factureId): void
{
    try {
        $st = $db->prepare("SELECT p.id FROM factures f JOIN paiements_seance p ON p.user_id = f.user_id AND p.client_id = f.client_id " . PAY_MEME_SEANCE_JOIN . "
            WHERE f.id = ? AND f.user_id = ? AND f.montant_ttc > 0 AND p.facture_id IS NULL AND p.statut = 'a_payer' AND " . PAY_MEME_SEANCE . "
              AND NOT EXISTS (SELECT 1 FROM paiements_seance d WHERE d.facture_id = f.id AND d.statut IN ('a_payer', 'paye'))
            ORDER BY p.id DESC LIMIT 1");
        $st->execute([$factureId, $userId]);
        if ($id = (int)$st->fetchColumn()) {
            $db->prepare("UPDATE paiements_seance SET facture_id = ? WHERE id = ? AND facture_id IS NULL AND statut = 'a_payer'")->execute([$factureId, $id]);
        }
    } catch (PDOException $e) {
        // table créée à la prochaine mise à niveau
    }
}

/**
 * Le client a-t-il déjà réglé cette facture ? Cherche le règlement reçu qui lui
 * est lié, sinon celui de la même séance resté sans facture (brouillon supprimé,
 * demande réglée avant la création de la fiche) et le relie. Une facture émise
 * passe alors à « payée », à la date du règlement.
 */
function payReglementRecu(PDO $db, int $userId, int $factureId): ?array
{
    try {
        $st = $db->prepare("SELECT p.*, f.statut AS f_statut, f.client_id AS f_client FROM factures f JOIN clients c ON c.id = f.client_id
                JOIN paiements_seance p ON p.user_id = f.user_id AND p.statut = 'paye' " . PAY_MEME_SEANCE_JOIN . "
            WHERE f.id = ? AND f.user_id = ? AND f.montant_ttc > 0 AND f.statut NOT IN ('payee', 'annulee')
              AND (p.facture_id = f.id OR (p.facture_id IS NULL AND (p.client_id = f.client_id OR (p.client_id IS NULL AND p.email <> '' AND p.email = c.email)) AND " . PAY_MEME_SEANCE . "))
            ORDER BY (p.facture_id <=> f.id) DESC, p.id DESC LIMIT 1");
        $st->execute([$factureId, $userId]);
        if (!($p = $st->fetch())) {
            return null;
        }
        $db->prepare('UPDATE paiements_seance SET facture_id = ?, client_id = COALESCE(client_id, ?) WHERE id = ?')->execute([$factureId, $p['f_client'], $p['id']]);
        if ($p['f_statut'] !== 'brouillon') {
            payFacturerRegle($db, ['facture_id' => $factureId] + $p);
        }
        return $p;
    } catch (PDOException $e) {
        return null; // table créée à la prochaine mise à niveau
    }
}

/** Plusieurs règlements d'une même séance : un seul montant à annoncer. */
function payCumul(array $reglements): ?array
{
    if (!$reglements) {
        return null;
    }
    return ['montant_cents' => array_sum(array_column($reglements, 'montant_cents')), 'rembourse_cents' => array_sum(array_column($reglements, 'rembourse_cents'))] + $reglements[0];
}

/** Montant déjà réglé pour une séance (centimes) : règlement reçu ou facture payée, 0 sinon. */
function paySeanceReglee(PDO $db, int $userId, int $consultId): int
{
    try {
        $st = $db->prepare("SELECT (SELECT COALESCE(SUM(montant_cents - rembourse_cents), 0) FROM paiements_seance WHERE consultation_id = ? AND user_id = ? AND statut = 'paye') AS p,
            (SELECT COALESCE(ROUND(SUM(f.montant_ttc) * 100), 0) FROM factures f WHERE f.consultation_id = ? AND f.user_id = ? AND f.statut = 'payee' AND f.montant_ttc > 0
                AND NOT EXISTS (SELECT 1 FROM factures a WHERE a.avoir_de = f.id)) AS f");
        $st->execute([$consultId, $userId, $consultId, $userId]);
        return (int)max($st->fetch() ?: [0]);
    } catch (PDOException $e) {
        return 0;
    }
}

/**
 * Règlement demandé à la réservation : rattaché à la séance du rendez-vous, avec
 * sa facture. La séance sait alors ce qui est déjà payé, rien n'est redemandé.
 */
function payRelierSeance(PDO $db, int $userId, int $consultId): void
{
    try {
        $db->prepare("UPDATE paiements_seance p JOIN rendez_vous r ON r.id = p.rdv_id AND r.user_id = p.user_id SET p.consultation_id = r.consultation_id
            WHERE r.consultation_id = ? AND r.user_id = ? AND p.statut <> 'annule'
              AND (p.consultation_id IS NULL OR NOT EXISTS (SELECT 1 FROM consultations c WHERE c.id = p.consultation_id))")->execute([$consultId, $userId]);
        $db->prepare('UPDATE factures f JOIN paiements_seance p ON p.facture_id = f.id AND p.user_id = f.user_id SET f.consultation_id = p.consultation_id
            WHERE p.consultation_id = ? AND f.user_id = ? AND f.consultation_id IS NULL')->execute([$consultId, $userId]);
    } catch (PDOException $e) {
        // colonne créée à la prochaine mise à niveau
    }
}

/** Règlements d'un rendez-vous : le sien, ou celui de sa séance. */
function payDuRdv(PDO $db, int $userId, int $rdvId, string $statut): array
{
    try {
        $st = $db->prepare('SELECT p.* FROM paiements_seance p JOIN rendez_vous r ON r.user_id = p.user_id AND (r.id = p.rdv_id OR (p.rdv_id IS NULL AND p.consultation_id = r.consultation_id))
            WHERE r.id = ? AND r.user_id = ? AND p.statut = ? ORDER BY p.id DESC');
        $st->execute([$rdvId, $userId, $statut]);
        return $st->fetchAll();
    } catch (PDOException $e) {
        return []; // colonne créée à la prochaine mise à niveau
    }
}

/**
 * Règlement demandé depuis une demande de rendez-vous : il suit le rendez-vous
 * fixé, et sa facture est faite s'il était déjà payé (pas de fiche client avant).
 */
function payRelierDemande(PDO $db, int $userId, int $demandeId, int $rdvId, int $clientId): void
{
    try {
        $db->prepare("UPDATE paiements_seance SET rdv_id = ?, client_id = COALESCE(client_id, ?) WHERE demande_id = ? AND user_id = ? AND rdv_id IS NULL AND statut <> 'annule'")
            ->execute([$rdvId, $clientId, $demandeId, $userId]);
        foreach (payDuRdv($db, $userId, $rdvId, 'paye') as $p) {
            if (!$p['facture_id']) {
                payFacturerRegle($db, $p);
            }
        }
        $st = $db->prepare('SELECT consultation_id FROM rendez_vous WHERE id = ? AND user_id = ?');
        $st->execute([$rdvId, $userId]);
        if ($c = (int)$st->fetchColumn()) {
            payRelierSeance($db, $userId, $c);
        }
    } catch (Throwable $e) {
        error_log('Règlement de la demande ' . $demandeId . ' : ' . $e->getMessage());
    }
}

/** Demande de règlement à partir du lien public (avec le nom du praticien). */
function paySeanceParToken(PDO $db, string $token): ?array
{
    if (!preg_match('/^[a-f0-9]{32}$/', $token)) {
        return null;
    }
    $st = $db->prepare("SELECT p.*, u.prenom AS praticien_prenom, u.nom AS praticien_nom
        FROM paiements_seance p JOIN users u ON u.id = p.user_id WHERE p.token = ?");
    $st->execute([$token]);
    return $st->fetch() ?: null;
}

/** Dernière demande de règlement liée à une consultation (pour la visio). */
function paySeanceConsultation(PDO $db, int $consultId): ?array
{
    $st = $db->prepare("SELECT * FROM paiements_seance WHERE consultation_id = ? AND statut <> 'annule' ORDER BY id DESC LIMIT 1");
    $st->execute([$consultId]);
    return $st->fetch() ?: null;
}

/** Commission NaturoVisio sur un règlement par carte, en centimes. */
function payCommission(array $paiement): int
{
    $cfg = payConfig();
    $pct = $paiement['origine'] === 'site' ? $cfg['commission_site'] : $cfg['commission_autres'];
    return (int)min((int)$paiement['montant_cents'] - 50, max(0, round((int)$paiement['montant_cents'] * $pct / 100)));
}

/**
 * Marque un règlement comme payé (et la facture liée comme encaissée).
 * Sans effet s'il l'est déjà : Stripe peut prévenir deux fois.
 */
function paySeanceMarquerPaye(PDO $db, array $paiement, string $moyen, array $stripe = []): void
{
    $maj = $db->prepare("UPDATE paiements_seance SET statut = 'paye', moyen = ?, payee_at = NOW(),
            stripe_paiement = COALESCE(?, stripe_paiement), commission_cents = ? WHERE id = ? AND statut IN (" . ($moyen === 'stripe' ? "'a_payer', 'annule'" : "'a_payer'") . ')'); // argent reçu par Stripe : noté même si la demande venait d'être annulée
    $maj->execute([$moyen, $stripe['paiement'] ?? null, (int)($stripe['commission'] ?? 0), $paiement['id']]);
    if (!$maj->rowCount()) {
        return;
    }
    payFacturerRegle($db, ['moyen' => $moyen, 'stripe_paiement' => $stripe['paiement'] ?? null, 'payee_at' => date('Y-m-d H:i:s')] + $paiement);
}

/** Facture d'un règlement reçu : la sienne, sinon une nouvelle, encaissée à la date du règlement. */
function payFacturerRegle(PDO $db, array $paiement): void
{
    require_once __DIR__ . '/factures.php';
    if (!$paiement['facture_id'] && $paiement['client_id']) {
        try {
            $paiement['facture_id'] = paySeanceFacturer($db, $paiement);
        } catch (Throwable $e) {
            // le règlement reste noté : il compte dans le chiffre d'affaires même sans facture
            error_log('Facture du règlement ' . (int)$paiement['id'] . ' non créée : ' . $e->getMessage());
        }
    }
    if ($paiement['facture_id']) {
        factureAttribuerNumero($db, (int)$paiement['facture_id'], (int)$paiement['user_id']);
        $modeFacture = ['stripe' => 'cb', 'virement' => 'virement', 'especes' => 'especes', 'cheque' => 'cheque', 'carte' => 'cb'][$paiement['moyen']] ?? 'autre';
        $db->prepare("UPDATE factures SET statut = 'payee', mode_paiement = ?, date_paiement = ?,
                reference_paiement = COALESCE(?, reference_paiement) WHERE id = ? AND user_id = ? AND statut <> 'payee'")
            ->execute([$modeFacture, substr((string)$paiement['payee_at'], 0, 10), !empty($paiement['stripe_paiement']) ? mb_substr($paiement['stripe_paiement'], 0, 100) : null, $paiement['facture_id'], $paiement['user_id']]);
    }
}

/**
 * Facture d'un règlement reçu sans facture : celle qui attend déjà ce montant
 * pour ce client, sinon une nouvelle. Renvoie son id à encaisser, ou null si
 * elle ne peut pas encore être numérotée (SIRET ou adresse manquants) : elle
 * reste alors en brouillon, liée au règlement.
 */
function paySeanceFacturer(PDO $db, array $paiement): ?int
{
    $uid = (int)$paiement['user_id'];
    $montant = (int)$paiement['montant_cents'] / 100;
    $st = $db->prepare("SELECT f.id, f.statut FROM paiements_seance p JOIN factures f ON f.user_id = p.user_id AND f.client_id = p.client_id " . PAY_MEME_SEANCE_JOIN . "
        WHERE p.id = ? AND ROUND(f.montant_ttc * 100) = p.montant_cents AND f.statut <> 'annulee' AND f.montant_ttc > 0 AND " . PAY_MEME_SEANCE . "
            AND (f.consultation_id IS NOT NULL OR (f.statut <> 'payee' AND f.date_facture >= CURDATE() - INTERVAL 30 DAY))
            AND NOT EXISTS (SELECT 1 FROM paiements_seance d WHERE d.facture_id = f.id AND d.statut = 'paye')
            AND NOT EXISTS (SELECT 1 FROM factures a WHERE a.avoir_de = f.id)
        ORDER BY f.consultation_id IS NULL, f.id DESC LIMIT 1");
    $st->execute([(int)$paiement['id']]);
    $f = $st->fetch() ?: null;
    $db->beginTransaction();
    try {
        $id = (int)($f['id'] ?? 0);
        if (!$id) {
            $st = $db->prepare('SELECT mentions_facture FROM user_settings WHERE user_id = ?');
            $st->execute([$uid]);
            $db->prepare("INSERT INTO factures (user_id, client_id, consultation_id, numero_facture, date_facture, montant_ht, taux_tva, montant_tva, montant_ttc, statut, mentions_legales)
                    VALUES (?, ?, ?, ?, CURDATE(), ?, 0, 0, ?, 'brouillon', ?)")
                ->execute([$uid, (int)$paiement['client_id'], $paiement['consultation_id'], factureNumeroProvisoire(), $montant, $montant, factureMentionsDefaut((string)($st->fetchColumn() ?: ''))]);
            $id = (int)$db->lastInsertId();
            $db->prepare('INSERT INTO facture_lignes (facture_id, description, quantite, prix_unitaire, montant) VALUES (?, ?, 1, ?, ?)')
                ->execute([$id, mb_substr($paiement['libelle'], 0, 250), $montant, $montant]);
        }
        $db->prepare('UPDATE paiements_seance SET facture_id = ? WHERE id = ?')->execute([$id, (int)$paiement['id']]);
        $db->commit();
    } catch (Throwable $e) {
        $db->rollBack();
        throw $e;
    }
    return factureManque($db, $uid) === null ? $id : null;
}

/** Phrase d'état après un règlement noté comme reçu. */
function paySeanceBilan(PDO $db, int $paiementId): string
{
    $st = $db->prepare('SELECT f.statut, f.numero_facture FROM paiements_seance p LEFT JOIN factures f ON f.id = p.facture_id WHERE p.id = ?');
    $st->execute([$paiementId]);
    $f = $st->fetch();
    return match ($f['statut'] ?? null) {
        null => '.',
        'payee' => ' (facture ' . factureNumeroAffiche($f['numero_facture']) . ' payée).',
        default => '. Une facture est prête en brouillon : complétez votre SIRET et votre adresse dans « Réglages › Cabinet et factures » pour l\'émettre.',
    };
}

/**
 * Encaissements par mois (euros), [1 => …, 12 => …] : factures payées, plus
 * les règlements reçus dont la facture n'est pas (encore) payée, moins les
 * remboursements partiels faits dans Stripe (un avoir compte déjà le reste).
 */
function payEncaissements(PDO $db, int $userId, int $annee): array
{
    $mois = array_fill(1, 12, 0.0);
    foreach (["SELECT MONTH(date_paiement) m, SUM(montant_ttc) ca FROM factures WHERE user_id = ? AND statut = 'payee' AND YEAR(date_paiement) = ? GROUP BY m",
        "SELECT MONTH(p.payee_at) m, SUM(p.montant_cents) / 100 ca FROM paiements_seance p LEFT JOIN factures f ON f.id = p.facture_id
            WHERE p.user_id = ? AND p.statut = 'paye' AND (f.id IS NULL OR f.statut <> 'payee') AND YEAR(p.payee_at) = ? GROUP BY m",
        "SELECT MONTH(p.rembourse_at) m, -SUM(p.rembourse_cents) / 100 ca FROM paiements_seance p
            WHERE p.user_id = ? AND p.statut = 'paye' AND p.rembourse_cents > 0 AND YEAR(p.rembourse_at) = ?
              AND NOT EXISTS (SELECT 1 FROM factures a WHERE a.avoir_de = p.facture_id) GROUP BY m"] as $sql) {
        try {
            $st = $db->prepare($sql);
            $st->execute([$userId, $annee]);
            foreach ($st->fetchAll() as $l) {
                $mois[(int)$l['m']] += (float)$l['ca'];
            }
        } catch (PDOException $e) {
            // table des règlements créée au prochain déploiement
        }
    }
    return $mois;
}

/**
 * Ouvre une page de paiement Stripe (Checkout) sur le compte du praticien.
 * Paiement direct : l'argent va sur son compte, la commission sur celui de
 * NaturoVisio. @return string adresse de la page Stripe @throws RuntimeException
 */
function stripeCheckout(PDO $db, array $paiement): string
{
    $p = payPraticien($db, (int)$paiement['user_id']);
    if (!payCarteOfferte($p, $paiement['contexte'])) {
        throw new RuntimeException("Le paiement par carte n'est pas disponible pour cette séance.");
    }
    $retour = payUrlAbsolue('payer', ['t' => $paiement['token']]);
    $donnees = [
        'mode' => 'payment',
        'locale' => 'fr',
        'client_reference_id' => (string)$paiement['id'],
        'line_items' => [['quantity' => 1, 'price_data' => ['currency' => 'eur', 'unit_amount' => (int)$paiement['montant_cents'],
            'product_data' => ['name' => mb_substr($paiement['libelle'], 0, 200)]]]],
        'metadata' => ['paiement_id' => (string)$paiement['id'], 'token' => $paiement['token']],
        'payment_intent_data' => ['metadata' => ['paiement_id' => (string)$paiement['id']]],
        'success_url' => $retour . '&retour=ok&session={CHECKOUT_SESSION_ID}',
        'cancel_url' => $retour . '&retour=annule',
    ];
    $commission = payCommission($paiement);
    if ($commission > 0) {
        $donnees['payment_intent_data']['application_fee_amount'] = $commission;
    }
    if (!empty($paiement['email'])) {
        $donnees['customer_email'] = $paiement['email'];
    }
    $session = stripeAppel('POST', '/v1/checkout/sessions', $donnees, null, $p['compte']);
    $url = (string)($session['url'] ?? '');
    if (!preg_match('#^https?://#', $url) || empty($session['id'])) {
        throw new RuntimeException("Stripe n'a pas ouvert la page de paiement.");
    }
    $db->prepare("UPDATE paiements_seance SET stripe_session = ?, stripe_compte = ?, mode_stripe = ?, commission_cents = ? WHERE id = ?")
        ->execute([$session['id'], $p['compte'], payConfig()['mode'], $commission, $paiement['id']]);
    return $url;
}

/**
 * Applique une session Checkout terminée (retour de la cliente ou webhook) :
 * payée, pour ce règlement, sur le bon compte et pour le bon montant.
 */
function stripeAppliquerSession(PDO $db, array $paiement, array $session): bool
{
    if (($session['payment_status'] ?? '') !== 'paid'
        || (string)($session['metadata']['paiement_id'] ?? '') !== (string)$paiement['id']
        || (int)($session['amount_total'] ?? -1) !== (int)$paiement['montant_cents']) {
        return false;
    }
    $pi = $session['payment_intent'] ?? null;
    paySeanceMarquerPaye($db, $paiement, 'stripe', ['paiement' => is_array($pi) ? ($pi['id'] ?? null) : $pi, 'commission' => $paiement['commission_cents']]);
    return true;
}

/** Relit la session Stripe au retour de la cliente. @throws RuntimeException */
function stripeVerifierSession(PDO $db, array $paiement, string $sessionId): bool
{
    if (!preg_match('/^cs_[A-Za-z0-9_]{8,200}$/', $sessionId) || $sessionId !== (string)$paiement['stripe_session'] || !$paiement['stripe_compte']) {
        return false;
    }
    $session = stripeAppel('GET', '/v1/checkout/sessions/' . rawurlencode($sessionId), [], null, $paiement['stripe_compte']);
    return stripeAppliquerSession($db, $paiement, $session);
}

/** Dernier règlement demandé pour une facture ou une demande de RDV. */
function paySeanceLiee(PDO $db, int $userId, string $colonne, int $id): ?array
{
    if (!in_array($colonne, ['facture_id', 'demande_id', 'consultation_id'], true)) {
        return null;
    }
    $st = $db->prepare("SELECT * FROM paiements_seance WHERE user_id = ? AND $colonne = ? ORDER BY statut = 'annule', id DESC LIMIT 1");
    $st->execute([$userId, $id]);
    return $st->fetch() ?: null;
}

/**
 * Bloc « lien de règlement » pour le praticien : état, lien à copier,
 * envoi par e-mail, « reçu » / « annuler ».
 * $retour : champs cachés pour revenir sur la page d'origine.
 */
function payBlocLien(array $pay, ?string $email, array $retour): string
{
    $url = payUrlAbsolue('payer', ['t' => $pay['token']]);
    [$lib, $badge] = payStatuts()[$pay['statut']] ?? [$pay['statut'], 'badge-info'];
    $caches = '';
    foreach ($retour + ['paiement_id' => $pay['id']] as $k => $v) {
        $caches .= '<input type="hidden" name="' . e($k) . '" value="' . e((string)$v) . '">';
    }
    $h = '<div class="pay-bloc"><p style="margin:0 0 .5rem"><span class="badge ' . $badge . '">' . e($lib) . '</span> <strong>'
        . e(payEuros((int)$pay['montant_cents'])) . '</strong> · ' . e($pay['libelle'])
        . ($pay['statut'] === 'paye' && $pay['moyen'] ? ' <span class="text-muted text-sm">(' . e(['stripe' => 'carte en ligne', 'lien' => 'lien de paiement', 'carte' => 'carte au cabinet'][$pay['moyen']] ?? $pay['moyen']) . ')</span>' : '')
        . '</p>';
    if ($pay['statut'] === 'paye' && (int)($pay['rembourse_cents'] ?? 0) > 0) {
        $h .= '<p class="text-sm" style="margin:0">Dont <strong>' . e(payEuros((int)$pay['rembourse_cents'])) . '</strong> remboursés au client depuis Stripe'
            . ($pay['rembourse_at'] ? ' le ' . e(date('d/m/Y', strtotime($pay['rembourse_at']))) : '') . ' : déjà retirés de vos encaissements.</p>';
    }
    if ($pay['statut'] === 'a_payer') {
        $corps = "Bonjour,\n\nVoici le lien pour régler votre séance (" . payEuros((int)$pay['montant_cents']) . ") :\n" . $url . "\n\nBelle journée.";
        $h .= '<div class="d-flex gap-1" style="flex-wrap:wrap;align-items:center">'
            . '<input type="text" class="form-control" readonly value="' . e($url) . '" onclick="this.select()" style="flex:1;min-width:220px;font-size:.85rem">'
            . '<button type="button" class="btn btn-secondary btn-sm" onclick="navigator.clipboard&&navigator.clipboard.writeText(this.previousElementSibling.value).then(()=>{this.textContent=\'Copié ✓\'})">Copier</button>'
            . ($email ? '<a class="btn btn-secondary btn-sm" href="mailto:' . e($email) . '?subject=' . rawurlencode('Règlement de votre séance') . '&body=' . rawurlencode($corps) . '">Envoyer par e-mail</a>' : '')
            . '</div><form method="POST" class="d-flex gap-1" style="flex-wrap:wrap;margin-top:.5rem;align-items:center">'
            . '<input type="hidden" name="action" value="paiement-maj">' . $caches
            . '<select name="moyen" class="form-control" style="width:auto;font-size:.85rem" aria-label="Moyen utilisé"><option value="virement">Virement</option><option value="especes">Espèces</option><option value="cheque">Chèque</option><option value="carte">Carte au cabinet</option><option value="lien">Mon lien de paiement</option></select>'
            . '<button type="submit" name="quoi" value="paye" class="btn btn-outline btn-sm">Noter comme reçu</button>'
            . '<button type="submit" name="quoi" value="annuler" class="btn btn-outline btn-sm" onclick="return confirm(\'Annuler ce lien de règlement ?\')">Annuler le lien</button></form>';
    }
    return $h . '</div>';
}
