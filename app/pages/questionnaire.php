<?php
/**
 * Questionnaire public de la cliente (lien à jeton, sans compte) :
 * avant la séance, ou suivi à J+7 / J+21.
 */
require_once __DIR__ . '/../data/questionnaires.php';

header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');

$db = getDB();
$token = (string)getGet('t', '');
$q = null;
try {
    $q = questParToken($db, $token);
} catch (PDOException $e) {
}
$merci = false;
$erreur = '';
if ($q && $_SERVER['REQUEST_METHOD'] === 'POST' && !$q['rempli_at']) {
    if (empty($_POST['accord'])) {
        $erreur = 'Cochez la case d\'accord en bas du questionnaire pour l\'envoyer.';
    } elseif (questEnregistrer($db, $q, $_POST)) {
        $merci = true;
    } elseif (!$q['rempli_at']) {
        $erreur = 'Répondez à au moins une question avant d\'envoyer.';
    }
}
$deja = $q && $q['rempli_at'] && !$merci;
$praticienne = $q ? trim($q['praticien_prenom'] . ' ' . $q['praticien_nom']) : '';
$echelles = questEchelles();
$textes = $q ? questTextes($q['type']) : [];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Questionnaire<?= $praticienne ? ' · ' . e($praticienne) : '' ?></title>
<style>
*{box-sizing:border-box}
body{margin:0;background:#f4f7f2;color:#1a1f16;font:17px/1.5 -apple-system,BlinkMacSystemFont,"Segoe UI",Inter,sans-serif}
main{max-width:640px;margin:0 auto;padding:24px 16px 48px}
header{background:#2f4129;color:#eef2ea;padding:28px 16px}
header div{max-width:640px;margin:0 auto}
h1{font-family:"Playfair Display",Georgia,serif;font-size:28px;line-height:1.15;margin:0 0 6px}
header p{margin:0;color:#c9d7c1}
fieldset{border:0;background:#fff;border-radius:14px;padding:16px;margin:0 0 14px}
legend,label.q{font-weight:600;display:block;margin-bottom:10px;padding:0}
legend{float:left;width:100%}legend+*{clear:both}
.echelle{display:grid;grid-template-columns:repeat(10,minmax(0,1fr));gap:4px}
.echelle input{position:absolute;opacity:0;pointer-events:none}
.echelle span{display:flex;align-items:center;justify-content:center;height:44px;border-radius:8px;background:#f4f7f2;border:1px solid #c9d7c1;font-weight:600;cursor:pointer}
.echelle input:checked+span{background:#4a6741;border-color:#4a6741;color:#fff}
.echelle input:focus-visible+span{outline:3px solid #c4704b;outline-offset:1px}
.bornes{display:flex;justify-content:space-between;font-size:14px;color:#5c6553;margin-top:4px}
textarea{width:100%;min-height:90px;font:inherit;font-size:16px;padding:10px;border:1px solid #c9d7c1;border-radius:10px;resize:vertical}
.choix{display:flex;flex-wrap:wrap;gap:8px}
.choix label{display:flex;align-items:center;gap:8px;padding:10px 14px;border:1px solid #c9d7c1;border-radius:10px;min-height:44px;cursor:pointer}
.accord{display:flex;gap:10px;align-items:flex-start;font-size:15px}
.accord input{width:22px;height:22px;flex:none;margin-top:2px}
button{width:100%;min-height:52px;border:0;border-radius:12px;background:#a8512e;color:#fff;font:inherit;font-weight:700;cursor:pointer}
button:focus-visible{outline:3px solid #2f4129;outline-offset:2px}
.msg{background:#fff;border-radius:14px;padding:20px}
.err{background:#fae8dc;color:#6d3a28;border-radius:10px;padding:12px;margin-bottom:14px}
small{color:#5c6553}
</style>
</head>
<body>
<?php if (!$q): ?>
<main><div class="msg"><h1>Lien expiré ou inconnu</h1><p>Ce questionnaire n'est plus disponible. Demandez un nouveau lien à votre naturopathe.</p></div></main>
<?php else: ?>
<header><div>
    <h1><?= $q['type'] === 'suivi' ? 'Comment allez-vous depuis la séance ?' : 'Avant notre séance' ?></h1>
    <p>Questionnaire de <?= e($praticienne) ?>, naturopathe · 2 minutes</p>
</div></header>
<main>
<?php if ($merci): ?>
    <div class="msg"><h1>Merci <?= e($q['client_prenom']) ?> !</h1><p>Vos réponses ont bien été transmises à <?= e($praticienne) ?>.</p></div>
<?php elseif ($deja): ?>
    <div class="msg"><h1>Déjà rempli</h1><p>Ce questionnaire a déjà été envoyé le <?= e(date('d/m/Y', strtotime($q['rempli_at']))) ?>. Merci !</p></div>
<?php else: ?>
    <?php if ($erreur): ?><p class="err"><?= e($erreur) ?></p><?php endif; ?>
    <form method="POST" action="<?= e(url('questionnaire', ['t' => $token])) ?>">
        <input type="hidden" name="action" value="questionnaire-reponse">
        <p><small>De 1 (très difficile) à 10 (très bien), comment allez-vous <?= $q['type'] === 'suivi' ? 'ces derniers jours' : 'en ce moment' ?> ?</small></p>
        <?php foreach ($echelles as $k => [$question]): ?>
            <fieldset><legend><?= e($question) ?></legend>
                <div class="echelle">
                    <?php for ($i = 1; $i <= 10; $i++): ?>
                        <label><input type="radio" name="<?= $k ?>" value="<?= $i ?>" <?= (int)($_POST[$k] ?? 0) === $i ? 'checked' : '' ?>><span><?= $i ?></span></label>
                    <?php endfor; ?>
                </div>
                <div class="bornes"><span>très difficile</span><span>très bien</span></div>
            </fieldset>
        <?php endforeach; ?>
        <?php if ($q['type'] === 'suivi'): ?>
            <fieldset><legend>Avez-vous pu suivre les conseils ?</legend>
                <div class="choix"><?php foreach (questSuivi() as $k => $l): ?>
                    <label><input type="radio" name="conseils" value="<?= $k ?>" <?= ($_POST['conseils'] ?? '') === $k ? 'checked' : '' ?>> <?= e($l) ?></label>
                <?php endforeach; ?></div>
            </fieldset>
        <?php endif; ?>
        <?php foreach ($textes as $k => [$question]): ?>
            <fieldset><label class="q" for="q-<?= $k ?>"><?= e($question) ?></label>
                <textarea id="q-<?= $k ?>" name="<?= $k ?>" maxlength="2000"><?= e((string)($_POST[$k] ?? '')) ?></textarea></fieldset>
        <?php endforeach; ?>
        <fieldset><label class="accord"><input type="checkbox" name="accord" value="1">
            <span>J'accepte que ces réponses soient transmises à <?= e($praticienne) ?> pour préparer et suivre mon accompagnement. Elles sont enregistrées dans NaturoVisio, l'application où est tenu mon dossier ; elles ne passent par une IA que si j'ai donné mon accord en séance.</span></label></fieldset>
        <button type="submit">Envoyer mes réponses</button>
        <p><small>Ce questionnaire ne remplace pas un avis médical. En cas de symptôme inquiétant, consultez votre médecin. <?= lienDonneesClient() ?></small></p>
    </form>
<?php endif; ?>
</main>
<?php endif; ?>
</body>
</html>
