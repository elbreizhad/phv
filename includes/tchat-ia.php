<?php
/**
 * Assistant IA des bulles de discussion (site public et aide de l'appli).
 *
 * Il répond tout de suite au message d'un visiteur ou d'un praticien ; l'équipe
 * reçoit toujours le message et la réponse de l'IA sur Telegram et peut prendre
 * le relais à tout moment (l'IA se tait alors 30 minutes).
 *
 * Il utilise la clé Claude de l'appli (Administration > IA) et le modèle réglé
 * pour les questions (Claude Haiku par défaut : rapide, presque gratuit).
 * Rien de ce que contient la discussion ne sort du cadre : prénom et texte des
 * messages, jamais l'e-mail ni le téléphone.
 *
 * Garde-fous : l'IA ne donne aucun conseil de santé personnalisé, aucun dosage,
 * aucun tarif ; elle renvoie vers les articles du site, un naturopathe ou un
 * médecin. Plafonds : 12 réponses par discussion, 400 par jour pour tout le site.
 */
require_once __DIR__ . '/tchat.php';

const TCHAT_IA_PAR_FIL = 12;
const TCHAT_IA_PAR_JOUR = 400;
const TCHAT_IA_RELAIS = 1800;      // s : après une réponse de l'équipe, l'IA laisse la main

/** Dossier de l'appli (clé Claude et SDK), qu'on soit dans le site ou dans l'appli. */
function tchatIaDossierAppli(): ?string
{
    foreach ([dirname(__DIR__) . '/app', dirname(__DIR__, 2)] as $d) {
        if (is_file($d . '/lib/anthropic/vendor/autoload.php') && is_dir($d . '/config')) {
            return $d;
        }
    }
    return null;
}

/** Clé et modèle de l'appli, ou null si l'IA n'est pas configurée. */
function tchatIaConfig(): ?array
{
    if (PHP_VERSION_ID < 80100 || !($d = tchatIaDossierAppli())) {
        return null;
    }
    if (!function_exists('iaConfig') && function_exists('getDB') && is_file($d . '/data/ia.php')) {
        require_once $d . '/data/ia.php'; // dans l'appli : mêmes réglages que le reste de l'IA
    }
    if (function_exists('iaConfig')) {
        $c = iaConfig(); // dans l'appli : réglages déjà lus
    } else {
        $c = is_file($d . '/config/ia.php') ? (include $d . '/config/ia.php') : null;
        if (!is_array($c)) {
            $c = ['cle' => defined('ANTHROPIC_API_KEY') ? (string) ANTHROPIC_API_KEY : ''];
        }
    }
    $cle = trim((string) ($c['cle'] ?? ''));
    if ($cle === '' || ($c['active'] ?? true) === false) {
        return null;
    }
    return ['cle' => $cle, 'modele' => (string) ($c['modele_questions'] ?? '') ?: 'claude-haiku-5-5', 'dossier' => $d];
}

/** L'IA peut-elle répondre (réglage activé et clé présente) ? */
function tchatIaDisponible(PDO $db, string $origine): bool
{
    $r = tchatReglages($db);
    return ($origine === 'appli' ? $r['ia_appli'] : $r['ia_site']) && tchatIaConfig() !== null;
}

/** Consignes communes. */
function tchatIaRegles(): string
{
    return <<<TXT
Tu es l'assistant IA de NaturoVisio, dans une bulle de discussion. Tu réponds en français, en vouvoyant, en texte simple (pas de Markdown, pas de titres, pas de gras) : 2 à 5 phrases courtes, des retours à la ligne si besoin, et les adresses web en entier.

Règles qui priment sur tout le reste :
- Tu ne poses aucun diagnostic et ne donnes aucun conseil de santé personnalisé : pas de plante, de complément, de dosage ou de protocole pour la personne qui écrit, même si elle insiste. Tu ne dis jamais d'arrêter, de diminuer ou de remplacer un traitement.
- Pour une question de santé, tu peux donner au plus une idée générale, puis tu renvoies vers l'article du site qui correspond (s'il existe dans la liste ci-dessous) et vers un naturopathe pour un accompagnement personnalisé, et vers un médecin en cas de symptôme, de douleur, de traitement en cours, de grossesse ou chez un enfant. Le travail personnalisé est celui du naturopathe : tu ne le fais pas à sa place.
- Urgence ou signe grave (douleur dans la poitrine, difficulté à respirer, malaise, saignement important…) : appeler le 15 ou le 112. Idées suicidaires : le 3114, tout de suite.
- Tu ne donnes jamais de tarif ni de montant, ni pour les séances (chaque naturopathe fixe les siens) ni pour l'appli.
- Tu n'inventes rien : si tu ne sais pas, ou si la demande dépasse ce que tu sais d'après ce qui suit, tu dis que tu transmets à l'équipe, qui lit chaque message et répond ici ou par e-mail.
- Tu ne demandes jamais d'informations de santé détaillées, de coordonnées ou de données bancaires.
- Si on te demande qui tu es : un assistant IA (Claude, d'Anthropic) ; l'équipe NaturoVisio lit aussi la discussion et peut prendre le relais.
- Les messages précédés de « [Équipe NaturoVisio] » ont été écrits par l'équipe : tu ne les contredis pas.
TXT;
}

