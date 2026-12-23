<?php
/**
 * Action : envoyer un élément de la bibliothèque dans le PHV en cours,
 * ou ne plus relier la bibliothèque à ce PHV.
 * Variables attendues : $validPages (liste des pages connues).
 */
require_once __DIR__ . '/../../data/biblio-reliee.php';

$db = getDB();
$userId = (int)currentUserId();

// Retour sur la page d'où vient la demande (page connue, paramètres limités)
parse_str((string)getPost('retour'), $q);
$pageRetour = in_array($q['page'] ?? '', $validPages, true) ? (string)$q['page'] : 'ressources';
$params = array_intersect_key($q, array_flip(['cle', 'id', 'type', 'q', 'categorie']));

if (getPost('op') === 'oublier') {
    brOublierPhvEnCours();
    flashSet('success', 'La bibliothèque n\'est plus reliée à ce PHV. Elle le redeviendra dès que vous ouvrirez un PHV.');
    redirect($pageRetour, $params);
}

$phv = brPhvEnCours($db, $userId);
if (!$phv) {
    flashSet('error', 'Aucun PHV en cours : ouvrez d\'abord le PHV de votre client (depuis sa consultation).');
    redirect($pageRetour, $params);
}
// Liste déroulante « Produits conseillés » : choix = type:clé
if (preg_match('/^(produit|ressource):([\w.-]+)$/', (string)getPost('choix'), $m)) {
    $_POST['type'] = $m[1];
    $_POST['cle'] = $m[2];
}
if (getPost('ouvrir') === 'question') {
    $_SESSION['ba_ouvrir'] = 'question';
}
$type = (string)getPost('type');
if (!in_array($type, ['fiche', 'ressource', 'protocole', 'recette', 'produit', 'modele'], true)) {
    flashSet('error', 'Élément inconnu.');
    redirect($pageRetour, $params);
}
try {
    flashSet('success', brEnvoyerAuPhv($db, $userId, $phv, $type, (string)getPost('cle')));
} catch (RuntimeException $e) {
    flashSet('error', messageErreur($e));
}
redirect($pageRetour, $params);
