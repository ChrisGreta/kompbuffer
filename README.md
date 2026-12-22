# Base tampon RNCP — projet PHP

Base de travail qui reçoit l'export officiel du RNCP, le référentiel REAC du titre,
et les relie. Aucun cadre applicatif, aucune dépendance Composer.

## 1. Installation

    cp config.example.php config.php     # renseigner la base
    php bin/rncp.php install             # crée la base et les objets absents
    php bin/rncp.php check               # contrôle de conformité

L'installateur lit les tables attendues dans les scripts du dossier schema, les compare
à information_schema, et n'applique un script que si quelque chose manque. Les scripts
n'utilisent que des CREATE TABLE IF NOT EXISTS : relancer install est sans effet.
Les erreurs de doublon d'objet (code 1050, 1060, 1061) sont tolérées pour que le
correctif 003 puisse être rejoué.

### En cas de base partiellement installée

Si le backoffice affiche « base incomplète », ou si le nombre de tables est inférieur au
nombre attendu (36), c'est que le schéma n'a pas été appliqué en entier. Ne jamais importer
les fichiers .sql à la main dans phpMyAdmin : le premier échec interrompt la suite.
Utiliser l'installateur, qui découpe les scripts, ignore les objets déjà présents et signale
les manquants :

    php bin/rncp.php install

ou, sans accès SSH, ouvrir public/install.php et saisir la clé de configuration.
Supprimer install.php et diag.php une fois l'installation terminée.

## 2. Comment le RNCP est récupéré

France Compétences ne publie pas d'API par fiche : la seule source complète est l'export
nocturne déposé sur data.gouv.fr.

1. lecture du jeu de données
   https://www.data.gouv.fr/api/1/datasets/repertoire-national-des-certifications-professionnelles-et-repertoire-specifique/
2. sélection de la ressource dont le titre suit export-fiches-csv-AAAA-MM-JJ.zip, la plus récente
3. téléchargement du zip, calcul du SHA-256 enregistré dans audit_import
4. décompression dans le dossier temporaire
5. chargement fichier par fichier, reconnu par son nom : Standard (fiches),
   Blocs de compétences, Rome, NSF, Formacode, Voix d'accès, Certificateurs,
   Ancienne/Nouvelle certification
6. marquage disparue = 1 des fiches absentes de l'export du jour

    php bin/rncp.php rncp:fetch
    php bin/rncp.php rncp:import --file=/tmp/rncp-tampon/export-fiches-csv-2026-12-15.zip --date=2026-12-15

Points de vigilance : les entêtes CSV changent d'une publication à l'autre, la lecture se
fait donc par nom de colonne avec plusieurs alias ; un fichier non reconnu est signalé
dans le message du run, jamais chargé au hasard. Les compétences ne sont pas toujours
présentes dans l'export : si aucun fichier ne les porte, l'import le signale et le REAC
reste la source des compétences.

### Import depuis le navigateur

Sans SSH, ouvrir https://votredomaine/rncp-tampon/public/import.php, saisir la clé de
configuration et lancer. La page télécharge le dernier export, affiche son empreinte,
charge les fiches et rend le rapport du run, ligne par ligne, sans coupure de délai
d exécution. Un verrou de fichier empêche deux imports simultanés. La case
« télécharger seulement » permet de récupérer l archive sans toucher à la base.

Cette page reste à supprimer ou à réserver si l import passe ensuite en tâche planifiée.

## 2 bis. Complément par l'export XML

Le CSV donne le socle : fiches, blocs, nomenclatures, certificateurs. L'export XML
quotidien (export-fiches-rncp-v4-1-AAAA-MM-JJ.zip) apporte ce que le CSV ne contient pas :

- par fiche : état de publication, objectifs et contexte, activités visées, capacités
  attestées, secteurs d'activité, types d'emploi, réglementations, niveau de maîtrise,
  durées d'enregistrement et de validité, modalités de renouvellement, périmètre de
  validation partielle, prérequis d'entrée et de validation, dates de publication et de
  limite de délivrance, lien de description, IDCC, partenaires ;
- par bloc : activités visées, liste des compétences, modalités d'évaluation, prérequis.

L'XML ne crée jamais de fiche : il complète celles déjà chargées par le CSV, et les fiches
absentes du CSV sont ignorées et comptées. L'ordre import CSV puis import XML est imposé.

    php bin/rncp.php rncp:fetch-xml
    php bin/rncp.php rncp:xml --file=/chemin/export-fiches-rncp-v4-1-AAAA-MM-JJ.zip

