-- NHRTI Imprest: migration 002 (reference rates are DAILY rates)
-- SAFE: adds one nullable column and updates labels only. Nothing is deleted. Can be run more than once.
USE nhrti_imprest;

-- Number of eligible travel days claimed on each application
ALTER TABLE imprests ADD COLUMN IF NOT EXISTS eligible_days INT NULL;

-- Mark the three confirmed position rates as daily (only where still "unconfirmed"; amounts are not touched)
UPDATE reference_rates
SET basis = 'per_day',
    notes = CASE WHEN notes LIKE 'Initial NHRTI reference%' THEN 'Daily rate (confirmed by NHRTI)' ELSE notes END
WHERE basis = 'unconfirmed' AND name IN ('Lab Technologist','Staff Development Fellow','Scientific Officer');

-- Applications still in progress carry a copy of the basis taken at submission. Update that label only.
-- Closed, disbursed and rejected applications are left exactly as recorded.
UPDATE imprests SET ref_basis = 'per_day'
WHERE ref_basis = 'unconfirmed' AND ref_name IN ('Lab Technologist','Staff Development Fellow','Scientific Officer')
  AND status IN ('accounts','supervisor','hod','approver','finance','returned');
