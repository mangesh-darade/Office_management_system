<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * OAuth 2.1 for the Master MCP endpoint (authorization code + PKCE S256, refresh rotation,
 * dynamic client registration). Lets claude.ai connect with a normal app login instead of a static key.
 *
 *   GET  .well-known/oauth-protected-resource   resource metadata (RFC 9728)
 *   GET  .well-known/oauth-authorization-server server metadata (RFC 8414)
 *   POST oauth/register                         dynamic client registration (RFC 7591)
 *   GET/POST oauth/authorize                    login + consent screen (needs the app session)
 *   POST oauth/token                            code and refresh_token grants
 *   POST oauth/revoke                           token revocation (RFC 7009)
 */
class Mcp_oauth extends CI_Controller
{
    const ACCESS_TTL = 3600;
    const REFRESH_TTL = 2592000;
    const CODE_TTL = 300;
    const MAX_CLIENTS = 200;

    private $scopes = array('mcp:read', 'mcp:write');

    public function __construct()
    {
        parent::__construct();
        $this->load->database();
        $this->load->helper(array('url', 'form', 'permission', 'view_output', 'activity', 'mcp'));
        $this->load->library('session');
        $this->load->model('Setting_model', 'settings');
    }

    // ---------------------------------------------------------------- metadata

    private function issuer()
    {
        return rtrim(mcp_public_url(''), '/');
    }

    public function resource_metadata()
    {
        $this->send_json(array(
            'resource' => mcp_public_url('api/mcp'),
            'authorization_servers' => array($this->issuer()),
            'scopes_supported' => $this->scopes,
            'bearer_methods_supported' => array('header'),
            'resource_name' => 'Office Management System master MCP',
        ), 200, true);
    }

    public function server_metadata()
    {
        $this->send_json(array(
            'issuer' => $this->issuer(),
            'authorization_endpoint' => mcp_public_url('oauth/authorize'),
            'token_endpoint' => mcp_public_url('oauth/token'),
            'registration_endpoint' => mcp_public_url('oauth/register'),
            'revocation_endpoint' => mcp_public_url('oauth/revoke'),
            'scopes_supported' => $this->scopes,
            'response_types_supported' => array('code'),
            'grant_types_supported' => array('authorization_code', 'refresh_token'),
            'code_challenge_methods_supported' => array('S256'),
            'token_endpoint_auth_methods_supported' => array('none', 'client_secret_post', 'client_secret_basic'),
            'authorization_response_iss_parameter_supported' => true,
        ), 200, true);
    }

    // ---------------------------------------------------------------- registration

