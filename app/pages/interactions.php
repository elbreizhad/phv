<?php
/**
 * Base d'interactions plantes / compléments / médicaments (lecture seule).
 * Ce sont ces règles qui déclenchent les alertes « Interaction » de la consultation bêta.
 */
require_once __DIR__ . '/../data/interactions.php';
$base = interactionsBase();
?>
<div class="page-header">
    <div>
        <h1>Interactions plantes et médicaments</h1>
        <p class="subtitle"><?= count($base) ?> règles fixes, avec leur source : elles déclenchent les alertes pendant la consultation bêta.</p>
    </div>
</div>
<div class="page-body animate-in">
    <div class="cb-info" style="padding:.8rem 1.1rem;border-radius:8px;background:#fdf5f0;border:1px solid #f3ccb0;color:#6d3a28;margin-bottom:1rem">
        Une alerte s'affiche quand la séance ou la fiche client citent à la fois le produit naturel et le médicament.
        Cette liste n'est pas exhaustive : en cas de doute, renvoyez toujours vers le médecin ou le pharmacien.
    </div>
    <?php foreach ($base as [$cle, $produit, , $medic, , $risque, $conduite, $source]): ?>
        <div class="card" style="margin-bottom:.8rem"><div class="card-body">
            <h3 style="margin:0 0 .3rem;font-size:1.05rem"><?= e($produit) ?> <span class="text-muted">et</span> <?= e($medic) ?></h3>
            <p style="margin:0 0 .3rem"><?= e($risque) ?></p>
            <p style="margin:0 0 .3rem"><strong><?= e($conduite) ?></strong></p>
            <p class="text-sm text-muted" style="margin:0">Source : <?= e($source) ?></p>
        </div></div>
    <?php endforeach; ?>
</div>
