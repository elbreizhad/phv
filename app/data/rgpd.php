<?php
/**
 * RGPD : export du dossier d'une cliente (droit d'accès / portabilité) et
 * effacement (droit à l'oubli) qui conserve les factures émises, que la loi
 * impose de garder 10 ans (art. L123-22 du Code de commerce).
 *
 * Les tables liées sont trouvées dans le schéma (clés étrangères vers
 * clients et consultations) : une table ajoutée plus tard est prise en compte
 * sans modifier ce fichier.
 */

function syncRgpdSchema(PDO $db): array
{
    $cols = $db->query("SHOW COLUMNS FROM clients")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('archive_at', $cols, true)) {
        $db->exec("ALTER TABLE clients ADD COLUMN archive_at DATETIME NULL");
        return ['Colonne clients.archive_at ajoutée (dossiers effacés, factures conservées).'];
    }
    return ['RGPD vérifié.'];
}

/** Tables (=> colonne) ayant une clé étrangère vers $table. */
function rgpdTablesLiees(PDO $db, string $table): array
{
    $st = $db->prepare("SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE
        WHERE TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME = ? AND REFERENCED_COLUMN_NAME = 'id'");
    $st->execute([$table]);
    $res = [];
    foreach ($st->fetchAll() as $r) {
        $res[$r['TABLE_NAME']] = $r['COLUMN_NAME'];
    }
    ksort($res);
    return $res;
}

/** Noms lisibles des tables exportées. */
function rgpdNomTable(string $t): string
{
    return [
        'clients' => 'Fiche',
        'consultations' => 'Consultations',
        'consultation_beta' => 'Notes de séance',
        'consultation_reponses' => 'Réponses de consultation',
        'consultation_synthese' => 'Synthèses de consultation',
        'phv' => "Programmes d'hygiène de vie (ancien format)",
        'phv_beta' => "Programmes d'hygiène de vie",
        'questionnaires_cliente' => 'Questionnaires',
        'questionnaires_pre_consultation' => 'Questionnaires avant consultation',
        'factures' => 'Factures',
        'rendez_vous' => 'Rendez-vous',
        'client_mesures' => 'Mesures',
        'client_objectifs' => 'Objectifs',
        'client_documents' => 'Documents',
        'bilans_alimentaires' => 'Bilans alimentaires',
        'communications' => 'Échanges',
        'paiements_seance' => 'Règlements en ligne',
    ][$t] ?? ucfirst(str_replace('_', ' ', $t));
}

/** Colonnes techniques ou secrètes jamais exportées. */
function rgpdColonneExclue(string $col): bool
{
    return in_array($col, ['user_id'], true)
        || preg_match('/token|hash|secret|stripe|cle_|_cle$|salle/i', $col) === 1;
}

/** Tables jamais exportées (techniques, sans donnée propre à la cliente). */
function rgpdTableExclue(string $t): bool
{
    return preg_match('/^(visio|ia_|login_)/', $t) === 1;
}

function rgpdNettoyerLignes(array $lignes): array
{
    return array_map(static function (array $l): array {
        foreach (array_keys($l) as $k) {
            if (rgpdColonneExclue($k)) {
                unset($l[$k]);
            }
        }
        return $l;
    }, $lignes);
}

/**
 * Tout le dossier d'une cliente : ['Fiche' => [ligne], 'Consultations' => [...], ...].
 * Retourne null si la cliente n'appartient pas au praticien.
 */
function rgpdExport(PDO $db, int $userId, int $clientId): ?array
{
    $st = $db->prepare("SELECT * FROM clients WHERE id = ? AND user_id = ?");
    $st->execute([$clientId, $userId]);
    $client = $st->fetch(PDO::FETCH_ASSOC);
    if (!$client) {
        return null;
    }
    $out = [rgpdNomTable('clients') => rgpdNettoyerLignes([$client])];
    $consultIds = [];
    foreach (rgpdTablesLiees($db, 'clients') as $t => $col) {
        if (rgpdTableExclue($t)) {
            continue;
        }
        $q = $db->prepare("SELECT * FROM `$t` WHERE `$col` = ? ORDER BY id");
        $q->execute([$clientId]);
        $lignes = $q->fetchAll(PDO::FETCH_ASSOC);
        if ($t === 'consultations') {
            $consultIds = array_map('intval', array_column($lignes, 'id'));
        }
        if ($lignes) {
            $out[rgpdNomTable($t)] = rgpdNettoyerLignes($lignes);
        }
    }
    try {
        $q = $db->prepare("SELECT * FROM paiements_seance WHERE client_id = ? AND user_id = ? ORDER BY id");
        $q->execute([$clientId, $userId]);
        if ($lignes = $q->fetchAll(PDO::FETCH_ASSOC)) {
            $out[rgpdNomTable('paiements_seance')] = rgpdNettoyerLignes($lignes);
        }
    } catch (PDOException $e) {
    }
    if ($consultIds) {
        $marques = implode(',', array_fill(0, count($consultIds), '?'));
        foreach (rgpdTablesLiees($db, 'consultations') as $t => $col) {
            if (rgpdTableExclue($t) || isset(rgpdTablesLiees($db, 'clients')[$t])) {
                continue; // déjà pris par client_id
            }
            $q = $db->prepare("SELECT * FROM `$t` WHERE `$col` IN ($marques) ORDER BY id");
            $q->execute($consultIds);
            $lignes = $q->fetchAll(PDO::FETCH_ASSOC);
            if ($lignes) {
                $out[rgpdNomTable($t)] = rgpdNettoyerLignes($lignes);
            }
        }
    }
    return $out;
}

/** Nombre de factures émises (hors brouillons), à conserver. */
function rgpdFacturesEmises(PDO $db, int $clientId): int
{
    $st = $db->prepare("SELECT COUNT(*) FROM factures WHERE client_id = ? AND numero_facture NOT LIKE 'BROUILLON-%'");
    $st->execute([$clientId]);
    return (int)$st->fetchColumn();
}

/**
 * Efface le dossier. Sans facture émise : suppression complète.
 * Avec factures : tout le reste est supprimé, la fiche ne garde que nom,
 * prénom et adresse (nécessaires aux factures) et disparaît des listes.
 * @return string 'supprime' | 'archive' | '' (introuvable)
 */
function rgpdEffacer(PDO $db, int $userId, int $clientId): string
{
    $st = $db->prepare("SELECT id FROM clients WHERE id = ? AND user_id = ?");
    $st->execute([$clientId, $userId]);
    if (!$st->fetch()) {
        return '';
    }
    rgpdEffacerPaiements($db, $userId, $clientId);
    if (rgpdFacturesEmises($db, $clientId) === 0) {
        $db->prepare("DELETE FROM clients WHERE id = ? AND user_id = ?")->execute([$clientId, $userId]);
        return 'supprime';
    }
    $liees = rgpdTablesLiees($db, 'clients');
    $db->beginTransaction();
    try {
        $db->prepare("DELETE FROM factures WHERE client_id = ? AND numero_facture LIKE 'BROUILLON-%'")->execute([$clientId]);
        foreach ($liees as $t => $col) {
            if ($t === 'factures') {
                continue;
            }
            $db->prepare("DELETE FROM `$t` WHERE `$col` = ?")->execute([$clientId]);
        }
        $garder = ['id', 'user_id', 'nom', 'prenom', 'adresse', 'created_at', 'updated_at', 'archive_at'];
        $sets = [];
        foreach ($db->query("SHOW COLUMNS FROM clients")->fetchAll(PDO::FETCH_ASSOC) as $c) {
            if (!in_array($c['Field'], $garder, true) && $c['Null'] === 'YES') {
                $sets[] = '`' . $c['Field'] . '` = NULL';
            }
        }
        $sets[] = 'archive_at = NOW()';
        $db->prepare("UPDATE clients SET " . implode(', ', $sets) . " WHERE id = ? AND user_id = ?")->execute([$clientId, $userId]);
        $db->commit();
    } catch (Throwable $e) {
        $db->rollBack();
        throw $e;
    }
    return 'archive';
}

/** Règlements en ligne : non payés supprimés ; payés gardés (comptabilité) sans l'e-mail. */
function rgpdEffacerPaiements(PDO $db, int $userId, int $clientId): void
{
    try {
        $db->prepare("DELETE FROM paiements_seance WHERE client_id = ? AND user_id = ? AND statut <> 'paye'")->execute([$clientId, $userId]);
        $db->prepare("UPDATE paiements_seance SET email = NULL WHERE client_id = ? AND user_id = ?")->execute([$clientId, $userId]);
    } catch (PDOException $e) {
        // table absente : rien à faire
    }
}

/** Nom de fichier sans accents ni espaces pour une fiche cliente. */
function rgpdNomFichier(array $fiche): string
{
    $n = preg_replace('/[^a-z0-9]+/', '-', strtolower(iconv('UTF-8', 'ASCII//TRANSLIT', $fiche['prenom'] . ' ' . $fiche['nom']) ?: 'client'));
    return trim($n, '-') ?: 'client';
}

/** Décode une valeur JSON stockée en texte, pour un export lisible. */
function rgpdDecoder($v)
{
    if (is_string($v) && $v !== '' && ($v[0] === '{' || $v[0] === '[')) {
        $d = json_decode($v, true);
        if (json_last_error() === JSON_ERROR_NONE) {
            return $d;
        }
    }
    return $v;
}

/** Dossier au format JSON (portabilité). */
function rgpdJson(array $dossier): string
{
    $sortie = ['export' => ['date' => date('c'), 'logiciel' => APP_NAME]];
    foreach ($dossier as $section => $lignes) {
        $sortie[$section] = array_map(static fn($l) => array_map('rgpdDecoder', $l), $lignes);
    }
    return json_encode($sortie, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

/** Dossier en page lisible ; $actions : boutons (HTML) affichés en haut, jamais imprimés. */
function rgpdHtml(array $dossier, string $actions = ''): string
{
    $fiche = $dossier['Fiche'][0];
    $decoder = 'rgpdDecoder';
    $libelle = static fn(string $k): string => ucfirst(str_replace('_', ' ', $k));
    $afficher = static function ($v) use (&$afficher): string {
        if (is_array($v)) {
            $h = '<ul>';
            foreach ($v as $k => $x) {
                if ($x === null || $x === '' || $x === []) {
                    continue;
                }
                $h .= '<li>' . (is_int($k) ? '' : '<em>' . e(ucfirst(str_replace('_', ' ', (string)$k))) . ' :</em> ') . $afficher($x) . '</li>';
            }
            return $h . '</ul>';
        }
        if (is_bool($v)) {
            return $v ? 'oui' : 'non';
        }
        return nl2br(e((string)$v));
    };
    ob_start();
    ?><!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>Dossier de <?= e($fiche['prenom'] . ' ' . $fiche['nom']) ?></title>
<style>
    body { font-family: system-ui, -apple-system, Segoe UI, sans-serif; color: #2b2b2b; background: #fff; max-width: 860px; margin: 0 auto; padding: 24px 16px 48px; line-height: 1.5; }
    h1 { font-size: 1.5rem; margin: 0 0 .25rem; }
    h2 { font-size: 1.15rem; border-bottom: 2px solid #4a6741; padding-bottom: .25rem; margin-top: 2rem; }
    .meta { color: #666; font-size: .9rem; }
    .bloc { border: 1px solid #e5e0d8; border-radius: 8px; padding: .5rem 1rem; margin: .75rem 0; break-inside: avoid; }
    dl { display: grid; grid-template-columns: minmax(140px, 220px) 1fr; gap: .25rem 1rem; margin: .5rem 0; }
    dt { color: #666; } dd { margin: 0; overflow-wrap: anywhere; }
    ul { margin: 0; padding-left: 1.1rem; }
    .actions { display: flex; gap: .5rem; flex-wrap: wrap; margin: 1rem 0; }
    .actions a, .actions button { font: inherit; padding: .5rem .9rem; border-radius: 6px; border: 1px solid #4a6741; background: #4a6741; color: #fff; text-decoration: none; cursor: pointer; }
    .actions a.sec { background: #fff; color: #4a6741; }
    @media (max-width: 560px) { dl { grid-template-columns: 1fr; } dt { font-weight: 600; } }
    @media print { .actions { display: none; } body { padding: 0; } }
</style>
</head>
<body>
<?= $actions ?>
<h1>Dossier de <?= e($fiche['prenom'] . ' ' . $fiche['nom']) ?></h1>
<p class="meta">Données personnelles détenues par votre praticien(ne), exportées le <?= e(date('d/m/Y à H:i')) ?> depuis <?= e(APP_NAME) ?> (droit d'accès, article 15 du RGPD).</p>
<?php foreach ($dossier as $section => $lignes): ?>
    <h2><?= e($section) ?><?= count($lignes) > 1 ? ' (' . count($lignes) . ')' : '' ?></h2>
    <?php foreach ($lignes as $ligne): ?>
        <div class="bloc"><dl>
        <?php foreach ($ligne as $k => $v): $v = $decoder($v); if ($v === null || $v === '' || $v === []) { continue; } ?>
            <dt><?= e($libelle((string)$k)) ?></dt><dd><?= $afficher($v) ?></dd>
        <?php endforeach; ?>
        </dl></div>
    <?php endforeach; ?>
<?php endforeach; ?>
</body>
</html>
    <?php
    return (string)ob_get_clean();
}
