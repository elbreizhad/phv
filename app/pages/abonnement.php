<?php
/**
 * Abonnement du praticien : statut, formule, prélèvements automatiques par
 * Stripe (souscription, espace client pour carte / formule / factures /
 * résiliation) et activation d'un code d'essai.
 */
require_once __DIR__ . '/../data/abonnements.php';
require_once __DIR__ . '/../data/ia.php';
require_once __DIR__ . '/../data/ia-credits.php';

$db = getDB();
$uid = currentUserId();
$cfgAbo = aboConfig();
$noms = formulesListe();
$retour = '';
$retourType = 'success';

// Retour de la page de paiement Stripe : l'accès s'ouvre sans attendre le webhook
if (getGet('stripe') === 'ok' && getGet('session') !== '') {
    try {
        $retour = aboVerifierSession($db, $uid, (string)getGet('session'))
            ? 'Merci ! Votre abonnement est enregistré.'
            : 'Paiement reçu par Stripe : la confirmation arrive dans quelques instants (actualisez la page).';
        $retourType = 'success';
    } catch (RuntimeException $e) {
        $retour = 'Confirmation en attente : ' . $e->getMessage();
        $retourType = 'warning';
    }
} elseif (getGet('credits') === 'ok' && getGet('session') !== '') {
    // Retour d'un achat de séances IA : crédit immédiat, sans attendre le webhook
    try {
        $retour = iaCreditsVerifierSession($db, $uid, (string)getGet('session'))
            ? 'Merci ! Vos séances avec l\'IA sont ajoutées.'
            : 'Paiement reçu par Stripe : vos séances arrivent dans quelques instants (actualisez la page).';
    } catch (RuntimeException | PDOException $e) {
        $retour = 'Confirmation en attente : vos séances arrivent dans quelques instants (actualisez la page).';
        $retourType = 'warning';
    }
} elseif (getGet('credits') === 'annule') {
    $retour = 'Achat interrompu : rien n\'a été prélevé.';
    $retourType = 'warning';
} elseif (getGet('stripe') === 'annule') {
    $retour = 'Paiement interrompu : rien n\'a été prélevé. Vous pouvez reprendre quand vous voulez.';
    $retourType = 'warning';
} else {
    // retour de l'espace client Stripe (changement de formule, résiliation…) : relecture, au plus une fois par minute
    $ligne = null;
    try {
        $ligne = aboLigne($db, $uid);
    } catch (PDOException $e) {
    }
    if (aboGereParStripe($ligne) && time() - (int)($_SESSION['abo_relu'] ?? 0) > 60) {
        $_SESSION['abo_relu'] = time();
        try {
            aboActualiser($db, $uid);
        } catch (RuntimeException $e) {
        }
    }
}

$sub = getSubscription($uid);
$isActive = hasActiveSubscription($uid);
$stripeGere = aboGereParStripe($sub);
$stripeOk = aboStripePret();
$proposees = aboFormulesProposees();
$formuleActuelle = formuleDe($uid);
$aboEnCours = $stripeGere && in_array($sub['stripe_statut'], ['trialing', 'active', 'past_due'], true);
$essaiDispo = $cfgAbo['essai_jours'] > 0 && !($sub && (int)($sub['essai_utilise'] ?? 0) === 1);
$euros = fn(?float $m) => $m === null ? '' : rtrim(rtrim(number_format($m, 2, ',', ' '), '0'), ',') . ' €';
?>

<div class="page-header">
    <div>
        <h1>Abonnement</h1>
        <p class="subtitle">Votre formule NaturoVisio et vos prélèvements</p>
    </div>
</div>

