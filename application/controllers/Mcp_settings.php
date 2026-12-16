<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Admin screen for the Master MCP server: endpoint, tokens, options and audit log.
 * The MCP endpoint itself is controllers/Mcp_master.php (api/mcp).
 */
class Mcp_settings extends CI_Controller {

    public function __construct() {
        parent::__construct();
        $this->load->database();
        $this->load->helper(['url', 'form', 'permission', 'view_output', 'activity']);
        $this->load->library(['session']);
        $this->load->model('Setting_model', 'settings');

        require_module_access('mcp', true);
    }

    /** Only the Super Admin role may create, revoke or change tokens and options. */
    private function require_super_admin() {
        if ((int) $this->session->userdata('role_id') !== 1) {
            $this->session->set_flashdata('error', 'Only Super Admin can change MCP tokens and options.');
            redirect('mcp-settings');
            exit;
        }
    }

    public function index() {
        $this->render_index(array());
    }

    private function render_index($extra) {
        if (!empty($extra['new_token'])) {
            $this->output->set_header('Cache-Control: no-store, no-cache, must-revalidate');
            $this->output->set_header('Pragma: no-cache');
        }
        $this->config->load('mcp_masters');
        $masters = $this->config->item('mcp_masters');
        $tool_count = 0;
        foreach ($masters as $cfg) {
            $tool_count += count($cfg['actions']);
        }

        $write_hash = (string) $this->settings->get_setting('mcp_master_write_token_hash', '');
        $read_hash = (string) $this->settings->get_setting('mcp_master_read_token_hash', '');

        $audit_ready = $this->db->table_exists('mcp_audit_log');
        $rows = array();
        $summary = array('total' => 0, 'failed' => 0, 'ips' => 0);
        $filter_module = trim((string) $this->input->get('module'));
        $filter_result = (string) $this->input->get('result');
        $filter_ip = trim((string) $this->input->get('ip'));
        if ($audit_ready) {
            $since = date('Y-m-d H:i:s', time() - 86400);
            $sum = $this->db->query('SELECT COUNT(*) AS total, SUM(success = 0) AS failed, COUNT(DISTINCT ip_address) AS ips FROM mcp_audit_log WHERE created_at >= ?', array($since))->row();
            $summary = array('total' => (int) $sum->total, 'failed' => (int) $sum->failed, 'ips' => (int) $sum->ips);

            $this->db->from('mcp_audit_log');
            if ($filter_module !== '') {
                $this->db->where('module', $filter_module);
            }
            if ($filter_result === 'ok') {
                $this->db->where('success', 1);
            } elseif ($filter_result === 'failed') {
                $this->db->where('success', 0);
            }
            if ($filter_ip !== '') {
                $this->db->where('ip_address', $filter_ip);
            }
            $rows = $this->db->order_by('id', 'DESC')->limit(200)->get()->result();
        }

        $apps = array();
        if ($this->db->table_exists('oauth_tokens')) {
            $apps = $this->db->query('SELECT t.id, t.scope, t.created_at, t.last_used_at, t.created_ip, t.refresh_expires_at, c.client_name, u.name AS user_name, u.email AS user_email
                FROM oauth_tokens t
                JOIN oauth_clients c ON c.client_id = t.client_id
                JOIN users u ON u.id = t.user_id
                WHERE t.revoked = 0 AND t.refresh_expires_at > ?
                ORDER BY t.id DESC LIMIT 100', array(date('Y-m-d H:i:s')))->result();
        }

        $data = array(
            'apps' => $apps,
            'endpoint_url' => site_url('api/mcp'),
            'tool_count' => $tool_count,
            'module_count' => count($masters),
            'modules' => array_keys($masters),
            'write_token_id' => $write_hash !== '' ? substr($write_hash, 0, 8) : '',
            'read_token_id' => $read_hash !== '' ? substr($read_hash, 0, 8) : '',
            'actor_user_id' => (int) $this->settings->get_setting('mcp_master_actor_user_id', 0),
            'public_url' => (string) $this->settings->get_setting('mcp_public_url', ''),
            'redirect_hosts' => (string) $this->settings->get_setting('mcp_oauth_redirect_hosts', 'claude.ai,claude.com'),
            'retention_days' => (int) $this->settings->get_setting('mcp_audit_retention_days', 90),
            'is_super_admin' => ((int) $this->session->userdata('role_id') === 1),
            'audit_ready' => $audit_ready,
            'rows' => $rows,
            'summary' => $summary,
            'filter_module' => $filter_module,
            'filter_result' => $filter_result,
            'filter_ip' => $filter_ip,
            'new_token' => '',
            'new_token_scope' => '',
        );
        $this->load->view('mcp_settings/index', array_merge($data, $extra));
    }

    /** POST mcp-settings/generate-token (scope = write or read). The token is shown once on this response. */
    public function generate_token() {
        if ($this->input->method() !== 'post') {
            show_404();
        }
        $this->require_super_admin();
        $scope = (string) $this->input->post('scope');
        if (!in_array($scope, array('write', 'read'), true)) {
            $this->session->set_flashdata('error', 'Token type must be write or read.');
            redirect('mcp-settings');
            return;
        }
        $token = bin2hex(random_bytes(32));
        $this->settings->set_setting('mcp_master_' . $scope . '_token_hash', hash('sha256', $token));
        log_activity('mcp_settings', 'token_created', null, ucfirst($scope) . ' token created, id ' . substr(hash('sha256', $token), 0, 8));
        $this->render_index(array('new_token' => $token, 'new_token_scope' => $scope));
    }

    /** POST mcp-settings/revoke-token (scope = write or read). */
    public function revoke_token() {
        if ($this->input->method() !== 'post') {
            show_404();
        }
        $this->require_super_admin();
        $scope = (string) $this->input->post('scope');
        if (!in_array($scope, array('write', 'read'), true)) {
            redirect('mcp-settings');
            return;
        }
        $this->settings->set_setting('mcp_master_' . $scope . '_token_hash', '');
        log_activity('mcp_settings', 'token_revoked', null, ucfirst($scope) . ' token revoked');
        $this->session->set_flashdata('success', ucfirst($scope) . ' token revoked. Clients using it are refused now.');
        redirect('mcp-settings');
    }

    /** POST mcp-settings/revoke-app: revokes every token of that app for that user. */
    public function revoke_app() {
        if ($this->input->method() !== 'post') {
            show_404();
        }
        $this->require_super_admin();
        $id = (int) $this->input->post('id');
        $row = $this->db->get_where('oauth_tokens', array('id' => $id))->row();
        if ($row) {
            $this->db->where('user_id', (int) $row->user_id)->where('client_id', $row->client_id)->update('oauth_tokens', array('revoked' => 1));
            log_activity('mcp_settings', 'app_revoked', null, 'Connected app ' . $row->client_id . ' of user ' . (int) $row->user_id . ' revoked');
            $this->session->set_flashdata('success', 'App access removed. It is refused from now on.');
        }
        redirect('mcp-settings');
    }

    /** POST mcp-settings/save-options */
    public function save_options() {
        if ($this->input->method() !== 'post') {
            show_404();
        }
        $this->require_super_admin();
        $actor = (int) $this->input->post('actor_user_id');
        if ($actor > 0) {
            $found = $this->db->where('id', $actor)->where('status', 'active')->count_all_results('users');
            if (!$found) {
                $this->session->set_flashdata('error', 'Service user must be an active user.');
                redirect('mcp-settings');
                return;
            }
        }
        $days = (int) $this->input->post('retention_days');
        if ($days < 1 || $days > 3650) {
            $this->session->set_flashdata('error', 'Log retention must be between 1 and 3650 days.');
            redirect('mcp-settings');
            return;
        }
        $public_url = trim((string) $this->input->post('public_url'));
        if ($public_url !== '' && !preg_match('#^https://[a-z0-9.-]+(:\d+)?(/[^\s]*)?$#i', $public_url)) {
            $this->session->set_flashdata('error', 'Public address must start with https://');
            redirect('mcp-settings');
            return;
        }
        $hosts = strtolower(trim((string) $this->input->post('redirect_hosts')));
        if (!preg_match('/^[a-z0-9.-]+(,\s*[a-z0-9.-]+)*$/', $hosts)) {
            $this->session->set_flashdata('error', 'Allowed connector hosts: host names separated by commas.');
            redirect('mcp-settings');
            return;
        }
        $this->settings->set_setting('mcp_public_url', $public_url);
        $this->settings->set_setting('mcp_oauth_redirect_hosts', $hosts);
        $this->settings->set_setting('mcp_master_actor_user_id', (string) $actor);
        $this->settings->set_setting('mcp_audit_retention_days', (string) $days);
        log_activity('mcp_settings', 'options_saved', null, 'Service user ' . $actor . ', log retention ' . $days . ' days');
        $this->session->set_flashdata('success', 'MCP options saved.');
        redirect('mcp-settings');
    }
}
