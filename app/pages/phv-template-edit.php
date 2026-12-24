<?php
/**
 * Édition d'un template PHV
 */
$db = getDB();
$userId = currentUserId();
$templateId = (int)getGet('id');

$template = null;
if ($templateId) {
    $stmt = $db->prepare("SELECT * FROM phv_templates WHERE id = ? AND user_id = ?");
    $stmt->execute([$templateId, $userId]);
    $template = $stmt->fetch();
    if (!$template) {
        flashSet('error', 'Ensemble de conseils introuvable.');
        redirect('phv-templates');
    }
}

$isEdit = $template !== null;
?>

<div class="page-header">
    <div>
        <h1><?= $isEdit ? 'Modifier l\'ensemble de conseils' : 'Nouvel ensemble de conseils' ?></h1>
        <p class="subtitle"><?= $isEdit ? e($template['nom']) : 'Des conseils que vous donnez souvent, à insérer en un clic dans le PHV' ?></p>
    </div>
    <a href="<?= url('phv-templates') ?>" class="btn btn-secondary">Retour</a>
</div>

<div class="page-body animate-in">
    <form method="POST" action="<?= url('phv-templates') ?>">
        <input type="hidden" name="action" value="phv-template-save">
        <input type="hidden" name="template_id" value="<?= $templateId ?>">

        <div class="card mb-2">
            <div class="card-header">
                <h3>Informations générales</h3>
            </div>
            <div class="card-body">
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Nom de l'ensemble <span class="required">*</span></label>
                        <input type="text" name="nom" class="form-control" required maxlength="200" value="<?= e($template['nom'] ?? '') ?>" placeholder="Ex: Template troubles digestifs">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Catégorie de motif</label>
                        <select name="motif_categorie" class="form-control">
                            <option value="">-- Toutes catégories --</option>
                            <?php foreach (MOTIF_CATEGORIES as $key => $label): ?>
                                <option value="<?= $key ?>" <?= ($template['motif_categorie'] ?? '') === $key ? 'selected' : '' ?>><?= $label ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label">Description</label>
                    <textarea name="description" class="form-control" rows="2" placeholder="Ex. : conseils de base pour la fatigue saisonnière"><?= e($template['description'] ?? '') ?></textarea>
                </div>
            </div>
        </div>

        <div class="card mb-2">
            <div class="card-header">
                <h3>Alimentation</h3>
            </div>
            <div class="card-body">
                <div class="form-group">
                    <label class="form-label">Conseils alimentation généraux</label>
                    <textarea name="alimentation" class="form-control" rows="3"><?= e($template['alimentation'] ?? '') ?></textarea>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Aliments à éviter</label>
                        <textarea name="alimentation_eviter" class="form-control" rows="3"><?= e($template['alimentation_eviter'] ?? '') ?></textarea>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Aliments à privilégier</label>
                        <textarea name="alimentation_privilegier" class="form-control" rows="3"><?= e($template['alimentation_privilegier'] ?? '') ?></textarea>
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label">Menu type</label>
                    <textarea name="menu_type" class="form-control" rows="4"><?= e($template['menu_type'] ?? '') ?></textarea>
                </div>
            </div>
        </div>

        <div class="card mb-2">
            <div class="card-header">
                <h3>Mode de vie</h3>
            </div>
            <div class="card-body">
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Activité physique</label>
                        <textarea name="activite_physique" class="form-control" rows="3"><?= e($template['activite_physique'] ?? '') ?></textarea>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Gestion du stress</label>
                        <textarea name="gestion_stress" class="form-control" rows="3"><?= e($template['gestion_stress'] ?? '') ?></textarea>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Routine matin</label>
                        <textarea name="routine_matin" class="form-control" rows="3"><?= e($template['routine_matin'] ?? '') ?></textarea>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Routine soir</label>
                        <textarea name="routine_soir" class="form-control" rows="3"><?= e($template['routine_soir'] ?? '') ?></textarea>
                    </div>
                </div>
            </div>
        </div>

        <div class="card mb-2">
            <div class="card-header">
                <h3>Compléments & Soins</h3>
            </div>
            <div class="card-body">