    public function register()
    {
        if ($this->input->method() === 'options') {
            $this->send_json(array(), 204);
            return;
        }
        if ($this->input->method() !== 'post') {
            $this->send_json(array('error' => 'invalid_request'), 405);
            return;
        }
        if (!$this->secure_request()) {
            $this->send_json(array('error' => 'invalid_request', 'error_description' => 'HTTPS required'), 400);
            return;
        }
        if ($this->limit_hit('register', 60, 3600)) {
            $this->send_json(array('error' => 'temporarily_unavailable', 'error_description' => 'Too many registrations'), 429);
            return;
        }
        $this->limit_count('register', 3600);
        if ((int) $this->input->server('CONTENT_LENGTH') > 20000) {
            $this->send_json(array('error' => 'invalid_client_metadata'), 413);
            return;
        }
        $body = json_decode((string) $this->read_body(20000), true);
        if (!is_array($body)) {
            $this->send_json(array('error' => 'invalid_client_metadata', 'error_description' => 'JSON body required'), 400);
            return;
        }
        $uris = isset($body['redirect_uris']) ? $body['redirect_uris'] : null;
        if (!is_array($uris) || count($uris) < 1 || count($uris) > 5) {
            $this->send_json(array('error' => 'invalid_redirect_uri', 'error_description' => '1 to 5 redirect_uris required'), 400);
            return;
        }
        $clean_uris = array();
        foreach ($uris as $uri) {
            if (!is_string($uri) || !$this->valid_redirect_uri($uri)) {
                $this->send_json(array('error' => 'invalid_redirect_uri', 'error_description' => 'Use https (or http on localhost), no fragment'), 400);
                return;
            }
            if (!$this->redirect_host_allowed($uri)) {
                $this->send_json(array('error' => 'invalid_redirect_uri', 'error_description' => 'Redirect address host is not allowed'), 400);
                return;
            }
            $clean_uris[] = $uri;
        }
        $method = isset($body['token_endpoint_auth_method']) ? (string) $body['token_endpoint_auth_method'] : 'none';
        if (!in_array($method, array('none', 'client_secret_post', 'client_secret_basic'), true)) {
            $this->send_json(array('error' => 'invalid_client_metadata', 'error_description' => 'Unsupported token_endpoint_auth_method'), 400);
            return;
        }
        $name = isset($body['client_name']) && is_string($body['client_name']) ? trim(strip_tags($body['client_name'])) : '';
        $name = mb_substr($name !== '' ? $name : 'MCP client', 0, 120);

        $this->purge_unused_clients(true);
        $unused = (int) $this->db->query('SELECT COUNT(*) AS n FROM oauth_clients c LEFT JOIN oauth_tokens t ON t.client_id = c.client_id WHERE t.id IS NULL')->row()->n;
        if ($unused >= self::MAX_CLIENTS) {
            $this->send_json(array('error' => 'temporarily_unavailable', 'error_description' => 'Client limit reached'), 503);
            return;
        }
        $client_id = 'mcp_' . bin2hex(random_bytes(16));
        $secret = null;
        $secret_hash = null;
        if ($method !== 'none') {
            $secret = bin2hex(random_bytes(32));
            $secret_hash = hash('sha256', $secret);
        }
        $this->db->insert('oauth_clients', array(
            'client_id' => $client_id,
            'client_secret_hash' => $secret_hash,
            'client_name' => $name,
            'redirect_uris' => json_encode($clean_uris),
            'created_at' => date('Y-m-d H:i:s'),
            'created_ip' => $this->input->ip_address(),
        ));
        $out = array(
            'client_id' => $client_id,
            'client_id_issued_at' => time(),
            'client_name' => $name,
            'redirect_uris' => $clean_uris,
            'grant_types' => array('authorization_code', 'refresh_token'),
            'response_types' => array('code'),
            'token_endpoint_auth_method' => $method,
        );
        if ($secret !== null) {
            $out['client_secret'] = $secret;
            $out['client_secret_expires_at'] = 0;
        }
        $this->send_json($out, 201);
    }

    /** Only these hosts may receive login codes (setting mcp_oauth_redirect_hosts, default claude.ai and claude.com). Localhost only in development. */
    private function redirect_host_allowed($uri)
    {
        $host = strtolower((string) parse_url($uri, PHP_URL_HOST));
        if (ENVIRONMENT === 'development' && in_array($host, array('localhost', '127.0.0.1', '[::1]'), true)) {
            return true;
        }
        $list = (string) $this->settings->get_setting('mcp_oauth_redirect_hosts', 'claude.ai,claude.com');
        $hosts = array_filter(array_map('trim', explode(',', strtolower($list))));
        return in_array($host, $hosts);
    }

    private function valid_redirect_uri($uri)
    {
        if (strlen($uri) > 500 || strpos($uri, '#') !== false) {
            return false;
        }
        $parts = parse_url($uri);
        if ($parts === false || empty($parts['scheme']) || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }
        $scheme = strtolower($parts['scheme']);
        $host = strtolower($parts['host']);
        if ($scheme === 'https') {
            return true;
        }
        return $scheme === 'http' && in_array($host, array('localhost', '127.0.0.1', '[::1]'));
    }

    /** Clients that never got a token and are older than 1 day are removed. */
    private function purge_unused_clients($always = false)
    {
        if (!$always && mt_rand(1, 20) !== 1) {
            return;
        }
        $old = date('Y-m-d H:i:s', time() - 86400);
        $this->db->query('DELETE c FROM oauth_clients c LEFT JOIN oauth_tokens t ON t.client_id = c.client_id WHERE c.created_at < ? AND t.id IS NULL', array($old));
    }

    // ---------------------------------------------------------------- authorize

