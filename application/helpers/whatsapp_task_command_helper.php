<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/*
| WhatsApp task commands through the Reach API (API Integrations type Reach, or settings reach_api_key / reach_base_url).
| Cron (php index.php cron whatsapp_commands) reads each active user's WhatsApp thread:
|   "internal portal"                 -> replies with the user's open tasks
|   "<code> DONE <task id> <hours>"   -> marks the task completed (code = setting whatsapp_task_cmd_code)
*/

if (!function_exists('reach_api_call')) {
    function reach_api_call($method, $path, $body = null)
    {
        $CI =& get_instance();
        $CI->load->model('Setting_model');
        $integration = get_api_integration('reach');
        $key = ($integration && $integration->is_active) ? trim((string) $integration->account_id) : '';
        if ($key === '') {
            $key = trim((string) $CI->Setting_model->get_setting('reach_api_key', ''));
        }
        $base = rtrim((string) $CI->Setting_model->get_setting('reach_base_url', 'https://elintomreach.elintpos.in/index.php/api/v1'), '/');
        if ($key === '') {
            return null;
        }

        $ch = curl_init($base . $path);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 15);
        $headers = array('X-API-Key: ' . $key, 'Content-Type: application/json');
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
        }
        $response = curl_exec($ch);
        curl_close($ch);
        if ($response === false) {
            return null;
        }
        return json_decode($response, true);
    }
}

if (!function_exists('whatsapp_task_command_reply')) {
    function whatsapp_task_command_reply($phone, $text)
    {
        reach_api_call('POST', '/messages/send-text', array('to' => $phone, 'text' => $text));
    }
}

if (!function_exists('whatsapp_reach_poll_commands')) {
    function whatsapp_reach_poll_commands()
    {
        $CI =& get_instance();
        $CI->load->model('Setting_model');
        $integration = get_api_integration('reach');
        $has_key = $integration && $integration->is_active && trim((string) $integration->account_id) !== '';
        if (!$has_key && trim((string) $CI->Setting_model->get_setting('reach_api_key', '')) === '') {
            return 'Reach API key not set (API Integrations, WhatsApp (Reach API)).';
        }

        $users = $CI->db->where('status', 'active')->where('phone !=', '')->get('users')->result();
        $handled = 0;
        foreach ($users as $user) {
            $phone = '+' . normalize_whatsapp_phone($user->phone);
            $result = reach_api_call('GET', '/messages?phone=' . urlencode($phone) . '&limit=20');
            if (empty($result['data']['messages'])) {
                continue;
            }

            $setting_key = 'reach_cmd_last_id_' . (int) $user->id;
            $last_id = $CI->Setting_model->get_setting($setting_key, null);
            $new_last = (int) $last_id;
            foreach ($result['data']['messages'] as $msg) {
                if ($msg['direction'] !== 'inbound' || (int) $msg['id'] <= (int) $last_id) {
                    continue;
                }
                $new_last = max($new_last, (int) $msg['id']);
                // First run only remembers the latest message, old chats are not executed.
                if ($last_id !== null && $msg['type'] === 'text') {
                    whatsapp_task_command_handle($user, $phone, $msg['content']);
                    $handled++;
                }
            }
            if ($new_last > 0 && $new_last !== (int) $last_id) {
                $CI->Setting_model->set_setting($setting_key, (string) $new_last);
            }
        }
        return 'Messages handled: ' . $handled;
    }
}

if (!function_exists('whatsapp_task_command_handle')) {
    function whatsapp_task_command_handle($user, $phone, $body)
    {
        $CI =& get_instance();
        $body = trim((string) $body);
        if ($body === '') {
            return;
        }

        if (stripos($body, 'internal portal') !== false) {
            whatsapp_task_list_reply($phone, $user);
            return;
        }

        $CI->load->model('Setting_model');
        $code = trim((string) $CI->Setting_model->get_setting('whatsapp_task_cmd_code', ''));
        if ($code === '') {
            return;
        }

        $parts = preg_split('/\s+/', $body);
        if (count($parts) < 2 || !hash_equals($code, (string) $parts[0])) {
            return;
        }
        if (strtoupper($parts[1]) !== 'DONE') {
            return;
        }

        $task_id = isset($parts[2]) ? (int) $parts[2] : 0;
        $hours = isset($parts[3]) ? $parts[3] : '';
        if ($task_id <= 0) {
            whatsapp_task_command_reply($phone, 'Format: <code> DONE <task id> <hours>');
            return;
        }

        $task = $CI->db->where('id', $task_id)->get('tasks')->row();
        if (!$task || ((int) $task->assigned_to !== (int) $user->id && (int) $user->role_id !== 1)) {
            whatsapp_task_command_reply($phone, 'Task ' . $task_id . ' not found for you.');
            return;
        }
        if ($task->status === 'completed') {
            whatsapp_task_command_reply($phone, 'Task ' . $task_id . ' is already completed.');
            return;
        }

        $CI->load->helper('estimate_hours');
        $actual = actual_hours_require($hours);
        if ($actual === false) {
            whatsapp_task_command_reply($phone, 'Actual hours are required. Send: <code> DONE ' . $task_id . ' <hours>');
            return;
        }

        $CI->db->where('id', $task_id)->update('tasks', array('status' => 'completed', 'actual_hours' => $actual));
        $CI->load->model('Task_model');
        $CI->Task_model->log_activity($task_id, (int) $user->id, 'status_changed', array(
            'status' => (string) $task->status,
        ), array(
            'status' => 'completed',
        ));
        $CI->load->helper('activity');
        log_activity('tasks', 'status_changed', $task_id, 'Status: ' . $task->status . ' → completed (WhatsApp, user ' . $user->id . ')');

        whatsapp_task_command_reply($phone, 'Task ' . $task_id . ' (' . $task->title . ') marked completed, ' . $actual . ' hrs.');
    }
}

if (!function_exists('whatsapp_task_list_reply')) {
    function whatsapp_task_list_reply($phone, $user)
    {
        $CI =& get_instance();
        $rows = $CI->db->select('t.id, t.title, t.status, p.name AS project_name')
            ->from('tasks t')
            ->join('projects p', 'p.id = t.project_id', 'left')
            ->where('t.assigned_to', (int) $user->id)
            ->where('t.status !=', 'completed')
            ->order_by('p.name', 'ASC')
            ->order_by('t.id', 'DESC')
            ->limit(40)
            ->get()->result();

        if (empty($rows)) {
            whatsapp_task_command_reply($phone, 'Hi ' . $user->name . ', no open tasks.');
            return;
        }

        $text = 'Hi ' . $user->name . ', your open tasks (' . count($rows) . '):' . "\n";
        $last_project = null;
        foreach ($rows as $row) {
            if ($row->project_name !== $last_project) {
                $text .= "\n*" . ($row->project_name ? $row->project_name : 'No project') . "*\n";
                $last_project = $row->project_name;
            }
            $status = $row->status === '' ? 'no status' : str_replace('_', ' ', $row->status);
            $text .= '#' . $row->id . ' ' . $row->title . ' - ' . $status . "\n";
        }
        whatsapp_task_command_reply($phone, trim($text));
    }
}
