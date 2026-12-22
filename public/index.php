<?php
declare(strict_types=1);

$root = dirname(__DIR__);
spl_autoload_register(static function (string $class) use ($root): void {
    $file = $root . '/src/' . $class . '.php';
    if (is_file($file)) {
        require $file;
    }
});

$configFile = $root . '/config.php';
if (!is_file($configFile)) {
    http_response_code(500);
    exit('config.php absent : copier config.example.php');
}
if (isset($_GET['debug'])) {
    ini_set('display_errors', '1');
    ini_set('display_startup_errors', '1');
    error_reporting(E_ALL);
}

$config = require $configFile;

$auth = new Auth($config);
$auth->start();

if (isset($_GET['logout'])) {
    $auth->logout();
    header('Location: index.php');
    exit;
}

$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['key'])) {
    if ($auth->login((string) $_POST['key'])) {
        header('Location: index.php?p=dashboard');
        exit;
    }
    $error = $auth->configured()
        ? 'Clé refusée. Après six tentatives, attendez dix minutes.'
        : 'Aucune clé exploitable dans config.php : la valeur doit faire au moins 16 caractères et ne pas être l exemple.';
}

if (!$auth->check()) {
    View::header('Connexion', false);
    echo '<div class="login"><h1>Base tampon RNCP</h1>';
    if (!$auth->configured()) {
        echo '<div class="err">Renseigner une clé secrète dans config.php, rubrique security.</div>';
    }
    if ($error !== null) {
        echo '<div class="err">' . View::e($error) . '</div>';
    }
    echo '<p class="muted">Accès réservé. Saisir la clé de configuration.</p>';
    echo '<form method="post"><input type="password" name="key" autocomplete="off" autofocus style="width:100%;box-sizing:border-box;margin-bottom:.6rem">';
    echo '<button type="submit" style="width:100%">Entrer</button></form></div>';
    View::footer();
    exit;
}

if (isset($_GET['pdf']) || (isset($_GET['reac']) && preg_match('/^(RNCP|RS)[0-9]{3,6}$/i', (string) $_GET['reac']))) {
    $valeurPdf = (string) ($_GET['pdf'] ?? $_GET['reac'] ?? '');
    $numeroReac = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $valeurPdf));
    $cheminReac = rtrim((string) $config['paths']['tmp'], '/') . '/' . $numeroReac . '/reac.pdf';
    if (!preg_match('/^(RNCP|RS)[0-9]{3,6}$/', $numeroReac) || !is_file($cheminReac)) {
        http_response_code(404);
        exit('Aucun PDF enregistré pour ' . $numeroReac . '.');
    }
    header('Content-Type: application/pdf');
    header('Content-Disposition: inline; filename="' . $numeroReac . '-reac.pdf"');
    header('Content-Length: ' . (string) filesize($cheminReac));
    header('X-Content-Type-Options: nosniff');
    readfile($cheminReac);
    exit;
}

if (isset($_GET['journal'])) {
    $journal = new Journal($config);
    if (!$journal->present()) {
        http_response_code(404);
        exit('Journal absent.');
    }
    $nombre = (int) ($_GET['n'] ?? 1000);
    $extrait = $journal->dernieres($nombre, (string) ($_GET['q'] ?? ''));
    header('Content-Type: text/plain; charset=utf-8');
    header('Content-Disposition: attachment; filename="cron-' . date('Ymd-Hi') . '.log"');
    foreach ($extrait['lignes'] as $ligne) {
        echo $ligne . "\n";
    }
    exit;
}

if (isset($_GET['dl'])) {
    $nom = basename((string) $_GET['dl']);
    $chemin = rtrim((string) $config['paths']['tmp'], '/') . '/' . $nom;
    if (!preg_match('/^export-fiches-[a-z0-9._\-]+\.zip$/i', $nom) || !is_file($chemin)) {
        http_response_code(404);
        exit('Archive introuvable.');
    }
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="' . $nom . '"');
    header('Content-Length: ' . (string) filesize($chemin));
    readfile($chemin);
    exit;
}

try {
    Migrations::auto($config);
    $repository = new Repository(Db::pdo($config['db']));
    $operatorId = $repository->ensureOperator(
        (string) ($config['security']['operator_name'] ?? 'Administrateur'),
        (string) ($config['security']['operator_email'] ?? 'admin@local')
    );
} catch (Throwable $e) {
    View::header('Base incomplète', false);
    echo '<div class="login" style="max-width:640px"><h1>Base incomplète</h1>';
    echo '<div class="err">' . View::e($e->getMessage()) . '</div>';
    echo '<p>Le schéma n est pas entièrement installé. Ouvrir <a href="install.php">install.php</a> '
        . 'et saisir la clé de configuration pour créer les objets manquants.</p>';
    echo '<p class="muted">Ne pas importer les scripts SQL à la main dans phpMyAdmin : '
        . 'l installateur les applique dans l ordre et ignore ce qui existe déjà.</p></div>';
    View::footer();
    exit;
}
$csrf = $auth->csrf();
$etiquettes = new Etiquettes(Db::pdo($config['db']));
$page = (string) ($_GET['p'] ?? 'dashboard');
$message = null;
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
if (is_array($flash)) {
    if (($flash['type'] ?? '') === 'err') {
        $error = (string) ($flash['text'] ?? '');
    } else {
        $message = (string) ($flash['text'] ?? '');
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!$auth->checkCsrf(isset($_POST['csrf']) ? (string) $_POST['csrf'] : null)) {
        $error = 'Jeton de formulaire invalide, action ignorée.';
    } else {
        $action = (string) $_POST['action'];
        $target = (string) ($_POST['numero'] ?? '');
        if (($action === 'checklist_add' || $action === 'checklist_del') && $target !== '') {
            try {
                $pdoLigne = Db::pdo($config['db']);
                if ($action === 'checklist_add') {
                    Checklist::ajouter(
                        $pdoLigne,
                        (int) ($_POST['competence'] ?? 0),
                        $target,
                        (string) ($_POST['type'] ?? 'critere'),
                        (string) ($_POST['libelle'] ?? '')
                    );
                } else {
                    Checklist::supprimer($pdoLigne, (int) ($_POST['ligne'] ?? 0));
                }
                $_SESSION['flash'] = ['type' => 'ok', 'text' => 'Check-list mise à jour.'];
            } catch (Throwable $e) {
                $_SESSION['flash'] = ['type' => 'err', 'text' => 'Check-list : ' . $e->getMessage()];
            }
            header('Location: index.php?p=fiche&n=' . urlencode($target) . '#programme');
            exit;
        }
        if ($action === 'generer_programme' && $target !== '') {
            try {
                $genere = Programme::generer(Db::pdo($config['db']), $target);
                $_SESSION['flash'] = ['type' => 'ok', 'text' => 'Programme généré pour ' . $genere['fiche']
                    . ' : ' . $genere['themes'] . ' thème(s) et ' . $genere['competences'] . ' compétence(s) ajoutés.'];
            } catch (Throwable $e) {
                $_SESSION['flash'] = ['type' => 'err', 'text' => 'Génération impossible : ' . $e->getMessage()];
            }
            header('Location: index.php?p=fiche&n=' . urlencode($target));
            exit;
        }
        if ($action === 'favori' && $target !== '') {
            $etat = $repository->toggleFavori($operatorId, $target);
            if ((string) ($_POST['retour_page'] ?? '') === 'fiche') {
                header('Location: index.php?p=fiche&n=' . urlencode($target));
                exit;
            }
            header('Location: index.php?p=certifications&msg=' . ($etat ? 'fav' : 'unfav'));
            exit;
        }
        if (in_array($action, ['valider_lien', 'refuser_lien', 'retablir_lien'], true)) {
            $lien = (int) ($_POST['id'] ?? 0);
            if ($action === 'valider_lien') {
                $repository->validerLien($lien);
            } elseif ($action === 'refuser_lien') {
                $repository->refuserLien($lien);
            } else {
                $repository->retablirLien($lien);
            }
            if ((string) ($_POST['retour_page'] ?? '') === 'fiche') {
                $_SESSION['flash'] = ['type' => 'ok', 'text' => 'Lien REAC mis a jour.'];
                header('Location: index.php?p=fiche&n=' . urlencode((string) ($_POST['n'] ?? '')));
                exit;
            }
            $retour = (string) ($_POST['retour'] ?? 'attente');
            if (!in_array($retour, ['attente', 'valide', 'refuse', 'tous'], true)) {
                $retour = 'attente';
            }
            header('Location: index.php?p=liens&s=' . $retour . '&msg=' . $action);
            exit;
        }
        if ($action === 'reac_upload' && $target !== '') {
            try {
                if (!isset($_FILES['reac']) || (int) $_FILES['reac']['error'] !== UPLOAD_ERR_OK) {
                    throw new RuntimeException('Aucun fichier reçu, ou envoi interrompu.');
                }
                $fichier = $_FILES['reac'];
                if ((int) $fichier['size'] > 26214400) {
                    throw new RuntimeException('Fichier trop volumineux : 25 Mo maximum.');
                }
                $extension = strtolower((string) pathinfo((string) $fichier['name'], PATHINFO_EXTENSION));
                if (!in_array($extension, ['pdf', 'txt'], true)) {
                    throw new RuntimeException('Format attendu : PDF ou TXT.');
                }
                $texteNavigateur = isset($_POST['reac_texte']) ? trim((string) $_POST['reac_texte']) : '';
                if (strlen($texteNavigateur) < 500) {
                    $texteNavigateur = '';
                }
                $dossier = rtrim((string) $config['paths']['tmp'], '/') . '/' . $target;
                if (!is_dir($dossier) && !mkdir($dossier, 0775, true) && !is_dir($dossier)) {
                    throw new RuntimeException('Dossier impossible : ' . $dossier);
                }
                $destination = $dossier . '/envoi-' . date('YmdHis') . '.' . $extension;
                if (!move_uploaded_file((string) $fichier['tmp_name'], $destination)) {
                    throw new RuntimeException('Enregistrement du fichier impossible.');
                }
                $importer = new ReacImporter(Db::pdo($config['db']), $config, new ReacParser());
                $note = '';
                if ($extension === 'pdf' && $texteNavigateur !== '') {
                    $importer->stocker($destination, $target, 'pdf');
                    $texteTemporaire = $dossier . '/texte-' . date('YmdHis') . '.txt';
                    if (file_put_contents($texteTemporaire, $texteNavigateur) === false) {
                        throw new RuntimeException('Écriture du texte extrait impossible.');
                    }
                    $resultat = $importer->importText($texteTemporaire, $target, 'upload', null);
                    @unlink($texteTemporaire);
                    $note = ' (texte extrait par le navigateur, PDF conservé)';
                } elseif ($extension === 'pdf') {
                    $resultat = $importer->importPdf($destination, $target, 'upload', null);
                } else {
                    $resultat = $importer->importText($destination, $target, 'upload', null);
                }
                if (($resultat['fichier'] ?? '') !== $destination && is_file($destination)) {
                    @unlink($destination);
                }
                $_SESSION['flash'] = ['type' => 'ok', 'text' => $resultat['already']
                    ? 'Ce référentiel avait déjà été importé (même empreinte).'
                    : 'REAC importé' . $note . ' : ' . $resultat['competences'] . ' compétences et ' . ($resultat['items'] ?? 0) . ' items. Liens proposés à valider.'];
            } catch (Throwable $e) {
                $_SESSION['flash'] = ['type' => 'err', 'text' => 'Import REAC impossible : ' . $e->getMessage()];
            }
            header('Location: index.php?p=fiche&n=' . urlencode($target));
            exit;
        }
        if ($action === 'migration_reappliquer') {
            $version = (int) ($_POST['version'] ?? 0);
            try {
                $migrationsRe = new Migrations(Db::pdo($config['db']), (string) ($config['paths']['schema'] ?? dirname(__DIR__) . '/schema'));
                $migrationsRe->reinitialiser($version);
                $resultatRe = $migrationsRe->appliquer();
                $_SESSION['flash'] = ['type' => 'ok', 'text' => 'Schéma ' . $version . ' rejoué : '
                    . (implode(', ', $resultatRe['appliquees']) !== '' ? implode(', ', $resultatRe['appliquees']) : 'rien à appliquer') . '.'];
            } catch (Throwable $e) {
                $_SESSION['flash'] = ['type' => 'err', 'text' => 'Schéma ' . $version . ' en échec : ' . $e->getMessage()];
            }
            header('Location: index.php?p=' . (($_POST['retour'] ?? '') === 'etiquettes' ? 'etiquettes' : 'deploiement'));
            exit;
        }
        if ($action === 'migration_appliquer') {
            try {
                $migrations = new Migrations(Db::pdo($config['db']), (string) ($config['paths']['schema'] ?? dirname(__DIR__) . '/schema'));
                $resultatMigration = $migrations->appliquer();
                $_SESSION['flash'] = ['type' => 'ok', 'text' => $resultatMigration['appliquees'] === []
                    ? 'Aucune migration en attente.'
                    : 'Migration appliquée : ' . implode(', ', $resultatMigration['appliquees']) . '.'];
            } catch (Throwable $e) {
                $_SESSION['flash'] = ['type' => 'err', 'text' => 'Migration impossible : ' . $e->getMessage()];
            }
            header('Location: index.php?p=' . (($_POST['retour'] ?? '') === 'etiquettes' ? 'etiquettes' : 'maj'));
            exit;
        }
        if ($action === 'pull') {
            $_SESSION['pull_sortie'] = Suivi::pull();
            header('Location: index.php?p=deploiement');
            exit;
        }
        if ($action === 'entretien') {
            $rapportEntretien = Entretien::auto($config);
            $_SESSION['flash'] = ['type' => 'ok', 'text' => implode(' ', $rapportEntretien)];
            header('Location: index.php?p=imports');
            exit;
        }
        if ($action === 'maj_preparer') {
            try {
                $updater = new Updater($config, dirname(__DIR__));
                $archive = $updater->telecharger((string) ($_POST['url'] ?? ''), (string) ($_POST['sha256'] ?? ''));
                $_SESSION['maj_archive'] = $archive['path'];
                $_SESSION['flash'] = ['type' => 'ok', 'text' => 'Archive téléchargée, empreinte vérifiée. Vérifier l aperçu avant d appliquer.'];
            } catch (Throwable $e) {
                $_SESSION['maj_archive'] = null;
                $_SESSION['flash'] = ['type' => 'err', 'text' => 'Mise à jour impossible : ' . $e->getMessage()];
            }
            header('Location: index.php?p=maj');
            exit;
        }
        if ($action === 'maj_televerser') {
            try {
                $updater = new Updater($config, dirname(__DIR__));
                $archive = $updater->deposer((array) ($_FILES['archive'] ?? []));
                $_SESSION['maj_archive'] = $archive['path'];
                $_SESSION['flash'] = ['type' => 'ok', 'text' => 'Archive reçue, empreinte ' . $archive['sha256'] . '. Vérifier l aperçu avant d appliquer.'];
            } catch (Throwable $e) {
                $_SESSION['maj_archive'] = null;
                $_SESSION['flash'] = ['type' => 'err', 'text' => 'Téléversement refusé : ' . $e->getMessage()];
            }
            header('Location: index.php?p=maj');
            exit;
        }
        if ($action === 'maj_appliquer') {
            $cheminMaj = (string) ($_SESSION['maj_archive'] ?? '');
            try {
                if ($cheminMaj === '' || !is_file($cheminMaj)) {
                    throw new RuntimeException('Aucune archive préparée : recommencer le téléchargement.');
                }
                $updater = new Updater($config, dirname(__DIR__));
                $resultatMaj = $updater->appliquer($cheminMaj);
                $_SESSION['maj_archive'] = null;
                $_SESSION['flash'] = ['type' => 'ok', 'text' => $resultatMaj['ecrits'] . ' fichier(s) mis à jour. '
                    . 'Anciens fichiers conservés dans tmp/updates/' . basename($resultatMaj['sauvegarde']) . '.'];
            } catch (Throwable $e) {
                $_SESSION['flash'] = ['type' => 'err', 'text' => 'Application impossible : ' . $e->getMessage()];
            }
            header('Location: index.php?p=maj');
            exit;
        }
        if ($action === 'maj_annuler') {
            $_SESSION['maj_archive'] = null;
            $_SESSION['flash'] = ['type' => 'ok', 'text' => 'Archive écartée, aucun fichier modifié.'];
            header('Location: index.php?p=maj');
            exit;
        }
        if ($action === 'mail_test') {
            $adresseTest = trim((string) ($_POST['adresse'] ?? ''));
            if ($adresseTest === '') {
                $adresseTest = CronMail::destinataire($config);
            }
            $resultatTest = CronMail::tester($config, $adresseTest);
            $_SESSION['flash'] = ['type' => $resultatTest['ok'] ? 'ok' : 'err', 'text' => $resultatTest['message']];
            header('Location: index.php?p=mail');
            exit;
        }
        if ($action === 'etiquette_auto') {
            $resultatAuto = $etiquettes->proposerFavoris();
            $_SESSION['flash'] = ['type' => 'ok', 'text' => $resultatAuto['propositions'] . ' proposition(s) sur '
                . $resultatAuto['fiches'] . ' fiche(s) favorite(s).'];
            header('Location: index.php?p=etiquettes&onglet=propositions');
            exit;
        }
        if ($action === 'etiquette_save') {
            $secteursEnvoyes = (array_key_exists('secteurs', $_POST) || isset($_POST['secteurs_poses']))
                ? array_map('intval', (array) ($_POST['secteurs'] ?? []))
                : null;
            $resultatSave = $etiquettes->enregistrerEtiquette($_POST, $secteursEnvoyes);
            $_SESSION['flash'] = ['type' => str_starts_with($resultatSave, 'etiquette enregistree') ? 'ok' : 'err', 'text' => $resultatSave];
            header('Location: index.php?p=etiquettes&onglet=etiquettes');
            exit;
        }
        if ($action === 'etiquette_delete') {
            $resultatSuppression = $etiquettes->supprimerEtiquette((int) ($_POST['id'] ?? 0));
            $_SESSION['flash'] = ['type' => str_starts_with($resultatSuppression, 'etiquette supprimee') ? 'ok' : 'err', 'text' => $resultatSuppression];
            header('Location: index.php?p=etiquettes&onglet=etiquettes');
            exit;
        }
        if ($action === 'etiquette_desactiver') {
            $cibleEtiquette = $etiquettes->etiquette((int) ($_POST['id'] ?? 0));
            if ($cibleEtiquette !== null) {
                $bascule = (int) $cibleEtiquette['actif'] === 1 ? 0 : 1;
                $etiquettes->enregistrerEtiquette(array_merge($cibleEtiquette, ['actif' => $bascule]), $etiquettes->secteursDe((int) $cibleEtiquette['id']));
                $_SESSION['flash'] = ['type' => 'ok', 'text' => $bascule === 1 ? 'Etiquette reactivee.' : 'Etiquette desactivee.'];
            }
            header('Location: index.php?p=etiquettes&onglet=etiquettes');
            exit;
        }
        if ($action === 'secteur_save') {
            $resultatSecteur = $etiquettes->enregistrerSecteur($_POST);
            $_SESSION['flash'] = ['type' => str_starts_with($resultatSecteur, 'secteur refuse') ? 'err' : 'ok', 'text' => $resultatSecteur];
            header('Location: index.php?p=etiquettes&onglet=secteurs');
            exit;
        }
        if ($action === 'secteur_delete') {
            $resultatSecteurSuppression = $etiquettes->supprimerSecteur((int) ($_POST['id'] ?? 0));
            $_SESSION['flash'] = ['type' => str_starts_with($resultatSecteurSuppression, 'secteur supprime') ? 'ok' : 'err', 'text' => $resultatSecteurSuppression];
            header('Location: index.php?p=etiquettes&onglet=secteurs');
            exit;
        }
        if ($action === 'volume_save' || $action === 'volume_simuler' || $action === 'volume_valider') {
            $numeroVolumeAction = trim((string) ($_POST['n'] ?? ''));
            $etatVolumeAction = $numeroVolumeAction === '' ? ['pret' => false, 'motifs' => ['fiche absente']] : $etiquettes->preparation($numeroVolumeAction);
            $retourFiche = (string) ($_POST['retour_page'] ?? '') === 'fiche';
            if (!$etatVolumeAction['pret']) {
                $_SESSION['flash'] = ['type' => 'err', 'text' => ($action === 'volume_valider' ? 'Validation refusée : ' : 'Enregistrement refusé : ')
                    . implode(' ; ', $etatVolumeAction['motifs']) . '.'];
                header('Location: ' . ($retourFiche
                    ? 'index.php?p=fiche&n=' . urlencode($numeroVolumeAction)
                    : 'index.php?p=etiquettes&onglet=volumes&n=' . urlencode($numeroVolumeAction)));
                exit;
            }
            if ($action === 'volume_valider') {
                $resultatValidation = $etiquettes->validerVolume($numeroVolumeAction);
                if ($resultatValidation === 'volume valide') {
                    $_SESSION['flash'] = ['type' => 'ok', 'text' => 'Volume validé : il est disponible dans KompBoard.'];
                } else {
                    $_SESSION['flash'] = ['type' => 'err', 'text' => $resultatValidation === 'volume absent'
                        ? 'Enregistrez un volume horaire avant de le valider.'
                        : 'Ce volume ne peut pas être validé.'];
                }
                header('Location: ' . ($retourFiche
                    ? 'index.php?p=fiche&n=' . urlencode($numeroVolumeAction)
                    : 'index.php?p=etiquettes&onglet=volumes&n=' . urlencode($numeroVolumeAction)));
                exit;
            }
            $heuresEnregistrees = (float) ($_POST['heures'] ?? 600);
            $etiquettes->enregistrerVolume($numeroVolumeAction, $heuresEnregistrees, (string) ($_POST['mode'] ?? 'heures'));
            $_SESSION['flash'] = ['type' => 'ok', 'text' => 'Volume enregistré sur '
                . (int) round($heuresEnregistrees) . ' h : validez-le pour le rendre disponible dans KompBoard.'];
            header('Location: ' . ($retourFiche
                ? 'index.php?p=fiche&n=' . urlencode($numeroVolumeAction)
                : 'index.php?p=etiquettes&onglet=volumes&n=' . urlencode($numeroVolumeAction)));
            exit;
        }
        if ($action === 'etiquette') {
            $repository->traiterProposition((int) ($_POST['id'] ?? 0), (string) ($_POST['statut'] ?? ''), $operatorId);
            header('Location: index.php?p=etiquettes&msg=etiquette');
            exit;
        }
    }
}

