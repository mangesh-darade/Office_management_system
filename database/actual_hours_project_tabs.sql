-- Spent hours column for the Requirements, Defects and Releases tabs.
ALTER TABLE `requirements` ADD COLUMN `actual_hours` DECIMAL(6,2) NULL DEFAULT NULL;
ALTER TABLE `project_defects` ADD COLUMN `actual_hours` DECIMAL(6,2) NULL DEFAULT NULL;
ALTER TABLE `project_releases` ADD COLUMN `actual_hours` DECIMAL(6,2) NULL DEFAULT NULL;

-- Undo:
-- ALTER TABLE `requirements` DROP COLUMN `actual_hours`;
-- ALTER TABLE `project_defects` DROP COLUMN `actual_hours`;
-- ALTER TABLE `project_releases` DROP COLUMN `actual_hours`;
