ALTER TABLE sn_opatrovatelky
	ADD COLUMN hhs_start_date DATE,
	ADD COLUMN hhs_night_work TINYINT,
	ADD COLUMN hhs_additional_notes TEXT,
	ADD COLUMN hhs_monthly_costs DECIMAL(10,2) DEFAULT 3500,
	ADD COLUMN hhs_travel_costs DECIMAL(10,2) DEFAULT 340,
	ADD COLUMN hhs_holiday_supplement VARCHAR(255) DEFAULT '100%/Tag',
	ADD COLUMN hhs_created_by_name VARCHAR(255) DEFAULT 'Andrea Seyr',
	ADD COLUMN hhs_contact_phone VARCHAR(64) DEFAULT '07134- 139 3 131';
