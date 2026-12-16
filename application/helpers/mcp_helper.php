<?php defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Public address of this app for MCP and OAuth links (issuer, endpoints, resource metadata).
 * Setting mcp_public_url (for example https://office.example.com/) pins it, so a forged Host header
 * cannot change the links. Without the setting the normal site_url() is used.
 */
if (!function_exists('mcp_public_url')) {
    function mcp_public_url($path = '')
    {
        $CI =& get_instance();
        if (!isset($CI->settings)) {
            $CI->load->model('Setting_model', 'settings');
        }
        $pinned = trim((string) $CI->settings->get_setting('mcp_public_url', ''));
        if ($pinned === '') {
            return site_url($path);
        }
        return rtrim($pinned, '/') . '/' . ltrim($path, '/');
    }
}
