<?php
/**
 * Envoi des e-mails de l'appli (bienvenue, mot de passe oublié, confirmation
 * de rendez-vous…).
 *
 * Deux façons d'envoyer, au choix dans Administration > E-mails :
 *  - « mail » : la fonction mail() de l'hébergement (rien à configurer, mais
 *    les messages arrivent plus souvent en indésirables) ;
 *  - « brevo » : l'API de Brevo (ex-Sendinblue), plus fiable ; la clé API
 *    reste sur le serveur, dans config/email.php (jamais dans Git).
 *
 * Les messages écrits au nom d'un praticien partent de l'adresse de
 * l'appli, avec son nom (« Prénom Nom via NaturoVisio ») et son adresse en
 * « répondre à » : la cliente lui répond directement.
 */

function emailReglagesDefaut(): array
{
    return [
        'transport'      => 'mail',   // mail | brevo
        'brevo_cle'      => '',
        'expediteur'     => '',       // adresse d'envoi (ex. bonjour@naturovisio.fr)
        'nom_expediteur' => 'NaturoVisio',
        'repondre_a'     => '',
        'admin_notif'    => '',       // reçoit les avis d'inscription
        'cron_cle'       => '',       // clé de l'adresse des envois automatiques (tâche planifiée)
    ];
}

function emailConfig(bool $relire = false): array
{
    static $cache = null;
    if ($cache !== null && !$relire) {
        return $cache;
    }
    $cfg = emailReglagesDefaut();
    $fichier = __DIR__ . '/../config/email.php';
    if (is_file($fichier)) {
        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($fichier, true);
        }
        $lu = (static fn() => include $fichier)();
        if (is_array($lu)) {
            $cfg = array_merge($cfg, array_intersect_key($lu, $cfg));
        }
    }
    $cfg['transport'] = $cfg['transport'] === 'brevo' ? 'brevo' : 'mail';
    foreach (['expediteur', 'repondre_a', 'admin_notif'] as $k) {
        $cfg[$k] = emailAdresseValide((string)$cfg[$k]) ? (string)$cfg[$k] : '';
    }
    $cfg['nom_expediteur'] = emailSansSautDeLigne((string)$cfg['nom_expediteur']) ?: 'NaturoVisio';
    $cfg['brevo_cle'] = trim((string)$cfg['brevo_cle']);
    return $cache = $cfg;
}

function emailEnregistrerConfig(array $cfg): void
{
    $cfg = array_merge(emailReglagesDefaut(), array_intersect_key($cfg, emailReglagesDefaut()));
    $dossier = __DIR__ . '/../config';
    $fichier = $dossier . '/email.php';
    $contenu = "<?php\n// Réglages d'envoi des e-mails (Administration > E-mails). Ne jamais mettre ce fichier dans Git.\nreturn " . var_export($cfg, true) . ";\n";
    $tmp = $dossier . '/email.php.tmp' . bin2hex(random_bytes(4));
    if (!is_writable($dossier) || file_put_contents($tmp, $contenu, LOCK_EX) === false || !rename($tmp, $fichier)) {
        @unlink($tmp);
        throw new RuntimeException("Impossible d'écrire config/email.php sur le serveur (droits du dossier config/).");
    }
    @chmod($fichier, 0640);
    emailConfig(true);
}

function emailAdresseValide(string $adresse): bool
{
    return $adresse !== '' && strlen($adresse) <= 190 && filter_var($adresse, FILTER_VALIDATE_EMAIL) !== false
        && !preg_match('/[\r\n]/', $adresse);
}

/** Retire les retours à la ligne (en-têtes : pas d'injection possible). */
function emailSansSautDeLigne(string $texte): string
{
    return trim(preg_replace('/[\r\n\t]+/', ' ', $texte));
}

/** L'envoi est-il configuré ? */
function emailPret(): bool
{
    $c = emailConfig();
    return $c['expediteur'] !== '' && ($c['transport'] === 'mail' || $c['brevo_cle'] !== '');
}

/**
 * Gabarit HTML simple. Les paragraphes sont du TEXTE (échappé ici) ; un
 * paragraphe peut être ['html' => '...'] pour du contenu déjà sûr.
 */
