-- LIVE: run this ONE file once (phpMyAdmin > Import), after a full database backup, together with the code upload.
-- Do not run it twice. If it stops with "Duplicate column name", that step was already run: stop and check.
-- Before import run checks 2 and 3 written in the My Works part below.


-- ########## status_columns_varchar.sql ##########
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



-- ########## client_id_project_tabs.sql ##########
-- Client chosen per row on the Tasks and Defects tabs (requirements already has client_id).
ALTER TABLE `tasks` ADD COLUMN `client_id` INT NULL DEFAULT NULL;
ALTER TABLE `project_defects` ADD COLUMN `client_id` INT NULL DEFAULT NULL;

-- Undo:
-- ALTER TABLE `tasks` DROP COLUMN `client_id`;
-- ALTER TABLE `project_defects` DROP COLUMN `client_id`;



-- ########## history_spent_hours.sql ##########
-- Spent hours entered with a history note (one row per history entry).
CREATE TABLE IF NOT EXISTS `history_spent_hours` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `module` varchar(30) NOT NULL,
  `activity_id` int(11) unsigned NOT NULL,
  `hours` decimal(6,2) NOT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_module_activity` (`module`, `activity_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

-- Undo:
-- DROP TABLE `history_spent_hours`;



-- ########## actual_hours_project_tabs.sql ##########
-- Spent hours column for the Requirements, Defects and Releases tabs.
ALTER TABLE `requirements` ADD COLUMN `actual_hours` DECIMAL(6,2) NULL DEFAULT NULL;
ALTER TABLE `project_defects` ADD COLUMN `actual_hours` DECIMAL(6,2) NULL DEFAULT NULL;
ALTER TABLE `project_releases` ADD COLUMN `actual_hours` DECIMAL(6,2) NULL DEFAULT NULL;

-- Undo:
-- ALTER TABLE `requirements` DROP COLUMN `actual_hours`;
-- ALTER TABLE `project_defects` DROP COLUMN `actual_hours`;
-- ALTER TABLE `project_releases` DROP COLUMN `actual_hours`;



-- ########## estimate_hours_project_tabs.sql ##########
-- Estimate hours column for the Requirements, Defects and Releases tabs.
ALTER TABLE `requirements` ADD COLUMN `estimate_hours` DECIMAL(6,2) NULL DEFAULT NULL;
ALTER TABLE `project_defects` ADD COLUMN `estimate_hours` DECIMAL(6,2) NULL DEFAULT NULL;
ALTER TABLE `project_releases` ADD COLUMN `estimate_hours` DECIMAL(6,2) NULL DEFAULT NULL;

-- Undo:
-- ALTER TABLE `requirements` DROP COLUMN `estimate_hours`;
-- ALTER TABLE `project_defects` DROP COLUMN `estimate_hours`;
-- ALTER TABLE `project_releases` DROP COLUMN `estimate_hours`;



-- ########## my_works_to_tasks.sql ##########
-- My Works -> Tasks: every Second Brain item becomes a task. After this, the app reads and writes
-- only tasks, task_assignees, task_activity, task_comments and task_attachments.
-- my_works and its 4 tables are only read here, never changed or dropped (keep them as a backup).
-- Works on MariaDB 10.3 (live) and MySQL 8.
--
-- Order:
--   1. Full database backup.
--   2. Run database/status_columns_varchar.sql and database/client_id_project_tabs.sql if not run yet.
--   3. Run the 3 checks below.
--   4. Run this file once (phpMyAdmin > Import), together with the code change that moves
--      Second Brain to tasks. Running Part 2 alone again adds only My Works rows not copied yet.

