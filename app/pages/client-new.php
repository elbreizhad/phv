<?php
$editMode = ($page === 'client-edit');
$client = null;

if ($editMode) {
    $db = getDB();
    $stmt = $db->prepare('SELECT * FROM clients WHERE id = ? AND user_id = ?');
    $stmt->execute([getGet('id'), currentUserId()]);
    $client = $stmt->fetch();
    if (!$client) { redirect('clients'); }
} elseif (getGet('demande') !== '') {
    // Pré-remplissage depuis une demande de rendez-vous du site public
    require_once __DIR__ . '/../data/demandes.php';
    $demande = demandeLire(getDB(), (int)currentUserId(), (int)getGet('demande'));
    if ($demande && ($dejaClient = demandeClient(getDB(), (int)currentUserId(), $demande))) {
        demandeRelier(getDB(), (int)currentUserId(), (int)$demande['id'], $dejaClient);
        flashSet('info', $demande['prenom'] . ' ' . $demande['nom'] . ' a déjà une fiche : la voici.');
        redirect('client-view', ['id' => $dejaClient]);
    }
    $client = $demande ? array_intersect_key($demande, ['prenom' => 1, 'nom' => 1, 'email' => 1, 'telephone' => 1]) : null;
}
// Saisie refusée : remise telle quelle
if ($saisie = saisieReprise('client')) {
    $client = array_merge((array)$client, array_diff_key(array_map('strval', array_filter($saisie, 'is_scalar')), ['id' => 1]));
}
?>

<div class="page-header">
    <div>
        <h1><?= $editMode ? 'Modifier le client' : 'Nouveau client' ?></h1>
        <p class="subtitle"><?= $editMode ? e($client['prenom'] . ' ' . $client['nom']) : 'Enregistrer un nouveau client' ?></p>
    </div>
    <a href="<?= url('clients') ?>" class="btn btn-secondary">Retour</a>
</div>

