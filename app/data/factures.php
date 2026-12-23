<?php
/**
 * Numérotation des factures : un numéro continu (F2027-0001, F2027-0002…)
 * n'est attribué qu'à l'émission (envoi ou encaissement). Un brouillon porte
 * un numéro provisoire : le supprimer ne laisse donc pas de trou dans la
 * suite, ce que la loi interdit.
 */

const FACTURE_PROVISOIRE = 'BROUILLON-';

/** Mention obligatoire en franchise de TVA (micro-entreprise). */
const FACTURE_MENTION_TVA = 'TVA non applicable, art. 293 B du CGI';

function factureNumeroProvisoire(): string
{
    return FACTURE_PROVISOIRE . bin2hex(random_bytes(6));
}

function factureEstProvisoire(?string $numero): bool
{
    return str_starts_with((string)$numero, FACTURE_PROVISOIRE);
}

/** Numéro à afficher : « Brouillon » tant que la facture n'est pas émise. */
function factureNumeroAffiche(?string $numero): string
{
    return factureEstProvisoire($numero) ? 'Brouillon' : (string)$numero;
}

/**
 * Attribue le numéro définitif d'une facture encore provisoire (sans effet
 * sinon). À appeler AVANT de la faire sortir du statut brouillon. Le verrou
 * sur les factures du praticien évite deux numéros identiques si deux
 * émissions arrivent en même temps.
 */
function factureAttribuerNumero(PDO $db, int $factureId, int $userId): ?string
{
    $dejaEnTransaction = $db->inTransaction();
    if (!$dejaEnTransaction) {
        $db->beginTransaction();
    }
    try {
        $st = $db->prepare("SELECT numero_facture, date_facture FROM factures WHERE id = ? AND user_id = ? FOR UPDATE");
        $st->execute([$factureId, $userId]);
        $f = $st->fetch();
        if (!$f || !factureEstProvisoire($f['numero_facture'])) {
            if (!$dejaEnTransaction) {
                $db->commit();
            }
            return $f ? (string)$f['numero_facture'] : null;
        }
        $annee = substr((string)($f['date_facture'] ?: date('Y-m-d')), 0, 4);
        $prefixe = 'F' . $annee . '-';
        $st = $db->prepare("SELECT numero_facture FROM factures WHERE user_id = ? AND numero_facture LIKE ? FOR UPDATE");
        $st->execute([$userId, $prefixe . '%']);
        $max = 0;
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $n) {
            if (preg_match('/^F\d{4}-(\d+)$/', (string)$n, $m)) {
                $max = max($max, (int)$m[1]);
            }
        }
        $numero = $prefixe . str_pad((string)($max + 1), 4, '0', STR_PAD_LEFT);
        $db->prepare("UPDATE factures SET numero_facture = ? WHERE id = ? AND user_id = ?")->execute([$numero, $factureId, $userId]);
        if (!$dejaEnTransaction) {
            $db->commit();
        }
        return $numero;
    } catch (Throwable $e) {
        if (!$dejaEnTransaction && $db->inTransaction()) {
            $db->rollBack();
        }
        throw $e;
    }
}

/** Mentions par défaut : celles du praticien, avec la mention de TVA si elle manque. */
/** Mentions proposées tant que le praticien n'a pas écrit les siennes. */
const FACTURE_MENTIONS_DEFAUT = 'Naturopathe - Non conventionné - Règlement à réception';

/** Identité portée sur les factures : le cabinet (Paramètres), sinon le profil. */
function factureEmetteur(PDO $db, int $userId): array
{
    $st = $db->prepare("SELECT u.siret, u.adresse, u.telephone, u.email, s.siret AS s_siret, s.adresse_cabinet, s.telephone_cabinet, s.email_cabinet FROM users u LEFT JOIN user_settings s ON s.user_id = u.id WHERE u.id = ?");
    $st->execute([$userId]);
    $l = $st->fetch() ?: [];
    return [
        'siret' => trim((string)($l['s_siret'] ?? '')) ?: trim((string)($l['siret'] ?? '')),
        'adresse' => trim((string)($l['adresse_cabinet'] ?? '')) ?: trim((string)($l['adresse'] ?? '')),
        'telephone' => trim((string)($l['telephone_cabinet'] ?? '')) ?: trim((string)($l['telephone'] ?? '')),
        'email' => trim((string)($l['email_cabinet'] ?? '')) ?: trim((string)($l['email'] ?? '')),
    ];
}

/** Ce qui manque pour émettre une facture en règle (null = rien). */
function factureManque(PDO $db, int $userId): ?string
{
    $em = factureEmetteur($db, $userId);
    $manque = array_keys(array_filter(['votre SIRET' => $em['siret'] === '', 'votre adresse' => $em['adresse'] === '']));
    return $manque ? 'Avant d\'émettre une facture, renseignez ' . implode(' et ', $manque) . ' dans « Réglages › Cabinet et factures » : c\'est obligatoire sur une facture.' : null;
}

function factureMentionsDefaut(?string $mentions): string
{
    $mentions = trim((string)$mentions);
    if ($mentions === '') {
        $mentions = FACTURE_MENTIONS_DEFAUT;
    }
    if (stripos($mentions, '293 B') === false && stripos($mentions, 'TVA') === false) {
        $mentions .= "\n" . FACTURE_MENTION_TVA;
    }
    return $mentions;
}
