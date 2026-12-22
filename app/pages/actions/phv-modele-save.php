<?php
/**
 * Action : enregistrer un modèle de PHV préparé hors consultation
 * (constructeur en mode atelier, Mon compte › Modèles de PHV).
 */
require_once __DIR__ . '/../../data/phv-beta.php';

$db = getDB();
$userId = currentUserId();
$id = (int)getPost('modele_id');
if ($id && !phvModeleCharger($db, $userId, (string)$id)) {
    flashSet('error', 'Modèle introuvable.');
    redirect('phv-modeles');
}
$nom = mb_substr(trim((string)getPost('modele_nom')), 0, 120);
if ($nom === '') {
    $nom = $id ? (phvModeleCharger($db, $userId, (string)$id)['nom'] ?? 'Mon modèle') : 'Mon modèle';
}

$sections = [];
foreach (array_keys(phvBetaSections()) as $k) {
    $sections[$k] = mb_substr(trim((string)($_POST['sec'][$k] ?? '')), 0, 20000);
}
// Produits : seulement ceux du catalogue de ce praticien
$ids = array_map('intval', (array)($_POST['prod_id'] ?? []));
$poso = (array)($_POST['prod_poso'] ?? []);
$rem = (array)($_POST['prod_rem'] ?? []);
$autorises = [];
if ($ids) {
    $in = implode(',', array_fill(0, count($ids), '?'));
    $st = $db->prepare("SELECT id FROM produits WHERE user_id = ? AND id IN ($in)");
    $st->execute(array_merge([$userId], $ids));
    $autorises = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
}
$produits = [];
foreach ($ids as $i => $pid) {
    if (in_array($pid, $autorises, true)) {
        $produits[] = ['id' => $pid, 'posologie' => mb_substr(trim((string)($poso[$i] ?? '')), 0, 500), 'remarques' => mb_substr(trim((string)($rem[$i] ?? '')), 0, 500)];
    }
}
$modules = [];
$modulesJson = (string)getPost('modules_json', '');
if ($modulesJson !== '' && strlen($modulesJson) < 400000) {
    $modules = json_decode($modulesJson, true);
    $modules = is_array($modules) ? $modules : [];
}

try {
    $nouvelId = phvModeleEnregistrer($db, $userId, $nom, ['sections' => $sections, 'produits' => $produits, 'modules' => $modules], true, $id ?: null);
    flashSet('success', 'Modèle « ' . $nom . ' » enregistré : il est proposé dans la liste « Modèle… » de tous vos PHV.');
} catch (PDOException $e) {
    flashSet('error', 'Les modèles seront disponibles après le prochain déploiement.');
    redirect('phv-modeles');
}
redirect('phv-beta', ['modele' => $nouvelId]);
