-- ---------------------------------------------------------------------------
-- 025 : validation explicite du volume de formation
-- Le volume enregistre dans la fiche reste modifiable. La validation le fige
-- comme volume de reference et le rend disponible dans KompBoard.
-- Rejouable.
-- ---------------------------------------------------------------------------

SET NAMES utf8mb4;

SET @col := (SELECT COUNT(*) FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'rncp_certification' AND COLUMN_NAME = 'volume_valide');
SET @q := IF(@col = 0,
  "ALTER TABLE rncp_certification ADD COLUMN volume_valide TINYINT(1) NOT NULL DEFAULT 0 AFTER volume_mode",
  'DO 0');
PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;

SET @col2 := (SELECT COUNT(*) FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'rncp_certification' AND COLUMN_NAME = 'volume_valide_le');
SET @q2 := IF(@col2 = 0,
  'ALTER TABLE rncp_certification ADD COLUMN volume_valide_le DATETIME NULL AFTER volume_valide',
  'DO 0');
PREPARE s2 FROM @q2; EXECUTE s2; DEALLOCATE PREPARE s2;