$messages = [
    'fav' => 'Fiche ajoutée aux favoris.',
    'unfav' => 'Fiche retirée des favoris.',
    'valide' => 'Lien validé : il apparaît désormais dans les vues de travail.',
    'refuse' => 'Proposition de lien supprimée.',
    'etiquette' => 'Proposition traitée.',
];
$msgKey = isset($_GET['msg']) ? (string) $_GET['msg'] : '';
if ($msgKey !== '' && isset($messages[$msgKey])) {
    $message = $messages[$msgKey];
}

View::header('Backoffice', true, $page === 'fiche' ? 'certifications' : $page);
if ($message !== null) {
    echo '<div class="msg">' . View::e($message) . '</div>';
}
if ($error !== null) {
    echo '<div class="err">' . View::e($error) . '</div>';
}

if ($page === 'dashboard') {
    $stats = $repository->stats();
    echo '<h1>Tableau de bord</h1><div class="cards">';
    $cards = [
        ['Certifications', $stats['certifications']],
        ['Actives', $stats['actives']],
        ['Compétences', $stats['competences']],
        ['Liens à valider', $stats['liens_a_valider']],
        ['Liens validés', $stats['liens_valides']],
        ['Anomalies ouvertes', $stats['anomalies_ouvertes']],
    ];
    foreach ($cards as $card) {
        echo '<div class="card"><div class="n">' . (int) $card[1] . '</div><div class="l">' . View::e($card[0]) . '</div></div>';
    }
    echo '</div>';
    Suivi::carte();
    $nbFavoris = count($repository->favoris($operatorId));
    echo '<p class="muted">Périmètre de l organisme : ' . (int) $nbFavoris . ' certification(s) en favori. '
        . 'Le REAC n est à charger que pour celles-ci — <a href="?p=certifications">les sélectionner</a>, '
        . 'puis ouvrir chaque fiche.</p>';

    echo '<h2>Derniers imports</h2><table><thead><tr><th>Source</th><th>Début</th><th>Statut</th><th>Lignes</th><th>Message</th></tr></thead><tbody>';
    foreach ($repository->imports(8) as $run) {
        echo '<tr><td>' . View::e($run['source_kind']) . '</td><td>' . View::e($run['started_at']) . '</td>'
            . '<td><span class="tag ' . ($run['status'] === 'ok' ? 'ok' : ($run['status'] === 'running' ? 'warn' : 'ko')) . '">' . View::e($run['status']) . '</span></td>'
            . '<td>' . View::e((string) $run['rows_written']) . '</td><td class="muted">' . View::e((string) $run['message']) . '</td></tr>';
    }
    echo '</tbody></table>';

    $anomalies = array_slice($repository->anomalies(50), 0, 10);
    echo '<h2>Anomalies ouvertes</h2>';
    if ($anomalies === []) {
        echo '<p class="muted">Aucune anomalie ouverte.</p>';
    } else {
        echo '<table><thead><tr><th>Gravité</th><th>Type</th><th>Fiche</th><th>Message</th><th>Détectée</th></tr></thead><tbody>';
        foreach ($anomalies as $anomalie) {
            echo '<tr><td><span class="tag ' . ($anomalie['gravite'] === 'bloquante' ? 'ko' : 'warn') . '">' . View::e($anomalie['gravite']) . '</span></td>'
                . '<td>' . View::e($anomalie['type']) . '</td>'
                . '<td>' . View::e((string) $anomalie['numero_fiche']) . '</td>'
                . '<td>' . View::e($anomalie['message']) . '</td>'
                . '<td class="muted">' . View::e($anomalie['detectee_le']) . '</td></tr>';
        }
        echo '</tbody></table>';
    }
} elseif ($page === 'certifications') {
    $vues = [
        'actives' => ['etat' => 'ACTIVE', 'echues' => 'exclure', 'inactives' => false],
        'actives_tout' => ['etat' => 'ACTIVE', 'echues' => 'inclure', 'inactives' => false],
        'archivees' => ['etat' => '', 'echues' => 'seules', 'inactives' => true],
        'inactives' => ['etat' => 'INACTIVE', 'echues' => 'inclure', 'inactives' => true],
        'toutes' => ['etat' => '', 'echues' => 'inclure', 'inactives' => true],
    ];
    $vue = trim((string) ($_GET['vue'] ?? 'actives'));
    if (!isset($vues[$vue])) {
        $vue = 'actives';
    }
    $filters = [
        'q' => trim((string) ($_GET['q'] ?? '')),
        'source' => trim((string) ($_GET['source'] ?? '')),
        'niveau' => trim((string) ($_GET['niveau'] ?? '')),
        'matiere' => trim((string) ($_GET['matiere'] ?? '')),
        'etat' => $vues[$vue]['etat'],
        'certificateur' => trim((string) ($_GET['certificateur'] ?? '')),
        'reac' => trim((string) ($_GET['reac'] ?? '')),
        'inactives' => $vues[$vue]['inactives'],
        'echues' => $vues[$vue]['echues'],
        'jours' => 365,
    ];
    $pageNum = max(1, (int) ($_GET['page'] ?? 1));
    $parPage = (int) ($_GET['par'] ?? 25);
    $perPage = in_array($parPage, [25, 50, 100, 500], true) ? $parPage : 25;
    $rows = $repository->search($filters, $perPage, ($pageNum - 1) * $perPage);
    $total = $repository->total($filters);

    echo '<h1>Certifications</h1><form class="filters" method="get">';
    echo '<input type="hidden" name="p" value="certifications">';
    echo '<input name="q" placeholder="Intitulé ou code" value="' . View::e($filters['q']) . '">';
    echo '<select name="source" onchange="this.form.submit()"><option value="">Toutes sources</option>';
    foreach (['rncp' => 'RNCP', 'education_nationale' => 'Programme collège'] as $valeurSource => $libelleSource) {
        $selected = $filters['source'] === $valeurSource ? ' selected' : '';
        echo '<option value="' . $valeurSource . '"' . $selected . '>' . $libelleSource . '</option>';
    }
    echo '</select><select name="niveau" onchange="this.form.submit()"><option value="">Tous niveaux</option>';
    $niveauxSource = $repository->niveaux($filters['source']);
    if ($filters['niveau'] !== '' && !in_array($filters['niveau'], $niveauxSource, true)) {
        $filters['niveau'] = '';
    }
    foreach ($niveauxSource as $niveau) {
        $selected = $filters['niveau'] === (string) $niveau ? ' selected' : '';
        $libelleNiveau = preg_match('/^(\d)E$/', (string) $niveau) === 1 ? substr((string) $niveau, 0, 1) . 'e' : (string) $niveau;
        echo '<option value="' . View::e($niveau) . '"' . $selected . '>Niveau ' . View::e($libelleNiveau) . '</option>';
    }
    echo '</select>';
    if ($filters['source'] === '') {
        echo '<span class="muted" style="align-self:center">Choisissez une source : certificateur, REAC et état pour le RNCP ; matière pour les programmes.</span>';
    }
    if ($filters['source'] === 'rncp') {
        echo '<select name="vue" onchange="this.form.submit()">';
        $libellesVue = [
            'actives' => 'Actives',
            'actives_tout' => 'Actives, échues comprises',
            'archivees' => 'Archivées (fin > 1 an)',
            'inactives' => 'Inactives',
            'toutes' => 'Tous états',
        ];
        foreach ($libellesVue as $valeurVue => $libelleVue) {
            echo '<option value="' . $valeurVue . '"' . ($vue === $valeurVue ? ' selected' : '') . '>' . $libelleVue . '</option>';
        }
        echo '</select><select name="certificateur" onchange="this.form.submit()"><option value="">Tous certificateurs</option>';
        foreach ($repository->certificateurs() as $certificateur) {
            $selected = $filters['certificateur'] === (string) $certificateur['siret'] ? ' selected' : '';
            echo '<option value="' . View::e($certificateur['siret']) . '"' . $selected . '>'
                . View::e(mb_substr((string) $certificateur['nom'], 0, 40)) . ' (' . (int) $certificateur['nb'] . ')</option>';
        }
        echo '</select><select name="reac" onchange="this.form.submit()"><option value="">REAC : tous</option>';
        foreach (['oui' => 'REAC chargé', 'non' => 'sans REAC'] as $valeurReac => $libelleReac) {
            echo '<option value="' . $valeurReac . '"' . ($filters['reac'] === $valeurReac ? ' selected' : '') . '>' . $libelleReac . '</option>';
        }
        echo '</select>';
    }
    if ($filters['source'] === 'education_nationale') {
        $matieresDispo = $repository->matieres();
        if ($filters['matiere'] !== '' && !in_array($filters['matiere'], $matieresDispo, true)) {
            $filters['matiere'] = '';
        }
        if ($matieresDispo === []) {
            echo '<span class="muted" style="align-self:center">Aucune matière enregistrée : lancez install.php.</span>';
        } else {
            echo '<select name="matiere" onchange="this.form.submit()"><option value="">Toutes matières</option>';
            foreach ($matieresDispo as $matiereDispo) {
                echo '<option value="' . View::e($matiereDispo) . '"' . ($filters['matiere'] === $matiereDispo ? ' selected' : '') . '>' . View::e($matiereDispo) . '</option>';
            }
            echo '</select>';
        }
        echo '<input type="hidden" name="vue" value="toutes">';
    }
    echo '<button type="submit">Filtrer</button>';
    echo '<a href="?p=certifications" style="align-self:center;font-size:13px">Réinitialiser</a></form>';
    echo '<p class="muted">' . (int) $total . ' fiche(s).</p>';
    echo '<table><thead><tr><th></th><th>Code</th><th>Intitulé</th><th>Niveau</th><th>Type</th><th>Certificateur</th><th>État</th><th>Comp.</th><th>REAC</th><th>Fin</th></tr></thead><tbody>';
    foreach ($rows as $row) {
        $favori = $repository->isFavori($operatorId, (string) $row['numero_fiche']);
        $certNoms = array_values(array_unique(array_filter(array_map('trim', explode(' / ', (string) ($row['certificateurs'] ?? ''))))));
        $certAff = '—';
        if ($certNoms !== []) {
            $certAff = mb_substr($certNoms[0], 0, 40) . (mb_strlen($certNoms[0]) > 40 ? '…' : '');
            if (count($certNoms) > 1) {
                $certAff .= ' +' . (count($certNoms) - 1);
            }
        }
        echo '<tr class="' . (!empty($row['reac']) ? 'reac-oui' : '') . '"><td><form method="post" style="margin:0">' . View::csrfField($csrf)
            . '<input type="hidden" name="action" value="favori"><input type="hidden" name="numero" value="' . View::e($row['numero_fiche']) . '">'
            . '<button class="small ' . ($favori ? '' : 'ghost') . '" title="Favori">' . ($favori ? '★' : '☆') . '</button></form></td>'
            . '<td><a href="?p=fiche&amp;n=' . urlencode((string) $row['numero_fiche']) . '">' . View::e($row['numero_fiche']) . '</a></td>'
            . '<td>' . View::e($row['intitule'])
            . ((string) ($row['source'] ?? 'rncp') === 'education_nationale' ? ' <span class="tag">collège</span> <span class="tag ok">BO</span>' : '') . '</td>'
            . '<td>' . View::e((string) $row['niveau_code']) . '</td>'
            . '<td class="muted">' . View::e((string) $row['type_enregistrement']) . '</td>'
            . '<td class="muted" title="' . View::e((string) ($row['certificateurs'] ?? '')) . '">' . View::e($certAff) . '</td>'
            . '<td><span class="tag ' . ($row['actif'] === 'ACTIVE' ? 'ok' : 'ko') . '">' . View::e((string) $row['actif']) . '</span></td>'
            . '<td>' . (int) $row['nb_competences'] . '</td>'
            . '<td>' . (!empty($row['reac']) ? '<span class="tag ok">oui</span>' : '<span class="tag">non</span>') . '</td>'
            . '<td class="muted" style="' . View::couleurFin((string) ($row['date_fin_enregistrement'] ?? '')) . '">'
            . View::e((string) $row['date_fin_enregistrement']) . '</td></tr>';
    }
    echo '</tbody></table>';
    $champsParPage = [
        'p' => 'certifications',
        'q' => $filters['q'],
        'source' => $filters['source'],
        'niveau' => $filters['niveau'],
        'vue' => $vue,
        'matiere' => $filters['matiere'],
        'certificateur' => $filters['certificateur'],
        'reac' => $filters['reac'],
    ];
    echo '<form method="get" class="pager-par">';
    foreach ($champsParPage as $nomChamp => $valeurChamp) {
        if ((string) $valeurChamp === '') {
            continue;
        }
        echo '<input type="hidden" name="' . View::e($nomChamp) . '" value="' . View::e((string) $valeurChamp) . '">';
    }
    echo '<span class="muted">Afficher</span><select name="par" onchange="this.form.submit()">';
    foreach ([25, 50, 100, 500] as $taillePage) {
        echo '<option value="' . $taillePage . '"' . ($perPage === $taillePage ? ' selected' : '') . '>' . $taillePage . '</option>';
    }
    echo '</select><span class="muted">par page</span></form>';
    $derniere = max(1, (int) ceil($total / $perPage));
    if ($derniere > 1) {
        $base = ['p' => 'certifications', 'q' => $filters['q'], 'source' => $filters['source'], 'niveau' => $filters['niveau'], 'vue' => $vue, 'matiere' => $filters['matiere'], 'certificateur' => $filters['certificateur'], 'reac' => $filters['reac'], 'par' => $perPage];
        $lienPage = static function (int $n) use ($base): string {
            return '?' . http_build_query($base + ['page' => $n]);
        };
        echo '<div class="pager">';
        if ($pageNum > 1) {
            echo '<a href="' . $lienPage(1) . '">« Premier</a><a href="' . $lienPage($pageNum - 1) . '">‹ Précédent</a>';
        }
        $debutPage = max(1, $pageNum - 2);
        $finPage = min($derniere, $pageNum + 2);
        for ($i = $debutPage; $i <= $finPage; $i++) {
            echo $i === $pageNum ? '<strong class="cur">' . $i . '</strong>' : '<a href="' . $lienPage($i) . '">' . $i . '</a>';
        }
        if ($pageNum < $derniere) {
            echo '<a href="' . $lienPage($pageNum + 1) . '">Suivant ›</a><a href="' . $lienPage($derniere) . '">Dernier »</a>';
        }
        echo '<span class="muted" style="margin-left:.6rem">page ' . $pageNum . ' sur ' . $derniere . '</span></div>';
    }
} elseif ($page === 'fiche') {
    $numero = (string) ($_GET['n'] ?? '');
    $fiche = $repository->ficheAdmin($numero);
    if ($fiche === null) {
        echo '<div class="err">Fiche inconnue : ' . View::e($numero) . '</div>';
    } else {
        $nbSf = 0;
        $nbSavoirs = 0;
        $nbCriteres = 0;
        foreach ($fiche['competences'] as $competence) {
            $nbSf += count($competence['savoir_faire']);
            $nbSavoirs += count($competence['savoirs']);
            $nbCriteres += count($competence['criteres']);
        }
        $etatReac = $fiche['reac_etat'] ?? null;
        $document = $etatReac['document'] ?? ($fiche['reac_documents'][0] ?? null);

        echo '<p><a href="?p=certifications">&larr; Liste</a></p>';
        echo '<div class="titre-ligne"><div class="titre-texte">';
        echo '<h1>' . View::e($fiche['numero_fiche']) . ' — ' . View::e($fiche['intitule'])
            . ((string) ($fiche['source'] ?? 'rncp') === 'education_nationale' ? ' <span class="tag ok" style="font-size:.55em;vertical-align:middle">BO</span>' : '') . '</h1>';
        echo '<p class="muted">' . View::e((string) $fiche['niveau_libelle']) . ' · ' . View::e((string) $fiche['type_intitule'])
            . ' · <span class="tag ' . ($fiche['actif'] === 'ACTIVE' ? 'ok' : 'ko') . '">' . View::e((string) $fiche['actif']) . '</span>'
            . ($fiche['disparue'] ? ' <span class="tag ko">disparue de l export</span>' : '') . '</p>';
        echo '</div>';

        $prepFiche = $etiquettes->preparation($numero);
        $volumeFiche = $etiquettes->volume($numero);
        $liensFiche = $repository->liensParStatut($numero, 'tous');
        $liensAttenteFiche = 0;
        foreach ($liensFiche as $lienFiche) {
            if ((string) ($lienFiche['statut'] ?? '') !== 'valide') {
                $liensAttenteFiche++;
            }
        }
        $faits = [
            '0' => (bool) $prepFiche['favori'],
            '1' => $prepFiche['reac'] > 0,
            '2' => $prepFiche['competences'] > 0 && $prepFiche['nonvalides'] === 0,
            '3' => (bool) $volumeFiche['simule'],
            '4' => (bool) ($volumeFiche['valide'] ?? false),
        ];
        $suivante = true;
        $couleurEtape = static function (string $cle) use ($faits, &$suivante): string {
            if ($faits[$cle]) {
                return '#1f7a44';
            }
            if ($suivante) {
                $suivante = false;
                return '#4b6cb7';
            }
            return '#9aa7b4';
        };
        $actionFiche = 'index.php?p=fiche&amp;n=' . urlencode($numero);
        $estProgramme = (string) ($fiche['source'] ?? 'rncp') === 'education_nationale';
        $programmeFiche = null;
        if ($estProgramme) {
            try {
                $pdoProg = Db::pdo($config['db']);
                $stmtProg = $pdoProg->prepare(
                    'SELECT d.code, d.titre, d.reference, d.date_publication, d.url_officielle, d.fichier, d.statut '
                    . 'FROM doc_document d JOIN doc_certification dc ON dc.document_id = d.id '
                    . 'WHERE dc.numero_fiche = ? ORDER BY d.id LIMIT 1'
                );
                $stmtProg->execute([$numero]);
                $programmeFiche = $stmtProg->fetch(PDO::FETCH_ASSOC) ?: null;
                $stmtProg->closeCursor();
            } catch (Throwable $e) {
                $programmeFiche = null;
            }
        }

        echo '<div class="card">';
        echo '<div class="processus">';

        $c0 = $couleurEtape('0');
        echo '<form method="post" action="' . $actionFiche . '" class="proc-etape" style="border-color:' . $c0 . '">' . View::csrfField($csrf)
            . '<input type="hidden" name="action" value="favori">'
            . '<input type="hidden" name="numero" value="' . View::e($numero) . '">'
            . '<input type="hidden" name="retour_page" value="fiche">'
            . '<button class="proc-bouton" style="color:' . $c0 . ';background:#fff;border:1px solid #c7d3e0;border-radius:999px;padding:.32rem .7rem;font-size:13px"><span class="proc-ico">'
            . ($prepFiche['favori'] ? '&#9733;' : '&#9734;') . '</span> Favori</button></form>';

        $c1 = $couleurEtape('1');
        if ($estProgramme) {
            echo '<button type="button" class="proc-etape proc-bouton" style="color:' . $c1 . '" data-dialog="programme-fiche">'
                . '<span class="proc-ico">&#128214;</span> Programme</button>';
        } else {
            echo '<button type="button" class="proc-etape proc-bouton" style="color:' . $c1 . '" data-dialog="reac-import">'
                . '<span class="proc-ico">&#128196;</span> REAC</button>';
        }

        $c2 = $couleurEtape('2');
        if ($estProgramme) {
            // Aucun rapprochement REAC à faire sur un programme scolaire.
        } elseif ($liensFiche === []) {
            echo '<span class="proc-etape" style="color:' . $c2 . '"><span class="proc-ico">&#128279;</span> Liens</span>';
        } else {
            echo '<button type="button" class="proc-etape proc-bouton" style="color:' . $c2 . '" data-dialog="liens-fiche">'
                . '<span class="proc-ico">&#128279;</span> Liens'
                . ($liensAttenteFiche > 0 ? ' (' . $liensAttenteFiche . ')' : '') . '</button>';
        }

        $c3 = $couleurEtape('3');
        echo '<button type="button" class="proc-etape proc-bouton" style="color:' . $c3 . '" data-dialog="volume-fiche">'
            . '<span class="proc-ico">&#128368;</span> Volume'
            . ($volumeFiche['simule'] ? ' ' . (int) round($volumeFiche['heures']) . ' h' : '') . '</button>';

        $c4 = $couleurEtape('4');
        $volumeValide = !empty($volumeFiche['valide']);
        echo '<form method="post" action="' . $actionFiche . '" class="proc-etape" style="border-color:' . $c4 . '">' . View::csrfField($csrf)
            . '<input type="hidden" name="action" value="volume_valider">'
            . '<input type="hidden" name="n" value="' . View::e($numero) . '">'
            . '<input type="hidden" name="retour_page" value="fiche">'
            . '<button class="proc-bouton" style="color:' . $c4 . ';background:#fff;border:1px solid #c7d3e0;border-radius:999px;padding:.32rem .7rem;font-size:13px"'
            . ($prepFiche['pret'] && $volumeFiche['simule'] && !$volumeValide ? '' : ' disabled') . '><span class="proc-ico">&#10003;</span> '
            . ($volumeValide ? 'Validé' : 'Valider') . '</button></form>';

        echo '</div>';
        if ($estProgramme) {
            echo '<p class="muted">Programme officiel du cycle 4 : les compétences seront découpées depuis son texte, sans REAC.</p>';
            if ($prepFiche['pret']) {
                echo '<p class="muted">' . View::e($volumeValide
                    ? 'Volume validé : il est disponible dans KompBoard.'
                    : ($volumeFiche['simule']
                        ? 'Volume enregistré : validez-le pour le rendre disponible dans KompBoard.'
                        : 'Le programme est prêt : enregistrez le volume, puis validez-le.')) . '</p>';
            }
        } else {
            $messagePreparation = $prepFiche['pret']
                ? ($volumeValide
                    ? 'Volume validé : il est disponible dans KompBoard.'
                    : ($volumeFiche['simule']
                        ? 'Volume enregistré : validez-le pour le rendre disponible dans KompBoard.'
                        : 'Les trois premières étapes sont réunies : enregistrez le volume, puis validez-le.'))
                : 'Il reste : ' . implode(' ; ', $prepFiche['motifs']);
            echo '<p class="muted">' . View::e($messagePreparation) . '</p>';
        }

        if ($estProgramme) {
            $programmeEtats = [
                'annonce' => 'contenu non chargé',
                'brut' => 'texte extrait, non découpé',
                'parse' => 'contenu parsé',
                'partiel' => 'parsé en partie',
                'erreur' => 'parsing en échec',
            ];
            echo '<dialog id="programme-fiche" style="max-width:620px"><form method="dialog" style="display:flex;justify-content:space-between;align-items:center;gap:1rem;margin-bottom:.6rem"><strong>Programme du cycle 4</strong><button class="ghost small">Fermer</button></form>';
            echo '<p class="muted">Les programmes du collège ne donnent pas lieu à un REAC : la référence est le programme officiel du cycle 4, commun aux trois niveaux.</p>';
            if ($programmeFiche === null) {
                echo '<p class="muted">Aucun programme rattaché à cette fiche : appliquer le script 014 par <a href="?p=maj">Mise à jour</a>, puis recharger.</p>';
            } else {
                echo '<p><strong>' . View::e((string) $programmeFiche['titre']) . '</strong><br>'
                    . '<span class="muted">' . View::e((string) $programmeFiche['reference']) . '</span></p>';
                echo '<p class="muted">Statut : ' . View::e($programmeEtats[(string) $programmeFiche['statut']] ?? (string) $programmeFiche['statut'])
                    . ($programmeFiche['fichier'] !== null && (string) $programmeFiche['fichier'] !== '' ? ' · fichier ' . View::e((string) $programmeFiche['fichier']) : '') . '</p>';
                echo '<p class="muted">En base pour ce niveau : ' . count($fiche['blocs']) . ' thème(s) et ' . count($fiche['competences']) . ' compétence(s) ; le programme officiel en compte 3 et 9.</p>';
                echo '<form method="post" action="' . $actionFiche . '" style="margin:.4rem 0 .6rem">' . View::csrfField($csrf)
                    . '<input type="hidden" name="action" value="generer_programme">'
                    . '<input type="hidden" name="numero" value="' . View::e($numero) . '">'
                    . '<input type="hidden" name="n" value="' . View::e($numero) . '">'
                    . '<button class="proc-bouton" style="white-space:nowrap">Générer le programme</button>'
                    . ' <span class="muted">découpe le texte déjà chargé pour ce niveau</span></form>';
                echo '<p><a class="ghost" href="export.php?n=' . urlencode($numero) . '" target="_blank" rel="noopener" style="display:inline-block;margin-top:.2rem;padding:.3rem .7rem;border:1px solid #ccc;border-radius:4px;text-decoration:none">Exporter cette fiche en JSON</a></p>';
                if ((string) ($programmeFiche['url_officielle'] ?? '') !== '') {
                    echo '<p><a class="ghost" href="' . View::e((string) $programmeFiche['url_officielle']) . '" target="_blank" rel="noopener" style="display:inline-block;padding:.3rem .7rem;border:1px solid #ccc;border-radius:4px;text-decoration:none">Ouvrir le PDF du programme</a></p>';
                }
                echo '<p class="muted">Le chargement du texte et l état de découpage se pilotent depuis <a href="?p=documents">Documents</a>.</p>';
            }
            echo '</dialog>';
        } else {
        echo '<dialog id="reac-import" style="max-width:620px"><form method="dialog" style="display:flex;justify-content:space-between;align-items:center;gap:1rem;margin-bottom:.6rem"><strong>Referentiel REAC</strong><button class="ghost small">Fermer</button></form>';
        echo '<p class="muted">' . ($document === null ? 'Aucun referentiel charge pour cette fiche : les competences ne peuvent pas etre detaillees.' : 'Un referentiel est deja en place : le depot d un nouveau fichier le remplacera.') . '</p>';
        $intituleFiche = trim((string) ($fiche['intitule'] ?? ''));
        $requeteAfpa = ReacSearch::afpaUrl($intituleFiche);
        echo '<p class="muted" style="margin:.5rem 0 .2rem">La banque AFPA cherche directement sur l intitule de la fiche. Le PDF trouve se depose ensuite ci-dessous.</p>';
        echo '<p style="margin:.1rem 0 .5rem"><a class="ghost" href="' . View::e($requeteAfpa) . '" target="_blank" rel="noopener" style="display:inline-block;padding:.3rem .7rem;border:1px solid #ccc;border-radius:4px;text-decoration:none">Chercher sur la banque AFPA</a></p>';
        echo '<p class="muted">Le connecteur lit la page publique de la fiche, en extrait les deux identifiants d export et récupère le référentiel. Si la route a changé, ou si le document n est pas exploitable, déposer le fichier ci-dessous.</p>';
        echo '<p class="muted" style="margin:.8rem 0 .3rem"><strong>ou</strong> déposer le fichier</p>';
        echo '<form method="post" enctype="multipart/form-data" action="' . $actionFiche . '" style="display:flex;gap:.5rem;align-items:center;flex-wrap:wrap">' . View::csrfField($csrf)
            . '<input type="hidden" name="action" value="reac_upload"><input type="hidden" name="numero" value="' . View::e($numero) . '">'
            . '<input type="file" name="reac" accept="application/pdf,.txt" required>'
            . '<button type="submit">Importer le PDF ou le texte</button></form>';
        if ($document !== null) {
            echo '<p class="muted">Charge : ' . View::e((string) $document['source_kind']) . ' · ' . View::e((string) $document['created_at'])
                . ' · ' . $nbCriteres . ' criteres, ' . $nbSf . ' savoir-faire, ' . $nbSavoirs . ' savoirs, '
                . count($fiche['competences']) . ' competences.</p>';
        }
        echo '<p class="muted" style="margin-top:.6rem">Le PDF est lu dans votre navigateur (pdf.js), le texte extrait est envoye au serveur. Si le PDF est une image scannee, deposer la version .txt. 25 Mo maximum.</p>';
        echo '</dialog>';        }

        echo '<dialog id="liens-fiche" style="max-width:900px"><form method="dialog" style="display:flex;justify-content:space-between;align-items:center;gap:1rem;margin-bottom:.6rem"><strong>Liens REAC de ' . View::e($numero) . '</strong><button class="ghost small">Fermer</button></form>';
        if ($liensFiche === []) {
            echo '<p class="muted">Aucun lien propose pour cette fiche. Lancez link:auto pour en proposer.</p>';
        } else {
            echo '<p class="muted">' . $liensAttenteFiche . ' lien(s) a valider ou refuser. La validation du volume exige qu ils soient tous tranchés.</p>';
            echo '<table><thead><tr><th>Bloc</th><th>Competence RNCP</th><th>Competence REAC</th><th>Statut</th><th></th></tr></thead><tbody>';
            foreach ($liensFiche as $lienFiche) {
                $identifiantLien = (int) $lienFiche['id'];
                echo '<tr><td>' . View::e((string) $lienFiche['bloc_code']) . '</td>'
                    . '<td>' . View::e((string) $lienFiche['competence_rncp']) . '</td>'
                    . '<td>n&#176;' . (int) $lienFiche['numero_reac'] . ' ' . View::e((string) $lienFiche['competence_reac']) . '</td>'
                    . '<td>' . View::e((string) $lienFiche['statut']) . '</td><td style="white-space:nowrap">';
                $boutonsLien = [];
                if ($lienFiche['statut'] === 'valide') {
                    $boutonsLien[] = ['retablir_lien', 'Annuler', ''];
                } elseif ($lienFiche['statut'] === 'refuse') {
                    $boutonsLien[] = ['valider_lien', 'Valider', ''];
                    $boutonsLien[] = ['retablir_lien', 'R etablir', ''];
                } else {
                    $boutonsLien[] = ['valider_lien', 'Valider', ''];
                    $boutonsLien[] = ['refuser_lien', 'Refuser', 'danger'];
                }
                foreach ($boutonsLien as $boutonLien) {
                    echo '<form method="post" action="' . $actionFiche . '" style="display:inline">' . View::csrfField($csrf)
                        . '<input type="hidden" name="action" value="' . $boutonLien[0] . '">'
                        . '<input type="hidden" name="id" value="' . $identifiantLien . '">'
                        . '<input type="hidden" name="n" value="' . View::e($numero) . '">'
                        . '<input type="hidden" name="retour_page" value="fiche">'
                        . '<button class="small' . ($boutonLien[2] === '' ? '' : ' ' . $boutonLien[2]) . '">' . $boutonLien[1] . '</button></form> ';
                }
                echo '</td></tr>';
            }
            echo '</tbody></table>';
        }
        echo '</dialog>';

        $volumeParDefaut = 600;
        $horaireFiche = null;
        if ($estProgramme) {
            $horaireFiche = Horaire::pour(Db::pdo($config['db']), (string) $numero, 'Technologie');
            if ($horaireFiche !== null) {
                $volumeParDefaut = (int) round($horaireFiche['heures_annuelles']);
            }
        }
        echo '<dialog id="volume-fiche" style="max-width:520px"><form method="dialog" style="display:flex;justify-content:space-between;align-items:center;gap:1rem;margin-bottom:.6rem"><strong>Volume horaire de la formation</strong><button class="ghost small">Fermer</button></form>';
        if ($horaireFiche !== null) {
            echo '<p class="muted">Volume prévisionnel du programme : ' . View::e(Horaire::libelle($horaireFiche))
                . '. La valeur reste modifiable.</p>';
        } elseif ($estProgramme) {
            echo '<p class="muted">Volume total attendu, en heures. Le programme officiel ne publie pas de volume par compétence : la répartition se fait à parts égales entre les neuf compétences, puis se lit par thème.</p>';
        } else {
            echo '<p class="muted">Volume total attendu, en heures. 600 h est une valeur de saisie par defaut : rien n est impose ni deduit de l import.</p>';
        }
        echo '<form method="post" action="' . $actionFiche . '">' . View::csrfField($csrf)
            . '<input type="hidden" name="action" value="volume_save">'
            . '<input type="hidden" name="n" value="' . View::e($numero) . '">'
            . '<input type="hidden" name="retour_page" value="fiche">'
            . '<label>Heures <input type="number" name="heures" min="1" max="5000" step="1" value="'
            . (int) round($volumeFiche['simule'] ? $volumeFiche['heures'] : $volumeParDefaut) . '"' . ($prepFiche['pret'] ? '' : ' disabled') . '></label>'
            . '<label>Mode <select name="mode"' . ($prepFiche['pret'] ? '' : ' disabled') . '>';
        $modesVolume = $estProgramme
            ? ['heures' => 'Parts égales entre les compétences']
            : ['heures' => 'Volume total saisi', 'reac' => 'Parts issues du REAC', 'epreuve' => 'Parts calées sur les durées d épreuve'];
        foreach ($modesVolume as $cleMode => $libelleMode) {
            echo '<option value="' . $cleMode . '"' . ((string) $volumeFiche['mode'] === $cleMode ? ' selected' : '') . '>' . $libelleMode . '</option>';
        }
        echo '</select></label>';
        if (!$prepFiche['pret']) {
            echo '<p class="muted">' . ($estProgramme
                ? 'La saisie s ouvre quand le programme est découpé en thèmes et compétences.'
                : 'La saisie s ouvre quand les etapes 0 a 2 sont terminees.') . '</p>';
        }
        echo '<button' . ($prepFiche['pret'] ? '' : ' disabled') . '>Enregistrer et calculer</button></form>';
        echo '</dialog>';

        echo '<dialog id="reac-apercu"><form method="dialog" style="display:flex;justify-content:space-between;align-items:center;gap:1rem;margin-bottom:.5rem"><strong>Apercu du REAC</strong><button class="ghost small">Fermer</button></form><iframe title="Apercu du REAC" style="width:100%;height:70vh;border:1px solid #c7d3e0;border-radius:4px"></iframe></dialog>';
        if ($document !== null) {
            echo '<p class="muted"><button type="button" class="ghost small" data-reac-open="' . View::e($numero) . '">Apercu du PDF</button>'
                . ' fichier tmp/' . View::e((string) $document['fichier']) . '</p>';
        }

        if ($volumeFiche['simule'] && $volumeFiche['lignes'] !== []) {
            $etatVolumeFiche = !empty($volumeFiche['valide']) ? 'validé' : 'à valider';
            echo '<details class="vol-repartition" style="margin:1rem 0;border-top:1px solid #e3e9f0;padding-top:.7rem">';
            echo '<summary style="cursor:pointer"><strong>Répartition du temps par compétence</strong> <span class="muted">'
                . number_format((float) $volumeFiche['heures'], 0, ',', ' ') . ' h au total · ' . View::e($etatVolumeFiche) . '</span></summary>';
            echo '<p class="muted">' . number_format((float) $volumeFiche['heures'], 0, ',', ' ') . ' h au total, mode '
                . View::e((string) $volumeFiche['mode']) . ' · volume ' . View::e($etatVolumeFiche) . '.</p>';
            echo '<table><thead><tr><th>Bloc</th><th>Compétence</th><th>Unités</th><th>Part</th><th>Heures</th></tr></thead><tbody>';
            foreach ($volumeFiche['lignes'] as $ligneVolume) {
                echo '<tr><td>' . View::e((string) $ligneVolume['bloc']) . '</td>'
                    . '<td>' . View::e((string) $ligneVolume['libelle']) . '</td>'
                    . '<td>' . (int) $ligneVolume['unites'] . '</td>'
                    . '<td>' . number_format((float) $ligneVolume['part'], 1, ',', ' ') . ' %</td>'
                    . '<td>' . number_format((float) $ligneVolume['heures'], 1, ',', ' ') . ' h</td></tr>';
            }
            echo '</tbody></table>';
            if ($volumeFiche['etiquettes'] !== []) {
                echo '<h3>Par étiquette</h3><table><thead><tr><th>Étiquette</th><th>Part</th><th>Heures</th></tr></thead><tbody>';
                foreach ($volumeFiche['etiquettes'] as $etiquetteVolume) {
                    echo '<tr><td>' . View::e((string) $etiquetteVolume['libelle']) . '</td>'
                        . '<td>' . number_format((float) $etiquetteVolume['part'], 1, ',', ' ') . ' %</td>'
                        . '<td>' . number_format((float) $etiquetteVolume['heures'], 1, ',', ' ') . ' h</td></tr>';
                }
                echo '</tbody></table>';
            }
            echo '</details>';
        }

        echo '</div>';

        echo '</div>';

        echo '<details class="card" style="margin-bottom:1rem"><summary><strong>'
            . ($estProgramme ? 'Référence du programme' : 'Identité et certificateur') . '</strong> <span class="muted">'
            . ($estProgramme ? 'programme, bulletin officiel, contenu' : 'identifiant, dates, certificateur, classements, voies')
            . '</span></summary>';
        echo '<div class="fiche-tete"><div class="col-gauche"><h2>Identité</h2>';
        echo '<div class="card" style="margin-bottom:1rem"><table style="box-shadow:none">';
        if ($estProgramme) {
            $lignes = [
                'Intitulé' => $fiche['intitule'],
                'Code' => $fiche['numero_fiche'],
                'Niveau' => $fiche['niveau_libelle'] ?? $fiche['niveau_code'],
                'Programme' => $programmeFiche['titre'] ?? null,
                'Référence' => $programmeFiche['reference'] ?? null,
                'Publication' => $programmeFiche['date_publication'] ?? null,
                'Source' => 'Ministère de l Éducation nationale',
            ];
        } else {
        $lignes = [
            'Identifiant interne' => $fiche['id_fiche'],
            'Intitulé abrégé' => $fiche['intitule_court'],
            'Type d enregistrement' => $fiche['type_enregistrement'],
            'Validation partielle' => $fiche['validation_partielle'],
            'Décision' => $fiche['date_decision'],
            'Effet' => $fiche['date_effet'],
            'Fin d enregistrement' => $fiche['date_fin_enregistrement'],
            'Dernier JO' => $fiche['date_dernier_jo'],
            'Première apparition' => $fiche['first_seen_at'],
            'Dernière apparition' => $fiche['last_seen_at'],
        ];
        }
        foreach ($lignes as $label => $valeur) {
            if ($valeur === null || $valeur === '') {
                continue;
            }
            echo '<tr><th style="width:220px">' . View::e($label) . '</th><td>' . View::e((string) $valeur) . '</td></tr>';
        }
        echo '</table></div>';
        echo '</div><div class="col-droite">';

        if ($estProgramme) {
            echo '<h2>Programme officiel</h2>';
            if ($programmeFiche === null) {
                echo '<p class="muted">Aucun programme rattaché : appliquer le script 014 par Mise à jour.</p>';
            } else {
                echo '<div style="margin-bottom:.35rem"><strong>Référence</strong> : ' . View::e((string) $programmeFiche['reference']) . '</div>'
                    . '<div style="margin-bottom:.35rem"><strong>Publication</strong> : ' . View::e((string) $programmeFiche['date_publication']) . '</div>'
                    . '<div style="margin-bottom:.35rem"><strong>Contenu</strong> : ' . View::e((string) ($programmeEtats[(string) $programmeFiche['statut']] ?? $programmeFiche['statut'])) . '</div>';
                if ((string) ($programmeFiche['url_officielle'] ?? '') !== '') {
                    echo '<div><a href="' . View::e((string) $programmeFiche['url_officielle']) . '" target="_blank" rel="noopener">Texte officiel au format PDF</a></div>';
                }
            }
        } else {
        echo '<h2>Certificateur</h2>';
        if ($fiche['certificateurs'] === []) {
            echo '<p class="muted">Aucun certificateur rattaché : relancer l import.</p>';
        } else {
            foreach ($fiche['certificateurs'] as $certificateur) {
                echo '<div style="margin-bottom:.25rem"><strong>Nom</strong> : ' . View::e((string) $certificateur['nom'])
                    . '<br><strong>SIRET</strong> : ' . View::e((string) $certificateur['siret']) . '</div>';
            }
        }

        echo '<h2>Classements</h2>';
        foreach (['rome' => 'ROME', 'nsf' => 'NSF', 'formacode' => 'Formacode'] as $cle => $titre) {
            echo '<div style="margin-bottom:.4rem"><strong>' . $titre . '</strong> : ';
            if ($fiche[$cle] === []) {
                echo '<span class="muted">non renseigné</span>';
            } else {
                $morceaux = [];
                foreach ($fiche[$cle] as $item) {
                    $morceaux[] = '<span class="tag">' . View::e((string) $item['code']) . '</span> ' . View::e((string) $item['libelle']);
                }
                echo implode(' · ', $morceaux);
            }
            echo '</div>';
        }
        if ($fiche['voies'] !== []) {
            echo '<div><strong>Voies d accès</strong> : ';
            $voies = [];
            foreach ($fiche['voies'] as $voie) {
                $voies[] = View::e((string) $voie['libelle']);
            }
            echo implode(' · ', $voies) . '</div>';
        }
        if ($fiche['correspondances'] !== []) {
            echo '<div><strong>Correspondances</strong> : ';
            $corrs = [];
            foreach ($fiche['correspondances'] as $corr) {
                $corrs[] = View::e((string) $corr['ancienne_certif']) . ' &rarr; ' . View::e((string) $corr['nouvelle_certif']);
            }
            echo implode(' · ', array_unique($corrs)) . '</div>';
        }
        if (!empty($fiche['idcc'])) {
            echo '<div><strong>Conventions collectives</strong> : ';
            $idccs = [];
            foreach ($fiche['idcc'] as $ligne) {
                $idccs[] = 'IDCC ' . View::e((string) $ligne['code']) . ' ' . View::e((string) $ligne['libelle']);
            }
            echo implode(' · ', $idccs) . '</div>';
        }
        if (!empty($fiche['partenaires'])) {
            echo '<div><strong>Partenaires</strong> : ';
            $noms = [];
            foreach ($fiche['partenaires'] as $ligne) {
                $noms[] = View::e((string) $ligne['nom']);
            }
            echo implode(' · ', $noms) . '</div>';
        }
        if (!empty($fiche['lien_url_description'])) {
            echo '<div><strong>Description officielle</strong> : <a href="' . View::e((string) $fiche['lien_url_description']) . '" rel="noreferrer noopener" target="_blank">'
                . View::e((string) $fiche['lien_url_description']) . '</a></div>';
        }

        }
        echo '</div></div>';
        echo '</details>';
        if (!empty($fiche['erreur_identite']) && isset($_GET['debug'])) {
            echo '<p class="muted">Identité non chargée : ' . View::e((string) $fiche['erreur_identite']) . '</p>';
        }


        echo '<script src="assets/pdf.min.js"></script><script src="assets/reac-pdf.js"></script><script src="assets/reac-modal.js"></script>';

        $competencesParBloc = [];
        foreach ($fiche['competences'] as $competence) {
            $competencesParBloc[(int) $competence['bloc_id']][] = $competence;
        }
        if ($estProgramme) {
            echo '<h2>Thèmes et compétences du programme</h2>';
            echo '<div class="legende"><span class="l-rncp">compétences issues du programme officiel</span></div>';
        } else {
            echo '<h2>Activités types et compétences professionnelles</h2>';
            echo '<div class="legende"><span class="l-reac">REAC validé</span><span class="l-propose">REAC proposé, à valider</span><span class="l-rncp">aucun REAC rapproché</span></div>';
        }
        if ($estProgramme) {
            echo '<table class="at-cp"><thead><tr>'
                . '<th class="c-at">Thème</th><th class="c-at-lib">Thème du programme et compétences de fin de cycle</th>'
                . '<th class="c-cp">N°</th><th class="c-cp-lib">Sous-thème et connaissances du BO</th>'
                . '</tr></thead><tbody>';
            if ($fiche['blocs'] === []) {
                echo '<tr><td colspan="4" class="muted">Aucun thème découpé pour l instant : le texte du programme est chargé, il reste à le découper.</td></tr>';
            }
        } else {
            echo '<table class="at-cp"><thead><tr>'
                . '<th class="c-at">N°<br>Fiche<br>AT</th><th class="c-at-lib">Activités types</th>'
                . '<th class="c-cp">N°<br>Fiche<br>CP</th><th class="c-cp-lib">Compétences professionnelles</th>'
                . '</tr></thead><tbody>';
        }
if ($estProgramme) {
    $rangTheme = 0;
    $pdoProg = Db::pdo($config['db']);
    foreach ($fiche['blocs'] as $blocProg) {
        $rangTheme++;
        $compsTheme = [];
        foreach ($fiche['competences'] as $compProg) {
            if ((int) $compProg['bloc_id'] === (int) $blocProg['id']) {
                $compsTheme[] = (string) $compProg['libelle'];
            }
        }
        $reqSous = $pdoProg->prepare('SELECT groupe, libelle FROM ref_connaissance WHERE bloc_id = ? ORDER BY ordre, id');
        $reqSous->execute([(int) $blocProg['id']]);
        $sousThemes = [];
        foreach ($reqSous->fetchAll(PDO::FETCH_ASSOC) as $ligneSous) {
            $sousThemes[(string) $ligneSous['groupe']][] = (string) $ligneSous['libelle'];
        }
        $lignesTheme = max(1, count($sousThemes));
        echo '<tr><td class="c-at" rowspan="' . $lignesTheme . '">'
            . '<input type="checkbox" class="at-bascule" id="at-prog-' . $rangTheme . '" aria-hidden="true">'
            . '<label class="at-volet" for="at-prog-' . $rangTheme . '" title="Afficher le thème">' . $rangTheme . '</label></td>';
        echo '<td class="c-at-lib" rowspan="' . $lignesTheme . '">'
            . '<label class="at-fermer" for="at-prog-' . $rangTheme . '" title="Refermer">Fermer ×</label>'
            . '<strong>' . View::e((string) $blocProg['code']) . '</strong> ' . View::e((string) $blocProg['libelle']);
        echo '<p class="titre-cp">Compétences de fin de cycle</p><ol class="liste-cp">';
        foreach ($compsTheme as $libComp) {
            echo '<li>' . View::e($libComp) . '</li>';
        }
        echo '</ol></td>';
        if ($sousThemes === []) {
            echo '<td class="c-cp muted">—</td><td class="c-cp-lib muted">Aucune connaissance chargée pour ce thème.</td></tr>';
            continue;
        }
        $premier = true;
        $rangSous = 0;
        foreach ($sousThemes as $titreSous => $itemsSous) {
            $rangSous++;
            echo $premier ? '' : '<tr>';
            $premier = false;
            echo '<td class="c-cp"><strong>' . $rangSous . '</strong></td>';
            echo '<td class="c-cp-lib"><strong>' . View::e($titreSous) . '</strong> <span class="muted">(' . count($itemsSous) . ')</span>';
            echo '<ul class="items">';
            foreach ($itemsSous as $itemSous) {
                echo '<li class="src"><span class="tag ok">BO</span>' . View::e($itemSous) . '</li>';
            }
            echo '</ul></td></tr>';
        }
    }
}
$rangCompetence = 0;
        $rangBloc = 0;
        foreach (($estProgramme ? [] : $fiche['blocs']) as $bloc) {
            $rangBloc++;
            $codeBloc = (string) $bloc['code'];
            $competencesBloc = $competencesParBloc[(int) $bloc['id']] ?? [];
            $lignesBloc = 1;
            if ($estProgramme) {
                $reqConnLigne = Db::pdo($config['db'])->prepare('SELECT groupe, libelle FROM ref_connaissance WHERE bloc_id = ? ORDER BY ordre, id');
                $reqConnLigne->execute([(int) $bloc['id']]);
                $connLigne = $reqConnLigne->fetchAll(PDO::FETCH_ASSOC);
            }
            $premiere = true;
            if ($estProgramme && $connLigne !== []) {
                $rangConn = 0;
                foreach ($connLigne as $ligneConn) {
                    $rangConn++;
                    echo '<tr><td class="c-at"></td><td class="c-at-lib"></td>'
                        . '<td class="c-cp"><strong>C' . $rangConn . '</strong></td>'
                        . '<td class="c-cp-lib"><span class="tag ok">BO</span> ' . View::e((string) $ligneConn['libelle'])
                        . ' <span class="muted">— ' . View::e((string) $ligneConn['groupe']) . '</span></td></tr>';
                }
            }
            if ($competencesBloc === []) {
                echo '<tr><td class="c-at" rowspan="1"><strong>' . $rangBloc . '</strong></td>'
                    . '<td class="c-at-lib"><strong>' . View::e($codeBloc) . '</strong> ' . View::e((string) $bloc['libelle'])
                    . ' <span class="muted">— aucune compétence rattachée</span></td>'
                    . '<td class="c-cp muted">—</td><td class="c-cp-lib muted">—</td></tr>';
                continue;
            }
            foreach ($competencesBloc as $competence) {
                $rangCompetence++;
                $premiere = true;
                $lien = $competence['lien'];
                $valide = $lien !== null && (int) $lien['valide'] === 1;
                $classeSrc = $valide ? '' : ' propose';
                echo '<tr>';
                if ($premiere) {
                    $premiere = false;
                    echo '<td class="c-at" rowspan="' . $lignesBloc . '">'
                        . '<input type="checkbox" class="at-bascule" id="at-' . $rangBloc . '-' . $rangCompetence . '" aria-hidden="true">'
                        . '<label class="at-volet" for="at-' . $rangBloc . '-' . $rangCompetence . '" title="Afficher l activité type">' . $rangBloc . '</label></td>';
                    echo '<td class="c-at-lib" rowspan="' . $lignesBloc . '">'
                        . '<label class="at-fermer" for="at-' . $rangBloc . '-' . $rangCompetence . '" title="Refermer">Fermer ×</label>'
                        . '<strong>' . View::e($codeBloc) . '</strong> ' . View::e((string) $bloc['libelle']);
                    if (!empty($bloc['duree_epreuve_min'])) {
                        echo ' <span class="tag">' . (int) $bloc['duree_epreuve_min'] . ' min</span>';
                    }
                    foreach (['activites_visees' => 'Activités visées', 'modalites_evaluation' => 'Modalités d évaluation', 'prerequis_entree' => 'Prérequis', 'prerequis_validation' => 'Prérequis de validation'] as $champBloc => $titreBloc) {
                        $valeurBloc = $bloc[$champBloc] ?? null;
                        if ($valeurBloc === null || trim((string) $valeurBloc) === '') {
                            continue;
                        }
                        echo '<details style="margin:.4rem 0 0"><summary class="muted">' . View::e($titreBloc) . '</summary>'
                            . '<div class="muted" style="white-space:pre-line;margin:.3rem 0 0">' . View::e((string) $valeurBloc) . '</div></details>';
                    }
                    echo '</td>';
                }
                echo '<td class="c-cp"><strong>' . $rangCompetence . '</strong></td>';
                echo '<td class="c-cp-lib">' . View::e($competence['libelle']);
                if (!$estProgramme) {
                    echo ' <details class="detail-cp"><summary class="muted">Détail REAC</summary>';
                    if ($lien === null) {
                        echo '<p><span class="tag ko">aucun REAC rapproché</span></p>';
                    } elseif ($valide) {
                        echo '<p><span class="tag ok">REAC n°' . (int) $lien['reac_numero'] . ' validé</span></p>';
                    } else {
                        echo '<p><span class="tag warn">proposition REAC n°' . (int) $lien['reac_numero'] . ' (' . View::e((string) $lien['methode']) . ' ' . View::e((string) $lien['score']) . ')</span> ';
                        echo '<form method="post" style="display:inline">' . View::csrfField($csrf)
                            . '<input type="hidden" name="action" value="valider_lien"><input type="hidden" name="id" value="' . (int) $lien['id'] . '">'
                            . '<button class="small">Valider</button></form> ';
                        echo '<form method="post" style="display:inline">' . View::csrfField($csrf)
                            . '<input type="hidden" name="action" value="refuser_lien"><input type="hidden" name="id" value="' . (int) $lien['id'] . '">'
                            . '<button class="small danger">Refuser</button></form></p>';
                    }
                    foreach ([['Description de la compétence', [$competence['description'] ?? '']], ['Contexte professionnel', [$competence['contexte'] ?? '']], ['Critères de performance', $competence['criteres']], ['Savoir-faire', $competence['savoir_faire']], ['Savoirs', $competence['savoirs']]] as $groupe) {
                        $contenuGroupe = array_values(array_filter(array_map('trim', $groupe[1]), static fn (string $v): bool => $v !== ''));
                        if ($contenuGroupe === []) {
                            continue;
                        }
                        echo '<details style="margin:.3rem 0"><summary class="muted">' . View::e($groupe[0]) . ' (' . count($contenuGroupe) . ')</summary>';
                        echo '<ul class="items">';
                        foreach ($contenuGroupe as $item) {
                            echo '<li class="src' . $classeSrc . '"><span class="tag src' . $classeSrc . '">REAC</span>' . View::e($item) . '</li>';
                        }
                        echo '</ul></details>';
                    }
                    echo '</details>';
                } else {
                    $listes = Checklist::lister(Db::pdo($config['db']), (int) $competence['id'], (string) $numero);
                    $totalListes = Checklist::total($listes);
                    echo ' <details class="detail-cp"><summary class="muted">Check-list (' . $totalListes . ')</summary>';
                    foreach (Checklist::TYPES as $cleType => $libelleType) {
                        $items = $listes[$cleType] ?? [];
                        if ($items === []) {
                            continue;
                        }
                        echo '<details style="margin:.3rem 0"><summary class="muted">' . View::e($libelleType)
                            . ' (' . count($items) . ')</summary><ul class="items">';
                        foreach ($items as $item) {
                            $estOfficiel = ($item['origine'] ?? 'saisie') === 'bo';
                            echo '<li class="src1"><span class="tag ' . ($estOfficiel ? 'ok' : 'src1') . '">'
                                . ($estOfficiel ? 'BO' : 'Saisie') . '</span>' . View::e($item['libelle'])
                                . ' <form method="post" style="display:inline">' . View::csrfField($csrf)
                                . '<input type="hidden" name="action" value="checklist_del">'
                                . '<input type="hidden" name="numero" value="' . View::e((string) $numero) . '">'
                                . '<input type="hidden" name="ligne" value="' . (int) $item['id'] . '">'
                                . '<button class="small ghost">Retirer</button></form></li>';
                        }
                        echo '</ul></details>';
                    }
                    echo '<form method="post" style="display:flex;gap:.3rem;flex-wrap:wrap;margin:.4rem 0 0">'
                        . View::csrfField($csrf)
                        . '<input type="hidden" name="action" value="checklist_add">'
                        . '<input type="hidden" name="numero" value="' . View::e((string) $numero) . '">'
                        . '<input type="hidden" name="competence" value="' . (int) $competence['id'] . '">'
                        . '<select name="type" style="max-width:11rem">';
                    foreach (Checklist::TYPES as $cleType => $libelleType) {
                        echo '<option value="' . View::e($cleType) . '">' . View::e($libelleType) . '</option>';
                    }
                    echo '</select>'
                        . '<input name="libelle" placeholder="Nouvel élément" maxlength="500" required style="flex:1;min-width:12rem">'
                        . '<button class="small">Ajouter</button></form>';
                    echo '</details>';
                }
                echo '</td></tr>';
            }
        }
        echo '</tbody></table>';
        echo '';

        $textes = [
            'Objectifs et contexte' => $fiche['objectifs_contexte'] ?? null,
            'Activités visées' => $fiche['activites_visees'] ?? null,
            'Capacités attestées' => $fiche['capacites_attestees'] ?? null,
            'Secteurs d activité' => $fiche['secteurs_activite'] ?? null,
            'Types d emploi accessibles' => $fiche['type_emploi_accessibles'] ?? null,
            'Réglementations d activité' => $fiche['reglementations_activites'] ?? null,
            'Prérequis à l entrée en formation' => $fiche['prerequis_entree'] ?? null,
            'Prérequis à la validation' => $fiche['prerequis_validation'] ?? null,
            'Modalités de renouvellement' => $fiche['modalites_renouvellement'] ?? null,
            'Périmètre de validation partielle' => $fiche['validation_partielle_perimetre'] ?? null,
        ];
        $aTexte = false;
        foreach ($textes as $titre => $valeur) {
            if ($valeur === null || trim((string) $valeur) === '') {
                continue;
            }
            if (!$aTexte) {
                echo '<h2>Contenu de la fiche (XML)</h2>';
                $aTexte = true;
            }
            echo '<details style="margin-bottom:.5rem"><summary><strong>' . View::e($titre) . '</strong></summary>'
                . '<div class="muted" style="white-space:pre-line;margin:.4rem 0 0 1rem">' . View::e((string) $valeur) . '</div></details>';
        }
        $complements = [];
        if (!empty($fiche['niveau_maitrise'])) {
            $complements[] = 'Niveau de maîtrise : ' . View::e((string) $fiche['niveau_maitrise']);
        }
        if (!empty($fiche['duree_enregistrement_mois'])) {
            $complements[] = 'Durée d enregistrement : ' . (int) $fiche['duree_enregistrement_mois'] . ' mois';
        }
        if (!empty($fiche['duree_validite_mois'])) {
            $complements[] = 'Durée de validité : ' . (int) $fiche['duree_validite_mois'] . ' mois';
        }
        if (!empty($fiche['date_publication'])) {
            $complements[] = 'Publication : ' . View::e((string) $fiche['date_publication']);
        }
        if (!empty($fiche['date_limite_delivrance'])) {
            $complements[] = 'Limite de délivrance : ' . View::e((string) $fiche['date_limite_delivrance']);
        }
        if ($complements !== []) {
            echo '<p class="muted">' . implode(' · ', $complements) . '</p>';
        }

    }

} elseif ($page === 'liens') {
    $numero = trim((string) ($_GET['n'] ?? ''));
    $statut = (string) ($_GET['s'] ?? 'attente');
    if (!in_array($statut, ['attente', 'valide', 'refuse', 'tous'], true)) {
        $statut = 'attente';
    }
    $liens = $repository->liensParStatut($numero === '' ? null : $numero, $statut);
    $compteurs = $repository->compteLiens();
    $titres = [
        'attente' => 'Liens REAC à valider',
        'valide' => 'Liens REAC validés',
        'refuse' => 'Liens REAC refusés',
        'tous' => 'Tous les liens REAC',
    ];
    echo '<h1>' . View::e($titres[$statut]) . '</h1>';
    echo '<form class="filters" method="get"><input type="hidden" name="p" value="liens">'
        . '<input name="n" placeholder="Code fiche" value="' . View::e($numero) . '"><select name="s" onchange="this.form.submit()">';
    foreach (['attente' => 'En attente', 'valide' => 'Validés', 'refuse' => 'Refusés', 'tous' => 'Tous'] as $valeur => $libelle) {
        $nombre = $valeur === 'tous' ? array_sum($compteurs) : (int) ($compteurs[$valeur] ?? 0);
        echo '<option value="' . $valeur . '"' . ($statut === $valeur ? ' selected' : '') . '>' . $libelle . ' (' . $nombre . ')</option>';
    }
    echo '</select><button type="submit">Filtrer</button></form>';
    echo '<p class="muted">' . count($liens) . ' ligne(s) affichée(s) · ' . (int) $compteurs['attente'] . ' en attente · '
        . (int) $compteurs['valide'] . ' validé(s) · ' . (int) $compteurs['refuse'] . ' refusé(s).</p>';
    if ($liens === []) {
        echo '<p class="muted">Aucun lien dans cet état. Pour en proposer : <code>php bin/rncp.php link:auto CODE</code>.</p>';
    } else {
        echo '<table><thead><tr><th>Fiche</th><th>Bloc</th><th>Compétence RNCP</th><th>Compétence REAC</th><th>Méthode</th><th>Score</th><th></th></tr></thead><tbody>';
        foreach ($liens as $lien) {
            $identifiant = (int) $lien['id'];
            echo '<tr><td>' . View::e($lien['numero_fiche']) . '</td><td>' . View::e($lien['bloc_code']) . '</td>'
                . '<td>' . View::e($lien['competence_rncp']) . '</td>'
                . '<td>n°' . (int) $lien['numero_reac'] . ' ' . View::e($lien['competence_reac']) . '</td>'
                . '<td>' . View::e($lien['methode']) . '</td><td>' . View::e((string) $lien['score']) . '</td>'
                . '<td style="white-space:nowrap">';
            $boutons = [];
            if ($lien['statut'] === 'valide') {
                $boutons[] = ['retablir_lien', 'Annuler la validation', ''];
            } elseif ($lien['statut'] === 'refuse') {
                $boutons[] = ['retablir_lien', 'Rétablir', ''];
                $boutons[] = ['valider_lien', 'Valider', ''];
            } else {
                $boutons[] = ['valider_lien', 'Valider', ''];
                $boutons[] = ['refuser_lien', 'Refuser', 'danger'];
            }
            foreach ($boutons as [$actionBouton, $libelleBouton, $classeBouton]) {
                echo '<form method="post" style="display:inline">' . View::csrfField($csrf)
                    . '<input type="hidden" name="action" value="' . $actionBouton . '">'
                    . '<input type="hidden" name="id" value="' . $identifiant . '">'
                    . '<input type="hidden" name="retour" value="' . View::e($statut) . '">'
                    . '<button class="small' . ($classeBouton === '' ? '' : ' ' . $classeBouton) . '">' . $libelleBouton . '</button></form> ';
            }
            echo '</td></tr>';
        }
        echo '</tbody></table>';
    }

} elseif ($page === 'etiquettes') {
    $schemaEtiquettes = true;
    $messageSchema = '';
    try {
        $etiquettes->secteurs();
    } catch (PDOException $erreurSchema) {
        $schemaEtiquettes = false;
        $messageSchema = $erreurSchema->getMessage();
    }
    if (!$schemaEtiquettes) {
        echo '<h1>Étiquettes et secteurs</h1>';
        echo '<div class="err">La page Étiquettes ne peut pas s ouvrir. Erreur renvoyée par la base : '
            . '<strong>' . View::e($messageSchema !== '' ? $messageSchema : 'inconnue') . '</strong></div>';
        try {
            $tablesRef = Db::pdo($config['db'])->query("SHOW TABLES LIKE 'ref\\_%'")->fetchAll(PDO::FETCH_COLUMN);
            echo '<p class="muted">Tables ref_ présentes : '
                . ($tablesRef === [] ? 'aucune' : View::e(implode(', ', $tablesRef))) . '</p>';
        } catch (Throwable $e) {
            echo '<p class="muted">Liste des tables illisible : ' . View::e($e->getMessage()) . '</p>';
        }
        try {
            $migrationsGarde = new Migrations(Db::pdo($config['db']), (string) ($config['paths']['schema'] ?? dirname(__DIR__) . '/schema'));
            $enAttenteGarde = $migrationsGarde->enAttente();
            if (Migrations::$derniereErreur !== '') {
                echo '<div class="err">Derniere erreur de migration : ' . View::e(Migrations::$derniereErreur) . '</div>';
            }
            if ($enAttenteGarde !== []) {
                echo '<p class="muted">Scripts en attente : ' . View::e(implode(', ', array_column($enAttenteGarde, 'fichier'))) . '</p>';
            } else {
                echo '<p class="muted">Aucun script de schéma en attente : la base devrait contenir les tables. '
                    . 'Verifier le dossier schema/ present sur le serveur.</p>';
            }
        } catch (Throwable $e) {
            echo '<div class="err">Etat des migrations illisible : ' . View::e($e->getMessage()) . '</div>';
        }
        try {
            $journalGarde = (new Migrations(Db::pdo($config['db']), (string) ($config['paths']['schema'] ?? dirname(__DIR__) . '/schema')))->journalLignes();
            echo '<table><thead><tr><th>Script</th><th>Statut</th><th>Message</th></tr></thead><tbody>';
            foreach ($journalGarde as $ligneGarde) {
                echo '<tr><td>' . View::e((string) $ligneGarde['fichier']) . '</td><td>'
                    . ($ligneGarde['statut'] === 'ok' ? '<span class="tag ok">ok</span>' : '<span class="tag ko">' . View::e((string) $ligneGarde['statut']) . '</span>')
                    . '</td><td>' . View::e((string) ($ligneGarde['message'] ?? '')) . '</td></tr>';
            }
            echo '</tbody></table>';
            echo '<form method="post" class="filters">' . View::csrfField($csrf)
                . '<input type="hidden" name="action" value="migration_reappliquer">'
                . '<input type="hidden" name="retour" value="etiquettes">'
                . '<input type="hidden" name="version" value="8">'
                . '<button>Rejouer le schéma 008 etiquettes</button></form>';
        } catch (Throwable $e) {
            echo '<div class="err">Journal des migrations illisible : ' . View::e($e->getMessage()) . '</div>';
        }
        echo '<form method="post" class="filters">' . View::csrfField($csrf)
            . '<input type="hidden" name="action" value="migration_appliquer">'
            . '<input type="hidden" name="retour" value="etiquettes">'
            . '<button>Appliquer les migrations en attente</button></form>';
    } else {
    $onglet = (string) ($_GET['onglet'] ?? 'etiquettes');
    $secteurFiltre = (int) ($_GET['secteur'] ?? 0);
    $edition = (int) ($_GET['id'] ?? 0) > 0 ? $etiquettes->etiquette((int) $_GET['id']) : null;
    $secteurs = $etiquettes->secteurs();
    $choixSecteurs = $edition === null ? [] : $etiquettes->secteursDe((int) $edition['id']);
    $fichesVolume = $etiquettes->fichesVolume();
    $numeroVolume = trim((string) ($_GET['n'] ?? ''));
    if ($numeroVolume === '' && $fichesVolume !== []) {
        $numeroVolume = (string) $fichesVolume[0]['numero_fiche'];
    }
    $volume = $numeroVolume === '' ? null : $etiquettes->volume($numeroVolume);
    $preparation = $numeroVolume === '' ? null : $etiquettes->preparation($numeroVolume);
    $modes = [
        'heures' => 'Volume total saisi (600 h par défaut)',
        'reac' => 'Parts calculées sur le REAC',
        'epreuve' => 'Parts calées sur les durées d épreuve',
    ];

    echo '<h1>Étiquettes et secteurs</h1>';
    echo '<p style="display:flex;gap:1rem;flex-wrap:wrap;margin:.4rem 0 1.2rem">';
    foreach (['etiquettes' => 'Étiquettes', 'secteurs' => 'Secteurs', 'volumes' => 'Volumes', 'propositions' => 'Propositions'] as $cle => $titre) {
        $style = $onglet === $cle ? 'border-bottom:2px solid #4b6cb7;font-weight:600;padding-bottom:.2rem' : 'padding-bottom:.2rem';
        echo '<a href="index.php?p=etiquettes&amp;onglet=' . $cle . '" style="' . $style . '">' . $titre . '</a>';
    }
    echo '</p>';

    if ($onglet === 'etiquettes') {
        $liste = $etiquettes->etiquettes($secteurFiltre);
        echo '<form method="get" class="filters"><input type="hidden" name="p" value="etiquettes">'
            . '<input type="hidden" name="onglet" value="etiquettes"><label>Secteur '
            . '<select name="secteur" onchange="this.form.submit()"><option value="0">Tous les secteurs</option>';
        foreach ($secteurs as $secteur) {
            $sel = $secteurFiltre === (int) $secteur['id'] ? ' selected' : '';
            echo '<option value="' . (int) $secteur['id'] . '"' . $sel . '>' . View::e($secteur['libelle']) . '</option>';
        }
        echo '</select></label></form>';
        echo '<table><thead><tr><th>Code</th><th>Libellé</th><th>Famille</th><th>Secteurs</th><th>Usages</th><th>État</th><th></th></tr></thead><tbody>';
        foreach ($liste as $ligne) {
            $usages = (int) $ligne['nb_comp'] . ' comp. · ' . (int) $ligne['nb_sf'] . ' sf';
            echo '<tr><td>' . View::e($ligne['code']) . '</td><td>'
                . ($ligne['couleur'] ? '<span style="display:inline-block;width:.7rem;height:.7rem;border-radius:50%;background:' . View::e($ligne['couleur']) . '"></span> ' : '')
                . View::e($ligne['libelle']) . '</td><td>' . View::e($ligne['famille']) . '</td><td>'
                . View::e((string) ($ligne['secteurs'] ?? '')) . '</td><td>' . View::e($usages) . '</td><td>'
                . ((int) $ligne['actif'] === 1 ? 'active' : '<span class="muted">inactive</span>') . '</td>'
                . '<td style="white-space:nowrap"><a href="index.php?p=etiquettes&amp;onglet=etiquettes&amp;id=' . (int) $ligne['id'] . '">Modifier</a> '
                . '<form method="post" style="display:inline">' . View::csrfField($csrf)
                . '<input type="hidden" name="action" value="etiquette_desactiver"><input type="hidden" name="id" value="' . (int) $ligne['id'] . '">'
                . '<button class="small">' . ((int) $ligne['actif'] === 1 ? 'Désactiver' : 'Réactiver') . '</button></form> '
                . '<form method="post" style="display:inline">' . View::csrfField($csrf)
                . '<input type="hidden" name="action" value="etiquette_delete"><input type="hidden" name="id" value="' . (int) $ligne['id'] . '">'
                . '<button class="small danger">Supprimer</button></form></td></tr>';
        }
        if ($liste === []) {
            echo '<tr><td colspan="7" class="muted">Aucune étiquette pour ce filtre.</td></tr>';
        }
        echo '</tbody></table>';

        echo '<h2>' . ($edition === null ? 'Nouvelle étiquette' : 'Modifier ' . View::e($edition['code'])) . '</h2>';
        echo '<form method="post" class="filters">' . View::csrfField($csrf)
            . '<input type="hidden" name="action" value="etiquette_save">';
        if ($edition !== null) {
            echo '<input type="hidden" name="id" value="' . (int) $edition['id'] . '">';
        }
        echo '<label>Code <input name="code" value="' . View::e((string) ($edition['code'] ?? '')) . '" required></label>'
            . '<label>Libellé <input name="libelle" value="' . View::e((string) ($edition['libelle'] ?? '')) . '" required></label>'
            . '<label>Famille <select name="famille">';
        foreach (['domaine' => 'Domaine', 'transverse' => 'Transverse', 'vigilance' => 'Vigilance'] as $cleFamille => $libelleFamille) {
            $sel = (string) ($edition['famille'] ?? 'domaine') === $cleFamille ? ' selected' : '';
            echo '<option value="' . $cleFamille . '"' . $sel . '>' . $libelleFamille . '</option>';
        }
        echo '</select></label><label>Couleur <input type="color" name="couleur" value="'
            . View::e((string) ($edition['couleur'] ?? '#4b6cb7')) . '"></label>'
            . '<label><input type="checkbox" name="actif" value="1"'
            . ($edition === null || (int) $edition['actif'] === 1 ? ' checked' : '') . '> active</label>'
            . '<button>Enregistrer</button></form>';
        if ($edition !== null) {
        echo '<p class="muted">Secteurs de l étiquette (plusieurs choix possibles) :</p>';
        echo '<form method="post" class="filters">' . View::csrfField($csrf)
            . '<input type="hidden" name="action" value="etiquette_save">'
            . '<input type="hidden" name="secteurs_poses" value="1">';
        if ($edition !== null) {
            echo '<input type="hidden" name="id" value="' . (int) $edition['id'] . '">'
                . '<input type="hidden" name="code" value="' . View::e((string) $edition['code']) . '">'
                . '<input type="hidden" name="libelle" value="' . View::e((string) $edition['libelle']) . '">'
                . '<input type="hidden" name="famille" value="' . View::e((string) $edition['famille']) . '">'
                . '<input type="hidden" name="couleur" value="' . View::e((string) ($edition['couleur'] ?? '')) . '">'
                . ((int) $edition['actif'] === 1 ? '<input type="hidden" name="actif" value="1">' : '');
        }
        foreach ($secteurs as $secteur) {
            $coche = in_array((int) $secteur['id'], $choixSecteurs, true) ? ' checked' : '';
            echo '<label style="font-weight:400"><input type="checkbox" name="secteurs[]" value="' . (int) $secteur['id'] . '"' . $coche . '> '
                . View::e($secteur['libelle']) . '</label>';
        }
        echo '<button>Affecter les secteurs</button></form>';
        }

    } elseif ($onglet === 'secteurs') {
        echo '<table><thead><tr><th>Code</th><th>Libellé</th><th>Ordre</th><th>Étiquettes</th><th></th></tr></thead><tbody>';
        foreach ($secteurs as $secteur) {
            echo '<tr><td>' . View::e($secteur['code']) . '</td><td>' . View::e($secteur['libelle']) . '</td><td>'
                . (int) $secteur['ordre'] . '</td><td>' . (int) $secteur['nb_etiquettes'] . '</td>'
                . '<td><form method="post" style="display:inline">' . View::csrfField($csrf)
                . '<input type="hidden" name="action" value="secteur_delete"><input type="hidden" name="id" value="' . (int) $secteur['id'] . '">'
                . '<button class="small danger">Supprimer</button></form></td></tr>';
        }
        echo '</tbody></table>';
        echo '<h2>Ajouter un secteur</h2>';
        echo '<form method="post" class="filters">' . View::csrfField($csrf)
            . '<input type="hidden" name="action" value="secteur_save">'
            . '<label>Code <input name="code" placeholder="logistique" required></label>'
            . '<label>Libellé <input name="libelle" placeholder="Logistique et transport" required></label>'
            . '<label>Ordre <input type="number" name="ordre" value="50" style="width:5rem"></label>'
            . '<button>Ajouter</button></form>';

    } elseif ($onglet === 'volumes') {
        echo '<p class="muted">Aucun volume n est calculé à l import. La répartition se construit en cinq étapes, '
            . 'sur une fiche favorite dont le REAC est chargé et les liens validés. Pour un programme de collège, '
            . 'les thèmes et compétences découpés suffisent : la répartition se fait à parts égales.</p>';
        echo '<form method="get" class="filters"><input type="hidden" name="p" value="etiquettes">'
            . '<input type="hidden" name="onglet" value="volumes"><label>Fiche <select name="n" onchange="this.form.submit()">';
        foreach ($fichesVolume as $fiche) {
            $sel = $numeroVolume === (string) $fiche['numero_fiche'] ? ' selected' : '';
            echo '<option value="' . View::e((string) $fiche['numero_fiche']) . '"' . $sel . '>'
                . View::e((string) $fiche['numero_fiche'] . ' — ' . (string) $fiche['intitule'])
                . ($fiche['volume_heures'] === null ? ' (sans volume)' : (empty($fiche['volume_valide']) ? ' (à valider)' : ' (volume validé)')) . '</option>';
        }
        echo '</select></label></form>';

        if ($fichesVolume === []) {
            echo '<p class="muted">Aucune fiche favorite : ajoutez une étoile depuis la liste des certifications. '
                . 'Le calcul du volume ne s applique qu à ce périmètre.</p>';
        } elseif ($volume === null || $volume['lignes'] === [] || $preparation === null) {
            echo '<p class="muted">Aucune compétence chargée pour cette fiche : importez d abord son REAC.</p>';
        } else {
            $etapes = [
                ['n' => '0', 'titre' => 'Fiche en favori', 'fait' => $preparation['favori'],
                 'aide' => $preparation['favori'] ? 'La fiche figure dans vos favoris.' : 'Ajoutez l étoile depuis la fiche pour entrer dans le périmètre.',
                 'lien' => 'index.php?p=fiche&amp;n=' . urlencode($numeroVolume), 'libelle' => 'Ouvrir la fiche'],
                $preparation['programme']
                    ? ['n' => '1', 'titre' => 'Programme découpé', 'fait' => $preparation['blocs'] > 0 && $preparation['competences'] > 0,
                       'aide' => $preparation['competences'] > 0
                           ? $preparation['blocs'] . ' thèmes et ' . $preparation['competences'] . ' compétences issus du programme officiel.'
                           : 'Aucun thème découpé : ouvrez la fiche et utilisez « Générer le programme ».',
                       'lien' => 'index.php?p=fiche&amp;n=' . urlencode($numeroVolume), 'libelle' => 'Ouvrir la fiche']
                    : ['n' => '1', 'titre' => 'REAC importé', 'fait' => $preparation['reac'] > 0,
                       'aide' => !$preparation['reac_fichier']
                          ? 'Fichier absent de tmp/' . $numeroVolume . '/reac.pdf : deposez le PDF ou le texte depuis la fiche.'
                          : (!$preparation['reac_donnees']
                              ? 'Fichier present, mais les competences, criteres ou savoir-faire ne sont pas tous charges en base.'
                              : 'Fichier present et donnees completes en base : ' . $preparation['reac_competences'] . ' competences, '
                                  . $preparation['competences'] . ' compétences du referentiel.'),
                       'lien' => 'index.php?p=fiche&amp;n=' . urlencode($numeroVolume), 'libelle' => 'Importer le REAC'],
                $preparation['programme']
                    ? ['n' => '2', 'titre' => 'Compétences du programme', 'fait' => $preparation['competences'] > 0,
                       'aide' => 'Les compétences du programme officiel sont la référence : aucun lien REAC à valider.',
                       'lien' => '', 'libelle' => '']
                    : ['n' => '2', 'titre' => 'Compétences liées', 'fait' => $preparation['competences'] > 0 && $preparation['nonvalides'] === 0,
                       'aide' => $preparation['competences'] === 0
                          ? 'Aucune compétence chargée : lancez la commande rncp:competences.'
                          : ($preparation['nonvalides'] > 0
                              ? $preparation['nonvalides'] . ' lien(s) restent à valider ou à refuser.'
                              : 'Tous les liens REAC sont validés.'),
                       'lien' => 'index.php?p=liens&amp;n=' . urlencode($numeroVolume), 'libelle' => 'Valider les liens'],
                ['n' => '3', 'titre' => 'Volume de formation enregistré', 'fait' => $volume['simule'],
                 'aide' => $volume['simule']
                    ? 'Volume enregistré : ' . number_format($volume['heures'], 0, ',', ' ') . ' h.'
                    : 'Saisissez le volume total de la formation, en heures.',
                 'lien' => '', 'libelle' => ''],
                ['n' => '4', 'titre' => 'Volume validé pour KompBoard', 'fait' => !empty($volume['valide']),
                 'aide' => !empty($volume['valide'])
                    ? 'Volume validé : il est disponible dans KompBoard.'
                    : ($volume['simule'] ? 'Contrôlez la répartition puis validez le volume.' : 'Disponible après l étape 3.'),
                 'lien' => '', 'libelle' => ''],
            ];
            $premiereNonFaite = true;
            echo '<ol style="list-style:none;padding:0;margin:0 0 1.2rem">';
            foreach ($etapes as $etape) {
                if ($etape['fait']) {
                    $couleur = '#1f7a44';
                } elseif ($premiereNonFaite) {
                    $couleur = '#4b6cb7';
                    $premiereNonFaite = false;
                } else {
                    $couleur = '#9aa7b4';
                }
                echo '<li style="display:flex;gap:.7rem;align-items:flex-start;padding:.55rem 0;border-bottom:1px solid #e3e9f0">'
                    . '<span style="flex:0 0 26px;width:26px;height:26px;border-radius:50%;background:' . $couleur
                    . ';color:#fff;display:flex;align-items:center;justify-content:center;font-size:13px;font-weight:600">'
                    . $etape['n'] . '</span><div style="flex:1;min-width:0"><strong>' . View::e($etape['titre']) . '</strong>'
                    . ($etape['fait'] ? ' <span class="tag ok">fait</span>' : '')
                    . '<div class="muted" style="font-size:13px">' . View::e($etape['aide']) . '</div></div>';
                echo '<div style="align-self:center;display:flex;gap:.5rem;flex-wrap:wrap;justify-content:flex-end">';
                if ($etape['n'] === '0' && !$etape['fait']) {
                    echo '<form method="post" style="margin:0">' . View::csrfField($csrf)
                        . '<input type="hidden" name="action" value="favori">'
                        . '<input type="hidden" name="numero" value="' . View::e($numeroVolume) . '">'
                        . '<button class="small">Ajouter aux favoris</button></form>';
                }
                if ($etape['lien'] !== '') {
                    echo '<a href="' . $etape['lien'] . '" style="white-space:nowrap;align-self:center">' . View::e($etape['libelle']) . '</a>';
                }
                echo '</div></li>';
            }
            echo '</ol>';

            if ($preparation['pret']) {
                echo '<form method="post" class="filters">' . View::csrfField($csrf)
                    . '<input type="hidden" name="action" value="volume_save"><input type="hidden" name="n" value="' . View::e($numeroVolume) . '">'
                    . '<label>Volume à répartir <input type="number" name="heures" min="1" max="5000" step="1" value="'
                    . View::e((string) ($volume['simule'] ? (int) round($volume['heures']) : 600)) . '" style="width:6rem"> h</label>'
                    . '<label>Mode <select name="mode">';
                foreach ($modes as $cleMode => $libelleMode) {
                    $sel = $volume['mode'] === $cleMode ? ' selected' : '';
                    echo '<option value="' . $cleMode . '"' . $sel . '>' . $libelleMode . '</option>';
                }
                echo '</select></label><button>'
                    . ($volume['simule'] ? 'Remplacer le volume enregistré' : 'Enregistrer le volume et calculer la répartition')
                    . '</button></form>';
            } else {
                echo '<p class="muted">Les étapes 0 à 2 doivent être terminées pour saisir le volume et lancer l estimation.</p>';
            }

            if ($volume['simule']) {
                if (empty($volume['valide'])) {
                    echo '<form method="post" class="filters" style="margin-top:.4rem">' . View::csrfField($csrf)
                        . '<input type="hidden" name="action" value="volume_valider"><input type="hidden" name="n" value="' . View::e($numeroVolume) . '">'
                        . '<button>Valider le volume pour KompBoard</button>'
                        . '<span class="muted" style="align-self:center">Le rend disponible à la création d une session dans KompBoard.</span></form>';
                } else {
                    echo '<p><span class="tag ok">Volume validé</span>'
                        . (!empty($volume['valide_le']) ? ' le ' . View::e(date('d/m/Y H:i', strtotime((string) $volume['valide_le']))) : '')
                        . ' · disponible dans KompBoard.</p>';
                }
                echo '<p class="muted">' . (!empty($volume['valide']) ? 'Volume validé' : 'Volume enregistré') . ' : ' . number_format($volume['heures'], 0, ',', ' ') . ' h, mode '
                    . View::e($modes[$volume['mode']] ?? $volume['mode']) . '.</p>';
                echo '<table><thead><tr><th>Bloc</th><th>Compétence</th><th>Unités</th><th>Part</th><th>Heures</th><th>Étiquettes</th></tr></thead><tbody>';
                foreach ($volume['lignes'] as $ligne) {
                    echo '<tr><td>' . View::e($ligne['bloc']) . '</td><td>' . View::e($ligne['libelle']) . '</td><td>'
                        . $ligne['unites'] . '</td><td>' . number_format($ligne['part'], 1, ',', ' ') . ' %</td><td>'
                        . number_format($ligne['heures'], 0, ',', ' ') . ' h</td><td>'
                        . View::e(implode(', ', $ligne['etiquettes'])) . '</td></tr>';
                }
                echo '</tbody></table>';
                echo '<h2>Par étiquette</h2>';
                echo '<table><thead><tr><th>Étiquette</th><th>Part</th><th>Heures</th></tr></thead><tbody>';
                foreach ($volume['etiquettes'] as $blocEtiquette) {
                    echo '<tr><td>' . View::e($blocEtiquette['libelle']) . '</td><td>'
                        . number_format($blocEtiquette['part'], 1, ',', ' ') . ' %</td><td>'
                        . number_format($blocEtiquette['heures'], 0, ',', ' ') . ' h</td></tr>';
                }
                echo '</tbody></table>';
            }
        }

    } else {
        $propositions = $etiquettes->propositions();
        echo '<form method="post" class="filters">' . View::csrfField($csrf)
            . '<input type="hidden" name="action" value="etiquette_auto"><button>Proposer depuis les favoris</button>'
            . '<span class="muted" style="align-self:center">Le lexique ne crée aucune étiquette : il choisit dans la liste existante.</span></form>';
        if ($propositions === []) {
            echo '<p class="muted">Aucune proposition en attente.</p>';
        } else {
            echo '<table><thead><tr><th>Fiche</th><th>Compétence</th><th>Étiquette</th><th>Méthode</th><th>Score</th><th></th></tr></thead><tbody>';
            foreach ($propositions as $proposition) {
                echo '<tr><td>' . View::e((string) $proposition['numero_fiche']) . '</td>'
                    . '<td>' . View::e((string) ($proposition['competence'] ?? $proposition['savoir_faire'])) . '</td>'
                    . '<td>' . View::e($proposition['etiquette_code']) . '</td>'
                    . '<td>' . View::e($proposition['methode']) . '</td><td>' . View::e((string) $proposition['score']) . '</td>'
                    . '<td style="white-space:nowrap"><form method="post" style="display:inline">' . View::csrfField($csrf)
                    . '<input type="hidden" name="action" value="etiquette"><input type="hidden" name="id" value="' . (int) $proposition['id'] . '">'
                    . '<input type="hidden" name="statut" value="acceptee"><button class="small">Accepter</button></form> '
                    . '<form method="post" style="display:inline">' . View::csrfField($csrf)
                    . '<input type="hidden" name="action" value="etiquette"><input type="hidden" name="id" value="' . (int) $proposition['id'] . '">'
                    . '<input type="hidden" name="statut" value="refusee"><button class="small danger">Refuser</button></form></td></tr>';
            }
            echo '</tbody></table>';
        }
    }

    }
} elseif ($page === 'imports') {
    echo '<h1>Imports</h1>';
    echo '<div style="display:flex;gap:.6rem;flex-wrap:wrap;margin-bottom:1.2rem">';
    echo '<form method="post" action="import.php">' . View::csrfField($csrf)
        . '<input type="hidden" name="etape" value="csv">'
        . '<button type="submit">Relancer l import CSV</button></form>';
    echo '<form method="post" action="import.php">' . View::csrfField($csrf)
        . '<input type="hidden" name="etape" value="xml">'
        . '<button class="ghost" type="submit">Relancer le complément XML</button></form>';
    echo '</div>';
    echo '<p class="muted">Chaque relance télécharge l export du jour et l applique. Le CSV pose le socle, '
        . 'l XML complète les fiches existantes ; l XML ne crée aucune fiche.</p>';

    echo '<h2>Archives téléchargées</h2>';
    $dossierTmp = rtrim((string) $config['paths']['tmp'], '/');
    $familles = [
        'Socle CSV' => glob($dossierTmp . '/export-fiches-csv-*.zip') ?: [],
        'Complément XML' => glob($dossierTmp . '/export-fiches-rncp-*.zip') ?: [],
    ];
    $aucune = true;
    foreach ($familles as $libelle => $archives) {
        if ($archives === []) {
            continue;
        }
        $aucune = false;
        usort($archives, static fn (string $a, string $b): int => filemtime($b) <=> filemtime($a));
        echo '<h3>' . View::e($libelle) . '</h3>';
        echo '<table><thead><tr><th>Archive</th><th>Taille</th><th>Téléchargée le</th><th></th></tr></thead><tbody>';
        foreach (array_slice($archives, 0, Entretien::ARCHIVES_GARDEES) as $archive) {
            $taille = (int) filesize($archive);
            echo '<tr><td>' . View::e(basename($archive)) . '</td>'
                . '<td>' . number_format($taille / 1048576, 1, ',', ' ') . ' Mo</td>'
                . '<td class="muted">' . View::e(date('Y-m-d H:i', (int) filemtime($archive))) . '</td>'
                . '<td><a href="?dl=' . urlencode(basename($archive)) . '">Télécharger</a></td></tr>';
        }
        echo '</tbody></table>';
    }
    if ($aucune) {
        echo '<p class="muted">Aucune archive conservée dans tmp/.</p>';
    } else {
        echo '<p class="muted">Les archives restent dans tmp/, hors racine web ; ce lien est la seule voie d accès. '
            . 'Seules les ' . Entretien::ARCHIVES_GARDEES . ' plus récentes de chaque famille sont conservées, '
            . 'les autres sont supprimées automatiquement.</p>';
        echo '<p class="muted">L avancement de chaque tranche du cron se lit dans <a href="?p=journal">Journal</a>.</p>';
    }

    echo '<h2>Entretien du stockage</h2>';
    echo '<p class="muted">Purge immédiate : archives au-delà des ' . Entretien::ARCHIVES_GARDEES
        . ' plus récentes de chaque famille, journaux et historique d audit de plus de '
        . Entretien::JOURS_JOURNAUX . ' jours. Le cron applique le même entretien à chaque passage.</p>';
    echo '<form method="post">' . View::csrfField($csrf)
        . '<input type="hidden" name="action" value="entretien">'
        . '<button class="ghost">Lancer l entretien maintenant</button></form>';

    echo '<h2>Historique des runs</h2><table><thead><tr><th>Source</th><th>Date source</th><th>Début</th><th>Fin</th><th>Statut</th><th>Lues</th><th>Écrites</th><th>Message</th></tr></thead><tbody>';
    foreach ($repository->imports(50) as $run) {
        echo '<tr><td>' . View::e($run['source_kind']) . '</td><td>' . View::e((string) $run['source_date']) . '</td>'
            . '<td>' . View::e($run['started_at']) . '</td><td>' . View::e((string) $run['finished_at']) . '</td>'
            . '<td><span class="tag ' . ($run['status'] === 'ok' ? 'ok' : ($run['status'] === 'running' ? 'warn' : 'ko')) . '">' . View::e($run['status']) . '</span></td>'
            . '<td>' . View::e((string) $run['rows_read']) . '</td><td>' . View::e((string) $run['rows_written']) . '</td>'
            . '<td class="muted">' . View::e((string) $run['message']) . '</td></tr>';
    }
    echo '</tbody></table>';
} elseif ($page === 'maj') {
    $updaterMaj = new Updater($config, dirname(__DIR__));
    echo '<h1>Mise à jour</h1>';
    echo '<style>.journal{white-space:pre-wrap;overflow-wrap:anywhere;max-width:100%;font-size:12px}'
        . ' .maj-lien{display:inline-block;margin:.3rem 0 .6rem;padding:.45rem .9rem;border:1px solid #14304a;border-radius:6px;'
        . 'text-decoration:none;color:#14304a;font-weight:600;white-space:nowrap}.c-at-lib .titre-cp{margin:.5rem 0 .2rem;font-size:.8rem}
.c-at-lib .liste-cp{margin:0 0 0 1rem;padding:0;font-size:.82rem}
.c-at-lib .liste-cp li{margin:.22rem 0}
</style>';
    echo '<p><a class="maj-lien" href="install.php">Ouvrir install.php</a>'
        . ' <span class="muted">Applique les scripts de schéma en attente (010 à 015) et affiche ce qui manque.</span></p>';
    echo '<h2>Version en cours : ' . View::e($updaterMaj->versionInstallee()) . '</h2>';
    $dateVersion = $updaterMaj->dateVersion();
    echo '<p class="muted">version.txt' . ($dateVersion !== null ? ' écrit le ' . View::e(date('Y-m-d H:i', $dateVersion)) : ' sans date') . '. L archive est téléchargée, son empreinte SHA-256 vérifiée, puis présentée avant toute écriture.</p>';
    $schemaMaj = null;
    try {
        $migrationsMaj = new Migrations(Db::pdo($config['db']), (string) ($config['paths']['schema'] ?? dirname(__DIR__) . '/schema'));
        $schemaMaj = $migrationsMaj->etat();
    } catch (Throwable $e) {
        echo '<div class="err">Etat du schéma illisible : ' . View::e($e->getMessage()) . '</div>';
    }
    if (is_array($schemaMaj)) {
        echo '<h2>Schéma de la base</h2>';
        echo '<p class="muted">Dernière migration appliquée : version ' . (int) $schemaMaj['derniere']
            . ' sur ' . count($schemaMaj['fichiers']) . ' script(s). Chaque script est appliqué une seule fois, '
            . 'dans l ordre de son numéro, et son passage est enregistré dans schema_migration.</p>';
        if ($schemaMaj['en_attente'] === []) {
            echo '<p class="muted">Aucune migration en attente.</p>';
        } else {
            echo '<table><thead><tr><th>Script</th><th>État</th></tr></thead><tbody>';
            foreach ($schemaMaj['en_attente'] as $migrationMaj) {
                echo '<tr><td>' . View::e($migrationMaj['fichier']) . '</td><td><span class="tag warn">en attente</span></td></tr>';
            }
            echo '</tbody></table>';
            echo '<form method="post" class="filters">' . View::csrfField($csrf)
                . '<input type="hidden" name="action" value="migration_appliquer">'
                . '<button>Appliquer les migrations en attente</button></form>';
        }
    }
    $journalInstalle = $updaterMaj->journalInstalle(8000);
    if ($journalInstalle === '') {
        echo '<p class="muted">CHANGELOG.md absent à la racine du projet.</p>';
    } else {
        echo '<h2>Journal des versions installé</h2>';
        echo '<pre class="journal" style="max-height:26rem;overflow:auto">' . View::e($journalInstalle) . '</pre>';
        echo '<p class="muted">Début du fichier CHANGELOG.md ; le détail des versions suivantes reste dans le fichier.</p>';
    }
    $cheminMaj = (string) ($_SESSION['maj_archive'] ?? '');
    $analyseMaj = null;
    if ($cheminMaj !== '' && is_file($cheminMaj)) {
        try {
            $analyseMaj = $updaterMaj->analyser($cheminMaj);
        } catch (Throwable $e) {
            echo '<div class="err">Archive illisible : ' . View::e($e->getMessage()) . '</div>';
        }
    }
    if (is_array($analyseMaj)) {
        echo '<h2>Archive préparée — version ' . View::e($analyseMaj['version'] !== '' ? $analyseMaj['version'] : 'non précisée') . '</h2>';
        echo '<p class="muted">' . $analyseMaj['total'] . ' fichier(s) dans l archive · '
            . count($analyseMaj['modifies']) . ' à remplacer · ' . count($analyseMaj['ajoutes']) . ' nouveau(x) · '
            . $analyseMaj['identiques'] . ' identique(s).</p>';
        if ($analyseMaj['modifies'] !== [] || $analyseMaj['ajoutes'] !== []) {
            echo '<table><thead><tr><th>Fichier</th><th>État</th></tr></thead><tbody>';
            foreach ($analyseMaj['ajoutes'] as $fichierMaj) {
                echo '<tr><td>' . View::e($fichierMaj) . '</td><td><span class="tag warn">nouveau</span></td></tr>';
            }
            foreach ($analyseMaj['modifies'] as $fichierMaj) {
                echo '<tr><td>' . View::e($fichierMaj) . '</td><td><span class="tag ko">remplacé</span></td></tr>';
            }
            echo '</tbody></table>';
        }
        if ($analyseMaj['journal'] !== '') {
            echo '<h2>Journal des versions de l archive</h2>';
            echo '<pre class="journal">' . View::e(mb_substr($analyseMaj['journal'], 0, 6000)) . '</pre>';
        }
        echo '<h2>Aperçu du README</h2>';
        if (trim($analyseMaj['readme']) === '') {
            echo '<p class="muted">Archive sans README.</p>';
        } else {
            echo '<pre class="journal">' . View::e(mb_substr($analyseMaj['readme'], 0, 16000)) . '</pre>';
        }
        echo '<div style="display:flex;gap:.6rem;margin-top:1rem;flex-wrap:wrap">';
        echo '<form method="post">' . View::csrfField($csrf)
            . '<input type="hidden" name="action" value="maj_appliquer">'
            . '<button type="submit">Appliquer la mise à jour</button></form>';
        echo '<form method="post">' . View::csrfField($csrf)
            . '<input type="hidden" name="action" value="maj_annuler">'
            . '<button class="ghost" type="submit">Abandonner</button></form>';
        echo '</div>';
        echo '<p class="muted">config.php et tmp/ ne sont jamais remplacés ; les fichiers écrasés sont copiés dans tmp/updates/ avant écriture.</p>';
    } else {
        echo '<form method="post" class="filters">' . View::csrfField($csrf);
        echo '<input type="hidden" name="action" value="maj_preparer">';
        echo '<input type="url" name="url" placeholder="https://…/connecteur-rncp-tampon-v7.0.zip" style="flex:1;min-width:320px" required>';
        echo '<input type="text" name="sha256" placeholder="empreinte SHA-256 (64 caractères)" style="min-width:320px" required>';
        echo '<button type="submit">Télécharger et vérifier</button></form>';
        echo '<h2>Ou déposer l archive</h2>';
        echo '<form method="post" enctype="multipart/form-data" class="filters">' . View::csrfField($csrf);
        echo '<input type="hidden" name="action" value="maj_televerser">';
        echo '<input type="file" name="archive" accept=".zip,application/zip" style="flex:1;min-width:320px" required>';
        echo '<button type="submit" style="white-space:nowrap">Envoyer l archive</button></form>';
        echo '<p class="muted">Le fichier est enregistré dans tmp/updates/, empreinte calculée, puis présenté avant toute écriture. Aucune URL ni empreinte à saisir.</p>';
        echo '<p class="muted">Voie par URL : l empreinte est obligatoire, elle garantit que l archive reçue est bien celle annoncée. '
            . 'Aucune écriture n a lieu avant la validation de l aperçu.</p>';
    }
} elseif ($page === 'mail') {
    $reglageCron = (array) ($config['cron'] ?? []);
    $adresseCron = trim((string) ($reglageCron['to'] ?? ''));
    $adresseOperateur = trim((string) ($config['security']['operator_email'] ?? ''));
    $adresseEffective = CronMail::destinataire($config);
    echo '<h1>Mail</h1>';
    echo '<p class="muted">Les résumés du cron partent vers cette adresse. Un test manuel vérifie que le serveur accepte l envoi, sans attendre le prochain passage.</p>';
    echo '<table><tbody>';
    echo '<tr><th style="width:220px">Fonction mail()</th><td>'
        . (CronMail::disponible() ? '<span class="tag ok">disponible</span>' : '<span class="tag ko">désactivée</span>') . '</td></tr>';
    echo '<tr><th>Destinataire des résumés</th><td>' . View::e($adresseEffective !== '' ? $adresseEffective : 'aucun') . '</td></tr>';
    echo '<tr><th>Origine de l adresse</th><td>' . View::e(
        $adresseCron !== '' ? 'rubrique cron.to'
            : ($adresseOperateur !== '' ? 'security.operator_email' : 'non renseignée')
    ) . '</td></tr>';
    echo '<tr><th>Expéditeur</th><td>' . View::e(CronMail::expediteur($config)) . '</td></tr>';
    echo '<tr><th>Mode</th><td>' . View::e((string) ($reglageCron['mode'] ?? 'nouveau'))
        . ' <span class="muted">(nouveau · toujours · erreurs · fin · jamais)</span></td></tr>';
    echo '</tbody></table>';
    echo '<p class="muted">Le bilan quotidien accompagne le résumé dès que l’import du jour a chargé des lignes : nouvelles certifications, certifications expirées ou inactives, disparitions et autres modifications. Il part quel que soit le mode, sauf « jamais ».</p>';
    echo '<h2>Test manuel</h2>';
    echo '<form method="post" class="filters">' . View::csrfField($csrf);
    echo '<input type="hidden" name="action" value="mail_test">';
    echo '<input type="email" name="adresse" value="' . View::e($adresseEffective) . '" placeholder="adresse de test" style="min-width:300px">';
    echo '<button type="submit">Envoyer un message de test</button></form>';
    echo '<p class="muted">Le message part immédiatement. S il est accepté mais n arrive pas, vérifier les indésirables, '
        . 'puis les filtres anti-spam de l hébergement et la cohérence du domaine de l expéditeur.</p>';
} elseif ($page === 'deploiement') {
    Suivi::page($csrf);
} elseif ($page === 'diag') {
    Diag::page($config);
} elseif ($page === 'journal') {
    $journal = new Journal($config);
    $choix = [200, 1000, 5000, 20000];
    $nombre = (int) ($_GET['n'] ?? 1000);
    if (!in_array($nombre, $choix, true)) {
        $nombre = 1000;
    }
    $filtre = trim((string) ($_GET['q'] ?? ''));
    echo '<h1>Journal du cron</h1>';
    if (!$journal->present()) {
        echo '<p class="muted">Aucun fichier tmp/cron.log : il sera créé au premier passage du cron.</p>';
    } else {
        echo '<p class="muted">tmp/cron.log · ' . number_format($journal->taille() / 1024, 0, ',', ' ') . ' Ko';
        if ($journal->modifie() !== null) {
            echo ' · dernière écriture le ' . View::e(date('Y-m-d H:i:s', (int) $journal->modifie()));
        }
        echo '</p>';
        echo '<form method="get" class="filters"><input type="hidden" name="p" value="journal">';
        echo '<select name="n">';
        foreach ($choix as $option) {
            echo '<option value="' . $option . '"' . ($option === $nombre ? ' selected' : '') . '>'
                . number_format($option, 0, ',', ' ') . ' dernières lignes</option>';
        }
        echo '</select>';
        echo '<input type="search" name="q" value="' . View::e($filtre) . '" placeholder="Filtrer : Tranche, Position, erreur...">';
        echo '<button type="submit">Afficher</button>';
        echo '<a href="?journal=1&amp;n=' . $nombre . ($filtre !== '' ? '&amp;q=' . urlencode($filtre) : '')
            . '" style="align-self:center;font-size:14px">Télécharger en .log</a></form>';
        $extrait = $journal->dernieres($nombre, $filtre);
        echo '<p class="muted">' . count($extrait['lignes']) . ' ligne(s) affichée(s)'
            . ($filtre !== '' ? ' pour le filtre « ' . View::e($filtre) . ' »' : '')
            . ($extrait['tronque'] ? ' — lecture limitée aux 8 derniers Mo du fichier' : '') . '.</p>';
        echo '<pre class="journal">';
        foreach ($extrait['lignes'] as $ligne) {
            echo View::e($ligne) . "\n";
        }
        echo '</pre>';
        echo '<p class="muted">Lecture depuis la fin du fichier, par blocs de 64 Ko : le journal n est jamais chargé en entier.</p>';
    }
} elseif ($page === 'documents') {
    require __DIR__ . '/documents.php';
} elseif ($page === 'favoris') {
    $favoris = $repository->favoris($operatorId);
    echo '<h1>Favoris</h1>';
    if ($favoris === []) {
        echo '<p class="muted">Aucun favori. Utiliser l étoile dans la liste des certifications.</p>';
    } else {
        echo '<table><thead><tr><th>Code</th><th>Intitulé</th><th>Avancement</th><th>Niveau</th><th>État</th><th>Ajouté</th></tr></thead><tbody>';
        foreach ($favoris as $favori) {
            $numeroFavori = (string) $favori['numero_fiche'];
            $prepFavori = $etiquettes->preparation($numeroFavori);
            $estProgrammeFavori = !empty($prepFavori['programme'])
                || (string) ($favori['source'] ?? 'rncp') === 'education_nationale';
            $badges = [];
            if ($estProgrammeFavori) {
                if ((int) ($prepFavori['blocs'] ?? 0) > 0 && (int) ($prepFavori['competences'] ?? 0) > 0) {
                    $badges[] = '<span class="tag ok">Programme généré</span>';
                } else {
                    $badges[] = '<span class="tag ko">Programme à générer</span>';
                }
            } else {
                if (!empty($prepFavori['reac'])) {
                    $badges[] = '<span class="tag ok">REAC chargé</span>';
                    if ((int) ($prepFavori['nonvalides'] ?? 0) > 0) {
                        $badges[] = '<span class="tag warn">Liens : ' . (int) $prepFavori['nonvalides'] . ' à valider</span>';
                    } else {
                        $badges[] = '<span class="tag ok">Liens validés</span>';
                    }
                } else {
                    $reacPartiel = !empty($prepFavori['reac_fichier']) || !empty($prepFavori['reac_donnees'])
                        || (int) ($prepFavori['reac_competences'] ?? 0) > 0;
                    $badges[] = $reacPartiel
                        ? '<span class="tag warn">REAC incomplet</span>'
                        : '<span class="tag ko">REAC à charger</span>';
                }
            }
            if ($favori['volume_heures'] !== null) {
                $heuresFavori = (float) $favori['volume_heures'];
                $heureTexte = rtrim(rtrim(number_format($heuresFavori, 1, ',', ' '), '0'), ',');
                $badges[] = !empty($favori['volume_valide'])
                    ? '<span class="tag ok">Volume validé · ' . View::e($heureTexte . ' h') . '</span>'
                    : '<span class="tag warn">Volume à valider · ' . View::e($heureTexte . ' h') . '</span>';
            } else {
                $badges[] = '<span class="tag">Volume à définir</span>';
            }
            $programmeGenereFavori = $estProgrammeFavori
                && (int) ($prepFavori['blocs'] ?? 0) > 0
                && (int) ($prepFavori['competences'] ?? 0) > 0;
            $estValideFavori = !empty($favori['volume_valide'])
                && $favori['volume_heures'] !== null
                && ($estProgrammeFavori
                    ? $programmeGenereFavori
                    : (!empty($prepFavori['reac']) && (int) ($prepFavori['nonvalides'] ?? 0) === 0));
            $estBloquantFavori = $estProgrammeFavori
                ? !$programmeGenereFavori
                : empty($prepFavori['reac']);
            $classeEtatFavori = $estValideFavori ? 'etat-valide' : ($estBloquantFavori ? 'etat-bloquant' : 'etat-encours');
            echo '<tr class="' . $classeEtatFavori . '"><td><a href="?p=fiche&amp;n=' . urlencode((string) $favori['numero_fiche']) . '">' . View::e($favori['numero_fiche']) . '</a></td>'
                . '<td>' . View::e($favori['intitule']) . ($estProgrammeFavori ? ' <span class="tag ok">BO</span>' : (!empty($favori['reac']) ? ' <span class="tag ok">REAC</span>' : '')) . '</td>'
                . '<td><div class="avancement" style="display:flex;gap:.28rem;flex-wrap:wrap;min-width:190px">' . implode('', $badges) . '</div></td>'
                . '<td>' . View::e((string) $favori['niveau_code']) . '</td>'
                . '<td>' . View::e((string) $favori['actif']) . '</td><td class="muted">' . View::e($favori['cree_le']) . '</td></tr>';
        }
        echo '</tbody></table>';
    }
} else {
    echo '<div class="err">Page inconnue.</div>';
}

View::footer();