    public function authorize()
    {
        $this->output->set_header('X-Frame-Options: DENY');
        $this->output->set_header("Content-Security-Policy: frame-ancestors 'none'");
        $this->output->set_header('Cache-Control: no-store');

        if ($this->input->method() === 'post') {
            $this->authorize_decision();
            return;
        }

        $client = $this->find_client((string) $this->input->get('client_id'));
        $redirect_uri = (string) $this->input->get('redirect_uri');
        // Until client and redirect_uri are proven good, never redirect: show the error here.
        if (!$client || !in_array($redirect_uri, json_decode($client->redirect_uris, true), true)) {
            $this->error_page('This connection request is not valid (unknown app or redirect address).');
            return;
        }
        $state = (string) $this->input->get('state');
        if ($this->input->get('response_type') !== 'code') {
            $this->redirect_error($redirect_uri, 'unsupported_response_type', $state);
            return;
        }
        $challenge = (string) $this->input->get('code_challenge');
        if ($this->input->get('code_challenge_method') !== 'S256' || !preg_match('/^[A-Za-z0-9_-]{43}$/', $challenge)) {
            $this->redirect_error($redirect_uri, 'invalid_request', $state, 'PKCE S256 code_challenge required');
            return;
        }
        $requested = preg_split('/\s+/', trim((string) $this->input->get('scope')), -1, PREG_SPLIT_NO_EMPTY);
        if (empty($requested)) {
            $requested = array('mcp:read');
        }
        foreach ($requested as $one) {
            if (!in_array($one, $this->scopes, true)) {
                $this->redirect_error($redirect_uri, 'invalid_scope', $state);
                return;
            }
        }
        $resource = (string) $this->input->get('resource');
        if ($resource !== '' && rtrim($resource, '/') !== rtrim(mcp_public_url('api/mcp'), '/')) {
            $this->redirect_error($redirect_uri, 'invalid_target', $state);
            return;
        }

        $user_id = (int) $this->session->userdata('user_id');
        if ($user_id < 1) {
            // After login the app returns to this same address (see AuthHook).
            $this->session->set_userdata('redirect_url', mcp_public_url('oauth/authorize') . '?' . $this->input->server('QUERY_STRING'));
            redirect('auth/login');
            return;
        }
        if (!has_module_access('mcp')) {
            $this->error_page('Your role does not have the Master MCP permission. Ask a Super Admin.');
            return;
        }
        $is_admin = ((int) $this->session->userdata('role_id') === 1);
        $granted = array('mcp:read');
        $downgraded = false;
        if (in_array('mcp:write', $requested, true)) {
            if ($is_admin) {
                $granted = array('mcp:read', 'mcp:write');
            } else {
                $downgraded = true;
            }
        }

        $nonce = bin2hex(random_bytes(16));
        $this->session->set_userdata('mcp_oauth_req', array(
            'nonce' => $nonce,
            'client_id' => $client->client_id,
            'redirect_uri' => $redirect_uri,
            'state' => $state,
            'challenge' => $challenge,
            'scope' => implode(' ', $granted),
            'resource' => $resource,
            'user_id' => $user_id,
            'expires' => time() + 600,
        ));
        $host = parse_url($redirect_uri, PHP_URL_HOST);
        $this->load->view('mcp_settings/oauth_consent', array(
            'client_name' => $client->client_name,
            'redirect_host' => $host,
            'redirect_uri' => $redirect_uri,
            'client_id' => $client->client_id,
            'granted' => $granted,
            'downgraded' => $downgraded,
            'nonce' => $nonce,
            'user_name' => (string) $this->session->userdata('email'),
        ));
    }

