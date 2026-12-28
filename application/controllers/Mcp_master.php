<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * MCP server (JSON-RPC over HTTP) for master data: list / get / create / update / soft_delete / restore.
 * URL: POST /api/mcp   Header: Authorization: Bearer <token>
 * Token (CLI only, shown once): php index.php mcp_master generate_token write|read
 */
class Mcp_master extends CI_Controller
{
    private $masters = array();
    private $can_write = false;
    private $token_scope = 'none';
    private $token_id = '';
    private $started = 0;
    private $audit = array();
    private $audit_user = null;
    private $audit_client = null;
    private $role_id = 1;
    private $allowed_modules = null;
    private $token_presented = false;
    private $known_oauth_token = false;

    public function __construct()
    {
        parent::__construct();
        $this->load->database();
        $this->load->model('Setting_model', 'settings');
        $this->load->helper(array('activity', 'mcp'));
        $this->masters = $this->master_config();
    }

    public function index()
    {
        @ini_set('display_errors', '0');
        $this->started = microtime(true);
        if ($this->input->method() !== 'post') {
            $this->send_json(array('error' => 'Use POST'), 405);
            return;
        }
        if (!$this->is_secure_request()) {
            $this->send_json(array('jsonrpc' => '2.0', 'id' => null, 'error' => array('code' => -32003, 'message' => 'HTTPS required')), 400);
            return;
        }
        if ($this->too_many_failures()) {
            $this->send_json(array('jsonrpc' => '2.0', 'id' => null, 'error' => array('code' => -32002, 'message' => 'Too many failed attempts. Try later.')), 429);
            return;
        }
        if (!$this->check_token()) {
            // An expired or revoked OAuth token is a normal refresh moment, not a guess; do not count it.
            if (!$this->known_oauth_token) {
                $this->count_failure();
            }
            log_message('error', 'Mcp_master: bad token from ' . $this->input->ip_address());
            // Tells OAuth clients (claude.ai) where to log in.
            $challenge = 'Bearer resource_metadata="' . mcp_public_url('.well-known/oauth-protected-resource') . '"';
            if ($this->token_presented) {
                $challenge .= ', error="invalid_token"';
            }
            $this->output->set_header('WWW-Authenticate: ' . $challenge);
            $this->send_json(array('jsonrpc' => '2.0', 'id' => null, 'error' => array('code' => -32001, 'message' => 'Unauthorized')), 401);
            return;
        }

        if ((int) $this->input->server('CONTENT_LENGTH') > 1048576) {
            $this->send_json(array('jsonrpc' => '2.0', 'id' => null, 'error' => array('code' => -32600, 'message' => 'Request too large')), 413);
            return;
        }
        $raw = (string) $this->read_body(1048576);
        if (strlen($raw) > 1048576) {
            $this->send_json(array('jsonrpc' => '2.0', 'id' => null, 'error' => array('code' => -32600, 'message' => 'Request too large')), 413);
            return;
        }
        $body = json_decode($raw, true);
        if (!is_array($body)) {
            $this->send_json(array('jsonrpc' => '2.0', 'id' => null, 'error' => array('code' => -32700, 'message' => 'Parse error')), 400);
            return;
        }

        $has_id = array_key_exists('id', $body);
        $id = $has_id ? $body['id'] : null;
        if ((isset($body['method']) && !is_string($body['method'])) || (isset($body['id']) && !is_scalar($body['id']))) {
            $this->send_json(array('jsonrpc' => '2.0', 'id' => null, 'error' => array('code' => -32600, 'message' => 'Invalid request')), 400);
            return;
        }
        $method = isset($body['method']) ? (string) $body['method'] : '';
        $this->audit['rpc'] = $method;
        $params = (isset($body['params']) && is_array($body['params'])) ? $body['params'] : array();

        if (!$has_id) {
            // notification, no reply body
            $this->output->set_status_header(202);
            return;
        }

        if ($method === 'initialize') {
            $result = array(
                'protocolVersion' => '2025-03-26',
                'capabilities' => array('tools' => new stdClass()),
                'serverInfo' => array('name' => 'office-master-mcp', 'version' => '1.0.0'),
            );
        } elseif ($method === 'ping') {
            $result = new stdClass();
        } elseif ($method === 'tools/list') {
            $result = array('tools' => $this->tool_list());
        } elseif ($method === 'tools/call') {
            $name = (isset($params['name']) && is_string($params['name'])) ? $params['name'] : '';
            $args = (isset($params['arguments']) && is_array($params['arguments'])) ? $params['arguments'] : array();
            $result = $this->tool_call($name, $args);
        } else {
            $this->send_json(array('jsonrpc' => '2.0', 'id' => $id, 'error' => array('code' => -32601, 'message' => 'Method not found')));
            return;
        }

        $this->send_json(array('jsonrpc' => '2.0', 'id' => $id, 'result' => $result));
    }

    /** Live server must use HTTPS (token is sent in a header). Loopback is allowed only in development. */
    private function is_secure_request()
    {
        $remote = (string) $this->input->server('REMOTE_ADDR');
        if (ENVIRONMENT === 'development' && in_array($remote, array('127.0.0.1', '::1'), true)) {
            return true;
        }
        $https = (string) $this->input->server('HTTPS');
        if ($https !== '' && strtolower($https) !== 'off') {
            return true;
        }
        $proxies = (string) $this->config->item('proxy_ips');
        if ($proxies !== '' && in_array($remote, array_map('trim', explode(',', $proxies)), true)) {
            return strtolower((string) $this->input->server('HTTP_X_FORWARDED_PROTO')) === 'https';
        }
        return false;
    }

    private function fail_file()
    {
        return APPPATH . 'cache/mcp_fail_' . md5($this->input->ip_address());
    }

    /** True when this IP failed 10 times in the last 15 minutes. */
    private function too_many_failures()
    {
        $file = $this->fail_file();
        if (!is_file($file)) {
            return false;
        }
        $parts = explode('|', (string) file_get_contents($file));
        if (count($parts) !== 2 || (time() - (int) $parts[1]) > 900) {
            @unlink($file);
            return false;
        }
        return (int) $parts[0] >= 10;
    }

