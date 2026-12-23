<?php
/**
 * FAQ technique de l'appli : une seule source pour
 *  - la page « Aide » de l'appli (app/pages/aide.php)
 *  - l'assistant IA de la bulle « Aide » (includes/tchat-ia.php du site), qui la lit en entier.
 *
 * Écrite d'après le code (libellés exacts des boutons et messages).
 * À METTRE À JOUR quand un écran, un bouton ou un message change.
 * Pas de prix en euros ici. Les nombres de crédits sont les valeurs par défaut
 * (réglables dans Administration > IA) : le coût réel s'affiche sur chaque bouton.
 */

function aideFaq(): array
{
    return [
        'Tableau de bord' => [
            ['Que montre le tableau de bord ?', 'Les rendez-vous du jour (frise de la journée, prochain rendez-vous avec compte à rebours, bouton Démarrer la séance, Lancer la visio ou Rédiger le PHV), la liste « À faire » et vos chiffres clés. Survolez le nom d\'un client pour voir sa fiche en bref (âge, séances, motif, allergies et traitements en rouge).'],
            ['Que contient « À faire » ?', 'Les demandes de rendez-vous reçues par votre page publique, les PHV pas encore envoyés, les questionnaires reçus (avant séance et suivis J+7 / J+21), les factures envoyées non réglées depuis plus de 15 jours et les clients sans séance depuis 6 à 16 semaines. Chaque tâche se traite sur place (Marquer traitée, Marquer comme lu, Marquer payée, Plus tard) ; le message en bas propose « Annuler ». Répondre, Relancer et Proposer un suivi ouvrent un e-mail prérempli.'],
            ['Comment chercher rapidement ?', 'Touche « / » sur le tableau de bord, ou clic dans la barre de recherche : clients, fiches pathologies, matière médicale, produits et modèles de PHV. Flèches pour choisir, Entrée pour ouvrir, Échap pour fermer.'],
        ],
        'Compte et connexion' => [
            ['Comment configurer mon cabinet ?', 'La configuration guidée s\'ouvre juste après l\'inscription : cabinet, séances et tarifs, règlement, puis page publique (Pro et Premium). Chaque étape peut être passée. Pour la reprendre : « Premiers pas » sur le tableau de bord, ou « Réglages › Configuration guidée ».'],
            ['Comment me connecter ?', 'Sur la page de connexion, saisissez votre adresse e-mail (ou votre identifiant) dans « Identifiant ou e-mail » et votre « Mot de passe », puis « Se connecter ».'],
            ['J\'ai oublié mon mot de passe.', 'Cliquez sur « Mot de passe oublié ? », saisissez votre e-mail ou identifiant puis « Recevoir un lien ». Le lien reçu par e-mail vaut une heure et ne sert qu\'une fois (regardez dans les indésirables). Choisissez un nouveau mot de passe d\'au moins 10 caractères puis « Enregistrer ».'],
            ['Que veut dire « Ce lien n\'est plus valable (il sert une seule fois, pendant une heure) » ?', 'Le lien a déjà servi ou a plus d\'une heure : cliquez sur « Recevoir un nouveau lien ». Si « Trop de demandes depuis cette connexion » s\'affiche, attendez un quart d\'heure.'],
            ['Que veut dire « Identifiants incorrects » ou « Trop de tentatives : la connexion est suspendue un quart d\'heure » ?', 'L\'identifiant ou le mot de passe est faux. Après 8 échecs en 15 minutes, la connexion est bloquée un quart d\'heure : utilisez « Mot de passe oublié ? ».'],
            ['Comment changer mon mot de passe ?', '« Réglages › Sécurité » : votre mot de passe actuel, puis le nouveau deux fois.'],
            ['Comment activer un code d\'essai ?', 'Dans « Abonnement », bloc « Activer un code d\'essai » (visible tant que vous n\'avez pas d\'accès actif) : saisissez le code reçu de l\'équipe puis « Activer ». « Code invalide ou désactivé », « Ce code a expiré » ou « déjà utilisé le nombre maximal de fois » : demandez un nouveau code à l\'équipe.'],
            ['Puis-je utiliser l\'appli sur tablette ou téléphone ?', 'Oui, les pages s\'adaptent. Pour la consultation et la transcription, une tablette ou un ordinateur est plus confortable ; navigateurs conseillés : Safari, Chrome ou Edge.'],
        ],
        'Abonnement et crédits IA' => [
            ['Quelles sont les formules et ce qui est réservé à chacune ?', 'Trois formules : Essentiel, Pro et Premium. « Ma page publique », « Demandes de RDV », la visio intégrée, l\'assistant de la Bibliothèque, l\'import de PDF et le brouillon IA du PHV demandent Pro ou Premium. L\'Essentiel n\'a pas d\'IA. Le Premium ajoute les outils IA en séance (questions suggérées, synthèse, relecture de la transcription) et les suggestions de produits par l\'IA.'],
            ['Où gérer mon abonnement ?', 'Menu « Réglages › Abonnement ». « Gérer mon abonnement » ouvre l\'espace sécurisé Stripe : carte bancaire, changement de formule, factures, résiliation.'],
            ['Que se passe-t-il à la fin de l\'essai ou de l\'abonnement ?', 'L\'appli passe en lecture seule : vous consultez et exportez vos dossiers et vos factures, mais vous ne pouvez plus rien créer ni modifier. Un e-mail vous prévient quelques jours avant la fin de l\'essai. Choisissez une formule dans « Abonnement » pour reprendre où vous en étiez. Après une résiliation, l\'accès complet reste ouvert jusqu\'à la date affichée.'],
            ['Comment récupérer toutes mes données ?', '« Réglages › Abonnement », carte « Vos données » : l\'export complet est un fichier ZIP avec tous vos dossiers clients et vos factures. Il marche aussi sans abonnement.'],
            ['Comment supprimer mon compte ?', '« Réglages › Abonnement », carte « Vos données », « Supprimer mon compte ». L\'abonnement s\'arrête tout de suite et tout est effacé, sans retour possible : faites d\'abord l\'export complet, car vos factures doivent être conservées 10 ans.'],
            ['Que veut dire « Le dernier prélèvement a échoué » ?', 'Stripe n\'a pas pu prélever et va réessayer : mettez à jour votre carte avec « Gérer mon abonnement ».'],
            ['Combien de crédits IA ai-je ?', 'Par défaut 100 par mois en Pro et 300 en Premium ; ils repartent le 1er du mois. Le solde est affiché dans « Abonnement », bloc « Crédits IA », et dans l\'assistant de la Bibliothèque.'],
            ['Combien coûte chaque action IA ?', 'Par défaut : une séance avec l\'IA (transcription, questions, brouillon du PHV) 10 crédits, comptés une seule fois par consultation et par mois ; une question à la Bibliothèque 1 ; « Préparer le PHV avec l\'IA » 3 ; « Langage simple » 1 ; import de PDF 1 crédit pour 2 pages. Le coût s\'affiche sur chaque bouton avant de lancer. « Vérifier ce PHV » et les « Suggestions sans IA » sont gratuits.'],
            ['Comment ajouter des crédits ?', '« Abonnement › Crédits IA », rubrique « Ajouter des crédits » : à l\'unité ou en pack, paiement unique par Stripe. Les crédits achetés n\'expirent pas et servent une fois ceux du mois épuisés.'],
            ['Que veut dire « Il vous faut … crédits IA pour cette action et votre solde ne suffit pas » ?', 'Votre solde est trop bas. Ajoutez des crédits dans « Réglages › Abonnement » ou continuez sans IA ; les crédits de la formule repartent le 1er du mois.'],
        ],
        'Réglages, page publique et demandes de RDV' => [
            ['Que trouve-t-on dans « Réglages » ?', 'Tout, sur une seule page : votre profil, « Cabinet et factures » (coordonnées, SIRET, mentions), « Séances et tarifs », « Agenda », « Moyens de paiement », les envois automatiques, « Ma page publique », « Modèles de PHV », « Abonnement », « Crédits IA », « Sécurité » et l\'export de vos données. L\'état de chaque réglage est affiché à droite ; ce qui reste à remplir est en orange.'],
            ['Comment ajouter une prestation ?', '« Réglages › Séances et tarifs », « Ajouter une séance » : nom, durée et tarif, puis « Enregistrer ». Touchez une séance pour la modifier ou la supprimer.'],
            ['Comment publier ma page sur naturovisio.fr ?', '« Réglages › Ma page publique » (Pro et Premium). Remplissez « 1. En-tête » (au moins le « Nom affiché »), puis dans « 4. Adresse et publication » cochez « Publier ma page » et cliquez sur « Enregistrer ». « Voir ma page en ligne » l\'ouvre.'],
            ['Comment composer ma page avec les modules ?', 'Dans « Ma page publique », « 3. Modules de la page » : cliquez sur un module pour l\'ouvrir et l\'écrire, ↑ ↓ pour le déplacer, 👁 pour le masquer sans perdre son contenu, 🗑 pour le supprimer. « Ajouter un module » propose : Présentation, Mon approche, Ce que j\'accompagne, Séances et tarifs, Déroulé d\'une séance, Formation et parcours, Mon cabinet, Infos pratiques, Questions fréquentes, Citation, Texte libre, Articles relus, Contact et réseaux. La prise de rendez-vous (vos créneaux ou un formulaire) est toujours présente ; vous choisissez sa place. « Séances et tarifs » peut reprendre vos séances des Réglages : une seule modification suffit. Pensez à « Enregistrer ».'],
            ['L\'aperçu à droite, c\'est ma vraie page ?', 'Oui, telle qu\'elle s\'affichera, mise à jour pendant que vous écrivez ; rien n\'est publié avant « Enregistrer ». « Téléphone » montre la version mobile, « Ouvrir dans un onglet » l\'affiche en grand. Si « Aperçu indisponible » s\'affiche, rechargez la page.'],
            ['Comment changer les couleurs et le style de ma page ?', '« 2. Apparence » : six couleurs, trois en-têtes (photo à droite, centré avec photo ronde, bandeau coloré) et deux styles de titres. L\'aperçu change tout de suite.'],
            ['Comment ajouter ma photo ou celle de mon cabinet ?', 'Portrait : « 1. En-tête », « Choisir une photo ». Cabinet : module « Mon cabinet », « Photo du cabinet » (aussi possible dans « Présentation »). JPEG, PNG ou WebP, 8 Mo maximum ; la photo est réduite et ses données de position sont retirées.'],
            ['Je reçois au cabinet et en visio : comment l\'indiquer ?', '« 1. En-tête », « Où consultez-vous ? » : « En visio », « Au cabinet » ou « En visio et au cabinet », avec la ville. En mixte, le visiteur choisit visio ou cabinet dans sa demande ; dans chaque format de « Séances et tarifs », vous indiquez aussi « Où ».'],
            ['Ma page affiche « Masquée » ou « Brouillon » : pourquoi ?', '« Brouillon » : « Publier ma page » n\'est pas cochée. « Masquée » : la page est prête mais il faut un abonnement actif. « En ligne » : tout est bon.'],
            ['Que veut dire « Page non enregistrée : … » ?', 'Un champ pose problème : nom affiché vide, adresse de page déjà prise ou au mauvais format (3 à 60 caractères : minuscules, chiffres, tirets simples), ou e-mail invalide. Corrigez et enregistrez.'],
            ['Comment laisser mes clients réserver en ligne ?', '« Réglages › Réservation en ligne » (Pro et Premium). L\'assistant prépare tout : décrivez vos séances et vos horaires (avec l\'IA, en crédits, prix affiché avant), ou partez d\'une semaine toute faite, sans crédit. Relisez, corrigez, puis « Enregistrer et activer la réservation ». Vos créneaux s\'affichent alors sur votre page publique.'],
            ['Comment sont calculés les créneaux ?', 'À partir de vos horaires et de la durée de la séance choisie, plus le « temps après » que vous vous gardez. Vos rendez-vous, vos congés et les jours fériés sont retirés tout seuls. Durée, tarif, lieux, public et temps après se règlent dans « Réglages › Séances et tarifs », séance par séance.'],
            ['Puis-je valider chaque réservation ?', 'Oui : « Réglages › Réservation en ligne », « Règles ». En validation, le créneau est bloqué et le rendez-vous vous attend dans « Demandes de RDV » : « Accepter » ou « Refuser », le client est prévenu par e-mail. Vous y réglez aussi le délai minimum, le nombre de rendez-vous par jour et jusqu\'à quand le client peut annuler.'],
            ['Comment bloquer mes vacances ou une journée ?', 'Pour des jours entiers : « Réglages › Réservation en ligne », « Congés ». Pour quelques heures : créez un rendez-vous sans client dans l\'agenda, le créneau disparaît de votre page.'],
            ['Ma page n\'affiche aucun créneau.', 'Vérifiez que la réservation est activée, que votre page est publiée, que vos horaires sont remplis, et que le lieu de la séance (visio, cabinet, téléphone) correspond au lieu de vos plages. Dans « Ma page publique », le module « Prendre rendez-vous » doit être sur « Mes créneaux ».'],
            ['Où arrivent les demandes de rendez-vous ?', 'Menu « Agenda », onglet « Demandes de RDV » (badge = nouvelles demandes). Tant que la prise de rendez-vous n\'est pas ouverte sur le site, vous n\'en recevez pas. Trois onglets : « Nouvelles », « Traitées », « Archivées ». La séance choisie et le lieu (visio ou cabinet) y sont indiqués. Sur chaque demande : « Créer la fiche client », « Ouvrir l\'agenda », « Créer le lien de règlement », « Marquer traitée », « Archiver ».'],
        ],
        'Clients' => [
            ['Comment créer une fiche client ?', 'Menu « Clients », « Nouveau client » : Nom et Prénom obligatoires, puis enregistrez.'],
            ['Pourquoi l\'e-mail du client est-il important ?', 'Confirmation, rappel de rendez-vous et questionnaires de suivi ne partent qu\'aux clients qui ont un e-mail dans leur fiche.'],
            ['Comment retrouver un client ?', 'Dans « Clients », tapez nom, prénom, e-mail ou téléphone puis « Rechercher » ; tri « Plus récents d\'abord » ou « Ordre alphabétique ».'],
            ['Que contient la fiche client ?', 'Le bloc « Informations » (identité, coordonnées, taille, poids, notes) et l\'« Historique des consultations » avec « Continuer » ou « Voir » pour rouvrir une séance. « Modifier » change les informations.'],
            ['Un client demande ses données (RGPD).', 'Sur sa fiche, « Télécharger le dossier » : une page à imprimer ou enregistrer en PDF, plus un fichier de données.'],
            ['Comment effacer le dossier d\'un client ?', 'En bas de sa fiche, « 🗑 Effacer le dossier », puis confirmez (définitif ; téléchargez le dossier avant). Ses factures émises sont gardées 10 ans (obligation légale) avec seulement son nom et son adresse.'],
            ['Que veulent dire « Le nom et le prénom du client sont obligatoires. » ou « L\'adresse email du client n\'est pas valide. » ?', 'La fiche n\'est pas enregistrée : complétez le nom et le prénom ou corrigez l\'e-mail (nom@domaine.fr), puis enregistrez.'],
        ],
        'Agenda et envois automatiques' => [
            ['Comment créer un rendez-vous ?', '« Agenda », « Nouveau RDV » : client (ou « -- Sans client -- » avec un titre), « Type de RDV », date et heure de début ; l\'heure de fin se calcule selon le type. Puis « Enregistrer ». Vues « Jour », « Semaine », « Mois ».'],
            ['Comment faire un rendez-vous en visio ?', 'Type « Téléconsultation » ou case « En visio ». Dans le détail du rendez-vous : « Préparer le lien client » puis « Copier », ou « Ouvrir la séance en visio » le jour venu. Le client n\'a pas besoin de compte. Visio réservée à Pro et Premium.'],
            ['Que veut dire « Rendez-vous enregistré, mais attention : il chevauche « … » » ?', 'Le rendez-vous est créé mais tombe en même temps qu\'un autre. Si ce n\'est pas voulu, ouvrez-le et « Modifier ».'],
            ['Que veut dire « Choisissez d\'abord le client du rendez-vous » ?', 'Un rendez-vous en visio doit être rattaché à un client : « Modifier », choisissez-la, enregistrez, puis préparez le lien.'],
            ['Comment envoyer une confirmation de rendez-vous ?', 'Cochez « Envoyer une confirmation par e-mail au client » dans le formulaire (si un client est choisi). S\'il n\'a pas d\'e-mail valide, ajoutez-le dans sa fiche.'],
            ['Quels e-mails partent tout seuls ?', 'Le rappel avant le rendez-vous (en général la veille, avec le lien visio si besoin) et les questionnaires de suivi à J+7 et J+21, préparés quand vous avez partagé le PHV. Rien ne part la nuit, ni vers un client sans e-mail. Les e-mails partent « via NaturoVisio » à votre nom ; les réponses arrivent sur l\'e-mail de votre profil.'],
            ['Comment couper le rappel ou les suivis ?', 'Dans « Réglages », « Envois automatiques » : touchez l\'interrupteur « Rappel la veille » ou « Suivi à J+7 et J+21 ». C\'est enregistré tout de suite.'],
        ],
        'Consultation' => [
            ['Comment démarrer une consultation ?', '« Consultations », « Nouvelle consultation », choisissez le client puis « Continuer ». Indiquez le type (première séance ou suivi), la « Catégorie du motif » et le « Motif de consultation », puis « Démarrer la consultation ».'],
            ['Comment reprendre une séance commencée ?', 'Dans « Consultations », « Continuer » sur la ligne : tout est enregistré au fur et à mesure.'],
            ['Comment est organisé l\'écran de séance ?', 'Vue simple par défaut (notes et fiches). « Plus d\'outils » ajoute les repères, le questionnaire et la séance précédente ; « Vue simple » revient. « Plein écran » masque le menu, « Afficher le menu » le fait revenir.'],
            ['Comment prendre une note rapide ?', 'Champ « Note rapide… » puis Entrée (Maj+Entrée pour aller à la ligne). Les boutons de thème (Sommeil, Digestion…) classent la note suivante. Sur chaque note : « Clé », « Modifier », « Retirer ».'],
            ['Mes notes sont-elles perdues si la connexion coupe ?', 'Non : « ⚠ Non enregistré — notes gardées sur cet appareil » signifie qu\'une copie reste sur l\'appareil et que l\'appli réessaie seule. « Session expirée ? Reconnectez-vous dans un autre onglet. » : reconnectez-vous dans un autre onglet sans fermer la séance.'],
            ['À quoi servent les « Repères de l\'anamnèse » ?', '13 sujets à aborder (motif, antécédents, traitements, sommeil, digestion…). Ils se cochent seuls quand vos notes en parlent ; vous pouvez cocher ou décocher à la main. À partir du Bilan, « Pas encore abordés » rappelle ceux qui manquent.'],
            ['À quoi sert la barre d\'étapes et le chrono ?', 'Cinq étapes indicatives : Accueil, Anamnèse, Bilan, Conseils, Clôture. Le chrono démarre à la première note ou au premier clic sur une étape et change de couleur si l\'étape dépasse son temps.'],
            ['Comment marchent les « Fiches suggérées » ?', 'Proposées d\'après le motif, la fiche client et vos notes. « Retenir » les garde pour le PHV ; « Une autre fiche ? » ou « Parcourir toutes les fiches » pour chercher.'],
            ['D\'où viennent les « Alertes de sécurité » ?', 'De règles fixes, sans IA, qui lisent vos notes, les propos du client et sa fiche : « Orienter vers un médecin » (sang dans les selles, fièvre, amaigrissement…) ou « Vigilance » (thyroïde, anticoagulant…). Ce que vous dites vous-même ne déclenche pas d\'alerte. Le lien « voir la base » ouvre la liste des interactions plantes-médicaments, qui n\'est pas exhaustive.'],
            ['Comment avoir des questions suggérées par l\'IA ?', 'Onglet « Questions IA », « Suggérer des questions » (Premium, mode autre que « Sans IA », accord du client coché). « Noter la réponse » place la question dans la note.'],
            ['Que veut dire « Indisponible : cochez l\'accord du client (en haut). » ?', 'Les outils IA ne marchent qu\'avec l\'accord coché : lisez-lui le texte (bouton « i ») puis cochez « Accord du client ». En changeant de mode, un nouvel accord est demandé.'],
            ['Qu\'est-ce que la « Synthèse en 5 lignes » ?', 'En séance de suivi, la carte « Depuis la séance du … » rappelle motif, objectifs, conseils et réponses J+7/J+21. En Premium, « ✨ Synthèse en 5 lignes » en fait un résumé à vérifier.'],
        ],
        'Visio' => [
            ['Comment lancer la visio et envoyer le lien ?', 'Sur l\'écran de séance, « 📹 Appel vidéo » (Pro et Premium) : « Copier », « Envoyer par e-mail » ou « Envoyer par SMS ». Le lien vaut 2 jours.'],
            ['Comment se passe la salle d\'attente ?', 'Le client teste caméra et micro, accepte la visio, choisit avec ou sans transcription, puis entre en salle d\'attente. Vous voyez « Le client est dans la salle d\'attente » : cliquez sur « Faire entrer le client ».'],
            ['Puis-je montrer une fiche au client ?', 'Oui : icône « Montrer une fiche » dans la barre vidéo, choisissez la fiche puis « Montrer » ; « Retirer » la cache. Il n\'y a pas de partage d\'écran.'],
            ['Comment terminer la visio ?', 'Bouton rouge « Terminer » puis confirmez. Si vous quittez la page pendant l\'appel, « Rester dans l\'appel » ou « Raccrocher et continuer » vous est proposé. Pendant la séance, les liens du menu s\'ouvrent dans un nouvel onglet.'],
            ['« Caméra ou micro indisponibles » : que faire ?', 'Le navigateur les bloque : autorisez caméra et micro pour le site dans ses réglages, puis rouvrez la visio (le client : rechargez la page).'],
            ['« Connexion instable… » ou « Connexion coupée : reprise automatique… »', 'La liaison entre les deux appareils est perturbée et l\'appli tente de la rétablir. Si l\'appel n\'aboutit jamais (réseau d\'entreprise, 4G), prévenez l\'équipe : un relais réseau se règle sur le serveur.'],
            ['Le client voit « Lien expiré ou inconnu ».', 'La visio est terminée ou le lien a expiré : relancez « 📹 Appel vidéo » et renvoyez le nouveau lien.'],
        ],
        'Transcription' => [
            ['Navigateur ou Mistral Voxtral : quelle différence ?', 'Avec le navigateur, la reconnaissance est faite par l\'appareil (Safari/Apple, Chrome/Google), qualité variable. Avec Mistral Voxtral, la transcription passe par le serveur : voix séparées, meilleure qualité, rien à régler chez le client ; seul le texte est gardé. L\'équipe choisit le fournisseur ; Voxtral demande Pro ou Premium.'],
            ['Comment transcrire au cabinet ?', 'Mode « Transcription », lisez l\'accord au client (bouton « i »), cochez « Accord du client », puis « 🎙 Transcrire » ; « Arrêter » pour finir. Vous pouvez taper vos notes à côté.'],
            ['Au cabinet, l\'appli se trompe sur qui parle.', 'Avec un seul micro elle devine d\'après la phrase. Touchez l\'étiquette « Vous » ou « Client » pour l\'inverser. En Premium, « ✨ Relire » propose de corriger les mots mal reconnus (« Corriger » ou « Tout corriger »).'],
            ['Et en visio ?', 'Chaque voix est transcrite séparément. La transcription démarre une fois le client admis s\'il l\'a acceptée ; « Pause transcription » la suspend.'],
            ['Rien n\'est transcrit.', 'Vérifiez le mode « Transcription » et l\'accord coché. « Ce navigateur ne fait pas la reconnaissance vocale » : Safari (iPad) ou Chrome. « Touchez « 🎙 Transcrire »… » : touchez le bouton vous-même. Sur iPad/iPhone, activez Réglages › Général › Clavier › Dictée.'],
            ['« Micro refusé » ou « Micro inaccessible »', 'Autorisez le micro pour le site (iPad : Réglages › Safari › Micro). « Le micro est déjà pris par la visio sur cet appareil » : la transcription par le navigateur n\'est pas possible en visio, utilisez Chrome ou Edge sur ordinateur.'],
            ['« Transcription non autorisée : mode Transcription et accord du client nécessaires. »', 'Choisissez le mode Transcription, cochez l\'accord, attendez « ✓ Enregistré », puis relancez.'],
            ['« Plafond mensuel de transcription atteint »', 'Le nombre de minutes du mois est atteint ; il repart le 1er du mois.'],
            ['Autres erreurs de transcription', '« Un morceau a été sauté » : un passage manque mais la transcription continue. « Service de transcription indisponible » ou « Impossible de joindre le service » : problème du service ou de connexion. « Transcription arrêtée après plusieurs erreurs » : relancez « 🎙 Transcrire ». Si cela persiste, écrivez à l\'équipe.'],
        ],
        'PHV (programme d\'hygiène vitale)' => [
            ['Comment ouvrir le PHV ?', 'Depuis l\'écran de séance : « Rédiger le PHV → » (ou « ✨ Brouillon IA du PHV »). Le constructeur s\'ouvre. Si « Le serveur met du temps à répondre… » s\'affiche, vos notes sont enregistrées : ouvrez le PHV directement.'],
            ['Comment ajouter un bloc ?', 'Colonne de gauche, onglet « Blocs » : glissez le bloc ou cliquez sur « + ». Parties habituelles (objectifs, alimentation, activité, stress, compléments…) et blocs « Visuels », « Pratique », « Blocs libres » (Texte libre, Citation, Séparateur).'],
            ['Déplacer, renommer, dupliquer ou retirer un bloc', 'Cliquez sur le bloc : panneau « Bloc sélectionné » avec « ↑ Monter », « ↓ Descendre », « Dupliquer », « Retirer du document » ; le « Titre imprimé » le renomme. Une partie retirée garde son texte et revient d\'un clic.'],
            ['Comment faire des puces ou des petits titres ?', 'Une ligne = une puce ; une ligne qui finit par « : » devient un petit titre. Dans un Texte libre, une ligne qui commence par « - » devient une puce.'],
            ['Brouillon IA du PHV : qui, combien ?', '« ✨ Générer avec l\'IA » en Pro et Premium, avec l\'accord du client recueilli en séance. 10 crédits par défaut, comptés une fois par séance. Le brouillon remplace le document mais « Revenir à la version d\'avant » le restaure.'],
            ['« Brouillon IA à vérifier »', 'Relisez, consultez les « Points à vérifier », puis cochez « J\'ai relu et validé ce brouillon ». Tant que ce n\'est pas fait, le PHV ne peut pas être partagé.'],
            ['Comment obtenir le PDF ?', '« Aperçu / PDF », puis « Imprimer / enregistrer en PDF » et choisissez « Enregistrer en PDF » dans la fenêtre d\'impression.'],
            ['Comment envoyer le programme au client ?', '« Valider et partager » : un lien est créé (« Copier », « Par e-mail », « Par SMS »). Sans compte, il voit toujours la dernière version enregistrée. « Retirer le partage » désactive le lien. Le partage déclenche aussi les questionnaires J+7 et J+21.'],
            ['Pourquoi ne puis-je pas partager mon PHV ?', 'Il est encore vide : remplissez au moins un conseil avant de créer le lien client.'],
            ['Où régler logo, couleurs, polices, mot de fin ?', 'Dans le constructeur de PHV, onglet « Mise en page » (colonne de gauche, à côté de « Blocs » et « Bibliothèque ») ; un clic sur l\'en-tête ou la fin du document l\'ouvre aussi. Style (Classique, Moderne, Épuré, Nature, Élégant), logo (JPEG, PNG ou WebP, 2 Mo max), couleurs et polices, coordonnées, citation, titres des parties, mot de fin, signature, pied de page. C\'est votre préconfiguration : elle vaut pour tous vos PHV, s\'enregistre à chaque changement et se voit tout de suite dans le document.'],
            ['Le PDF et le programme en ligne ressemblent-ils au constructeur ?', 'Oui : le PDF (« Aperçu / PDF ») et le programme envoyé au client reprennent exactement la mise en page du constructeur. La mise en page se règle aussi depuis « Réglages › Modèles de PHV › Mise en page ».'],
            ['Comment réutiliser une composition pour d\'autres clients ?', 'Dans le PHV, « Enregistrer comme modèle ». Il apparaît ensuite dans la liste « Modèle… ». Le modèle de départ des nouveaux PHV, le renommage et la suppression de vos modèles se font dans « Réglages › Modèles de PHV » ou dans l\'onglet « Mise en page » du constructeur.'],
            ['Puis-je préparer des modèles de PHV sans consultation ?', 'Oui : « Réglages › Modèles de PHV » puis « + Nouveau modèle ». Le constructeur s\'ouvre sans client (« Prénom du client » sert d\'exemple) : nommez le modèle en haut, composez avec les blocs, la bibliothèque et vos produits, puis « Enregistrer le modèle ». Depuis la liste : Modifier, Dupliquer, Renommer, Supprimer, et choisir le modèle de départ des nouveaux PHV.'],
        ],
        'Bibliothèque et produits' => [
            ['Comment chercher dans la Bibliothèque ?', 'Menu « Bibliothèque » : grand menu (Fiches pathologies, Ressources, Mes produits, Protocoles, Recettes, Ajouter) et champ « Rechercher partout ».'],
            ['Comment ajouter mes fiches ?', '« Ajouter » dans le grand menu : fiche, ressource, produit, protocole, recette. Modifier une fiche commune crée votre version, pour vous seule ; vous pouvez revenir à la version commune.'],
            ['Comment importer un PDF ?', '« Ajouter », « Importer un document » (Pro et Premium) : 1 crédit pour 2 pages par défaut, prix affiché avant « Lancer l\'import », débité seulement si des fiches sont créées (marquées « à relire »). 15 Mo et 40 pages maximum ; pas de documents contenant des données de clients.'],
            ['« L\'IA n\'a trouvé aucune fiche dans ce document »', 'Le PDF est probablement scanné ou illisible ; aucun crédit n\'a été pris. Au-delà de 40 pages, découpez le fichier.'],
            ['Comment créer un produit ?', '« Mes produits », « Nouveau produit » : nom, laboratoire, lien, posologie habituelle, photo (3 Mo max). Cochez les fiches pour lesquelles vous le conseillez et laissez « Produit actif » cochée. Le « Catalogue officiel » ajoute un complément déclaré en France en un clic.'],
            ['À quoi sert le bandeau « PHV en cours » ?', 'Quand le PHV d\'un client est ouvert, la Bibliothèque y est reliée : les boutons « + PHV » ou « + Ajouter au PHV » ajoutent directement l\'élément. « Retour au PHV » y ramène, « Fermer » délie. « Aucun PHV en cours » : ouvrez d\'abord le PHV depuis la consultation.'],
            ['Comment marche l\'assistant de la Bibliothèque ?', 'Pro et Premium. « Préparer un PHV » reprend les notes de séance (prénom masqué) : avec l\'IA (3 crédits) ou « Suggestions sans IA » ; rien n\'est ajouté sans votre clic. « Poser une question » répond uniquement à partir de vos fiches, sources citées (1 crédit), ou par simple recherche sans crédit.'],
            ['« Vérifier ce PHV » et « Langage simple »', '« Vérifier ce PHV » contrôle le programme sans IA et gratuitement (contre-indications, posologies) d\'après la fiche du client ; enregistrez d\'abord. « Langage simple » (1 crédit) réécrit les conseils simplement ; « Appliquer » ou « Garder l\'original ».'],
        ],
        'Factures et paiements' => [
            ['Comment créer une facture ?', '« Facturation », « Nouvelle facture » : client, date, lignes (« + Ajouter une ligne » ou « Ajout rapide » d\'une prestation).'],
            ['« Enregistrer brouillon » ou « Créer et marquer envoyée » ?', 'Le brouillon reste modifiable et n\'a pas de numéro. « Créer et marquer envoyée » donne le numéro définitif (F + année + numéro d\'ordre) ; la facture ne peut plus être modifiée ni supprimée.'],
            ['Et la TVA ?', 'Les factures sont sans TVA, avec la mention « TVA non applicable, art. 293 B du CGI » ajoutée si vos mentions n\'en parlent pas. SIRET et mentions : « Réglages › Cabinet et factures ».'],
            ['Comment avoir le PDF d\'une facture ?', '« PDF » dans la liste ou « Imprimer / PDF » dans la facture, puis « Enregistrer au format PDF » dans la fenêtre d\'impression. L\'appli n\'envoie pas la facture par e-mail elle-même : joignez le PDF à votre e-mail, ou créez un lien de règlement.'],
            ['Pourquoi ma facture reste-t-elle en brouillon ?', 'Il manque votre SIRET ou votre adresse, obligatoires sur une facture : remplissez-les dans « Réglages › Cabinet et factures », puis émettez-la.'],
            ['Une facture émise contient une erreur.', 'Elle ne peut plus être modifiée (obligation légale). Écrivez à l\'équipe via la bulle « Aide » pour la marche à suivre.'],
            ['Comment noter qu\'une facture est payée ?', '« Encaisser » sur une facture « Envoyée ». Un paiement par carte via un lien de règlement la passe en « Payée » tout seul.'],
            ['Comment choisir mes moyens de paiement ?', '« Réglages › Moyens de paiement » : « Carte bancaire en ligne », « Mon lien de paiement », « Virement bancaire », « Au cabinet », puis « Enregistrer mes moyens de paiement ».'],
            ['Comment activer le paiement par carte ?', '« Réglages › Moyens de paiement », « Créer mon compte Stripe » (pièce d\'identité, SIRET, IBAN, environ 10 minutes). Le compte est à votre nom, l\'argent arrive sur votre banque. « ✓ Prêt à encaisser » quand c\'est fini ; « En vérification chez Stripe » : « Actualiser l\'état » ; « Inscription à terminer » : « Reprendre mon inscription Stripe ».'],
            ['Comment envoyer un lien de règlement ?', 'Dans la facture, « Règlement en ligne », « Créer le lien de règlement », puis « Copier » ou « Envoyer par e-mail ». Le client voit « Régler ma séance » avec vos moyens de paiement.'],
            ['Le client a payé par virement ou au cabinet.', '« Noter comme reçu » (dans « Facturation › Règlements » ou la facture) en choisissant le moyen ; la facture passe en « Payée ». « Annuler le lien » désactive un lien.'],
            ['Comment rembourser un paiement par carte ?', 'Depuis votre tableau de bord Stripe (lien dans « Réglages › Moyens de paiement ») ; le règlement passe ensuite en « Remboursé ».'],
            ['« Les paiements ne sont pas encore ouverts par l\'administrateur. »', 'Réglage de l\'équipe NaturoVisio : écrivez-nous.'],
            ['« L\'IBAN saisi n\'est pas valide » ou « Virement non proposé »', 'Corrigez l\'IBAN et remplissez « Titulaire du compte ». Votre lien personnel doit être une adresse complète en https://.'],
            ['Que montre « Statistiques » ?', 'Par année : chiffre d\'affaires (factures payées seulement, au mois du paiement), consultations, nouveaux clients, panier moyen, motifs, fidélisation et rendez-vous. Pensez à « Encaisser » vos factures pour qu\'elles comptent.'],
        ],
    ];
}

/** Texte brut de la FAQ, pour l'assistant IA. */
function aideFaqTexte(): string
{
    $t = '';
    foreach (aideFaq() as $rubrique => $entrees) {
        $t .= "\n## $rubrique\n";
        foreach ($entrees as [$q, $r]) {
            $t .= "Q : $q\nR : $r\n";
        }
    }
    return $t;
}
