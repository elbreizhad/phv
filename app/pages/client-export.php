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
$nomFichier = 'dossier-' . rgpdNomFichier($fiche) . '-' . date('Y-m-d');

if (getGet('format') === 'json') {
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $nomFichier . '.json"');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: no-store');
    echo rgpdJson($dossier);
    exit;
}

header('Cache-Control: no-store');
ob_start(); ?>
<div class="actions">
    <button type="button" onclick="window.print()">Imprimer / enregistrer en PDF</button>
    <a href="<?= url('client-export', ['id' => $clientId, 'format' => 'json']) ?>">Télécharger le fichier de données (format JSON, pour la portabilité RGPD)</a>
    <a class="sec" href="<?= url('client-view', ['id' => $clientId]) ?>">Retour au dossier</a>
</div>
<?php
echo rgpdHtml($dossier, (string)ob_get_clean());
