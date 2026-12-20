<?php
/**
 * Actions de la bibliothèque de fiches : enregistrer, masquer, supprimer,
 * importer un PDF ; administration : verser dans la base commune ou écarter.
 */
require_once __DIR__ . '/../../data/fiches-biblio.php';
$db = getDB();
$uid = currentUserId();
$action = getPost('action');
$type = getPost('type') === 'pathologie' ? 'pathologie' : 'matiere';
$cle = trim((string)getPost('cle'));
$commune = getPost('portee') === 'commune' && isAdmin();
$liste = $type === 'matiere' ? 'ressources' : 'fiches';
$vue = $type === 'matiere' ? 'ressource-view' : 'fiche-view';

try {
    switch ($action) {
        case 'fiche-save':
            $data = ['nom' => getPost('nom'), 'groupe' => getPost('groupe'), 'categorie' => getPost('categorie')];
            foreach (array_keys(fbChamps($type)) as $k) {
                $data[$k] = (string)($_POST[$k] ?? '');
            }
            $avant = $cle !== '' ? (fbListe($type, $commune ? null : $uid)[$cle] ?? null) : null;
            if ($avant && $avant['statut'] !== 'mienne' && !($commune && str_starts_with($cle, 'f:'))) {
                $data['nom'] = $avant['nom']; // nom d'une fiche commune : inchangé
            }
            $nouvelle = fbEnregistrer($db, $type, $commune ? null : $uid, $cle !== '' ? $cle : null, $data);
            flashSet('success', $commune ? 'Fiche enregistrée pour tous les praticiens.' : 'Fiche enregistrée.');
            redirect($vue, ['cle' => $nouvelle]);

        case 'fiche-masquer':
            $masquer = getPost('masquer') === '1';
            fbMasquer($db, $type, $commune ? null : $uid, $cle, $masquer);
            flashSet('success', $masquer ? ($commune ? 'Fiche retirée de la base commune.' : 'Fiche masquée. Vous pouvez la réafficher en bas de la liste.') : 'Fiche réaffichée.');
            redirect($liste);

        case 'fiche-supprimer':
            $f = fbListe($type, $uid)[$cle] ?? null;
            fbSupprimer($db, $type, $uid, $cle);
            if ($f && $f['statut'] === 'mienne') {
                flashSet('success', 'Fiche supprimée.');
                redirect($liste);
            }
            flashSet('success', 'Vous utilisez de nouveau la version commune.');
            redirect($vue, ['cle' => $cle]);

        case 'fiche-import':
            require_once __DIR__ . '/../../data/fiches-import.php';
            $typeVoulu = in_array(getPost('type'), ['matiere', 'pathologie'], true) ? getPost('type') : 'auto';
            if (!fiAcces($uid)) {
                throw new RuntimeException("L'import par IA n'est pas disponible avec votre formule.");
            }
            $f = $_FILES['pdf'] ?? null;
            if (!$f || $f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
                throw new RuntimeException('Envoi du fichier échoué (15 Mo maximum).');
            }
            try {
                fiPreparer($db, $uid, $f['tmp_name'], (string)$f['name'], $typeVoulu, getPost('commune') === '1' && isAdmin());
            } finally {
                @unlink($f['tmp_name']);
            }
            redirect('fiche-import', ['type' => $typeVoulu]);

        case 'fiche-import-annuler':
            require_once __DIR__ . '/../../data/fiches-import.php';
            $typeVoulu = $_SESSION['fiche_import']['type'] ?? 'auto';
            fiAnnuler();
            flashSet('success', 'Import annulé : rien n\'a été décompté.');
            redirect('fiche-import', ['type' => $typeVoulu]);

        case 'fiche-import-confirmer':
            require_once __DIR__ . '/../../data/fiches-import.php';
            if (!fiAcces($uid)) {
                throw new RuntimeException("L'import par IA n'est pas disponible avec votre formule.");
            }
            $attente = fiEnAttente($uid);
            if (!$attente) {
                throw new RuntimeException('Le document a expiré (30 minutes) : envoyez-le de nouveau.');
            }
            try {
                $crees = fiImporterPdf($db, $uid, $attente);
            } finally {
                fiAnnuler();
            }
            $noms = implode(', ', array_slice(array_column($crees, 'nom'), 0, 6)) . (count($crees) > 6 ? '…' : '');
            flashSet('success', count($crees) . ' fiche(s) créée(s) : ' . $noms . '. Relisez-les avant de vous en servir.');
            if (count($crees) === 1) {
                redirect($crees[0]['type'] === 'matiere' ? 'ressource-view' : 'fiche-view', ['cle' => $crees[0]['cle']]);
            }
            redirect($crees[0]['type'] === 'matiere' ? 'ressources' : 'fiches', ['mes' => '1']);

        case 'admin-fiche':
            requireAdmin();
            $id = (int)getPost('id');
            if (getPost('quoi') === 'integrer') {
                $st = $db->prepare("SELECT base_cle FROM fiches_perso WHERE id = ?");
                $st->execute([$id]);
                $modif = $st->fetchColumn() !== null;
                fbIntegrer($db, $id);
                flashSet('success', $modif ? 'Fiche commune mise à jour pour tous les praticiens.' : 'Fiche ajoutée à la base commune.');
            } else {
                fbEcarter($db, $id);
                flashSet('success', 'Fiche écartée (elle reste dans le compte du praticien).');
            }
            redirect('admin-fiches');
    }
} catch (InvalidArgumentException | RuntimeException $e) {
    flashSet('error', $e->getMessage());
} catch (PDOException $e) {
    flashSet('error', 'Bibliothèque pas encore prête : relancez le déploiement.');
}
if (in_array($action, ['fiche-import', 'fiche-import-confirmer', 'fiche-import-annuler'], true)) {
    $t = getPost('type');
    redirect('fiche-import', ['type' => in_array($t, ['matiere', 'pathologie'], true) ? $t : 'auto']);
}
if ($action === 'admin-fiche') {
    redirect('admin-fiches');
}
redirect($cle !== '' ? $vue : $liste, $cle !== '' ? ['cle' => $cle] : []);
