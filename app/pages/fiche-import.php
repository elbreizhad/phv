<?php
/** Import d'une fiche depuis un PDF, transformée par l'IA. */
require_once __DIR__ . '/../data/fiches-import.php';
$uid = currentUserId();
$type = in_array(getGet('type'), ['matiere', 'pathologie'], true) ? getGet('type') : 'auto';
$acces = fiAcces($uid);
$utilises = fiImportsMois($uid);
?>
<div class="page-header">
    <div>
        <h1>Importer une fiche depuis un PDF</h1>
        <p class="subtitle">L'IA lit le document et crée la ou les fiches dans votre bibliothèque</p>
    </div>
    <a href="<?= url($type === 'pathologie' ? 'fiches' : 'ressources') ?>" class="btn btn-secondary">Retour</a>
</div>
<div class="page-body animate-in">
    <?php if (!$acces): ?>
        <div class="card"><div class="card-body">L'import par IA est disponible avec les formules Pro et Premium, une fois l'IA activée par l'administration. Vous pouvez toujours <a href="<?= url('fiche-edit', ['type' => $type === 'auto' ? 'matiere' : $type]) ?>">créer une fiche à la main</a>.</div></div>
    <?php else: ?>
    <form method="POST" action="<?= url('fiche-import', ['type' => $type]) ?>" enctype="multipart/form-data" id="fiForm">
        <input type="hidden" name="action" value="fiche-import">
        <div class="card"><div class="card-body">
            <div class="form-group">
                <label class="form-label">Document PDF (15 Mo maximum)</label>
                <input type="file" name="pdf" accept="application/pdf,.pdf" class="form-control" required>
            </div>
            <div class="form-group">
                <label class="form-label">Type de fiche</label>
                <select name="type" class="form-control">
                    <option value="auto" <?= $type === 'auto' ? 'selected' : '' ?>>Laisser l'IA choisir</option>
                    <option value="matiere" <?= $type === 'matiere' ? 'selected' : '' ?>>Matière médicale (plante, huile essentielle, complément…)</option>
                    <option value="pathologie" <?= $type === 'pathologie' ? 'selected' : '' ?>>Fiche pathologie</option>
                </select>
            </div>
            <?php if (isAdmin()): ?>
            <label class="d-flex gap-1" style="align-items:center;margin-bottom:1rem"><input type="checkbox" name="commune" value="1"> Ajouter directement à la base commune (pour tous les praticiens)</label>
            <?php endif; ?>
            <ul class="text-sm text-muted">
                <li>Un document peut contenir plusieurs plantes ou pathologies : une fiche est créée pour chacune.</li>
                <li>L'IA recopie le document sans rien inventer ; les fiches sont marquées « à relire » jusqu'à ce que vous les enregistriez.</li>
                <li>Le PDF n'est pas conservé. N'importez pas de documents contenant des données de clientes.</li>
                <?php if (!isAdmin()): ?><li><?= $utilises ?> import(s) ce mois-ci sur <?= FI_IMPORTS_MOIS ?>.</li><?php endif; ?>
            </ul>
            <button type="submit" class="btn btn-primary" id="fiBtn">Importer</button>
            <span class="text-sm text-muted" id="fiAttente" hidden>Lecture du document par l'IA… (jusqu'à une ou deux minutes)</span>
        </div></div>
    </form>
    <script>document.getElementById('fiForm').addEventListener('submit',()=>{const b=document.getElementById('fiBtn');b.disabled=true;b.textContent='Import en cours…';document.getElementById('fiAttente').hidden=false});</script>
    <?php endif; ?>
</div>
