# Journal des versions

## 7.125 – 23/12/2026
- Bilan hebdomadaire automatique : chaque lundi, le premier passage réussi du cron envoie au destinataire des mails le récapitulatif de la semaine précédente (certifications en base et actives, blocs et compétences, certifications disposant d’un REAC, liens REAC, activité de la semaine, nouveaux REAC, étiquettes et secteurs ajoutés avec leur liste). Un seul envoi par semaine, même si le cron repasse toutes les 5 minutes.
- Les étiquettes et secteurs enregistrés désormais portent une date de création (colonne cree_le) ; les anciennes lignes restent sans date afin de ne pas être comptées à tort comme ajouts récents.

## 7.124 — 23/12/2026
- L'application s'appelle désormais kompBuffer : le bandeau, les titres d'onglet et de page de connexion, l'en-tête du menu latéral et l'e-mail de test portent ce nom. Les chemins techniques (/certif-buffer) et le préfixe des tables restent inchangés.

## 7.123 — 22/12/2026
- Liste des favoris : le fond de chaque ligne indique l avancement, vert pour validé, orange pour en cours et rouge pour bloquant (REAC ou programme absent).
- Les programmes de technologie portent une pastille BO à côté de leur intitulé dans les favoris, les certifications et la fiche.

## 7.122 — 22/12/2026
- Fiche : la pastille « Simulation » devient « Valider ». Le volume horaire s enregistre d abord via « Volume », puis « Valider » le marque comme volume de référence disponible dans KompBoard. Modifier ensuite les heures ou le mode remet le volume à valider.
- La répartition du temps par compétence et le détail par étiquette sont repliés dans un accordéon natif sur la fiche ; le total, le mode et l état de validation restent visibles dans l en-tête.
- L onglet Volumes, la liste des favoris et le pont kompBuffer indiquent désormais « à valider » ou « volume validé » avec les heures ; KompBoard reprend automatiquement ce volume validé à la création d une session.
- Schéma 025 : ajout de volume_valide et volume_valide_le sur rncp_certification.

## 7.121 — 22/12/2026
- Liste des favoris : nouvelle colonne « Avancement » indiquant pour chaque fiche si le REAC est chargé (ou incomplet / à charger) avec l état des liens à valider, ou si le programme scolaire est généré (ou à générer), et si la simulation des heures est enregistrée avec son volume. Les badges reprennent le code couleur vert (fait), orange (en cours) et rouge (à faire).

## 7.120 — 22/12/2026
- Mail quotidien : dès que l import du jour a chargé ou modifié des lignes, le résumé part même si le mode est réglé sur « erreurs » ou « fin » (seul « jamais » le coupe). Il commence par un bilan des principaux changements observés : nouvelles certifications, certifications expirées ou inactives parmi les fiches modifiées, certifications disparues de l export, autres modifications, certifications arrivant à échéance le jour même, puis le complément XML.
- Le sujet du mail devient « Quotidien » et rappelle les nombres de nouvelles certifications et de certifications expirées. Le mode par défaut de l exemple de configuration passe à « nouveau », et l onglet Mail explique le bilan quotidien.

## 7.119 — 22/12/2026
- Fiche collège : le bouton Volume ouvre de nouveau la saisie. La préparation exigeait un REAC, ses savoir-faire et des liens validés, qui n existent pas pour un programme d éducation nationale ; elle demande désormais les thèmes et les compétences découpés.
- Pour un programme, le volume est réparti à parts égales entre les neuf compétences, puis présenté par thème. Seul le mode « Parts égales entre les compétences » est proposé, à la place des modes REAC et durées d épreuve.
- L onglet Volumes adapte ses étapes : programme découpé, compétences du programme, sans lien REAC à valider. Les fiches RNCP ne changent pas.

## 7.118 — 20/12/2026
- Nouveau point d entree `public/pont.php`, reserve a la cle de config.php : il ouvre une session sans
  saisie (parametre `cle`) pour arriver depuis KompBoard, et sert en JSON (`etat=1`) la liste des fiches
  favorites avec leur preparation. Aucune ecriture, aucune table nouvelle.
- L etat renvoye reprend le calcul existant des cinq etapes : fiche chargee, REAC present sur le disque et
  en base (ou competences issues d un programme), liens a valider, simulation prete.

## 7.117 — 20/12/2026
- Le bouton « Fermer » du volet des thèmes ne s affiche plus sur grand écran : la règle de masquage
  ne vivait que dans la feuille mobile, où elle reste surchargée à l ouverture.

## 7.116 — 20/12/2026
- Fiche collège : la colonne des thèmes s ouvre de nouveau sur mobile. Le repli existait pour les fiches
  RNCP mais le tableau du programme n avait ni bascule ni chevron, donc aucun toucher possible ; chaque
  thème porte maintenant son volet numéroté et un bouton « Fermer ».
- Entêtes du tableau alignés sur le vocabulaire de l éducation nationale : « Thème », « Thème du programme
  et compétences de fin de cycle », « N° », « Sous-thème et connaissances du BO ».
- Les fiches RNCP gardent leurs entêtes : « N° Fiche AT », « Activités types », « N° Fiche CP »,
  « Compétences professionnelles ».

## 7.98 — 19/12/2026
- Principe rappelé dans l outil : le buffer ne contient que des textes officiels. Chaque ligne de check-list
  porte désormais son origine, « BO » pour un texte repris du bulletin officiel, « Saisie » pour un ajout
  manuel. Les deux ne sont jamais confondus à l affichage.
- Le script 020 ajoute les colonnes origine et source à ref_checklist ; la saisie manuelle écrit origine
  « saisie » par défaut.

## 7.97 — 19/12/2026
- Check-lists des compétences du programme : sous chaque compétence, un volet « Check-list » permet
  d ajouter un critère de réussite, un savoir-faire ou un savoir, et de retirer une ligne. Le compteur
  s affiche à côté du titre.
- Les listes sont propres au niveau : la 5e, la 4e et la 3e ont les leurs, comme demandé.
- Le script 019 crée la table ref_checklist ; aucun table RNCP n est modifiée et les fiches RNCP gardent
  leur détail REAC.
- « Retirer » supprime la ligne de la check-list uniquement, pas la compétence.

