<?php
/**
 * Export RGPD du dossier d'une cliente : page lisible (à imprimer ou
 * enregistrer en PDF) ou fichier JSON (?format=json), à lui remettre sur demande.
 */
require_once __DIR__ . '/../data/rgpd.php';
$db = getDB();
$userId = currentUserId();
$clientId = (int)getGet('id');
$dossier = rgpdExport($db, $userId, $clientId);
if ($dossier === null) {
    redirect('clients');
}
$fiche = $dossier['Fiche'][0];
$nomFichier = 'dossier-' . preg_replace('/[^a-z0-9]+/', '-', strtolower(iconv('UTF-8', 'ASCII//TRANSLIT', $fiche['prenom'] . ' ' . $fiche['nom']) ?: 'cliente')) . '-' . date('Y-m-d');

/** Décode une valeur JSON stockée en texte, pour un export lisible. */
$decoder = static function ($v) {
    if (is_string($v) && $v !== '' && ($v[0] === '{' || $v[0] === '[')) {
        $d = json_decode($v, true);
        if (json_last_error() === JSON_ERROR_NONE) {
            return $d;
        }
    }
    return $v;
};

if (getGet('format') === 'json') {
    $sortie = ['export' => ['date' => date('c'), 'logiciel' => APP_NAME]];
    foreach ($dossier as $section => $lignes) {
        $sortie[$section] = array_map(static fn($l) => array_map($decoder, $l), $lignes);
    }
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . trim($nomFichier, '-') . '.json"');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: no-store');
    echo json_encode($sortie, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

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
header('Cache-Control: no-store');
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
<div class="actions">
    <button type="button" onclick="window.print()">Imprimer / enregistrer en PDF</button>
    <a href="<?= url('client-export', ['id' => $clientId, 'format' => 'json']) ?>">Télécharger le fichier de données (format JSON, pour la portabilité RGPD)</a>
    <a class="sec" href="<?= url('client-view', ['id' => $clientId]) ?>">Retour au dossier</a>
</div>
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
