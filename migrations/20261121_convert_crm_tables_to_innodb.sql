-- Apply after 20261121_add_user_session_version.sql in the selected CRM database.
-- Back up the database before running this migration.

ALTER TABLE `sany_pages` ENGINE = InnoDB;
ALTER TABLE `sn_active` ENGINE = InnoDB;
ALTER TABLE `sn_agencies` ENGINE = InnoDB;
ALTER TABLE `sn_babysitter_disease` ENGINE = InnoDB;
ALTER TABLE `sn_babysitter_position_preference` ENGINE = InnoDB;
ALTER TABLE `sn_babysitter_qualification` ENGINE = InnoDB;
ALTER TABLE `sn_country` ENGINE = InnoDB;
ALTER TABLE `sn_families` ENGINE = InnoDB;
ALTER TABLE `sn_family_proposal` ENGINE = InnoDB;
ALTER TABLE `sn_files` ENGINE = InnoDB;
ALTER TABLE `sn_missing_registry` ENGINE = InnoDB;
ALTER TABLE `sn_opatrovatelky` ENGINE = InnoDB;
ALTER TABLE `sn_partners` ENGINE = InnoDB;
ALTER TABLE `sn_permission` ENGINE = InnoDB;
ALTER TABLE `sn_pohlavie` ENGINE = InnoDB;
ALTER TABLE `sn_select_accommodation_type` ENGINE = InnoDB;
ALTER TABLE `sn_select_diseases` ENGINE = InnoDB;
ALTER TABLE `sn_select_driving_licence` ENGINE = InnoDB;
ALTER TABLE `sn_select_education` ENGINE = InnoDB;
ALTER TABLE `sn_select_family_project` ENGINE = InnoDB;
ALTER TABLE `sn_select_language` ENGINE = InnoDB;
ALTER TABLE `sn_select_missing_type` ENGINE = InnoDB;
ALTER TABLE `sn_select_payment_period` ENGINE = InnoDB;
ALTER TABLE `sn_select_smoker` ENGINE = InnoDB;
ALTER TABLE `sn_select_working_area` ENGINE = InnoDB;
ALTER TABLE `sn_select_working_status` ENGINE = InnoDB;
ALTER TABLE `sn_select_work_position` ENGINE = InnoDB;
ALTER TABLE `sn_select_work_role` ENGINE = InnoDB;
ALTER TABLE `sn_select_work_status_staff` ENGINE = InnoDB;
ALTER TABLE `sn_select_yes_no` ENGINE = InnoDB;
ALTER TABLE `sn_status_babysitters` ENGINE = InnoDB;
ALTER TABLE `sn_status_complaint` ENGINE = InnoDB;
ALTER TABLE `sn_status_documents` ENGINE = InnoDB;
ALTER TABLE `sn_status_documents_a1` ENGINE = InnoDB;
ALTER TABLE `sn_status_fa` ENGINE = InnoDB;
ALTER TABLE `sn_status_families` ENGINE = InnoDB;
ALTER TABLE `sn_status_partners` ENGINE = InnoDB;
ALTER TABLE `sn_status_proposal` ENGINE = InnoDB;
ALTER TABLE `sn_status_todo` ENGINE = InnoDB;
ALTER TABLE `sn_status_turnus` ENGINE = InnoDB;
ALTER TABLE `sn_todo_client` ENGINE = InnoDB;
ALTER TABLE `sn_translate` ENGINE = InnoDB;
ALTER TABLE `sn_turnus` ENGINE = InnoDB;

