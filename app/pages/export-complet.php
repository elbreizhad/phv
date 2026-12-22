<?php
/**
 * Toutes les données du praticien dans un fichier ZIP : un dossier lisible et
 * un fichier JSON par client, chaque facture émise et la liste des factures.
 * Reste accessible une fois l'essai ou l'abonnement terminé.
 */
require_once __DIR__ . '/../data/rgpd.php';
require_once __DIR__ . '/../data/factures.php';
$db = getDB();
$userId = currentUserId();
set_time_limit(300);

/** La facture telle qu'elle s'imprime, sans l'ouverture automatique de l'impression. */
$factureHtml = static function (int $id): string {
    $_GET['id'] = (string)$id;
    ob_start();
    require __DIR__ . '/facture-export.php';
    return (string)preg_replace('#<script\b.*?</script>#s', '', (string)ob_get_clean());
};

$tmp = tempnam(sys_get_temp_dir(), 'nvx');
$zip = new ZipArchive();
if ($tmp === false || $zip->open($tmp, ZipArchive::OVERWRITE) !== true) {
    flashSet('error', "L'export n'a pas pu être préparé. Réessayez, ou écrivez-nous.");
    redirect('abonnement');
}

$st = $db->prepare("SELECT id FROM clients WHERE user_id = ? ORDER BY nom, prenom");
$st->execute([$userId]);
$nbClients = 0;
foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $id) {
    $dossier = rgpdExport($db, $userId, (int)$id);
    if ($dossier === null) {
        continue;
    }
    $nom = 'dossiers/' . rgpdNomFichier($dossier['Fiche'][0]) . '-' . (int)$id;
    $zip->addFromString("$nom.html", rgpdHtml($dossier));
    $zip->addFromString("$nom.json", rgpdJson($dossier));
    $nbClients++;
}

$st = $db->prepare("SELECT f.id, f.numero_facture, f.date_facture, f.montant_ttc, f.statut, f.mode_paiement, f.date_paiement, c.prenom, c.nom
    FROM factures f JOIN clients c ON c.id = f.client_id
    WHERE f.user_id = ? AND f.numero_facture NOT LIKE 'BROUILLON-%' ORDER BY f.date_facture, f.id");
$st->execute([$userId]);
$factures = $st->fetchAll();
$cellule = static function ($v): string {
    $v = (string)$v;
    if ($v !== '' && strpbrk($v[0], '=+-@') !== false) {
        $v = "'" . $v; // jamais lu comme une formule par un tableur
    }
    return '"' . str_replace('"', '""', $v) . '"';
};
$csv = "\xEF\xBB\xBF" . "Numéro;Date;Client;Montant;Statut;Mode de paiement;Payée le\r\n";
foreach ($factures as $f) {
    $csv .= implode(';', array_map($cellule, [$f['numero_facture'], formatDate($f['date_facture']), $f['prenom'] . ' ' . $f['nom'],
        number_format((float)$f['montant_ttc'], 2, ',', ''), FACTURE_STATUTS[$f['statut']]['label'] ?? $f['statut'],
        MODES_PAIEMENT[$f['mode_paiement']] ?? '', $f['date_paiement'] ? formatDate($f['date_paiement']) : ''])) . "\r\n";
    $zip->addFromString('factures/' . preg_replace('/[^A-Za-z0-9-]/', '-', $f['numero_facture']) . '.html', $factureHtml((int)$f['id']));
}
$zip->addFromString('factures.csv', $csv);
$zip->addFromString('LISEZ-MOI.txt', 'Export ' . APP_NAME . ' du ' . date('d/m/Y à H:i') . "\r\n\r\n"
    . "$nbClients dossier(s) client et " . count($factures) . " facture(s) émise(s).\r\n"
    . "Les fichiers .html s'ouvrent dans votre navigateur, d'où ils s'impriment. Les fichiers .json servent à un autre logiciel.\r\n\r\n"
    . "Ce fichier contient des données de santé : gardez-le dans un endroit protégé. Conservez vos factures 10 ans.\r\n");
$zip->close();

while (ob_get_level() > 0) {
    ob_end_clean();
}
header('Content-Type: application/zip');
header('Content-Disposition: attachment; filename="naturovisio-export-' . date('Y-m-d') . '.zip"');
header('Content-Length: ' . filesize($tmp));
header('Cache-Control: no-store');
readfile($tmp);
unlink($tmp);
exit;
