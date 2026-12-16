-- Master MCP OAuth 2.1 (claude.ai connector login). Run once, after mcp_audit_log.sql.
CREATE TABLE IF NOT EXISTS `oauth_clients` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `client_id` varchar(64) NOT NULL,
  `client_secret_hash` char(64) DEFAULT NULL,
  `client_name` varchar(120) NOT NULL,
  `redirect_uris` text NOT NULL,
  `created_at` datetime NOT NULL,
  `created_ip` varchar(45) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_oauth_client` (`client_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `oauth_codes` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `code_hash` char(64) NOT NULL,
  `client_id` varchar(64) NOT NULL,
  `user_id` int(11) NOT NULL,
  `scope` varchar(60) NOT NULL,
  `redirect_uri` varchar(500) NOT NULL,
  `code_challenge` varchar(128) NOT NULL,
  `resource` varchar(255) DEFAULT NULL,
  `expires_at` datetime NOT NULL,
  `used` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_oauth_code` (`code_hash`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `oauth_tokens` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `access_hash` char(64) NOT NULL,
  `refresh_hash` char(64) NOT NULL,
  `client_id` varchar(64) NOT NULL,
  `user_id` int(11) NOT NULL,
  `scope` varchar(60) NOT NULL,
  `access_expires_at` datetime NOT NULL,
  `refresh_expires_at` datetime NOT NULL,
  `revoked` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL,
  `last_used_at` datetime DEFAULT NULL,
  `created_ip` varchar(45) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_oauth_access` (`access_hash`),
  UNIQUE KEY `uq_oauth_refresh` (`refresh_hash`),
  KEY `idx_oauth_user_client` (`user_id`, `client_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Only if mcp_audit_log was created before this change (adds the OAuth user and client columns):
-- ALTER TABLE `mcp_audit_log` ADD COLUMN `user_id` int(11) DEFAULT NULL, ADD COLUMN `client_id` varchar(64) DEFAULT NULL;

-- UNDO: DROP TABLE `oauth_tokens`; DROP TABLE `oauth_codes`; DROP TABLE `oauth_clients`;
--       ALTER TABLE `mcp_audit_log` DROP COLUMN `user_id`, DROP COLUMN `client_id`;