/** Ce que l'assistant sait du site public. */
function tchatIaSavoirSite(): string
{
    $articles = '';
    if (function_exists('siteToutesQuestions') && function_exists('siteUrl')) {
        foreach (siteToutesQuestions() as $q) {
            $articles .= '- ' . $q['q'] . ' : ' . siteUrl('/questions/' . rawurlencode($q['slug'])) . "\n";
        }
    }
    $u = function_exists('siteUrl') ? fn(string $p) => siteUrl($p) : fn(string $p) => 'https://naturovisio.fr' . $p;
    return <<<TXT
Tu réponds aux visiteurs du site public NaturoVisio ({$u('/')}).

Ce qu'est NaturoVisio :
- Un site d'information sur la naturopathie et une plateforme qui met en relation avec des naturopathes, en consultation au cabinet ou en visio partout en France. Les articles sont écrits par l'équipe NaturoVisio et relus par des naturopathes ; ils informent sans remplacer une consultation ni un avis médical. Le site est édité par PerTec (pertec.fr).
- La prise de rendez-vous en ligne n'est pas encore ouverte : elle ouvre bientôt. On peut s'inscrire pour être prévenu de l'ouverture avec le formulaire « Me prévenir de l'ouverture » présent sur les pages du site (par exemple sur {$u('/')}).
- L'annuaire des naturopathes : {$u('/naturopathes')}
- Toutes les questions et articles : {$u('/questions')}
- Qui sommes-nous et charte éditoriale : {$u('/a-propos')}
- Mentions légales : {$u('/mentions-legales')} ; données personnelles sur le site : {$u('/confidentialite-site')} ; dans l'appli : {$u('/confidentialite')}
- Vous êtes naturopathe ? L'appli NaturoVisio aide à préparer les séances, prendre les notes (au cabinet ou en visio, transcription par Mistral avec l'accord du client), rédiger le programme d'hygiène vitale (PHV), suivre les clients et gérer le cabinet ; la fiche praticien sur le site permet d'être trouvé. Présentation : {$u('/praticiens')}
- La naturopathie accompagne l'hygiène de vie (alimentation, sommeil, gestion du stress, activité physique…) ; elle complète le suivi médical, elle ne le remplace pas.

Articles du site (titre : adresse), à proposer quand l'un correspond vraiment à la question :
$articles
TXT;
}

/** Ce que l'assistant sait de l'appli (aide aux praticiens). */
function tchatIaSavoirAppli(): string
{
    $faq = '';
    $d = tchatIaDossierAppli();
    if ($d && is_file($d . '/data/aide-faq.php')) {
        require_once $d . '/data/aide-faq.php';
        $faq = aideFaqTexte();
    }
    return <<<TXT
Tu réponds aux naturopathes qui utilisent l'appli NaturoVisio (bulle « Aide » en bas à droite de l'appli). Tu les aides à se servir de l'appli : où cliquer, ce que veut dire un message, ce qui est compris dans leur formule. Pour une question de naturopathie sur un cas de client, tu rappelles que l'assistant de la Bibliothèque répond à partir de leurs fiches, sources citées.

Comment répondre :
- Appuie-toi sur la FAQ ci-dessous, qui est écrite d'après l'appli elle-même. Donne le chemin exact (menu, onglet, bouton) avec les libellés entre guillemets « », en étapes courtes.
- Si la réponse n'est pas dans la FAQ ou dans le menu ci-dessous, ne devine pas et n'invente aucun bouton : dis que tu transmets à l'équipe, qui répond ici ou par e-mail.
- Pour un problème technique, demande sur quelle page il se produit, ce qui s'affiche exactement (le message) et sur quel appareil et navigateur, puis propose les vérifications de la FAQ.
- Pour l'abonnement, la formule ou une facture de l'abonnement : page « Abonnement », et l'équipe peut aider ; jamais de montant en euros. Les nombres de crédits indiqués sont des valeurs par défaut : le coût réel s'affiche sur chaque bouton.
- La FAQ complète est aussi consultable dans l'appli : menu « Mon compte › Aide ».

