<?php
/** Administration > Système : sauvegarder maintenant, ou télécharger une copie chiffrée. */
require_once __DIR__ . '/../../data/sauvegardes.php';
require_once __DIR__ . '/../../data/automatismes.php';
requireAdmin();
try {
    if (getPost('action') === 'sauvegarde-creer') {
        sauvegardeCreer();
        flashSet('success', 'Sauvegarde faite.');
        redirect('admin-systeme');
    }
    $phrase = getPost('phrase');
    if ($phrase !== getPost('phrase2')) {
        throw new RuntimeException('Les deux phrases secrètes ne sont pas identiques.');
    }
    @set_time_limit(300);
    $nom = getPost('nom');
    $zip = sauvegardeExporter($nom, $phrase);
} catch (Throwable $e) {
    flashSet('error', 'Sauvegarde : ' . $e->getMessage());
    redirect('admin-systeme');
}
ignore_user_abort(true);
session_write_close();
while (ob_get_level()) {
    ob_end_clean();
}
header('Content-Type: application/zip');
header('Content-Disposition: attachment; filename="naturovisio-' . substr($nom, 5, 15) . '.zip"');
header('Content-Length: ' . filesize($zip));
header('Cache-Control: no-store');
readfile($zip);
@unlink($zip);
if (!connection_aborted()) {
    try {
        autoNoterEtat(getDB(), 'sauvegarde_telechargee', '');
    } catch (Throwable $e) {
    }
}
exit;
