<?php
/**
 * Effacement d'un dossier client (droit à l'oubli).
 * Sans facture émise : suppression complète. Avec factures : elles sont
 * conservées (obligation légale de 10 ans) ; tout le reste est supprimé et la
 * fiche, réduite au nom et à l'adresse, n'apparaît plus dans les listes.
 */
require_once __DIR__ . '/../../data/rgpd.php';
$db = getDB();
$userId = currentUserId();
$clientId = (int) getPost('client_id');

if (!$clientId) { redirect('clients'); }

$stmt = $db->prepare('SELECT prenom, nom FROM clients WHERE id = ? AND user_id = ?');
$stmt->execute([$clientId, $userId]);
$client = $stmt->fetch();
if (!$client) { redirect('clients'); }

$nom = $client['prenom'] . ' ' . $client['nom'];
$res = rgpdEffacer($db, $userId, $clientId);
if ($res === 'archive') {
    flashSet('success', 'Dossier de ' . $nom . ' effacé. Ses factures émises sont conservées (obligation légale de 10 ans), avec seulement son nom et son adresse.');
} else {
    flashSet('success', 'Dossier de ' . $nom . ' et toutes ses données supprimés.');
}
redirect('clients');