    private function count_failure()
    {
        $handle = fopen($this->fail_file(), 'c+');
        if (!$handle) {
            return;
        }
        flock($handle, LOCK_EX);
        $parts = explode('|', (string) stream_get_contents($handle));
        $count = 0;
        $first = time();
        if (count($parts) === 2 && (time() - (int) $parts[1]) <= 900) {
            $count = (int) $parts[0];
            $first = (int) $parts[1];
        }
        ftruncate($handle, 0);
        rewind($handle);
        fwrite($handle, ($count + 1) . '|' . $first);
        flock($handle, LOCK_UN);
        fclose($handle);
    }

    /** CLI only: php index.php mcp_master generate_token write|read */
    public function generate_token($scope = 'write')
    {
        if (!is_cli()) {
            show_404();
        }
        if (!in_array($scope, array('write', 'read'), true)) {
            echo "Use: generate_token write|read\n";
            return;
        }
        $key = ($scope === 'read') ? 'mcp_master_read_token_hash' : 'mcp_master_write_token_hash';
        $token = bin2hex(random_bytes(32));
        $this->settings->set_setting($key, hash('sha256', $token));
        echo ucfirst($scope) . " token (shown once, save it now):\n" . $token . "\n";
    }

    private function check_token()
    {
        $header = isset($_SERVER['HTTP_AUTHORIZATION']) ? (string) $_SERVER['HTTP_AUTHORIZATION'] : '';
        if ($header === '' && isset($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
            $header = (string) $_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
        }
        if ($header === '' && function_exists('getallheaders')) {
            foreach (getallheaders() as $header_name => $header_value) {
                if (strtolower($header_name) === 'authorization') {
                    $header = (string) $header_value;
                }
            }
        }
        $token = '';
        if (stripos($header, 'Bearer ') === 0) {
            $token = trim(substr($header, 7));
        } elseif (isset($_SERVER['HTTP_X_MCP_TOKEN'])) {
            $token = trim((string) $_SERVER['HTTP_X_MCP_TOKEN']);
        }
        if ($token === '') {
            return false;
        }
        $this->token_presented = true;
        $hash = hash('sha256', $token);
        $this->token_id = substr($hash, 0, 8);
        $write_hash = (string) $this->settings->get_setting('mcp_master_write_token_hash', '');
        $read_hash = (string) $this->settings->get_setting('mcp_master_read_token_hash', '');
        if ($write_hash !== '' && hash_equals($write_hash, $hash)) {
            $this->can_write = true;
            $this->token_scope = 'write';
            @unlink($this->fail_file());
            return true;
        }
        if ($read_hash !== '' && hash_equals($read_hash, $hash)) {
            $this->can_write = false;
            $this->token_scope = 'read';
            @unlink($this->fail_file());
            return true;
        }
        return $this->check_oauth_token($hash);
    }

    /** OAuth access token from the connector login. The user must still be active; write needs Super Admin now. */
    private function check_oauth_token($hash)
    {
        if (!$this->db->table_exists('oauth_tokens')) {
            return false;
        }
        $row = $this->db->query('SELECT t.id, t.user_id, t.client_id, t.scope, t.last_used_at, u.role_id FROM oauth_tokens t JOIN users u ON u.id = t.user_id AND u.status = ? WHERE t.access_hash = ? AND t.revoked = 0 AND t.access_expires_at > ?', array('active', $hash, date('Y-m-d H:i:s')))->row();
        if (!$row) {
            $this->known_oauth_token = ($this->db->where('access_hash', $hash)->count_all_results('oauth_tokens') > 0);
            return false;
        }
        $role_id = (int) $row->role_id;
        $this->role_id = $role_id;
        if ($role_id !== 1) {
            $allowed = $this->db->where('module', 'mcp')->where('role_id', $role_id)->where('can_access', 1)->count_all_results('permissions');
            if (!$allowed) {
                return false;
            }
        }
        $scopes = explode(' ', (string) $row->scope);
        $this->can_write = ($role_id === 1 && in_array('mcp:write', $scopes, true));
        $this->token_scope = $this->can_write ? 'oauth-write' : 'oauth-read';
        $this->token_id = 'u' . (int) $row->user_id;
        $this->audit_user = (int) $row->user_id;
        $this->audit_client = (string) $row->client_id;
        if ($row->last_used_at === null || strtotime($row->last_used_at) < time() - 60) {
            $this->db->where('id', (int) $row->id)->update('oauth_tokens', array('last_used_at' => date('Y-m-d H:i:s')));
        }
        return true;
    }

    private function master_config()
    {
        $this->config->load('mcp_masters');
        return $this->config->item('mcp_masters');
    }

    /** Super Admin and the static tokens see every master. An OAuth user with another role needs the matching module in the permission matrix. */
    private function can_use_master($master)
    {
        if ($this->role_id === 1) {
            return true;
        }
        if ($this->allowed_modules === null) {
            $rows = $this->db->select('module')->where('role_id', $this->role_id)->where('can_access', 1)->get('permissions')->result();
            $this->allowed_modules = array();
            foreach ($rows as $row) {
                $this->allowed_modules[] = $row->module;
            }
        }
        $this->config->load('mcp_masters');
        $map = $this->config->item('mcp_master_modules');
        $module = isset($map[$master]) ? $map[$master] : 'admin';
        return in_array($module, $this->allowed_modules, true);
    }

    private function tool_list()
    {
        $tools = array();
        foreach ($this->masters as $key => $cfg) {
            if (!$this->can_use_master($key)) {
                continue;
            }
            $label = $cfg['label'];
            $props = array();
            $required = array();
            foreach ($cfg['fields'] as $field => $def) {
                $props[$field] = $this->schema_for($def);
                // Tell the client which status codes Settings > Statuses allows.
                if ($field === 'status' && !empty($cfg['status_type'])) {
                    $codes = $this->status_codes($cfg['status_type']);
                    if (!empty($codes)) {
                        $props[$field]['enum'] = $codes;
                    }
                }
                if (!empty($def[2])) {
                    $required[] = $field;
                }
            }
            $id_schema = array('type' => 'object', 'properties' => array('id' => array('type' => 'integer')), 'required' => array('id'));
            $update_props = $props;
            $update_props['id'] = array('type' => 'integer');
            $has_soft = !empty($cfg['soft']);
            $filter_text = empty($cfg['filters']) ? '' : ' Filter columns: ' . implode(', ', $cfg['filters']) . '.';

            $list_props = array(
                'search' => array('type' => 'string'),
                'filters' => array('type' => 'object', 'description' => 'Exact match filters, column => value.' . $filter_text),
                'limit' => array('type' => 'integer', 'description' => 'Max 200, default 50'),
                'offset' => array('type' => 'integer'),
            );
            if ($has_soft) {
                $list_props['include_deleted'] = array('type' => 'boolean', 'description' => 'Include soft deleted rows');
                $list_props['only_deleted'] = array('type' => 'boolean');
            }

            foreach ($cfg['actions'] as $action) {
                if ($action === 'list') {
                    $tools[] = $this->tool_def($key . '_list', 'List ' . $label . ' records.' . ($has_soft ? ' Active only by default.' : ''), array('type' => 'object', 'properties' => $list_props), true);
                } elseif ($action === 'get') {
                    $tools[] = $this->tool_def($key . '_get', 'Get one ' . $label . ' by id.', $id_schema, true);
                } elseif ($action === 'create') {
                    $create_text = 'Create a ' . $label . '.';
                    if ($key === 'tasks' || $key === 'my_works') {
                        $create_text .= ' Needs project_id or client_id.';
                    }
                    $tools[] = $this->tool_def($key . '_create', $create_text, array('type' => 'object', 'properties' => $props, 'required' => $required), false);
                } elseif ($action === 'update') {
                    $tools[] = $this->tool_def($key . '_update', 'Update a ' . $label . ' (send id and only the fields to change).', array('type' => 'object', 'properties' => $update_props, 'required' => array('id')), false);
                } elseif ($action === 'soft_delete') {
                    $tools[] = $this->tool_def($key . '_soft_delete', 'Soft delete a ' . $label . ' (can be restored).', $id_schema, false);
                } elseif ($action === 'restore') {
                    $tools[] = $this->tool_def($key . '_restore', 'Restore a soft deleted ' . $label . '.', $id_schema, false);
                }
            }
        }
        if ($this->role_id === 1) {
            $this->load->helper('mcp_whatsapp');
            foreach (mcp_whatsapp_tool_defs() as $def) {
                $tools[] = $this->tool_def($def[0], $def[1], $def[2], $def[3] !== false);
            }
        }
        return $tools;
    }

    /** WhatsApp tools (admin connector only). Values are not logged: the arguments hold the secret code and message text. */
    private function whatsapp_tool_call($name, $args)
    {
        $this->audit['module'] = 'whatsapp';
        $this->audit['action'] = 'call';
        $this->audit['args'] = array_fill_keys(array_keys($args), '');
        if ($this->role_id !== 1) {
            return $this->tool_error('Your role has no access to this module.');
        }
        try {
            $this->load->helper('mcp_whatsapp');
            $data = mcp_whatsapp_call($name, $args, $this->can_write);
        } catch (InvalidArgumentException $e) {
            return $this->tool_error($e->getMessage());
        } catch (Exception $e) {
            log_message('error', 'Mcp_master ' . $name . ': ' . $e->getMessage());
            return $this->tool_error('Server error');
        }
        return array('content' => array(array('type' => 'text', 'text' => json_encode($data, JSON_UNESCAPED_UNICODE))));
    }

    private function tool_def($name, $description, $schema, $read_only)
    {
        if (empty($schema['properties'])) {
            $schema['properties'] = new stdClass();
        }
        return array(
            'name' => $name,
            'description' => $description,
            'inputSchema' => $schema,
            'annotations' => array('readOnlyHint' => $read_only, 'destructiveHint' => false),
        );
    }

    private function schema_for($def)
    {
        $type = $def[0];
        if ($type === 'int') {
            return array('type' => 'integer');
        }
        if ($type === 'bool') {
            return array('type' => 'boolean');
        }
        if ($type === 'decimal') {
            return array('type' => 'number');
        }
        if ($type === 'date') {
            return array('type' => 'string', 'description' => 'YYYY-MM-DD');
        }
        if ($type === 'time') {
            return array('type' => 'string', 'description' => 'HH:MM or HH:MM:SS');
        }
        if ($type === 'datetime') {
            return array('type' => 'string', 'description' => 'YYYY-MM-DD HH:MM[:SS]');
        }
        if ($type === 'enum') {
            return array('type' => 'string', 'enum' => $def[3]);
        }
        $out = array('type' => 'string');
        if (!empty($def[1])) {
            $out['maxLength'] = (int) $def[1];
        }
        return $out;
    }

    private function tool_call($name, $args)
    {
        $this->audit['tool'] = $name;
        $this->audit['args'] = $args;
        if (isset($args['id']) && is_numeric($args['id'])) {
            $this->audit['record'] = (int) $args['id'];
        }
        if (strpos($name, 'whatsapp_') === 0) {
            return $this->whatsapp_tool_call($name, $args);
        }
        $parts = null;
        foreach (array('_soft_delete', '_restore', '_create', '_update', '_list', '_get') as $suffix) {
            $len = strlen($suffix);
            if (strlen($name) > $len && substr($name, -$len) === $suffix) {
                $parts = array(substr($name, 0, -$len), substr($suffix, 1));
                break;
            }
        }
        if ($parts === null || !isset($this->masters[$parts[0]]) || !in_array($parts[1], $this->masters[$parts[0]]['actions'], true)) {
            return $this->tool_error('Unknown tool: ' . $name);
        }
        $master = $parts[0];
        $action = $parts[1];
        if (!$this->can_use_master($master)) {
            return $this->tool_error('Your role has no access to this module.');
        }
        $this->audit['module'] = $master;
        $this->audit['action'] = $action;
        $is_write = !in_array($action, array('list', 'get'), true);
        if ($is_write && !$this->can_write) {
            return $this->tool_error('This token is read-only.');
        }

        try {
            $cfg = $this->masters[$master];
            if (!$this->db->table_exists($cfg['table'])) {
                throw new InvalidArgumentException($cfg['label'] . ' table is not created yet. Open that module once in the app.');
            }
            if ($action === 'list') {
                $data = $this->do_list($cfg, $args);
            } elseif ($action === 'get') {
                $data = $this->do_get($cfg, $args);
            } elseif ($action === 'create') {
                $data = $this->do_create($master, $cfg, $args);
            } elseif ($action === 'update') {
                $data = $this->do_update($master, $cfg, $args);
            } elseif ($action === 'soft_delete') {
                $data = $this->do_soft_delete($master, $cfg, $args);
            } else {
                $data = $this->do_restore($master, $cfg, $args);
            }
        } catch (InvalidArgumentException $e) {
            return $this->tool_error($e->getMessage());
        } catch (Exception $e) {
            log_message('error', 'Mcp_master ' . $name . ': ' . $e->getMessage());
            return $this->tool_error('Server error');
        }
        if (isset($args['id'])) {
            $this->audit['record'] = (int) $args['id'];
        } elseif (is_array($data) && isset($data['id'])) {
            $this->audit['record'] = (int) $data['id'];
        }
        return array('content' => array(array('type' => 'text', 'text' => json_encode($data, JSON_UNESCAPED_UNICODE))));
    }

    private function tool_error($message)
    {
        return array('isError' => true, 'content' => array(array('type' => 'text', 'text' => $message)));
    }

    /** Add the soft delete condition to the current query. */
    private function where_deleted($cfg, $deleted)
    {
        if (empty($cfg['soft'])) {
            return;
        }
        $col = $cfg['soft']['col'];
        if ($deleted) {
            $this->db->where($col, $cfg['soft']['deleted']);
        } else {
            $this->db->where($col . ' !=', $cfg['soft']['deleted']);
        }
    }

    private function is_deleted($cfg, $row)
    {
        if (empty($cfg['soft'])) {
            return false;
        }
        return (string) $row[$cfg['soft']['col']] === (string) $cfg['soft']['deleted'];
    }

    private function hide_columns($cfg, $row)
    {
        if (!empty($cfg['hidden'])) {
            $row = array_diff_key($row, array_flip($cfg['hidden']));
        }
        if ($cfg['table'] === 'activity_log' && isset($row['changes']) && ($this->role_id !== 1 || (isset($row['entity_type']) && preg_match('/employee|user|auth|salary|payroll|bank|client|password|token/i', $row['entity_type'])))) {
            $row['changes'] = '[hidden: sensitive module]';
        }
        return $row;
    }

    /** User id saved as creator: setting mcp_master_actor_user_id, else the first active Super Admin. */
    private function actor_id()
    {
        $id = (int) $this->settings->get_setting('mcp_master_actor_user_id', 0);
        if ($id < 1) {
            $row = $this->db->select('id')->where('role_id', 1)->where('status', 'active')->order_by('id', 'ASC')->limit(1)->get('users')->row();
            $id = $row ? (int) $row->id : 0;
        }
        return $id;
    }

    /** Check that ids sent in the data point to real rows. 0 and empty are allowed. */
    private function check_refs($data)
    {
        $refs = array(
            'user_id' => 'users', 'manager_id' => 'users', 'assigned_to' => 'users', 'owner_id' => 'users', 'guide_id' => 'users',
            'created_for' => 'users', 'host_user_id' => 'users', 'account_manager_id' => 'users',
            'project_id' => 'projects', 'client_id' => 'clients', 'task_id' => 'tasks', 'release_id' => 'project_releases',
            'department_id' => 'departments', 'shift_id' => 'shifts',
        );
        foreach ($refs as $field => $table) {
            if (isset($data[$field]) && (int) $data[$field] > 0) {
                if (!$this->db->where('id', (int) $data[$field])->count_all_results($table)) {
                    throw new InvalidArgumentException($field . ' ' . (int) $data[$field] . ' does not exist');
                }
            }
        }
    }

    private function check_status_code($cfg, $data)
    {
        if (empty($cfg['status_type']) || !isset($data['status'])) {
            return;
        }
        $codes = $this->status_codes($cfg['status_type']);
        // No statuses set up for this type yet: nothing to check against.
        if (!empty($codes) && !in_array((string) $data['status'], $codes, true)) {
            throw new InvalidArgumentException('status "' . $data['status'] . '" is not allowed. Use one of: ' . implode(', ', $codes));
        }
    }

    private function status_codes($type)
    {
        $rows = $this->db->select('code')->where('type', $type)->where('is_active', 1)->get('statuses')->result_array();
        return array_column($rows, 'code');
    }

    private function do_list($cfg, $args)
    {
        $limit = isset($args['limit']) ? (int) $args['limit'] : 50;
        $limit = max(1, min(200, $limit));
        $offset = isset($args['offset']) ? max(0, (int) $args['offset']) : 0;

        $this->db->from($cfg['table']);
        if (!empty($cfg['soft'])) {
            if (!empty($args['only_deleted'])) {
                $this->where_deleted($cfg, true);
            } elseif (empty($args['include_deleted'])) {
                $this->where_deleted($cfg, false);
            }
        }
        if (!empty($args['filters']) && is_array($args['filters'])) {
            $allowed = isset($cfg['filters']) ? $cfg['filters'] : array();
            foreach ($args['filters'] as $column => $value) {
                if (!in_array($column, $allowed, true)) {
                    throw new InvalidArgumentException('Filter not allowed: ' . $column);
                }
                if (is_array($value) || is_object($value)) {
                    throw new InvalidArgumentException('Filter value must be a single value: ' . $column);
                }
                // A task can have more assignees than the one in assigned_to.
                if ($column === 'assigned_to' && $cfg['table'] === 'tasks' && (int) $value > 0 && $this->db->table_exists('task_assignees')) {
                    $this->db->group_start();
                    $this->db->where($column, $value);
                    $this->db->or_where('id IN (SELECT task_id FROM ' . $this->db->dbprefix('task_assignees') . ' WHERE user_id = ' . (int) $value . ')', null, false);
                    $this->db->group_end();
                    continue;
                }
                $this->db->where($column, $value);
            }
        }
        $search_fields = array();
        foreach ($cfg['fields'] as $field => $def) {
            if ($def[0] === 'string') {
                $search_fields[] = $field;
            }
        }
        if (!empty($args['search']) && !empty($search_fields)) {
            $this->db->group_start();
            foreach ($search_fields as $field) {
                $this->db->or_like($field, mb_substr((string) $args['search'], 0, 100));
            }
            $this->db->group_end();
        }
        $total = $this->db->count_all_results('', false);
        $rows = $this->db->order_by('id', 'DESC')->limit($limit, $offset)->get()->result_array();
        foreach ($rows as $index => $row) {
            $rows[$index] = $this->hide_columns($cfg, $row);
        }
        if ($cfg['table'] === 'task_activity') {
            $rows = $this->add_spent_hours($rows);
        }
        if ($cfg['table'] === 'tasks') {
            $rows = $this->add_assignee_names($rows);
        }
        return array('total' => (int) $total, 'rows' => $rows);
    }

    private function find_row($cfg, $id)
    {
        if ($id < 1) {
            throw new InvalidArgumentException('id is required');
        }
        $row = $this->db->get_where($cfg['table'], array('id' => $id))->row_array();
        if (!$row) {
            throw new InvalidArgumentException($cfg['label'] . ' not found');
        }
        return $row;
    }

    private function do_get($cfg, $args)
    {
        $id = isset($args['id']) ? (int) $args['id'] : 0;
        $row = $this->find_row($cfg, $id);
        $deleted = $this->is_deleted($cfg, $row);
        $row = $this->hide_columns($cfg, $row);
        if ($cfg['table'] === 'task_activity') {
            $rows = $this->add_spent_hours(array($row));
            $row = $rows[0];
        }
        if ($cfg['table'] === 'tasks') {
            $rows = $this->add_assignee_names(array($row));
            $row = $rows[0];
        }
        if (!empty($cfg['soft'])) {
            $row['is_deleted'] = $deleted;
        }
        return $row;
    }

    /** Validate and clean input. $partial = true on update (required not enforced). */
    private function clean_input($cfg, $args, $partial)
    {
        $data = array();
        foreach ($cfg['fields'] as $field => $def) {
            if (!array_key_exists($field, $args)) {
                if (!$partial && !empty($def[2])) {
                    throw new InvalidArgumentException($field . ' is required');
                }
                continue;
            }
            $value = $args[$field];
            $type = $def[0];
            if ($value === null || $value === '') {
                if (!empty($def[2])) {
                    throw new InvalidArgumentException($field . ' cannot be empty');
                }
                $data[$field] = null;
                continue;
            }
            if (is_array($value) || is_object($value)) {
                throw new InvalidArgumentException($field . ' must be a single value');
            }
            if ($type === 'string' || $type === 'text') {
                $value = trim((string) $value);
                if ($type === 'string' && !empty($def[1]) && mb_strlen($value) > $def[1]) {
                    throw new InvalidArgumentException($field . ' is too long (max ' . $def[1] . ')');
                }
                if ($value === '' && !empty($def[2])) {
                    throw new InvalidArgumentException($field . ' cannot be empty');
                }
            } elseif ($type === 'int') {
                if (!is_numeric($value)) {
                    throw new InvalidArgumentException($field . ' must be a number');
                }
                $value = (int) $value;
            } elseif ($type === 'decimal') {
                if (!is_numeric($value)) {
                    throw new InvalidArgumentException($field . ' must be a number');
                }
                $value = (float) $value;
            } elseif ($type === 'bool') {
                $value = ($value === true || $value === 1 || $value === '1' || $value === 'true') ? 1 : 0;
            } elseif ($type === 'date') {
                $d = DateTime::createFromFormat('Y-m-d', (string) $value);
                if (!$d || $d->format('Y-m-d') !== (string) $value) {
                    throw new InvalidArgumentException($field . ' must be YYYY-MM-DD');
                }
            } elseif ($type === 'time') {
                if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', (string) $value)) {
                    throw new InvalidArgumentException($field . ' must be HH:MM or HH:MM:SS');
                }
            } elseif ($type === 'datetime') {
                if (!preg_match('/^\d{4}-\d{2}-\d{2} ([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', (string) $value) || strtotime((string) $value) === false) {
                    throw new InvalidArgumentException($field . ' must be YYYY-MM-DD HH:MM');
                }
            } elseif ($type === 'enum') {
                if (!in_array((string) $value, $def[3], true)) {
                    throw new InvalidArgumentException($field . ' must be one of: ' . implode(', ', $def[3]));
                }
            }
            $data[$field] = $value;
        }
        return $data;
    }

