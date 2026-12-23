-- Client chosen per row on the Tasks and Defects tabs (requirements already has client_id).
ALTER TABLE `tasks` ADD COLUMN `client_id` INT NULL DEFAULT NULL;
ALTER TABLE `project_defects` ADD COLUMN `client_id` INT NULL DEFAULT NULL;

-- Undo:
-- ALTER TABLE `tasks` DROP COLUMN `client_id`;
-- ALTER TABLE `project_defects` DROP COLUMN `client_id`;
