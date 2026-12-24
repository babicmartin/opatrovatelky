-- Dates with the month or the day 00 (2025-00-20) come from the old CRM. Reading one ends with an error,
-- so the documents of the whole family cannot be opened. The correct date is not known, the field stays empty.
-- Zero dates 0000-00-00 are read as an empty field and stay as they are.
-- Back up the database before running this migration.

UPDATE sn_files SET valid_from = NULL WHERE (MONTH(valid_from) = 0 OR DAY(valid_from) = 0) AND YEAR(valid_from) > 0;
UPDATE sn_files SET valid_to = NULL WHERE (MONTH(valid_to) = 0 OR DAY(valid_to) = 0) AND YEAR(valid_to) > 0;
