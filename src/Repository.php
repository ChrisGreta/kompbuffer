<?php
declare(strict_types=1);

final class Repository
{
    public function __construct(private PDO $pdo) {}

    public function search(array $filters, int $limit = 25, int $offset = 0): array
    {
        $where = ['1=1'];
        $params = [];
        if (($filters['q'] ?? '') !== '') {
            $where[] = '(intitule_norm LIKE ? OR numero_fiche LIKE ?)';
            $params[] = '%' . $this->normalize((string) $filters['q']) . '%';
            $params[] = '%' . strtoupper((string) $filters['q']) . '%';
        }
        if (($filters['code'] ?? '') !== '') {
            $where[] = 'numero_fiche LIKE ?';
            $params[] = '%' . strtoupper((string) $filters['code']) . '%';
        }
        if (($filters['niveau'] ?? '') !== '') {
            $where[] = 'niveau_code = ?';
            $params[] = (string) $filters['niveau'];
        }
        $source = (string) ($filters['source'] ?? '');
        if ($source === 'rncp' || $source === 'education_nationale') {
            if ($this->aColonneSource()) {
                $where[] = 'c.source = ?';
                $params[] = $source;
            } elseif ($source === 'education_nationale') {
                $where[] = "c.numero_fiche LIKE 'EN-%'";
            } else {
                $where[] = "c.numero_fiche NOT LIKE 'EN-%'";
            }
        }
        if (($filters['matiere'] ?? '') !== '' && $this->aTablesDoc()) {
            $where[] = 'EXISTS (SELECT 1 FROM doc_certification dc JOIN doc_matiere dm ON dm.document_id = dc.document_id '
                . 'WHERE dc.numero_fiche = c.numero_fiche AND dm.matiere = ?)';
            $params[] = (string) $filters['matiere'];
        }
        if (($filters['etat'] ?? '') !== '') {
            $where[] = 'actif = ?';
            $params[] = (string) $filters['etat'];
        }
        if (!($filters['inactives'] ?? false)) {
            $where[] = 'disparue = 0';
        }
        $joursEchus = max(0, (int) ($filters['jours'] ?? 365));
        $modeEchues = (string) ($filters['echues'] ?? 'exclure');
        if ($modeEchues === 'exclure') {
            $where[] = "(c.date_fin_enregistrement IS NULL OR c.date_fin_enregistrement = '0000-00-00'"
                . " OR DATE(c.date_fin_enregistrement) >= DATE_SUB(CURDATE(), INTERVAL " . $joursEchus . " DAY))";
        } elseif ($modeEchues === 'seules') {
            $where[] = "(c.date_fin_enregistrement IS NOT NULL AND c.date_fin_enregistrement <> '0000-00-00'"
                . " AND DATE(c.date_fin_enregistrement) < DATE_SUB(CURDATE(), INTERVAL " . $joursEchus . " DAY))";
        }
        if (($filters['certificateur'] ?? '') !== '') {
            $where[] = 'EXISTS (SELECT 1 FROM rncp_certification_certificateur cc WHERE cc.numero_fiche = c.numero_fiche AND cc.siret = ?)';
            $params[] = (string) $filters['certificateur'];
        }
        if (($filters['reac'] ?? '') === 'oui') {
            $where[] = 'EXISTS (SELECT 1 FROM reac_document d WHERE d.numero_fiche = c.numero_fiche AND d.statut IN ("parse","partiel"))';
        } elseif (($filters['reac'] ?? '') === 'non') {
            $where[] = 'NOT EXISTS (SELECT 1 FROM reac_document d WHERE d.numero_fiche = c.numero_fiche AND d.statut IN ("parse","partiel"))';
        }
        $exprSource = $this->aColonneSource() ? 'c.source' : "(CASE WHEN c.numero_fiche LIKE 'EN-%' THEN 'education_nationale' ELSE 'rncp' END)";
        $sql = 'SELECT c.numero_fiche, c.intitule, c.niveau_code, c.actif, c.type_enregistrement, c.date_fin_enregistrement, c.disparue, ' . $exprSource . ' AS source, '
            . '(SELECT COUNT(*) FROM rncp_bloc b WHERE b.numero_fiche = c.numero_fiche) AS nb_blocs, '
            . '(SELECT COUNT(*) FROM rncp_competence k WHERE k.numero_fiche = c.numero_fiche) AS nb_competences, '
            . '(SELECT GROUP_CONCAT(DISTINCT ct.nom SEPARATOR " / ") FROM rncp_certification_certificateur cc '
            . 'JOIN rncp_certificateur ct ON ct.siret = cc.siret WHERE cc.numero_fiche = c.numero_fiche) AS certificateurs, '
            . 'EXISTS (SELECT 1 FROM reac_document d WHERE d.numero_fiche = c.numero_fiche AND d.statut IN ("parse","partiel")) AS reac '
            . 'FROM rncp_certification c WHERE ' . implode(' AND ', $where)
            . ' ORDER BY c.intitule LIMIT ' . (int) $limit . ' OFFSET ' . (int) $offset;
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function total(array $filters): int
    {
        $where = ['1=1'];
        $params = [];
        if (($filters['q'] ?? '') !== '') {
            $where[] = '(intitule_norm LIKE ? OR numero_fiche LIKE ?)';
            $params[] = '%' . $this->normalize((string) $filters['q']) . '%';
            $params[] = '%' . strtoupper((string) $filters['q']) . '%';
        }
        if (($filters['niveau'] ?? '') !== '') {
            $where[] = 'niveau_code = ?';
            $params[] = (string) $filters['niveau'];
        }
        $source = (string) ($filters['source'] ?? '');
        if ($source === 'rncp' || $source === 'education_nationale') {
            if ($this->aColonneSource()) {
                $where[] = 'c.source = ?';
                $params[] = $source;
            } elseif ($source === 'education_nationale') {
                $where[] = "c.numero_fiche LIKE 'EN-%'";
            } else {
                $where[] = "c.numero_fiche NOT LIKE 'EN-%'";
            }
        }
        if (($filters['matiere'] ?? '') !== '' && $this->aTablesDoc()) {
            $where[] = 'EXISTS (SELECT 1 FROM doc_certification dc JOIN doc_matiere dm ON dm.document_id = dc.document_id '
                . 'WHERE dc.numero_fiche = c.numero_fiche AND dm.matiere = ?)';
            $params[] = (string) $filters['matiere'];
        }
        if (($filters['etat'] ?? '') !== '') {
            $where[] = 'actif = ?';
            $params[] = (string) $filters['etat'];
        }
        if (($filters['code'] ?? '') !== '') {
            $where[] = 'numero_fiche LIKE ?';
            $params[] = '%' . strtoupper((string) $filters['code']) . '%';
        }
        if (!($filters['inactives'] ?? false)) {
            $where[] = 'disparue = 0';
        }
        $joursEchus = max(0, (int) ($filters['jours'] ?? 365));
        $modeEchues = (string) ($filters['echues'] ?? 'exclure');
        if ($modeEchues === 'exclure') {
            $where[] = "(c.date_fin_enregistrement IS NULL OR c.date_fin_enregistrement = '0000-00-00'"
                . " OR DATE(c.date_fin_enregistrement) >= DATE_SUB(CURDATE(), INTERVAL " . $joursEchus . " DAY))";
        } elseif ($modeEchues === 'seules') {
            $where[] = "(c.date_fin_enregistrement IS NOT NULL AND c.date_fin_enregistrement <> '0000-00-00'"
                . " AND DATE(c.date_fin_enregistrement) < DATE_SUB(CURDATE(), INTERVAL " . $joursEchus . " DAY))";
        }
        if (($filters['certificateur'] ?? '') !== '') {
            $where[] = 'EXISTS (SELECT 1 FROM rncp_certification_certificateur cc WHERE cc.numero_fiche = c.numero_fiche AND cc.siret = ?)';
            $params[] = (string) $filters['certificateur'];
        }
        if (($filters['reac'] ?? '') === 'oui') {
            $where[] = 'EXISTS (SELECT 1 FROM reac_document d WHERE d.numero_fiche = c.numero_fiche AND d.statut IN ("parse","partiel"))';
        } elseif (($filters['reac'] ?? '') === 'non') {
            $where[] = 'NOT EXISTS (SELECT 1 FROM reac_document d WHERE d.numero_fiche = c.numero_fiche AND d.statut IN ("parse","partiel"))';
        }
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM rncp_certification c WHERE ' . implode(' AND ', $where));
        $stmt->execute($params);
        return (int) $stmt->fetchColumn();
    }

    public function fiche(string $numero): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM rncp_certification WHERE numero_fiche = ?');
        $stmt->execute([$numero]);
        $fiche = $stmt->fetch();
        if ($fiche === false) {
            return null;
        }
        $blocs = $this->pdo->prepare('SELECT * FROM rncp_bloc WHERE numero_fiche = ? ORDER BY code');
        $blocs->execute([$numero]);
        $fiche['blocs'] = $blocs->fetchAll();

        $comp = $this->pdo->prepare('SELECT c.id, c.ordre, c.libelle, b.id AS bloc_id, b.code AS bloc_code, b.ordre AS bloc_ordre, '
            . 'l.valide, l.methode, l.score, rc.id AS reac_id, rc.numero AS reac_numero, rc.description, rc.contexte '
            . 'FROM rncp_competence c JOIN rncp_bloc b ON b.id = c.bloc_id '
            . 'LEFT JOIN reac_lien l ON l.competence_id = c.id AND l.statut <> \'refuse\' '
            . 'LEFT JOIN reac_competence rc ON rc.id = l.reac_competence_id '
            . 'WHERE c.numero_fiche = ? ORDER BY b.code, c.ordre');
        $comp->execute([$numero]);
        $competences = $comp->fetchAll();

        $crit = $this->pdo->prepare('SELECT libelle FROM reac_critere WHERE reac_competence_id = ? ORDER BY ordre');
        $sf = $this->pdo->prepare('SELECT libelle FROM reac_savoir_faire WHERE reac_competence_id = ? ORDER BY ordre');
        $sav = $this->pdo->prepare('SELECT libelle FROM reac_savoir WHERE reac_competence_id = ? ORDER BY ordre');
        foreach ($competences as $i => $competence) {
            $competences[$i]['criteres'] = [];
            $competences[$i]['savoir_faire'] = [];
            $competences[$i]['savoirs'] = [];
            if ($competence['reac_id'] !== null) {
                $crit->execute([$competence['reac_id']]);
                $competences[$i]['criteres'] = $crit->fetchAll(PDO::FETCH_COLUMN);
                $sf->execute([$competence['reac_id']]);
                $competences[$i]['savoir_faire'] = $sf->fetchAll(PDO::FETCH_COLUMN);
                $sav->execute([$competence['reac_id']]);
                $competences[$i]['savoirs'] = $sav->fetchAll(PDO::FETCH_COLUMN);
            }
        }
        $fiche['competences'] = $competences;

        $cert = $this->pdo->prepare('SELECT ct.siret, ct.nom FROM rncp_certification_certificateur cc '
            . 'JOIN rncp_certificateur ct ON ct.siret = cc.siret WHERE cc.numero_fiche = ? ORDER BY ct.nom');
        $cert->execute([$numero]);
        $fiche['certificateurs'] = $cert->fetchAll();

        foreach (['rome' => 'rncp_rome', 'nsf' => 'rncp_nsf', 'formacode' => 'rncp_formacode'] as $cle => $table) {
            $stmt = $this->pdo->prepare('SELECT code, libelle FROM ' . $table . ' WHERE numero_fiche = ? ORDER BY code');
            $stmt->execute([$numero]);
            $fiche[$cle] = $stmt->fetchAll();
        }

        $voies = $this->pdo->prepare('SELECT libelle FROM rncp_voie_acces WHERE numero_fiche = ? ORDER BY libelle');
        $voies->execute([$numero]);
        $fiche['voies'] = $voies->fetchAll();

        $corr = $this->pdo->prepare('SELECT numero_fiche, ancienne_certif, nouvelle_certif FROM rncp_correspondance '
            . 'WHERE numero_fiche = ? OR ancienne_certif = ? OR nouvelle_certif = ? LIMIT 50');
        $corr->execute([$numero, $numero, $numero]);
        $fiche['correspondances'] = $corr->fetchAll();

        $idcc = $this->pdo->prepare('SELECT code, libelle FROM rncp_idcc WHERE numero_fiche = ? ORDER BY code');
        $idcc->execute([$numero]);
        $fiche['idcc'] = $idcc->fetchAll();

        $partenaires = $this->pdo->prepare('SELECT nom, siret FROM rncp_partenaire WHERE numero_fiche = ? ORDER BY nom');
        $partenaires->execute([$numero]);
        $fiche['partenaires'] = $partenaires->fetchAll();

        $docs = $this->pdo->prepare('SELECT id, source_kind, source_url, fichier, file_sha256, nb_pages, parser_version, statut, created_at '
            . 'FROM reac_document WHERE numero_fiche = ? OR code_titre = ? ORDER BY id DESC');
        $docs->execute([$numero, $numero]);
        $fiche['reac_documents'] = $docs->fetchAll();

        return $fiche;
    }

