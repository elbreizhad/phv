<?php
/**
 * Double authentification (codes à 6 chiffres d'une appli comme Google
 * Authenticator, norme TOTP RFC 6238) et codes de secours à usage unique.
 *
 * La clé est gardée en base ; les codes de secours n'y sont que hachés.
 * Un code déjà utilisé est refusé (totp_dernier = dernier intervalle accepté).
 */
require_once __DIR__ . '/comptes.php';

const TOTP_PERIODE = 30;
const TOTP_ATTENTE = 600; // secondes entre le mot de passe et le code
const TOTP_NB_SECOURS = 8;
const TOTP_ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

function totpNouvelleCle(): string
{
    $cle = '';
    foreach (str_split(random_bytes(32)) as $o) {
        $cle .= TOTP_ALPHABET[ord($o) & 31];
    }
    return $cle;
}

function totpBase32(string $cle): string
{
    $bits = '';
    foreach (str_split(strtoupper($cle)) as $c) {
        $v = strpos(TOTP_ALPHABET, $c);
        if ($v !== false) {
            $bits .= str_pad(decbin($v), 5, '0', STR_PAD_LEFT);
        }
    }
    $out = '';
    foreach (str_split($bits, 8) as $o) {
        if (strlen($o) === 8) {
            $out .= chr(bindec($o));
        }
    }
    return $out;
}

function totpCode(string $cle, int $intervalle): string
{
    $h = hash_hmac('sha1', pack('J', $intervalle), totpBase32($cle), true);
    $o = ord($h[19]) & 15;
    $n = unpack('N', substr($h, $o, 4))[1] & 0x7fffffff;
    return str_pad((string)($n % 1000000), 6, '0', STR_PAD_LEFT);
}

/** Intervalle correspondant au code (30 s de décalage toléré), ou null. */
function totpIntervalle(string $cle, string $code, ?int $maintenant = null): ?int
{
    $code = preg_replace('/\D/', '', $code);
    if (strlen($code) !== 6) {
        return null;
    }
    $t = intdiv($maintenant ?? time(), TOTP_PERIODE);
    foreach ([$t, $t - 1, $t + 1] as $i) {
        if (hash_equals(totpCode($cle, $i), $code)) {
            return $i;
        }
    }
    return null;
}

/** Adresse lue par l'appli d'authentification (dans le QR code). */
function totpAdresse(string $cle, string $compte): string
{
    return 'otpauth://totp/' . rawurlencode(APP_NAME . ':' . $compte) . '?secret=' . $cle . '&issuer=' . rawurlencode(APP_NAME);
}

/** Active la double authentification et renvoie les codes de secours (montrés une seule fois). */
function totpActiver(PDO $db, int $userId, string $cle, int $intervalle): array
{
    $codes = $hachages = [];
    for ($i = 0; $i < TOTP_NB_SECOURS; $i++) {
        $c = bin2hex(random_bytes(5));
        $codes[] = substr($c, 0, 5) . '-' . substr($c, 5);
        $hachages[] = hash('sha256', $c);
    }
    $db->prepare("UPDATE users SET totp_cle = ?, totp_secours = ?, totp_dernier = ? WHERE id = ?")
        ->execute([$cle, json_encode($hachages), $intervalle, $userId]);
    return $codes;
}

function totpDesactiver(PDO $db, int $userId): void
{
    $db->prepare("UPDATE users SET totp_cle = NULL, totp_secours = NULL, totp_dernier = 0 WHERE id = ?")->execute([$userId]);
}

/** Vérifie un code de l'appli ou un code de secours ; chacun ne sert qu'une fois. */
function totpVerifier(PDO $db, int $userId, string $saisie): bool
{
    $st = $db->prepare("SELECT totp_cle, totp_secours FROM users WHERE id = ? AND actif = 1");
    $st->execute([$userId]);
    $u = $st->fetch();
    if (!$u || empty($u['totp_cle'])) {
        return false;
    }
    $i = totpIntervalle($u['totp_cle'], $saisie);
    if ($i !== null) {
        $maj = $db->prepare("UPDATE users SET totp_dernier = ? WHERE id = ? AND totp_dernier < ?");
        $maj->execute([$i, $userId, $i]);
        return $maj->rowCount() === 1;
    }
    $secours = preg_replace('/[^a-f0-9]/', '', strtolower($saisie));
    $liste = json_decode((string)$u['totp_secours'], true) ?: [];
    $pos = strlen($secours) === 10 ? array_search(hash('sha256', $secours), $liste, true) : false;
    if ($pos === false) {
        return false;
    }
    unset($liste[$pos]);
    $maj = $db->prepare("UPDATE users SET totp_secours = ? WHERE id = ? AND totp_secours = ?");
    $maj->execute([json_encode(array_values($liste)), $userId, $u['totp_secours']]);
    return $maj->rowCount() === 1;
}
