<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Migration_Create_mcp_audit_log_table extends CI_Migration
{
    public function up()
    {
        $this->db->query("CREATE TABLE IF NOT EXISTS `mcp_audit_log` (
            `id` bigint(20) NOT NULL AUTO_INCREMENT,
            `created_at` datetime NOT NULL,
            `ip_address` varchar(45) DEFAULT NULL,
            `user_agent` varchar(255) DEFAULT NULL,
            `token_scope` varchar(10) DEFAULT NULL,
            `token_id` varchar(16) DEFAULT NULL,
            `rpc_method` varchar(40) DEFAULT NULL,
            `tool` varchar(80) DEFAULT NULL,
            `module` varchar(40) DEFAULT NULL,
            `action` varchar(20) DEFAULT NULL,
            `record_id` int(11) DEFAULT NULL,
            `success` tinyint(1) NOT NULL DEFAULT 0,
            `http_status` smallint(6) DEFAULT NULL,
            `message` varchar(255) DEFAULT NULL,
            `arguments` text,
            `duration_ms` int(11) DEFAULT NULL,
            `user_id` int(11) DEFAULT NULL,
            `client_id` varchar(64) DEFAULT NULL,
            PRIMARY KEY (`id`),
            KEY `idx_created` (`created_at`),
            KEY `idx_ip` (`ip_address`),
            KEY `idx_module_action` (`module`, `action`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }

    public function down()
    {
        $this->dbforge->drop_table('mcp_audit_log', true);
    }
}
