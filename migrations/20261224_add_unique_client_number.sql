-- The number of a babysitter and of a family is unique, so two records created at the same moment cannot share one.
-- Back up the database before running this migration.
-- It stops with "Duplicate entry" when a number is there twice, find such records first:
--   SELECT client_number, GROUP_CONCAT(id) FROM sn_opatrovatelky GROUP BY client_number HAVING COUNT(client_number) > 1
--   SELECT client_number, GROUP_CONCAT(id) FROM sn_families GROUP BY client_number HAVING COUNT(client_number) > 1

-- NULL may repeat, an empty text may not. The application treats both as a missing number.
UPDATE sn_opatrovatelky SET client_number = NULL WHERE client_number = '';
UPDATE sn_families SET client_number = NULL WHERE client_number = '';

ALTER TABLE sn_opatrovatelky ADD UNIQUE INDEX uq_opatrovatelky_client_number (client_number);
ALTER TABLE sn_families ADD UNIQUE INDEX uq_families_client_number (client_number);