## 7.96 — 19/12/2026
- Correctif de l erreur 1062 sur uq_rcomp : le script 015 butait sur une compétence déjà écrite, la clé unique
  portant sur la fiche, le bloc et le rang. Les deux insertions terminent désormais par
  ON DUPLICATE KEY UPDATE libelle = VALUES(libelle), donc un rejeu met à jour sans échouer.
- Le bouton « Générer le programme » tolère de même une compétence déjà présente : il l ignore au lieu
  d interrompre la génération.

## 7.95 — 19/12/2026
- Fiche collège : le volet « Détail REAC » et les pastilles « aucun REAC rapproché » disparaissent des
  compétences du programme. Le bulletin officiel ne publie ni critères ni savoir-faire ni savoirs pour la
  technologie, il n y avait donc rien à déplier ; la mention « compétence du programme » la remplace.
- Les fiches RNCP gardent le détail REAC, les liens proposés et les boutons de validation.

## 7.94 — 19/12/2026
- Phase volume : pour une certification dont la source est « education_nationale » (programme de collège), le
  volume est prérempli avec les horaires officiels au lieu des 600 h. Technologie en 5e, 4e et 3e :
  1,5 h par semaine sur 36 semaines, soit 54 h par an. La valeur reste modifiable.
- Le mode de calcul RNCP est inchangé : les horaires ne s appliquent jamais aux fiches RNCP.
- Le script 018 crée la table de référence ref_horaire (matière, niveau, heures hebdomadaires, semaines,
  heures annuelles) et la remplit avec les volumes du cycle 4 issus de l arrêté du 10 mars 2026.

## 7.93 — 19/12/2026
- Fiche collège : un bouton « Générer le programme » sous le titre « Thèmes et compétences du programme ».
  Il découpe le texte déjà chargé et ne remplit qu une seule fiche, celle du niveau ouvert (5e, 4e ou 3e),
  puisque le bulletin officiel est commun aux trois années.
- La génération est rejouable : un thème ou une compétence déjà présent n est pas inséré deux fois. Le
  message de retour indique le nombre de thèmes et de compétences ajoutés.

## 7.92 — 19/12/2026
- Correctif de l erreur 1267 « Illegal mix of collations » : les tables RNCP d origine sont en latin1 tandis
  que le script 015 comparait leurs codes à des valeurs utf8mb4. Les trois comparaisons passent désormais par
  CONVERT(... USING utf8mb4), donc la collation de la base n a plus d importance.

## 7.91 — 19/12/2026
- Depuis install.php, les liens du menu (Administration, Imports, Mise à jour, Déconnexion…) renvoyaient vers
  install.php lui-même, puisque leur adresse est relative. Ils pointent désormais vers le backoffice : on ne
  reste plus bloqué sur la page d installation.

## 7.90 — 19/12/2026
- Correctif de l erreur 1062 sur uq_doc_sha : l empreinte du PDF n est plus unique sur doc_document, deux
  fiches peuvent donc pointer vers le même fichier. Le script 016 retire la contrainte, remet un simple index
  et reprend les REAC encore absents, sans bloquer sur une empreinte déjà vue.
- L installation ne signale plus d échec quand la base est déjà remplie : les scripts restent rejouables.

## 7.89 — 19/12/2026
- install.php a désormais deux modes : ouvert directement, il demande la clé de config.php ; ouvert par un
  administrateur déjà connecté au backoffice, il propose le bouton « Installer les objets manquants » sans clé,
  protégé par la session et le jeton anti-CSRF.
- Une clé juste ouvre la session du backoffice, la suite se fait donc sans la ressaisir.
- La page d installation affiche l administrateur connecté et, en cas d erreur de schéma, le message au lieu
  d une page blanche.

## 7.88 — 19/12/2026
- Page Mise à jour : un bouton « Ouvrir install.php » en haut, qui mène directement à l installateur des
  scripts de schéma.
- Le journal du CHANGELOG ne débordait plus de la page : retour à la ligne forcé et largeur bornée, au lieu
  d un bloc coupé à droite. Les libellés des boutons « Enregistrer et vérifier » et « Envoyer l archive »
  ne se coupent plus en deux.

## 7.87 — 19/12/2026
- Découpage du programme de technologie : le script 015 écrit les trois thèmes du BO n° 9 du 29 février 2024
  et les neuf compétences de fin de cycle dans rncp_bloc et rncp_competence, pour EN-TECH-5E, EN-TECH-4E et
  EN-TECH-3E. Le document EN-TECH-C4 passe en statut « parsé ».
- Rien n est dupliqué : chaque insertion vérifie l existence du code ou du libellé avant d écrire.

## 7.86 — 19/12/2026
- Fiche d une certification collège : la pastille « Liens » disparaît, faute de REAC à rapprocher. Le
  parcours se lit Favori, Programme, Volume, Simulation.
- Le tableau du bas prend des colonnes de programme (Thème, Intitulé du thème, Code, Compétences du
  programme) et affiche une ligne d attente tant que le texte n est pas découpé, au lieu d un tableau vide.

## 7.85 — 19/12/2026
- Fiche d une certification collège : la section « Identité et certificateur » devient « Référence du
  programme ». Elle donne l intitulé, le code, le niveau, le programme rattaché, la référence du bulletin
  officiel, la date de publication, l organisme et l état du contenu, avec le lien vers le texte officiel.
- Certificateur, classements ROME/NSF/Formacode, voies, correspondances et IDCC ne s affichent plus sur ces
  fiches. Les fiches RNCP sont inchangées.

## 7.84 — 19/12/2026
- Onglet Documents : le bouton « Charger le programme » prenait le fond bleu foncé du style par défaut des
  boutons d envoi ; il passe en blanc avec bord discret, comme les autres actions.

## 7.83 — 19/12/2026
- Onglet Documents : le bouton « Charger le programme » accepte le PDF directement. Le serveur tente
  pdftotext, puis Ghostscript, puis l extracteur PHP PdfText, la même chaîne de repli que l import REAC ;
  le texte obtenu est stocké dans tmp/docs/CODE.txt avec son empreinte, statut « texte extrait ».
- Un PDF scanné, sans couche texte, est refusé avec un message qui demande le .txt ; le bouton reste
  utilisable avec un .txt si la conversion échoue.