La page import.php propose la case « compléter par l'export XML », cochée par défaut.
Le schéma correspondant est dans schema/004_xml.sql ; l'installateur rejoue désormais tous
les scripts à chaque appel, ce qui crée les colonnes ajoutées par un correctif.

## 2 ter. Traitement séquentiel par cron

L'export XML demande 30 à 60 minutes : trop long pour une requête web. La commande
rncp:poursuite enchaîne les étapes et rend la main après chaque tranche.

    php bin/rncp.php rncp:poursuite --limite=4000

Comportement à chaque appel : si le CSV du jour n'est pas encore chargé, il l'importe et
s'arrête ; sinon il traite les 4000 fiches XML suivantes et enregistre sa position dans
audit_curseur. Quand toutes les fiches sont passées, les appels suivants ne font rien
jusqu'à ce qu'une nouvelle archive paraisse (l'empreinte SHA-256 remet le curseur à zéro).
Un verrou (tmp/cron.lock) empêche deux exécutions simultanées.

Cron conseillé, toutes les dix minutes :

    */10 * * * * /usr/local/bin/php /home/dstj2742/app.skills4ai.eu/rncp-tampon/bin/rncp.php rncp:poursuite --limite=4000 >> /home/dstj2742/app.skills4ai.eu/rncp-tampon/tmp/cron.log 2>&1

Le traitement complet s'étale alors sur environ une heure et demie, sans limite de temps
par execution. Pour ne rafraîchir qu'une fois par semaine, restreindre le cron au dimanche :

### Suivre l'avancement

L'onglet Journal du backoffice (?p=journal) affiche les 200, 1 000, 5 000 ou 20 000
dernières lignes de tmp/cron.log, avec un filtre libre (« Tranche », « Position »,
« erreur ») et un export .log. La lecture part de la fin du fichier, par blocs de 64 Ko :
un journal de plusieurs centaines de Mo s'affiche sans saturer la mémoire du serveur.
Chaque passage reste par ailleurs tracé dans audit_import, visible dans l'onglet Imports.

### Archives téléchargeables

L'onglet Imports sépare les archives du socle CSV (export-fiches-csv-AAAA-MM-JJ.zip) et
celles du complément XML (export-fiches-rncp-vX.Y-AAAA-MM-JJ.zip), les huit plus récentes
de chaque famille. Le lien ?dl=<nom> ne sert un fichier que si son nom correspond au
motif export-fiches-*.zip ; tout le reste est refusé, et les fichiers restent hors racine
web, dans tmp/.
`0,10,20,30,40,50 3 * * 0 ...`.

Attention : en ligne de commande, PHP ignore les paramètres d'URL. La commande
`php .../public/import.php?type=csv` échoue avec « Could not open input file » ; les
paramètres s'écrivent `--limite=4000` et passent par bin/rncp.php.

### Résumé par mail

`rncp:poursuite` envoie un résumé de chaque passage dès que la rubrique cron de
config.php désigne un destinataire :

    'cron' => [
        'to' => '',                   // vide = security.operator_email
        'from' => '',                 // vide = rncp-tampon@<nom du serveur>
        'mode' => 'nouveau',          // nouveau | toujours | erreurs | fin | jamais
        'url' => 'https://.../rncp-tampon/public/index.php?p=journal',
    ],

Le sujet porte l heure, l état (OK, TERMINE ou ECHEC) et la position (12000/31040) ;
le corps reprend les lignes affichées et le lien vers l onglet Journal. Aucune
dépendance : la fonction mail() du serveur est utilisée. Les options `--mail=` et
`--mail-mode=` priment sur la configuration, ce qui permet de tester sans toucher au
fichier. Le mode « nouveau » n envoie que lorsqu il y a du nouveau, « toujours » à chaque passage,
« erreurs » en cas d échec seulement, « fin » à la dernière tranche, et « jamais » coupe tout.

Lorsqu un import du jour a chargé des lignes, le résumé devient un bilan quotidien même si le
mode est réglé sur « erreurs » ou « fin » : il indique le nombre de nouvelles certifications,
celles qui sont expirées ou inactives parmi les fiches modifiées, les certifications disparues
de l export, les autres modifications et les certifications arrivant à échéance le jour même.
Seul le mode « jamais » désactive ce bilan.

L'onglet **Mail** du backoffice rappelle la fonction mail(), le destinataire effectif, son
origine et l expéditeur, et propose un envoi de test immédiat : la réponse du serveur
s'affiche en haut de page, sans attendre le prochain passage du cron.

### Mise à jour

L onglet **Mise à jour** compare la version installée (version.txt) à une archive fournie
par lien https. L empreinte SHA-256 est obligatoire ; l archive est lue sans être
appliquée — journal des versions, README, liste des fichiers nouveaux ou remplacés — puis
un bouton applique la copie. config.php et tmp/ ne sont jamais touchés, et les fichiers
écrasés sont sauvegardés dans tmp/updates/ avant écriture.

## 3. Comment le REAC est récupéré

Deux voies, la manuelle restant la référence :

- manuelle : le PDF fourni par l'utilisateur, importé tel quel (source_kind = upload) ;
- automatique : lecture de la page de la fiche pour y trouver la route d'export
  wp-json/api/v1/activity/export/{id_fiche}/{id_activite}, puis téléchargement.
  Cette route exige les deux identifiants, absents des CSV ; si la page ne les expose
  pas, la commande échoue avec un message explicite et il faut passer par le PDF.

    php bin/rncp.php reac:fetch RNCP38667
    php bin/rncp.php reac:import --file=/chemin/REAC.pdf --fiche=RNCP38667

Le texte est extrait par pdftotext -layout (dépendance système, hors périmètre PHP pur).
Si l'hébergement n'a pas pdftotext — c'est le cas des mutualisés — convertir le PDF sur
son poste (<code>pdftotext -layout reac.pdf reac.txt</code>, poppler ou Xpdf) et déposer le
.txt : le parseur consomme exactement le même texte, le résultat est identique.
Le parseur reconstruit les fiches compétence : description, contexte, critères,
savoir-faire, savoirs. Un PDF déjà importé, reconnu par son SHA-256, est ignoré.

## 4. Rapprochement REAC / RNCP

    php bin/rncp.php link:auto RNCP38667    # propose, ne valide pas
    php bin/rncp.php link:list RNCP38667
    php bin/rncp.php link:validate 12

Le rapprochement se fait par ordre, puis par libellé quand les deux textes coïncident.
Tout lien naît avec valide = 0 : seuls les liens validés apparaissent dans les vues de
travail (v_competence_complete, v_couverture_reac), ce qui évite qu'un mauvais
appariement silencieux ne pollue la cartographie.

## 5. Structure

    schema/001_core.sql        familles rncp_, reac_, ref_, carto_, audit_, sec_
    schema/002_backoffice.sql  intitule_norm, favoris, vues, propositions
    schema/003_fix.sql         clé métier des correspondances
    src/                       Db, Http, CsvReader, Installer, RncpSource,
                               RncpImporter, ReacSource, ReacParser,
                               ReacImporter, Repository
    bin/rncp.php               CLI
    public/index.php           liste filtrable et fiche détaillée

## 6. Backoffice

L'interface est servie par public/index.php et protégée par une clé secrète unique,
sans table d'utilisateurs à alimenter.

1. générer une clé : php -r "echo bin2hex(random_bytes(24));"
2. la placer dans config.php, rubrique security.secret_key (32 caractères minimum) ;
   une valeur contenant CHANGEME ou a-changer est refusée au démarrage
3. ouvrir https://votredomaine/rncp-tampon/public/ et saisir la clé

Écrans disponibles : tableau de bord (volumétrie, derniers imports, anomalies),
certifications filtrables avec favoris, fiche détaillée avec validation des liens REAC,
file des liens à valider, propositions d'étiquettes, historique des imports, favoris.

Garde-fous : session régénérée à la connexion, cookie HttpOnly / SameSite=Lax / Secure en
HTTPS, expiration d'inactivité (session_minutes, 120 par défaut), six tentatives par
dix minutes, jeton CSRF sur chaque action, en-têtes X-Frame-Options, nosniff et CSP.

Les opérateurs sont créés à la volée dans sec_utilisateur à partir de security.operator_email,
nécessaire au stockage des favoris. Un seul niveau d'accès : la clé ouvre tout le backoffice.
Si plusieurs personnes doivent avoir des droits distincts, il faudra passer à des comptes
nominatifs et un mot de passe par personne.

Le backoffice ne fait que lire et arbitrer : il ne déclenche aucun import. Ceux-ci restent
en CLI, pour ne pas exposer un téléchargement long dans un navigateur.

## 7. Limites connues

- Le code n'a pas pu être exécuté ni linté dans l'environnement de production :
  première exécution à faire en recette, sur une base vide.
- pdftotext est requis pour le REAC (déviation assumée au « zéro dépendance »).
- Le backoffice complet (étiquettes, alertes, file de traitement) reste à écrire :
  le schéma et les vues sont en place, pas l'interface.