-- Check 1: tasks.status must be varchar(50) and tasks.client_id must exist (2 rows).
-- SELECT column_name, column_type FROM information_schema.columns
--  WHERE table_schema = DATABASE() AND table_name = 'tasks' AND column_name IN ('status', 'client_id');
--
-- Check 2: all four must be 0 (rows left by deleted tasks would attach to the new tasks).
-- SELECT (SELECT COUNT(*) FROM task_activity WHERE task_id > (SELECT MAX(id) FROM tasks)) AS activity,
--        (SELECT COUNT(*) FROM task_assignees WHERE task_id > (SELECT MAX(id) FROM tasks)) AS assignees,
--        (SELECT COUNT(*) FROM task_comments WHERE task_id > (SELECT MAX(id) FROM tasks)) AS comments,
--        (SELECT COUNT(*) FROM task_attachments WHERE task_id > (SELECT MAX(id) FROM tasks)) AS files;
--
-- Check 3: rows that cannot be moved because their My Works item was deleted (they stay where they are).
-- SELECT COUNT(*) FROM my_works_assignees a LEFT JOIN my_works w ON w.id = a.work_id WHERE w.id IS NULL;


-- ===== Part 1: schema (once) =====
-- My Works columns that tasks did not have. Same meaning, other name:
--   details -> description, url -> reference_url, created_for -> assigned_to, closed_at -> completed_at,
--   attachment_original / attachment_stored -> task_attachments, my_works_assignees -> task_assignees,
--   my_work_activity -> task_activity, my_work_comments -> task_comments, my_work_attachments -> task_attachments.
-- my_works.task_id is not carried: it is empty in every row.
-- Status: new -> pending, need_discussion -> need_discuss, complete and closed -> completed
-- (task screens and reports count only "completed" as done); the rest keep their code.
ALTER TABLE `tasks`
  MODIFY `title` VARCHAR(255) NOT NULL,
  ADD COLUMN `is_urgent` TINYINT(1) NOT NULL DEFAULT 0,
  ADD COLUMN `is_important` TINYINT(1) NOT NULL DEFAULT 0,
  ADD COLUMN `work_type` VARCHAR(50) NULL DEFAULT NULL,
  ADD COLUMN `tag` VARCHAR(255) NULL DEFAULT NULL,
  ADD COLUMN `closing_comment` TEXT NULL,
  ADD COLUMN `my_work_id` INT UNSIGNED NULL DEFAULT NULL,
  ADD UNIQUE KEY `uq_tasks_my_work` (`my_work_id`);

-- My Works file names can be up to 255 characters.
ALTER TABLE `task_attachments` MODIFY `file_name` VARCHAR(255) NOT NULL;


-- ===== Part 2: data =====
START TRANSACTION;

-- Every task added below gets an id above this number.
SET @first_new_id = (SELECT IFNULL(MAX(id), 0) FROM `tasks`);

-- Every My Works status that Tasks does not have yet (for example postponed, need_discuss).
INSERT INTO `statuses` (name, code, type, color, icon, display_order, is_active, description, created_at, updated_at)
SELECT m.name, IF(m.code = 'need_discussion', 'need_discuss', m.code), 'tasks', m.color, m.icon, m.display_order, m.is_active, m.description, NOW(), NOW()
FROM `statuses` m
LEFT JOIN `statuses` t ON t.type = 'tasks' AND t.code = IF(m.code = 'need_discussion', 'need_discuss', m.code)
WHERE m.type = 'my_works' AND m.code NOT IN ('new', 'complete', 'closed') AND t.id IS NULL;

-- The main query: my_works -> tasks.
INSERT INTO `tasks`
  (project_id, client_id, title, description, assigned_to, created_by, status, priority,
   due_date, completed_at, estimate_hours, actual_hours, reference_url, created_at, updated_at,
   is_urgent, is_important, work_type, tag, closing_comment, my_work_id)
SELECT
  IFNULL(w.project_id, 0), w.client_id, w.title, w.details, w.created_for, w.created_by,
  CASE w.status
    WHEN 'new' THEN 'pending'
    WHEN 'need_discussion' THEN 'need_discuss'
    WHEN 'complete' THEN 'completed'
    WHEN 'closed' THEN 'completed'
    ELSE w.status
  END,
  CASE WHEN w.is_urgent = 1 THEN 'urgent' WHEN w.is_important = 1 THEN 'high' ELSE 'medium' END,
  w.due_date, w.closed_at, w.estimate_hours, w.actual_hours, w.url, w.created_at, w.updated_at,
  w.is_urgent, w.is_important, w.work_type, w.tag, w.closing_comment, w.id
