<?php
/**
 * Action : enregistrer le PHV bêta d'une consultation.
 */
require_once __DIR__ . '/../../data/phv-beta.php';

$db = getDB();
$userId = currentUserId();
$consultId = (int)getPost('consultation_id');

$consultation = phvBetaConsultation($db, $consultId, $userId);
if (!$consultation) {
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
// Modifié ailleurs (autre onglet, autre appareil) depuis l'ouverture : cette version est
// enregistrée, l'autre reste à portée de main, et rien ne part au client sans relecture.
$modifieAilleurs = getPost('version') !== '' && !hash_equals(phvBetaVersion($db, $consultId), getPost('version')) && !phvBetaVide($avant);
if ($modifieAilleurs) {
    $donnees['precedent'] = phvBetaGarder($avant);
}
if (!empty($avant['ia']) && is_array($avant['ia'])) {
    $donnees['ia'] = $avant['ia'];
    $donnees['ia']['a_verifier'] = getPost('ia_valide') !== '1';
    if (!$donnees['ia']['a_verifier'] && empty($avant['ia']['valide_at'])) {
        $donnees['ia']['valide_at'] = date('Y-m-d H:i:s');
    }
}
// Ordre et blocs du document (envoyés par le constructeur ; absents = inchangés)
$modulesJson = (string)getPost('modules_json', '');
if ($modulesJson !== '' && strlen($modulesJson) < 400000) {
    $modules = json_decode($modulesJson, true);
    if (is_array($modules)) {
        // Brouillon IA validé : les marques « IA » des blocs disparaissent
        if (isset($donnees['ia']) && empty($donnees['ia']['a_verifier'])) {
            $modules = array_map(fn($m) => is_array($m) ? array_merge($m, ['ia' => false]) : $m, $modules);
        }
        $donnees['modules'] = $modules;
    }
}
phvBetaEnregistrer($db, $consultId, $userId, $donnees);
if ($modifieAilleurs) {
    flashSet('warning', "Votre version est enregistrée. Ce PHV avait aussi été modifié dans un autre onglet ou sur un autre appareil : cette autre version est gardée, elle se retrouve dans « Version d'avant gardée », plus bas dans la page. Vérifiez, puis recommencez votre dernière action si besoin.");
    redirect($pageRetour, ['id' => $consultId]);
}

// Générateur IA du constructeur : le PHV vient d'être enregistré, la génération le remplace (version d'avant gardée)
if (getPost('ia_generer') === '1') {
    require __DIR__ . '/phv-beta-ia.php';
}

// Modèles : enregistrer la composition, en appliquer un, ou revenir à la version d'avant
$opModele = getPost('modele_op');
if (in_array($opModele, ['enregistrer', 'appliquer', 'revenir'], true)) {
    try {
        $actuel = phvBetaContenu($db, $consultId);
        if ($opModele === 'enregistrer') {
            $remplacer = (int)getPost('modele_remplacer');
            $nom = trim((string)getPost('modele_nom'));
            if ($remplacer && $nom === '') {
                $nom = phvModeleCharger($db, $userId, (string)$remplacer)['nom'] ?? '';
            }
            phvModeleEnregistrer($db, $userId, $nom, $actuel, getPost('modele_textes') === '1', $remplacer ?: null);
            flashSet('success', 'PHV enregistré. Modèle « ' . (mb_substr($nom, 0, 120) ?: 'Mon modèle') . " » enregistré : il est dans la liste « Modèle » de tous vos PHV.");
        } elseif ($opModele === 'appliquer') {
            $cleModele = (string)getPost('modele_cle');
            // Un PHV passé ne se reprend que pour le même client
            $precedentPhv = str_starts_with($cleModele, 'seance-') ? phvBetaPrecedent($db, $userId, $consultation) : null;
            $modele = str_starts_with($cleModele, 'seance-') && $cleModele !== 'seance-' . (int)($precedentPhv['id'] ?? 0) ? null : phvModeleCharger($db, $userId, $cleModele);
            if (!$modele) {
                flashSet('error', 'Modèle introuvable.');
            } else {
                phvBetaEnregistrer($db, $consultId, $userId, phvModeleAppliquer($actuel, $modele, true));
                flashSet('success', ($precedentPhv ? '' : 'Modèle ') . '« ' . $modele['nom'] . " » repris. Vous pouvez revenir à la version d'avant (en haut à droite).");
            }
        } elseif (!empty($actuel['precedent'])) {
            $p = $actuel['precedent'];
            phvBetaEnregistrer($db, $consultId, $userId, ['modules' => (array)$p['modules'], 'sections' => (array)$p['sections'],
                'produits' => (array)$p['produits'], 'precedent' => null]);
            flashSet('success', "Version d'avant rétablie.");
        }
    } catch (PDOException $e) {
        flashSet('error', 'PHV enregistré. Les modèles seront disponibles après le prochain déploiement.');
    }
    redirect($pageRetour, ['id' => $consultId]);
}

if (getPost('apres') === 'partager') {
    // Enregistrer puis partager : impossible si le brouillon de l'IA n'est pas validé
    if (!empty($donnees['ia']['a_verifier'])) {
        flashSet('error', "PHV enregistré, mais pas partagé : cochez « J'ai relu et validé ce brouillon » avant de l'envoyer au client.");
    } elseif (phvBetaVide(phvBetaContenu($db, $consultId))) {
        flashSet('error', 'PHV enregistré, mais pas partagé : ' . PHV_MESSAGE_VIDE);
    } elseif ($refus = phvBetaRefusExemples(phvBetaContenu($db, $consultId))) {
        flashSet('error', 'PHV enregistré, mais pas partagé : ' . $refus);
    } else {
        try {
            phvBetaPartager($db, $consultId, $userId);
            $erreur = getPost('envoyer') === '1' ? phvBetaEnvoyer($db, $consultId, $userId) : '';
            flashSet($erreur ? 'warning' : 'success', $erreur === null ? 'Programme validé et envoyé au client par e-mail.'
                : ($erreur === '' ? 'PHV enregistré et validé. Le lien à transmettre au client est prêt.' : 'PHV validé, mais non envoyé : ' . $erreur));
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