<?php
// Compléments : enregistrés en JSON, saisis ligne par ligne. Un ancien texte
// libre (non JSON) devient une ligne pour ne rien perdre.
$complements = [];
$brut = trim((string)($template['complements'] ?? ''));
if ($brut !== '') {
    $dec = json_decode($brut, true);
    if (is_array($dec)) {
        foreach ($dec as $c) {
            if (is_array($c)) {
                $complements[] = ['nom' => (string)($c['nom'] ?? ''), 'posologie' => (string)($c['posologie'] ?? ''), 'duree' => (string)($c['duree'] ?? '')];
            }
        }
    } else {
        $complements[] = ['nom' => $brut, 'posologie' => '', 'duree' => ''];
    }
}
if (!$complements) {
    $complements[] = ['nom' => '', 'posologie' => '', 'duree' => ''];
}
$mesProduits = [];
try {
    $stP = $db->prepare("SELECT nom, posologie, duree FROM produits WHERE user_id = ? AND actif = 1 ORDER BY nom");
    $stP->execute([$userId]);
    $mesProduits = $stP->fetchAll();
} catch (PDOException $e) {
}
?>
                <div class="form-group">
                    <span class="form-label">Compléments recommandés</span>
                    <div id="tcLignes">
                        <?php foreach ($complements as $c): ?>
                        <div class="tc-ligne">
                            <input type="text" name="comp_nom[]" class="form-control" list="tcProduits" placeholder="Nom (ex. Magnésium bisglycinate)" aria-label="Nom du complément" value="<?= e($c['nom']) ?>">
                            <input type="text" name="comp_posologie[]" class="form-control" placeholder="Posologie (ex. 1 gélule le soir)" aria-label="Posologie" value="<?= e($c['posologie']) ?>">
                            <input type="text" name="comp_duree[]" class="form-control" placeholder="Durée (ex. 1 mois)" aria-label="Durée" value="<?= e($c['duree']) ?>">
                            <button type="button" class="btn btn-secondary tc-suppr" title="Retirer ce complément" aria-label="Retirer ce complément">✕</button>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <button type="button" class="btn btn-outline btn-sm" id="tcAjouter" style="margin-top:.5rem">+ Ajouter un complément</button>
                    <?php if ($mesProduits): ?>
                        <p class="form-hint">Commencez à taper : vos produits s'affichent et remplissent la posologie et la durée.</p>
                    <?php endif; ?>
                    <datalist id="tcProduits">
                        <?php foreach ($mesProduits as $pr): ?><option value="<?= e($pr['nom']) ?>"></option><?php endforeach; ?>
                    </datalist>
                </div>
                <style>
                .tc-ligne{display:grid;grid-template-columns:2fr 2fr 1fr auto;gap:.5rem;margin-bottom:.5rem;align-items:center}
                @media (max-width:700px){.tc-ligne{grid-template-columns:1fr auto;padding:.6rem;border:1px solid var(--border,#e5e0d6);border-radius:10px}.tc-ligne input[name="comp_nom[]"]{grid-column:1}.tc-ligne input:not([name="comp_nom[]"]){grid-column:1}.tc-ligne .tc-suppr{grid-column:2;grid-row:1}}
                </style>
                <script>
                (function () {
                    var lignes = document.getElementById('tcLignes');
                    var produits = <?= json_encode(array_column($mesProduits, null, 'nom'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
                    document.getElementById('tcAjouter').addEventListener('click', function () {
                        var modele = lignes.querySelector('.tc-ligne');
                        var n = modele.cloneNode(true);
                        n.querySelectorAll('input').forEach(function (i) { i.value = ''; });
                        lignes.appendChild(n);
                        n.querySelector('input').focus();
                    });
                    lignes.addEventListener('click', function (ev) {
                        var b = ev.target.closest('.tc-suppr');
                        if (!b) { return; }
                        var l = b.closest('.tc-ligne');
                        if (lignes.querySelectorAll('.tc-ligne').length > 1) { l.remove(); }
                        else { l.querySelectorAll('input').forEach(function (i) { i.value = ''; }); }
                    });
                    lignes.addEventListener('change', function (ev) {
                        var i = ev.target;
                        if (i.name !== 'comp_nom[]' || !produits[i.value]) { return; }
                        var l = i.closest('.tc-ligne'), p = produits[i.value];
                        var po = l.querySelector('[name="comp_posologie[]"]'), du = l.querySelector('[name="comp_duree[]"]');
                        if (!po.value && p.posologie) { po.value = p.posologie; }
                        if (!du.value && p.duree) { du.value = p.duree; }
                    });
                })();
                </script>
                <div class="form-group">
                    <label class="form-label">Soins naturels</label>
                    <textarea name="soins_naturels" class="form-control" rows="3"><?= e($template['soins_naturels'] ?? '') ?></textarea>
                </div>
                <div class="form-group">
                    <label class="form-label">Recommandations complémentaires</label>
                    <textarea name="recommandations_complementaires" class="form-control" rows="3"><?= e($template['recommandations_complementaires'] ?? '') ?></textarea>
                </div>
            </div>
        </div>

        <div class="form-actions d-flex justify-between">
            <a href="<?= url('phv-templates') ?>" class="btn btn-secondary">Annuler</a>
            <button type="submit" class="btn btn-primary"><?= $isEdit ? 'Enregistrer les modifications' : 'Ajouter à ma bibliothèque' ?></button>
        </div>
    </form>
</div>
