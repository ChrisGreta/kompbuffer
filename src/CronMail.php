<?php
declare(strict_types=1);

/**
 * Resume d execution du cron par mail, et test manuel depuis le backoffice.
 * Reglages : config.php, rubrique cron (to, from, mode, url), surchargeables
 * par --mail=adresse et --mail-mode=toujours|erreurs|fin.
 */
final class CronMail
{
    /** Destinataire effectif : --mail, puis cron.to, puis security.operator_email. */
    public static function destinataire(array $config, array $options = []): string
    {
        $reglage = (array) ($config['cron'] ?? []);
        return trim((string) ($options['mail'] ?? ($reglage['to'] ?? ($config['security']['operator_email'] ?? ''))));
    }

    public static function expediteur(array $config): string
    {
        $reglage = (array) ($config['cron'] ?? []);
        $from = trim((string) ($reglage['from'] ?? ''));
        return $from !== '' ? $from : 'rncp-tampon@' . (gethostname() ?: 'serveur');
    }

    public static function disponible(): bool
    {
        return function_exists('mail');
    }

    /**
     * Bilan des changements enregistrés par les imports terminés depuis le début
     * du passage courant. Sert au mail quotidien : nouvelles certifications,
     * certifications expirees ou inactives, disparitions et autres modifications.
     *
     * @return array{lignes: array<int,string>, activite: bool, nouvelles: int, expirees: int}
     */
    public static function digest(array $config, ?string $depuis = null): array
    {
        $resultat = ['lignes' => [], 'activite' => false, 'nouvelles' => 0, 'expirees' => 0];
        try {
            $pdo = Db::pdo($config['db']);
            $debut = $depuis !== null && $depuis !== '' ? $depuis : date('Y-m-d H:i:s');

            $stmt = $pdo->prepare(
                "SELECT id, source_date, started_at, finished_at, rows_written
                 FROM audit_import
                 WHERE source_kind = 'rncp_csv' AND status = 'ok'
                   AND finished_at IS NOT NULL AND finished_at >= ?
                 ORDER BY id DESC LIMIT 1"
            );
            $stmt->execute([$debut]);
            $csv = $stmt->fetch(PDO::FETCH_ASSOC);

            $stmt = $pdo->prepare(
                "SELECT id, rows_read, rows_written
                 FROM audit_import
                 WHERE source_kind = 'rncp_xml' AND status = 'ok'
                   AND finished_at IS NOT NULL AND finished_at >= ?
                 ORDER BY id DESC LIMIT 1"
            );
            $stmt->execute([$debut]);
            $xml = $stmt->fetch(PDO::FETCH_ASSOC);

            $lignes = [];
            $nouvelles = 0;
            $expirees = 0;

            if (is_array($csv)) {
                $resultat['activite'] = true;
                $runId = (int) $csv['id'];
                $dateImport = trim((string) ($csv['source_date'] ?? ''));
                if ($dateImport === '') {
                    $dateImport = substr((string) $csv['started_at'], 0, 10);
                }
                $lignes[] = 'Bilan de l’import RNCP du ' . self::dateFr($dateImport) . ' :';

                $nouvelles = self::compteChangements($pdo, $runId, 'ajout');
                $resultat['nouvelles'] = $nouvelles;
                $lignes[] = '- Nouvelles certifications : ' . $nouvelles;
                self::ajouterListe($lignes, self::listeChangements($pdo, $runId, 'ajout'), $nouvelles, '');

                $filtreExpirees = " AND (c.actif = 'INACTIVE' OR (c.date_fin_enregistrement IS NOT NULL AND c.date_fin_enregistrement <= CURDATE()))";
                $expirees = self::compteChangements($pdo, $runId, 'modification', $filtreExpirees);
                $resultat['expirees'] = $expirees;
                $lignes[] = '- Certifications expirées ou inactives (parmi les fiches modifiées) : ' . $expirees;
                self::ajouterListe($lignes, self::listeChangements($pdo, $runId, 'modification', $filtreExpirees), $expirees, 'expiree');

                $disparues = self::compteChangements($pdo, $runId, 'disparition');
                $lignes[] = '- Certifications disparues de l’export : ' . $disparues;
                self::ajouterListe($lignes, self::listeChangements($pdo, $runId, 'disparition'), $disparues, '');

                $modifiees = self::compteChangements($pdo, $runId, 'modification');
                $autres = max(0, $modifiees - $expirees);
                $lignes[] = '- Autres certifications modifiées : ' . $autres;

                $nbEcheances = (int) $pdo->query(
                    "SELECT COUNT(*) FROM rncp_certification
                     WHERE date_fin_enregistrement = CURDATE() AND actif = 'ACTIVE' AND disparue = 0"
                )->fetchColumn();
                if ($nbEcheances > 0) {
                    $echeances = $pdo->query(
                        "SELECT numero_fiche, intitule, date_fin_enregistrement
                         FROM rncp_certification
                         WHERE date_fin_enregistrement = CURDATE() AND actif = 'ACTIVE' AND disparue = 0
                         ORDER BY intitule LIMIT 10"
                    )->fetchAll(PDO::FETCH_ASSOC);
                    $lignes[] = '- Certifications arrivant à échéance aujourd’hui : ' . $nbEcheances;
                    foreach ($echeances as $row) {
                        $lignes[] = '    ' . $row['numero_fiche'] . ' - ' . $row['intitule']
                            . ' (fin ' . self::dateFr((string) $row['date_fin_enregistrement']) . ')';
                    }
                    if ($nbEcheances > count($echeances)) {
                        $lignes[] = '    … et ' . ($nbEcheances - count($echeances)) . ' autre(s).';
                    }
                }
            }

            if (is_array($xml)) {
                $resultat['activite'] = true;
                $ecrites = (int) $xml['rows_written'];
                if ($ecrites > 0) {
                    $lignes[] = 'Complément XML : ' . $ecrites . ' fiche(s) mise(s) à jour.';
                }
            }

            $resultat['lignes'] = $lignes;
        } catch (Throwable $e) {
            error_log('CronMail digest : ' . $e->getMessage());
        }
        return $resultat;
    }

