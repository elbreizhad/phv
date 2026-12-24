<?php
$meta = [
    'title' => 'Mentions légales du site et de l\'appli | NaturoVisio',
    'description' => 'Mentions légales du site naturovisio.fr et de l\'appli NaturoVisio : éditeur, hébergeur, contact et accès aux pages de confidentialité.',
    'canonical' => siteUrl('/mentions-legales'),
];
require __DIR__ . '/../includes/header.php';
?>
<section>
  <div class="wrap prose">
    <h1>Mentions légales</h1>
    <h2>Éditeur</h2>
    <?php $ed = siteEditeur(); $hb = $ed['hebergeur']; ?>
    <p>Le site naturovisio.fr et l'appli NaturoVisio (<?= h(preg_replace('#^https?://#', '', rtrim(SITE_APP_URL, '/'))) ?>) sont édités par <strong><?= h($ed['nom']) ?></strong> (<a href="<?= h($ed['site']) ?>" rel="noopener"><?= h(preg_replace('#^https?://#', '', $ed['site'])) ?></a>), <?= h($ed['role']) ?>.</p>
    <ul>
      <li>Statut juridique : <?= h($ed['statut']) ?></li>
      <li>Adresse : <?= h($ed['adresse']) ?></li>
      <li>SIRET : <?= h($ed['siret']) ?></li>
      <li>TVA : <?= h($ed['tva']) ?></li>
      <li>Directeur de la publication : <?= h($ed['directeur']) ?></li>
      <li>Contact : <a href="mailto:<?= h(SITE_CONTACT) ?>"><?= h(SITE_CONTACT) ?></a></li>
    </ul>
    <h2>Contenus</h2>
    <p>Les réponses publiées sur le site sont rédigées par <?= h(SITE_AUTEUR) ?>. Notre façon de travailler est décrite sur la page <a href="<?= h(siteUrl('/a-propos')) ?>">Qui sommes-nous</a>.</p>
    <h2>Hébergement du site et de l'appli</h2>
    <p><?= h($hb['nom']) ?>, <?= h($hb['adresse']) ?> (<a href="<?= h($hb['site']) ?>" rel="noopener"><?= h(preg_replace('#^https?://#', '', $hb['site'])) ?></a>)</p>
    <h2>Nature des informations</h2>
    <p>Les contenus du site et de l'appli sont fournis à titre informatif et éducatif. La naturopathie est une approche d'hygiène de vie complémentaire : elle ne pose pas de diagnostic, ne prescrit pas de traitement et ne se substitue pas à un avis médical. Chaque naturopathe présent sur la plateforme exerce en indépendant et reste responsable de ses consultations.</p>

    <h2 id="confidentialite">Vos données personnelles</h2>
    <p>Le site et l'appli n'utilisent pas les mêmes données : chacun a sa page.</p>
    <ul>
      <li><a href="<?= h(siteUrl('/confidentialite-site')) ?>">Confidentialité du site</a> : demandes de rendez-vous, liste d'attente, candidatures, bulle « Une question ? », cookies.</li>
      <li><a href="<?= h(siteUrl('/confidentialite')) ?>">Confidentialité de l'appli</a> : clients des naturopathes et praticiens inscrits.</li>
    </ul>
  </div>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
