<?php
/**
 * Aperçu en direct du constructeur « Ma page publique » (appli) : l'appli envoie
 * ici le brouillon (POST) avec le jeton secret de la page ; on l'affiche sans
 * rien enregistrer, en noindex. Affichable dans le cadre de l'appli uniquement.
 */
require_once __DIR__ . '/../includes/page-praticien.php';

$origineAppli = preg_replace('#^(https?://[^/]+).*$#', '$1', (string) SITE_APP_URL);
header("Content-Security-Policy: frame-ancestors 'self' " . $origineAppli);
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');

$id = (int) ($_POST['id'] ?? 0);
$jeton = (string) ($_POST['jeton'] ?? '');
$st = db()->prepare("SELECT * FROM praticien_pages WHERE id = ?");
$st->execute([$id]);
$row = $st->fetch();
if (!$row || strlen($jeton) !== 32 || empty($row['apercu_jeton']) || !hash_equals($row['apercu_jeton'], $jeton)) {
    http_response_code(403);
    echo 'Aperçu indisponible : rechargez le constructeur.';
    exit;
}
$uid = (int) $row['user_id'];
$identite = json_decode((string) ($_POST['identite'] ?? ''), true);
$p = $row;
if (is_array($identite)) {
    $id2 = ppIdentiteNettoyer($identite, array_keys(siteThemes()), $uid);
    if ($id2['nom_affiche'] === '') {
        $id2['nom_affiche'] = $row['nom_affiche'];
    }
    $p = array_merge($row, $id2);
}
$p['apparence'] = json_encode(ppApparenceNettoyer(json_decode((string) ($_POST['apparence'] ?? ''), true)));
$blocs = ppBlocsNettoyer((string) ($_POST['blocs'] ?? '[]'), $uid);
$apercu = true;
require __DIR__ . '/praticien.php';
