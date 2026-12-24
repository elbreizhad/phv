<?php
/**
 * Saisie envoyée alors que la session était terminée : elle est proposée après
 * la reconnexion, et renvoyée telle quelle d'un clic.
 */
if (getGet('non') === '1') {
    unset($_SESSION['envoi_garde']);
    redirect('dashboard');
}
$garde = envoiGarde();
if (!$garde) {
    redirect('dashboard');
}
$champs = static function (array $valeurs, string $prefixe = '') use (&$champs): string {
    $h = '';
    foreach ($valeurs as $k => $v) {
        $nom = $prefixe === '' ? (string)$k : $prefixe . '[' . $k . ']';
        $h .= is_array($v) ? $champs($v, $nom) : '<input type="hidden" name="' . e($nom) . '" value="' . e((string)$v) . '">';
    }
    return $h;
};
?>
<div class="page-header"><div><h1>Votre saisie est gardée</h1>
    <p class="subtitle">Vous étiez déconnecté au moment d'enregistrer, à <?= date('H:i', $garde['le']) ?></p></div></div>
<div class="page-body animate-in"><div class="card" style="max-width:640px"><div class="card-body">
    <p style="margin-top:0">Rien n'est perdu : enregistrez maintenant ce que vous aviez tapé. Une photo ou un fichier joint sera à choisir de nouveau.</p>
    <form method="POST" action="<?= e(APP_URL . '/index.php?' . $garde['requete']) ?>">
        <?= $champs($garde['champs']) ?>
        <div class="d-flex gap-1 flex-wrap">
            <button type="submit" class="btn btn-primary">Enregistrer ma saisie</button>
            <a href="<?= url('reprise', ['non' => 1]) ?>" class="btn btn-secondary" onclick="return confirm('Abandonner cette saisie ?')">Abandonner</a>
        </div>
    </form>
</div></div></div>
