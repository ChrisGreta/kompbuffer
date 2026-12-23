<?php
declare(strict_types=1);

/**
 * Etiquettes : CRUD, rattachement a plusieurs secteurs, propositions par lexique
 * limitees aux favoris, et part de volume de chaque competence.
 */
final class Etiquettes
{
    public function __construct(private PDO $pdo) {}

    /* ---------------- lecture ---------------- */

    public function secteurs(bool $actifsSeulement = false): array
    {
        $sql = 'SELECT s.id, s.code, s.libelle, s.ordre, s.actif, '
            . '(SELECT COUNT(*) FROM ref_etiquette_secteur es WHERE es.secteur_id = s.id) AS nb_etiquettes '
            . 'FROM ref_secteur s';
        if ($actifsSeulement) {
            $sql .= ' WHERE s.actif = 1';
        }
        $sql .= ' ORDER BY s.ordre, s.libelle';
        return $this->pdo->query($sql)->fetchAll();
    }

    public function etiquettes(int $secteurId = 0): array
    {
        $sql = 'SELECT e.id, e.code, e.libelle, e.famille, e.couleur, e.actif, '
            . '(SELECT COUNT(DISTINCT ce.competence_id) FROM ref_competence_etiquette ce WHERE ce.etiquette_id = e.id) AS nb_comp, '
            . '(SELECT COUNT(DISTINCT se.savoir_faire_id) FROM ref_savoir_faire_etiquette se WHERE se.etiquette_id = e.id) AS nb_sf, '
            . '(SELECT GROUP_CONCAT(s.libelle ORDER BY s.ordre SEPARATOR \' · \') FROM ref_etiquette_secteur es '
            . ' JOIN ref_secteur s ON s.id = es.secteur_id WHERE es.etiquette_id = e.id) AS secteurs '
            . 'FROM ref_etiquette e WHERE 1=1';
        $params = [];
        if ($secteurId > 0) {
            $sql .= ' AND EXISTS (SELECT 1 FROM ref_etiquette_secteur es WHERE es.etiquette_id = e.id AND es.secteur_id = ?)';
            $params[] = $secteurId;
        }
        $sql .= ' ORDER BY e.famille, e.libelle';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function etiquette(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM ref_etiquette WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    public function secteursDe(int $id): array
    {
        $stmt = $this->pdo->prepare('SELECT secteur_id FROM ref_etiquette_secteur WHERE etiquette_id = ?');
        $stmt->execute([$id]);
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    public function propositions(int $limite = 200): array
    {
        $sql = 'SELECT p.id, p.etiquette_code, p.methode, p.score, p.proposee_le, c.numero_fiche, '
            . 'c.libelle AS competence, sf.libelle AS savoir_faire '
            . 'FROM ref_proposition p LEFT JOIN rncp_competence c ON c.id = p.competence_id '
            . 'LEFT JOIN reac_savoir_faire sf ON sf.id = p.savoir_faire_id '
            . 'WHERE p.statut = \'proposee\' ORDER BY p.score DESC, p.proposee_le DESC LIMIT ' . (int) $limite;
        return $this->pdo->query($sql)->fetchAll();
    }

    /* ---------------- ecriture ---------------- */

    /**
     * @param array<int,int>|null $secteurs null = ne pas toucher aux secteurs existants
     */
    public function enregistrerEtiquette(array $d, ?array $secteurs = null): string
    {
        $id = (int) ($d['id'] ?? 0);
        $code = strtoupper(trim((string) ($d['code'] ?? '')));
        $libelle = trim((string) ($d['libelle'] ?? ''));
        $famille = (string) ($d['famille'] ?? 'domaine');
        if ($code === '' || $libelle === '') {
            return 'code et libelle obligatoires';
        }
        if (!in_array($famille, ['domaine', 'transverse', 'vigilance'], true)) {
            $famille = 'domaine';
        }
        $couleur = preg_match('/^#[0-9a-fA-F]{6}$/', (string) ($d['couleur'] ?? '')) ? (string) $d['couleur'] : null;
        $actif = isset($d['actif']) ? 1 : 0;

        $this->pdo->beginTransaction();
        try {
            if ($id > 0) {
                $stmt = $this->pdo->prepare('UPDATE ref_etiquette SET code = ?, libelle = ?, famille = ?, couleur = ?, actif = ? WHERE id = ?');
                $stmt->execute([$code, $libelle, $famille, $couleur, $actif, $id]);
            } else {
                $stmt = $this->pdo->prepare('INSERT INTO ref_etiquette (code, libelle, famille, couleur, actif, cree_le) VALUES (?,?,?,?,?,NOW())');
                $stmt->execute([$code, $libelle, $famille, $couleur, $actif]);
                $id = (int) $this->pdo->lastInsertId();
            }
            if ($secteurs !== null) {
                $this->pdo->prepare('DELETE FROM ref_etiquette_secteur WHERE etiquette_id = ?')->execute([$id]);
                $ins = $this->pdo->prepare('INSERT IGNORE INTO ref_etiquette_secteur (etiquette_id, secteur_id) VALUES (?,?)');
                foreach ($secteurs as $secteurId) {
                    $ins->execute([$id, (int) $secteurId]);
                }
            }
            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            return 'enregistrement refuse : ' . $e->getMessage();
        }
        return 'etiquette enregistree';
    }

    public function supprimerEtiquette(int $id): string
    {
        $stmt = $this->pdo->prepare('SELECT (SELECT COUNT(*) FROM ref_competence_etiquette WHERE etiquette_id = ?) '
            . '+ (SELECT COUNT(*) FROM ref_savoir_faire_etiquette WHERE etiquette_id = ?)');
        $stmt->execute([$id, $id]);
        if ((int) $stmt->fetchColumn() > 0) {
            return 'etiquette utilisee : desactivez-la plutot que de la supprimer';
        }
        $this->pdo->prepare('DELETE FROM ref_etiquette WHERE id = ?')->execute([$id]);
        return 'etiquette supprimee';
    }

    public function enregistrerSecteur(array $d): string
    {
        $id = (int) ($d['id'] ?? 0);
        $code = strtolower(trim((string) ($d['code'] ?? '')));
        $libelle = trim((string) ($d['libelle'] ?? ''));
        if ($code === '' || $libelle === '') {
            return 'code et libelle obligatoires';
        }
        $ordre = (int) ($d['ordre'] ?? 0);
        if ($id > 0) {
            $this->pdo->prepare('UPDATE ref_secteur SET code = ?, libelle = ?, ordre = ? WHERE id = ?')
                ->execute([$code, $libelle, $ordre, $id]);
            return 'secteur modifie';
        }
        try {
            $this->pdo->prepare('INSERT INTO ref_secteur (code, libelle, ordre, actif, cree_le) VALUES (?,?,?,1,NOW())')
                ->execute([$code, $libelle, $ordre]);
        } catch (Throwable $e) {
            return 'secteur refuse : code deja pris';
        }
        return 'secteur ajoute';
    }

    public function supprimerSecteur(int $id): string
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM ref_etiquette_secteur WHERE secteur_id = ?');
        $stmt->execute([$id]);
        if ((int) $stmt->fetchColumn() > 0) {
            return 'secteur encore utilise : retirez-le des etiquettes d abord';
        }
        $this->pdo->prepare('DELETE FROM ref_secteur WHERE id = ?')->execute([$id]);
        return 'secteur supprime';
    }

    public function traiter(int $id, string $statut, int $utilisateurId): string
    {
        if (!in_array($statut, ['acceptee', 'refusee'], true)) {
            return 'statut inattendu';
        }
        $stmt = $this->pdo->prepare('SELECT * FROM ref_proposition WHERE id = ? AND statut = \'proposee\'');
        $stmt->execute([$id]);
        $prop = $stmt->fetch();
        if ($prop === false) {
            return 'proposition deja traitee';
        }
        if ($statut === 'acceptee' && $prop['competence_id'] !== null) {
            $lien = $this->pdo->prepare('INSERT IGNORE INTO ref_competence_etiquette (competence_id, etiquette_id, role) '
                . 'SELECT ?, id, \'principal\' FROM ref_etiquette WHERE code = ?');
            $lien->execute([(int) $prop['competence_id'], (string) $prop['etiquette_code']]);
        }
        if ($statut === 'acceptee' && $prop['savoir_faire_id'] !== null) {
            $lien = $this->pdo->prepare('INSERT IGNORE INTO ref_savoir_faire_etiquette (savoir_faire_id, etiquette_id) '
                . 'SELECT ?, id FROM ref_etiquette WHERE code = ?');
            $lien->execute([(int) $prop['savoir_faire_id'], (string) $prop['etiquette_code']]);
        }
        $this->pdo->prepare('UPDATE ref_proposition SET statut = ?, traitee_par = ?, traitee_le = NOW() WHERE id = ?')
            ->execute([$statut, $utilisateurId, $id]);
        return $statut === 'acceptee' ? 'proposition acceptee' : 'proposition refusee';
    }

    /* ---------------- propositions par lexique ---------------- */

    /** @return array{fiches:int, propositions:int} */
    public function proposerFavoris(): array
    {
        $fiches = $this->pdo->query('SELECT DISTINCT numero_fiche FROM bo_favori')->fetchAll(PDO::FETCH_COLUMN);
        if ($fiches === []) {
            return ['fiches' => 0, 'propositions' => 0];
        }
        $in = implode(',', array_fill(0, count($fiches), '?'));
        $sql = 'SELECT c.id, c.libelle, e.code AS etiquette_code, l.motif
                FROM rncp_competence c
                JOIN ref_lexique l ON LOWER(c.libelle) LIKE CONCAT(\'%\', LOWER(l.motif), \'%\')
                JOIN ref_etiquette e ON e.id = l.etiquette_id AND e.actif = 1
                WHERE c.numero_fiche IN (' . $in . ')
                  AND NOT EXISTS (SELECT 1 FROM ref_competence_etiquette ce WHERE ce.competence_id = c.id AND ce.etiquette_id = e.id)
                  AND NOT EXISTS (SELECT 1 FROM ref_proposition p WHERE p.competence_id = c.id AND p.etiquette_code = e.code AND p.statut = \'proposee\')
                  AND NOT EXISTS (SELECT 1 FROM ref_proposition p2 WHERE p2.competence_id = c.id AND p2.etiquette_code = e.code AND p2.statut = \'refusee\')';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($fiches);
        $lignes = $stmt->fetchAll();
        $ins = $this->pdo->prepare('INSERT INTO ref_proposition (competence_id, etiquette_code, methode, score, extrait, statut, proposee_le) '
            . 'VALUES (?,?,?,?,?,\'proposee\',NOW())');
        $count = 0;
        foreach ($lignes as $ligne) {
            $ins->execute([
                (int) $ligne['id'],
                (string) $ligne['etiquette_code'],
                'mot_cle',
                0.600,
                mb_substr('motif « ' . $ligne['motif'] . ' » : ' . (string) $ligne['libelle'], 0, 240),
            ]);
            $count++;
        }
        return ['fiches' => count($fiches), 'propositions' => $count];
    }

    /* ---------------- volumes ---------------- */

    /** @return array{mode:string, heures:float, total:float, lignes:array, etiquettes:array} */
    public function volume(string $numero): array
    {
        $stmt = $this->pdo->prepare('SELECT volume_heures, volume_mode, volume_valide, volume_valide_le, source FROM rncp_certification WHERE numero_fiche = ?');
        $stmt->execute([$numero]);
        $cert = $stmt->fetch() ?: ['volume_heures' => null, 'volume_mode' => 'heures', 'volume_valide' => 0, 'volume_valide_le' => null];
        $estProgramme = (string) ($cert['source'] ?? 'rncp') === 'education_nationale';
        // Un programme d education nationale n a ni REAC ni savoir-faire chiffres : parts egales.
        $mode = $estProgramme ? 'heures' : (string) ($cert['volume_mode'] ?? 'heures');
        $simule = $cert['volume_heures'] !== null;
        $valide = $simule && !empty($cert['volume_valide']);
        $heures = $simule ? (float) $cert['volume_heures'] : 0.0;

        $sql = 'SELECT c.id, c.ordre, c.libelle, b.code AS bloc, b.ordre AS bloc_ordre,
                (SELECT COUNT(*) FROM reac_lien l JOIN reac_savoir_faire sf ON sf.reac_competence_id = l.reac_competence_id '
            . ' WHERE l.competence_id = c.id AND l.statut = \'valide\') AS nb_sf,
                (SELECT COUNT(*) FROM reac_lien l JOIN reac_savoir s ON s.reac_competence_id = l.reac_competence_id '
            . ' WHERE l.competence_id = c.id AND l.statut = \'valide\') AS nb_savoirs, b.duree_epreuve_min
                FROM rncp_competence c JOIN rncp_bloc b ON b.id = c.bloc_id
                WHERE c.numero_fiche = ? ORDER BY b.ordre, b.code, c.ordre';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$numero]);
        $competences = $stmt->fetchAll();

        $unites = [];
        $blocDe = [];
        $dureeBloc = [];
        foreach ($competences as $competence) {
            $id = (int) $competence['id'];
            $unites[$id] = max(1.0, (float) $competence['nb_sf'] + (float) $competence['nb_savoirs']);
            $blocDe[$id] = (string) $competence['bloc'];
            $dureeBloc[(string) $competence['bloc']] = (float) ($competence['duree_epreuve_min'] ?? 0);
        }
        $unitesBloc = [];
        foreach ($unites as $id => $u) {
            $unitesBloc[$blocDe[$id]] = ($unitesBloc[$blocDe[$id]] ?? 0) + $u;
        }
        $poids = [];
        foreach ($unites as $id => $u) {
            $duree = $dureeBloc[$blocDe[$id]] ?? 0;
            if ($mode === 'epreuve' && $duree > 0) {
                $poids[$id] = $duree * $u / $unitesBloc[$blocDe[$id]];
            } else {
                $poids[$id] = $u;
            }
        }
        $total = array_sum($poids);

        $etiquettesParCompetence = [];
        if ($competences !== []) {
            $ids = array_keys($poids);
            $in = implode(',', array_fill(0, count($ids), '?'));
            $stmt = $this->pdo->prepare('SELECT ce.competence_id, e.id, e.libelle FROM ref_competence_etiquette ce '
                . 'JOIN ref_etiquette e ON e.id = ce.etiquette_id WHERE ce.competence_id IN (' . $in . ')');
            $stmt->execute($ids);
            foreach ($stmt->fetchAll() as $row) {
                $etiquettesParCompetence[(int) $row['competence_id']][(int) $row['id']] = (string) $row['libelle'];
            }
        }

        $lignes = [];
        $parEtiquette = [];
        foreach ($competences as $competence) {
            $id = (int) $competence['id'];
            $part = $total > 0 ? $poids[$id] / $total * 100 : 0.0;
            $libelles = $etiquettesParCompetence[$id] ?? [];
            $nb = count($libelles);
            foreach ($libelles as $etiquetteId => $libelle) {
                if (!isset($parEtiquette[$etiquetteId])) {
                    $parEtiquette[$etiquetteId] = ['libelle' => $libelle, 'part' => 0.0];
                }
                $parEtiquette[$etiquetteId]['part'] += $nb > 0 ? $part / $nb : 0.0;
            }
            $lignes[] = [
                'bloc' => (string) $competence['bloc'],
                'ordre' => (int) $competence['ordre'],
                'libelle' => (string) $competence['libelle'],
                'unites' => $estProgramme ? 1 : (int) $competence['nb_sf'] + (int) $competence['nb_savoirs'],
                'part' => $part,
                'heures' => $part * $heures / 100,
                'etiquettes' => array_values($libelles),
            ];
        }
        usort($parEtiquette, static fn (array $a, array $b): int => $b['part'] <=> $a['part']);
        foreach ($parEtiquette as $i => $bloc) {
            $parEtiquette[$i]['heures'] = $bloc['part'] * $heures / 100;
        }
        return ['mode' => $mode, 'heures' => $heures, 'simule' => $simule, 'valide' => $valide, 'valide_le' => $cert['volume_valide_le'] ?? null, 'total' => $total, 'lignes' => $lignes, 'etiquettes' => $parEtiquette, 'programme' => $estProgramme];
    }

    public function enregistrerVolume(string $numero, float $heures, string $mode): string
    {
        if (!in_array($mode, ['heures', 'reac', 'epreuve'], true)) {
            $mode = 'heures';
        }
        if ($heures < 1 || $heures > 5000) {
            $heures = 600;
        }
        $ancienStmt = $this->pdo->prepare('SELECT volume_heures, volume_mode FROM rncp_certification WHERE numero_fiche = ?');
        $ancienStmt->execute([$numero]);
        $ancien = $ancienStmt->fetch();
        $inchange = is_array($ancien)
            && $ancien['volume_heures'] !== null
            && abs((float) $ancien['volume_heures'] - $heures) < 0.0001
            && (string) ($ancien['volume_mode'] ?? 'heures') === $mode;
        if ($inchange) {
            return 'volume enregistre';
        }
        $this->pdo->prepare('UPDATE rncp_certification SET volume_heures = ?, volume_mode = ?, volume_valide = 0, volume_valide_le = NULL WHERE numero_fiche = ?')
            ->execute([$heures, $mode, $numero]);
        return 'volume enregistre';
    }

    /** Valide le volume enregistre pour le rendre disponible dans KompBoard. */
    public function validerVolume(string $numero): string
    {
        $stmt = $this->pdo->prepare('SELECT volume_heures, volume_mode FROM rncp_certification WHERE numero_fiche = ?');
        $stmt->execute([$numero]);
        $cert = $stmt->fetch();
        if (!is_array($cert) || $cert['volume_heures'] === null) {
            return 'volume absent';
        }
        $heures = (float) $cert['volume_heures'];
        if ($heures < 1 || $heures > 5000) {
            return 'volume invalide';
        }
        $mode = (string) ($cert['volume_mode'] ?? 'heures');
        if (!in_array($mode, ['heures', 'reac', 'epreuve'], true)) {
            $mode = 'heures';
        }
        $this->pdo->prepare('UPDATE rncp_certification SET volume_mode = ?, volume_valide = 1, volume_valide_le = NOW() WHERE numero_fiche = ?')
            ->execute([$mode, $numero]);
        return 'volume valide';
    }

    /** Fiches proposees dans le selecteur : favoris d abord, sinon les actives. */
    /**
     * Le volume n est modifiable que sur une fiche favorite dont le REAC est charge
     * et dont tous les liens REAC ont ete valides.
     *
     * @return array{favori: bool, reac: int, competences: int, nonvalides: int, pret: bool, motifs: array<int, string>}
     */
    public function preparation(string $numero): array
    {
        $favori = $this->pdo->prepare('SELECT COUNT(*) FROM bo_favori WHERE numero_fiche = ?');
        $favori->execute([$numero]);
        $estFavori = (int) $favori->fetchColumn() > 0;

        $source = 'rncp';
        try {
            $stmtSource = $this->pdo->prepare('SELECT source FROM rncp_certification WHERE numero_fiche = ?');
            $stmtSource->execute([$numero]);
            $source = (string) ($stmtSource->fetchColumn() ?: 'rncp');
        } catch (Throwable $e) {
            $source = 'rncp';
        }
        $estProgramme = $source === 'education_nationale';

        $etatReac = $this->etatReac($numero);

        $competences = $this->pdo->prepare('SELECT COUNT(*) FROM rncp_competence WHERE numero_fiche = ?');
        $competences->execute([$numero]);
        $nbCompetences = (int) $competences->fetchColumn();

        // Programme d education nationale : ni REAC ni liens a valider, seuls les themes
        // et les competences deja decoupes ouvrent la saisie du volume.
        if ($estProgramme) {
            $blocs = $this->pdo->prepare('SELECT COUNT(*) FROM rncp_bloc WHERE numero_fiche = ?');
            $blocs->execute([$numero]);
            $nbBlocs = (int) $blocs->fetchColumn();
            $motifs = [];
            if ($nbBlocs === 0 || $nbCompetences === 0) {
                $motifs[] = 'aucun thème découpé pour ce programme : ouvrez la fiche et utilisez « Générer le programme »';
            }
            return [
                'favori' => $estFavori,
                'programme' => true,
                'reac' => $nbBlocs > 0 && $nbCompetences > 0 ? 1 : 0,
                'reac_fichier' => $etatReac['fichier'],
                'reac_donnees' => $etatReac['donnees'],
                'reac_competences' => $etatReac['competences'],
                'blocs' => $nbBlocs,
                'competences' => $nbCompetences,
                'nonvalides' => 0,
                'pret' => $motifs === [],
                'motifs' => $motifs,
            ];
        }

        $colonneStatut = $this->pdo->query("SHOW COLUMNS FROM reac_lien LIKE 'statut'")->fetchAll();
        $filtre = $colonneStatut === [] ? 'l.valide = 0' : "l.statut <> 'valide'";
        $liens = $this->pdo->prepare('SELECT COUNT(*) FROM reac_lien l JOIN rncp_competence c ON c.id = l.competence_id '
            . 'WHERE c.numero_fiche = ? AND ' . $filtre);
        $liens->execute([$numero]);
        $nbNonValides = (int) $liens->fetchColumn();

        $motifs = [];
        if (!$estFavori) {
            $motifs[] = 'la fiche n est pas dans les favoris';
        }
        if (!$etatReac['fichier']) {
            $motifs[] = 'le fichier REAC est absent de tmp/' . $numero . '/reac.pdf';
        }
        if (!$etatReac['donnees']) {
            $motifs[] = $etatReac['document'] === null
                ? 'aucun document REAC n est charge en base'
                : 'les donnees du REAC sont incompletes en base (competences, criteres, savoir-faire)';
        }
        if ($nbCompetences === 0) {
            $motifs[] = 'aucune competence n est chargee depuis le REAC (commande rncp:competences)';
        }
        if ($nbNonValides > 0) {
            $motifs[] = $nbNonValides . ' lien(s) REAC restent a valider dans l onglet Liens REAC';
        }

        return [
            'favori' => $estFavori,
            'programme' => false,
            'reac' => $etatReac['complet'] ? 1 : 0,
            'reac_fichier' => $etatReac['fichier'],
            'reac_donnees' => $etatReac['donnees'],
            'reac_competences' => $etatReac['competences'],
            'blocs' => 0,
            'competences' => $nbCompetences,
            'nonvalides' => $nbNonValides,
            'pret' => $motifs === [],
            'motifs' => $motifs,
        ];
    }

    /** Double condition de validation de l import REAC : fichier et donnees. */
    private function etatReac(string $numero): array
    {
        $doc = $this->pdo->prepare('SELECT id, fichier FROM reac_document WHERE numero_fiche = ? OR code_titre = ? ORDER BY id DESC LIMIT 1');
        $doc->execute([$numero, $numero]);
        $document = $doc->fetch() ?: null;
        $competences = 0;
        $criteres = 0;
        $savoirFaire = 0;
        if ($document !== null) {
            $cnt = $this->pdo->prepare('SELECT '
                . '(SELECT COUNT(*) FROM reac_competence WHERE reac_document_id = ?) AS competences, '
                . '(SELECT COUNT(*) FROM reac_critere x JOIN reac_competence c ON c.id = x.reac_competence_id WHERE c.reac_document_id = ?) AS criteres, '
                . '(SELECT COUNT(*) FROM reac_savoir_faire x JOIN reac_competence c ON c.id = x.reac_competence_id WHERE c.reac_document_id = ?) AS sf');
            $cnt->execute([(int) $document['id'], (int) $document['id'], (int) $document['id']]);
            $ligne = $cnt->fetch() ?: [];
            $competences = (int) ($ligne['competences'] ?? 0);
            $criteres = (int) ($ligne['criteres'] ?? 0);
            $savoirFaire = (int) ($ligne['sf'] ?? 0);
        }
        $baseTmp = dirname(__DIR__) . '/tmp';
        $candidats = [];
        if ($document !== null && (string) $document['fichier'] !== '') {
            $candidats[] = $baseTmp . '/' . ltrim((string) $document['fichier'], '/');
        }
        foreach (['pdf', 'txt'] as $extension) {
            $candidats[] = $baseTmp . '/' . $numero . '/reac.' . $extension;
        }
        $present = false;
        foreach ($candidats as $candidat) {
            if (is_file($candidat) && (int) filesize($candidat) > 0) {
                $present = true;
                break;
            }
        }
        $donnees = $document !== null && $competences > 0 && $criteres > 0 && $savoirFaire > 0;
        return [
            'document' => $document,
            'fichier' => $present,
            'donnees' => $donnees,
            'complet' => $present && $donnees,
            'competences' => $competences,
        ];
    }

    /** Le calcul de volume ne porte que sur les fiches favorites. */
    public function fichesVolume(int $limite = 60): array
    {
        $sql = 'SELECT c.numero_fiche, c.intitule, c.volume_heures, c.volume_mode, c.volume_valide '
            . 'FROM rncp_certification c JOIN bo_favori f ON f.numero_fiche = c.numero_fiche '
            . 'GROUP BY c.numero_fiche, c.intitule, c.volume_heures, c.volume_mode, c.volume_valide '
            . 'ORDER BY c.intitule LIMIT ' . (int) $limite;
        return $this->pdo->query($sql)->fetchAll();
    }

    /** Recalcule et range les parts des fiches favorites, sans jamais ecrire de valeur par defaut. */
    public function recalculerFavoris(): array
    {
        $rapport = [];
        foreach ($this->fichesVolume(500) as $fiche) {
            $volume = $this->volume((string) $fiche['numero_fiche']);
            if (!$volume['simule']) {
                continue;
            }
            $rapport[] = [
                'numero' => (string) $fiche['numero_fiche'],
                'mode' => $volume['mode'],
                'heures' => $volume['heures'],
                'competences' => count($volume['lignes']),
            ];
        }
        return $rapport;
    }
}
