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
        $aboVerifie = aboVerifierSession($db, $uid, (string)getGet('session'));
        if ($aboVerifie) {
            require_once __DIR__ . '/../data/demarrage.php';
            demarrageOuRien($db, $uid); // accès ouvert : configuration du cabinet dans la foulée
        }
        $retour = $aboVerifie
            ? 'Merci ! Votre abonnement est enregistré.'
            : 'Paiement reçu par Stripe : la confirmation arrive dans quelques instants (actualisez la page).';
        $retourType = 'success';
    } catch (RuntimeException $e) {
        $retour = 'Confirmation en attente : ' . messageErreur($e);
        $retourType = 'warning';
    }
} elseif (getGet('credits') === 'ok' && getGet('session') !== '') {
    // Retour d'un achat de crédits IA : ajout immédiat, sans attendre le webhook
    try {
        $retour = iaCreditsVerifierSession($db, $uid, (string)getGet('session'))
            ? 'Merci ! Vos crédits IA sont ajoutés.'
            : 'Paiement reçu par Stripe : vos crédits arrivent dans quelques instants (actualisez la page).';
    } catch (RuntimeException | PDOException $e) {
        $retour = 'Confirmation en attente : vos crédits arrivent dans quelques instants (actualisez la page).';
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
        <?= reglagesRetour() ?>
        <h1>Abonnement</h1>
        <p class="subtitle">Votre formule NaturoVisio et vos prélèvements</p>
    </div>
</div>

<div class="page-body animate-in">

    <?php if ($retour): ?>
        <div class="alert alert-<?= e($retourType) ?> mb-2"><?= e($retour) ?></div>
    <?php endif; ?>

    <?php $essaiLien = isAdmin() || essaiCompteRefus($uid) !== null ? null : essaiEnAttente(); // arrivée par un lien d'essai
    if ($essaiLien): $essaiNom = $noms[essaiFormule($essaiLien)] ?? ''; ?>
    <div class="card" style="margin-bottom:1.5rem;">
        <div class="card-header"><h3>Votre essai offert</h3></div>
        <div class="card-body">
            <p style="margin-top:0"><strong><?= (int)$essaiLien['duree_jours'] ?> jour<?= $essaiLien['duree_jours'] > 1 ? 's' : '' ?></strong> à partir d'aujourd'hui<?= $essaiNom !== '' ? ', formule ' . e($essaiNom) : '' ?>, sans carte bancaire.</p>
            <form method="POST" action="<?= url('abonnement') ?>">
                <input type="hidden" name="action" value="abonnement-activer-code">
                <input type="hidden" name="code" value="<?= e($essaiLien['code']) ?>">
                <button type="submit" class="btn btn-primary">Activer mon essai</button>
            </form>
        </div>
    </div>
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

    <?php if (!isAdmin() && !iaAccesBrouillon($uid) && ($iaGardes = (int)iaSolde($db, $uid)['achetes']) > 0): ?>
    <div class="alert alert-info" style="margin-bottom:1.5rem"><span>Vous avez <strong><?= $iaGardes ?> crédit<?= $iaGardes > 1 ? 's' : '' ?> IA</strong> acheté<?= $iaGardes > 1 ? 's' : '' ?>. Ils n'expirent pas : ils servent avec une formule qui comprend l'IA (Pro ou Premium).</span></div>
    <?php endif; ?>
    <?php if (!isAdmin() && iaAccesBrouillon($uid)):
        $iaS = iaSolde($db, $uid); $iaT = iaCreditsTarifs(); $iaHisto = iaCreditsHistorique($db, $uid); $iaMvts = iaMouvements($db, $uid, 12);
        $iaPct = $iaS['mois'] ? min(100, (int)round(100 * $iaS['utilises'] / $iaS['mois'])) : 0; ?>
    <div class="card" id="ia-credits" style="margin-bottom:1.5rem;">
        <div class="card-header"><h3>Crédits IA</h3></div>
        <div class="card-body">
            <?php if ($iaS['mois']): ?>
            <p style="margin-top:0"><strong><?= (int)$iaS['reste_mois'] ?> crédit<?= $iaS['reste_mois'] > 1 ? 's' : '' ?></strong> restant<?= $iaS['reste_mois'] > 1 ? 's' : '' ?> sur les <?= (int)$iaS['mois'] ?> de votre formule ce mois-ci (ils repartent le 1er du mois).</p>
            <div style="height:10px;background:#eef1ec;border-radius:999px;margin:.2rem 0 .6rem;overflow:hidden;max-width:420px" role="progressbar" aria-label="Crédits du mois utilisés" aria-valuemin="0" aria-valuemax="<?= (int)$iaS['mois'] ?>" aria-valuenow="<?= (int)$iaS['utilises'] ?>"><div style="height:100%;width:<?= $iaPct ?>%;background:<?= $iaS['reste_mois'] <= 0 ? '#c0392b' : ($iaPct >= 80 ? '#c4704b' : 'var(--sage-500, #6b8f5e)') ?>"></div></div>
            <?php else: ?>
            <p style="margin-top:0">Votre formule ne limite pas les crédits IA ce mois-ci.</p>
            <?php endif; ?>
            <p>Crédits achetés disponibles : <strong><?= (int)$iaS['achetes'] ?></strong><?= $iaS['achetes'] ? ' (ils servent une fois les crédits du mois utilisés et n\'expirent pas)' : '' ?>.</p>

            <details style="margin:.2rem 0 1rem"><summary class="text-sm">Combien coûte chaque action ?</summary>
                <table class="table text-sm" style="margin:.5rem 0 0;max-width:620px">
                    <?php foreach (iaBareme() as $ba => [$lib, $cr]): ?>
                    <tr><td><?= e($lib) ?></td><td style="white-space:nowrap;text-align:right"><?= $ba === 'import' ? '' : '<strong>' . (int)$cr . '</strong> crédit' . ($cr > 1 ? 's' : '') ?></td></tr>
                    <?php endforeach; ?>
                </table>
                <p class="text-sm text-muted" style="margin:.4rem 0 0">Le prix est affiché sur chaque bouton avant de lancer l'action. Une séance avec l'IA ne compte qu'une fois, quel que soit le nombre de transcriptions, questions ou brouillons.</p>
            </details>

            <?php if (!empty($lectureSeule)): ?>
                <p class="text-sm text-muted" style="margin-bottom:0">Les crédits servent avec un abonnement en cours : choisissez d'abord une formule.<?= $iaS['achetes'] ? ' Vos crédits achetés restent disponibles.' : '' ?></p>
            <?php elseif (iaCreditsDispo()): ?>
            <h4 style="margin:0 0 .5rem">Ajouter des crédits</h4>
            <div class="d-flex gap-1" style="flex-wrap:wrap;align-items:flex-end">
                <?php if ($iaT['prix'] > 0): ?>
                <form method="POST" action="<?= url('abonnement') ?>" style="margin:0;display:flex;gap:.5rem;align-items:flex-end;flex-wrap:wrap" id="iaUnite">
                    <input type="hidden" name="action" value="ia-credits-acheter">
                    <input type="hidden" name="offre" value="unite">
                    <div><label class="form-label text-sm" for="iaQte" style="margin-bottom:.2rem">À l'unité (<?= e(iaFormatEuros($iaT['prix'])) ?> le crédit)</label>
                        <input type="number" id="iaQte" name="quantite" class="form-control" min="<?= (int)$iaT['min'] ?>" max="<?= (int)$iaT['max'] ?>" step="1" value="<?= max((int)$iaT['min'], 20) ?>" style="width:8rem" data-prix="<?= e((string)$iaT['prix']) ?>"></div>
                    <button type="submit" class="btn btn-outline" id="iaQteBtn">Ajouter · <?= e(iaFormatEuros(max((int)$iaT['min'], 20) * $iaT['prix'])) ?></button>
                </form>
                <?php endif; ?>
                <?php if ($iaT['pack']): [$pn, $pp] = $iaT['pack']; ?>
                <form method="POST" action="<?= url('abonnement') ?>" style="margin:0">
                    <input type="hidden" name="action" value="ia-credits-acheter">
                    <input type="hidden" name="offre" value="pack">
                    <button type="submit" class="btn btn-primary">Pack de <?= (int)$pn ?> crédits · <?= e(iaFormatEuros($pp)) ?></button>
                </form>
                <?php endif; ?>
            </div>
            <p class="text-sm text-muted" style="margin-bottom:0">Minimum <?= (int)$iaT['min'] ?> crédits à l'unité. Paiement unique et sécurisé par Stripe, sans engagement. Le reçu vous est envoyé par e-mail.</p>
            <script>(function(){const q=document.getElementById('iaQte'),b=document.getElementById('iaQteBtn');if(!q||!b)return;const p=parseFloat(q.dataset.prix);
                const maj=()=>{const n=Math.max(0,parseInt(q.value||'0',10));const t=n*p;b.textContent='Ajouter · '+t.toLocaleString('fr-FR',{minimumFractionDigits:Number.isInteger(t)?0:2,maximumFractionDigits:2})+' €'};q.addEventListener('input',maj);})();</script>
            <?php else: ?>
                <p class="text-sm text-muted" style="margin-bottom:0">L'achat de crédits n'est pas encore ouvert.</p>
            <?php endif; ?>
            <?php if ($iaMvts): ?>
                <details style="margin-top:.8rem"><summary class="text-sm">Mes dernières utilisations</summary>
                    <ul class="text-sm" style="margin:.4rem 0 0">
                        <?php foreach ($iaMvts as $m): ?><li><?= formatDate($m['quand']) ?> : <?= e(iaLibelleAction($m['action'])) ?>, <?= (int)$m['credits'] ?> crédit<?= $m['credits'] > 1 ? 's' : '' ?></li><?php endforeach; ?>
                    </ul></details>
            <?php endif; ?>
            <?php if ($iaHisto): ?>
                <details style="margin-top:.5rem"><summary class="text-sm">Mes achats de crédits</summary>
                    <ul class="text-sm" style="margin:.4rem 0 0">
                        <?php foreach ($iaHisto as $h): ?><li><?= formatDate($h['paye_at']) ?> : <?= (int)$h['credits'] ?> crédits, <?= e(iaFormatEuros($h['montant_cts'] / 100)) ?></li><?php endforeach; ?>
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
            <p class="text-sm text-muted mt-2">TVA non applicable (art. 293 B du CGI). Paiement sécurisé par Stripe. <a href="<?= SITE_PUBLIC_URL ?>/praticiens#formules" target="_blank" rel="noopener">Comparer les formules</a> · <a href="<?= e($cfgAbo['url_conditions'] ?: SITE_PUBLIC_URL . '/conditions') ?>" target="_blank" rel="noopener">Conditions</a> · <a href="<?= SITE_PUBLIC_URL ?>/contrat-donnees" target="_blank" rel="noopener">Contrat sur les données</a></p>
        </div>
    </div>
    <?php elseif (!$stripeOk && !$isActive): ?>
    <div class="card" style="margin-bottom:1.5rem;">
        <div class="card-body">
            <p class="text-sm text-muted" style="margin:0">Le paiement en ligne n'est pas encore ouvert : activez un code d'essai ci-dessous ou contactez l'équipe NaturoVisio.</p>
        </div>
    </div>
    <?php endif; ?>

    <?php if (!$isActive && !$essaiLien): ?>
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

    <?php if (!isAdmin()): ?>
    <div class="card" style="margin-bottom:1.5rem;">
        <div class="card-header"><h3>Vos données</h3></div>
        <div class="card-body">
            <p style="margin-top:0"><?= $isActive
                ? 'Elles restent à vous : exportez-les quand vous voulez. Si votre abonnement s\'arrête, vos dossiers et vos factures restent consultables et exportables.'
                : 'Vos dossiers et vos factures sont conservés. Vous pouvez les consulter et les exporter ; pour les modifier, choisissez une formule.' ?></p>
            <div class="d-flex gap-1" style="flex-wrap:wrap">
                <?php if (!$isActive): ?>
                <a href="<?= url('clients') ?>" class="btn btn-outline">Mes clients</a>
                <a href="<?= url('factures') ?>" class="btn btn-outline">Mes factures</a>
                <?php endif; ?>
                <a href="<?= url('export-complet') ?>" class="btn btn-outline">Tout exporter (fichier ZIP)</a>
                <a href="<?= url('securite') ?>#supprimer-compte" class="btn btn-secondary">Supprimer mon compte</a>
            </div>
        </div>
    </div>
    <?php endif; ?>

</div>
