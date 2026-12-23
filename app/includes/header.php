<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e(APP_NAME) ?></title>
    <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css?v=<?= @filemtime(__DIR__ . '/../assets/css/style.css') ?: time() ?>">
</head>
<body<?= $page === 'phv-beta' ? ' class="plein-ecran"' : '' ?>>
<div class="app-layout">
    <!-- Sidebar -->
    <aside class="sidebar" id="sidebar">
        <div class="sidebar-brand">
            <h1><?= e(APP_NAME) ?></h1>
            <div class="brand-subtitle">Outil de consultation</div>
        </div>

        <nav class="sidebar-nav">
            <div class="nav-section">Cabinet</div>
            <a href="<?= url('dashboard') ?>" class="nav-link <?= $page === 'dashboard' ? 'active' : '' ?>">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/></svg>
                Tableau de bord
            </a>
            <?php
            require_once __DIR__ . '/../data/formules.php';
            $menuPro = formuleAuMoins(currentUserId(), 'pro'); // page praticien et demandes : Pro et Premium
            $nbDemandesNouvelles = 0;
            try {
                $nbDemStmt = getDB()->prepare("SELECT COUNT(*) FROM demandes_rdv WHERE user_id = ? AND statut = 'nouvelle'");
                $nbDemStmt->execute([currentUserId()]);
                $nbDemandesNouvelles = (int) $nbDemStmt->fetchColumn();
            } catch (Throwable $e) {
                // table absente tant que le déploiement n'a pas créé le schéma du site public
            }
            ?>
            <a href="<?= url('agenda') ?>" class="nav-link <?= in_array($page, ['agenda', 'demandes'], true) ? 'active' : '' ?>"<?= $menuPro && $nbDemandesNouvelles > 0 ? ' title="' . $nbDemandesNouvelles . ' nouvelle(s) demande(s) de rendez-vous"' : '' ?>>
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                Agenda<?php if ($menuPro && $nbDemandesNouvelles > 0): ?> <span class="badge badge-warning" style="margin-left:auto"><?= $nbDemandesNouvelles ?></span><?php endif; ?>
            </a>
            <a href="<?= url('clients') ?>" class="nav-link <?= in_array($page, ['clients','client-new','client-edit','client-view','client-evolution','client-objectifs','client-timeline']) ? 'active' : '' ?>">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                Clients
            </a>
            <a href="<?= url('consultations') ?>" class="nav-link <?= in_array($page, ['consultations','consultation-new','consultation-step1','consultation-step2','consultation-step3','consultation-step4','consultation-step5','consultation-step6','consultation-v2','consultation-view','consultation-beta','phv-beta','phv-beta-ancien']) ? 'active' : '' ?>">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/><line x1="10" y1="9" x2="8" y2="9"/></svg>
                Consultations
            </a>
            <a href="<?= url('bibliotheque') ?>" class="nav-link <?= in_array($page, ['bibliotheque', 'fiches', 'fiche-view', 'fiche-edit', 'fiche-import', 'ressources', 'ressource-view', 'produits', 'produit-edit', 'protocoles', 'protocole-edit', 'recettes', 'recette-edit', 'phv-templates', 'phv-template-edit'], true) ? 'active' : '' ?>">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/></svg>
                Bibliothèque
            </a>

            <div class="nav-section" style="margin-top: 1rem;">Gestion</div>
            <a href="<?= url('factures') ?>" class="nav-link <?= in_array($page, ['factures','facture-new','facture-view','reglements']) ? 'active' : '' ?>">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="12" y1="18" x2="12" y2="12"/><line x1="9" y1="15" x2="15" y2="15"/></svg>
                Facturation
            </a>
            <a href="<?= url('statistiques') ?>" class="nav-link <?= $page === 'statistiques' ? 'active' : '' ?>">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/></svg>
                Statistiques
            </a>

            <?php $menuOuvert = in_array($page, ['parametres', 'paiements', 'ma-page-publique', 'phv-modeles', 'abonnement', 'securite'], true); ?>
            <div class="nav-groupe">
            <a href="<?= url('parametres') ?>" class="nav-link <?= $menuOuvert ? 'active' : '' ?>">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>
                Réglages
            </a>
            <button type="button" class="nav-plier" aria-expanded="<?= $menuOuvert ? 'true' : 'false' ?>" aria-controls="sous-parametres" aria-label="Rubriques : Réglages"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg></button>
            </div>
            <div class="nav-sous" id="sous-parametres"<?= $menuOuvert ? '' : ' hidden' ?>>
                <a href="<?= url('parametres') ?>#activite">Mon activité</a>
                <a href="<?= url('parametres') ?>#envois">Envois automatiques</a>
                <a href="<?= url('parametres') ?>#image">Mon image</a>
                <a href="<?= url('parametres') ?>#compte">Mon compte</a>
            </div>
            <a href="<?= url('aide') ?>" class="nav-link <?= $page === 'aide' ? 'active' : '' ?>">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M9.1 9a3 3 0 0 1 5.8 1c0 2-3 3-3 3"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
                Aide
            </a>

            <?php if (isAdmin()): ?>
            <div class="nav-section" style="margin-top: 1rem;">Plateforme</div>
            <?php $nbAdmin = array_sum(adminATraiter(getDB())); ?>
            <?php $menuOuvert = in_array($page, $adminPages, true); ?>
            <div class="nav-groupe">
            <a href="<?= url('admin') ?>" class="nav-link <?= $menuOuvert ? 'active' : '' ?>"<?= $nbAdmin ? ' title="' . $nbAdmin . ' élément(s) à traiter"' : '' ?>>
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2l8 3v6c0 5-3.5 9-8 11-4.5-2-8-6-8-11V5z"/><path d="M9 12l2 2 4-4"/></svg>
                Administration<?= $nbAdmin ? ' <span class="badge badge-warning">' . $nbAdmin . '</span>' : '' ?>
            </a>
            <button type="button" class="nav-plier" aria-expanded="<?= $menuOuvert ? 'true' : 'false' ?>" aria-controls="sous-admin" aria-label="Rubriques : Administration"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg></button>
            </div>
            <div class="nav-sous" id="sous-admin"<?= $menuOuvert ? '' : ' hidden' ?>>
                <a href="<?= url('admin') ?>#praticiens">Praticiens</a>
                <a href="<?= url('admin') ?>#site">Site public</a>
                <a href="<?= url('admin') ?>#contenus">Contenus</a>
                <a href="<?= url('admin') ?>#services">Services</a>
                <a href="<?= url('admin') ?>#systeme">Système</a>
            </div>
            <?php endif; ?>
        </nav>

        <div class="sidebar-footer">
            <span><?= e(currentUserName()) ?></span>
            <a href="<?= url('logout') ?>">Quitter</a>
        </div>
    </aside>

    <!-- Overlay mobile (ferme le menu au clic en dehors) -->
    <div class="sidebar-overlay" id="sidebarOverlay"></div>

    <!-- Main -->
    <main class="main-content">
        <!-- Barre mobile (visible uniquement en dessous de 768px) -->
        <div class="mobile-topbar">
            <button type="button" id="menuToggle" class="mobile-menu-btn" aria-label="Ouvrir le menu">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" width="24" height="24"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
            </button>
            <span class="mobile-topbar-brand"><?= e(APP_NAME) ?></span>
        </div>