    private function authorize_decision()
    {
        $req = $this->session->userdata('mcp_oauth_req');
        $this->session->unset_userdata('mcp_oauth_req');
        $user_id = (int) $this->session->userdata('user_id');
        if (!is_array($req) || $user_id < 1 || (int) $req['user_id'] !== $user_id || $req['expires'] < time()
            || !hash_equals((string) $req['nonce'], (string) $this->input->post('nonce'))) {
            $this->error_page('This request expired. Start the connection again from the app.');
            return;
        }
        if (!has_module_access('mcp')) {
            $this->error_page('Your role does not have the Master MCP permission.');
            return;
        }
        if ($this->input->post('decision') !== 'allow') {
            $this->redirect_error($req['redirect_uri'], 'access_denied', $req['state']);
            return;
        }
        // Write scope only for Super Admin, checked again here.
        $scope = $req['scope'];
        if (strpos($scope, 'mcp:write') !== false && (int) $this->session->userdata('role_id') !== 1) {
            $scope = 'mcp:read';
        }
        $code = bin2hex(random_bytes(32));
        $this->db->insert('oauth_codes', array(
            'code_hash' => hash('sha256', $code),
            'client_id' => $req['client_id'],
            'user_id' => $user_id,
            'scope' => $scope,
            'redirect_uri' => $req['redirect_uri'],
            'code_challenge' => $req['challenge'],
            'resource' => $req['resource'] !== '' ? $req['resource'] : null,
            'expires_at' => date('Y-m-d H:i:s', time() + self::CODE_TTL),
            'used' => 0,
            'created_at' => date('Y-m-d H:i:s'),
        ));
        log_activity('mcp_oauth', 'authorized', null, 'App ' . $req['client_id'] . ' allowed for user ' . $user_id . ' (' . $scope . ')');
        $this->redirect_to($req['redirect_uri'], array('code' => $code, 'state' => $req['state'], 'iss' => $this->issuer()));
    }

    private function redirect_error($redirect_uri, $error, $state, $description = '')
    {
        $params = array('error' => $error, 'iss' => $this->issuer());
        if ($description !== '') {
            $params['error_description'] = $description;
        }
        if ($state !== '') {
            $params['state'] = $state;
        }
        $this->redirect_to($redirect_uri, $params);
    }

    private function redirect_to($redirect_uri, $params)
    {
        $clean = array();
        foreach ($params as $key => $value) {
            if ($value !== '' && $value !== null) {
                $clean[$key] = $value;
            }
        }
        $sep = (strpos($redirect_uri, '?') === false) ? '?' : '&';
        redirect($redirect_uri . $sep . http_build_query($clean), 'location', 302);
    }

    private function error_page($message)
    {
        $this->output->set_status_header(400);
        $this->load->view('mcp_settings/oauth_consent', array('error_message' => $message));
    }

    // ---------------------------------------------------------------- token

    public function token()
    {
        if ($this->input->method() === 'options') {
            $this->send_json(array(), 204);
            return;
        }
        if ($this->input->method() !== 'post') {
            $this->send_json(array('error' => 'invalid_request'), 405);
            return;
        }
        if (!$this->secure_request()) {
            $this->send_json(array('error' => 'invalid_request', 'error_description' => 'HTTPS required'), 400);
            return;
        }
        if ($this->limit_hit('token', 20, 900)) {
            $this->send_json(array('error' => 'temporarily_unavailable'), 429);
            return;
        }

        $client = $this->authenticate_client();
        if (!$client) {
            $this->limit_count('token', 900);
            $this->send_json(array('error' => 'invalid_client'), 401);
            return;
        }
        $grant = (string) $this->input->post('grant_type');
        if ($grant === 'authorization_code') {
            $out = $this->grant_code($client);
        } elseif ($grant === 'refresh_token') {
            $out = $this->grant_refresh($client);
        } else {
            $out = array('error' => 'unsupported_grant_type');
        }
        if (isset($out['error'])) {
            $this->limit_count('token', 900);
            $this->send_json($out, 400);
            return;
        }
        $this->send_json($out, 200);
    }

    /** Public clients send only client_id; confidential clients also send the secret (body or Basic). */
    private function authenticate_client()
    {
        $client_id = (string) $this->input->post('client_id');
        $secret = (string) $this->input->post('client_secret');
        $basic = (string) $this->input->server('PHP_AUTH_USER');
        if ($basic !== '') {
            $client_id = $basic;
            $secret = (string) $this->input->server('PHP_AUTH_PW');
        }
        $client = $this->find_client($client_id);
        if (!$client) {
            return null;
        }
        if ($client->client_secret_hash !== null && $client->client_secret_hash !== '') {
            if ($secret === '' || !hash_equals($client->client_secret_hash, hash('sha256', $secret))) {
                return null;
            }
        }
        return $client;
    }