## 7.82 — 19/12/2026
- Fiche : les boutons « Favori » et « Simulation », portés par un formulaire, prennent le fond bleu foncé du
  style par défaut des boutons d envoi. Ils reprennent l apparence des autres pastilles : fond blanc,
  bord arrondi, couleur d étape sur le texte.
- Fiche d une certification collège : le bloc du bas ne parle plus d activités types ni de rapprochement
  REAC ; il s intitule « Thèmes et compétences du programme », avec la seule légende « compétences issues
  du programme officiel » — vide tant que le texte n est pas découpé.

## 7.81 — 19/12/2026
- Fiche d une certification du programme collège : la pastille REAC est remplacée par « Programme ».
  Elle ouvre la référence officielle du cycle 4 — titre, bulletin officiel, état du contenu (non chargé,
  texte extrait, parsé) et lien vers le PDF — au lieu de la recherche REAC et du dépôt AFPA.
- La phrase d état ne réclame plus de REAC sur ces fiches. Les fiches RNCP ne changent pas.

## 7.80 — 19/12/2026
- Onglet Documents : le programme de technologie réapparaît. Le script 014 recrée la fiche EN-TECH-C4 si
  elle manque, rattache les trois certifications 5e/4e/3e, et complète toute matière absente
  (Technologie, sinon « Non classé »). La vue passe en LEFT JOIN : un document sans matière ne peut plus
  disparaître de la liste.
- Chaque document porte un état explicite : contenu non chargé, texte extrait non découpé, contenu parsé,
  parsé en partie, parsing en échec, avec une phrase qui dit si le texte alimente les compétences.
- Nouveau bouton « Charger le texte » par document : dépôt d un .txt, stocké dans tmp/docs/CODE.txt avec
  son empreinte, statut passé à « texte extrait ». Le serveur n extrait pas les PDF, comme pour le REAC.

## 7.79 — 19/12/2026
- Page Déploiement, bloc « Suivi des tâches » : bouton « Forcer la mise à jour (git pull) ». Il exécute
  git pull --ff-only origin main dans la racine du dépôt sans attendre le cron, puis affiche la sortie de
  git, le commit obtenu et la version en place. Protégé par le jeton de formulaire, comme les autres actions.
- Si shell_exec est désactivé, si .git est absent ou si le pull est refusé, le motif s affiche au lieu
  d échouer en silence.
- src/Suivi.php : nouvelle méthode pull(), appelée par l action pull de public/index.php.

## 7.78 — 19/12/2026
- Liste des certifications : les filtres propres à une source n apparaissent qu une fois la source choisie.
  Sur « toutes sources », seuls la recherche, la source, le niveau et le paginateur restent affiches, avec
  une phrase d explication ; le RNCP ajoute etat, certificateur et REAC ; « programme college » ajoute la
  matiere, en liste deroulante.
- Fini l empilement de liens de matieres sous les selects.
- Le choix du nombre de lignes (25, 50, 100, 500) quitte la barre de filtres et passe sous le tableau, juste
  au-dessus de la pagination ; il conserve les filtres en cours et revient en page 1.

## 7.77 — 19/12/2026
- Onglet Documents, source RNCP : la liste part des REAC réellement déposés (reac_document) et non
  plus de la recopie dans doc_document. Les référentiels déjà téléchargés apparaissent donc aussitôt,
  rangés par fiche, avec leur intitulé, leur empreinte et leur état de parsing.
- Script schema/013_vue.sql : redéfinition de la vue doc_v_catalogue, rejouable.

## 7.76 — 19/12/2026
- Filtres contextuels sur la liste des certifications : la source « programme college » remplace
  certificateur, REAC et etat par une liste de matieres ; la source RNCP garde ces trois filtres et
  n affiche pas les matieres. Sur « toutes sources », les deux jeux restent disponibles.
- Les matieres viennent de doc_matiere (script 012) : une fiche est retenue des qu un de ses documents
  porte la matiere choisie. Tant que les tables doc_ n existent pas, la liste reste vide et le filtre
  n est pas affiche.

## 7.75 — 19/12/2026
- Le filtre de niveau depend desormais de la source : programme du college propose 3e, 4e et 5e,
  RNCP propose NIV3 a NIV8 et REPRISE, et « toutes sources » garde la liste complete. Un niveau
  devenu incompatible avec la source choisie est remis a zero au lieu de vider la liste.

## 7.74 — 19/12/2026
- Liste des certifications : les cinq listes deroulantes (source, niveau, etat, certificateur, REAC)
  appliquent le filtre des le changement de valeur, sans passer par le bouton « Filtrer ». Le bouton
  reste utile pour valider une recherche tapee au clavier.

## 7.73 — 19/12/2026
- Onglet Documents lisible sur telephone : le tableau a dix colonnes est remplace par des blocs
  empiles, un par PDF, titre et references sur toute la largeur, etat et lien de telechargement
  alignes en bas. Le compteur de documents passe sous le titre de la source.
- Liste des certifications : sur petit ecran la barre de filtres se range en deux colonnes, la
  recherche occupe toute la largeur, et les tableaux defilent horizontalement au lieu d ecraser
  les colonnes (les tableaux de la fiche REAC gardent leur mise en page).

## 7.72 — 19/12/2026
- Filtre de source sur la liste des certifications : RNCP ou programme du college, avec repli sur le
  prefixe EN- tant que le script 010 n est pas applique. Une etiquette « college » signale les fiches
  de l education nationale dans la colonne Intitule.
- Filtres resserres : la recherche porte sur l intitule ou le code (le champ « Code fiche » disparait),
  et les trois choix d echeance sont fondus dans un seul selecteur d etat — actives, actives echeues
  comprises, archivees (fin de plus d un an), inactives, tous etats. Le champ « jours » disparait, le
  seuil reste fixe a 365 jours.

## 7.71 — 19/12/2026
- Reparation de l installateur : une requete de controle en fin de script (SELECT) etait executee
  avec exec(), laissait un curseur ouvert et faisait echouer l instruction suivante avec l erreur
  2014 « Cannot execute queries while other unbuffered queries are active ». Les scripts 010 a 012
  ne pouvaient donc pas creer les tables doc_ et l onglet Documents restait vide.