    private function check_unique($cfg, $data, $exclude_id)
    {
        if (empty($cfg['unique'])) {
            return;
        }
        $where = array();
        foreach ($cfg['unique'] as $field) {
            if (!isset($data[$field])) {
                return;
            }
            $where[$field] = $data[$field];
        }
        $this->db->from($cfg['table'])->where($where);
        if (!empty($cfg['unique_live_only'])) {
            $this->where_deleted($cfg, false);
        }
        if ($exclude_id) {
            $this->db->where('id !=', $exclude_id);
        }
        $found = $this->db->get()->row_array();
        if ($found) {
            throw new InvalidArgumentException($cfg['label'] . ' already exists with the same ' . implode(' + ', $cfg['unique']) . ' (id ' . $found['id'] . ')');
        }
    }

    private function do_create($master, $cfg, $args)
    {
        $data = $this->clean_input($cfg, $args, false);
        // An empty status takes the database default.
        if (array_key_exists('status', $data) && $data['status'] === null) {
            unset($data['status']);
        }
        if ($master === 'task_history') {
            return $this->add_task_note($cfg, $data);
        }
        if ($master === 'permissions') {
            $data = $this->check_role_access($data);
        }
        if (!empty($cfg['auto'])) {
            foreach ($cfg['auto'] as $field => $maker) {
                if (empty($data[$field])) {
                    $this->load->model($maker[0]);
                    $data[$field] = $this->{$maker[0]}->{$maker[1]}();
                }
            }
        }
        $this->check_unique($cfg, $data, 0);
        $this->check_refs($data);
        $this->check_status_code($cfg, $data);
        $actor = $this->actor_id();
        if (!empty($cfg['actor_fields']) && $actor > 0) {
            foreach ($cfg['actor_fields'] as $actor_field) {
                $data[$actor_field] = $actor;
            }
        }
        $now = date('Y-m-d H:i:s');
        if ($this->db->field_exists('created_at', $cfg['table'])) {
            $data['created_at'] = $now;
        }
        if ($this->db->field_exists('updated_at', $cfg['table'])) {
            $data['updated_at'] = $now;
        }
        if (!empty($cfg['soft'])) {
            $data[$cfg['soft']['col']] = $cfg['soft']['live'];
        }
        if (($master === 'tasks' || $master === 'my_works') && empty($data['project_id']) && empty($data['client_id'])) {
            throw new InvalidArgumentException('Send project_id or client_id: a task needs a Client or a Project.');
        }
        if (($master === 'tasks' || $master === 'my_works') && empty($data['project_id'])) {
            $data['project_id'] = 0;
        }
        if (($master === 'tasks' || $master === 'my_works') && isset($data['status']) && $this->is_closed_status($data['status'])) {
            $data['completed_at'] = $now;
        }
        if ($master === 'my_works') {
            $data = $this->second_brain_priority($data, array());
        }
        if ($master === 'daily_activity' && !isset($data['hours'])) {
            $data['hours'] = 0;
        }
        $this->db->trans_start();
        $this->db->insert($cfg['table'], $data);
        $id = (int) $this->db->insert_id();
        if ($master === 'requirements') {
            $this->db->where('id', $id)->update($cfg['table'], array('req_number' => 'REQ-' . date('Y') . '-' . str_pad($id, 5, '0', STR_PAD_LEFT)));
        }
        if (($master === 'tasks' || $master === 'my_works') && !empty($data['assigned_to'])) {
            $this->sync_assignee($id, 0, (int) $data['assigned_to']);
        }
        $this->db->trans_complete();
        if (!$this->db->trans_status()) {
            throw new Exception('Insert failed');
        }
        if ($master === 'tasks' || $master === 'my_works') {
            $this->load->model('Task_model');
            $this->Task_model->log_activity($id, $actor, 'created');
        }
        $this->act($master, 'created', $id, 'Created via MCP', null, $data);
        return $this->do_get($cfg, array('id' => $id));
    }

