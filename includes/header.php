<?php
/** @var array $meta title, description, canonical, noindex?, jsonld? (array) , og_type? */
$cssV = @filemtime(__DIR__ . '/../assets/site.css') ?: 1;
?><!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<title><?= h($meta['title']) ?></title>
<?php if (!empty($meta['description'])): ?>
<meta name="description" content="<?= h($meta['description']) ?>">
<?php endif; ?>
<?php if (!empty($meta['noindex']) || siteNoindex()): ?>
<meta name="robots" content="noindex">
<?php endif; ?>
<?php if (!empty($meta['canonical'])): ?>
<link rel="canonical" href="<?= h($meta['canonical']) ?>">
<meta property="og:url" content="<?= h($meta['canonical']) ?>">
<?php endif; ?>
<meta property="og:type" content="<?= h($meta['og_type'] ?? 'website') ?>">
<meta property="og:site_name" content="NaturoVisio">
<meta property="og:title" content="<?= h($meta['title']) ?>">
<?php if (!empty($meta['description'])): ?>
<meta property="og:description" content="<?= h($meta['description']) ?>">
<?php endif; ?>
<meta property="og:locale" content="fr_FR">
<?php $ogImage = $meta['og_image'] ?? siteUrl('/assets/og-naturovisio.png'); ?>
<meta property="og:image" content="<?= h($ogImage) ?>">
<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="630">
<meta property="og:image:alt" content="NaturoVisio, la naturopathie en visio">
<meta name="twitter:card" content="summary_large_image">
<link rel="icon" href="<?= h(siteUrl('/favicon.ico')) ?>" sizes="48x48">
<link rel="icon" href="<?= h(siteUrl('/assets/favicon.svg')) ?>" type="image/svg+xml">
<link rel="apple-touch-icon" href="<?= h(siteUrl('/apple-touch-icon.png')) ?>">
<meta name="theme-color" content="#3f6b4f">
<link rel="preload" href="<?= h(siteUrl('/assets/fonts/fraunces-latin-wght-normal.woff2')) ?>" as="font" type="font/woff2" crossorigin>
<link rel="preload" href="<?= h(siteUrl('/assets/fonts/source-sans-3-latin-wght-normal.woff2')) ?>" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="<?= h(siteUrl('/assets/site.css')) ?>?v=<?= $cssV ?>">
<?php foreach (($meta['css'] ?? []) as $css): ?>
<link rel="stylesheet" href="<?= h(siteUrl($css)) ?>?v=<?= @filemtime(__DIR__ . '/..' . $css) ?: 1 ?>">
<?php endforeach; ?>
<?php foreach (($meta['jsonld'] ?? []) as $ld): ?>
<script type="application/ld+json"><?= json_encode($ld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?></script>
<?php endforeach; ?>
</head>
<body>
<?php if (!SITE_RDV_OUVERT && apercuAdmin()): ?>
<div class="apercu-bar">Aperçu administrateur : la prise de rendez-vous est visible pour vous seul. Les visiteurs voient « bientôt ». <a href="<?= h(siteUrl('/apercu?quitter=1')) ?>">Quitter l'aperçu</a></div>
<?php endif; ?>
<header class="nav">
  <div class="wrap">
    <a class="brand" href="<?= h(siteUrl('/')) ?>">
      <svg width="34" height="34" viewBox="0 0 34 34" aria-hidden="true"><circle cx="17" cy="17" r="17" fill="var(--sage-tint)"/><path d="M10 24c0-8 5-13 14-14-1 9-6 14-14 14z" fill="var(--sage)"/><path d="M10 24l9-9" stroke="var(--surface)" stroke-width="1.6" stroke-linecap="round"/></svg>
      <span>NaturoVisio<small>La naturopathie en visio</small></span>
    </a>
    <nav aria-label="Navigation principale"><ul>
      <li><a href="<?= h(siteUrl('/questions')) ?>">Vos questions</a></li>
      <li><a href="<?= h(siteUrl('/naturopathes')) ?>">Les naturopathes</a></li>
      <li><a href="<?= h(siteUrl('/#visio')) ?>">Comment ça marche</a></li>
      <li><a href="<?= h(siteUrl('/praticiens')) ?>">Vous êtes naturopathe ?</a></li>
    </ul></nav>
    <?php if (rdvOuvert()): ?>
    <a class="btn btn-primary" href="<?= h(siteUrl('/naturopathes')) ?>">Prendre RDV</a>
    <?php else: ?>
    <a class="btn btn-soon" href="<?= h(siteUrl('/naturopathes')) ?>"><b>Bientôt</b> RDV en visio</a>
    <?php endif; ?>
  </div>
</header>
<main>
