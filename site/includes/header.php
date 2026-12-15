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
<link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 34 34'%3E%3Ccircle cx='17' cy='17' r='17' fill='%23e3ede4'/%3E%3Cpath d='M10 24c0-8 5-13 14-14-1 9-6 14-14 14z' fill='%233f6b4f'/%3E%3C/svg%3E">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,400;9..144,600;9..144,700&family=Source+Sans+3:wght@400;500;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= h(siteUrl('/assets/site.css')) ?>?v=<?= $cssV ?>">
<?php foreach (($meta['jsonld'] ?? []) as $ld): ?>
<script type="application/ld+json"><?= json_encode($ld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?></script>
<?php endforeach; ?>
</head>
<body>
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
    <a class="btn btn-primary" href="<?= h(siteUrl('/naturopathes')) ?>">Prendre RDV</a>
  </div>
</header>
<main>