    private function do_update($master, $cfg, $args)
    {
        $id = isset($args['id']) ? (int) $args['id'] : 0;
        $row = $this->find_row($cfg, $id);
        if ($this->is_deleted($cfg, $row)) {
            throw new InvalidArgumentException('Record is soft deleted. Restore it first.');
        }
        $this->check_protected($cfg, $row, $id, 'edited');
        $data = $this->clean_input($cfg, $args, true);
        if (array_key_exists('status', $data) && $data['status'] === null) {
            unset($data['status']);
        }
        if (empty($data)) {
            throw new InvalidArgumentException('No fields to update');
        }
        if ($master === 'permissions') {
            if (!array_key_exists('can_access', $data) || count($data) > 1) {
                throw new InvalidArgumentException('Send only id and can_access. Role and module cannot be changed.');
            }
            $data = array('can_access' => isset($data['can_access']) ? $data['can_access'] : $row['can_access']);
        }
        $check = array_merge($row, $data);
        // Older tasks without both stay editable; an update may not clear the last one.
        if (($master === 'tasks' || $master === 'my_works')
            && (array_key_exists('project_id', $data) || array_key_exists('client_id', $data))
            && empty($check['project_id']) && empty($check['client_id'])) {
            throw new InvalidArgumentException('A task needs a Client or a Project.');
        }
        $this->check_unique($cfg, $check, $id);
        $this->check_refs($data);
        $this->check_status_code($cfg, $data);
        if (($master === 'tasks' || $master === 'my_works') && array_key_exists('project_id', $data) && empty($data['project_id'])) {
            $data['project_id'] = 0;
        }
        if (($master === 'tasks' || $master === 'my_works') && array_key_exists('status', $data)) {
            // A finished task keeps its first completion date.
            if (!$this->is_closed_status($data['status'])) {
                $data['completed_at'] = null;
            } elseif (empty($row['completed_at'])) {
                $data['completed_at'] = date('Y-m-d H:i:s');
            }
        }
        if ($master === 'my_works') {
            $data = $this->second_brain_priority($data, $row);
        }
        if ($this->db->field_exists('updated_at', $cfg['table'])) {
            $data['updated_at'] = date('Y-m-d H:i:s');
        }
        $this->db->where('id', $id)->update($cfg['table'], $data);
        if (($master === 'tasks' || $master === 'my_works') && array_key_exists('assigned_to', $data)
            && (int) $data['assigned_to'] !== (int) $row['assigned_to']) {
            $this->sync_assignee($id, (int) $row['assigned_to'], (int) $data['assigned_to']);
        }
        if ($master === 'tasks' || $master === 'my_works') {
            $this->log_task_change($id, $row, $data);
        }
        $this->act($master, 'updated', $id, 'Updated via MCP: ' . implode(', ', array_keys($data)), $row, $data);
        return $this->do_get($cfg, array('id' => $id));
    }

