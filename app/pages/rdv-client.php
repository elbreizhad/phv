<?php
/**
 * Page du client pour un rendez-vous pris en ligne (lien secret, sans compte) :
 * détails, visio le jour venu, règlement, ajout au calendrier, annulation.
 * Elle termine aussi la réservation que le site vient d'enregistrer.
 */
require_once __DIR__ . '/../data/reservation-suite.php';
require_once __DIR__ . '/../data/automatismes.php';
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store');

$db = getDB();
$jeton = (string)getGet('t', '');
$info = '';
try {
    $rdv = resaParJeton($db, $jeton);
    if ($rdv && $rdv['resa_etat'] === 'nouvelle') {
        try {
            resaFinaliser($db, $rdv);
        } catch (Throwable $e) {
            error_log('Réservation à terminer : ' . $e->getMessage());
        }
        $rdv = resaParJeton($db, $jeton);
    }
} catch (PDOException $e) {
    $rdv = null;
}

if ($rdv && $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['faire'] ?? '') === 'annuler') {
    if (resaAnnulable($db, $rdv)) {
        resaAnnuler($db, $rdv, 'client');
    }
    header('Location: ' . url('rdv-client', ['t' => $jeton]), true, 303);
    exit;
}

$etat = '';
if ($rdv) {
    $etat = $rdv['statut'] === 'annule' ? ($rdv['resa_etat'] === 'refusee' ? 'refusee' : 'annulee')
        : (in_array($rdv['statut'], ['termine', 'no_show'], true) || (resaPasse($rdv) && $rdv['date_rdv'] < resaMaintenant()->format('Y-m-d')) ? 'passe' : ($rdv['statut'] === 'planifie' ? 'attente' : 'confirme'));
    $nom = resaPraticienNom($rdv);
}

// Fichier d'agenda (.ics) : heures en UTC, comprises partout
if ($rdv && $etat === 'confirme' && getGet('ics') === '1') {
    $utc = static fn(string $h): string => (new DateTimeImmutable($rdv['date_rdv'] . ' ' . $h, new DateTimeZone(RESA_FUSEAU)))->setTimezone(new DateTimeZone('UTC'))->format('Ymd\THis\Z');
    $txt = static fn(string $s): string => str_replace(['\\', ';', ',', "\r", "\n"], ['\\\\', '\\;', '\\,', '', '\\n'], $s);
    header('Content-Type: text/calendar; charset=utf-8');
    header('Content-Disposition: attachment; filename="rendez-vous.ics"');
    echo implode("\r\n", ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//NaturoVisio//FR', 'BEGIN:VEVENT', 'UID:rdv-' . (int)$rdv['id'] . '@naturovisio.fr', 'DTSTAMP:' . gmdate('Ymd\THis\Z'),
        'DTSTART:' . $utc($rdv['heure_debut']), 'DTEND:' . $utc($rdv['heure_fin']), 'SUMMARY:' . $txt('Rendez-vous avec ' . $nom), 'LOCATION:' . $txt((string)$rdv['lieu']),
        'DESCRIPTION:' . $txt('Voir ou annuler : ' . resaUrlClient($jeton)), 'END:VEVENT', 'END:VCALENDAR', '']);
    exit;
}