    public function stats(): array
    {
        return [
            'certifications' => (int) $this->pdo->query('SELECT COUNT(*) FROM rncp_certification')->fetchColumn(),
            'actives' => (int) $this->pdo->query("SELECT COUNT(*) FROM rncp_certification WHERE actif = 'ACTIVE'")->fetchColumn(),
            'blocs' => (int) $this->pdo->query('SELECT COUNT(*) FROM rncp_bloc')->fetchColumn(),
            'competences' => (int) $this->pdo->query('SELECT COUNT(*) FROM rncp_competence')->fetchColumn(),
            'reac_documents' => (int) $this->pdo->query('SELECT COUNT(*) FROM reac_document')->fetchColumn(),
            'liens_valides' => (int) $this->pdo->query("SELECT COUNT(*) FROM reac_lien WHERE statut = 'valide'")->fetchColumn(),
            'liens_a_valider' => (int) $this->pdo->query("SELECT COUNT(*) FROM reac_lien WHERE statut = 'attente'")->fetchColumn(),
            'liens_refuses' => (int) $this->pdo->query("SELECT COUNT(*) FROM reac_lien WHERE statut = 'refuse'")->fetchColumn(),
            'anomalies_ouvertes' => (int) $this->pdo->query('SELECT COUNT(*) FROM audit_anomalie WHERE resolue_le IS NULL')->fetchColumn(),
            'dernier_import' => $this->pdo->query('SELECT source_kind, started_at, status FROM audit_import ORDER BY id DESC LIMIT 1')->fetch(),
        ];
    }