    private function add_task_note($cfg, $data)
    {
        $this->check_refs($data);
        $note = mb_substr(trim(strip_tags($data['note'])), 0, 5000);
        if ($note === '') {
            throw new InvalidArgumentException('note cannot be empty');
        }
        if (isset($data['spent_hours']) && ($data['spent_hours'] <= 0 || $data['spent_hours'] > 9999.99)) {
            throw new InvalidArgumentException('spent_hours must be more than 0 and up to 9999.99');
        }
        $this->load->model('Task_model');
        $id = $this->Task_model->log_activity((int) $data['task_id'], $this->actor_id(), 'commented', null, array('detail' => $note, 'comment' => mb_substr($note, 0, 2000)));
        if ($id < 1) {
            throw new InvalidArgumentException('Task history table is not available');
        }
        if (!empty($data['spent_hours']) && $data['spent_hours'] > 0 && $data['spent_hours'] <= 9999.99) {
            $this->load->helper('history_spent');
            history_spent_save('tasks', $id, round($data['spent_hours'], 2), (int) $data['task_id']);
        }
        $this->act('tasks', 'note', (int) $data['task_id'], 'History note added via MCP: ' . mb_substr($note, 0, 200));
        return $this->do_get($cfg, array('id' => $id));
    }

    private function is_closed_status($status)
    {
        $this->load->helper('my_works_status');
        return my_works_status_is_closed($status);
    }

