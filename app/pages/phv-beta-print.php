<?php
/**
 * PHV bêta : document client imprimable (Imprimer > Enregistrer en PDF).
 * Mise en forme « document cabinet » avec photos et liens produits cliquables.
 */
require_once __DIR__ . '/../data/phv-beta.php';

$db = getDB();
if (isset($programmePartage)) {
    // Programme ouvert par la cliente depuis son lien (pages/programme.php)
    $userId = (int)$programmePartage['user_id'];
    $consultId = (int)$programmePartage['consultation_id'];
} else {
    $userId = currentUserId();
    $consultId = (int)getGet('id');
}
$consultation = phvBetaConsultation($db, $consultId, $userId);
if (!$consultation) {
    redirect('consultations');
}
$contenu = phvBetaContenu($db, $consultId);
$sec = $contenu['sections'];

$produits = [];
if ($contenu['produits']) {
    $ids = array_map(fn($p) => (int)$p['id'], $contenu['produits']);
    $in = implode(',', array_fill(0, count($ids), '?'));
    $st = $db->prepare("SELECT * FROM produits WHERE user_id = ? AND id IN ($in)");
    $st->execute(array_merge([$userId], $ids));
    $parId = [];
    foreach ($st->fetchAll() as $r) {
        $parId[(int)$r['id']] = $r;
    }
    foreach ($contenu['produits'] as $p) {
        if (isset($parId[(int)$p['id']])) {
            $produits[$parId[(int)$p['id']]['categorie']][] = $p + ['row' => $parId[(int)$p['id']]];
        }
    }
}

$age = phvBetaAge($consultation['client_dob'] ?? null);
$entete = array_filter([
    $consultation['client_prenom'],
    $age ? $age . ' ans' : null,
    $consultation['client_profession'] ?: null,
]);

