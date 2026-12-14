<?php
$meta = [
    'title' => 'Naturopathes : votre page, vos rendez-vous en visio et vos PHV | NaturoVisio',
    'description' => "Naturopathe ? Une page publique optimisée pour Google, des demandes de rendez-vous en visio, et l'outil PHV pour vos consultations, vos programmes d'hygiène vitale et vos factures.",
    'canonical' => siteUrl('/praticiens'),
];
require __DIR__ . '/../includes/header.php';
?>
<section class="hero">
  <div class="wrap" style="grid-template-columns:1fr">
    <div>
      <span class="eyebrow">Pour les naturopathes</span>
      <h1>Votre activité en visio, <em>de la recherche Google au PHV</em></h1>
      <p class="lead">Les gens cherchent des réponses à leurs questions. NaturoVisio les amène sur votre page, vous transmet leurs demandes de rendez-vous, et vous donne l'outil pour mener vos consultations et rédiger vos programmes d'hygiène vitale.</p>
      <div class="actions">
        <a class="btn btn-primary" href="mailto:<?= h(SITE_CONTACT) ?>?subject=<?= rawurlencode('Rejoindre NaturoVisio') ?>">Rejoindre NaturoVisio</a>
        <a class="btn btn-ghost" href="<?= h(SITE_APP_URL) ?>" rel="nofollow">Espace praticien</a>
      </div>
      <p class="hint" style="margin-top:1rem">Contact : <?= h(SITE_CONTACT) ?></p>
    </div>
  </div>
</section>
<section style="padding-top:0">
  <div class="wrap">
    <ol class="steps">
      <li><h3>Votre page publique</h3><p>Présentation, thèmes, tarifs, réservation. Optimisée pour le référencement, mise à jour depuis votre espace.</p></li>
      <li><h3>Des demandes qualifiées</h3><p>Les visiteurs arrivent par les questions qu'ils se posent et vous envoient leurs disponibilités.</p></li>
      <li><h3>La consultation guidée</h3><p>Questionnaire, bilan, suggestions, synthèse : un déroulé complet, en visio.</p></li>
      <li><h3>Le PHV en PDF</h3><p>Un programme d'hygiène vitale professionnel, généré en quelques minutes.</p></li>
    </ol>
  </div>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
