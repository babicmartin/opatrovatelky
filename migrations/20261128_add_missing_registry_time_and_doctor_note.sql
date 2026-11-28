ALTER TABLE sn_missing_registry
	ADD COLUMN time_from TIME NULL DEFAULT NULL AFTER date_to,
	ADD COLUMN time_to TIME NULL DEFAULT NULL AFTER time_from,
	ADD COLUMN doctor_note_delivered TINYINT(1) NOT NULL DEFAULT 0 AFTER type_dovolenka;
