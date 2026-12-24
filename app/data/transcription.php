<?php
/**
 * Transcription de la séance par le serveur (Mistral Voxtral, formules Pro et Premium).
 *
 * L'écran de la praticienne envoie de courts morceaux audio (WAV 16 kHz,
 * passages de parole seulement), un par piste : « naturo » (son micro),
 * « cliente » (le son reçu par la visio) ou « salle » (séance en cabinet).
 * Le serveur les transmet à Voxtral et renvoie le texte horodaté ; l'écran
 * remet les deux voix dans l'ordre du dialogue.
 *
 * - Accord de la cliente obligatoire (le même que pour la transcription).
 * - Rien n'est stocké sur notre serveur : le fichier temporaire de PHP est
 *   supprimé à la fin de la requête ; seul le texte rejoint les notes.
 * - Clé Mistral dans config/ia.php (Administration > IA), jamais dans Git.
 */
require_once __DIR__ . '/ia.php';

const VOX_API = 'https://api.mistral.ai/v1/audio/transcriptions';

/** Modèles de transcription : id => [libellé, prix $ par minute d'audio, description] */
function voxModeles(): array
{
    return [
        'voxtral-mini-transcribe-3'  => ['Voxtral Mini Transcribe 3', 0.0035, 'Rapide et très économique. Conseillé.'],
        'voxtral-small-transcribe-3' => ['Voxtral Small Transcribe 3', 0.004, 'Un peu plus précis sur les mots difficiles, à peine plus cher.'],
    ];
}

/** Fournisseurs de transcription proposés dans Administration > IA. */
function voxFournisseurs(): array
{
    return [
        'navigateur' => "Navigateur (gratuit) : dépend de l'appareil de chacun (réglages Dictée sur iPhone, micro partagé avec la visio…)",
        'voxtral'    => 'Mistral Voxtral (serveur) : rien à régler chez le client, voix séparées, meilleure qualité, payant à la minute',
    ];
}

function voxCle(): ?string
{
    $cle = trim((string)(iaConfig()['cle_mistral'] ?? ''));
    return $cle !== '' ? $cle : null;
}

function voxCleMasquee(): string
{
    $cle = voxCle();
    return $cle === null ? '' : substr($cle, 0, 4) . '…' . substr($cle, -4);
}

/** La transcription par Voxtral est-elle réglée (fournisseur choisi + clé) ? */
function voxActif(): bool
{
    $cfg = iaConfig();
    return $cfg['active'] && $cfg['transcription'] === 'voxtral' && voxCle() !== null && function_exists('curl_init');
}

/** Le praticien peut-il utiliser Voxtral ? (réglé, et Pro, Premium ou administrateur) */
function voxAcces(int $userId): bool
{
    require_once __DIR__ . '/formules.php';
    return voxActif() && formuleAuMoins($userId, 'pro');
}

/** Minutes d'audio transcrites ce mois-ci (secondes stockées dans tokens_entree). */
function voxMinutesMois(int $userId): float
{
    try {
        $st = getDB()->prepare("SELECT COALESCE(SUM(tokens_entree), 0) FROM ia_journal WHERE user_id = ? AND usage_type = 'transcription' AND statut = 'ok' AND created_at >= ?");
        $st->execute([$userId, date('Y-m-01 00:00:00')]);
        return (int)$st->fetchColumn() / 60;
    } catch (PDOException $e) {
        return 0.0;
    }
}