    private function grant_code($client)
    {
        $code = (string) $this->input->post('code');
        $verifier = (string) $this->input->post('code_verifier');
        $redirect_uri = (string) $this->input->post('redirect_uri');
        if ($code === '' || !preg_match('/^[A-Za-z0-9._~-]{43,128}$/', $verifier)) {
            return array('error' => 'invalid_request');
        }
        $row = $this->db->get_where('oauth_codes', array('code_hash' => hash('sha256', $code)))->row();
        if (!$row || $row->client_id !== $client->client_id) {
            return array('error' => 'invalid_grant');
        }
        // A code that was already exchanged is used again: it leaked, kill everything issued to this user and app.
        if ((int) $row->used === 1) {
            $this->revoke_family($row->user_id, $row->client_id);
            return array('error' => 'invalid_grant');
        }
        // Check everything first, so a wrong guess does not burn the real owner's code.
        if (strtotime($row->expires_at) < time() || $row->redirect_uri !== $redirect_uri) {
            return array('error' => 'invalid_grant');
        }
        $expected = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        if (!hash_equals($row->code_challenge, $expected)) {
            return array('error' => 'invalid_grant');
        }
        $this->db->where('id', (int) $row->id)->where('used', 0)->update('oauth_codes', array('used' => 1));
        if ($this->db->affected_rows() !== 1) {
            $this->revoke_family($row->user_id, $row->client_id);
            return array('error' => 'invalid_grant');
        }
        $resource = (string) $this->input->post('resource');
        if ($resource !== '' && rtrim($resource, '/') !== rtrim(mcp_public_url('api/mcp'), '/')) {
            return array('error' => 'invalid_target');
        }
        if (!$this->user_is_active((int) $row->user_id)) {
            return array('error' => 'invalid_grant');
        }
        return $this->issue_tokens($client->client_id, (int) $row->user_id, $row->scope);
    }

    private function grant_refresh($client)
    {
        $refresh = (string) $this->input->post('refresh_token');
        if ($refresh === '') {
            return array('error' => 'invalid_request');
        }
        $row = $this->db->get_where('oauth_tokens', array('refresh_hash' => hash('sha256', $refresh)))->row();
        if (!$row || $row->client_id !== $client->client_id) {
            return array('error' => 'invalid_grant');
        }
        // Rotate: the old refresh token works once. Reuse of a used one means it was stolen.
        $this->db->where('id', (int) $row->id)->where('revoked', 0)->update('oauth_tokens', array('revoked' => 1));
        if ($this->db->affected_rows() !== 1) {
            $this->revoke_family($row->user_id, $row->client_id);
            return array('error' => 'invalid_grant');
        }
        if (strtotime($row->refresh_expires_at) < time() || !$this->user_is_active((int) $row->user_id)) {
            return array('error' => 'invalid_grant');
        }
        return $this->issue_tokens($client->client_id, (int) $row->user_id, $row->scope);
    }

    private function issue_tokens($client_id, $user_id, $scope)
    {
        $access = bin2hex(random_bytes(32));
        $refresh = bin2hex(random_bytes(32));
        $now = time();
        $this->db->insert('oauth_tokens', array(
            'access_hash' => hash('sha256', $access),
            'refresh_hash' => hash('sha256', $refresh),
            'client_id' => $client_id,
            'user_id' => $user_id,
            'scope' => $scope,
            'access_expires_at' => date('Y-m-d H:i:s', $now + self::ACCESS_TTL),
            'refresh_expires_at' => date('Y-m-d H:i:s', $now + self::REFRESH_TTL),
            'revoked' => 0,
            'created_at' => date('Y-m-d H:i:s', $now),
            'created_ip' => $this->input->ip_address(),
        ));
        $this->purge_old_rows();
        return array(
            'access_token' => $access,
            'token_type' => 'Bearer',
            'expires_in' => self::ACCESS_TTL,
            'refresh_token' => $refresh,
            'scope' => $scope,
        );
    }

    private function revoke_family($user_id, $client_id)
    {
        $this->db->where('user_id', (int) $user_id)->where('client_id', $client_id)->update('oauth_tokens', array('revoked' => 1));
        log_activity('mcp_oauth', 'family_revoked', null, 'Reuse detected: tokens of user ' . (int) $user_id . ' for app ' . $client_id . ' revoked');
    }