    /** All assignees of each task, so co-assignees are visible to the client. */
    private function add_assignee_names($rows)
    {
        if (empty($rows) || !$this->db->table_exists('task_assignees')) {
            return $rows;
        }
        $this->load->helper('multi_assignee');
        $names_map = multi_assignees_names_map('task_assignees', 'task_id', array_column($rows, 'id'));
        foreach ($rows as $index => $row) {
            $task_id = (int) $row['id'];
            $rows[$index]['assignees'] = isset($names_map[$task_id]) ? $names_map[$task_id] : array();
        }
        return $rows;
    }

    /** The task screens read task_assignees too, so it follows assigned_to. Other assignees stay. */
    private function sync_assignee($task_id, $old_user_id, $new_user_id)
    {
        if (!$this->db->table_exists('task_assignees')) {
            return;
        }
        if ($old_user_id > 0) {
            $this->db->where('task_id', $task_id)->where('user_id', $old_user_id)->delete('task_assignees');
        }
        if ($new_user_id > 0 && !$this->db->where('task_id', $task_id)->where('user_id', $new_user_id)->count_all_results('task_assignees')) {
            $this->db->insert('task_assignees', array('task_id' => $task_id, 'user_id' => $new_user_id, 'created_at' => date('Y-m-d H:i:s')));
        }
    }