/** Vocabulaire transmis à Voxtral pour bien écrire les mots du métier (plantes, compléments, médicaments, produits). */
function voxVocabulaire(PDO $db, int $userId): array
{
    $mots = ['naturopathie', 'naturopathe', 'PHV', 'hygiène de vie', 'micronutrition', 'gemmothérapie', 'phytothérapie', 'aromathérapie',
        'magnésium', 'oméga-3', 'probiotiques', 'desmodium', 'harpagophytum', 'rhodiola', 'ashwagandha', 'millepertuis', 'reine-des-prés',
        'curcuma', 'ginkgo', 'mélatonine', 'Levothyrox', 'Kardegic', 'cohérence cardiaque', 'SII', 'SIBO', 'Hashimoto', 'candidose'];
    foreach (iaMedicamentsCourants() as $m) {
        $mots[] = $m;
    }
    try {
        $st = $db->prepare("SELECT nom, laboratoire FROM produits WHERE user_id = ? AND actif = 1 ORDER BY nom LIMIT 60");
        $st->execute([$userId]);
        foreach ($st->fetchAll() as $p) {
            $mots[] = $p['nom'];
            if ($p['laboratoire']) {
                $mots[] = $p['laboratoire'];
            }
        }
    } catch (PDOException $e) {
    }
    $propres = [];
    foreach ($mots as $m) {
        $m = trim(preg_replace('/\s+/u', ' ', (string)$m));
        if ($m !== '' && mb_strlen($m) <= 40) {
            $propres[mb_strtolower($m)] = $m;
        }
    }
    return array_slice(array_values($propres), 0, 100);
}

/**
 * Durée d'un WAV PCM 16 bits (en secondes), après vérification de l'en-tête.
 * @throws RuntimeException
 */
function voxDureeWav(string $chemin): float
{
    $h = @file_get_contents($chemin, false, null, 0, 44);
    if ($h === false || strlen($h) < 44 || substr($h, 0, 4) !== 'RIFF' || substr($h, 8, 4) !== 'WAVE' || substr($h, 12, 4) !== 'fmt ') {
        throw new RuntimeException('Morceau audio illisible.');
    }
    $f = unpack('vformat/vcanaux/Vtaux/Voctets', substr($h, 20, 12));
    if ($f['format'] !== 1 || $f['canaux'] < 1 || $f['taux'] < 8000 || $f['octets'] < 1) {
        throw new RuntimeException('Format audio non pris en charge.');
    }
    return max(0, filesize($chemin) - 44) / $f['octets'];
}

/**
 * Transcrit un morceau. @return array ['segments' => [['texte','debut','fin'], …], 'modele' => …]
 * @throws RuntimeException message lisible par la praticienne
 */
function voxTranscrire(PDO $db, int $userId, ?int $consultId, string $chemin, float $duree): array
{
    $cfg = iaConfig();
    $plafond = (int)($cfg['plafond_minutes'] ?? 0);
    if (!isAdmin() && $plafond > 0 && voxMinutesMois($userId) >= $plafond) {
        throw new RuntimeException("Plafond mensuel de transcription atteint ($plafond min). Il se renouvelle le 1er du mois.");
    }
    iaSeancePossible($db, $userId, $consultId);
    $modele = $cfg['modele_transcription'];
    $audio = (string)file_get_contents($chemin);
    $champs = [['model', $modele], ['language', 'fr'], ['timestamp_granularities', 'segment']];
    // vocabulaire du métier : un champ « context_bias » par mot (champ répétable)
    $avecVocab = $champs;
    foreach (voxVocabulaire($db, $userId) as $mot) {
        $avecVocab[] = ['context_bias', $mot];
    }
    $statut = 'erreur';
    try {
        $rep = voxRequete($avecVocab, $audio);
        if ($rep['code'] === 422 || $rep['code'] === 400) {
            // vocabulaire refusé : on réessaie sans
            $rep = voxRequete($champs, $audio);
        }
        if ($rep['code'] === 401 || $rep['code'] === 403) {
            throw new RuntimeException('Clé Mistral refusée : vérifiez-la dans Administration > IA.');
        }
        if ($rep['code'] === 429) {
            $statut = 'limite';
            throw new RuntimeException('Trop de demandes de transcription : un morceau a été sauté.');
        }
        if ($rep['code'] < 200 || $rep['code'] >= 300) {
            throw new RuntimeException('Service de transcription indisponible (erreur ' . $rep['code'] . ').');
        }
        $json = json_decode($rep['corps'], true);
        if (!is_array($json)) {
            throw new RuntimeException('Réponse de transcription illisible.');
        }
        $segments = [];
        foreach ((array)($json['segments'] ?? []) as $s) {
            $t = trim((string)($s['text'] ?? ''));
            if ($t !== '') {
                $segments[] = ['texte' => mb_substr($t, 0, 2000), 'debut' => (float)($s['start'] ?? 0), 'fin' => (float)($s['end'] ?? 0)];
            }
        }
        if (!$segments && trim((string)($json['text'] ?? '')) !== '') {
            $segments[] = ['texte' => mb_substr(trim((string)$json['text']), 0, 2000), 'debut' => 0.0, 'fin' => $duree];
        }
        $duree = (float)($json['usage']['prompt_audio_seconds'] ?? $duree);
        $statut = 'ok';
        iaQuotaSeance($db, $userId, $consultId);
        return ['segments' => $segments, 'modele' => (string)($json['model'] ?? $modele)];
    } finally {
        try {
            $db->prepare("INSERT INTO ia_journal (user_id, consultation_id, usage_type, modele, tokens_entree, tokens_sortie, statut) VALUES (?, ?, 'transcription', ?, ?, 0, ?)")
                ->execute([$userId, $consultId, $modele, (int)ceil($duree), $statut]);
        } catch (PDOException $e) {
        }
    }
}