    private static function compteChangements(PDO $pdo, int $runId, string $action, string $filtre = ''): int
    {
        $sql = "SELECT COUNT(DISTINCT ac.numero_fiche)
                FROM audit_change ac
                JOIN rncp_certification c ON c.numero_fiche = ac.numero_fiche
                WHERE ac.import_run_id = :r AND ac.entite = 'rncp_certification' AND ac.action = :a"
            . $filtre;
        $stmt = $pdo->prepare($sql);
        $stmt->execute(['r' => $runId, 'a' => $action]);
        return (int) $stmt->fetchColumn();
    }

    /** @return array<int,array<string,mixed>> */
    private static function listeChangements(PDO $pdo, int $runId, string $action, string $filtre = ''): array
    {
        $sql = "SELECT c.numero_fiche, c.intitule, c.actif, c.date_fin_enregistrement
                FROM audit_change ac
                JOIN rncp_certification c ON c.numero_fiche = ac.numero_fiche
                WHERE ac.import_run_id = :r AND ac.entite = 'rncp_certification' AND ac.action = :a"
            . $filtre . "
                GROUP BY c.numero_fiche, c.intitule, c.actif, c.date_fin_enregistrement
                ORDER BY c.intitule
                LIMIT 10";
        $stmt = $pdo->prepare($sql);
        $stmt->execute(['r' => $runId, 'a' => $action]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @param array<int,string> $lignes @param array<int,array<string,mixed>> $rows */
    private static function ajouterListe(array &$lignes, array $rows, int $total, string $genre): void
    {
        foreach ($rows as $row) {
            $suffixe = '';
            if ($genre === 'expiree') {
                if ((string) ($row['actif'] ?? '') === 'INACTIVE') {
                    $suffixe = ' (inactive)';
                } elseif (!empty($row['date_fin_enregistrement'])) {
                    $suffixe = ' (fin ' . self::dateFr((string) $row['date_fin_enregistrement']) . ')';
                }
            }
            $lignes[] = '    ' . $row['numero_fiche'] . ' - ' . $row['intitule'] . $suffixe;
        }
        if ($total > count($rows)) {
            $lignes[] = '    … et ' . ($total - count($rows)) . ' autre(s).';
        }
    }

    private static function dateFr(string $date): string
    {
        $ts = strtotime($date);
        return $ts === false ? $date : date('d/m/Y', $ts);
    }

    /**
     * Envoi immediat d un message de test.
     *
     * @return array{ok: bool, message: string}
     */
    public static function tester(array $config, string $adresse): array
    {
        $adresse = trim($adresse);
        if (!filter_var($adresse, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'message' => 'Adresse invalide : ' . ($adresse === '' ? 'aucune adresse fournie' : $adresse) . '.'];
        }
        if (!self::disponible()) {
            return ['ok' => false, 'message' => 'La fonction mail() est désactivée sur ce serveur.'];
        }
        $sujet = '[RNCP] Test du ' . date('d/m H:i');
        $corps = "Message de test envoyé depuis le backoffice de la base tampon RNCP.\n"
            . 'Serveur : ' . (gethostname() ?: 'inconnu') . "\n"
            . 'Version PHP : ' . PHP_VERSION . "\n"
            . 'Expéditeur : ' . self::expediteur($config) . "\n"
            . "Si ce message arrive, l'envoi des résumés de cron fonctionnera.\n";
        if (!self::expedier($adresse, $sujet, $corps, $config)) {
            return ['ok' => false, 'message' => 'Le serveur a refusé le message ; consulter les journaux de messagerie de cPanel.'];
        }
        return ['ok' => true, 'message' => 'Message accepté par le serveur pour ' . $adresse
            . '. Vérifier la boîte de réception, puis les indésirables.'];
    }

    /**
     * @param array<int,string> $journal lignes deja affichees par la commande
     */
    public static function envoyer(array $config, array $options, string $commande, array $journal, ?string $erreur): void
    {
        $reglage = (array) ($config['cron'] ?? []);
        $destinataire = self::destinataire($config, $options);
        $mode = strtolower(trim((string) ($options['mail-mode'] ?? ($reglage['mode'] ?? 'nouveau'))));
        if ($mode === 'jamais' || $destinataire === '') {
            return;
        }
        if (!filter_var($destinataire, FILTER_VALIDATE_EMAIL)) {
            fwrite(STDERR, 'Destinataire de mail invalide : ' . $destinataire . PHP_EOL);
            return;
        }

        $lignes = array_values(array_filter(
            array_map('trim', $journal),
            static fn (string $ligne): bool => $ligne !== ''
        ));
        $texte = implode("\n", $lignes);
        $position = null;
        if (preg_match('/Position\s+(\d+)\s*\/\s*(\d+)/', $texte, $m)) {
            $position = $m[1] . '/' . $m[2];
        }
        $termine = str_contains($texte, ': termine.') || str_contains($texte, 'deja termine');
        $digest = self::digest($config, isset($GLOBALS['rncp_poursuite_debut']) ? (string) $GLOBALS['rncp_poursuite_debut'] : null);
        $digestActif = !empty($digest['activite']);

        // Mode nouveau (defaut) : silence quand rien ne bouge. Un socle CSV recharge
        // sans tranche XML, un verrou deja pris ou une archive deja traitee ne sont
        // pas des nouvelles ; une progression, une fin, une archive fraiche ou une
        // erreur en sont.
        $progression = preg_match('/Tranche\s*:\s*fiches\s*(\d+)/u', $texte, $m) === 1 && (int) $m[1] > 0;
        $archiveNeuve = str_contains($texte, 'Telechargement de l archive XML');
        $socleSeul = str_contains($texte, 'Socle charge') && !$progression;
        if ($erreur === null && $mode === 'nouveau' && !$digestActif) {
            if ($lignes === [] || $socleSeul || !($progression || $termine || $archiveNeuve)) {
                return;
            }
        }

        // Autres modes : toujours (chaque passage), erreurs (echecs seulement), fin (derniere tranche ou echec).
        if ($erreur === null && $mode === 'erreurs' && !$digestActif) {
            return;
        }
        if ($erreur === null && $mode === 'fin' && !$termine && !$digestActif) {
            return;
        }

        $lien = trim((string) ($reglage['url'] ?? ''));
        $sujet = '[RNCP] ' . date('d/m H:i') . ' '
            . ($erreur !== null ? 'ECHEC' : ($digestActif ? 'Quotidien' : ($termine ? 'TERMINE' : 'OK')));
        if ($digestActif) {
            $compte = [];
            if ((int) ($digest['nouvelles'] ?? 0) > 0) {
                $compte[] = (int) $digest['nouvelles'] . ' nouv.';
            }
            if ((int) ($digest['expirees'] ?? 0) > 0) {
                $compte[] = (int) $digest['expirees'] . ' expir.';
            }
            if ($compte !== []) {
                $sujet .= ' - ' . implode(', ', $compte);
            }
        } elseif ($position !== null) {
            $sujet .= ' - ' . $position;
        }
        $corps = ['Execution ' . $commande . ' sur ' . (gethostname() ?: 'serveur'), date('Y-m-d H:i:s'), ''];
        if ($erreur !== null) {
            $corps[] = 'ERREUR : ' . $erreur;
            $corps[] = '';
        }
        if ($digestActif) {
            foreach ((array) $digest['lignes'] as $ligneDigest) {
                $corps[] = (string) $ligneDigest;
            }
            $corps[] = '';
            $corps[] = 'Journal du passage :';
        }
        foreach ($lignes as $ligne) {
            $corps[] = $ligne;
        }
        $corps[] = '';
        $corps[] = $lien !== '' ? 'Detail : ' . $lien : 'Detail : backoffice, onglet Journal.';

        if (!self::disponible()) {
            fwrite(STDERR, 'mail() indisponible : resume non envoye.' . PHP_EOL);
            return;
        }
        if (!self::expedier($destinataire, $sujet, implode("\n", $corps), $config)) {
            fwrite(STDERR, 'Envoi du resume impossible : verifier la fonction mail du serveur.' . PHP_EOL);
        }
    }

    private static function expedier(string $destinataire, string $sujet, string $corps, array $config): bool
    {
        if (!function_exists('mail')) {
            return false;
        }
        $entetes = implode("\r\n", [
            'From: ' . self::expediteur($config),
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
        ]);
        return (bool) @mail(
            $destinataire,
            mb_encode_mimeheader($sujet, 'UTF-8'),
            $corps,
            $entetes
        );
    }
}
