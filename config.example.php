<?php
declare(strict_types=1);

// Copier en config.php et renseigner les identifiants.
return [
    'db' => [
        'host' => 'localhost',
        'port' => 3306,
        'name' => 'moncompte_rncptampon',
        'user' => 'moncompte_rncp',
        'pass' => '',
        'charset' => 'utf8mb4',
    ],
    'security' => [
        // Cle d acces au backoffice : 32 caracteres aleatoires minimum.
        // Generer avec : php -r "echo bin2hex(random_bytes(24));"
        'secret_key' => 'CHANGEME-remplacer-par-une-cle-aleatoire',
        'session_minutes' => 120,
        'operator_name' => 'Administrateur',
        'operator_email' => 'admin@local',
    ],
    'http' => [
        'user_agent' => 'rncp-tampon/4.1 (contact: formation)',
        'timeout' => 90,
    ],
    'reac' => [
        'pdftotext' => 'pdftotext',
        'delay_ms' => 800,
    ],
    'cron' => [
        // Resume d execution envoye apres chaque passage de rncp:poursuite.
        // Vide = aucun mail. Surchargeable par --mail= et --mail-mode=.
        // Le bilan quotidien (nouvelles, expirees, disparues) part des qu un import a charge des lignes, sauf mode jamais.
        'to' => '',                // vide = security.operator_email
        'from' => '',
        'mode' => 'nouveau', // nouveau | toujours | erreurs | fin | jamais
        'url' => 'https://app.skills4ai.eu/rncp-tampon/public/index.php?p=journal',
    ],
    'paths' => [
        'schema' => __DIR__ . '/schema',
        'tmp' => __DIR__ . '/tmp',
    ],
    // Entretien du stockage : applique a chaque passage du cron.
    'entretien' => [
        'archives' => 3,   // archives d import conservees par famille
        'jours' => 30,     // duree de conservation des journaux et de l audit
    ],
    'search' => [
        'google_key' => '',
        'google_cx'  => '',
    ],
];
