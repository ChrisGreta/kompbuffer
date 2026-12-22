<?php
declare(strict_types=1);

/**
 * Pont entre KompBoard et le buffer : entree automatique par la cle de config.php
 * et lecture, en JSON, des fiches favorites avec leur etat de preparation.
 * Aucune donnee metier n est modifiee ici : seules les migrations de schema en attente sont appliquees.
 */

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
$config = require $configFile;

$attendu = (string) ($config['security']['secret_key'] ?? '');
$cle = (string) ($_GET['cle'] ?? $_SERVER['HTTP_X_KOMPBUFFER_CLE'] ?? '');

$repondre = static function (int $code, array $charge): never {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($charge, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
};

if ($attendu === '' || strlen($cle) < 16 || !hash_equals($attendu, $cle)) {
    $repondre(403, ['erreur' => 'Cle refusee.']);
}

if (isset($_GET['etat'])) {
    Migrations::auto($config);
    $pdo = Db::pdo($config['db']);
    $etiquettes = new Etiquettes($pdo);
    $requete = $pdo->query(
        'SELECT c.numero_fiche, c.intitule, c.niveau_code, c.volume_heures, c.volume_mode, c.volume_valide, c.volume_valide_le, MAX(f.cree_le) AS cree_le'
        . ' FROM bo_favori f JOIN rncp_certification c ON c.numero_fiche = f.numero_fiche'
        . ' GROUP BY c.numero_fiche, c.intitule, c.niveau_code, c.volume_heures, c.volume_mode, c.volume_valide, c.volume_valide_le'
        . ' ORDER BY MAX(f.cree_le) DESC'
    );
    $fiches = [];
    foreach ($requete->fetchAll(PDO::FETCH_ASSOC) as $ligne) {
        $numero = (string) $ligne['numero_fiche'];
        $etat = $etiquettes->preparation($numero);
        $referentiel = ($etat['reac_fichier'] && $etat['reac_donnees']) || $etat['competences'] > 0;
        $fiches[] = [
            'numero' => $numero,
            'intitule' => (string) $ligne['intitule'],
            'niveau' => (string) $ligne['niveau_code'],
            'etape1' => trim((string) $ligne['intitule']) !== '',
            'etape2' => $referentiel,
            'reac_fichier' => (bool) $etat['reac_fichier'],
            'reac_donnees' => (bool) $etat['reac_donnees'],
            'competences' => (int) $etat['competences'],
            'liens_a_valider' => (int) $etat['nonvalides'],
            'pret' => (bool) $etat['pret'],
            'volume_heures' => $ligne['volume_heures'] !== null ? (float) $ligne['volume_heures'] : null,
            'volume_mode' => (string) ($ligne['volume_mode'] ?? 'heures'),
            'volume_valide' => !empty($ligne['volume_valide']),
            'volume_valide_le' => $ligne['volume_valide_le'] ?? null,
            'ajoute_le' => (string) ($ligne['cree_le'] ?? ''),
        ];
    }

    $repondre(200, [
        'application' => 'kompBuffer',
        'version' => trim((string) @file_get_contents($root . '/version.txt')),
        'genere_le' => date('c'),
        'total' => count($fiches),
        'fiches' => $fiches,
    ]);
}

$auth = new Auth($config);
$auth->start();
if (!$auth->login($cle)) {
    http_response_code(403);
    exit('Cle refusee.');
}

$suite = 'index.php?p=dashboard';
$numero = trim((string) ($_GET['n'] ?? ''));
if ($numero !== '') {
    $suite = 'index.php?p=fiche&n=' . rawurlencode($numero);
}
header('Location: ' . $suite);
exit;