function emailGabarit(string $titre, array $paragraphes, ?array $bouton = null, string $pied = ''): string
{
    $h = static fn($t) => htmlspecialchars((string)$t, ENT_QUOTES, 'UTF-8');
    $corps = '';
    foreach ($paragraphes as $p) {
        $contenu = is_array($p) ? (string)($p['html'] ?? '') : nl2br($h($p));
        $corps .= '<p style="margin:0 0 14px;line-height:1.55">' . $contenu . '</p>';
    }
    if ($bouton && !empty($bouton['url']) && preg_match('#^https?://#', (string)$bouton['url'])) {
        $corps .= '<p style="margin:22px 0"><a href="' . $h($bouton['url']) . '" style="display:inline-block;background:#4a6741;color:#ffffff;text-decoration:none;padding:12px 22px;border-radius:8px;font-weight:600">'
            . $h($bouton['texte'] ?? 'Ouvrir') . '</a></p>'
            . '<p style="margin:0 0 14px;font-size:13px;color:#6b7280;line-height:1.5">Si le bouton ne fonctionne pas, copiez ce lien :<br><span style="word-break:break-all">' . $h($bouton['url']) . '</span></p>';
    }
    $pied = $pied !== '' ? $h($pied) : 'Message envoyé par ' . $h(emailConfig()['nom_expediteur']) . '.';
    return '<!DOCTYPE html><html lang="fr"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . $h($titre) . '</title></head>'
        . '<body style="margin:0;padding:0;background:#f4f2ec;font-family:-apple-system,Segoe UI,Roboto,Helvetica,Arial,sans-serif;color:#1f2a1c">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f4f2ec;padding:24px 12px"><tr><td align="center">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#ffffff;border-radius:12px;padding:28px">'
        . '<tr><td><div style="font-size:13px;letter-spacing:.04em;color:#4a6741;font-weight:700;margin-bottom:10px">' . $h(APP_NAME) . '</div>'
        . '<h1 style="font-size:20px;margin:0 0 18px;color:#1f2a1c">' . $h($titre) . '</h1>' . $corps . '</td></tr></table>'
        . '<p style="font-size:12px;color:#7a8370;margin:14px 0 0">' . $pied . '</p>'
        . '</td></tr></table></body></html>';
}

/** Version texte d'un message HTML (pour les messageries qui l'affichent). */
function emailTexteBrut(string $html): string
{
    $t = preg_replace('#<br\s*/?>#i', "\n", $html);
    $t = preg_replace('#</(p|h1|div|tr)>#i', "\n\n", $t);
    $t = html_entity_decode(strip_tags($t), ENT_QUOTES, 'UTF-8');
    return trim(preg_replace("/\n{3,}/", "\n\n", preg_replace('/[ \t]+/', ' ', $t)));
}

/**
 * Envoie un e-mail. $options : nom_destinataire, repondre_a, nom_expediteur.
 * Ne lève pas d'exception : renvoie true si le message a été accepté pour
 * l'envoi. Le contenu n'est jamais journalisé (il peut concerner la santé).
 */
function emailEnvoyer(string $a, string $sujet, string $html, array $options = []): bool
{
    $c = emailConfig();
    if (!emailPret() || !emailAdresseValide($a)) {
        return false;
    }
    $sujet = emailSansSautDeLigne($sujet);
    $nomExp = emailSansSautDeLigne((string)($options['nom_expediteur'] ?? '')) ?: $c['nom_expediteur'];
    $repondre = (string)($options['repondre_a'] ?? '');
    $repondre = emailAdresseValide($repondre) ? $repondre : $c['repondre_a'];
    $nomDest = emailSansSautDeLigne((string)($options['nom_destinataire'] ?? ''));
    $texte = emailTexteBrut($html);

    if ($c['transport'] === 'brevo') {
        $donnees = [
            'sender' => ['email' => $c['expediteur'], 'name' => mb_substr($nomExp, 0, 70)],
            'to' => [array_filter(['email' => $a, 'name' => $nomDest])],
            'subject' => $sujet,
            'htmlContent' => $html,
            'textContent' => $texte,
        ];
        if ($repondre !== '') {
            $donnees['replyTo'] = ['email' => $repondre];
        }
        $ch = curl_init('https://api.brevo.com/v3/smtp/email');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_HTTPHEADER => ['api-key: ' . $c['brevo_cle'], 'Content-Type: application/json', 'Accept: application/json'],
            CURLOPT_POSTFIELDS => json_encode($donnees, JSON_UNESCAPED_UNICODE),
        ]);
        $rep = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($code >= 200 && $code < 300) {
            return true;
        }
        $msg = is_string($rep) ? (json_decode($rep, true)['message'] ?? '') : '';
        error_log('E-mail (Brevo) refusé : HTTP ' . $code . ($msg !== '' ? ' - ' . mb_substr((string)$msg, 0, 200) : ''));
        return false;
    }

    // mail() de l'hébergement : message en deux parties (texte + HTML)
    $limite = 'nv' . bin2hex(random_bytes(12));
    $encNom = static fn(string $n) => '=?UTF-8?B?' . base64_encode($n) . '?=';
    $entetes = [
        'MIME-Version: 1.0',
        'From: ' . $encNom($nomExp) . ' <' . $c['expediteur'] . '>',
        'Content-Type: multipart/alternative; boundary="' . $limite . '"',
    ];
    if ($repondre !== '') {
        $entetes[] = 'Reply-To: ' . $repondre;
    }
    $corps = "--$limite\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
        . chunk_split(base64_encode($texte))
        . "--$limite\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
        . chunk_split(base64_encode($html))
        . "--$limite--\r\n";
    $dest = $nomDest !== '' ? $encNom($nomDest) . ' <' . $a . '>' : $a;
    $ok = @mail($dest, $encNom($sujet), $corps, implode("\r\n", $entetes), '-f' . $c['expediteur']);
    if (!$ok) {
        error_log('E-mail (mail()) non accepté par le serveur.');
    }
    return $ok;
}

/** Avis à l'administration (inscriptions…), si une adresse est réglée. */
function emailAvisAdmin(string $sujet, array $paragraphes): void
{
    $a = emailConfig()['admin_notif'];
    if ($a !== '') {
        emailEnvoyer($a, $sujet, emailGabarit($sujet, $paragraphes));
    }
}