    /** Same rule as the Second Brain form: urgent / important decide the priority. */
    private function second_brain_priority($data, $row)
    {
        if (!array_key_exists('is_urgent', $data) && !array_key_exists('is_important', $data)) {
            return $data;
        }
        $urgent = array_key_exists('is_urgent', $data) ? (int) $data['is_urgent'] : (isset($row['is_urgent']) ? (int) $row['is_urgent'] : 0);
        $important = array_key_exists('is_important', $data) ? (int) $data['is_important'] : (isset($row['is_important']) ? (int) $row['is_important'] : 0);
        $data['priority'] = $urgent === 1 ? 'urgent' : ($important === 1 ? 'high' : 'medium');
        return $data;
    }

    private function add_spent_hours($rows)
    {
        if (empty($rows) || !$this->db->table_exists('history_spent_hours')) {
            return $rows;
        }
        $hours = array();
        $found = $this->db->where('module', 'tasks')->where_in('activity_id', array_column($rows, 'id'))->get('history_spent_hours')->result_array();
        foreach ($found as $item) {
            $hours[$item['activity_id']] = $item['hours'];
        }
        foreach ($rows as $index => $row) {
            $rows[$index]['spent_hours'] = isset($hours[$row['id']]) ? $hours[$row['id']] : null;
        }
        return $rows;
    }

    private function check_role_access($data)
    {
        if ((int) $data['role_id'] === 1) {
            throw new InvalidArgumentException('Super Admin access cannot be changed.');
        }
        if (!$this->db->where('id', (int) $data['role_id'])->count_all_results('roles')) {
            throw new InvalidArgumentException('Role not found');
        }
        $data['module'] = strtolower(trim($data['module']));
        if (!preg_match('/^[a-z0-9_]+$/', $data['module'])) {
            throw new InvalidArgumentException('module must be a module key like tasks or leave_requests');
        }
        if (in_array($data['module'], array('superadmin', 'permissions', 'mcp', 'admin', 'settings', 'system_settings', 'db', 'db_admin', 'migrate'), true)) {
            throw new InvalidArgumentException('Admin modules cannot be granted through MCP. Use the Permission Manager screen.');
        }
        if (!$this->db->where('module', $data['module'])->count_all_results('permissions')) {
            throw new InvalidArgumentException('Unknown module: ' . $data['module'] . '. Use a module key that already exists in permissions_list.');
        }
        return $data;
    }

    private function check_protected($cfg, $row, $id, $verb)
    {
        if (!empty($cfg['protected_ids']) && in_array($id, $cfg['protected_ids'], true)) {
            throw new InvalidArgumentException('This record is protected and cannot be ' . $verb . '.');
        }
        if (!empty($cfg['protected_where'])) {
            foreach ($cfg['protected_where'] as $column => $value) {
                if ((string) $row[$column] === (string) $value) {
                    throw new InvalidArgumentException('This record is protected (' . $column . ' = ' . $value . ') and cannot be ' . $verb . '.');
                }
            }
        }
    }

    private function log_task_change($id, $old, $data)
    {
        $this->load->model('Task_model');
        $actor = $this->actor_id();
        if (isset($data['status']) && (string) $data['status'] !== (string) $old['status']) {
            $this->Task_model->log_activity($id, $actor, 'status_changed', $old['status'], $data['status']);
        }
        if (array_key_exists('assigned_to', $data) && (string) $data['assigned_to'] !== (string) $old['assigned_to']) {
            $this->Task_model->log_activity($id, $actor, 'assigned', $old['assigned_to'], $data['assigned_to']);
        }
        $other = array_diff(array_keys($data), array('status', 'assigned_to', 'completed_at', 'updated_at'));
        if (!empty($other)) {
            $this->Task_model->log_activity($id, $actor, 'updated', null, implode(', ', $other));
        }
    }

    private function do_soft_delete($master, $cfg, $args)
    {
        $id = isset($args['id']) ? (int) $args['id'] : 0;
        $row = $this->find_row($cfg, $id);
        $this->check_protected($cfg, $row, $id, 'deleted');
        if ($this->is_deleted($cfg, $row)) {
            throw new InvalidArgumentException('Already soft deleted');
        }
        if (!empty($cfg['dependents'])) {
            foreach ($cfg['dependents'] as $dep) {
                $this->db->where($dep[2], $id);
                if (!empty($dep[3])) {
                    $this->db->where($dep[3]);
                }
                $count = $this->db->count_all_results($dep[1]);
                if ($count > 0) {
                    throw new InvalidArgumentException('Cannot soft delete: ' . $count . ' ' . $dep[0] . ' still use this record.');
                }
            }
        }
        if ($master === 'roles') {
            $users = $this->db->where('role_id', $id)->count_all_results('users');
            if ($users > 0) {
                throw new InvalidArgumentException('Role is assigned to ' . $users . ' user(s). Move them first.');
            }
        }
        $update = array($cfg['soft']['col'] => $cfg['soft']['deleted']);
        if (!empty($cfg['soft']['deleted_at']) && $this->db->field_exists('deleted_at', $cfg['table'])) {
            $update['deleted_at'] = date('Y-m-d H:i:s');
        }
        if ($this->db->field_exists('updated_at', $cfg['table'])) {
            $update['updated_at'] = date('Y-m-d H:i:s');
        }
        $this->db->where('id', $id)->update($cfg['table'], $update);
        $this->act($master, 'soft_deleted', $id, 'Soft deleted via MCP');
        return $this->do_get($cfg, array('id' => $id));
    }

    private function do_restore($master, $cfg, $args)
    {
        $id = isset($args['id']) ? (int) $args['id'] : 0;
        $row = $this->find_row($cfg, $id);
        if (!$this->is_deleted($cfg, $row)) {
            throw new InvalidArgumentException('Record is not deleted');
        }
        $this->check_unique($cfg, $row, $id);
        $update = array($cfg['soft']['col'] => $cfg['soft']['live']);
        if (!empty($cfg['soft']['deleted_at']) && $this->db->field_exists('deleted_at', $cfg['table'])) {
            $update['deleted_at'] = null;
        }
        if ($this->db->field_exists('updated_at', $cfg['table'])) {
            $update['updated_at'] = date('Y-m-d H:i:s');
        }
        $this->db->where('id', $id)->update($cfg['table'], $update);
        $this->act($master, 'restored', $id, 'Restored via MCP');
        return $this->do_get($cfg, array('id' => $id));
    }