<div class="page-body animate-in">

    <?php if ($retour): ?>
        <div class="alert alert-<?= e($retourType) ?> mb-2"><?= e($retour) ?></div>
    <?php endif; ?>

    <div class="card" style="margin-bottom:1.5rem;">
        <div class="card-header"><h3>Statut actuel</h3></div>
        <div class="card-body">
            <?php if ($stripeGere): [$cls, $lib] = aboStatutStripe($sub['stripe_statut']); ?>
                <p style="margin:0"><span class="badge <?= $cls ?>"><?= e($lib) ?></span>
                    <span style="margin-left:.5rem">Formule <strong><?= e($noms[$sub['formule']] ?? $noms[$formuleActuelle] ?? '') ?></strong><?= $sub['periodicite'] ? ' — ' . e(mb_strtolower(aboPeriodicites()[$sub['periodicite']] ?? '')) : '' ?></span></p>
                <?php if ($sub['stripe_statut'] === 'trialing' && $sub['prochain_prelevement']): ?>
                    <p class="mt-2">Essai gratuit jusqu'au <strong><?= formatDate($sub['prochain_prelevement']) ?></strong>.
                        <?= (int)$sub['fin_programmee'] === 1 ? 'Résiliation programmée : rien ne sera prélevé.' : 'Premier prélèvement à cette date.' ?></p>
                <?php elseif (in_array($sub['stripe_statut'], ['active', 'past_due'], true) && $sub['prochain_prelevement']): ?>
                    <p class="mt-2"><?= (int)$sub['fin_programmee'] === 1
                        ? 'Résiliation programmée : votre accès reste ouvert jusqu\'au <strong>' . formatDate($sub['prochain_prelevement']) . '</strong>.'
                        : 'Prochain prélèvement le <strong>' . formatDate($sub['prochain_prelevement']) . '</strong>.' ?></p>
                <?php endif; ?>
                <?php if ($sub['stripe_statut'] === 'past_due'): ?>
                    <div class="alert alert-warning mt-2">Le dernier prélèvement a échoué. Stripe va réessayer : mettez à jour votre carte pour garder l'accès.</div>
                <?php elseif (in_array($sub['stripe_statut'], ['canceled', 'unpaid', 'incomplete_expired'], true)): ?>
                    <p class="mt-2">Votre abonnement est arrêté. Choisissez une formule ci-dessous pour reprendre : vos dossiers sont conservés.</p>
                <?php elseif ($sub['stripe_statut'] === 'incomplete'): ?>
                    <p class="mt-2">Le paiement doit encore être confirmé auprès de votre banque.</p>
                <?php endif; ?>
                <?php if (!empty($sub['stripe_client'])): ?>
                    <form method="POST" action="<?= url('abonnement') ?>" class="d-flex gap-1 mt-2" style="flex-wrap:wrap">
                        <input type="hidden" name="action" value="abonnement-portail">
                        <button type="submit" class="btn btn-primary">Gérer mon abonnement</button>
                        <span class="text-sm text-muted" style="align-self:center">Carte bancaire, changement de formule, factures, résiliation — sur l'espace sécurisé de Stripe.</span>
                    </form>
                <?php endif; ?>
            <?php elseif (!$sub || $sub['statut'] === 'aucun'): ?>
                <p class="text-muted" style="margin:0">Vous n'avez pas encore d'abonnement actif. Choisissez votre formule ci-dessous<?= !$stripeOk ? ' ou activez un code d\'essai' : '' ?>.</p>
            <?php elseif ($isActive && $sub['statut'] === 'essai'): ?>
                <span class="badge badge-sage">Période d'essai</span>
                <p class="mt-2">Formule <strong><?= e($noms[$formuleActuelle] ?? '') ?></strong>. Votre essai est actif jusqu'au <strong><?= formatDate($sub['date_fin']) ?></strong>.</p>
            <?php elseif ($isActive && $sub['statut'] === 'actif'): ?>
                <span class="badge badge-success">Abonnement actif</span>
                <p class="mt-2">Formule <strong><?= e($noms[$formuleActuelle] ?? '') ?></strong><?= $sub['date_fin'] ? ' — valable jusqu\'au ' . formatDate($sub['date_fin']) : '' ?>.</p>
            <?php else: ?>
                <span class="badge badge-danger">Expiré</span>
                <p class="mt-2">Votre accès a expiré<?= $sub['date_fin'] ? ' le <strong>' . formatDate($sub['date_fin']) . '</strong>' : '' ?>. Choisissez une formule pour continuer : vos dossiers sont conservés.</p>
            <?php endif; ?>
        </div>
    </div>

    <?php if (!isAdmin() && iaAccesBrouillon($uid)):
        $iaQ = iaQuotaSeances($uid); $iaU = iaSeancesMois($db, $uid); $iaC = iaCreditsRestants($db, $uid);
        $iaOffres = iaCreditsOffres(); $iaHisto = iaCreditsHistorique($db, $uid); ?>
    <div class="card" id="ia-credits" style="margin-bottom:1.5rem;">
        <div class="card-header"><h3>Séances avec l'assistant IA</h3></div>
        <div class="card-body">
            <p style="margin-top:0">Ce mois-ci : <strong><?= (int)$iaU ?><?= $iaQ ? ' sur ' . (int)$iaQ : '' ?></strong> séance<?= $iaU > 1 ? 's' : '' ?> comprise<?= $iaU > 1 ? 's' : '' ?> dans votre formule<?= $iaQ ? ' (le compteur repart le 1er du mois)' : '' ?>.
                <?php if ($iaC > 0): ?><br>Séances achetées encore disponibles : <strong><?= (int)$iaC ?></strong> (elles servent une fois le quota du mois atteint et n'expirent pas).<?php endif; ?></p>
            <?php if ($iaQ && iaCreditsDispo()): ?>
                <p class="text-sm text-muted">Quand vous arrivez au bout, ajoutez des séances. Une séance commencée avec l'IA ne compte qu'une fois, quel que soit le nombre de brouillons ou de transcriptions.</p>
                <div class="d-flex gap-1" style="flex-wrap:wrap">
                    <?php foreach ($iaOffres as $ok => [$nb, $prix]): ?>
                    <form method="POST" action="<?= url('abonnement') ?>" style="margin:0">
                        <input type="hidden" name="action" value="ia-credits-acheter">
                        <input type="hidden" name="offre" value="<?= e($ok) ?>">
                        <button type="submit" class="btn <?= $ok === 'pack' ? 'btn-primary' : 'btn-outline' ?>"><?= $nb > 1 ? 'Ajouter ' . (int)$nb . ' séances' : 'Ajouter 1 séance' ?> · <?= e(iaFormatEuros($prix)) ?></button>
                    </form>
                    <?php endforeach; ?>
                </div>
                <p class="text-sm text-muted" style="margin-bottom:0">Paiement unique et sécurisé par Stripe, sans engagement. Le reçu vous est envoyé par e-mail.</p>
            <?php elseif ($iaQ): ?>
                <p class="text-sm text-muted" style="margin-bottom:0">L'achat de séances supplémentaires n'est pas encore ouvert.</p>
            <?php endif; ?>
            <?php if ($iaHisto): ?>
                <details style="margin-top:.8rem"><summary class="text-sm">Mes achats de séances</summary>
                    <ul class="text-sm" style="margin:.4rem 0 0">
                        <?php foreach ($iaHisto as $h): ?><li><?= formatDate($h['paye_at']) ?> : <?= (int)$h['seances'] ?> séance<?= $h['seances'] > 1 ? 's' : '' ?>, <?= e(iaFormatEuros($h['montant_cts'] / 100)) ?></li><?php endforeach; ?>
                    </ul></details>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($stripeOk && !$aboEnCours && $proposees): ?>
    <div class="card" style="margin-bottom:1.5rem;">
        <div class="card-header"><h3><?= $isActive ? 'Passer à l\'abonnement' : 'Choisir ma formule' ?></h3></div>
        <div class="card-body">
            <?php if ($essaiDispo): ?>
                <p class="text-sm" style="margin-top:0"><strong><?= (int)$cfgAbo['essai_jours'] ?> jours d'essai gratuit</strong> à la première souscription<?= $cfgAbo['carte_a_l_essai'] ? ' : la carte est enregistrée, rien n\'est prélevé avant la fin de l\'essai.' : ', sans carte.' ?></p>
            <?php endif; ?>
            <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(210px,1fr));gap:1rem;">
                <?php foreach ($proposees as $fk => $pers): ?>
                    <div class="card" style="margin:0;border:1px solid var(--border-color, #e5e0d8);<?= $fk === $cfgAbo['formule_conseillee'] ? 'box-shadow:0 0 0 2px var(--primary,#4a6741);' : '' ?>">
                        <div class="card-body">
                            <h4 style="margin-top:0;"><?= e($noms[$fk] ?? $fk) ?><?= $fk === $cfgAbo['formule_conseillee'] ? ' <span class="badge badge-sage">La plus choisie</span>' : '' ?></h4>
                            <?php foreach ($pers as $per): ?>
                                <form method="POST" action="<?= url('abonnement') ?>" style="margin:.5rem 0">
                                    <input type="hidden" name="action" value="abonnement-souscrire">
                                    <input type="hidden" name="formule" value="<?= e($fk) ?>">
                                    <input type="hidden" name="periodicite" value="<?= e($per) ?>">
                                    <button type="submit" class="btn <?= $per === 'mensuel' ? 'btn-primary' : 'btn-outline' ?> btn-block">
                                        <?= e($euros(aboMontant($fk, $per))) ?> <?= $per === 'annuel' ? '/ an' : '/ mois' ?>
                                    </button>
                                </form>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
            <p class="text-sm text-muted mt-2">Prix TTC. Paiement sécurisé par Stripe. <a href="https://naturovisio.fr/praticiens#formules" target="_blank" rel="noopener">Comparer les formules</a></p>
        </div>
    </div>
    <?php elseif (!$stripeOk && !$isActive): ?>
    <div class="card" style="margin-bottom:1.5rem;">
        <div class="card-body">
            <p class="text-sm text-muted" style="margin:0">Le paiement en ligne n'est pas encore ouvert : activez un code d'essai ci-dessous ou contactez l'équipe NaturoVisio.</p>
        </div>
    </div>
    <?php endif; ?>

    <?php if (!$isActive): ?>
    <div class="card" style="margin-bottom:1.5rem;">
        <div class="card-header"><h3>Activer un code d'essai</h3></div>
        <div class="card-body">
            <form method="POST" action="<?= url('abonnement') ?>" class="form-inline" style="display:flex;gap:0.75rem;align-items:flex-end;flex-wrap:wrap;">
                <input type="hidden" name="action" value="abonnement-activer-code">
                <div class="form-group" style="margin-bottom:0;">
                    <label>Code reçu de l'équipe NaturoVisio</label>
                    <input type="text" name="code" class="form-control" placeholder="EX: A1B2C3D4" style="text-transform:uppercase;" required>
                </div>
                <button type="submit" class="btn btn-primary">Activer</button>
            </form>
        </div>
    </div>
    <?php endif; ?>

</div>
