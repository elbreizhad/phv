<?php
/**
 * Questions fréquentes du site public : une page par question (/questions/{slug}).
 * Le HTML des réponses est rédigé ici (balises simples : strong). Jamais de
 * promesse de guérison : la naturopathie reste complémentaire du suivi médical.
 */
function siteCategories(): array
{
    return [
        'digestion' => ['label' => 'Digestion & ventre', 'icon' => '🌿',
            'intro' => 'Ballonnements, reflux, constipation, intestin irritable, candidose, SIBO : comprendre ce qui se passe dans votre ventre et les leviers d\'hygiène de vie qui aident, en complément du suivi médical.'],
        'energie'   => ['label' => 'Fatigue & sommeil', 'icon' => '🌙',
            'intro' => 'Fatigue qui dure, insomnie, réveils nocturnes, carences en fer ou en B12, burn-out : les causes fréquentes et ce que l\'hygiène de vie peut changer.'],
        'stress'    => ['label' => 'Stress, anxiété & humeur', 'icon' => '🍃',
            'intro' => 'Stress chronique, anxiété, crises d\'angoisse, moral en baisse, migraines : des repères concrets pour apaiser le système nerveux, toujours en complément d\'un suivi médical.'],
        'hormones'  => ['label' => 'Hormones & santé féminine', 'icon' => '🌸',
            'intro' => 'SOPK, endométriose, règles douloureuses, SPM, ménopause, thyroïde, fertilité, mycoses et cystites : ce que l\'alimentation et le mode de vie peuvent apporter.'],
        'peau'      => ['label' => 'Peau', 'icon' => '✨',
            'intro' => 'Acné adulte, eczéma, psoriasis, rosacée : la peau reflète souvent la digestion, le stress et l\'alimentation. Les pistes à explorer, sans promesse miracle.'],
        'immunite'  => ['label' => 'Immunité, allergies & inflammation', 'icon' => '🛡️',
            'intro' => 'Infections à répétition, allergies saisonnières, herpès, inflammation chronique, maladies auto-immunes : soutenir son terrain au quotidien.'],
        'metabolisme' => ['label' => 'Poids, glycémie & cœur', 'icon' => '❤️',
            'intro' => 'Insulinorésistance, diabète de type 2, cholestérol, tension, jambes lourdes, perte de poids durable : l\'hygiène de vie au cœur de la prévention.'],
        'articulations' => ['label' => 'Articulations, os & muscles', 'icon' => '🦴',
            'intro' => 'Arthrose, ostéoporose, fibromyalgie, goutte, tendinites : alimentation, mouvement et récupération pour vivre mieux avec ses articulations.'],
        'naturo'    => ['label' => 'La naturopathie, concrètement', 'icon' => '🌱',
            'intro' => 'Ce qu\'est (et n\'est pas) la naturopathie, comment se passe une consultation en visio, les compléments, les cures, les idées reçues.'],
    ];
}

