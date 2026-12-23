<?php
if (PHP_SAPI !== 'cli') { exit; }
// Crée les tables et colonnes ajoutées depuis le script d'installation (comme un déploiement).
chdir(dirname(__DIR__, 2) . '/app');
$echec = false;
require 'config/database.php';
$db = getDB();
foreach (['tenant-schema','subscription-schema','phv-schema','fiches-pathologies','site-schema','produits-schema','phv-beta','consultation-beta','ia','questionnaires','visio','paiements','catalogue-complements','formules','abonnements','comptes','automatismes','ia-quota','ia-credits','rgpd','fiches-biblio','reservation'] as $f) require_once "data/$f.php";
foreach (['syncTenantSchema','syncSubscriptionSchema','syncPhvSchema','syncFichesPathologies','syncSiteSchema','syncProduitsSchema','syncPhvBetaSchema','syncConsultationBetaSchema','syncIaSchema','syncQuestionnairesSchema','syncVisioSchema','syncPaiementsSchema','syncCatalogueSchema','syncFormulesSchema','syncAbonnementsSchema','syncComptesSchema','syncAutomatismesSchema','syncIaQuotaSchema','syncIaCreditsSchema','syncRgpdSchema','syncFichesBiblioSchema','syncReservationSchema'] as $fn) { try { $fn($db); echo "$fn ok\n"; } catch (Throwable $e) { $echec = true; echo "$fn ERR " . $e->getMessage() . "\n"; } }
exit($echec ? 1 : 0);