$visio = null;
$pay = null;
if ($etat === 'confirme') {
    if ((int)$rdv['visio_enabled'] === 1 && $rdv['date_rdv'] === resaMaintenant()->format('Y-m-d') && autoComptePro($rdv)) {
        try {
            if (!($visio = rdvLienVisio($db, $rdv, (int)$rdv['user_id'])) && $rdv['client_id'] && !resaTermine($rdv) && !rdvVisioFaite($db, $rdv)) {
                rdvPreparerVisio($db, $rdv, (int)$rdv['user_id']);
                $visio = rdvLienVisio($db, resaParJeton($db, $jeton), (int)$rdv['user_id']);
            }
        } catch (Throwable $e) {
            error_log('Visio du rendez-vous en ligne : ' . get_class($e));
        }
    }
    $pay = resaLienReglement($db, $rdv);
}
$titres = ['attente' => 'Votre demande est envoyée', 'confirme' => 'Votre rendez-vous est confirmé', 'annulee' => 'Ce rendez-vous est annulé', 'refusee' => 'Ce créneau n\'a pas pu être accepté', 'passe' => 'Ce rendez-vous est passé'];
$annulation = $rdv ? resaReglages($db, (int)$rdv['user_id'])['annulation_heures'] : 0;
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<title>Mon rendez-vous</title>
<style>
:root{color-scheme:light dark;--bg:#f4f7f2;--carte:#fff;--txt:#1e2b1b;--doux:#5b6553;--ligne:#e4ebe0;--vert:#4a6741;--vert-txt:#fff;--alerte:#a13d2b;--fond-doux:#f8faf7}
@media (prefers-color-scheme:dark){:root{--bg:#141a16;--carte:#202a24;--txt:#e9ede6;--doux:#aab6ac;--ligne:#334038;--vert:#8fc3a0;--vert-txt:#10170f;--alerte:#f0a08a;--fond-doux:#1b231e}}
*{box-sizing:border-box}
body{margin:0;background:var(--bg);color:var(--txt);font:16px/1.5 -apple-system,BlinkMacSystemFont,"Segoe UI",Inter,sans-serif;padding:24px 16px 40px}
main{max-width:520px;margin:0 auto}
h1{font-family:"Playfair Display",Georgia,serif;font-size:26px;line-height:1.2;margin:0 0 4px}
.sous{color:var(--doux);margin:0 0 16px}
.carte{background:var(--carte);border:1px solid var(--ligne);border-radius:16px;padding:18px;margin:12px 0}
.quand{font:700 21px/1.3 "Playfair Display",Georgia,serif;margin:0 0 10px}
.quand::first-letter{text-transform:uppercase}
dl{display:grid;grid-template-columns:auto 1fr;gap:6px 14px;margin:0}
dt{color:var(--doux)}dd{margin:0;font-weight:600;overflow-wrap:anywhere}
p{margin:0 0 8px}
.btn{display:flex;align-items:center;justify-content:center;width:100%;min-height:48px;padding:10px 16px;border-radius:12px;border:1px solid transparent;background:var(--vert);color:var(--vert-txt);font:inherit;font-weight:600;text-decoration:none;cursor:pointer;margin-top:10px}
.btn.sec{background:var(--fond-doux);color:var(--txt);border-color:var(--ligne)}
.btn.non{background:none;color:var(--alerte);border-color:var(--ligne)}
.petit{font-size:14px;color:var(--doux);margin:10px 0 0}
summary{cursor:pointer;min-height:44px;display:flex;align-items:center;color:var(--doux)}
</style>
</head>
<body>
<main>
<?php if (!$rdv): ?>
    <h1>Lien inconnu</h1>
    <p class="sous">Ce lien de rendez-vous n'existe pas ou n'est plus valable. Contactez votre naturopathe.</p>
<?php else: ?>
    <h1><?= e($titres[$etat]) ?></h1>
    <p class="sous"><?= $etat === 'attente' ? e($nom) . ' doit encore le confirmer : vous recevrez un e-mail. Le créneau vous est réservé en attendant.' : 'avec ' . e($nom) . ', naturopathe' ?></p>

    <div class="carte">
        <p class="quand"><?= e(resaQuand($rdv)) ?></p>
        <?php if ($rdv['resa_lieu'] !== 'cabinet'): ?><p class="petit" style="margin:-6px 0 10px">Heure de Paris</p><?php endif; ?>
        <dl>
            <dt>Séance</dt><dd><?= e($rdv['prestation_nom']) ?></dd>
            <dt>Durée</dt><dd><?= e(resaDuree((int)$rdv['duree_minutes'])) ?></dd>
            <?php if ($rdv['tarif'] !== null): ?><dt>Tarif</dt><dd><?= e(resaPrix($rdv['tarif'])) ?></dd><?php endif; ?>
            <dt>Où</dt><dd><?= e($rdv['resa_lieu'] === 'cabinet' && $etat === 'confirme' ? $rdv['lieu'] : (RESA_LIEUX[$rdv['resa_lieu']] ?? $rdv['lieu'])) ?></dd>
        </dl>
        <?php if ($etat === 'confirme' && (int)$rdv['visio_enabled'] === 1): ?>
            <?php if ($visio): ?><a class="btn" href="<?= e($visio) ?>">Rejoindre la visio</a>
            <?php else: ?><p class="petit">Le jour venu, le bouton pour rejoindre la visio s'affichera ici. Gardez ce lien, il est aussi dans votre e-mail.</p><?php endif; ?>
        <?php elseif ($etat === 'confirme' && $rdv['resa_lieu'] === 'telephone'): ?><p class="petit"><?= e($nom) ?> vous appelle à l'heure du rendez-vous.</p><?php endif; ?>
        <?php if ($etat === 'confirme' && !$visio): ?><a class="btn sec" href="<?= e(url('rdv-client', ['t' => $jeton, 'ics' => 1])) ?>">Ajouter à mon calendrier</a><?php endif; ?>
    </div>

    <?php if ($pay): ?>
    <div class="carte"><?php if ($pay['statut'] === 'paye'): ?><p><strong>Séance réglée.</strong> Merci !</p><?php else: ?>
        <p><strong>Règlement : <?= e(payEuros((int)$pay['montant_cents'])) ?></strong></p>
        <a class="btn<?= $visio ? ' sec' : '' ?>" href="<?= e(url('payer', ['t' => $pay['token']])) ?>">Voir comment régler</a><?php endif; ?></div>
    <?php endif; ?>

    <?php if (resaAnnulable($db, $rdv)): ?>
    <div class="carte"><details><summary>Annuler ce rendez-vous</summary>
        <p>Le créneau sera proposé à quelqu'un d'autre.</p>
        <form method="POST" action="<?= e(url('rdv-client', ['t' => $jeton])) ?>"><input type="hidden" name="faire" value="annuler"><button type="submit" class="btn non">Confirmer l'annulation</button></form>
    </details></div>
    <?php elseif ($etat === 'confirme' && !resaPasse($rdv)): ?>
    <p class="petit">L'annulation en ligne n'est plus possible à moins de <?= $annulation ?> heures du rendez-vous. Un empêchement ? Contactez <?= e($nom) ?><?php
        $contacts = array_filter([$rdv['telephone_public'], $rdv['email_public']]); echo $contacts ? ' : ' . e(implode(' ou ', $contacts)) : ' en répondant à l\'e-mail de confirmation'; ?>.</p>
    <?php endif; ?>
    <?php if (in_array($etat, ['annulee', 'refusee', 'passe'], true) && $rdv['slug'] && $rdv['publie'] && ($rdv['role'] === 'admin' || hasActiveSubscription((int)$rdv['user_id']))): ?>
        <a class="btn" href="<?= e(resaUrlPage($rdv['slug'])) ?>">Choisir un autre créneau</a>
    <?php endif; ?>
<?php endif; ?>
<p style="text-align:center;font-size:.85rem;margin:1.2rem 0"><?= lienDonneesClient('color:inherit') ?></p>
</main>
</body>
</html>
