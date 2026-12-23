-- Estimate hours column for the Requirements, Defects and Releases tabs.
ALTER TABLE `requirements` ADD COLUMN `estimate_hours` DECIMAL(6,2) NULL DEFAULT NULL;
ALTER TABLE `project_defects` ADD COLUMN `estimate_hours` DECIMAL(6,2) NULL DEFAULT NULL;
ALTER TABLE `project_releases` ADD COLUMN `estimate_hours` DECIMAL(6,2) NULL DEFAULT NULL;

-- Undo:
-- ALTER TABLE `requirements` DROP COLUMN `estimate_hours`;
-- ALTER TABLE `project_defects` DROP COLUMN `estimate_hours`;
-- ALTER TABLE `project_releases` DROP COLUMN `estimate_hours`;
