<?php
/**
 * Bandeau « PHV en cours » en haut des pages de la bibliothèque : rappelle
 * pour quelle cliente on cherche, quels points de sa fiche colorent les
 * alertes, et ramène au PHV.
 */
require_once __DIR__ . '/../../data/biblio-reliee.php';
$bpPhv = brPhvEnCours(getDB(), (int)currentUserId());
if (!$bpPhv) {
    return;
}
$bpProfil = brResumeProfil($bpPhv['profil']);
?>
<div class="page-body" style="padding-bottom:0">
    <div class="br-bandeau" role="region" aria-label="PHV en cours">
        <span class="br-point" aria-hidden="true"></span>
        <div style="flex:1;min-width:200px">
            <strong>PHV en cours : <?= e(brNomCliente($bpPhv)) ?></strong><?= $bpPhv['motif'] !== '' ? ' · ' . e($bpPhv['motif']) : '' ?>
            <div class="text-sm text-muted">
                <?= $bpProfil ? 'Alertes adaptées à sa fiche : ' . e(implode(', ', $bpProfil)) . '. ' : 'Rien de particulier noté sur sa fiche (grossesse, traitements, allergies…). ' ?>
                Les boutons « Ajouter au PHV » complètent ce PHV.
            </div>
        </div>
        <?php require_once __DIR__ . '/../../data/formules.php'; if (isAdmin() || formuleAuMoins((int)currentUserId(), 'pro')): ?>
        <a href="<?= url('ressources', ['tiroir' => 1]) ?>" class="btn btn-outline btn-sm">Vérifier ce PHV</a>
        <?php endif; ?>
        <a href="<?= url('phv-beta', ['id' => $bpPhv['consultation_id']]) ?>" class="btn btn-primary btn-sm">Retour au PHV</a>
        <form method="POST" action="<?= url('ressources') ?>" style="display:inline">
            <input type="hidden" name="action" value="biblio-phv">
            <input type="hidden" name="op" value="oublier">
            <input type="hidden" name="retour" value="<?= e($_SERVER['QUERY_STRING'] ?? '') ?>">
            <button type="submit" class="btn btn-outline btn-sm" title="Ne plus relier la bibliothèque à ce PHV">Fermer</button>
        </form>
    </div>
</div>
<style>
.br-bandeau { display:flex; gap:.8rem; align-items:center; flex-wrap:wrap; padding:.7rem 1rem; border:1px solid var(--sage-300, #b9c9b0); background:var(--sage-50, #f3f7f0); border-radius:var(--radius-md, 10px); }
.br-point { width:10px; height:10px; border-radius:50%; background:var(--sage-600, #5a7a4f); box-shadow:0 0 0 4px rgba(90,122,79,.18); }
</style>