<div class="page-body animate-in">
    <div class="card">
        <div class="card-body">
            <form method="POST" action="<?= url($page) ?>">
                <input type="hidden" name="action" value="client-save">
                <?php if ($editMode): ?>
                    <input type="hidden" name="id" value="<?= $client['id'] ?>">
                    <input type="hidden" name="maj" value="<?= e($client['updated_at'] ?? '') ?>">
                <?php elseif (!empty($demande)): ?>
                    <input type="hidden" name="demande_id" value="<?= (int)$demande['id'] ?>">
                <?php endif; ?>

                <div class="form-section">
                    <div class="form-section-title">Identité</div>
                    <div class="form-row form-row-3">
                        <div class="form-group">
                            <label class="form-label">Nom <span class="required">*</span></label>
                            <input type="text" name="nom" class="form-control" maxlength="100" required value="<?= e($client['nom'] ?? '') ?>">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Prénom <span class="required">*</span></label>
                            <input type="text" name="prenom" class="form-control" maxlength="100" required value="<?= e($client['prenom'] ?? '') ?>">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Date de naissance</label>
                            <input type="date" name="date_naissance" class="form-control" max="<?= date('Y-m-d') ?>" value="<?= e($client['date_naissance'] ?? '') ?>">
                        </div>
                    </div>
                    <div class="form-row form-row-3">
                        <div class="form-group">
                            <label class="form-label">Sexe</label>
                            <select name="sexe" class="form-control">
                                <option value="">-</option>
                                <option value="femme" <?= ($client['sexe'] ?? '') === 'femme' ? 'selected' : '' ?>>Femme</option>
                                <option value="homme" <?= ($client['sexe'] ?? '') === 'homme' ? 'selected' : '' ?>>Homme</option>
                                <option value="autre" <?= ($client['sexe'] ?? '') === 'autre' ? 'selected' : '' ?>>Autre</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Profession</label>
                            <input type="text" name="profession" class="form-control" maxlength="150" value="<?= e($client['profession'] ?? '') ?>">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Lieu de vie</label>
                            <input type="text" name="lieu_de_vie" class="form-control" maxlength="255" placeholder="Ex: Appartement en ville" value="<?= e($client['lieu_de_vie'] ?? '') ?>">
                        </div>
                    </div>
                </div>

                <div class="form-section">
                    <div class="form-section-title">Coordonnées</div>
                    <div class="form-row form-row-3">
                        <div class="form-group">
                            <label class="form-label">Email</label>
                            <input type="email" name="email" class="form-control" maxlength="255" value="<?= e($client['email'] ?? '') ?>">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Téléphone</label>
                            <input type="tel" name="telephone" class="form-control" maxlength="20" value="<?= e($client['telephone'] ?? '') ?>">
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Adresse</label>
                        <textarea name="adresse" class="form-control" rows="2"><?= e($client['adresse'] ?? '') ?></textarea>
                    </div>
                </div>

                <div class="form-section" id="sante">
                    <div class="form-section-title">Santé</div>
                    <p class="form-hint" style="margin-top:0">Sert aux alertes pendant la séance, dans le PHV et dans la bibliothèque. Notez les médicaments par leur nom.</p>
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label" for="cl-trait">Traitements, compléments et plantes en cours</label>
                            <textarea name="traitements_en_cours" id="cl-trait" class="form-control" rows="3" placeholder="Ex. : Levothyrox 75 µg, pilule, magnésium"><?= e($client['traitements_en_cours'] ?? '') ?></textarea>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="cl-antec">Antécédents</label>
                            <textarea name="antecedents_medicaux" id="cl-antec" class="form-control" rows="3" placeholder="Ex. : hypothyroïdie, vésicule retirée en 2015"><?= e($client['antecedents_medicaux'] ?? '') ?></textarea>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label" for="cl-allerg">Allergies</label>
                            <textarea name="allergies" id="cl-allerg" class="form-control" rows="2" placeholder="Ex. : pollens, aspirine"><?= e($client['allergies'] ?? '') ?></textarea>
                        </div>
                        <div class="form-group">
                            <span class="form-label">Situation</span>
                            <?php foreach (['grossesse' => 'Grossesse en cours', 'allaitement' => 'Allaitement en cours'] as $k => $l): ?>
                            <input type="hidden" name="<?= $k ?>" value="0">
                            <label class="form-check" style="margin-bottom:.4rem"><input type="checkbox" name="<?= $k ?>" value="1" <?= !empty($client[$k]) ? 'checked' : '' ?>> <span class="form-check-label"><?= $l ?></span></label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <div class="form-row form-row-3">
                        <div class="form-group">
                            <label class="form-label" for="cl-taille">Taille (cm)</label>
                            <input type="number" name="taille_cm" id="cl-taille" class="form-control" min="30" max="250" step="1" value="<?= e((string)($client['taille_cm'] ?? '')) ?>">
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="cl-poids">Poids (kg)</label>
                            <input type="number" name="poids_kg" id="cl-poids" class="form-control" min="1" max="400" step="0.1" value="<?= e((string)($client['poids_kg'] ?? '')) ?>">
                        </div>
                    </div>
                </div>

                <div class="form-section">
                    <div class="form-section-title">Informations complémentaires</div>
                    <div class="form-group">
                        <label class="form-label">Notes</label>
                        <textarea name="notes" class="form-control" rows="3" placeholder="Notes internes sur le client..."><?= e($client['notes'] ?? '') ?></textarea>
                    </div>
                </div>

                <div class="d-flex justify-between" style="margin-top: 1.5rem;">
                    <a href="<?= url('clients') ?>" class="btn btn-secondary">Annuler</a>
                    <button type="submit" class="btn btn-primary btn-lg">
                        <?= $editMode ? 'Enregistrer les modifications' : 'Créer le client' ?>
                    </button>
                </div>
            </form>

            <p class="text-sm text-muted" style="margin-top: 1.5rem; padding-top: 1rem; border-top: 1px solid var(--border, #e5e5e0);">
                La naturopathie est un accompagnement de santé naturel et non médical, fondé sur la capacité d'auto-guérison du corps.
                Elle repose sur une approche holistique : la personne est considérée dans sa globalité — corps, alimentation, mode de vie,
                émotions — et non par ses seuls symptômes. L'objectif est d'identifier les causes profondes des déséquilibres et de proposer
                des conseils personnalisés pour aider l'organisme à retrouver son équilibre, en complément de la médecine conventionnelle.
            </p>
        </div>
    </div>
</div>