function siteQuestions(): array
{
    return [
        ['slug' => 'ventre-gonfle-apres-repas', 'cat' => 'digestion',
         'q' => 'Pourquoi ai-je le ventre gonflé après presque chaque repas ?',
         'r' => ['Les ballonnements viennent souvent d\'un mélange de facteurs : repas pris trop vite, certains aliments fermentescibles (FODMAP), un déséquilibre du microbiote, du stress qui ralentit la digestion. On regarde ensemble votre assiette, votre rythme et votre mastication, puis on teste des ajustements simples, un à la fois.', 'Des douleurs fortes, du sang dans les selles ou une perte de poids inexpliquée doivent d\'abord être vus par un médecin.']],
        ['slug' => 'syndrome-intestin-irritable-naturopathie', 'cat' => 'digestion',
         'q' => 'J\'ai un syndrome de l\'intestin irritable : la naturopathie peut-elle m\'aider ?',
         'r' => ['Le SII se vit au quotidien, et l\'hygiène de vie y joue un rôle réel : alimentation adaptée (parfois une approche pauvre en FODMAP, encadrée et temporaire), gestion du stress, activité physique douce, régularité des repas. Le rôle du naturopathe est de vous aider à repérer ce qui vous soulage, sans régime d\'exclusion inutile.']],
        ['slug' => 'brulures-estomac-reflux-que-faire', 'cat' => 'digestion',
         'q' => 'Brûlures d\'estomac, reflux : que puis-je changer moi-même ?',
         'r' => ['Horaires du dîner, taille des repas, position après manger, café, alcool, tabac, stress : plusieurs leviers d\'hygiène de vie sont connus pour aider. On les priorise selon votre situation. Si vous prenez un traitement, on n\'y touche pas : c\'est votre médecin qui décide.']],
        ['slug' => 'maladie-de-crohn-rch-naturopathie', 'cat' => 'digestion',
         'q' => 'J\'ai une maladie de Crohn ou une RCH : est-ce compatible avec une naturopathie ?',
         'r' => ['Oui, en <strong>accompagnement</strong> de votre suivi gastro-entérologique, jamais à sa place. On travaille l\'alimentation selon les phases (poussée ou rémission), les éventuelles carences, la fatigue et la gestion du stress, en vérifiant chaque complément avec votre médecin. Le traitement prescrit n\'est jamais arrêté ni modifié.']],
        ['slug' => 'constipation-chronique-que-faire', 'cat' => 'digestion',
         'q' => 'Constipation chronique : au-delà des fibres, qu\'est-ce qui compte ?',
         'r' => ['L\'hydratation, le mouvement, la régularité (aller aux toilettes à heure fixe), la position, le stress et le type de fibres comptent autant que la quantité. Augmenter brutalement les fibres peut même aggraver l\'inconfort : on avance progressivement.']],
        ['slug' => 'fatigue-permanente-meme-apres-une-nuit', 'cat' => 'energie',
         'q' => 'Je suis fatigué(e) en permanence, même après une nuit complète. Pourquoi ?',
         'r' => ['Une fatigue qui dure mérite d\'abord un bilan médical (anémie, thyroïde, carences…). Une fois les causes médicales écartées, on explore la qualité du sommeil, l\'alimentation, la glycémie dans la journée, la charge mentale, l\'activité physique et l\'exposition à la lumière. Souvent, ce sont plusieurs petits déséquilibres cumulés.']],
        ['slug' => 'reveil-3h-du-matin-impossible-de-se-rendormir', 'cat' => 'energie',
         'q' => 'Je me réveille à 3 h du matin et je n\'arrive pas à me rendormir.',
         'r' => ['Les réveils nocturnes sont fréquents en période de stress. On regarde vos soirées (écrans, repas, alcool, activité tardive), votre rythme de lever, la lumière du matin et des techniques de respiration ou de relaxation à utiliser au réveil. Des plantes peuvent être évoquées, en tenant compte de vos traitements éventuels.']],
        ['slug' => 'coup-de-barre-apres-repas-envies-de-sucre', 'cat' => 'energie',
         'q' => 'Coup de barre après le déjeuner, envies de sucre : c\'est normal ?',
         'r' => ['C\'est souvent le signe de repas qui font monter puis chuter la glycémie. La composition de l\'assiette (protéines, fibres, bons gras), l\'ordre des aliments et un peu de marche après le repas peuvent nettement changer l\'après-midi.']],
        ['slug' => 'stress-permanent-par-ou-commencer', 'cat' => 'stress',
         'q' => 'Je suis stressé(e) en permanence : par où commencer ?',
         'r' => ['On commence par ce qui est faisable : respiration (cohérence cardiaque), sommeil, mouvement, pauses réelles dans la journée, alimentation qui soutient le système nerveux. Le stress chronique a un impact sur la digestion, la peau, le sommeil : on regarde l\'ensemble.']],
        ['slug' => 'naturopathie-anxiete-depression-traitement', 'cat' => 'stress',
         'q' => 'La naturopathie peut-elle remplacer mon traitement contre l\'anxiété ou la dépression ?',
         'r' => ['<strong>Non.</strong> Un traitement prescrit ne s\'arrête jamais sans l\'avis de votre médecin. La naturopathie peut accompagner, en complément : hygiène de vie, sommeil, activité physique, alimentation. Si vous traversez une période de détresse, contactez votre médecin ou le <strong>3114</strong> (numéro national de prévention du suicide, 24h/24).']],
        ['slug' => 'decrocher-du-travail-le-soir', 'cat' => 'stress',
         'q' => 'Je n\'arrive pas à décrocher du travail le soir.',
         'r' => ['Créer un « sas » de fin de journée, limiter les notifications, bouger, se coucher à heure régulière : on construit un rituel réaliste, adapté à votre emploi du temps, et on l\'ajuste au fil des séances de suivi.']],
        ['slug' => 'menopause-bouffees-de-chaleur-sommeil', 'cat' => 'hormones',
         'q' => 'Préménopause, ménopause : bouffées de chaleur, sommeil perturbé, prise de poids…',
         'r' => ['C\'est une transition, pas une maladie. Alimentation, activité physique (notamment le renforcement musculaire), gestion du stress et sommeil sont des leviers importants. Certaines plantes ne conviennent pas à tout le monde (antécédents, traitements) : on vérifie toujours avec votre médecin ou gynécologue.']],
        ['slug' => 'regles-douloureuses-spm-endometriose-naturopathie', 'cat' => 'hormones',
         'q' => 'Règles douloureuses, SPM, endométriose : que peut apporter une naturopathe ?',
         'r' => ['En complément du suivi gynécologique : une alimentation à visée anti-inflammatoire, la gestion de la fatigue et du stress, le mouvement adapté. Pour l\'endométriose, l\'accompagnement vise la qualité de vie au quotidien, jamais le diagnostic ni le traitement.']],
        ['slug' => 'hypothyroidie-hashimoto-hygiene-de-vie', 'cat' => 'hormones',
         'q' => 'J\'ai une hypothyroïdie (ou Hashimoto) : y a-t-il des choses à adapter ?',
         'r' => ['Votre traitement reste la base. On peut travailler autour : fatigue, alimentation variée, gestion du stress, prise du traitement à distance de certains aliments ou compléments (fer, calcium…), toujours en cohérence avec votre endocrinologue.']],
        ['slug' => 'naturopathie-grossesse-post-partum', 'cat' => 'hormones',
         'q' => 'Je suis enceinte ou je viens d\'accoucher : est-ce possible de consulter ?',
         'r' => ['Oui, avec une prudence renforcée : de nombreuses plantes et huiles essentielles sont déconseillées pendant la grossesse et l\'allaitement. On se concentre sur l\'alimentation, le sommeil, la récupération et l\'organisation du quotidien, en lien avec votre sage-femme ou votre médecin.']],
        ['slug' => 'acne-eczema-psoriasis-alimentation', 'cat' => 'peau',
         'q' => 'Acné adulte, eczéma, psoriasis : est-ce lié à ce que je mange ?',
         'r' => ['La peau réagit à beaucoup de choses : stress, sommeil, digestion, certains aliments chez certaines personnes, produits utilisés. Plutôt que d\'exclure au hasard, on observe vos déclencheurs et on ajuste progressivement. Le suivi dermatologique reste indispensable.']],
        ['slug' => 'rosacee-stress-alimentation', 'cat' => 'peau',
         'q' => 'Ma rosacée s\'aggrave avec le stress et certains repas.',
         'r' => ['C\'est fréquent : boissons chaudes, alcool, épices, chaleur et stress font partie des déclencheurs classiques. Un carnet simple pendant quelques semaines aide à repérer les vôtres, et on construit des alternatives concrètes.']],
        ['slug' => 'renforcer-immunite-hiver', 'cat' => 'immunite',
         'q' => 'J\'attrape tous les virus de l\'hiver : comment renforcer mon terrain ?',
         'r' => ['Sommeil, alimentation variée et colorée, activité physique, gestion du stress et exposition à la lumière naturelle sont les bases. On regarde aussi d\'éventuelles carences à faire vérifier par votre médecin (vitamine D, fer…).']],
        ['slug' => 'allergies-saisonnieres-que-faire', 'cat' => 'immunite',
         'q' => 'Allergies saisonnières, nez qui coule : que puis-je faire en plus de mon traitement ?',
         'r' => ['Hygiène de l\'environnement (aération, lavage nasal, linge), alimentation, sommeil et gestion du stress peuvent rendre la saison plus confortable. Un asthme ou des signes respiratoires importants relèvent toujours du médecin.']],
        ['slug' => 'douleurs-articulaires-alimentation-anti-inflammatoire', 'cat' => 'immunite',
         'q' => 'Douleurs articulaires, raideurs : l\'alimentation anti-inflammatoire, ça marche ?',
         'r' => ['Une alimentation riche en végétaux, en oméga-3 et pauvre en produits ultra-transformés est associée à moins d\'inflammation de bas grade. Combinée au mouvement adapté et au sommeil, elle peut améliorer le confort. Ce n\'est pas un traitement de l\'arthrose ou de l\'arthrite : c\'est un soutien.']],
        ['slug' => 'qu-est-ce-que-la-naturopathie', 'cat' => 'naturo',
         'q' => 'Qu\'est-ce que la naturopathie, exactement ?',
         'r' => ['Une approche d\'hygiène de vie qui vous considère dans votre globalité : alimentation, sommeil, activité physique, gestion du stress, environnement. Elle ne pose pas de diagnostic, ne prescrit pas de médicament et ne remplace pas la médecine. Elle vous aide à devenir acteur de votre santé au quotidien.']],
        ['slug' => 'consultation-naturopathe-en-visio', 'cat' => 'naturo',
         'q' => 'Une consultation en visio, c\'est vraiment aussi efficace qu\'en cabinet ?',
         'r' => ['L\'essentiel d\'une consultation de naturopathie, c\'est l\'échange : votre histoire, vos habitudes, vos objectifs. La visio le permet très bien, sans trajet ni salle d\'attente, et rend le suivi plus simple à caser dans votre semaine.']],
        ['slug' => 'combien-de-seances-de-naturopathie', 'cat' => 'naturo',
         'q' => 'Combien de séances faut-il prévoir ?',
         'r' => ['En général, une première séance puis un ou deux suivis espacés de 4 à 6 semaines, le temps de mettre en place les changements et de les ajuster. Vous restez libre du rythme : rien n\'est imposé.']],
        ['slug' => 'naturopathie-remboursement-mutuelle', 'cat' => 'naturo',
         'q' => 'Est-ce remboursé ?',
         'r' => ['Pas par l\'Assurance maladie. Certaines mutuelles prennent en charge une partie des séances de médecines douces : renseignez-vous auprès de la vôtre. Une facture vous est remise après chaque séance.']],
        ['slug' => 'naturopathie-complements-alimentaires', 'cat' => 'naturo',
         'q' => 'Vais-je devoir prendre plein de compléments ?',
         'r' => ['Non. La priorité, ce sont les habitudes de vie. Si une plante ou un complément peut être utile, il est proposé avec parcimonie, en vérifiant les contre-indications et les interactions avec vos traitements.']],
    ];
}

