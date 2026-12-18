<?php
/**
 * Mots de tous les jours qui évoquent chaque fiche pathologie, pour les
 * suggestions de fiches (notes de séance, transcription, questionnaire).
 * Écrits sans accents, en minuscules ; ce sont des débuts de mots :
 * « ballonn » trouve « ballonné », « ballonnements »…
 * Clé = nom exact de la fiche (data/fiches-pathologies.php).
 */
function fichesLexique(): array
{
    return [
        'Candidose buccale' => ['muguet', 'langue blanche', 'plaques blanches', 'candid'],
        'Gingivite' => ['gencive', 'saigne des gencives', 'gingiv', 'parodont'],
        'RGO - Reflux Gastro-Oesophagien' => ['reflux', 'remontee', 'remonte', 'aigreur', 'brulure d estomac', 'brulures d estomac', 'regurgit', 'rgo', 'acidite'],
        'Gastrite chronique' => ['gastrite', 'mal a l estomac', 'crampe d estomac', 'crampes d estomac', 'brulure d estomac', 'estomac', 'nausee', 'helicobacter', 'ipp', 'inexium', 'omeprazole'],
        "SII - Syndrome de l'Intestin Irritable" => ['ballonn', 'ventre gonfle', 'gonflee', 'mal au ventre', 'douleurs au ventre', 'spasme', 'colon irritable', 'intestin irritable', 'colopathie', 'alternance', 'gaz', 'sii'],
        'Maladie de Crohn' => ['crohn', 'rch', 'rectocolite', 'mici', 'sang dans les selles'],
        'Constipation chronique' => ['constip', 'transit lent', 'selles dures', 'va pas a la selle', 'pas a la selle', 'laxatif'],
        'Mycose vaginale' => ['mycose', 'pertes blanches', 'demangeaison intime', 'demangeaisons intimes', 'candidose vaginale'],
        'Cystite / Infection urinaire' => ['cystite', 'infection urinaire', 'infections urinaires', 'brule en urinant', 'brulure en urinant', 'envie d uriner', 'envies d uriner'],
        'Hypothyroïdie' => ['hypothyr', 'thyroid', 'levothyrox', 'tsh', 'frileu', 'toujours froid', 'prise de poids', 'cheveux qui tombent', 'perte de cheveux'],
        'Eczéma' => ['eczema', 'peau seche', 'plaques qui grattent', 'ca gratte', 'demange', 'dermatite', 'atopi'],
        'Arthrose' => ['arthrose', 'douleurs articulaires', 'mal aux genoux', 'mal au genou', 'hanche', 'raideur', 'articulation', 'derouill'],
        "Fatigue surrénalienne / Épuisement de l'axe du stress" => ['epuis', 'burn', 'surmen', 'debordee', 'charge mentale', 'coup de pompe', 'coups de pompe', 'stress', 'a bout', 'plus d energie', 'fatigu'],
        'Thyroïdite de Hashimoto' => ['hashimoto', 'anticorps', 'thyroidite', 'thyroid'],
        'Maladie de Basedow (hyperthyroïdie auto-immune)' => ['basedow', 'hyperthyr', 'palpitation', 'amaigr', 'perd du poids'],
        'Endométriose et adénomyose' => ['endometri', 'adenomyose', 'regles douloureuses', 'douleurs pendant les regles', 'mal pendant les regles', 'regles abondantes', 'dysmenorrh'],
        'Maladies cardiovasculaires : athérosclérose, infarctus, AVC' => ['cholesterol', 'tension', 'hypertension', 'infarctus', 'avc', 'statine', 'atherosclerose', 'triglycerid'],
        'Inflammation chronique de bas grade' => ['inflamm', 'douleurs diffuses', 'crp', 'mal partout', 'courbatur'],
        'Allergies alimentaires' => ['allergi', 'urticaire', 'oedeme', 'reaction quand je mange'],
        'Maladie cœliaque' => ['coeliaq', 'celiaq', 'sans gluten', 'gluten'],
        'Intolérances alimentaires (FODMAP, histamine, hypersensibilité retardée)' => ['intoleran', 'lactose', 'fodmap', 'histamin', 'supporte pas', 'supporte plus', 'gluten', 'ballonn'],
        'Asthme' => ['asthme', 'asthmatique', 'essouffl', 'sifflement', 'ventoline', 'inhalateur', 'oppression'],
        'Bronchite et infections respiratoires récidivantes (ORL)' => ['bronchite', 'rhume', 'sinusite', 'otite', 'angine', 'toux', 'tousse', 'tombe malade', 'tout le temps malade', 'nez bouche', 'orl'],
        'Accompagnement naturopathique en oncologie' => ['cancer', 'tumeur', 'oncolog', 'remission'],
        'Accompagnement naturopathique de la grossesse' => ['enceinte', 'grossesse', 'semaines d amenorrhee', 'nausees de grossesse'],
        'Diabète (type 1, type 2, gestationnel et pré-diabète)' => ['diabet', 'glycemie', 'insuline', 'metformine', 'hemoglobine glyquee', 'hba1c', 'prediabet'],
        'Exposition aux perturbateurs endocriniens' => ['perturbateur', 'plastique', 'cosmetique', 'pesticide', 'bisphenol'],
        'Préménopause et périménopause' => ['menopaus', 'premenopaus', 'perimenopaus', 'bouffee', 'sueurs nocturnes', 'regles irreguli', 'cycles irreguli', 'irreguli', 'chaleur', 'secheresse vaginale'],
        'Troubles anxieux : TAG, trouble panique, phobies et TOC' => ['angoiss', 'anxi', 'panique', 'phobie', 'toc', 'boule au ventre', 'boule dans la gorge', 'oppression', 'rumin', 'inquiet'],
        "Troubles de l'humeur : dépression et troubles bipolaires" => ['deprim', 'depression', 'triste', 'moral', 'pleure', 'bipolaire', 'antidepresseur', 'envie de rien', 'plus envie'],
        'Troubles de la personnalité' => ['trouble de la personnalite', 'borderline'],
        'Accompagnement des personnes addictes' => ['tabac', 'fume', 'cigarette', 'alcool', 'cannabis', 'addict', 'sevrage', 'arreter de fumer'],
        'Maladies neurodégénératives : Alzheimer, Parkinson et SLA' => ['alzheimer', 'parkinson', 'sla', 'perte de memoire', 'troubles de la memoire'],
        'Troubles du sommeil et fatigue chronique' => ['dors mal', 'dort mal', 'dormir', 'sommeil', 'insomn', 'reveil', 'me reveille', 'endorm', 'nuit blanche', 'nuits', 'fatigu', 'crevee', 'epuis'],
        'Troubles de la fertilité, contraception et syndrome post-pilule' => ['fertilit', 'tomber enceinte', 'avoir un bebe', 'essai bebe', 'essais bebe', 'pilule', 'sterilet', 'contracep', 'pma', 'fiv', 'ovul'],
        'Fibromes utérins, kystes ovariens et SMOP' => ['fibrome', 'kyste', 'sopk', 'smop', 'ovaires polykyst', 'polykyst'],
        'Santé des seins : mastodynie, seins fibrokystiques et hyperprolactinémie' => ['seins douloureux', 'mal aux seins', 'seins', 'mastodyn', 'prolactin'],
        'Libido, périnée et santé sexuelle féminine' => ['libido', 'perinee', 'fuites urinaires', 'fuite urinaire', 'secheresse vaginale', 'rapports douloureux', 'baisse de desir', 'manque de desir', 'plus de desir'],
        'Dysbiose intestinale : candidose digestive et SIBO' => ['dysbiose', 'sibo', 'candidose', 'antibiotique', 'envie de sucre', 'envies de sucre', 'ballonn', 'flore'],
        'Acné' => ['acne', 'bouton', 'peau grasse', 'points noirs'],
        'Rosacée' => ['rosacee', 'couperose', 'rougeurs', 'visage rouge'],
        'Psoriasis' => ['psoriasis', 'plaques', 'squame'],
        'Pathologies ostéo-articulaires : ostéoporose, arthrites inflammatoires, goutte et troubles musculo-tendineux' => ['osteopor', 'goutte', 'tendin', 'arthrite', 'polyarthrite', 'mal au dos', 'lombalg', 'sciatique', 'crampe'],
        'Accompagnement des effets secondaires des traitements oncologiques' => ['chimio', 'radiotherap', 'hormonotherap', 'radiotherapie', 'tamoxifene'],
        'Post-partum : maux courants, allaitement, baby blues et dépression post-partum' => ['accouch', 'allait', 'post partum', 'baby blues', 'jeune maman', 'naissance'],
        'Accompagnement naturopathique du nourrisson et du jeune enfant' => ['nourrisson', 'mon bebe', 'notre bebe', 'mon fils', 'ma fille', 'mon enfant', 'les enfants'],
        'Accompagnement naturopathique des personnes âgées' => ['personne agee', 'maison de retraite', 'ehpad', 'mes petits enfants'],
        'Pancréatite' => ['pancrea'],
        'Lithiases biliaires' => ['calculs biliaires', 'calcul biliaire', 'calculs dans la vesicule', 'vesicule', 'colique hepatique', 'biliaire'],
        'Hernie hiatale' => ['hernie', 'hiatale'],
        'Glossite' => ['langue douloureuse', 'langue rouge', 'glossite', 'langue qui brule'],
        'Fibrillation auriculaire' => ['fibrillation', 'arythmie', 'palpitation', 'coeur qui bat', 'anticoagul', 'eliquis', 'xarelto'],
        'NASH (stéatose hépatique non alcoolique) et syndrome métabolique' => ['foie gras', 'steatose', 'transaminase', 'surpoids', 'tour de taille', 'syndrome metabolique'],
        'Insuffisance et surcharge hépatique' => ['foie', 'bouche pateuse', 'digere mal le gras', 'digere pas le gras', 'nausee', 'hepatique'],
    ];
}