/**
 * Envoi multipart construit à la main (PHP ne sait pas répéter un même nom de champ).
 * $champs = [[nom, valeur], …] ; $audio = contenu WAV.
 * @return array ['code' => int, 'corps' => string] @throws RuntimeException
 */
function voxRequete(array $champs, string $audio): array
{
    $limite = '----phv' . bin2hex(random_bytes(12));
    $corps = '';
    foreach ($champs as [$nom, $valeur]) {
        $valeur = str_replace(["\r", "\n"], ' ', (string)$valeur);
        $corps .= "--$limite\r\nContent-Disposition: form-data; name=\"$nom\"\r\n\r\n$valeur\r\n";
    }
    $corps .= "--$limite\r\nContent-Disposition: form-data; name=\"file\"; filename=\"morceau.wav\"\r\nContent-Type: audio/wav\r\n\r\n" . $audio . "\r\n--$limite--\r\n";
    $ch = curl_init(VOX_API);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $corps,
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . voxCle(), 'Accept: application/json', 'Content-Type: multipart/form-data; boundary=' . $limite],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 60,
    ]);
    $corps = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    if ($corps === false) {
        throw new RuntimeException('Impossible de joindre le service de transcription' . ($err ? ' (' . $err . ')' : '') . '.');
    }
    return ['code' => $code, 'corps' => (string)$corps];
}

/** Teste une clé Mistral (liste des modèles, sans rien transcrire ni facturer). @throws RuntimeException */
function voxTesterCle(string $cle): string
{
    if (!function_exists('curl_init')) {
        throw new RuntimeException("L'extension PHP curl est absente sur le serveur.");
    }
    $ch = curl_init('https://api.mistral.ai/v1/models');
    curl_setopt_array($ch, [
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $cle, 'Accept: application/json'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 20,
    ]);
    $corps = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($corps === false) {
        throw new RuntimeException('Mistral injoignable depuis le serveur.');
    }
    if ($code === 401 || $code === 403) {
        throw new RuntimeException('Clé Mistral refusée.');
    }
    if ($code !== 200) {
        throw new RuntimeException('Réponse inattendue de Mistral (erreur ' . $code . ').');
    }
    $ids = array_column((array)(json_decode((string)$corps, true)['data'] ?? []), 'id');
    $modele = iaConfig()['modele_transcription'];
    return 'Clé Mistral valide' . ($ids && !in_array($modele, $ids, true) ? ' (attention : le modèle « ' . $modele . ' » n\'apparaît pas dans la liste de votre compte).' : '.');
}
