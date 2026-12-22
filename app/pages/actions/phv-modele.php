<?php
/**
 * Action : renommer ou supprimer un modèle de PHV (constructeur, onglet « Mise en page »).
 * L'enregistrement et l'application d'un modèle passent par phv-beta-save
 * (les modifications en cours du PHV sont enregistrées avant).
 */
require_once __DIR__ . '/../../data/phv-beta.php';
require_once __DIR__ . '/../../data/phv-style.php';

$db = getDB();
$userId = currentUserId();
$id = (int)getPost('id');
$op = getPost('op');

try {
    if ($op === 'renommer') {
        $nom = mb_substr(trim((string)getPost('nom')), 0, 120);
        if ($nom === '') {
            flashSet('error', 'Donnez un nom au modèle.');
        } else {
            $db->prepare("UPDATE phv_modeles SET nom = ? WHERE id = ? AND user_id = ?")->execute([$nom, $id, $userId]);
            flashSet('success', 'Modèle renommé.');
        }
    } elseif ($op === 'supprimer') {
        $st = $db->prepare("DELETE FROM phv_modeles WHERE id = ? AND user_id = ?");
        $st->execute([$id, $userId]);
        if ($st->rowCount()) {
            // Modèle de départ supprimé : on revient au modèle de base
            $style = phvStyleCharger($db, $userId);
            if ((string)($style['modele_defaut'] ?? '') === (string)$id) {
                phvStyleEnregistrer($db, $userId, array_merge($style, ['modele_defaut' => 'base']));
            }
            flashSet('success', 'Modèle supprimé.');
        }
    }
} catch (PDOException $e) {
    flashSet('error', 'Les modèles seront disponibles après le prochain déploiement.');
}
$retour = (int)getPost('retour');
redirect('phv-beta', $retour ? ['id' => $retour, 'onglet' => 'style'] : ['onglet' => 'style']);
