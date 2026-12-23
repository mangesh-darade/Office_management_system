-- Lets statuses added in Settings > Statuses be saved (columns were fixed ENUM lists).
ALTER TABLE `tasks` MODIFY `status` VARCHAR(50) NOT NULL DEFAULT 'pending';
ALTER TABLE `project_defects` MODIFY `status` VARCHAR(50) NOT NULL DEFAULT 'open';
ALTER TABLE `project_releases` MODIFY `status` VARCHAR(50) NOT NULL DEFAULT 'planned';
ALTER TABLE `projects` MODIFY `status` VARCHAR(50) NOT NULL DEFAULT 'planned';

-- Undo (run only if no row uses a status added from Settings, else that value is lost):
-- ALTER TABLE `tasks` MODIFY `status` ENUM('pending','in_progress','completed','blocked') NOT NULL DEFAULT 'pending';
-- ALTER TABLE `project_defects` MODIFY `status` ENUM('open','in_progress','fixed','verified','closed','rejected') NOT NULL DEFAULT 'open';
-- ALTER TABLE `project_releases` MODIFY `status` ENUM('planned','in_progress','released','cancelled') NOT NULL DEFAULT 'planned';
-- ALTER TABLE `projects` MODIFY `status` ENUM('planned','active','on_hold','completed','cancelled') NOT NULL DEFAULT 'planned';