FROM `my_works` w
LEFT JOIN `tasks` t ON t.my_work_id = w.id
WHERE t.id IS NULL
ORDER BY w.id;

-- Assignees.
INSERT INTO `task_assignees` (task_id, user_id, created_at)
SELECT t.id, a.user_id, a.created_at
FROM `my_works_assignees` a
JOIN `tasks` t ON t.my_work_id = a.work_id AND t.id > @first_new_id
ORDER BY a.id;

-- History. The task screen reads new_value as JSON ("detail"; "comment" hides the line that only
-- repeats a comment). my_work_action keeps the old action name.
INSERT INTO `task_activity` (task_id, user_id, action, new_value, created_at)
SELECT t.id, a.user_id,
  CASE a.action
    WHEN 'created' THEN 'created'
    WHEN 'status' THEN 'status_changed'
    WHEN 'reassigned' THEN 'assigned'
    WHEN 'comment' THEN 'commented'
    WHEN 'note' THEN 'commented'
    ELSE 'updated'
  END,
  JSON_OBJECT(
    'detail', CASE a.action
      WHEN 'status' THEN CONCAT('Status: ', IFNULL(a.detail, ''))
      WHEN 'lane' THEN CONCAT('Lane: ', IFNULL(a.detail, ''))
      WHEN 'due_date' THEN CONCAT('Due date: ', IFNULL(a.detail, ''))
      ELSE a.detail
    END,
    'comment', (SELECT c.comment FROM `my_work_comments` c
                WHERE a.action = 'comment' AND c.work_id = a.work_id AND c.user_id = a.user_id
                  AND c.created_at = a.created_at
                ORDER BY c.id LIMIT 1),
    'my_work_action', a.action),
  a.created_at
FROM `my_work_activity` a
JOIN `tasks` t ON t.my_work_id = a.work_id AND t.id > @first_new_id
ORDER BY a.id;

-- Comments.
INSERT INTO `task_comments` (task_id, user_id, comment, created_at)
SELECT t.id, c.user_id, c.comment, c.created_at
FROM `my_work_comments` c
JOIN `tasks` t ON t.my_work_id = c.work_id AND t.id > @first_new_id
ORDER BY c.id;

-- Files stay in uploads/my_works; only their rows are added, in the same order.
INSERT INTO `task_attachments` (task_id, file_name, file_path, size_bytes, uploaded_by, created_at)
SELECT t.id, m.original_name, CONCAT('uploads/my_works/', m.stored_name), m.file_size, t.created_by, m.created_at
FROM `my_work_attachments` m
JOIN `tasks` t ON t.my_work_id = m.work_id AND t.id > @first_new_id
ORDER BY m.work_id, m.sort_order, m.id;

-- The single file kept on the my_works row, when the list above does not have it.
INSERT INTO `task_attachments` (task_id, file_name, file_path, uploaded_by, created_at)
SELECT t.id, IFNULL(NULLIF(w.attachment_original, ''), w.attachment_stored),
  CONCAT('uploads/my_works/', w.attachment_stored), w.created_by, IFNULL(w.created_at, NOW())
FROM `my_works` w
JOIN `tasks` t ON t.my_work_id = w.id AND t.id > @first_new_id
LEFT JOIN `task_attachments` done ON done.task_id = t.id AND done.file_path = CONCAT('uploads/my_works/', w.attachment_stored)
WHERE w.attachment_stored <> '' AND done.id IS NULL;

