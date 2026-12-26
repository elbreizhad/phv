<?php
/**
 * Action admin : activer/désactiver un lien d'essai
 */
$codeId = (int) getPost('code_id');
getDB()->prepare("UPDATE trial_codes SET actif = NOT actif WHERE id = ?")->execute([$codeId]);
flashSet('success', 'Lien mis à jour.');
redirect('admin-codes', ['voir' => $codeId]);
