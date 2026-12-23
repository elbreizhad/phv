<?php
/**
 * Pied du menu : la personne connectée, son abonnement et ses crédits IA.
 * Le nom ouvre un volet pour tout gérer (data/abonnements.php, aboPiedMenu).
 */
require_once __DIR__ . '/../data/abonnements.php';
$pmNom = trim(currentUserName());
try {
    $pm = aboPiedMenu(getDB(), (int)currentUserId());
} catch (Throwable $pmErreur) { // jamais bloquant : le menu s'affiche partout
    error_log('Pied de menu : ' . $pmErreur->getMessage());
    $pm = ['formule' => 'Mon compte', 'ligne' => 'Mon compte', 'etiquette' => '', 'alerte' => false, 'phrase' => '', 'credits' => null, 'bouton' => null,
        'actions' => [['Voir mon abonnement', url('abonnement')]]];
}
$pmInitiales = '';
foreach (array_slice(preg_split('/\s+/u', $pmNom, -1, PREG_SPLIT_NO_EMPTY) ?: ['?'], 0, 2) as $pmMot) {
    $pmInitiales .= mb_strtoupper(mb_substr($pmMot, 0, 1));
}
// Pendant une séance, l'espace Stripe s'ouvre à côté : l'appel n'est pas coupé (les liens le font déjà)
$pmCible = $page === 'consultation-beta' ? ' target="_blank"' : '';
$pmAction = static function (array $a, string $classe) use ($pmCible): string {
    if ($a[1] !== null) {
        return '<a class="' . $classe . '" href="' . e($a[1]) . '">' . e($a[0]) . '</a>';
    }
    return '<form method="POST" action="' . e(url('abonnement')) . '"' . $pmCible . '><input type="hidden" name="action" value="abonnement-portail"><input type="hidden" name="but" value="' . e($a[2]) . '">'
        . '<button type="submit" class="' . $classe . '">' . e($a[0]) . '</button></form>';
};
$pmC = $pm['credits'];
if ($pmC) {
    $pmPct = max(0, min(100, (int)round(100 * $pmC['reste'] / $pmC['mois'])));
    $pmJauge = '<span class="pm-jauge' . ($pmC['reste'] <= max(10, (int)round($pmC['mois'] * 0.15)) ? ' bas' : '') . '"><i style="width:' . $pmPct . '%"></i></span>';
}
?>
<div class="sidebar-footer" id="piedMenu">
    <div class="pm-volet" id="pmVolet" hidden>
        <div class="pm-tete">
            <strong><?= e($pm['formule']) ?></strong><?php if ($pm['etiquette'] !== ''): ?> <span class="pm-tag<?= $pm['alerte'] ? ' alerte' : '' ?>"><?= e($pm['etiquette']) ?></span><?php endif; ?>
            <?php if ($pm['phrase'] !== ''): ?><p><?= e($pm['phrase']) ?></p><?php endif; ?>
            <?php if ($pmC): ?><p>Crédits IA : <?= $pmC['reste'] ?> sur <?= $pmC['mois'] ?> ce mois-ci<?= $pmC['achetes'] ? ', plus ' . $pmC['achetes'] . ' acheté' . ($pmC['achetes'] > 1 ? 's' : '') : '' ?>. Ils repartent le 1er du mois.</p><?php endif; ?>
        </div>
        <?php foreach ($pm['actions'] as $pmA) { echo $pmAction($pmA, 'pm-ligne'); } ?>
        <a class="pm-ligne" href="<?= url('parametres', ['rub' => 'profil']) ?>">Mon profil</a>
        <a class="pm-ligne pm-quitter" href="<?= url('logout') ?>">Quitter</a>
    </div>
    <?php if ($pm['bouton']) { echo $pmAction($pm['bouton'], 'pm-alerte'); } ?>
    <button type="button" class="pm-moi<?= $pm['alerte'] ? ' alerte' : '' ?>" id="pmMoi" aria-expanded="false" aria-controls="pmVolet" title="Mon compte et mon abonnement">
        <span class="pm-avatar" aria-hidden="true"><?= e($pmInitiales) ?></span>
        <span class="pm-qui"><b><?= e($pmNom) ?></b><small><?= e($pm['ligne']) ?></small>
            <?php if ($pmC): ?><span class="pm-credits"><?= $pmJauge ?><span><?= $pmC['reste'] ?>/<?= $pmC['mois'] ?> crédits<span class="sr-only"> IA restants</span></span></span><?php endif; ?>
        </span>
        <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 15l6-6 6 6"/></svg>
    </button>
</div>
