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
        oms_curl_close($ch);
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
                if ($last_id !== null && in_array($msg['type'], array('text', 'button', 'interactive'), true)) {
                    $CI->Setting_model->set_setting($setting_key, (string) $new_last);
                    whatsapp_task_command_handle($user, $phone, whatsapp_button_title($msg['content']));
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

        $lower = strtolower($body);
        if (stripos($body, 'internal portal') !== false || $lower === 'my tasks' || $lower === 'open tasks') {
            whatsapp_task_list_reply($phone, $user);
            return;
        }
        if ($lower === 'all tasks') {
            whatsapp_task_list_reply($phone, $user, true);
            return;
        }
        if ($lower === "today's plan" || $lower === 'todays plan') {
            whatsapp_todays_plan_reply($phone, $user);
            return;
        }
        if ($lower === 'help') {
            whatsapp_task_help_reply($phone);
            return;
        }
        if ($lower === 'projects') {
            whatsapp_project_list_reply($phone, $user);
            return;
        }
        if ($lower === 'my works') {
            whatsapp_work_list_reply($phone, $user);
            return;
        }
        if (preg_match('/^status\s+(\d+)$/i', $body, $m)) {
            whatsapp_task_status_reply($phone, $user, (int) $m[1]);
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
        $command = strtoupper($parts[1]);
        if (in_array($command, array('ADD', 'ADHOC', 'WORK', 'WORKDONE'), true)) {
            $args = trim(preg_replace('/^\S+\s+\S+\s*/', '', $body));
            whatsapp_write_command($user, $phone, $command, $args);
            return;
        }
        if ($command !== 'DONE') {
            return;
        }

        $task_id = isset($parts[2]) ? (int) $parts[2] : 0;
        $hours = isset($parts[3]) ? $parts[3] : '';
        if ($task_id <= 0) {
            whatsapp_task_command_reply($phone, 'Format: <code> DONE <task id> <hours>');
            return;
        }

        $result = whatsapp_complete_task_for_user($user, $task_id, $hours);
        whatsapp_task_command_reply($phone, $result['message']);
    }
}