- Les instructions qui renvoient des lignes sont desormais lues et leur curseur ferme, dans
  l installateur comme dans le moteur de migration ; les verrous GET_LOCK et RELEASE_LOCK sont
  fermes de la meme facon.

## 7.70 — 19/12/2026
- Onglet Documents : les PDF officiels du buffer sont listes par source (RNCP, programme du cycle 4)
  puis par matiere. Table de correspondance doc_matiere, etat « annonce » pour un document reference
  mais pas encore telecharge, vue doc_v_catalogue qui alimente la page.
- Catalogue du cycle 4 : l annexe 3 du BO du 30 juillet 2020 couvre neuf matieres avec un seul fichier,
  completee par technologie (BO du 29 fevrier 2024), francais et mathematiques (BO du 5 mars 2026),
  enseignement moral et civique (BO du 13 juin 2024) et langues vivantes (BO du 29 mai 2025).
- Nouvelle page p=documents et son entree de menu. Script schema/012_documents.sql, rejoue par
  l installateur.

## 7.69 — 19/12/2026
- Provenance des referentiels : colonne source (RNCP ou education nationale) et famille sur les
  certifications, avec index pour le filtre de liste. Trois certifications creees pour le
  programme de technologie du cycle 4 : EN-TECH-5E, EN-TECH-4E, EN-TECH-3E.
- Gestion documentaire : table doc_document (bibliotheque independante) et table de liaison
  doc_certification, qui rattache un meme document a plusieurs certifications avec son niveau.
  Le PDF du BO du 29 fevrier 2024 est ainsi partage par les trois niveaux.
- Niveau ajoute aux criteres, savoir-faire et savoirs, et code aux competences, pour distinguer
  les listes de 5e, 4e et 3e sous des competences communes.
- Scripts schema/010_source_et_documents.sql et schema/011_document_partage.sql. Rien n est
  applique en base : l installateur les rejoue.

## 7.68 — 17/12/2026
- Reparation : les fichiers des versions 7.65 a 7.67 avaient ete publies encodes en base64 et le site
  servait ce texte au lieu du code. Les cinq fichiers sont republies avec leur contenu reel.

## 7.67 — 17/12/2026
- La liste de PDF candidats produite par le moteur sans cle est retiree, ainsi que son action serveur :
  la modale ne propose plus que la recherche sur la banque AFPA, puis le depot du fichier.

## 7.66 — 17/12/2026
- L import direct depuis France Competences est retire : le PDF publie n est pas au format classique et
  le parser le refuse. Le bouton disparait de la modale, et l action correspondante n est plus acceptee
  par le serveur. Reste le lien vers la banque AFPA et le depot du fichier.

## 7.65 — 17/12/2026
- La requete Google disparait de la modale REAC : le repli est desormais un lien vers le moteur de
  recherche de la banque AFPA (recherche-detaillee), construit a partir de l intitule de la fiche.

## 7.64 — 17/12/2026
- La recherche de REAC classique essaie désormais trois formulations successives, de la plus précise
  à la plus large, et ne s arrête qu à partir de trois résultats. Une page anti-robot renvoyée par le
  moteur sans clé est traitée comme un échec, pour passer à la formulation suivante.

## 7.63 — 17/12/2026
- Liste des certifications : filtre des échéances avec trois modes (exclure, inclure, seulement) et un
  paramètre de jours, 365 par défaut. Les certifications dont l enregistrement est terminé depuis plus
  de N jours sont donc masquées par défaut.
- Code couleur sur la date de fin : rouge à un mois, orange à trois mois, jaune à six mois, gris si
  l enregistrement est déjà terminé.
- Correction : le comptage total ignorait les filtres REAC et certificateur, donc la pagination
  annonçait un nombre de pages faux. Les deux requêtes partagent désormais les mêmes critères.

## 7.62 — 17/12/2026
- Ordre revu dans la modale : la recherche de PDF classiques est l action principale, la requete Google
  passe en repli juste sous la liste, avec le texte Aucun de ces liens ne convient ? La requete reste
  modifiable avant ouverture.

## 7.61 — 17/12/2026
- La recherche cote connecteur revient, mais en lecture seule : le bouton Chercher les PDF candidats
  interroge le web, met l AFPA et les sites institutionnels en tete, et affiche une liste de liens
  (domaine et titre). Aucun fichier n est telecharge ni importe par le connecteur : l utilisateur ouvre
  le PDF dans un onglet, l enregistre et le depose dans le champ prevu.
- La requete Google preparee reste disponible au-dessus, pour les cas ou la recherche integree ne
  renvoie rien (pas de cle Google, DuckDuckGo filtre).

## 7.60 — 17/12/2026
- La recuperation automatique des candidats est retiree : le connecteur ne telecharge plus et n importe
  plus de PDF trouve sur le web. La modale REAC propose seulement une requete Google preparee
  (REAC + intitule de la fiche + numero + filetype:pdf), modifiable avant ouverture, et l utilisateur
  depose lui-meme le fichier qu il a verifie.

## 7.59 — 17/12/2026
- Nouvelle recherche web du REAC classique depuis la modale : requete sur l intitule de la fiche,
  liste des PDF candidats avec leur domaine, AFPA puis sites institutionnels en tete. Le bouton
  Recuperer telecharge le fichier, verifie qu il s agit d un PDF et l importe s il contient des fiches
  competences ; sinon le message invite a essayer un autre candidat ou a deposer le fichier.
- Fournisseur : Google Programmable Search si search.google_key et search.google_cx sont renseignes
  dans config.php, sinon repli sans cle sur DuckDuckGo.

## 7.58 — 17/12/2026
- Retour a la regle voulue : seul un REAC au format classique (fiches competences numerotees) est importe.
  La lecture des competences attestees sur la page publique, ajoutee en 7.57, est retiree. Un PDF en
  tableau est refuse avec un message explicite renvoyant au depot d un REAC classique ou a la saisie assistee.

## 7.57 — 17/12/2026
- Referentiels en tableau (certificateurs prives) : quand le PDF telecharge ne livre aucune fiche
  competence, le connecteur lit la liste des competences attestees sur la page publique de la fiche
  et importe ces competences, en le signalant clairement. Les criteres de ce format restent absents,
  donc l etape 1 demeure incomplete et la simulation reste fermee : c est le comportement attendu.

