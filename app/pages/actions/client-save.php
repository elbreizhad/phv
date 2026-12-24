<?php
$db = getDB();
$userId = currentUserId();
$id = getPost('id');

$data = [
    'nom' => getPost('nom'),
    'prenom' => getPost('prenom'),
    'date_naissance' => getPost('date_naissance') ?: null,
    'sexe' => getPost('sexe') ?: null,
    'adresse' => getPost('adresse'),
    'email' => getPost('email'),
    'telephone' => getPost('telephone'),
    'profession' => getPost('profession'),
    'lieu_de_vie' => getPost('lieu_de_vie'),
    'taille_cm' => (int)getPost('taille_cm') ?: null,
    'poids_kg' => (float)str_replace(',', '.', (string)getPost('poids_kg')) ?: null,
    'traitements_en_cours' => getPost('traitements_en_cours'),
    'antecedents_medicaux' => getPost('antecedents_medicaux'),
    'allergies' => getPost('allergies'),
    'grossesse' => getPost('grossesse') === '1' ? 1 : 0,
    'allaitement' => getPost('allaitement') === '1' ? 1 : 0,
    'notes' => getPost('notes'),
];

// Vérifications : rien n'est perdu, le formulaire revient tel que tapé
$refus = [];
foreach (['nom' => ['le nom', 100], 'prenom' => ['le prénom', 100], 'email' => ["l'e-mail", 255], 'telephone' => ['le téléphone', 20],
    'profession' => ['la profession', 150], 'lieu_de_vie' => ['le lieu de vie', 255]] as $k => [$quoi, $max]) {
    if (mb_strlen((string)$data[$k]) > $max) {
        $refus[] = "$quoi dépasse $max caractères";
    }
}
if (!$id || isset($_POST['nom'])) {
    if (trim((string)$data['nom']) === '' || trim((string)$data['prenom']) === '') {
        $refus[] = 'le nom et le prénom sont obligatoires';
    }
}
if ($data['email'] !== '' && !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
    $refus[] = "l'adresse e-mail n'est pas valide";
}
if ($data['date_naissance'] !== null && (!dateSaisie($data['date_naissance']) || $data['date_naissance'] > date('Y-m-d'))) {
    $refus[] = "la date de naissance n'est pas valide";
}
$data['sexe'] = in_array($data['sexe'], ['homme', 'femme', 'autre'], true) ? $data['sexe'] : null;
foreach (['taille_cm' => ['la taille', 30, 250], 'poids_kg' => ['le poids', 1, 400]] as $k => [$quoi, $min, $max]) {
    $v = nombreSaisi(getPost($k), $min, $max);
    if ($v === false) {
        $refus[] = "$quoi doit être entre $min et $max";
    }
    $data[$k] = $v === false || $v === null ? null : ($k === 'taille_cm' ? (int)round($v) : round($v, 1));
}
// Fiche modifiée ailleurs depuis l'ouverture du formulaire : rien n'est écrasé sans le dire
if (!$refus && $id && getPost('maj') !== '') {
    $st = $db->prepare('SELECT updated_at FROM clients WHERE id = ? AND user_id = ?');
    $st->execute([$id, $userId]);
    $maj = $st->fetchColumn();
    if ($maj && (string)$maj !== getPost('maj')) {
        saisieGarder('client');
        flashSet('warning', 'Fiche non enregistrée : elle a été modifiée entre-temps dans un autre onglet ou sur un autre appareil. Votre saisie est gardée ci-dessous ; enregistrez de nouveau pour la garder à la place de l\'autre.');
        redirect('client-edit', ['id' => (int)$id]);
    }
}
if ($refus) {
    saisieGarder('client');
    flashSet('error', 'Fiche non enregistrée : ' . implode(' ; ', $refus) . '. Votre saisie est gardée.');
    redirect($id ? 'client-edit' : 'client-new', $id ? ['id' => (int)$id] : array_filter(['demande' => (int)getPost('demande_id')]));
}

// Calcul de l'âge
if ($data['date_naissance']) {
    $data['age'] = (new DateTime($data['date_naissance']))->diff(new DateTime())->y;
}

if ($id) {
    // Mise à jour : un champ absent du formulaire n'est jamais effacé
    $data = array_filter($data, static fn($k) => $k === 'age' || isset($_POST[$k]), ARRAY_FILTER_USE_KEY);
    $sets = [];
    $values = [];
    foreach ($data as $key => $val) {
        $sets[] = "$key = ?";
        $values[] = $val;
    }
    $values[] = $id;
    $values[] = $userId;
    $db->prepare("UPDATE clients SET " . implode(', ', $sets) . " WHERE id = ? AND user_id = ?")->execute($values);
    flashSet('success', 'Client mis à jour.');
    redirect('client-view', ['id' => $id]);
} else {
    // Création (depuis une demande de rendez-vous : jamais deux fiches pour la même personne)
    $demande = null;
    if ((int)getPost('demande_id')) {
        require_once __DIR__ . '/../../data/demandes.php';
        $demande = demandeLire($db, (int)$userId, (int)getPost('demande_id'));
        $dejaClient = $demande ? demandeClient($db, (int)$userId, ['client_id' => $demande['client_id'] ?? null] + $data) : 0;
        if ($dejaClient) {
            demandeRelier($db, (int)$userId, (int)$demande['id'], $dejaClient);
            flashSet('info', $data['prenom'] . ' ' . $data['nom'] . ' a déjà une fiche : la voici. Aucun doublon n\'a été créé.');
            redirect('client-view', ['id' => $dejaClient]);
        }
    }
    $data['user_id'] = $userId;
    $cols = implode(', ', array_keys($data));
    $placeholders = implode(', ', array_fill(0, count($data), '?'));
    $db->prepare("INSERT INTO clients ($cols) VALUES ($placeholders)")->execute(array_values($data));
    $newId = $db->lastInsertId();
    if ($demande) {
        demandeRelier($db, (int)$userId, (int)$demande['id'], (int)$newId);
        flashSet('success', 'Fiche créée. Choisissez maintenant le créneau du rendez-vous.');
        redirect('agenda', ['nouveau' => $newId, 'demande' => (int)$demande['id']]);
    }
    flashSet('success', 'Client créé avec succès.');
    redirect('client-view', ['id' => $newId]);
}
