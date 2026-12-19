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

/** Moyens de paiement qu'un praticien peut proposer. */
function payModes(): array
{
    return [
        'stripe'    => ['Carte bancaire en ligne', 'La cliente paie par carte, Apple Pay ou Google Pay. L\'argent arrive sur votre compte Stripe.'],
        'lien'      => ['Mon lien de paiement', 'Un lien que vous avez déjà (SumUp, PayPal, Lydia Pro, lien Stripe…).'],
        'virement'  => ['Virement bancaire', 'La cliente reçoit votre IBAN et fait le virement elle-même.'],
        'sur_place' => ['Au cabinet', 'Espèces, chèque ou carte sur votre terminal, lors d\'une séance en présentiel.'],
    ];
}

/** Moments où la cliente peut payer par carte en ligne. */
function payMoments(): array
{
    return [
        'reservation' => ['À la réservation', 'Quand elle demande un rendez-vous sur votre page : moins de rendez-vous manqués.'],
        'avant_visio' => ['Avant d\'entrer en visio', 'Dans la salle d\'attente : rien à rembourser si la séance est déplacée.'],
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
        'commission_site' => 0.0,               // % sur les clientes venues par naturovisio.fr
        'commission_autres' => 0.0,             // % sur les autres clientes du praticien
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
    return ['Table des moyens de paiement vérifiée (praticien_paiements).'];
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
function stripeAppel(string $methode, string $chemin, array $donnees = [], ?string $cle = null): array
{
    $cle ??= payCle();
    if ($cle === null) {
        throw new RuntimeException('Stripe n\'est pas configuré (Administration > Paiements).');
    }
    if (!function_exists('curl_init')) {
        throw new RuntimeException("L'extension PHP cURL est absente du serveur.");
    }
    $url = STRIPE_API . $chemin;
    $corps = http_build_query($donnees, '', '&', PHP_QUERY_RFC3986);
    $ch = curl_init();
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $cle, 'Stripe-Version: 2024-06-20'],
    ];
    if ($methode === 'GET') {
        $opts[CURLOPT_URL] = $url . ($corps !== '' ? '?' . $corps : '');
    } else {
        $opts[CURLOPT_URL] = $url;
        $opts[CURLOPT_POST] = true;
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
 * Compte « Standard » : il appartient au praticien, qui a son propre tableau
 * de bord Stripe et gère ses remboursements.
 * @throws RuntimeException
 */
function stripeLienInscription(PDO $db, int $userId): string
{
    $cfg = payConfig();
    $p = payPraticien($db, $userId);
    $compte = $p['compte'];
    if (!$compte) {
        $st = $db->prepare("SELECT email, prenom, nom FROM users WHERE id = ?");
        $st->execute([$userId]);
        $u = $st->fetch() ?: [];
        $donnees = ['type' => 'standard', 'country' => 'FR',
            'metadata' => ['naturovisio_user_id' => (string)$userId]];
        if (!empty($u['email']) && filter_var($u['email'], FILTER_VALIDATE_EMAIL)) {
            $donnees['email'] = $u['email'];
        }
        $c = stripeAppel('POST', '/v1/accounts', $donnees);
        $compte = (string)($c['id'] ?? '');
        if (!preg_match('/^acct_[A-Za-z0-9]{8,60}$/', $compte)) {
            throw new RuntimeException('Stripe n\'a pas créé le compte.');
        }
        payPraticienMaj($db, $userId, ['stripe_compte_' . $cfg['mode'] => $compte, 'stripe_pret' => 0, 'stripe_infos_ok' => 0, 'stripe_etat_mode' => $cfg['mode']]);
    }
    $lien = stripeAppel('POST', '/v1/account_links', [
        'account' => $compte,
        'type' => 'account_onboarding',
        'refresh_url' => payUrlAbsolue('paiements', ['stripe' => 'relancer']),
        'return_url' => payUrlAbsolue('paiements', ['stripe' => 'retour']),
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