## 7.56 — 17/12/2026
- Modale REAC : bouton « Telecharger depuis France Competences » place en premier, qui lit la page
  publique de la fiche, en extrait les deux identifiants d export et importe le referentiel. Le depot
  manuel du PDF ou du texte reste propose juste en dessous comme solution de repli. La resolution de
  l URL tente les deux formes d adresse de la fiche et rappelle l adresse consultee en cas d echec.

## 7.55 — 17/12/2026
- Le processus de volume vit dans la fiche : cinq pastilles, Favori, REAC, Liens, Volume, Simulation,
  colorees selon l avancement. Le favori se pose sur place, le REAC s importe dans sa modale, les
  liens de la fiche s arbitrent dans une modale limitee a la certification, le volume horaire se
  saisit et se calcule depuis la fiche, et la repartition par competence et par etiquette s affiche
  sous les pastilles. L onglet Volumes de la page Etiquettes reste disponible.

## 7.54 — 17/12/2026
- Etiquettes : modifier le code, le libelle, la famille, la couleur ou l etat actif ne supprime plus
  les secteurs. La sauvegarde ne touche aux affectations que si le formulaire les porte ; le bloc
  « Affecter les secteurs » signale sa presence par un champ cache, donc decocher toutes les cases
  continue de vider la liste.

## 7.53 — 17/12/2026
- Correction de l erreur 500 : la balise table de l historique des runs se retrouvait hors de la
  chaine PHP sur la page Imports, ce qui provoquait une erreur de syntaxe. Aucun changement de
  configuration necessaire.

## 7.52 — 17/12/2026
- Entretien du stockage (src/Entretien.php) : seules les 3 archives d import les plus recentes de
  chaque famille sont conservees, les extractions XML de plus de 30 jours sont effacees, cron.log
  tourne au-dela de 30 jours et les journaux plus anciens sont supprimes, audit_change et
  audit_import sont purges au-dela de 30 jours. Applique a chaque passage du cron, commande
  entretien en CLI, bouton « Lancer l entretien maintenant » sur la page Imports. Reglages dans
  config.php rubrique entretien (archives, jours).

## 7.51 — 17/12/2026
- Correction de la page Etiquettes : l objet Etiquettes n etait jamais instancie dans index.php,
  toutes les pages et actions du domaine levaient une erreur fatale sur null. Instanciation ajoutee
  au bootstrap. La garde de schema ne capture plus que les erreurs PDO, une erreur de code ne peut
  plus etre masquee en faux message de tables manquantes.

## 7.50 — 17/12/2026
- Etiquettes : la page affiche l erreur SQL exacte au lieu du message generique sur les tables
  manquantes, et liste les tables ref_ reellement presentes. Le diagnostic ne depend plus du texte
  de la garde.

## 7.49 — 17/12/2026
- Mobile : la colonne Activites types ouverte porte un bouton Fermer, en plus du numero qui referme
  le volet ; le chevron de la premiere colonne indique l etat ouvert ou ferme.

## 7.48 — 17/12/2026
- Mobile : la colonne du numero d activite porte la bascule ; la colonne Activites types reste
  masquee jusqu a l ouverture, puis s affiche avec le libelle complet. Les competences gagnent
  toute la largeur restante et le tableau tient sans defilement horizontal.

## 7.47 — 17/12/2026
- Migrations : chaque script conserve son statut et son message d erreur dans schema_migration, et
  la page Etiquettes affiche ce journal avec un bouton pour rejouer le schema 008. Un script marque
  applique sans avoir cree ses tables peut ainsi etre repris sans passer par install.php.

## 7.46 — 17/12/2026
- Migrations : tolerance des erreurs de contrainte et de cle etrangere deja presentes, ce qui
  permet d atteindre les scripts 008 et 009 sur une base existante. La derniere erreur est
  conservee et affichee, avec un bouton pour relancer l application depuis la page Etiquettes.

## 7.45 — 17/12/2026
- Mobile : sur la fiche, la colonne Activites types se replie en un onglet vertical AT n ; un appui
  deplie le libelle complet a l horizontale. Les colonnes de numerotation passent a 22 px,
  ce qui rend toute la largeur aux competences professionnelles.

## 7.44 — 17/12/2026
- En-tete : pastille de version lue dans version.txt, placee a droite du nom de l application sur
  fond bleu, visible aussi sur mobile.

## 7.43 — 17/12/2026
- Déploiement : nouvelle entrée dans le menu Administration, page ?p=deploiement avec version,
  branche et commit, derniere mise a jour, prochain passage du cron et compte a rebours, puis la
  liste des fichiers deployes avec taille, date et empreinte.
- Tableau de bord : bandeau compact rappelant la version et le temps restant avant le prochain
  passage du cron, avec un lien vers le detail.

## 7.42 — 17/12/2026
- REAC : validation a deux conditions. Le fichier doit etre present dans tmp/CODE/reac.pdf et
  l ensemble des donnees charge en base (competences, criteres, savoir-faire) ; le motif manquant
  s affiche sur la fiche et a l etape 1 des volumes.
- Migrations automatiques : table schema_migration, chaque script schema/NNN_*.sql applique une
  seule fois dans l ordre de son numero, au demarrage de l application, au cron et depuis l onglet
  Mise a jour qui affiche la derniere version et les scripts en attente.
- Correction : controle des prerequis reecrit, les apostrophes echappees provoquaient une erreur de
  syntaxe PHP sur la page Etiquettes.

## 7.41 — 17/12/2026
- REAC : la presence d un document est desormais reconnue sur le numero de fiche ou sur le code
  titre. Un REAC deja importe ne peut plus etre declare absent sur les ecrans de fiche et de
  volumes, ce qui debloque la simulation.

## 7.40 — 17/12/2026
- Volumes : le bloc devient une vue processus en cinq etapes numerotees, avec etat fait, etape
  courante et etapes verrouillees. 0 fiche en favori (bouton d ajout), 1 REAC importe, 2 liens
  REAC valides, 3 volume de formation saisi, 4 estimation du temps par competence.
- Chaque etape renvoie directement a l action utile (fiche, import REAC, validation des liens) ;
  le formulaire de volume n apparait qu une fois les trois premieres etapes terminees.