if (!function_exists('whatsapp_task_list_reply')) {
    function whatsapp_task_list_reply($phone, $user, $include_completed = false)
    {
        $CI =& get_instance();
        $CI->db->select('t.id, t.title, t.status, p.name AS project_name')
            ->from('tasks t')
            ->join('projects p', 'p.id = t.project_id', 'left')
            ->where('t.assigned_to', (int) $user->id);
        if (!$include_completed) {
            $CI->load->helper('my_works_status');
            $CI->db->where_not_in('t.status', my_works_finished_status_codes());
        }
        $rows = $CI->db->order_by('p.name', 'ASC')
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

if (!function_exists('whatsapp_task_help_reply')) {
    function whatsapp_task_help_reply($phone)
    {
        $text = "Commands:\n"
            . "help\n"
            . "my tasks (or: internal portal)\n"
            . "my works\n"
            . "projects\n"
            . "status <task id>\n"
            . "\nWith your secret code:\n"
            . "<code> ADD <project id> | <title> | <hours>\n"
            . "<code> WORK <project id> | <title>\n"
            . "<code> WORKDONE <work id>\n"
            . "<code> DONE <task id> <hours>";
        whatsapp_task_command_reply($phone, $text);
    }
}

if (!function_exists('whatsapp_projects_for_user')) {
    function whatsapp_projects_for_user($user)
    {
        $CI =& get_instance();
        $CI->db->select('p.id, p.name, p.status')->from('projects p');
        if ((int) $user->role_id !== 1) {
            $CI->db->join('project_members pm', 'pm.project_id = p.id AND pm.user_id = ' . (int) $user->id);
        }
        return $CI->db->where_in('p.status', array('active', 'planned'))
            ->order_by('p.name', 'ASC')
            ->limit(40)
            ->get()->result();
    }
}

if (!function_exists('whatsapp_project_list_reply')) {
    function whatsapp_project_list_reply($phone, $user)
    {
        $rows = whatsapp_projects_for_user($user);
        if (empty($rows)) {
            whatsapp_task_command_reply($phone, 'No active projects.');
            return;
        }
        $text = 'Projects (' . count($rows) . "):\n";
        foreach ($rows as $row) {
            $text .= '#' . $row->id . ' ' . $row->name . ' - ' . $row->status . "\n";
        }
        whatsapp_task_command_reply($phone, trim($text));
    }
}

if (!function_exists('whatsapp_work_list_reply')) {
    function whatsapp_work_list_reply($phone, $user)
    {
        $CI =& get_instance();
        $CI->load->helper('my_works_status');
        $rows = $CI->db->select('w.id, w.title, w.status, p.name AS project_name')
            ->from('tasks w')
            ->join('projects p', 'p.id = w.project_id', 'left')
            ->where('w.assigned_to', (int) $user->id)
            ->where_not_in('w.status', my_works_finished_status_codes())
            ->order_by('w.id', 'DESC')
            ->limit(40)
            ->get()->result();

        if (empty($rows)) {
            whatsapp_task_command_reply($phone, 'Hi ' . $user->name . ', no open works.');
            return;
        }
        $text = 'Your open works (' . count($rows) . "):\n";
        foreach ($rows as $row) {
            $where = $row->project_name ? $row->project_name : 'Ad hoc';
            $text .= '#' . $row->id . ' ' . $row->title . ' [' . $where . '] - ' . str_replace('_', ' ', $row->status) . "\n";
        }
        whatsapp_task_command_reply($phone, trim($text));
    }
}

if (!function_exists('whatsapp_task_status_reply')) {
    function whatsapp_task_status_reply($phone, $user, $task_id)
    {
        $CI =& get_instance();
        $task = $CI->db->select('t.id, t.title, t.status, t.priority, t.due_date, t.assigned_to, p.name AS project_name')
            ->from('tasks t')
            ->join('projects p', 'p.id = t.project_id', 'left')
            ->where('t.id', (int) $task_id)
            ->get()->row();
        $is_assignee = false;
        if ($task) {
            $is_assignee = ((int) $task->assigned_to === (int) $user->id)
                || $CI->db->where('task_id', (int) $task_id)->where('user_id', (int) $user->id)->count_all_results('task_assignees') > 0;
        }
        if (!$task || (!$is_assignee && (int) $user->role_id !== 1)) {
            whatsapp_task_command_reply($phone, 'Task ' . $task_id . ' not found for you.');
            return;
        }
        $text = '#' . $task->id . ' ' . $task->title . "\n"
            . 'Project: ' . ($task->project_name ? $task->project_name : '-') . "\n"
            . 'Status: ' . str_replace('_', ' ', $task->status) . "\n"
            . 'Priority: ' . $task->priority . "\n"
            . 'Due: ' . ($task->due_date ? $task->due_date : '-');
        whatsapp_task_command_reply($phone, $text);
    }
}

if (!function_exists('whatsapp_user_can_use_project')) {
    function whatsapp_user_can_use_project($user, $project_id)
    {
        $CI =& get_instance();
        $project = $CI->db->where('id', (int) $project_id)->get('projects')->row();
        if (!$project) {
            return false;
        }
        if ((int) $user->role_id === 1) {
            return true;
        }
        $member = $CI->db->where('project_id', (int) $project_id)->where('user_id', (int) $user->id)->get('project_members')->row();
        return $member ? true : false;
    }
}

if (!function_exists('whatsapp_write_command')) {
    function whatsapp_write_command($user, $phone, $command, $args)
    {
        $CI =& get_instance();
        $CI->load->helper('multi_assignee');
        $parts = array_map('trim', explode('|', $args));

        if ($command === 'ADD') {
            $project_id = isset($parts[0]) ? (int) $parts[0] : 0;
            $title = isset($parts[1]) ? $parts[1] : '';
            $hours = isset($parts[2]) ? $parts[2] : null;
            if ($project_id < 1 || $title === '') {
                whatsapp_task_command_reply($phone, 'Format: <code> ADD <project id> | <title> | <hours>');
                return;
            }
            $result = whatsapp_create_task_for_user($user, $project_id, $title, $hours);
            whatsapp_task_command_reply($phone, $result['message']);
            return;
        }

        if ($command === 'ADHOC') {
            // Every work item needs a project, so ad hoc work is not taken any more.
            whatsapp_task_command_reply($phone, 'ADHOC is off. Send: <code> WORK <project id> | <title>');
            return;
        }

        if ($command === 'WORK') {
            $project_id = isset($parts[0]) ? (int) $parts[0] : 0;
            $title = isset($parts[1]) ? $parts[1] : '';
            if ($project_id < 1 || !whatsapp_user_can_use_project($user, $project_id)) {
                whatsapp_task_command_reply($phone, 'Format: <code> WORK <project id> | <title> (project not found for you)');
                return;
            }
            if ($title === '' || mb_strlen($title) > 255) {
                whatsapp_task_command_reply($phone, 'Format: <code> WORK <project id> | <title>');
                return;
            }
            $CI->load->helper('my_works_status');
            $CI->load->model('My_work_model', 'my_works');
            $work_id = $CI->my_works->insert(array(
                'title' => $title,
                'created_by' => (int) $user->id,
                'created_for' => (int) $user->id,
                'status' => my_works_status_default_code(),
                'project_id' => $project_id,
            ));
            if ($work_id < 1) {
                whatsapp_task_command_reply($phone, 'Could not create the work item.');
                return;
            }
            multi_assignees_sync('task_assignees', 'task_id', $work_id, array((int) $user->id));
            $CI->my_works->log_activity($work_id, (int) $user->id, 'created', 'Work item created (WhatsApp)');
            whatsapp_task_command_reply($phone, 'Work #' . $work_id . ' created: ' . $title);
            return;
        }

        if ($command === 'WORKDONE') {
            $work_id = (int) $args;
            $CI->load->model('My_work_model', 'my_works');
            $work = $work_id > 0 ? $CI->my_works->find($work_id) : null;
            if (!$work || ((int) $work->created_for !== (int) $user->id && (int) $user->role_id !== 1)) {
                whatsapp_task_command_reply($phone, 'Work ' . $work_id . ' not found for you.');
                return;
            }
            $CI->load->helper('my_works_status');
            if (my_works_status_is_closed($work->status)) {
                whatsapp_task_command_reply($phone, 'Work ' . $work_id . ' is already closed.');
                return;
            }
            $CI->my_works->update($work_id, array('status' => 'completed'));
            $CI->my_works->log_activity($work_id, (int) $user->id, 'status_changed', 'Status: ' . $work->status . ' -> completed (WhatsApp)');
            whatsapp_task_command_reply($phone, 'Work #' . $work_id . ' (' . $work->title . ') marked completed.');
        }
    }
}

if (!function_exists('whatsapp_create_task_for_user')) {
    /**
     * Create a task assigned to the user. Used by the WhatsApp ADD command and the MCP tool.
     *
     * @return array ok (bool), message (string), task_id (int)
     */
    function whatsapp_create_task_for_user($user, $project_id, $title, $hours = null)
    {
        $CI =& get_instance();
        $CI->load->helper('multi_assignee');
        $title = trim((string) $title);
        $project_id = (int) $project_id;
        if ($project_id < 1 || $title === '' || mb_strlen($title) > 190) {
            return array('ok' => false, 'message' => 'Format: <code> ADD <project id> | <title> | <hours>', 'task_id' => 0);
        }
        $estimate = null;
        if ($hours !== null && $hours !== '') {
            if (!is_numeric($hours) || (float) $hours <= 0 || (float) $hours > 999) {
                return array('ok' => false, 'message' => 'Hours must be between 0 and 999.', 'task_id' => 0);
            }
            $estimate = (float) $hours;
        }
        if (!whatsapp_user_can_use_project($user, $project_id)) {
            return array('ok' => false, 'message' => 'Project ' . $project_id . ' not found for you.', 'task_id' => 0);
        }
        $CI->db->insert('tasks', array(
            'project_id' => $project_id,
            'title' => $title,
            'assigned_to' => (int) $user->id,
            'created_by' => (int) $user->id,
            'status' => 'pending',
            'priority' => 'medium',
            'estimate_hours' => $estimate,
        ));
        $task_id = (int) $CI->db->insert_id();
        if ($task_id < 1) {
            return array('ok' => false, 'message' => 'Could not create the task.', 'task_id' => 0);
        }
        multi_assignees_sync('task_assignees', 'task_id', $task_id, array((int) $user->id));
        $CI->load->model('Task_model');
        $CI->Task_model->log_activity($task_id, (int) $user->id, 'created', null, array('title' => $title));
        $CI->load->helper('activity');
        log_activity('tasks', 'created', $task_id, 'Task created (WhatsApp, user ' . $user->id . ')');
        return array('ok' => true, 'message' => 'Task #' . $task_id . ' created: ' . $title, 'task_id' => $task_id);
    }
}

if (!function_exists('whatsapp_complete_task_for_user')) {
    /**
     * Mark the user's task completed with actual hours. Used by the WhatsApp DONE command and the MCP tool.
     *
     * @return array ok (bool), message (string)
     */
    function whatsapp_complete_task_for_user($user, $task_id, $hours)
    {
        $CI =& get_instance();
        $task_id = (int) $task_id;
        $task = $CI->db->where('id', $task_id)->get('tasks')->row();
        if (!$task || ((int) $task->assigned_to !== (int) $user->id && (int) $user->role_id !== 1)) {
            return array('ok' => false, 'message' => 'Task ' . $task_id . ' not found for you.');
        }
        $CI->load->helper('my_works_status');
        if (my_works_status_is_closed($task->status)) {
            return array('ok' => false, 'message' => 'Task ' . $task_id . ' is already completed.');
        }
        $CI->load->helper('estimate_hours');
        $actual = actual_hours_require($hours);
        if ($actual === false) {
            return array('ok' => false, 'message' => 'Actual hours are required. Send: <code> DONE ' . $task_id . ' <hours>');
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
        return array('ok' => true, 'message' => 'Task ' . $task_id . ' (' . $task->title . ') marked completed, ' . $actual . ' hrs.');
    }
}

if (!function_exists('whatsapp_is_fixed_command')) {
    /**
     * True when the text is one of the fixed commands the cron already answers (the AI flow must skip these).
     */
    function whatsapp_is_fixed_command($body)
    {
        $CI =& get_instance();
        $body = trim((string) $body);
        $lower = strtolower($body);
        if (stripos($body, 'internal portal') !== false || in_array($lower, array('my tasks', 'open tasks', 'all tasks', "today's plan", 'todays plan', 'help', 'projects', 'my works'), true)) {
            return true;
        }
        if (preg_match('/^status\s+\d+$/i', $body)) {
            return true;
        }
        $CI->load->model('Setting_model');
        $code = trim((string) $CI->Setting_model->get_setting('whatsapp_task_cmd_code', ''));
        $parts = preg_split('/\s+/', $body);
        if ($code === '' || count($parts) < 2 || !hash_equals($code, (string) $parts[0])) {
            return false;
        }
        return in_array(strtoupper($parts[1]), array('ADD', 'ADHOC', 'WORK', 'WORKDONE', 'DONE'), true);
    }
}

// ===== WhatsApp > Task menu buttons (17 Dec 2026): new functions are added here, at the end of the file =====
if (!function_exists('whatsapp_button_title')) {
    function whatsapp_button_title($content)
    {
        if (is_array($content)) {
            $data = $content;
        } else {
            $data = json_decode((string) $content, true);
        }
        if (is_array($data)) {
            foreach (array('title', 'text', 'body') as $key) {
                if (isset($data[$key]) && is_string($data[$key])) {
                    return $data[$key];
                }
            }
            return '';
        }
        return (string) $content;
    }
}

if (!function_exists('whatsapp_todays_plan_reply')) {
    function whatsapp_todays_plan_reply($phone, $user)
    {
        $CI =& get_instance();
        $rows = $CI->db->select('plan_time, title, status')
            ->where('user_id', (int) $user->id)
            ->where('plan_date', date('Y-m-d'))
            ->order_by('plan_time', 'ASC')
            ->limit(40)
            ->get('todays_plan_items')->result();

        if (empty($rows)) {
            whatsapp_task_command_reply($phone, 'Hi ' . $user->name . ', no plan for today.');
            return;
        }
        $text = "Today's plan (" . count($rows) . "):\n";
        foreach ($rows as $row) {
            $text .= substr($row->plan_time, 0, 5) . ' ' . $row->title . ' - ' . $row->status . "\n";
        }
        whatsapp_task_command_reply($phone, trim($text));
    }
}
