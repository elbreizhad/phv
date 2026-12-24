<?php
/**
 * Nouvelle facture
 */
$db = getDB();
$userId = currentUserId();

// Clients
$clientsStmt = $db->prepare("SELECT id, nom, prenom FROM clients WHERE user_id = ? AND archive_at IS NULL ORDER BY nom, prenom");
$clientsStmt->execute([$userId]);
$clients = $clientsStmt->fetchAll();

// Prestations
$prestationsStmt = $db->prepare("SELECT * FROM prestations WHERE user_id = ? AND actif = 1 ORDER BY nom");
$prestationsStmt->execute([$userId]);
$prestations = $prestationsStmt->fetchAll();

// Paramètres utilisateur pour les mentions légales
$settingsStmt = $db->prepare("SELECT * FROM user_settings WHERE user_id = ?");
$settingsStmt->execute([$userId]);
$settings = $settingsStmt->fetch() ?: [];

// Édition d'un brouillon existant
$editId = (int) getGet('id');
$facture = null;
$factureLignes = [];
if ($editId) {
    $fStmt = $db->prepare("SELECT * FROM factures WHERE id = ? AND user_id = ?");
    $fStmt->execute([$editId, $userId]);
    $facture = $fStmt->fetch();
    if (!$facture) {
        flashSet('error', 'Facture non trouvée.');
        redirect('factures');
    }
    if ($facture['statut'] !== 'brouillon') {
        flashSet('error', "Une facture émise ne peut plus être modifiée. Pour corriger une erreur, annulez-la et créez-en une nouvelle.");
        redirect('facture-view', ['id' => $editId]);
    }
    $lStmt = $db->prepare("SELECT description, quantite, prix_unitaire FROM facture_lignes WHERE facture_id = ? ORDER BY id");
    $lStmt->execute([$editId]);
    $factureLignes = $lStmt->fetchAll();
}

// Saisie refusée : remise telle quelle
if ($saisieF = saisieReprise('facture')) {
    $facture = array_merge($facture ?: ['numero_facture' => null], array_filter($saisieF, 'is_scalar'));
    $factureLignes = array_map(static fn($l) => ['description' => (string)($l['description'] ?? ''), 'quantite' => (float)($l['quantite'] ?? 1), 'prix_unitaire' => (float)($l['prix'] ?? 0)],
        array_values(array_filter((array)($saisieF['lignes'] ?? []), 'is_array')));
}

require_once __DIR__ . '/../data/factures.php';
// Le numéro définitif est attribué à l'émission (voir data/factures.php)
$numeroFacture = isset($facture['numero_facture']) ? factureNumeroAffiche($facture['numero_facture']) : 'Nouvelle facture';

// Client pré-sélectionné
$clientId = $facture['client_id'] ?? getGet('client_id', '');
$consultationId = (int)($facture['consultation_id'] ?? getGet('consultation_id', 0)) ?: '';
// Depuis une séance : sa facture si elle existe déjà, sinon client et tarif remplis
if (!$facture && $consultationId) {
    require_once __DIR__ . '/../data/paiements.php';
    $seance = factureSeance($db, (int)$consultationId, (int)$userId);
    if (!$seance) {
        $consultationId = '';
    } elseif ($seance['facture_id']) {
        redirect('facture-view', ['id' => $seance['facture_id']]);
    } else {
        $clientId = $seance['client_id'];
        $factureLignes = $seance['ligne'] ? [$seance['ligne']] : [];
    }
}
?>

<div class="page-header">
    <div>
        <h1><?= $editId ? 'Modifier la facture' : 'Nouvelle facture' ?></h1>
        <p class="subtitle"><?= e($numeroFacture) ?> — le numéro est attribué quand la facture est émise</p>
    </div>
    <a href="<?= url('factures') ?>" class="btn btn-secondary">Retour</a>
</div>

