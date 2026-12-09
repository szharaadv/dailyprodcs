-- "No work that day" exemptions for the Missing-checks banners / missed grid
-- cells. A Super Admin marks one specific missed date of one checksheet (and
-- one condition / oven within it) as "tidak ada pengerjaan", so it is no
-- longer counted as missing. Unlike m_holiday (YADIN Calendar) this does NOT
-- affect any other checksheet or line.
--   scope   : checksheet key — painting | assy | fopump | painting_prod | bakeoven
--   ref_id  : condition_id (painting) / bakeoven_id (bakeoven); 0 = whole checksheet
CREATE TABLE IF NOT EXISTS t_missing_exempt (
    id            INT(11)      NOT NULL AUTO_INCREMENT,
    scope         VARCHAR(30)  NOT NULL,
    department_id INT(11)      NOT NULL,
    ref_id        INT(11)      NOT NULL DEFAULT 0,
    tanggal       DATE         NOT NULL,
    reason        VARCHAR(255) NOT NULL,
    created_by    INT(11)      DEFAULT NULL,
    created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_missing_exempt (scope, department_id, ref_id, tanggal),
    KEY idx_missing_exempt_lookup (scope, department_id, tanggal)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