## 7.39 — 17/12/2026
- Etiquettes : les actions du CRUD (creation, modification, desactivation, suppression) et la
  gestion des secteurs sont reellement enregistrees cote serveur ; elles avaient ete perdues a
  la publication precedente, ce qui laissait les formulaires sans effet.
- Simulation de repartition : bouton ouvert uniquement si la fiche est en favori, si le REAC est
  importe, si les competences sont chargees et si tous les liens REAC sont valides. Sinon le
  blocage est explique en clair et le serveur refuse la demande.

## 7.38 — 17/12/2026
- Etiquettes : si les tables 008 et 009 ne sont pas encore installees, la page affiche desormais un
  message explicite avec le lien vers install.php, au lieu de rester vide.
- Aucune autre page n est modifiee.

## 7.37 — 17/12/2026
- Mobile : en-tete sur une seule ligne. Le nom « Base tampon RNCP » laisse place a une icone de
  base de donnees avec les chevrons API ; le bouton Menu perd son texte et ne garde que le
  pictogramme, et deux icones carrees donnent le Tableau de bord et la Deconnexion.
- Le texte des rubriques et la deconnexion en clair restent affiches au-dessus de 860 px.

## 7.36 — 17/12/2026
- Mobile : sous 860 px, l en-tete n affiche plus les rubriques a plat. Un bouton « Menu » ouvre
  un volet lateral gauche qui liste le Tableau de bord, puis « Gestion France Competences »
  (Certifications, Favoris, Liens REAC, Etiquettes) et « Administration » (Imports, Mise a jour,
  Journal, Mail, Diagnostic), avec la deconnexion en bas.
- Volet en CSS pur, sans JavaScript : la politique de securite interdit les scripts inline.
  Il se ferme par la croix, en touchant le fond assombri, ou par navigation.
- La page active reste surlignee dans le volet, et l en-tete conserve sa version large au-dela
  de 860 px.

## 7.35 — 17/12/2026
- Diagnostic : bloc « Suivi des tâches » en tête de page. Il affiche la version installée,
  la branche et le commit lus dans .git, la date de la dernière mise à jour, l heure du
  prochain passage du cron de cinq minutes et le temps restant.
- Tableau des fichiers déployés (version.txt, index, classes, schemas 008 et 009) avec taille,
  date et empreinte SHA-256 tronquée, pour vérifier une mise à jour sans accès FTP.
- Aucune écriture, aucun secret affiché ; si .git est absent, la date de version.txt sert de repère.

## 7.34 — 17/12/2026
- Etiquettes : creation, modification, desactivation et suppression (refusee si l etiquette
  sert deja), rattachement a plusieurs secteurs par cases a cocher, compteur d usages.
- Secteurs de reference crees par le schema 008 (11 secteurs), avec ajout libre depuis l ecran.
- Propositions par lexique limitees aux fiches favorites : la liste fermee des etiquettes
  existantes est la seule source, aucune etiquette n est creee automatiquement.
- Volumes : aucune valeur posee a l import ni affichee d office. Le bouton « Effectuer une
  simulation de repartition de formation » calcule, pour une fiche favorite, la part de chaque
  competence en pourcentage et en heures, puis l enregistre ; une nouvelle simulation remplace
  la precedente. Trois modes : volume total saisi (600 h proposees a la saisie seulement),
  parts REAC (savoir-faire + savoirs) et durees d epreuve des blocs.
- Schema 009 : volume_heures et volume_mode sur la certification, poids et part manuels
  prevus sur la competence et le lien etiquette ; rien n est ecrit sans simulation demandee.
- Commandes etiquette:auto (propositions) et volume:calc (parts des favoris) en ligne de commande.

## 7.33 — 17/12/2026
- Le menu passe en deux rubriques : Gestion France Competences (Certifications, Favoris,
  Liens REAC, Etiquettes) et Administration (Imports, Mise a jour, Journal, Mail,
  Diagnostic). Le Tableau de bord reste en acces direct.
- Chaque entree porte une icone SVG integree, sans bibliotheque externe : la politique
  de securite du site interdit les ressources distantes.
- La rubrique qui contient la page courante s ouvre d elle-meme et porte un lisere ;
  la page active est en gras dans le sous-menu.


## 7.32 — 17/12/2026
- Les rapprochements RNCP / REAC gardent leur etat : reac_lien.statut vaut attente,
  valide ou refuse (schema 007). Un lien refuse n est plus supprime : il reste
  consultable et peut etre retabli.
- L ecran Liens REAC devient filtrable par etat (en attente, valides, refuses, tous)
  avec le compteur de chaque etat ; chaque ligne propose Valider, Refuser, Retablir
  ou Annuler la validation.
- La liste des certifications s ouvre sur les fiches actives ; les inactives
  s obtiennent en choisissant Inactives ou Tous etats.
- Le diagnostic verifie aussi la colonne statut du schema 007.

## 7.31 — 17/12/2026
- Le diagnostic passe dans le backoffice : onglet « Diagnostic », derrière la clé, qui
  affiche la version installée, PHP et les extensions, les convertisseurs PDF et la voie
  retenue, le dossier temporaire et le journal du cron, la configuration, la connexion à
  la base, l état du schéma 006, le nombre de certifications, le curseur XML et le
  dernier import.
- public/diag.php disparaît : plus aucun fichier de diagnostic accessible par URL.


## 7.30 — 17/12/2026
- Version de reference du depot : elle reunit l interface de la 7.27 (identite repliee,
  bouton REAC a droite du titre, fiche en tableau) et le moteur de la 7.28 (empreinte
  XML par fiche et par bloc, compteur des fiches inchangees, total reel memorise).
- L archive 7.28 livree hier avait ete construite sur une base plus ancienne : les
  fichiers de vue, le depot et le script de cron y etaient ceux de la 7.11. Ce melange
  expliquait l ancien affichage malgre un version.txt a jour. Corrige ici.
- Le script de cron garde la detection du socle CSV deja charge (`csv` et `rncp_csv`),
  la commande `rncp:competences`, le traitement CSV puis XML dans la meme execution
  et `--limite=0` par defaut.