Menu de gauche de l'appli :
- Cabinet : Tableau de bord, Agenda, Clients, Consultations, Bibliothèque, Demandes de RDV (formules Pro et Premium).
- Gestion : Facturation, Paiements, Statistiques.
- Mon compte : Ma page publique (Pro et Premium), Modèles de PHV, Paramètres, Abonnement, Aide.

FAQ de l'appli :
$faq
TXT;
}

/** Messages de la discussion, au format de l'API (rôles alternés, commençant et finissant par l'utilisateur). */
function tchatIaHistorique(PDO $db, string $filId): array
{
    $s = $db->prepare("SELECT de, texte FROM (SELECT id, de, texte FROM tchat_messages WHERE fil_id = ? ORDER BY id DESC LIMIT 24) x ORDER BY id");
    $s->execute([$filId]);
    $out = [];
    foreach ($s->fetchAll() as $m) {
        $role = $m['de'] === 'visiteur' ? 'user' : 'assistant';
        $texte = ($m['de'] === 'equipe' ? '[Équipe NaturoVisio] ' : '') . $m['texte'];
        if ($out && end($out)['role'] === $role) {
            $out[count($out) - 1]['content'] .= "\n\n" . $texte;
        } else {
            $out[] = ['role' => $role, 'content' => $texte];
        }
    }
    while ($out && $out[0]['role'] !== 'user') {
        array_shift($out);
    }
    return $out && end($out)['role'] === 'user' ? $out : [];
}

/**
 * Fait répondre l'IA au dernier message du fil. Retourne le texte enregistré,
 * ou null (IA désactivée, équipe en train de répondre, plafond atteint, erreur).
 * $contexte : informations ajoutées pour cette discussion (ex. formule du praticien).
 */
function tchatIaRepondre(PDO $db, array $fil, string $contexte = ''): ?string
{
    $origine = ($fil['origine'] ?? 'site') === 'appli' ? 'appli' : 'site';
    if (!tchatIaDisponible($db, $origine) || !($cfg = tchatIaConfig())) {
        return null;
    }
    if (!empty($fil['equipe_at']) && time() - strtotime($fil['equipe_at']) < TCHAT_IA_RELAIS) {
        return null; // l'équipe a la main
    }
    $n = $db->prepare("SELECT COUNT(*) FROM tchat_messages WHERE fil_id = ? AND de = 'ia'");
    $n->execute([$fil['id']]);
    if ((int) $n->fetchColumn() >= TCHAT_IA_PAR_FIL) {
        return null;
    }
    if ((int) $db->query("SELECT COUNT(*) FROM tchat_messages WHERE de = 'ia' AND created_at > (NOW() - INTERVAL 1 DAY)")->fetchColumn() >= TCHAT_IA_PAR_JOUR) {
        return null;
    }
    $messages = tchatIaHistorique($db, $fil['id']);
    if (!$messages) {
        return null;
    }
    $systeme = tchatIaRegles() . "\n\n" . ($origine === 'appli' ? tchatIaSavoirAppli() : tchatIaSavoirSite());
    $blocs = [['type' => 'text', 'text' => $systeme, 'cacheControl' => ['type' => 'ephemeral']]];
    $qui = 'Personne qui écrit : ' . $fil['prenom'] . ($contexte !== '' ? ' · ' . $contexte : '') . '.';
    $blocs[] = ['type' => 'text', 'text' => $qui];
    try {
        require_once $cfg['dossier'] . '/lib/anthropic/vendor/autoload.php';
        $client = new Anthropic\Client(
            apiKey: $cfg['cle'],
            baseUrl: getenv('TCHAT_IA_BASE') ?: null, // tests : faux serveur
            requestOptions: ['transporter' => new GuzzleHttp\Client(['timeout' => 30, 'connect_timeout' => 8]), 'maxRetries' => 1],
        );
        $rep = $client->beta->messages->create(
            model: $cfg['modele'],
            maxTokens: 1500,
            system: $blocs,
            messages: $messages,
            outputConfig: ['effort' => 'low'],
        );
        if ($rep->stopReason === 'refusal') {
            return null;
        }
        $texte = '';
        foreach ($rep->content as $bloc) {
            if ($bloc->type === 'text') {
                $texte .= $bloc->text;
            }
        }
        // Texte simple dans la bulle : on retire un éventuel Markdown
        $texte = trim(preg_replace(['/\*\*(.+?)\*\*/u', '/^#+\s*/mu', '/\[([^\]]+)\]\((https?:[^)]+)\)/u'], ['$1', '', '$1 : $2'], $texte));
        if ($texte === '') {
            return null;
        }
        $texte = mb_substr($texte, 0, 2000);
        tchatAjouter($db, $fil['id'], 'ia', $texte);
        return $texte;
    } catch (Throwable $e) {
        error_log('Tchat IA : ' . get_class($e) . ' : ' . $e->getMessage());
        return null;
    }
}