/** Une ligne = une puce ; une ligne finissant par « : » = petit titre. */
function pbListe(string $texte): string
{
    $lignes = array_filter(array_map('trim', preg_split('/\R/u', $texte)), 'strlen');
    if (!$lignes) {
        return '';
    }
    $html = '';
    $ouvert = false;
    foreach ($lignes as $l) {
        $l = ltrim($l, "-•* \t");
        if (mb_substr($l, -1) === ':') {
            if ($ouvert) { $html .= '</ul>'; $ouvert = false; }
            $html .= '<p class="st">' . e($l) . '</p>';
            continue;
        }
        if (!$ouvert) { $html .= '<ul>'; $ouvert = true; }
        $html .= '<li>' . e($l) . '</li>';
    }
    return $html . ($ouvert ? '</ul>' : '');
}
function pbVide(array $sec, array $cles): bool
{
    foreach ($cles as $k) {
        if (trim($sec[$k] ?? '') !== '') {
            return false;
        }
    }
    return true;
}
$titresProduits = ['aroma' => 'Aromathérapie', 'complement' => 'Compléments alimentaires', 'phyto' => 'Phytologie', 'autre' => 'Autres produits conseillés'];
?><!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>PHV — <?= e($consultation['client_prenom']) ?></title>
<style>
@page{size:A4;margin:16mm 15mm}
*{box-sizing:border-box}
body{font-family:Georgia,'Times New Roman',serif;color:#1d2a21;margin:0;background:#eef1ec;font-size:11.5pt;line-height:1.5}
.page{max-width:210mm;margin:20px auto;background:#fff;padding:18mm 16mm;box-shadow:0 10px 30px #0002}
.barre{max-width:210mm;margin:16px auto 0;display:flex;gap:10px;justify-content:flex-end;font-family:system-ui,sans-serif}
.barre a,.barre button{font:600 14px system-ui,sans-serif;padding:9px 16px;border-radius:8px;border:1px solid #2d5a3d;background:#2d5a3d;color:#fff;cursor:pointer;text-decoration:none}
.barre a{background:#fff;color:#2d5a3d}
.bandeau{background:#2d5a3d;color:#fff;text-align:center;padding:16px;border-radius:4px}
.bandeau strong{display:block;font-size:20pt;letter-spacing:.02em}
.bandeau em{opacity:.9}
.citation{text-align:center;font-style:italic;margin:14px 0 2px;font-weight:bold}
.auteur{text-align:center;font-weight:bold;margin:0 0 14px}
.cliente{font-weight:bold;text-decoration:underline;margin:0}
.date{margin:2px 0 6px}
h2{font-size:13pt;text-decoration:underline;text-underline-offset:3px;margin:18px 0 6px;color:#2d5a3d;break-after:avoid}
.st,h3{font-weight:bold;text-decoration:underline;margin:10px 0 4px;font-size:11.5pt;break-after:avoid}
ul{margin:0 0 6px;padding-left:20px}li{margin:2px 0}
table{width:100%;border-collapse:collapse;margin:6px 0 10px;font-size:10.5pt;break-inside:auto}
tr{break-inside:avoid}
th{background:#e6efe8;text-align:left;font-family:system-ui,sans-serif;font-size:9.5pt;letter-spacing:.02em}
th,td{border:1px solid #cfd8d1;padding:6px 8px;vertical-align:top}
td.photo{width:88px;text-align:center}td.photo img{width:76px;height:76px;object-fit:contain}
a{color:#2d5a3d}
.avert{margin-top:18px;font-size:9.5pt;color:#555;border-top:1px solid #ddd;padding-top:8px}
@media print{body{background:#fff}.page{box-shadow:none;margin:0;padding:0;max-width:none}.barre{display:none}}
</style>
</head>
<body>
<div class="barre">
    <?php if (!isset($programmePartage)): ?><a href="<?= url('phv-beta', ['id' => $consultId]) ?>">Modifier</a><?php endif; ?>
    <button type="button" onclick="window.print()">Imprimer / enregistrer en PDF</button>
</div>
<?php if (!empty($contenu['ia']['a_verifier'])): ?>
<div style="max-width:210mm;margin:0 auto 1rem;background:#fdecea;border:2px solid #c62828;color:#7f1d1d;padding:.75rem 1rem;border-radius:8px;font-family:sans-serif">
    <strong>BROUILLON RÉDIGÉ PAR L'IA — NON VALIDÉ.</strong> Relisez-le et cochez « J'ai relu et validé » dans le PHV bêta avant de le remettre à la cliente.
</div>
<?php endif; ?>
<div class="page">
    <div class="bandeau"><strong>Programme d'hygiène de vie</strong><em>Conseils personnalisés en naturopathie</em></div>
    <p class="citation">« Que ton alimentation soit ta première médecine. »</p>
    <p class="auteur">— Hippocrate</p>
    <p class="cliente">Consultant(e) : <?= e(implode(' — ', $entete)) ?></p>
    <p class="date">Consultation du <?= e(date('d/m/Y', strtotime($consultation['date_consultation']))) ?></p>

    <?php if (!pbVide($sec, ['objectifs'])): ?>
        <h2>Objectifs :</h2><?= pbListe($sec['objectifs']) ?>
    <?php endif; ?>

    <?php if (!pbVide($sec, ['rappels', 'limiter', 'privilegier'])): ?>
        <h2>Conseil alimentaire :</h2>
        <?php if (!pbVide($sec, ['rappels'])): ?><h3>Petit rappel :</h3><?= pbListe($sec['rappels']) ?><?php endif; ?>
        <?php if (!pbVide($sec, ['limiter'])): ?><h3>Aliments à limiter / éviter :</h3><?= pbListe($sec['limiter']) ?><?php endif; ?>
        <?php if (!pbVide($sec, ['privilegier'])): ?><h3>Aliments à privilégier :</h3><?= pbListe($sec['privilegier']) ?><?php endif; ?>
    <?php endif; ?>

    <?php if (!pbVide($sec, ['menu_petitdej', 'menu_dejeuner', 'menu_collation', 'menu_diner'])): ?>
        <h2>Menu type :</h2>
        <?php foreach (['menu_petitdej' => 'Petit-déjeuner', 'menu_dejeuner' => 'Déjeuner', 'menu_collation' => 'Collation', 'menu_diner' => 'Dîner'] as $k => $t): ?>
            <?php if (!pbVide($sec, [$k])): ?><h3><?= e($t) ?> :</h3><?= pbListe($sec[$k]) ?><?php endif; ?>
        <?php endforeach; ?>
    <?php endif; ?>

    <?php if (!pbVide($sec, ['activite'])): ?>
        <h2>Activité physique :</h2><?= pbListe($sec['activite']) ?>
    <?php endif; ?>

    <?php if (!pbVide($sec, ['stress', 'routine_soir'])): ?>
        <h2>Gestion du stress &amp; des émotions :</h2>
        <?= pbListe($sec['stress']) ?>
        <?php if (!pbVide($sec, ['routine_soir'])): ?><h3>Routine du soir :</h3><?= pbListe($sec['routine_soir']) ?><?php endif; ?>
    <?php endif; ?>

    <?php foreach ($titresProduits as $cat => $titre): if (empty($produits[$cat])) { continue; } ?>
        <h2><?= e($titre) ?> :</h2>
        <table>
            <thead><tr><th></th><th>PRODUIT</th><th>POSOLOGIE</th><th>DURÉE / REMARQUES</th></tr></thead>
            <tbody>
            <?php foreach ($produits[$cat] as $p): $r = $p['row']; $img = produitPhotoUrl($r['photo']); ?>
                <tr>
                    <td class="photo"><?php if ($img): ?><img src="<?= e($img) ?>" alt=""><?php endif; ?></td>
                    <td><strong><?= e($r['nom']) ?></strong>
                        <?php if ($r['laboratoire']): ?><br>(<?= e($r['laboratoire']) ?>)<?php endif; ?>
                        <?php if ($r['lien']): ?><br><a href="<?= e($r['lien']) ?>">Voir le produit</a><?php endif; ?>
                    </td>
                    <td><?= nl2br(e($p['posologie'])) ?></td>
                    <td><?= nl2br(e($p['remarques'])) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endforeach; ?>

    <?php if (!pbVide($sec, ['autres'])): ?>
        <h2>Autres conseils :</h2><?= pbListe($sec['autres']) ?>
    <?php endif; ?>

    <p class="avert">Ces conseils d'hygiène de vie ne remplacent pas un avis, un diagnostic ou un traitement médical. Ne modifiez jamais un traitement sans l'accord de votre médecin.</p>
</div>
</body>
</html>