    private function user_is_active($user_id)
    {
        return $this->db->where('id', $user_id)->where('status', 'active')->count_all_results('users') > 0;
    }

    /** Old codes and expired or revoked tokens are deleted (about 1 token in 50). */
    private function purge_old_rows()
    {
        if (mt_rand(1, 50) !== 1) {
            return;
        }
        $this->db->where('expires_at <', date('Y-m-d H:i:s', time() - 86400))->delete('oauth_codes');
        $this->db->where('refresh_expires_at <', date('Y-m-d H:i:s', time() - 86400))->delete('oauth_tokens');
    }

    // ---------------------------------------------------------------- revoke

    public function revoke()
    {
        if ($this->input->method() === 'options') {
            $this->send_json(array(), 204);
            return;
        }
        if ($this->input->method() !== 'post') {
            $this->send_json(array('error' => 'invalid_request'), 405);
            return;
        }
        if (!$this->secure_request()) {
            $this->send_json(array('error' => 'invalid_request'), 400);
            return;
        }
        if ($this->limit_hit('revoke', 30, 900)) {
            $this->send_json(array('error' => 'temporarily_unavailable'), 429);
            return;
        }
        $client = $this->authenticate_client();
        if (!$client) {
            $this->limit_count('revoke', 900);
            $this->send_json(array('error' => 'invalid_client'), 401);
            return;
        }
        $token = (string) $this->input->post('token');
        if ($token !== '') {
            $hash = hash('sha256', $token);
            $this->db->group_start()->where('access_hash', $hash)->or_where('refresh_hash', $hash)->group_end()
                ->where('client_id', $client->client_id)->update('oauth_tokens', array('revoked' => 1));
        }
        $this->send_json(array(), 200);
    }

    // ---------------------------------------------------------------- helpers

    private function find_client($client_id)
    {
        if ($client_id === '' || strlen($client_id) > 64) {
            return null;
        }
        return $this->db->get_where('oauth_clients', array('client_id' => $client_id))->row();
    }

    private function secure_request()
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

    /** Small per-IP counter in a file (same idea as the MCP failed-token limit). */
    private function limit_file($name)
    {
        $who = $this->input->ip_address();
        return APPPATH . 'cache/oauth_' . $name . '_' . md5($who);
    }

    private function limit_hit($name, $max, $window)
    {
        $file = $this->limit_file($name);
        if (!is_file($file)) {
            return false;
        }
        $parts = explode('|', (string) file_get_contents($file));
        if (count($parts) !== 2 || (time() - (int) $parts[1]) > $window) {
            @unlink($file);
            return false;
        }
        return (int) $parts[0] >= $max;
    }

    private function limit_count($name, $window)
    {
        $handle = fopen($this->limit_file($name), 'c+');
        if (!$handle) {
            return;
        }
        flock($handle, LOCK_EX);
        $parts = explode('|', (string) stream_get_contents($handle));
        $count = 0;
        $first = time();
        if (count($parts) === 2 && (time() - (int) $parts[1]) <= $window) {
            $count = (int) $parts[0];
            $first = (int) $parts[1];
        }
        ftruncate($handle, 0);
        rewind($handle);
        fwrite($handle, ($count + 1) . '|' . $first);
        flock($handle, LOCK_UN);
        fclose($handle);
    }

    /** Request body (CodeIgniter keeps it; php://input can be read only once on some servers). Over the limit gives ''. */
    private function read_body($max)
    {
        $body = (string) $this->input->raw_input_stream;
        return strlen($body) > $max ? '' : $body;
    }

    private function send_json($data, $status = 200, $cors = false)
    {
        $this->output->set_status_header($status)
            ->set_content_type('application/json', 'utf-8')
            ->set_header('Cache-Control: no-store')
            ->set_header('Pragma: no-cache')
            ->set_header('X-Content-Type-Options: nosniff');
        if ($cors) {
            $this->output->set_header('Access-Control-Allow-Origin: *')
                ->set_header('Access-Control-Allow-Methods: GET, POST, OPTIONS')
                ->set_header('Access-Control-Allow-Headers: Content-Type, Authorization');
        }
        $this->output->set_output($status === 204 ? '' : json_encode(empty($data) ? new stdClass() : $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }
}
