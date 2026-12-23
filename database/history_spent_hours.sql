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