    public function ensureOperator(string $nom, string $email): int
    {
        $stmt = $this->pdo->prepare('SELECT id FROM sec_utilisateur WHERE email = ?');
        $stmt->execute([$email]);
        $id = $stmt->fetchColumn();
        if ($id !== false) {
            return (int) $id;
        }
        $insert = $this->pdo->prepare('INSERT INTO sec_utilisateur (nom, email, role, actif) VALUES (?,?,?,1)');
        $insert->execute([$nom, $email, 'admin']);
        return (int) $this->pdo->lastInsertId();
    }

    public function isFavori(int $utilisateurId, string $numero): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM bo_favori WHERE utilisateur_id = ? AND numero_fiche = ?');
        $stmt->execute([$utilisateurId, $numero]);
        return $stmt->fetchColumn() !== false;
    }

    public function toggleFavori(int $utilisateurId, string $numero): bool
    {
        if ($this->isFavori($utilisateurId, $numero)) {
            $stmt = $this->pdo->prepare('DELETE FROM bo_favori WHERE utilisateur_id = ? AND numero_fiche = ?');
            $stmt->execute([$utilisateurId, $numero]);
            return false;
        }
        $stmt = $this->pdo->prepare('INSERT INTO bo_favori (utilisateur_id, numero_fiche, cree_le) VALUES (?,?,NOW())');
        $stmt->execute([$utilisateurId, $numero]);
        return true;
    }

    public function favoris(int $utilisateurId): array
    {
        $stmt = $this->pdo->prepare('SELECT c.numero_fiche, c.intitule, c.niveau_code, c.actif, c.source, '
            . 'c.volume_heures, c.volume_mode, c.volume_valide, c.volume_valide_le, f.cree_le, '
            . 'EXISTS (SELECT 1 FROM reac_document d WHERE d.numero_fiche = c.numero_fiche AND d.statut IN ("parse","partiel")) AS reac '
            . 'FROM bo_favori f JOIN rncp_certification c ON c.numero_fiche = f.numero_fiche '
            . 'WHERE f.utilisateur_id = ? ORDER BY f.cree_le DESC');
        $stmt->execute([$utilisateurId]);
        return $stmt->fetchAll();
    }


    /** Toutes les competences du dernier REAC importe, avec leurs items. */
    public function reacComplet(string $numero): array
    {
        $doc = $this->pdo->prepare('SELECT id, source_kind, fichier, created_at FROM reac_document '
            . 'WHERE numero_fiche = ? OR code_titre = ? ORDER BY id DESC LIMIT 1');
        $doc->execute([$numero, $numero]);
        $document = $doc->fetch();
        if ($document === false) {
            return ['document' => null, 'competences' => []];
        }
        $comp = $this->pdo->prepare('SELECT id, numero, libelle, description, contexte FROM reac_competence WHERE reac_document_id = ? ORDER BY numero');
        $comp->execute([(int) $document['id']]);
        $competences = $comp->fetchAll();
        $crit = $this->pdo->prepare('SELECT libelle FROM reac_critere WHERE reac_competence_id = ? ORDER BY ordre');
        $sf = $this->pdo->prepare('SELECT libelle FROM reac_savoir_faire WHERE reac_competence_id = ? ORDER BY ordre');
        $sav = $this->pdo->prepare('SELECT libelle FROM reac_savoir WHERE reac_competence_id = ? ORDER BY ordre');
        foreach ($competences as $i => $competence) {
            $crit->execute([(int) $competence['id']]);
            $sf->execute([(int) $competence['id']]);
            $sav->execute([(int) $competence['id']]);
            $competences[$i]['criteres'] = $crit->fetchAll(PDO::FETCH_COLUMN);
            $competences[$i]['savoir_faire'] = $sf->fetchAll(PDO::FETCH_COLUMN);
            $competences[$i]['savoirs'] = $sav->fetchAll(PDO::FETCH_COLUMN);
        }
        return ['document' => $document, 'competences' => $competences];
    }

    public function imports(int $limit = 20): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM audit_import ORDER BY started_at DESC LIMIT ' . (int) $limit);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function anomalies(int $limit = 50): array
    {
        $stmt = $this->pdo->prepare('SELECT a.*, c.intitule FROM audit_anomalie a '
            . 'LEFT JOIN rncp_certification c ON c.numero_fiche = a.numero_fiche '
            . 'WHERE a.resolue_le IS NULL ORDER BY FIELD(a.gravite, "bloquante", "majeure", "mineure", "info"), a.detectee_le DESC LIMIT ' . (int) $limit);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /** @param string $statut attente|valide|refuse|tous */
    public function liensParStatut(?string $numero = null, string $statut = 'attente', int $limit = 300): array
    {
        $sql = 'SELECT l.id, l.methode, l.score, l.statut, l.commentaire, l.cree_le, c.numero_fiche, c.libelle AS competence_rncp, '
            . 'b.code AS bloc_code, rc.numero AS numero_reac, rc.libelle AS competence_reac '
            . 'FROM reac_lien l JOIN rncp_competence c ON c.id = l.competence_id '
            . 'JOIN rncp_bloc b ON b.id = c.bloc_id JOIN reac_competence rc ON rc.id = l.reac_competence_id '
            . 'WHERE 1=1';
        $params = [];
        if (in_array($statut, ['attente', 'valide', 'refuse'], true)) {
            $sql .= ' AND l.statut = ?';
            $params[] = $statut;
        }
        if ($numero !== null && $numero !== '') {
            $sql .= ' AND c.numero_fiche = ?';
            $params[] = $numero;
        }
        $sql .= ' ORDER BY c.numero_fiche, b.ordre, c.ordre LIMIT ' . (int) $limit;
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /** @return array{attente:int, valide:int, refuse:int} */
    public function compteLiens(): array
    {
        $compteurs = ['attente' => 0, 'valide' => 0, 'refuse' => 0];
        $rows = $this->pdo->query('SELECT statut, COUNT(*) AS nb FROM reac_lien GROUP BY statut')->fetchAll();
        foreach ($rows as $row) {
            $compteurs[(string) $row['statut']] = (int) $row['nb'];
        }
        return $compteurs;
    }

    public function validerLien(int $lienId): void
    {
        $stmt = $this->pdo->prepare("UPDATE reac_lien SET valide = 1, statut = 'valide', commentaire = ? WHERE id = ?");
        $stmt->execute(['validé depuis le backoffice', $lienId]);
    }

    public function refuserLien(int $lienId): void
    {
        $stmt = $this->pdo->prepare("UPDATE reac_lien SET valide = 0, statut = 'refuse', commentaire = ? WHERE id = ?");
        $stmt->execute(['refusé depuis le backoffice', $lienId]);
    }

    public function retablirLien(int $lienId): void
    {
        $stmt = $this->pdo->prepare("UPDATE reac_lien SET valide = 0, statut = 'attente', commentaire = ? WHERE id = ?");
        $stmt->execute(['remis en attente depuis le backoffice', $lienId]);
    }

    public function propositions(int $limit = 100): array
    {
        $stmt = $this->pdo->prepare('SELECT p.*, c.numero_fiche, c.libelle AS competence, sf.libelle AS savoir_faire '
            . 'FROM ref_proposition p LEFT JOIN rncp_competence c ON c.id = p.competence_id '
            . 'LEFT JOIN reac_savoir_faire sf ON sf.id = p.savoir_faire_id '
            . 'WHERE p.statut = ? ORDER BY p.score DESC, p.proposee_le DESC LIMIT ' . (int) $limit);
        $stmt->execute(['proposee']);
        return $stmt->fetchAll();
    }

    public function traiterProposition(int $propositionId, string $statut, int $utilisateurId): void
    {
        if (!in_array($statut, ['acceptee', 'refusee'], true)) {
            throw new RuntimeException('Statut inattendu.');
        }
        $stmt = $this->pdo->prepare('UPDATE ref_proposition SET statut = ?, traitee_par = ?, traitee_le = NOW() WHERE id = ? AND statut = ?');
        $stmt->execute([$statut, $utilisateurId, $propositionId, 'proposee']);
    }

    public function ficheAdmin(string $numero): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM rncp_certification WHERE numero_fiche = ?');
        $stmt->execute([$numero]);
        $fiche = $stmt->fetch();
        if ($fiche === false) {
            return null;
        }
        $blocs = $this->pdo->prepare('SELECT * FROM rncp_bloc WHERE numero_fiche = ? ORDER BY code');
        $blocs->execute([$numero]);
        $fiche['blocs'] = $blocs->fetchAll();

        $comp = $this->pdo->prepare('SELECT c.id, c.ordre, c.libelle, b.id AS bloc_id, b.code AS bloc_code, b.ordre AS bloc_ordre '
            . 'FROM rncp_competence c JOIN rncp_bloc b ON b.id = c.bloc_id '
            . 'WHERE c.numero_fiche = ? ORDER BY b.code, c.ordre');
        $comp->execute([$numero]);
        $competences = $comp->fetchAll();

        $lienParCompetence = [];
        $stmtLien = $this->pdo->prepare('SELECT l.id, l.valide, l.methode, l.score, rc.id AS reac_id, rc.numero AS reac_numero, rc.description, rc.contexte '
            . 'FROM reac_lien l JOIN reac_competence rc ON rc.id = l.reac_competence_id '
            . 'WHERE l.competence_id = ? ORDER BY l.valide DESC, l.score DESC LIMIT 1');

        $crit = $this->pdo->prepare('SELECT libelle FROM reac_critere WHERE reac_competence_id = ? ORDER BY ordre');
        $sf = $this->pdo->prepare('SELECT libelle FROM reac_savoir_faire WHERE reac_competence_id = ? ORDER BY ordre');
        $sav = $this->pdo->prepare('SELECT libelle FROM reac_savoir WHERE reac_competence_id = ? ORDER BY ordre');
        foreach ($competences as $i => $competence) {
            $stmtLien->execute([$competence['id']]);
            $row = $stmtLien->fetch();
            $competences[$i]['lien'] = $row === false ? null : $row;
            $competences[$i]['criteres'] = [];
            $competences[$i]['savoir_faire'] = [];
            $competences[$i]['savoirs'] = [];
            if ($row !== false) {
                $crit->execute([$row['reac_id']]);
                $competences[$i]['criteres'] = $crit->fetchAll(PDO::FETCH_COLUMN);
                $sf->execute([$row['reac_id']]);
                $competences[$i]['savoir_faire'] = $sf->fetchAll(PDO::FETCH_COLUMN);
                $sav->execute([$row['reac_id']]);
                $competences[$i]['savoirs'] = $sav->fetchAll(PDO::FETCH_COLUMN);
            }
        }
        $fiche['competences'] = $competences;
        $complet = null;
        try {
            $complet = $this->fiche($numero);
        } catch (Throwable $erreurIdentite) {
            $fiche['erreur_identite'] = $erreurIdentite->getMessage();
        }
        if ($complet !== null) {
            foreach (['certificateurs', 'rome', 'nsf', 'formacode', 'voies', 'correspondances', 'reac_documents', 'idcc', 'partenaires'] as $cleIdentite) {
                $fiche[$cleIdentite] = $complet[$cleIdentite] ?? [];
            }
        }
        return $fiche;
    }

    public function certificateurs(int $limit = 400): array
    {
        $sql = 'SELECT ct.siret, ct.nom, COUNT(DISTINCT cc.numero_fiche) AS nb '
            . 'FROM rncp_certificateur ct JOIN rncp_certification_certificateur cc ON cc.siret = ct.siret '
            . 'WHERE ct.nom IS NOT NULL AND ct.nom <> "" '
            . 'GROUP BY ct.siret, ct.nom ORDER BY nb DESC, ct.nom LIMIT ' . (int) $limit;
        return $this->pdo->query($sql)->fetchAll();
    }

    /** @return string[] niveaux proposes, restreints a la source demandee */
    public function niveaux(string $source = ''): array
    {
        $where = '1=1';
        $params = [];
        if ($source === 'rncp' || $source === 'education_nationale') {
            if ($this->aColonneSource()) {
                $where = 'source = ?';
                $params[] = $source;
            } elseif ($source === 'education_nationale') {
                $where = "numero_fiche LIKE 'EN-%'";
            } else {
                $where = "numero_fiche NOT LIKE 'EN-%'";
            }
        }
        $stmt = $this->pdo->prepare('SELECT DISTINCT niveau_code FROM rncp_certification '
            . 'WHERE niveau_code IS NOT NULL AND niveau_code <> "" AND ' . $where . ' ORDER BY niveau_code');
        $stmt->execute($params);
        $niveaux = $stmt->fetchAll(PDO::FETCH_COLUMN);
        $stmt->closeCursor();
        return $niveaux;
    }

    /** Les tables doc_ arrivent avec les scripts 011 et 012. */
    private ?bool $tablesDoc = null;

    private function aTablesDoc(): bool
    {
        if ($this->tablesDoc === null) {
            try {
                $stmt = $this->pdo->query("SHOW TABLES LIKE 'doc_matiere'");
                $this->tablesDoc = $stmt->fetch() !== false;
                $stmt->closeCursor();
            } catch (Throwable $e) {
                $this->tablesDoc = false;
            }
        }
        return $this->tablesDoc;
    }

    /** @return string[] matieres du programme scolaire, pour le filtre de liste */
    public function matieres(): array
    {
        if (!$this->aTablesDoc()) {
            return [];
        }
        try {
            $stmt = $this->pdo->query("SELECT DISTINCT dm.matiere FROM doc_matiere dm "
                . "JOIN doc_document d ON d.id = dm.document_id "
                . "WHERE d.source = 'education_nationale' ORDER BY dm.matiere");
            $liste = $stmt->fetchAll(PDO::FETCH_COLUMN);
            $stmt->closeCursor();
            return $liste;
        } catch (Throwable $e) {
            return [];
        }
    }

    /** La colonne source arrive avec le script 010 : on la detecte une fois par requete. */
    private ?bool $colonneSource = null;

    private function aColonneSource(): bool
    {
        if ($this->colonneSource === null) {
            try {
                $stmt = $this->pdo->query("SHOW COLUMNS FROM rncp_certification LIKE 'source'");
                $this->colonneSource = $stmt->fetch() !== false;
                $stmt->closeCursor();
            } catch (Throwable $e) {
                $this->colonneSource = false;
            }
        }
        return $this->colonneSource;
    }

    private function normalize(string $value): string
    {
        $value = iconv('UTF-8', 'ASCII//TRANSLIT', $value) ?: $value;
        return mb_strtolower($value, 'UTF-8');
    }
}
