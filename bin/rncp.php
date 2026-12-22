#!/usr/bin/env php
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
    fwrite(STDERR, "config.php absent : copier config.example.php" . PHP_EOL);
    exit(1);
}
$config = require $configFile;
$GLOBALS['rncp_journal'] = array();

function out(string $message = ''): void
{
    echo $message . PHP_EOL;
    $GLOBALS['rncp_journal'][] = $message;
}

function options(array $args): array
{
    $options = [];
    foreach ($args as $arg) {
        if (str_starts_with($arg, '--')) {
            $parts = explode('=', substr($arg, 2), 2);
            $options[$parts[0]] = $parts[1] ?? true;
        }
    }
    return $options;
}

$argvCopy = $argv;
array_shift($argvCopy);
$command = (string) (array_shift($argvCopy) ?? 'help');
$options = options($argvCopy);
$positionals = array_values(array_filter($argvCopy, static fn (string $a): bool => !str_starts_with($a, '--')));

try {
    Migrations::auto($config);
    $rapportEntretien = Entretien::auto($config);
    switch ($command) {
        case 'entretien':
            foreach ($rapportEntretien as $ligneEntretien) {
                out($ligneEntretien);
            }
            break;
        case 'install':
            $installer = new Installer($config);
            $result = $installer->install(isset($options['force']));
            if ($result['missing_before'] === []) {
                out('Base deja complete : ' . count($installer->requiredTables()) . ' tables attendues, aucune creation.');
            } else {
                out('Tables manquantes avant installation : ' . implode(', ', $result['missing_before']));
                out('Scripts appliques : ' . implode(', ', $result['applied']));
                out($result['missing_after'] === []
                    ? 'Installation terminee, base conforme.'
                    : 'ATTENTION, objets encore absents : ' . implode(', ', $result['missing_after']));
            }
            break;

        case 'check':
            $installer = new Installer($config);
            $missing = $installer->missing();
            out('Tables attendues : ' . count($installer->requiredTables()));
            out('Tables presentes : ' . count($installer->existingTables()));
            out($missing === [] ? 'Etat : conforme.' : 'Manquantes : ' . implode(', ', $missing));
            break;

        case 'rncp:fetch':
            $source = new RncpSource(new Http($config['http']['user_agent'], (int) $config['http']['timeout']));
            $export = $source->latestExport();
            out('Export retenu : ' . $export['title'] . ' (' . $export['date'] . ')');
            $download = $source->download($export, $config['paths']['tmp']);
            out('Fichier : ' . $download['path']);
            out('SHA-256 : ' . $download['sha256']);
            out('Etape suivante : php bin/rncp.php rncp:import --file=' . $download['path']);
            break;

        case 'rncp:import':
            if (!isset($options['file'])) {
                throw new RuntimeException('Option --file obligatoire (archive CSV).');
            }
            $importer = new RncpImporter(Db::pdo($config['db']), $config);
            $result = $importer->importZip((string) $options['file'], (string) ($options['url'] ?? ''), isset($options['date']) ? (string) $options['date'] : null);
            out('Import RNCP termine, run ' . $result['run_id']);
            out('Fiches : ' . $result['certification'] . ' | blocs : ' . $result['bloc'] . ' | competences : ' . $result['competence'] . ' | nomenclatures : ' . $result['nomenclature']);
            break;

        case 'rncp:fetch-xml':
            $source = new RncpSource(new Http($config['http']['user_agent'], (int) $config['http']['timeout']));
            $export = $source->latestExport('xml');
            out('Export XML retenu : ' . $export['title'] . ' (schema ' . $export['version'] . ')');
            $download = $source->download($export, $config['paths']['tmp']);
            out('Fichier : ' . $download['path']);
            out('Etape suivante : php bin/rncp.php rncp:xml --file=' . $download['path']);
            break;

        case 'rncp:xml':
            if (!isset($options['file'])) {
                throw new RuntimeException('Option --file obligatoire (archive XML).');
            }
            $xmlImporter = new RncpXmlImporter(Db::pdo($config['db']), $config);
            $resultat = $xmlImporter->importChunk(
                (string) $options['file'],
                (string) ($options['url'] ?? ''),
                isset($options['date']) ? (string) $options['date'] : null,
                (int) ($options['debut'] ?? 0),
                (int) ($options['limite'] ?? 0)
            );
            out('Run ' . $resultat['run_id'] . ' : fiches ' . $resultat['fiches'] . ', inchangees ' . $resultat['inchangees'] . ', blocs ' . $resultat['blocs'] . ', ignorees ' . $resultat['ignorees']);
            out('Position ' . $resultat['position'] . ' / ' . $resultat['total'] . ($resultat['termine'] ? ' : termine.' : ' : a poursuivre avec --debut=' . $resultat['position']));
            break;

        case 'rncp:competences':
            // Reconstruit les competences RNCP depuis le texte des blocs (l XML les porte),
            // car l export CSV n en contient aucune et un reimport du socle vide la table.
            $resultat = (new RncpImporter(Db::pdo($config['db']), $config))
                ->reconstruireCompetences(isset($options['fiche']) ? (string) $options['fiche'] : null);
            out('Competences reconstruites : ' . $resultat['competences'] . ' sur ' . $resultat['blocs'] . ' blocs.');
            out('Etape suivante : link:auto pour realigner les rapprochements REAC.');
            break;

        case 'rncp:poursuite':
            // Heure de debut du passage : le digest ne retient que les imports termines pendant cette execution.
            $GLOBALS['rncp_poursuite_debut'] = date('Y-m-d H:i:s');
            // Sequence pour cron : socle CSV si besoin, puis complement XML dans la meme execution, sans limite par defaut.
            // Le CSV puis l XML passent dans le meme passage ; --limite=N borne le travail.
            $limite = max(0, (int) ($options['limite'] ?? 0));
            // Verrou : deux executions cron ne doivent jamais se chevaucher.
            $verrouChemin = rtrim((string) $config['paths']['tmp'], '/') . '/cron.lock';
            $verrou = @fopen($verrouChemin, 'c');
            if ($verrou === false || !flock($verrou, LOCK_EX | LOCK_NB)) {
                out('Une execution est deja en cours, passage ignore.');
                break;
            }
            $pdo = Db::pdo($config['db']);
            $source = new RncpSource(new Http($config['http']['user_agent'], (int) $config['http']['timeout']));
            $tmp = rtrim((string) $config['paths']['tmp'], '/');

            $csv = $source->latestExport();
            $verif = $pdo->prepare("SELECT COUNT(*) FROM audit_import WHERE source_kind IN ('csv','rncp_csv') AND source_date = ? AND status = 'ok'");
            $verif->execute([$csv['date']]);
            if ((int) $verif->fetchColumn() === 0) {
                out('Socle CSV du ' . $csv['date'] . ' non charge : import.');
                $fichier = $tmp . '/' . $csv['title'];
                if (!is_file($fichier)) {
                    $telechargement = $source->download($csv, $tmp);
                    $fichier = $telechargement['path'];
                }
                $socle = (new RncpImporter($pdo, $config))->importZip($fichier, (string) ($csv['url'] ?? ''), $csv['date']);
                out('Socle charge : fiches ' . $socle['certification'] . ', blocs ' . $socle['bloc'] . ', nomenclatures ' . $socle['nomenclature']);
                out('Passage au complement XML dans la meme execution.');
            }

            $xml = $source->latestExport('xml');
            $fichier = $tmp . '/' . $xml['title'];
            if (!is_file($fichier)) {
                out('Telechargement de l archive XML du ' . $xml['date'] . '.');
                $telechargement = $source->download($xml, $tmp);
                $fichier = $telechargement['path'];
            }
            $empreinte = hash_file('sha256', $fichier) ?: '';
            $requete = $pdo->prepare("SELECT empreinte, position, fini FROM audit_curseur WHERE source = 'rncp_xml'");
            $requete->execute();
            $etat = $requete->fetch();
            $debut = 0;
            if (is_array($etat) && (string) $etat['empreinte'] === $empreinte) {
                if ((int) $etat['fini'] === 1) {
                    out('Complement XML deja termine pour cette archive, rien a faire.');
                    break;
                }
                $debut = (int) $etat['position'];
            }
            $resultat = (new RncpXmlImporter($pdo, $config))->importChunk($fichier, (string) ($xml['url'] ?? ''), $xml['date'], $debut, $limite);
            $maj = $pdo->prepare('INSERT INTO audit_curseur (source, empreinte, position, total, fini, maj) VALUES (?,?,?,?,?,NOW()) '
                . 'ON DUPLICATE KEY UPDATE empreinte = VALUES(empreinte), position = VALUES(position), total = VALUES(total), '
                . 'fini = VALUES(fini), maj = NOW()');
            $maj->execute(['rncp_xml', $empreinte, $resultat['position'], $resultat['total'], $resultat['termine'] ? 1 : 0]);
            out('Tranche : fiches ' . $resultat['fiches'] . ', inchangees ' . $resultat['inchangees'] . ', blocs ' . $resultat['blocs'] . ', ignorees ' . $resultat['ignorees']);
            out('Position ' . $resultat['position'] . ' / ' . $resultat['total'] . ($resultat['termine'] ? ' : termine.' : ' : execution suivante poursuit.'));
            break;

        case 'reac:fetch':
            $numero = $positionals[0] ?? 'RNCP38667';
            $source = new ReacSource(new Http($config['http']['user_agent'], (int) $config['http']['timeout']), $config);
            $download = $source->download($numero, $config['paths']['tmp']);
            out('REAC telecharge : ' . $download['path']);
            out('SHA-256 : ' . $download['sha256']);
            out('Etape suivante : php bin/rncp.php reac:import --file=' . $download['path'] . ' --fiche=' . $numero);
            break;

        case 'reac:import':
            if (!isset($options['file']) || !isset($options['fiche'])) {
                throw new RuntimeException('Options --file et --fiche obligatoires.');
            }
            $importer = new ReacImporter(Db::pdo($config['db']), $config, new ReacParser());
            $result = $importer->importPdf((string) $options['file'], (string) $options['fiche'], 'upload', (string) ($options['url'] ?? ''));
            if ($result['already']) {
                out('PDF deja importe (document ' . $result['document_id'] . ').');
            } else {
                out('REAC importe : ' . $result['competences'] . ' competences, ' . ($result['items'] ?? 0) . ' items.');
            }
            break;

        case 'reac:text':
            if (!isset($options['file']) || !isset($options['fiche'])) {
                throw new RuntimeException('Options --file et --fiche obligatoires.');
            }
            $importer = new ReacImporter(Db::pdo($config['db']), $config, new ReacParser());
            $resultat = $importer->importText((string) $options['file'], (string) $options['fiche'], 'manuel', null);
            out($resultat['already']
                ? 'Texte deja importe.'
                : 'REAC importe depuis le texte : ' . $resultat['competences'] . ' competences.');
            break;

        case 'volume:calc':
            $etiquettesVolume = new Etiquettes(Db::pdo($config['db']));
            $rapport = $etiquettesVolume->recalculerFavoris();
            if ($rapport === []) {
                out('Aucune fiche favorite : rien a calculer.');
                break;
            }
            foreach ($rapport as $ligne) {
                out($ligne['numero'] . ' : ' . $ligne['competences'] . ' competences, mode ' . $ligne['mode']
                    . ', ' . (int) round($ligne['heures']) . ' h'
                    . ($ligne['defaut'] ? ' (defaut de calcul, non enregistre)' : ''));
            }
            break;

        case 'etiquette:auto':
            $etiquettesCli = new Etiquettes(Db::pdo($config['db']));
            $resEtiquettes = $etiquettesCli->proposerFavoris();
            out($resEtiquettes['propositions'] . ' proposition(s) sur ' . $resEtiquettes['fiches'] . ' fiche(s) favorite(s).');
            break;

        case 'link:auto':
            $numero = $positionals[0] ?? (string) ($options['fiche'] ?? 'RNCP38667');
            $importer = new ReacImporter(Db::pdo($config['db']), $config, new ReacParser());
            out('Liens proposes : ' . $importer->link($numero) . ' (a valider)');
            break;

        case 'link:list':
            $numero = $positionals[0] ?? 'RNCP38667';
            $stmt = Db::pdo($config['db'])->prepare('SELECT l.id, rc.numero AS reac, c.libelle AS rncp, l.methode, l.score '
                . 'FROM reac_lien l JOIN reac_competence rc ON rc.id = l.reac_competence_id '
                . 'JOIN rncp_competence c ON c.id = l.competence_id '
                . 'WHERE l.statut = \'attente\' AND c.numero_fiche = ? ORDER BY rc.numero');
            $stmt->execute([$numero]);
            $rows = $stmt->fetchAll();
            if ($rows === []) {
                out('Aucun lien en attente.');
            }
            foreach ($rows as $row) {
                out($row['id'] . ' | REAC n' . $row['reac'] . ' -> ' . mb_substr((string) $row['rncp'], 0, 70) . ' | ' . $row['methode'] . ' ' . $row['score']);
            }
            break;

        case 'link:validate':
            $id = (int) ($positionals[0] ?? 0);
            if ($id <= 0) {
                throw new RuntimeException('Identifiant de lien attendu.');
            }
            $stmt = Db::pdo($config['db'])->prepare('UPDATE reac_lien SET valide = 1, statut = \'valide\', commentaire = ? WHERE id = ?');
            $stmt->execute([(string) ($options['comment'] ?? 'valide en CLI'), $id]);
            out($stmt->rowCount() === 1 ? 'Lien ' . $id . ' valide.' : 'Lien introuvable.');
            break;

        case 'status':
            $stats = (new Repository(Db::pdo($config['db'])))->stats();
            foreach ($stats as $key => $value) {
                if (is_array($value)) {
                    out($key . ' : ' . json_encode($value, JSON_UNESCAPED_UNICODE));
                } else {
                    out($key . ' : ' . $value);
                }
            }
            break;

        case 'search':
            $filters = [
                'q' => $positionals[0] ?? (string) ($options['q'] ?? ''),
                'niveau' => (string) ($options['niveau'] ?? ''),
                'etat' => (string) ($options['etat'] ?? ''),
                'code' => (string) ($options['code'] ?? ''),
            ];
            $repository = new Repository(Db::pdo($config['db']));
            foreach ($repository->search($filters, 20) as $row) {
                out($row['numero_fiche'] . ' | N' . $row['niveau_code'] . ' | ' . $row['actif'] . ' | ' . $row['intitule'] . ' | ' . $row['nb_competences'] . ' comp.');
            }
            break;

        case 'show':
            $numero = $positionals[0] ?? 'RNCP38667';
            $fiche = (new Repository(Db::pdo($config['db'])))->fiche($numero);
            if ($fiche === null) {
                throw new RuntimeException('Fiche inconnue : ' . $numero);
            }
            out($fiche['numero_fiche'] . ' - ' . $fiche['intitule']);
            out('Niveau ' . $fiche['niveau_code'] . ' | ' . $fiche['actif'] . ' | fin ' . $fiche['date_fin_enregistrement']);
            foreach ($fiche['blocs'] as $bloc) {
                out('');
                out('[' . $bloc['code'] . '] ' . $bloc['libelle']);
            }
            out('');
            foreach ($fiche['competences'] as $competence) {
                out('C' . $competence['ordre'] . ' ' . mb_substr((string) $competence['libelle'], 0, 90));
                out('   criteres : ' . count($competence['criteres']) . ' | savoir-faire : ' . count($competence['savoir_faire']) . ' | savoirs : ' . count($competence['savoirs']));
            }
            break;

        default:
            out('Commandes disponibles :');
            out('  install [--force]                     cree la base et les objets manquants');
            out('  check                                 etat de la base');
            out('  entretien                             purge archives et journaux (3 archives, 30 jours)');
            out('  rncp:fetch                            telecharge le dernier export CSV officiel');
            out('  rncp:import --file=... [--url=] [--date=]');
            out('  rncp:fetch-xml                        telecharge l export XML du jour');
            out('  rncp:xml --file=...                   complete les fiches depuis l XML');
            out('  rncp:poursuite [--limite=0] [--mail=adresse] [--mail-mode=toujours|erreurs|fin]');
  out('  rncp:competences [--fiche=RNCP38667] reconstruit les competences depuis les blocs');
            out('  reac:fetch RNCP38667                  telecharge le PDF du REAC');
            out('  reac:import --file=... --fiche=...    parse un PDF (necessite pdftotext)');
            out('  reac:text --file=... --fiche=...      charge le texte issu de pdftotext -layout');
            out('  link:auto [RNCP38667]                 propose les liens REAC / RNCP
  etiquette:auto                        propose des etiquettes pour les favoris
  volume:calc                           calcule les parts de volume des favoris');
            out('  link:list [RNCP38667]                 liens a valider');
            out('  link:validate ID [--comment=...]');
            out('  status | search "mot" | show RNCP38667');
            break;
    }
    if ($command === 'rncp:poursuite') {
        CronMail::envoyer($config, $options, $command, $GLOBALS['rncp_journal'] ?? [], null);
    }
} catch (Throwable $e) {
    fwrite(STDERR, 'ERREUR : ' . $e->getMessage() . PHP_EOL);
    if ($command === 'rncp:poursuite') {
        CronMail::envoyer($config, $options, $command, $GLOBALS['rncp_journal'] ?? [], $e->getMessage());
    }
    exit(2);
}
