<?php
/**
 * Action : enregistrer un produit du catalogue (avec photo facultative).
 */
require_once __DIR__ . '/../../data/produits-schema.php';

$db = getDB();
$userId = currentUserId();
$produitId = (int)getPost('produit_id');

$nom = trim(getPost('nom'));
$categorie = getPost('categorie', 'complement');
$lien = trim(getPost('lien'));
$fiches = array_values(array_filter(array_map('trim', (array)($_POST['fiches'] ?? []))));

$back = $produitId ? ['id' => $produitId] : [];

if ($nom === '' || mb_strlen($nom) > 150) {
    flashSet('error', 'Le nom du produit est obligatoire (150 caractères maximum).');
    redirect('produit-edit', $back);
}
if (!array_key_exists($categorie, produitCategories())) {
    $categorie = 'complement';
}
if ($lien !== '' && (!filter_var($lien, FILTER_VALIDATE_URL) || !preg_match('#^https?://#i', $lien) || strlen($lien) > 500)) {
    flashSet('error', 'Le lien doit être une adresse web complète, commençant par https://');
    redirect('produit-edit', $back);
}

// Produit existant : il doit appartenir au praticien
$ancienne = null;
if ($produitId) {
    $st = $db->prepare("SELECT photo FROM produits WHERE id = ? AND user_id = ?");
    $st->execute([$produitId, $userId]);
    $row = $st->fetch();
    if (!$row) {
        flashSet('error', 'Produit introuvable.');
        redirect('produits');
    }
    $ancienne = $row['photo'];
}

// Photo : JPEG, PNG ou WebP, 3 Mo maximum, vérifiée par son contenu
$photo = $ancienne;
$supprimerAncienne = false;
if (getPost('supprimer_photo') === '1') {
    $photo = null;
    $supprimerAncienne = true;
}
$f = $_FILES['photo'] ?? null;
if ($f && ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
    $types = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $mime = ($f['error'] === UPLOAD_ERR_OK && is_uploaded_file($f['tmp_name']))
        ? (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']) : null;
    if (!$mime || !isset($types[$mime]) || $f['size'] > 3 * 1024 * 1024 || !@getimagesize($f['tmp_name'])) {
        flashSet('error', 'Photo refusée : JPEG, PNG ou WebP de 3 Mo maximum.');
        redirect('produit-edit', $back);
    }
    $nomFichier = bin2hex(random_bytes(12)) . '.' . $types[$mime];
    if (!move_uploaded_file($f['tmp_name'], produitPhotoDir($userId) . '/' . $nomFichier)) {
        flashSet('error', "La photo n'a pas pu être enregistrée sur le serveur.");
        redirect('produit-edit', $back);
    }
    $photo = 'produits/' . $userId . '/' . $nomFichier;
    $supprimerAncienne = true;
}

$data = [
    $nom,
    mb_substr(trim(getPost('laboratoire')), 0, 150) ?: null,
    $categorie,
    mb_substr(trim(getPost('posologie')), 0, 255) ?: null,
    mb_substr(trim(getPost('duree')), 0, 150) ?: null,
    $lien ?: null,
    $photo,
    $fiches ? json_encode($fiches, JSON_UNESCAPED_UNICODE) : null,
    trim(getPost('notes')) ?: null,
    getPost('actif') === '1' ? 1 : 0,
];

if ($produitId) {
    $st = $db->prepare("UPDATE produits SET nom = ?, laboratoire = ?, categorie = ?, posologie = ?, duree = ?, lien = ?, photo = ?, fiches = ?, notes = ?, actif = ? WHERE id = ? AND user_id = ?");
    $st->execute(array_merge($data, [$produitId, $userId]));
    flashSet('success', 'Produit modifié.');
} else {
    $st = $db->prepare("INSERT INTO produits (nom, laboratoire, categorie, posologie, duree, lien, photo, fiches, notes, actif, user_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    $st->execute(array_merge($data, [$userId]));
    flashSet('success', 'Produit ajouté au catalogue.');
}

// L'ancienne photo n'est effacée qu'une fois la base à jour
if ($supprimerAncienne && $ancienne && $ancienne !== $photo && produitPhotoUrl($ancienne)) {
    @unlink(dirname(__DIR__, 2) . '/uploads/' . $ancienne);
}

redirect('produits');