-- Notifications: point to the new task id (the Second Brain page now opens tasks by their id).
UPDATE `notifications` n
JOIN `tasks` t ON t.my_work_id = n.related_id AND t.id > @first_new_id
SET n.module = 'tasks',
    n.related_id = t.id,
    n.action_url = CONCAT(SUBSTRING_INDEX(n.action_url, '/my-works/', 1), '/my-works/', t.id)
WHERE n.module = 'my_works' AND n.action_url LIKE '%/my-works/%';

COMMIT;

-- Result: in each pair the two numbers must be the same.
SELECT
  (SELECT COUNT(*) FROM `my_works`) AS my_works_rows,
  (SELECT COUNT(*) FROM `tasks` WHERE my_work_id IS NOT NULL) AS moved_rows,
  (SELECT COUNT(*) FROM `my_works_assignees` a JOIN `my_works` w ON w.id = a.work_id) AS my_works_assignees,
  (SELECT COUNT(*) FROM `task_assignees` a JOIN `tasks` t ON t.id = a.task_id WHERE t.my_work_id IS NOT NULL) AS moved_assignees,
  (SELECT COUNT(*) FROM `my_work_activity` a JOIN `my_works` w ON w.id = a.work_id) AS my_works_history,
  (SELECT COUNT(*) FROM `task_activity` a JOIN `tasks` t ON t.id = a.task_id WHERE t.my_work_id IS NOT NULL) AS moved_history,
  (SELECT COUNT(*) FROM `my_work_comments` c JOIN `my_works` w ON w.id = c.work_id) AS my_works_comments,
  (SELECT COUNT(*) FROM `task_comments` c JOIN `tasks` t ON t.id = c.task_id WHERE t.my_work_id IS NOT NULL) AS moved_comments,
  (SELECT COUNT(*) FROM `my_work_attachments` m JOIN `my_works` w ON w.id = m.work_id) AS my_works_files,
  (SELECT COUNT(*) FROM `task_attachments` m JOIN `tasks` t ON t.id = m.task_id WHERE t.my_work_id IS NOT NULL) AS moved_files;
-- Notifications still on my_works point to deleted My Works items only:
-- SELECT COUNT(*) FROM notifications WHERE module = 'my_works';


-- ===== Undo (in this order; also removes later changes made on the moved tasks) =====
-- UPDATE `notifications` n JOIN `tasks` t ON t.id = n.related_id AND t.my_work_id IS NOT NULL
--   SET n.module = 'my_works', n.related_id = t.my_work_id,
--       n.action_url = CONCAT(SUBSTRING_INDEX(n.action_url, '/my-works/', 1), '/my-works/', t.my_work_id)
--   WHERE n.module = 'tasks' AND n.action_url LIKE '%/my-works/%';
-- DELETE a FROM `task_assignees` a JOIN `tasks` t ON t.id = a.task_id WHERE t.my_work_id IS NOT NULL;
-- DELETE a FROM `task_activity` a JOIN `tasks` t ON t.id = a.task_id WHERE t.my_work_id IS NOT NULL;
-- DELETE a FROM `task_comments` a JOIN `tasks` t ON t.id = a.task_id WHERE t.my_work_id IS NOT NULL;
-- DELETE a FROM `task_attachments` a JOIN `tasks` t ON t.id = a.task_id WHERE t.my_work_id IS NOT NULL;
-- DELETE FROM `tasks` WHERE my_work_id IS NOT NULL;
-- DELETE FROM `statuses` WHERE type = 'tasks' AND code IN (...);   -- only the codes that were not there before
-- ALTER TABLE `task_attachments` MODIFY `file_name` VARCHAR(190) NOT NULL;   -- only if no name is longer
-- ALTER TABLE `tasks` DROP INDEX `uq_tasks_my_work`, DROP COLUMN `is_urgent`, DROP COLUMN `is_important`,
--   DROP COLUMN `work_type`, DROP COLUMN `tag`, DROP COLUMN `closing_comment`, DROP COLUMN `my_work_id`,
--   MODIFY `title` VARCHAR(190) NOT NULL;   -- only if no title is longer

