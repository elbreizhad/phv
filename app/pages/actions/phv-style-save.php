<?php
/**
 * Action : enregistrer la mise en page du PHV (modèle, logo, textes…).
 */
require_once __DIR__ . '/../../data/phv-style.php';

$db = getDB();
$userId = currentUserId();
$actuel = phvStyleCharger($db, $userId);

$in = $_POST;
unset($in['logo']); // le logo ne vient que d'un envoi de fichier
$style = phvStyleNettoyer($in, $actuel);

if (getPost('reinitialiser') === '1') {
    $style = phvStyleDefaut();
    $style['logo'] = $actuel['logo'];
}

$ancienLogo = $actuel['logo'];
if (getPost('supprimer_logo') === '1') {
    $style['logo'] = null;
}

// Logo : JPEG, PNG ou WebP, 2 Mo maximum, vérifié par son contenu
$f = $_FILES['logo_fichier'] ?? null;
if ($f && ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
    $types = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $mime = ($f['error'] === UPLOAD_ERR_OK && is_uploaded_file($f['tmp_name']))
        ? (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']) : null;
    if (!$mime || !isset($types[$mime]) || $f['size'] > 2 * 1024 * 1024 || !@getimagesize($f['tmp_name'])) {
        flashSet('error', 'Logo refusé : image JPEG, PNG ou WebP de 2 Mo maximum.');
        redirect('phv-style');
    }
    $nomFichier = bin2hex(random_bytes(12)) . '.' . $types[$mime];
    if (!move_uploaded_file($f['tmp_name'], phvStyleLogoDir($userId) . '/' . $nomFichier)) {
        flashSet('error', "Le logo n'a pas pu être enregistré sur le serveur.");
        redirect('phv-style');
    }
    $style['logo'] = 'phv/' . $userId . '/' . $nomFichier;
}

phvStyleEnregistrer($db, $userId, $style);

// Ancien logo remplacé ou retiré : fichier supprimé (uniquement le sien)
if ($ancienLogo && $ancienLogo !== $style['logo'] && strpos($ancienLogo, 'phv/' . $userId . '/') === 0) {
    @unlink(dirname(__DIR__, 2) . '/uploads/' . $ancienLogo);
}

flashSet('success', getPost('reinitialiser') === '1'
    ? 'Mise en page remise à zéro (votre logo est conservé).'
    : 'Mise en page du PHV enregistrée : elle s\'applique à tous vos programmes, y compris aux liens déjà envoyés.');
redirect('phv-style');
