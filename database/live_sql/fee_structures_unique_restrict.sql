-- ============================================================================
-- LIVE (phpMyAdmin / cPanel): fee_structures unique index + student_fees FK RESTRICT
-- Run ONLY by Rao, step by step, on the live DB. Nothing here is run by code, migrate or import.
--
-- Why: the same class + academic year + fee type could be added twice (Reception: Class Fees 300 and 5000),
--      and deleting a fee structure silently deleted every generated fee row (FK ON DELETE CASCADE, paid rows too).
-- Result: one structure per class + year + fee type (unique index), and a structure that still has fee rows
--         cannot be deleted (FK ON DELETE RESTRICT).
--
-- BEFORE STARTING: export (phpMyAdmin > Export) at least the tables fee_structures and student_fees.
-- Run each step on its own and read the result before going to the next one.
-- ============================================================================


-- ---------------------------------------------------------------------------
-- (a) DUPLICATE CHECK: every row returned is a duplicate group (must be 0 rows before step c).
--     rows_per_id = how many student_fees rows belong to each structure id (same order as ids).
-- ---------------------------------------------------------------------------
SELECT fs.school_class_id,
       fs.academic_year_id,
       fs.fee_type_id,
       COUNT(*)                                                                    AS structures,
       GROUP_CONCAT(fs.id ORDER BY fs.id)                                          AS ids,
       GROUP_CONCAT(fs.amount ORDER BY fs.id)                                      AS amounts,
       GROUP_CONCAT((SELECT COUNT(*) FROM student_fees sf WHERE sf.fee_structure_id = fs.id) ORDER BY fs.id) AS rows_per_id
FROM fee_structures fs
GROUP BY fs.school_class_id, fs.academic_year_id, fs.fee_type_id
HAVING COUNT(*) > 1;


-- ---------------------------------------------------------------------------
-- (b) DELETE THE CHOSEN DUPLICATE (only if step a returned rows).
--     1) Put the structure ids to delete (the WRONG ones, decided by Rao) into the two lists below.
--     2) Run the check SELECT first: every id must show rows_left = 0.
--        If a wrong structure still has fee rows: first Ungenerate its unpaid rows in the app
--        (Fee Structure > Ungenerate, or the trash button on Collect Fees). Never delete paid rows here.
--     3) Then run the DELETE.
-- ---------------------------------------------------------------------------
-- Check (fill the ids, e.g. 21,22):
-- SELECT fs.id, fs.amount, (SELECT COUNT(*) FROM student_fees sf WHERE sf.fee_structure_id = fs.id) AS rows_left
-- FROM fee_structures fs WHERE fs.id IN (/* ids to delete, filled by Rao later */);

-- Delete (only when every rows_left above is 0):
-- DELETE FROM fee_structures WHERE id IN (/* ids to delete, filled by Rao later */);

-- Re-run step (a): it must return 0 rows now.


-- ---------------------------------------------------------------------------
-- (c) UNIQUE INDEX (fails with "Duplicate entry" while a duplicate still exists: fix step b first)
-- ---------------------------------------------------------------------------
ALTER TABLE fee_structures
    ADD UNIQUE KEY fee_structures_class_year_type_unique (school_class_id, academic_year_id, fee_type_id);


-- ---------------------------------------------------------------------------
-- (d) student_fees.fee_structure_id FK: CASCADE -> RESTRICT
--     Pre-check first (must be 0): student_fees rows whose fee_structure_id points to a structure that no longer
--     exists (the FK re-add below fails on such rows).
-- ---------------------------------------------------------------------------
SELECT COUNT(*) AS orphan_rows
FROM student_fees sf
LEFT JOIN fee_structures fs ON fs.id = sf.fee_structure_id
WHERE sf.fee_structure_id IS NOT NULL AND fs.id IS NULL;

-- If orphan_rows > 0 STOP and send the list (SELECT sf.* ... same WHERE) before going on.

-- Confirm the live FK name first (expected: student_fees_fee_structure_id_foreign):
SELECT CONSTRAINT_NAME, DELETE_RULE
FROM information_schema.REFERENTIAL_CONSTRAINTS
WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'student_fees' AND REFERENCED_TABLE_NAME = 'fee_structures';

ALTER TABLE student_fees DROP FOREIGN KEY student_fees_fee_structure_id_foreign;

ALTER TABLE student_fees
    ADD CONSTRAINT student_fees_fee_structure_id_foreign
    FOREIGN KEY (fee_structure_id) REFERENCES fee_structures (id) ON DELETE RESTRICT;


-- ---------------------------------------------------------------------------
-- (e) VERIFY (expected: index row present, DELETE_RULE = RESTRICT, 0 duplicates, 0 orphans)
-- ---------------------------------------------------------------------------
SHOW INDEX FROM fee_structures WHERE Key_name = 'fee_structures_class_year_type_unique';

SELECT CONSTRAINT_NAME, DELETE_RULE
FROM information_schema.REFERENTIAL_CONSTRAINTS
WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'student_fees' AND REFERENCED_TABLE_NAME = 'fee_structures';

SELECT COUNT(*) AS duplicate_groups FROM (
    SELECT 1 FROM fee_structures GROUP BY school_class_id, academic_year_id, fee_type_id HAVING COUNT(*) > 1
) d;

SELECT COUNT(*) AS orphan_rows
FROM student_fees sf
LEFT JOIN fee_structures fs ON fs.id = sf.fee_structure_id
WHERE sf.fee_structure_id IS NOT NULL AND fs.id IS NULL;