    /** Activity Log entry for a write. Actor is empty, so the token and IP go in the text (IP is also stored by the logger). */
    /** Same activity_log row the app screens write (entity = master name, actor = real user), with before/after values. */
    private function act($master, $action, $id, $text, $old = null, $new = null)
    {
        $actor = $this->audit_user ? (int) $this->audit_user : $this->actor_id();
        $info = array('description' => $text . ' | ' . $this->token_scope . ' token ' . $this->token_id);
        $fields = array();
        if (is_array($new)) {
            foreach ($new as $field => $value) {
                $before = (is_array($old) && isset($old[$field])) ? $old[$field] : null;
                if ($field !== 'updated_at' && (string) $before !== (string) $value) {
                    $fields[$field] = array('before' => $before, 'after' => $value);
                }
            }
        }
        if (!empty($fields)) {
            $info['changes'] = array('fields' => $fields);
        }
        $this->db->insert('activity_log', array(
            'actor_id' => $actor > 0 ? $actor : null,
            'entity_type' => (string) $master,
            'entity_id' => $id ? (int) $id : null,
            'action' => (string) $action,
            'changes' => json_encode($info),
            'ip_address' => (string) $this->input->server('REMOTE_ADDR'),
            'user_agent' => mb_substr((string) $this->input->server('HTTP_USER_AGENT'), 0, 255),
            'created_at' => date('Y-m-d H:i:s'),
        ));
    }

    /** The table comes from database/mcp_audit_log.sql (or migration 030). It is not created while a request runs. */
    private function audit_table_ready()
    {
        static $ready = null;
        if ($ready === null) {
            $ready = $this->db->table_exists('mcp_audit_log');
            if (!$ready) {
                log_message('error', 'Mcp_master: table mcp_audit_log is missing. Run database/mcp_audit_log.sql');
            }
        }
        return $ready;
    }

    /** Short copy of the arguments for the log: long values cut, nothing else removed (hidden columns cannot be sent anyway). */
    private function audit_args($args)
    {
        if (empty($args) || !is_array($args)) {
            return null;
        }
        $short = array();
        foreach ($args as $key => $value) {
            if (is_scalar($value) || $value === null) {
                $short[$key] = is_string($value) ? mb_substr($value, 0, 200) : $value;
            } else {
                $short[$key] = mb_substr(json_encode($value, JSON_UNESCAPED_UNICODE), 0, 200);
            }
        }
        return mb_substr(json_encode($short, JSON_UNESCAPED_UNICODE), 0, 2000);
    }

    /** Create and update log only the field names (values can hold personal data); other calls log the values. */
    private function audit_arguments_text()
    {
        if (!isset($this->audit['args'])) {
            return null;
        }
        if (isset($this->audit['action']) && in_array($this->audit['action'], array('create', 'update', 'list'), true)) {
            return mb_substr(json_encode(array('fields' => array_keys((array) $this->audit['args']))), 0, 2000);
        }
        return $this->audit_args($this->audit['args']);
    }

    /** Delete audit rows older than the retention (setting mcp_audit_retention_days, default 90). Runs on about 1 request in 100. */
    private function purge_audit()
    {
        if (mt_rand(1, 100) !== 1) {
            return;
        }
        $days = (int) $this->settings->get_setting('mcp_audit_retention_days', 90);
        if ($days < 1) {
            $days = 90;
        }
        $this->db->where('created_at <', date('Y-m-d H:i:s', time() - $days * 86400))->delete('mcp_audit_log');
    }

    /** One row per request (ping excluded). A logging error never breaks the response. */
    private function write_audit($data, $status)
    {
        if (isset($this->audit['rpc']) && $this->audit['rpc'] === 'ping') {
            return;
        }
        try {
            if (!$this->audit_table_ready()) {
                return;
            }
            $message = null;
            $ok = ($status < 400);
            if (isset($data['error']['message'])) {
                $ok = false;
                $message = (string) $data['error']['message'];
            } elseif (isset($data['error']) && is_string($data['error'])) {
                $ok = false;
                $message = $data['error'];
            } elseif (!empty($data['result']['isError'])) {
                $ok = false;
                $message = isset($data['result']['content'][0]['text']) ? (string) $data['result']['content'][0]['text'] : 'Tool error';
            }
            $agent = (string) $this->input->server('HTTP_USER_AGENT');
            $this->db->insert('mcp_audit_log', array(
                'created_at' => date('Y-m-d H:i:s'),
                'ip_address' => $this->input->ip_address(),
                'user_agent' => mb_substr($agent, 0, 255),
                'token_scope' => $this->token_scope,
                'token_id' => $this->token_id !== '' ? $this->token_id : null,
                'rpc_method' => isset($this->audit['rpc']) ? mb_substr($this->audit['rpc'], 0, 40) : null,
                'tool' => isset($this->audit['tool']) ? mb_substr($this->audit['tool'], 0, 80) : null,
                'module' => isset($this->audit['module']) ? $this->audit['module'] : null,
                'action' => isset($this->audit['action']) ? $this->audit['action'] : null,
                'record_id' => isset($this->audit['record']) ? $this->audit['record'] : null,
                'success' => $ok ? 1 : 0,
                'http_status' => $status,
                'message' => $message !== null ? mb_substr($message, 0, 255) : null,
                'arguments' => $this->audit_arguments_text(),
                'duration_ms' => $this->started ? (int) round((microtime(true) - $this->started) * 1000) : null,
                'user_id' => $this->audit_user,
                'client_id' => $this->audit_client,
            ));
            $this->purge_audit();
        } catch (Exception $e) {
            log_message('error', 'Mcp_master audit: ' . $e->getMessage());
        }
    }

    /** Request body (CodeIgniter keeps it; php://input can be read only once on some servers). Over the limit gives ''. */
    private function read_body($max)
    {
        $body = (string) $this->input->raw_input_stream;
        return strlen($body) > $max ? '' : $body;
    }

    private function send_json($data, $status = 200)
    {
        $this->write_audit($data, $status);
        $this->output
            ->set_status_header($status)
            ->set_header('Cache-Control: no-store')
            ->set_header('X-Content-Type-Options: nosniff')
            ->set_content_type('application/json', 'utf-8')
            ->set_output(json_encode($data, JSON_UNESCAPED_UNICODE));
    }
}
