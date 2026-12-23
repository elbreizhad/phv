<?php
/**
 * Demandes de rendez-vous de la page publique : de la demande au rendez-vous
 * (fiche client reprise ou créée, agenda prérempli, demande classée).
 */

/** Colonne qui relie une demande à la fiche client créée ou reprise. */
function syncDemandesSchema(PDO $db): array
{
    if (!$db->query("SHOW TABLES LIKE 'demandes_rdv'")->fetchColumn()) {
        return []; // créée avec le site public
    }
    $cols = $db->query('SHOW COLUMNS FROM demandes_rdv')->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('client_id', $cols, true)) {
        $db->exec('ALTER TABLE demandes_rdv ADD COLUMN client_id INT NULL');
        return ['Colonne demandes_rdv.client_id ajoutée.'];
    }
    return [];
}

/** Une demande du praticien (null si elle n'est pas à lui). */
function demandeLire(PDO $db, int $userId, int $id): ?array
{
    $st = $db->prepare('SELECT * FROM demandes_rdv WHERE id = ? AND user_id = ?');
    $st->execute([$id, $userId]);
    return $st->fetch() ?: null;
}

/** Fiche déjà reliée, ou même personne (e-mail, nom et prénom identiques). 0 si aucune. */
function demandeClient(PDO $db, int $userId, array $d): int
{
    if (!empty($d['client_id'])) {
        $st = $db->prepare('SELECT id FROM clients WHERE id = ? AND user_id = ? AND archive_at IS NULL');
        $st->execute([(int)$d['client_id'], $userId]);
        if ($id = (int)$st->fetchColumn()) {
            return $id;
        }
    }
    $st = $db->prepare("SELECT id FROM clients WHERE user_id = ? AND archive_at IS NULL AND email = ? AND nom = ? AND prenom = ? ORDER BY id LIMIT 1");
    $st->execute([$userId, trim((string)$d['email']), trim((string)$d['nom']), trim((string)$d['prenom'])]);
    return (int)$st->fetchColumn();
}

/** Relie la demande à une fiche. */
function demandeRelier(PDO $db, int $userId, int $id, int $clientId): void
{
    try {
        $db->prepare('UPDATE demandes_rdv SET client_id = ? WHERE id = ? AND user_id = ?')->execute([$clientId, $id, $userId]);
    } catch (PDOException $e) {
        // colonne créée à la prochaine mise à niveau : la fiche se retrouve par l'e-mail et le nom
    }
}

/** La fiche de la personne, créée avec ses seules coordonnées si elle n'existe pas. */
function demandeClientOuCreer(PDO $db, int $userId, array $d): int
{
    $id = demandeClient($db, $userId, $d);
    if (!$id) {
        $db->prepare('INSERT INTO clients (user_id, nom, prenom, email, telephone, notes) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$userId, trim((string)$d['nom']), trim((string)$d['prenom']), trim((string)$d['email']), (string)($d['telephone'] ?? ''),
                'Fiche créée depuis sa demande de rendez-vous du ' . date('d/m/Y', strtotime((string)$d['created_at'])) . '.']);
        $id = (int)$db->lastInsertId();
    }
    demandeRelier($db, $userId, (int)$d['id'], $id);
    return $id;
}

/** Le rendez-vous est fixé : la demande est classée « Traitée ». */
function demandeClasser(PDO $db, int $userId, int $id): bool
{
    $st = $db->prepare("UPDATE demandes_rdv SET statut = 'traitee' WHERE id = ? AND user_id = ? AND statut <> 'traitee'");
    $st->execute([$id, $userId]);
    return $st->rowCount() > 0;
}
