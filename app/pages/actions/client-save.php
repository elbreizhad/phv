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

if ($data['nom'] === '' || $data['prenom'] === '') {
    flashSet('error', 'Le nom et le prénom du client sont obligatoires.');
    redirect($id ? 'client-edit' : 'client-new', $id ? ['id' => $id] : []);
}
if ($data['email'] !== '' && !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
    flashSet('error', "L'adresse email du client n'est pas valide.");
    redirect($id ? 'client-edit' : 'client-new', $id ? ['id' => $id] : []);
}
if ($data['date_naissance'] && strtotime($data['date_naissance']) > time()) {
    flashSet('error', 'La date de naissance ne peut pas être dans le futur.');
    redirect($id ? 'client-edit' : 'client-new', $id ? ['id' => $id] : []);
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
