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
        // Numéros et dates avancent ensemble : jamais plus tôt que la dernière facture émise
        $st = $db->prepare("SELECT MAX(date_facture) FROM factures WHERE user_id = ? AND numero_facture LIKE 'F%-%'");
        $st->execute([$userId]);
        $derniere = (string)$st->fetchColumn();
        if ($derniere !== '' && (string)$f['date_facture'] < $derniere) {
            $f['date_facture'] = max($derniere, date('Y-m-d'));
            $db->prepare("UPDATE factures SET date_facture = ?, date_echeance = IF(date_echeance < ?, ?, date_echeance) WHERE id = ? AND user_id = ?")
                ->execute([$f['date_facture'], $f['date_facture'], $f['date_facture'], $factureId, $userId]);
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

/** Pourquoi ce brouillon ne peut pas être émis (null : rien ne s'y oppose). */
function factureRefusEmission(array $f): ?string
{
    if (!factureEstProvisoire($f['numero_facture'])) {
        return null;
    }
    if ((float)$f['montant_ttc'] <= 0) {
        return 'Une facture à 0 € ne peut pas être émise : gardez-la en brouillon ou supprimez-la.';
    }
    return (string)$f['date_facture'] > date('Y-m-d') ? 'Cette facture porte une date future : modifiez sa date avant de l\'émettre.' : null;
}

/** Une facture envoyée dont l'échéance est passée est en retard. */
const FACTURE_SQL_RETARD = "(statut = 'en_retard' OR (statut = 'envoyee' AND date_echeance IS NOT NULL AND date_echeance < CURDATE()))";

/** Statut à afficher : [libellé, classe du badge]. */
function factureStatutAffiche(array $f): array
{
    if ((float)$f['montant_ttc'] < 0) {
        return ['Avoir', 'badge-secondary'];
    }
    if ($f['statut'] === 'envoyee' && !empty($f['date_echeance']) && $f['date_echeance'] < date('Y-m-d')) {
        return [FACTURE_STATUTS['en_retard']['label'], FACTURE_STATUTS['en_retard']['badge']];
    }
    return [FACTURE_STATUTS[$f['statut']]['label'] ?? (string)$f['statut'], FACTURE_STATUTS[$f['statut']]['badge'] ?? 'badge-info'];
}

/** Avoir déjà établi pour cette facture (null sinon). */
function factureAvoirDe(PDO $db, int $factureId): ?array
{
    try {
        $st = $db->prepare('SELECT id, numero_facture, date_facture FROM factures WHERE avoir_de = ?');
        $st->execute([$factureId]);
        return $st->fetch() ?: null;
    } catch (PDOException $e) {
        return null; // colonne créée à la prochaine mise à niveau
    }
}

/**
 * Annule une facture émise par un avoir (montants négatifs, numéro à la suite).
 * Pas encore payée : elle passe à « Annulée ». Déjà payée : elle reste payée et
 * l'avoir est compté comme remboursé aujourd'hui, le chiffre d'affaires suit.
 * Renvoie l'id de l'avoir (celui qui existe déjà, le cas échéant).
 */
function factureAvoir(PDO $db, int $factureId, int $userId): int
{
    $deja = $db->inTransaction();
    if (!$deja) {
        $db->beginTransaction();
    }
    try {
        $st = $db->prepare('SELECT * FROM factures WHERE id = ? AND user_id = ? FOR UPDATE');
        $st->execute([$factureId, $userId]);
        $f = $st->fetch();
        if (!$f || factureEstProvisoire($f['numero_facture']) || (float)$f['montant_ttc'] <= 0) {
            throw new RuntimeException("Seule une facture émise peut être annulée par un avoir.");
        }
        $id = (int)(factureAvoirDe($db, $factureId)['id'] ?? 0);
        if (!$id) {
            if ($f['statut'] === 'annulee') {
                throw new RuntimeException('Cette facture est déjà annulée.');
            }
            $payee = $f['statut'] === 'payee';
            $db->prepare("INSERT INTO factures (user_id, client_id, consultation_id, numero_facture, date_facture, montant_ht, taux_tva, montant_tva, montant_ttc, statut, mode_paiement, date_paiement, notes, mentions_legales, avoir_de)
                    VALUES (?, ?, ?, ?, CURDATE(), ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")
                ->execute([$userId, $f['client_id'], $f['consultation_id'], factureNumeroProvisoire(), -$f['montant_ht'], $f['taux_tva'], -$f['montant_tva'], -$f['montant_ttc'],
                    $payee ? 'payee' : 'annulee', $f['mode_paiement'], $payee ? date('Y-m-d') : null,
                    'Avoir annulant la facture ' . $f['numero_facture'] . ' du ' . date('d/m/Y', strtotime($f['date_facture'])) . '.', $f['mentions_legales'], $factureId]);
            $id = (int)$db->lastInsertId();
            $db->prepare('INSERT INTO facture_lignes (facture_id, description, quantite, prix_unitaire, montant) SELECT ?, description, quantite, -prix_unitaire, -montant FROM facture_lignes WHERE facture_id = ? ORDER BY id')
                ->execute([$id, $factureId]);
            factureAttribuerNumero($db, $id, $userId);
            if (!$payee) {
                $db->prepare("UPDATE factures SET statut = 'annulee' WHERE id = ? AND user_id = ?")->execute([$factureId, $userId]);
            }
        }
        if (!$deja) {
            $db->commit();
        }
        return $id;
    } catch (Throwable $e) {
        if (!$deja && $db->inTransaction()) {
            $db->rollBack();
        }
        throw $e;
    }
}

/**
 * Ce qu'il faut pour facturer une séance : client, facture déjà faite, ligne à
 * proposer (règlement demandé, sinon tarif du rendez-vous ou de sa prestation).
 */
function factureSeance(PDO $db, int $consultId, int $userId): ?array
{
    $st = $db->prepare('SELECT client_id FROM consultations WHERE id = ? AND user_id = ?');
    $st->execute([$consultId, $userId]);
    if (!($clientId = (int)$st->fetchColumn())) {
        return null;
    }
    require_once __DIR__ . '/paiements.php';
    payRelierSeance($db, $userId, $consultId);
    $lire = static function (string $sql) use ($db, $consultId, $userId): array {
        try {
            $st = $db->prepare($sql);
            $st->execute([$consultId, $userId]);
            return $st->fetch() ?: [];
        } catch (PDOException $e) {
            return []; // colonnes créées à la prochaine mise à niveau
        }
    };
    $deja = $lire("SELECT id FROM factures f WHERE consultation_id = ? AND user_id = ? AND statut <> 'annulee' AND montant_ttc >= 0
        AND NOT EXISTS (SELECT 1 FROM factures a WHERE a.avoir_de = f.id) ORDER BY id DESC LIMIT 1");
    $ligne = $lire("SELECT libelle AS description, montant_cents / 100 AS prix_unitaire FROM paiements_seance WHERE consultation_id = ? AND user_id = ? AND statut = 'a_payer' ORDER BY id DESC LIMIT 1")
        ?: $lire("SELECT COALESCE(NULLIF(r.prestation_nom, ''), p.nom, 'Séance de naturopathie') AS description, COALESCE(r.tarif, p.tarif) AS prix_unitaire
            FROM rendez_vous r LEFT JOIN prestations p ON p.id = r.prestation_id AND p.user_id = r.user_id WHERE r.consultation_id = ? AND r.user_id = ? ORDER BY r.id DESC LIMIT 1");
    return ['client_id' => $clientId, 'facture_id' => (int)($deja['id'] ?? 0),
        'ligne' => (float)($ligne['prix_unitaire'] ?? 0) > 0 ? ['description' => $ligne['description'], 'quantite' => 1, 'prix_unitaire' => (float)$ligne['prix_unitaire']] : null];
}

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