<div class="page-body animate-in">
    <?php if ($manqueFacture = factureManque($db, $userId)): ?>
    <div class="alert alert-warning mb-2"><?= e($manqueFacture) ?> <a href="<?= url('parametres', ['rub' => 'cabinet']) ?>">Compléter mon cabinet</a></div>
    <?php endif; ?>
    <form method="POST" action="<?= url('factures') ?>" id="facture-form">
        <input type="hidden" name="action" value="facture-save">
        <input type="hidden" name="facture_id" value="<?= (int) $editId ?>">
        <input type="hidden" name="consultation_id" value="<?= e($consultationId) ?>">

        <div class="fac-haut">
            <!-- Informations principales -->
            <div class="card">
                <div class="card-header">
                    <h3>Informations</h3>
                </div>
                <div class="card-body">
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">Client <span class="required">*</span></label>
                            <select name="client_id" id="client_id" class="form-control" required>
                                <option value="">-- Sélectionner --</option>
                                <?php foreach ($clients as $c): ?>
                                    <option value="<?= $c['id'] ?>" <?= $clientId == $c['id'] ? 'selected' : '' ?>><?= e($c['prenom'] . ' ' . $c['nom']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Date facture <span class="required">*</span></label>
                            <input type="date" name="date_facture" class="form-control" required value="<?= e($facture['date_facture'] ?? date('Y-m-d')) ?>">
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">Date d'échéance</label>
                            <input type="date" name="date_echeance" class="form-control" value="<?= e($facture['date_echeance'] ?? date('Y-m-d')) ?>">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Mode de paiement</label>
                            <select name="mode_paiement" class="form-control">
                                <option value="">-- Non défini --</option>
                                <?php foreach (MODES_PAIEMENT as $key => $label): ?>
                                    <option value="<?= $key ?>" <?= ($facture['mode_paiement'] ?? '') === $key ? 'selected' : '' ?>><?= $label ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Résumé -->
            <div class="card">
                <div class="card-header">
                    <h3>Total</h3>
                </div>
                <div class="card-body">
                    <div class="total-summary">
                        <div class="total-row" style="display:none">
                            <span>Sous-total HT</span>
                            <span id="total-ht">0,00 €</span>
                        </div>
                        <div class="total-row" style="display:none">
                            <span>TVA (<span id="tva-rate">0</span>%)</span>
                            <span id="total-tva">0,00 €</span>
                        </div>
                        <div class="total-row total-final">
                            <span>Total</span>
                            <span id="total-ttc">0,00 €</span>
                        </div>
                        <p class="text-sm text-muted" style="margin:.5rem 0 0">Pas de TVA à ajouter : la mention « TVA non applicable » figure en bas de la facture (réglable dans Réglages).</p>
                    </div>
                    <input type="hidden" name="montant_ht" id="montant_ht" value="0">
                    <input type="hidden" name="montant_tva" id="montant_tva" value="0">
                    <input type="hidden" name="montant_ttc" id="montant_ttc" value="0">
                </div>
            </div>
        </div>

        <!-- Lignes de facture -->
        <div class="card mt-2">
            <div class="card-header">
                <h3>Prestations</h3>
                <button type="button" class="btn btn-outline btn-sm" onclick="addLigne()">+ Ajouter une ligne</button>
            </div>
            <div class="card-body">
                <!-- Ajout rapide depuis prestations -->
                <?php if (!empty($prestations)): ?>
                <div class="quick-add mb-2">
                    <label class="form-label">Ajout rapide :</label>
                    <div class="d-flex gap-1 flex-wrap">
                        <?php foreach ($prestations as $p): ?>
                            <button type="button" class="btn btn-outline btn-sm" onclick="addPrestation(<?= htmlspecialchars(json_encode($p)) ?>)">
                                <?= e($p['nom']) ?> (<?= number_format($p['tarif'], 2, ',', ' ') ?> €)
                            </button>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>

                <table class="table table-editable" id="lignes-table">
                    <thead>
                        <tr>
                            <th style="width: 50%;">Description</th>
                            <th style="width: 15%;">Quantité</th>
                            <th style="width: 15%;">Prix unitaire</th>
                            <th style="width: 15%;">Montant</th>
                            <th style="width: 5%;"></th>
                        </tr>
                    </thead>
                    <tbody id="lignes-body">
                        <!-- Lignes ajoutées dynamiquement -->
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Notes -->
        <div class="card mt-2">
            <div class="card-header">
                <h3>Notes et mentions</h3>
            </div>
            <div class="card-body">
                <div class="form-group">
                    <label class="form-label">Notes (visible sur la facture)</label>
                    <textarea name="notes" class="form-control" rows="2" placeholder="Notes pour le client..."><?= e($facture['notes'] ?? '') ?></textarea>
                </div>
                <div class="form-group">
                    <label class="form-label">Mentions légales</label>
                    <textarea name="mentions_legales" class="form-control" rows="3"><?= e($facture['mentions_legales'] ?? factureMentionsDefaut($settings['mentions_facture'] ?? '')) ?></textarea>
                </div>
            </div>
        </div>

        <div class="form-actions mt-2 d-flex justify-between">
            <a href="<?= url('factures') ?>" class="btn btn-secondary">Annuler</a>
            <div class="d-flex gap-1">
                <button type="submit" name="statut" value="brouillon" class="btn btn-outline">Enregistrer brouillon</button>
                <button type="submit" name="statut" value="envoyee" class="btn btn-primary" onclick="return confirm('Une fois marquée envoyée, la facture ne pourra plus être modifiée ni supprimée. Continuer ?');"><?= $facture ? 'Enregistrer et marquer envoyée' : 'Créer et marquer envoyée' ?></button>
            </div>
        </div>
    </form>
</div>

<style>
.fac-haut { display: grid; grid-template-columns: 2fr 1fr; gap: 1.5rem; }
@media (max-width: 800px) {
    .fac-haut { grid-template-columns: minmax(0, 1fr); }
    #lignes-table thead { display: none; }
    #lignes-table tr { display: grid; grid-template-columns: 1fr 1fr auto auto; gap: .4rem; align-items: center; padding: .6rem 0; border-bottom: 1px solid var(--cream-200); }
    #lignes-table td { padding: 0; border: 0; width: auto !important; }
    #lignes-table td:first-child { grid-column: 1 / -1; }
}
.total-summary { display: flex; flex-direction: column; gap: 0.5rem; }
.total-row { display: flex; justify-content: space-between; padding: 0.5rem 0; }
.total-final { border-top: 2px solid var(--sage-300); padding-top: 1rem; margin-top: 0.5rem; font-size: 1.2rem; font-weight: 700; color: var(--sage-700); }
.quick-add { padding: 1rem; background: var(--cream-50); border-radius: var(--radius-sm); }
</style>

<script>
let ligneIndex = 0;

function addLigne(description = '', quantite = 1, prix = 0) {
    const tbody = document.getElementById('lignes-body');
    const tr = document.createElement('tr');
    tr.innerHTML = `
        <td><input type="text" name="lignes[${ligneIndex}][description]" aria-label="Description" class="form-control" maxlength="255" required></td>
        <td><input type="number" name="lignes[${ligneIndex}][quantite]" aria-label="Quantité" class="form-control ligne-qte" min="0.01" max="9999" step="0.01" onchange="calculateTotals()"></td>
        <td><input type="number" name="lignes[${ligneIndex}][prix]" aria-label="Prix unitaire" class="form-control ligne-prix" min="0" max="99999" step="0.01" onchange="calculateTotals()"></td>
        <td class="ligne-montant" style="font-weight: 600; text-align: right;"></td>
        <td><button type="button" class="btn btn-danger btn-sm" onclick="removeLigne(this)">&times;</button></td>
    `;
    const inputs = tr.querySelectorAll('input');
    inputs[0].value = description;
    inputs[1].value = quantite;
    inputs[2].value = prix;
    tbody.appendChild(tr);
    ligneIndex++;
    calculateTotals();
}

function addPrestation(prestation) {
    // La ligne vide de départ laisse sa place
    document.querySelectorAll('#lignes-body tr').forEach(tr => {
        if (!tr.querySelector('[name$="[description]"]').value.trim() && !parseFloat(tr.querySelector('.ligne-prix').value)) tr.remove();
    });
    addLigne(prestation.nom, 1, parseFloat(prestation.tarif));
}

function removeLigne(btn) {
    btn.closest('tr').remove();
    calculateTotals();
}

function calculateTotals() {
    const rows = document.querySelectorAll('#lignes-body tr');
    let totalHT = 0;

    rows.forEach(row => {
        const qte = parseFloat(row.querySelector('.ligne-qte').value) || 0;
        const prix = parseFloat(row.querySelector('.ligne-prix').value) || 0;
        const montant = Math.round((qte * prix + Number.EPSILON) * 100) / 100; // comme sur la facture : total des montants arrondis
        row.querySelector('.ligne-montant').textContent = montant.toFixed(2).replace('.', ',') + ' €';
        totalHT += montant;
    });

    const tauxTva = 0; // Naturopathes généralement non assujettis
    const totalTva = totalHT * (tauxTva / 100);
    const totalTTC = totalHT + totalTva;

    document.getElementById('total-ht').textContent = totalHT.toFixed(2).replace('.', ',') + ' €';
    document.getElementById('total-tva').textContent = totalTva.toFixed(2).replace('.', ',') + ' €';
    document.getElementById('total-ttc').textContent = totalTTC.toFixed(2).replace('.', ',') + ' €';
    document.getElementById('tva-rate').textContent = tauxTva;

    document.getElementById('montant_ht').value = totalHT.toFixed(2);
    document.getElementById('montant_tva').value = totalTva.toFixed(2);
    document.getElementById('montant_ttc').value = totalTTC.toFixed(2);
}

const lignesExistantes = <?= json_encode(array_map(fn($l) => [$l['description'], (float) $l['quantite'], (float) $l['prix_unitaire']], $factureLignes), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
if (lignesExistantes.length) {
    lignesExistantes.forEach(l => addLigne(l[0], l[1], l[2]));
} else {
    <?= count($prestations) === 1 ? 'addPrestation(' . json_encode(['nom' => $prestations[0]['nom'], 'tarif' => $prestations[0]['tarif']], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ');' : "addLigne('', 1, '');" ?>

}
</script>
