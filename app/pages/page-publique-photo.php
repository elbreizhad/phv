<?php
/**
 * Envoi d'une photo pour la page publique (portrait, cabinet, présentation).
 * JPEG, PNG ou WebP, 8 Mo maximum : redimensionnée (1200 px max) et réenregistrée
 * en JPEG, ce qui retire les métadonnées (position GPS de l'appareil, etc.).
 * Réponse JSON : {chemin, url} ou {erreur}.
 */
header('Content-Type: application/json; charset=utf-8');
$rep = function (int $code, array $d): void {
    http_response_code($code);
    echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
};
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    $rep(405, ['erreur' => 'Méthode non autorisée.']);
}
if (!isAdmin()) {
    require_once __DIR__ . '/../data/formules.php';
    if (!formuleAuMoins(currentUserId(), 'pro')) {
        $rep(403, ['erreur' => 'Fonction comprise dans les formules Pro et Premium.']);
    }
}
$f = $_FILES['photo'] ?? null;
$types = ['image/jpeg', 'image/png', 'image/webp'];
$mime = ($f && ($f['error'] ?? 1) === UPLOAD_ERR_OK && is_uploaded_file($f['tmp_name'])) ? (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']) : null;
if (!$mime || !in_array($mime, $types, true) || $f['size'] > 8 * 1024 * 1024 || !($dim = @getimagesize($f['tmp_name']))) {
    $rep(400, ['erreur' => 'Photo refusée : image JPEG, PNG ou WebP de 8 Mo maximum.']);
}
if (!function_exists('imagecreatefromstring')) {
    $rep(500, ['erreur' => 'Le serveur ne sait pas traiter les images (extension GD absente).']);
}
[$l, $h] = $dim;
if ($l * $h > 40000000) {
    $rep(400, ['erreur' => 'Photo trop grande : réduisez-la avant de l\'envoyer.']);
}
$src = @imagecreatefromstring((string) file_get_contents($f['tmp_name']));
if (!$src) {
    $rep(400, ['erreur' => 'Cette image n\'a pas pu être lue.']);
}
// Orientation des photos de téléphone
if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
    $o = (int) (@exif_read_data($f['tmp_name'])['Orientation'] ?? 1);
    $angle = [3 => 180, 6 => -90, 8 => 90][$o] ?? 0;
    if ($angle) {
        $src = imagerotate($src, $angle, 0);
        [$l, $h] = [imagesx($src), imagesy($src)];
    }
}
$r = min(1, 1200 / max($l, $h));
$nl = max(1, (int) round($l * $r));
$nh = max(1, (int) round($h * $r));
$dst = imagecreatetruecolor($nl, $nh);
imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
imagecopyresampled($dst, $src, 0, 0, 0, 0, $nl, $nh, $l, $h);
$userId = (int) currentUserId();
$dir = dirname(__DIR__) . '/uploads/page/' . $userId;
if (!is_dir($dir)) {
    @mkdir($dir, 0755, true);
}
$nom = bin2hex(random_bytes(12)) . '.jpg';
if (!imagejpeg($dst, $dir . '/' . $nom, 84)) {
    $rep(500, ['erreur' => 'La photo n\'a pas pu être enregistrée sur le serveur.']);
}
$chemin = 'page/' . $userId . '/' . $nom;
$rep(200, ['chemin' => $chemin, 'url' => APP_URL . '/uploads/' . $chemin]);
