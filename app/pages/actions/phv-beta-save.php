<?php
/**
 * Action : enregistrer le PHV bêta d'une consultation.
 */
require_once __DIR__ . '/../../data/phv-beta.php';

$db = getDB();
$userId = currentUserId();
$consultId = (int)getPost('consultation_id');

if (!phvBetaConsultation($db, $consultId, $userId)) {
    flashSet('error', 'Consultation introuvable.');
    redirect('consultations');
}

// Ancienne présentation de la page (gardée quelques semaines) : on y revient après l'enregistrement
$pageRetour = getPost('retour') === 'ancien' ? 'phv-beta-ancien' : 'phv-beta';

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
foreach ($ids as $i => $id) {
    if (in_array($id, $autorises, true)) {
        $produits[] = [
            'id' => $id,
            'posologie' => mb_substr(trim((string)($poso[$i] ?? '')), 0, 500),
            'remarques' => mb_substr(trim((string)($rem[$i] ?? '')), 0, 500),
        ];
    }
}

$fiches = array_values(array_filter(array_map(fn($s) => mb_substr(trim((string)$s), 0, 200), (array)($_POST['fiches'] ?? []))));

$donnees = ['sections' => $sections, 'produits' => $produits, 'fiches' => $fiches];
// Brouillon rédigé par l'IA : on garde son origine et la validation de la praticienne
$avant = phvBetaContenu($db, $consultId);
if (!empty($avant['ia']) && is_array($avant['ia'])) {
    $donnees['ia'] = $avant['ia'];
    $donnees['ia']['a_verifier'] = getPost('ia_valide') !== '1';
    if (!$donnees['ia']['a_verifier'] && empty($avant['ia']['valide_at'])) {
        $donnees['ia']['valide_at'] = date('Y-m-d H:i:s');
    }
}
// Ordre et modules libres (envoyés par l'éditeur ; absents = inchangés)
$modulesJson = (string)getPost('modules_json', '');
if ($modulesJson !== '') {
    $modules = json_decode($modulesJson, true);
    if (is_array($modules)) {
        $donnees['modules'] = $modules;
    }
}
if (in_array(getPost('mode'), ['classique', 'constructeur'], true)) {
    $donnees['mode'] = getPost('mode');
}
phvBetaEnregistrer($db, $consultId, $userId, $donnees);

if (getPost('apres') === 'partager') {
    // Enregistrer puis partager : impossible si le brouillon de l'IA n'est pas validé
    if (!empty($donnees['ia']['a_verifier'])) {
        flashSet('error', "PHV enregistré, mais pas partagé : cochez « J'ai relu et validé ce brouillon » avant de l'envoyer à la cliente.");
    } else {
        try {
            $db->prepare("UPDATE phv_beta SET partage_token = COALESCE(partage_token, ?), partage_at = NOW() WHERE consultation_id = ? AND user_id = ?")
                ->execute([bin2hex(random_bytes(16)), $consultId, $userId]);
            flashSet('success', 'PHV enregistré et validé : envoyez le lien à la cliente.');
        } catch (PDOException $e) {
            flashSet('error', 'PHV enregistré, mais le partage sera disponible après le prochain déploiement.');
        }
    }
        redirect($pageRetour, ['id' => $consultId]);
}
flashSet('success', 'PHV enregistré.');
if (getPost('apres') === 'apercu') {
    redirect('phv-beta-print', ['id' => $consultId]);
}
redirect($pageRetour, ['id' => $consultId]);