- Ajout des fichiers graphiques du lecteur PDF (pdf.js et reac-pdf.js), absents de la 7.28.
- Ajout du `.gitignore` a la racine : `config.php`, journaux et fichiers temporaires.


## 7.27 — 17/12/2026
- Le document REAC est désormais chargé par la requête de la fiche d administration :
  un REAC déjà importé n affiche plus « aucun référentiel chargé », il bascule
  sur le bouton vert avec la source, la date et le décompte d items.

## 7.26 — 17/12/2026
- Identité et certificateur repliés dans un accordéon, fermé par défaut :
  la fiche s ouvre directement sur les activités types et les compétences.
- La section « Référentiel REAC » disparaît : son bouton et son texte passent
  à droite du titre, sur la même ligne que le H1.

## 7.25 — 17/12/2026
- Colonnes identité et classements à parts égales (50 / 50).
- Référentiel REAC sur une seule ligne : bouton rouge avec flèche de dépôt
  quand aucun référentiel n est chargé, bouton vert avec flèche circulaire
  ensuite, et le détail en texte minuscule à côté.

## 7.24 — 16/12/2026
- Bouton du référentiel REAC : rouge « Importer le REAC » quand aucun référentiel
  n est chargé, vert « REAC importé » ensuite. Les deux ouvrent la même modale.

## 7.23 — 16/12/2026
- Certificateur en une seule colonne : le nom puis le SIRET l un sous l autre,
  suivis des classements, au lieu d un tableau à deux colonnes.

## 7.22 — 16/12/2026
- Le filtre REAC de la liste n entre plus en collision avec la route du PDF :
  l aperçu utilise ?pdf=CODE, le filtre garde ?reac=oui ou non.
- Le chargement de l identité de la fiche est protégé : une table absente ou une
  colonne mal nommée ne vide plus la page. ?debug=1 affiche l erreur exacte et
  active les messages PHP.

## 7.21 — 16/12/2026
- Blocs et compétences présentés comme le référentiel : colonne verte pour les
  activités types (N° fiche AT), colonne jaune pour les compétences
  professionnelles (N° fiche CP), numérotation continue des CP.
- Le détail REAC (description, contexte, critères, savoir-faire, savoirs)
  reste replié dans chaque case jaune.
- Ordre de la fiche : identité et classements, référentiel REAC, tableau
  activités types et compétences, puis contenu XML.

## 7.20 — 16/12/2026
- Fiche en deux colonnes : identité à gauche (identifiant, intitulé abrégé, type,
  décision, effet, fin, apparitions), certificateur, classements, voies d accès,
  correspondances, conventions et partenaires à droite. Une seule colonne sur
  écran étroit.

## 7.19 — 16/12/2026
- Fiche : certificateur, ROME, NSF, Formacode, voies d accès et correspondances
  étaient vides parce que la méthode utilisée par la page ne les chargeait pas.
  Elles sont désormais reprises de la fiche complète.
- Le dépôt du REAC passe dans une modale ouverte par « Importer le REAC »
  (ou « Remplacer le REAC »), avec le champ de fichier et l explication du
  navigateur ; l aperçu du PDF a sa propre modale.

## 7.18 — 16/12/2026
- Nouvelle commande rncp:competences [--fiche=RNCP38667] : reconstruit la table
  rncp_competence à partir du texte LISTE_COMPETENCES des blocs. L export CSV
  n en contient aucune, donc tout réimport du socle vidait la table et la fiche
  affichait « 0 compétences ».
- À lancer après un réimport CSV ou après le complément XML, puis link:auto pour
  réaligner les rapprochements REAC sur les huit compétences.

## 7.17 — 16/12/2026
- Fiche : les compétences sont rattachées à leur bloc par identifiant et non par
  code. Le rapprochement par chaîne échouait, d où les blocs affichés avec
  « 0 compétences ».

## 7.16 — 16/12/2026
- Blocs affichés dans l ordre de leur code : BC01 avant BC02, quel que soit l ordre
  du fichier source.
- Compétences numérotées en continu sur la fiche : C1 à C4 dans le premier bloc,
- C5 à C8 dans le second, au lieu de repartir à 1 dans chaque bloc.
- Les compétences et les rapprochements sont triés par code de bloc : relancer
  link:auto pour réaligner les propositions faites avant ce correctif.

## 7.15 — 16/12/2026
- Fiche : une seule arborescence. Les sections « Blocs de compétences »,
  « Compétences » et « Référentiel REAC importé » fusionnent : chaque bloc
  contient ses compétences, chacune avec sa description, ses critères, ses
  savoir-faire et ses savoirs, sans doublon.
- La liste texte des compétences du bloc disparaît, puisqu elle répétait les
  compétences déjà détaillées en dessous.

## 7.14 — 16/12/2026
- Fiche : bouton « Aperçu du PDF » ouvrant une modale avec le REAC stocké, servi
  par index.php?reac=CODE (session obligatoire, lecture en ligne).
- Les 271 items du PDF s affichent enfin : la jointure des liens ignorait les
  rapprochements non validés, donc aucune compétence ne portait d items avant
  validation. Elle accepte désormais les propositions, en orange.
- Nouvelle section « Référentiel REAC importé » : les 8 compétences du PDF avec
  leurs critères, savoir-faire et savoirs, indépendamment des rapprochements.

## 7.13 — 16/12/2026
- Liste des certifications : pagination compacte (premier, précédent, fenêtre de 5
  pages, suivant, dernier) au lieu des 1 200 liens numérotés.
- Choix du nombre de lignes par page : 25, 50, 100 ou 500, conservé avec les
  filtres et la pagination.
- Colonne certificateur : premier nom tronqué suivi du nombre d autres, la liste
  complète restant en infobulle ; les doublons sont supprimés par la requête.

## 7.12 — 16/12/2026
- Cron : le socle CSV était rechargé à chaque passage, car la vérification cherchait
  source_kind csv alors que l import web enregistre rncp_csv. La requête accepte
  désormais les deux, ce qui rend le complément XML accessible au cron.
- Résumés : nouveau mode « nouveau », devenu le défaut. Il n envoie rien quand rien
  ne bouge : socle CSV identique, verrou déjà pris, archive déjà traitée. Il écrit
  encore sur une erreur, une tranche XML qui avance, une fin de traitement ou une
  archive fraîche.

