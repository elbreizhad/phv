<?php
/**
 * Sélecteur « Agenda / Demandes de RDV » en haut des deux pages (Pro et Premium).
 * Attend $ongletAgenda = 'agenda' | 'demandes'.
 */
require_once __DIR__ . '/../../data/formules.php';
if (formuleAuMoins(currentUserId(), 'pro')):
    $nbDemNouv = 0;
    try {
        $st = getDB()->prepare("SELECT COUNT(*) FROM demandes_rdv WHERE user_id = ? AND statut = 'nouvelle'");
        $st->execute([currentUserId()]);
        $nbDemNouv = (int) $st->fetchColumn();
    } catch (Throwable $e) {
        // table absente tant que le déploiement n'a pas créé le schéma du site public
    }
?>
<nav class="ag-onglets" aria-label="Agenda et demandes de rendez-vous">
    <a href="<?= url('agenda') ?>"<?= $ongletAgenda === 'agenda' ? ' aria-current="page"' : '' ?>>Agenda</a>
    <a href="<?= url('demandes') ?>"<?= $ongletAgenda === 'demandes' ? ' aria-current="page"' : '' ?>>Demandes de RDV<?php if ($nbDemNouv > 0): ?> <span class="ag-nb" title="<?= $nbDemNouv ?> nouvelle<?= $nbDemNouv > 1 ? 's' : '' ?> demande<?= $nbDemNouv > 1 ? 's' : '' ?>"><?= $nbDemNouv ?></span><?php endif; ?></a>
</nav>
<style>
.ag-onglets{display:inline-flex;gap:.25rem;padding:.25rem;margin:0 0 1rem;background:var(--cream-200,#f1ece2);border-radius:12px;max-width:100%;overflow-x:auto}
.ag-onglets a{display:inline-flex;align-items:center;gap:.4rem;padding:.45rem 1rem;border-radius:9px;color:#4a5240;font-weight:500;text-decoration:none;white-space:nowrap;min-height:38px}
.ag-onglets a:hover{background:#ffffff99}
.ag-onglets a[aria-current=page]{background:#fff;color:#2d5a3d;font-weight:600;box-shadow:0 1px 3px rgba(30,43,27,.12)}
.ag-nb{background:#c4704b;color:#fff;border-radius:999px;font-size:.75rem;font-weight:700;padding:0 .45rem;line-height:1.5}
</style>
<?php endif; ?>