<?php
if (!empty($lectureSeule) && in_array($page, $pagesLecture, true)): ?>
    <div class="page-body" style="padding-bottom:0;">
        <div class="alert alert-warning" role="status"><span>Lecture seule : votre essai ou votre abonnement est terminé. Vous pouvez consulter et exporter vos dossiers. <a href="<?= url('abonnement') ?>">Choisir une formule</a> pour les modifier.</span></div>
    </div>
<?php endif;
$flash = $page === 'phv-beta' ? null : flashGet(); // le constructeur (plein écran) affiche lui-même le message
if ($flash): ?>
    <div class="page-body" style="padding-bottom:0;">
        <div class="alert alert-<?= e($flash['type']) ?> animate-in" role="status"><span style="white-space:pre-line"><?= e(trim($flash['message'])) ?></span></div>
    </div>
<?php endif; ?>
<?php if (isLoggedIn() && in_array($page, ['bibliotheque', 'fiches', 'fiche-view', 'fiche-edit', 'fiche-import', 'ressources', 'ressource-view', 'produits', 'produit-edit', 'protocoles', 'protocole-edit', 'recettes', 'recette-edit', 'phv-templates', 'phv-template-edit'], true)) {
    require __DIR__ . '/../pages/partials/biblio-menu.php';
}
if (isLoggedIn() && in_array($page, ['bibliotheque', 'fiches', 'fiche-view', 'ressources', 'ressource-view', 'produits', 'produit-edit', 'protocoles', 'protocole-edit', 'recettes', 'recette-edit', 'phv-templates', 'phv-template-edit'], true)) {
    require __DIR__ . '/../pages/partials/biblio-phv-bandeau.php';
    require __DIR__ . '/../pages/partials/biblio-assistant-panneau.php';
    require __DIR__ . '/../pages/partials/biblio-phv-tiroir.php';
} ?>