## 7.11 — 16/12/2026
- Listes : les lignes dont le REAC est chargé passent sur fond vert, dans les
  certifications comme dans les favoris, avec une pastille REAC dans l intitulé
  des favoris.
- Nouveau filtre « REAC : tous / chargé / sans REAC » au-dessus du tableau des
  certifications, conservé dans la pagination.

## 7.10 — 16/12/2026
- Fiche : chaque compétence devient un accordéon refermable, avec le compte de ses
  critères, savoir-faire et savoirs dans le titre.
- Provenance visible : bordure verte et fond clair quand le lien REAC est validé,
  bordure orange pointillée quand il reste à valider, gris sans REAC. Chaque item
  porte une pastille REAC de la même couleur, et une légende ouvre la section.
- Les trois groupes (critères, savoir-faire, savoirs) restent en sous-accordéons.

## 7.9.1 — 16/12/2026
- REAC : le bouton « Télécharger depuis France Compétences » n apparaît plus que si
  le serveur sait convertir un PDF (pdftotext). Sur cet hébergement il fait
  échouer la conversion côté serveur : c est le dépôt de fichier qui prend le
  relais, avec extraction dans le navigateur. Le champ accepte de nouveau le PDF.

## 7.9 — 16/12/2026
- REAC : le PDF est désormais lu par le navigateur avec pdf.js embarqué
  (public/assets), le texte extrait est posté au serveur et enregistré comme
  reac.txt, le PDF restant conservé en reac.pdf. Ghostscript reste inutilisable
  sur ce PDF : il ne restitue que la ligne de pied de page malgré 64 pages lues.
- Serveur : accepte le champ reac_texte, contrôle de taille minimale, dépôt
  refusé sans conversion ni texte.

## 7.8 — 16/12/2026
- REAC : le PDF est accepté en dépôt et converti sur le serveur, sans dépendance
  obligatoire. Chaîne de repli : pdftotext s il existe, puis Ghostscript, puis un
  extracteur PDF en PHP pur (src/PdfText.php) qui décode les polices ToUnicode et
  reconstruit les lignes par ordonnée.
- Nouveau public/diag.php : environnement, extensions, binaires de conversion détectés,
  dossier temporaire, connexion à la base, sans afficher aucun secret.


## 7.7 — 16/12/2026
- Fiche : les compétences collées dans un même paragraphe, sans retour à la ligne, sont
  désormais séparées devant chaque verbe à l infinitif commençant par une majuscule
  (Préparer, Organiser, Mettre). Les virgules et points de liaison sont retirés en tête et
  en fin de ligne.


## 7.6 — 16/12/2026
- Fiche : la liste des compétences d un bloc s affiche en liste numérotée, une compétence
  par ligne, ouverte par défaut avec son décompte, au lieu d un bloc de texte. Les puces et
  numérotations déjà présentes dans le texte sont retirées, les doublons écartés.
- View::liste() fournit ce découpage, réutilisable par le futur écran de sous-cartes.


## 7.5 — 16/12/2026
- Page Mise à jour : téléversement direct de l archive zip, en plus du téléchargement par
  URL. Le fichier est contrôlé (signature zip, 50 Mo maximum), enregistré dans
  tmp/updates/ avec son empreinte, puis présenté avant écriture. Aucune URL ni empreinte
  à saisir : le pare-feu de l hébergeur ne bloque plus rien.


## 7.4 — 16/12/2026
- Page Mise à jour : affiche la version en cours, la date d écriture de version.txt et le
  début du CHANGELOG.md installé, sans attendre le téléchargement d une archive.


## 7.3 — 16/12/2026
- Import XML : le fragment de chaque fiche est lu avec readOuterXML() puis chargé dans un
  DOMDocument propre, au lieu de XMLReader::expand() qui rendait un document nul sur
  l hebergement mutualisé. C était la cause de l erreur DOMXPath.
- Le message d échec porte la mention « [moteur XML 7.3] », ce qui permet de vérifier que
  le fichier déployé est bien celui-ci.


## 7.2 — 16/12/2026
- Mise à jour : accepte aussi le lien de partage (paramètre file= du fragment) en plus du
  lien direct, et refuse tout téléchargement qui n est pas une archive zip, avec un
  message explicite au lieu d une empreinte différente.


## 7.1 — 16/12/2026
- Import XML : le fragment renvoyé par XMLReader::expand() n a pas de document
  propriétaire, ce qui faisait échouer DOMXPath (« null given ») dès la première fiche.
  L expansion se fait désormais dans un DOMDocument dédié, avec reconstruction du noeud
  si le document reste absent.


## 7.0 — 16/12/2026
- Page « Mise à jour » : téléchargement d une archive par lien https, empreinte SHA-256
  obligatoire, aperçu du journal des versions et du README, liste des fichiers à
  remplacer, sauvegarde des anciens fichiers dans tmp/updates/ avant écriture.
- `version.txt` pour comparer la version installée et la version proposée.

## 6.0 — 16/12/2026
- Onglet Mail : état de mail(), destinataire effectif, origine de l adresse, expéditeur,
  mode, et envoi d un message de test immédiat.

## 5.9 — 16/12/2026
- Résumé du cron adressé par défaut à security.operator_email quand cron.to est vide.
- Adresse invalide signalée dans cron.log au lieu d un silence.

## 5.8 — 16/12/2026
- Résumé d exécution du cron par mail : sujet avec état et position, corps avec les
  lignes du passage et le lien vers le Journal ; modes toujours, erreurs, fin.

## 5.7 — 16/12/2026
- Onglet Journal : 200 à 20 000 dernières lignes de tmp/cron.log, filtre libre, export.
- Archives séparées en socle CSV et complément XML ; le téléchargement XML fonctionne
  (le motif acceptait pas les points du nom export-fiches-rncp-vX.Y-DATE.zip).

## 5.6 — 16/12/2026
- Schémas 004 et 005 : plus de collation imposée, la clé étrangère vers rncp_certification
  passe sur une base dont la collation diffère.

## 5.4 — 16/12/2026
- Commande rncp:poursuite : socle CSV puis complément XML par tranches reprenables,
  curseur audit_curseur, verrou anti-chevauchement, archive décompressée une seule fois.
