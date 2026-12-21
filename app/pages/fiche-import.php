<?php
/** Import d'une fiche depuis un PDF, transformée par l'IA. */
require_once __DIR__ . '/../data/fiches-import.php';
$uid = currentUserId();
$type = in_array(getGet('type'), ['matiere', 'pathologie'], true) ? getGet('type') : 'auto';
$acces = fiAcces($uid);
$db = getDB();
$attente = $acces ? fiEnAttente($uid) : null;
$solde = ($acces && !isAdmin()) ? iaSolde($db, $uid) : null;
$parCredit = (int)iaConfig()['import_pages_par_credit'];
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
    <?php elseif ($attente):
        $n = (int)$attente['pages'];
        $approfondi = $n > (int)iaConfig()['import_seuil_pages'];
        $libPages = ($attente['exact'] ? '' : 'environ ') . $n . ' page' . ($n > 1 ? 's' : '');
        $typeLib = ['auto' => "choisi par l'IA", 'matiere' => 'ressource', 'pathologie' => 'fiche pathologie'][$attente['type']] ?? '';
    ?>
    <div class="card" id="fiConfirmation"><div class="card-body">
        <h3 style="margin-top:0">Avant de lancer l'import</h3>
        <table class="table" style="margin-bottom:1rem">
            <tr><th>Document</th><td><?= e($attente['nom']) ?></td></tr>
            <tr><th>Taille</th><td><?= $libPages ?></td></tr>
            <tr><th>Type de fiche</th><td><?= e($typeLib) ?><?= $attente['commune'] ? ' — base commune' : '' ?></td></tr>
            <tr><th>Lecture</th><td><?= $approfondi ? 'approfondie (document long)' : 'rapide' ?></td></tr>
        </table>
        <div class="alert alert-info" id="fiCout"><div>
            <?php $prixImp = iaPrixImport($n); if ($solde === null): ?>
                Ce document fait <strong><?= $libPages ?></strong> ; l'import ne consomme pas de crédits pour l'administration.
            <?php elseif ($solde['disponibles'] === null): ?>
                Ce document fait <strong><?= $libPages ?></strong> et coûte <strong><?= $prixImp ?> crédit<?= $prixImp > 1 ? 's' : '' ?> IA</strong> (votre formule n'est pas limitée ce mois-ci).
            <?php else: ?>
                Ce document fait <strong><?= $libPages ?></strong> et coûte <strong><?= $prixImp ?> crédit<?= $prixImp > 1 ? 's' : '' ?> IA</strong> :
                il vous en restera <strong><?= max(0, $solde['disponibles'] - $prixImp) ?></strong>.
            <?php endif; ?>
            Les crédits ne sont débités que si des fiches sont créées.
        </div></div>
        <?php if (isAdmin()):
            $cout = fiCoutEstime($n, $attente['modele']) * (float)iaConfig()['taux_eur']; ?>
            <p class="text-sm text-muted">Administration : modèle <?= e($attente['modele']) ?>, coût estimé ≈ <?= number_format($cout, 2, ',', ' ') ?> €.</p>
        <?php endif; ?>
        <div class="d-flex gap-1" style="align-items:center;flex-wrap:wrap">
            <form method="POST" action="<?= url('fiche-import', ['type' => $attente['type']]) ?>" id="fiForm">
                <input type="hidden" name="action" value="fiche-import-confirmer">
                <input type="hidden" name="type" value="<?= e($attente['type']) ?>">
                <button type="submit" class="btn btn-primary" id="fiBtn">Lancer l'import</button>
            </form>
            <form method="POST" action="<?= url('fiche-import', ['type' => $attente['type']]) ?>">
                <input type="hidden" name="action" value="fiche-import-annuler">
                <input type="hidden" name="type" value="<?= e($attente['type']) ?>">
                <button type="submit" class="btn btn-secondary">Annuler</button>
            </form>
            <span class="text-sm text-muted" id="fiAttente" hidden>Lecture du document par l'IA… (<?= $approfondi ? 'quelques minutes' : "jusqu'à une minute" ?>)</span>
        </div>
    </div></div>
    <script>document.getElementById('fiForm').addEventListener('submit',()=>{const b=document.getElementById('fiBtn');b.disabled=true;b.textContent='Import en cours…';document.getElementById('fiAttente').hidden=false});</script>
    <?php else: ?>
    <form method="POST" action="<?= url('fiche-import', ['type' => $type]) ?>" enctype="multipart/form-data" id="fiForm">
        <input type="hidden" name="action" value="fiche-import">
        <div class="card"><div class="card-body">
            <div class="form-group">
                <label class="form-label">Document PDF (15 Mo et <?= FI_PAGES_MAX ?> pages maximum)</label>
                <input type="file" name="pdf" accept="application/pdf,.pdf" class="form-control" required>
            </div>
            <div class="form-group">
                <label class="form-label">Type de fiche</label>
                <select name="type" class="form-control">
                    <option value="auto" <?= $type === 'auto' ? 'selected' : '' ?>>Laisser l'IA choisir</option>
                    <option value="matiere" <?= $type === 'matiere' ? 'selected' : '' ?>>Ressource (plante, huile essentielle, complément…)</option>
                    <option value="pathologie" <?= $type === 'pathologie' ? 'selected' : '' ?>>Fiche pathologie</option>
                </select>
            </div>
            <?php if (isAdmin()): ?>
            <label class="d-flex gap-1" style="align-items:center;margin-bottom:1rem"><input type="checkbox" name="commune" value="1"> Ajouter directement à la base commune (pour tous les praticiens)</label>
            <?php endif; ?>
            <ul class="text-sm text-muted">
                <li>Coût : 1 crédit IA par <?= $parCredit ?> page<?= $parCredit > 1 ? 's' : '' ?>. Après l'envoi, vous verrez le prix exact avant de confirmer.</li>
                <li>Un document peut contenir plusieurs plantes ou pathologies : une fiche est créée pour chacune.</li>
                <li>L'IA recopie le document sans rien inventer ; les fiches sont marquées « à relire » jusqu'à ce que vous les enregistriez.</li>
                <li>Le PDF n'est pas conservé. N'importez pas de documents contenant des données de clientes.</li>
                <?php if ($solde && $solde['disponibles'] !== null): ?><li>Crédits IA disponibles : <?= (int)$solde['disponibles'] ?> (<a href="<?= url('abonnement') ?>#ia-credits">en ajouter</a>).</li><?php endif; ?>
            </ul>
            <button type="submit" class="btn btn-primary" id="fiBtn">Envoyer le document</button>
        </div></div>
    </form>
    <script>document.getElementById('fiForm').addEventListener('submit',()=>{const b=document.getElementById('fiBtn');b.disabled=true;b.textContent='Envoi…'});</script>
    <?php endif; ?>
</div>
