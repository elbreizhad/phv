<?php
$ed = siteEditeur();
$meta = [
    'title' => 'Qui sommes-nous et notre charte éditoriale | NaturoVisio',
    'description' => "NaturoVisio, créé et géré par Pertec : la naturopathie en visio et un outil de travail pour les naturopathes. Qui rédige nos contenus et comment.",
    'canonical' => siteUrl('/a-propos'),
    'jsonld' => [
        ['@context' => 'https://schema.org', '@type' => 'AboutPage', 'name' => 'Qui sommes-nous', 'url' => siteUrl('/a-propos'),
         'inLanguage' => 'fr-FR', 'dateModified' => SITE_CONTENU_MAJ, 'about' => siteOrganisationLd()],
        ['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => [
            ['@type' => 'ListItem', 'position' => 1, 'name' => 'Accueil', 'item' => siteUrl('/')],
            ['@type' => 'ListItem', 'position' => 2, 'name' => 'Qui sommes-nous'],
        ]],
    ],
];
require __DIR__ . '/../includes/header.php';
?>
<section>
  <div class="wrap prose">
    <nav class="crumbs" aria-label="Fil d'Ariane"><a href="<?= h(siteUrl('/')) ?>">Accueil</a> › Qui sommes-nous</nav>
    <h1>Qui sommes-nous</h1>
    <p class="lead">NaturoVisio rapproche les personnes qui cherchent un accompagnement en hygiène de vie et les naturopathes qui consultent en visio.</p>

    <h2>Ce que fait NaturoVisio</h2>
    <p>Le site répond aux questions les plus fréquentes sur la digestion, la fatigue, le sommeil, le stress, la santé féminine, la peau ou l'immunité, <?= rdvOuvert() ? 'et permet de demander un rendez-vous en visio avec un naturopathe.' : 'et permettra bientôt de prendre rendez-vous en visio avec un naturopathe.' ?></p>
    <p>Pour les naturopathes, NaturoVisio est aussi un outil de travail : consultation guidée, visio intégrée, programme d'hygiène vitale et suivi des clients. <a href="<?= h(siteUrl('/praticiens')) ?>">En savoir plus</a>.</p>
    <p>NaturoVisio est créé et géré par <a href="<?= h($ed['site']) ?>" rel="noopener"><?= h($ed['nom']) ?></a>.</p>

    <h2>Qui rédige nos contenus</h2>
    <p>Les réponses publiées sur ce site sont rédigées par <?= h(SITE_AUTEUR) ?>. Chaque page indique la date de sa dernière mise à jour.</p>

    <h2 id="charte">Notre charte éditoriale</h2>
    <ul>
      <li><strong>Pas de diagnostic, pas de promesse de guérison.</strong> Nous parlons d'hygiène de vie : alimentation, sommeil, activité physique, gestion du stress.</li>
      <li><strong>Un complément du suivi médical, jamais un remplacement.</strong> Nous ne conseillons jamais d'arrêter ou de modifier un traitement : c'est le rôle du médecin.</li>
      <li><strong>Les signes d'alerte sont rappelés.</strong> Quand un symptôme doit d'abord être vu par un médecin, la page le dit clairement.</li>
      <li><strong>Des informations générales.</strong> Chaque situation est différente : l'accompagnement personnalisé se fait en séance, avec un naturopathe.</li>
      <li><strong>Des pages tenues à jour.</strong> Vous voyez une erreur ou une information dépassée ? Écrivez-nous à <a href="mailto:<?= h(SITE_CONTACT) ?>"><?= h(SITE_CONTACT) ?></a>.</li>
    </ul>

    <h2>Les naturopathes de la plateforme</h2>
    <p>Les naturopathes présents sur NaturoVisio exercent en indépendants et restent responsables de leurs consultations. Chacun rédige lui-même sa page de présentation.</p>
    <?php if (rdvOuvert()): ?>
    <p><a class="btn btn-primary" href="<?= h(siteUrl('/naturopathes')) ?>">Trouver un naturopathe</a></p>
    <?php else: ?>
    <?= rdvBientot() ?>
    <?php endif; ?>
  </div>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