/**
 * Toutes les questions : les courtes ci-dessus, complétées ou remplacées
 * (même slug) par les articles longs de data/articles/*.php.
 *
 * Format d'un article long :
 *   slug, cat, q (titre H1), title (balise title, optionnel), description (meta),
 *   r          => [réponse courte, 40 à 70 mots : extrait pour Google],
 *   sections   => [['h' => sous-titre, 'p' => [paragraphes], 'ul' => [puces]], ...],
 *   consulter  => [signes qui doivent amener à consulter un médecin],
 *   faq        => [['q' => ..., 'r' => ...], ...],
 *   liens      => [slugs d'articles proches], maj => 'AAAA-MM-JJ'.
 * HTML autorisé dans les textes : <strong>, <em>.
 */
function siteToutesQuestions(): array
{
    static $tout = null;
    if ($tout !== null) {
        return $tout;
    }
    $parSlug = [];
    foreach (siteQuestions() as $q) {
        $parSlug[$q['slug']] = $q;
    }
    foreach (glob(__DIR__ . '/articles/*.php') ?: [] as $fichier) {
        foreach ((array) (require $fichier) as $a) {
            if (!empty($a['slug']) && !empty($a['q']) && isset(siteCategories()[$a['cat'] ?? ''])) {
                $parSlug[$a['slug']] = $a;
            }
        }
    }
    return $tout = array_values($parSlug);
}

function siteQuestionBySlug(string $slug): ?array
{
    foreach (siteToutesQuestions() as $q) {
        if ($q['slug'] === $slug) {
            return $q;
        }
    }
    return null;
}

function questionsDeCategorie(string $cat): array
{
    return array_values(array_filter(siteToutesQuestions(), fn($q) => $q['cat'] === $cat));
}

/** Nombre de mots d'un article (réponse, sections, FAQ). */
function questionNbMots(array $q): int
{
    $t = implode(' ', $q['r'] ?? []);
    foreach ($q['sections'] ?? [] as $s) {
        $t .= ' ' . ($s['h'] ?? '') . ' ' . implode(' ', $s['p'] ?? []) . ' ' . implode(' ', $s['ul'] ?? []) . ' ' . implode(' ', $s['p2'] ?? []);
    }
    $t .= ' ' . implode(' ', $q['consulter'] ?? []);
    foreach ($q['faq'] ?? [] as $f) {
        $t .= ' ' . $f['q'] . ' ' . $f['r'];
    }
    return str_word_count(strip_tags($t), 0, 'àâäéèêëîïôöùûüÿçœæÀÂÉÈÊËÎÏÔÖÙÛÜŸÇŒÆ\'’-');
}
