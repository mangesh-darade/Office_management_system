<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Second Brain — Daily Pulse aggregator (current week, Monday to Sunday; attendance and overview stay today).
 */

if (!function_exists('my_works_daily_pulse_limit')) {
    function my_works_daily_pulse_limit()
    {
        return 20;
    }
}

if (!function_exists('my_works_daily_pulse_trim_list')) {
    /**
     * @param array $rows
     * @param int   $limit
     * @return array{items:array,total:int,more:int}
     */
    function my_works_daily_pulse_trim_list(array $rows, $limit = null)
    {
        $limit = $limit !== null ? (int) $limit : my_works_daily_pulse_limit();
        $total = count($rows);
        if ($limit > 0 && $total > $limit) {
            return array(
                'items' => array_slice($rows, 0, $limit),
                'total' => $total,
                'more'  => $total - $limit,
            );
        }
        return array(
            'items' => $rows,
            'total' => $total,
            'more'  => 0,
        );
    }
}

if (!function_exists('my_works_daily_pulse_short_text')) {
    /**
     * Editor HTML to one short plain line.
     */
    function my_works_daily_pulse_short_text($value, $max = 160)
    {
        $text = str_replace('<', ' <', (string) $value);
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES, 'UTF-8');
        $text = trim(preg_replace('/[\s\x{00A0}]+/u', ' ', $text));
        if (mb_strlen($text) > $max) {
            $text = mb_substr($text, 0, $max) . '...';
        }
        return $text;
    }
}

if (!function_exists('my_works_daily_pulse_has_access')) {
    function my_works_daily_pulse_has_access(array $keys)
    {
        if (!function_exists('has_module_access')) {
            return false;
        }
        foreach ($keys as $key) {
            if (has_module_access($key)) {
                return true;
            }
        }
        return false;
    }
}

if (!function_exists('my_works_daily_pulse_scoped_users')) {
    /**
     * @return array<int, object> keyed by user id
     */
    function my_works_daily_pulse_scoped_users($db, $can_view_all, $user_id, $role_id)
    {
        $CI =& get_instance();
        $CI->load->helper(array('my_works_access', 'schema_columns'));
        $users = my_works_filter_users_for_dropdown($db, $can_view_all, $user_id, $role_id);
        $map = array();
        $visible = data_scope_visible_user_ids();
        foreach ($users as $u) {
            if ($visible !== null && (int) $u->id !== (int) $user_id && !in_array((int) $u->id, $visible, true)) {
                continue;
            }
            $map[(int) $u->id] = $u;
        }
        return $map;
    }
}

if (!function_exists('my_works_daily_pulse_clients_added')) {
    function my_works_daily_pulse_clients_added($db, $from, $to)
    {
        if (!my_works_daily_pulse_has_access(array('clients', 'clients_list'))
            || !$db->table_exists('clients')
        ) {
            return null;
        }
        $db->reset_query();
        $select = 'id, company_name, created_at, created_by';
        if (schema_table_has_column($db, 'clients', 'client_code')) {
            $select .= ', client_code';
        }
        $db->select($select);
        $db->from('clients');
        $db->where('created_at >=', $from);
        $db->where('created_at <=', $to);
        $scopeCols = array('created_by');
        if (schema_table_has_column($db, 'clients', 'account_manager_id')) {
            $scopeCols[] = 'account_manager_id';
        }
        data_scope_apply_owner_or_assignee($db, $scopeCols);
        $db->order_by('created_at', 'DESC');
        $db->limit(100);
        $rows = $db->get()->result();
        $out = array();
        foreach ($rows as $r) {
            $out[] = array(
                'id'           => (int) $r->id,
                'company_name' => (string) ($r->company_name ?: ''),
                'client_code'  => (string) (isset($r->client_code) ? $r->client_code : ''),
                'created_at'   => (string) $r->created_at,
                'url'          => site_url('clients/view/' . (int) $r->id),
            );
        }
        return my_works_daily_pulse_trim_list($out);
    }
}

if (!function_exists('my_works_daily_pulse_format_time')) {
    /**
     * Normalize TIME / DATETIME / string punch values to H:i (or '').
     */
    function my_works_daily_pulse_format_time($value)
    {
        $value = trim((string) $value);
        if ($value === '' || $value === '00:00:00' || $value === '0000-00-00 00:00:00') {
            return '';
        }
        if (preg_match('/^(\d{1,2}):(\d{2})(?::\d{2})?$/', $value, $m)) {
            return sprintf('%02d:%02d', (int) $m[1], (int) $m[2]);
        }
        $ts = strtotime($value);
        if ($ts === false) {
            return '';
        }
        return date('H:i', $ts);
    }
}

if (!function_exists('my_works_daily_pulse_attendance')) {
    function my_works_daily_pulse_attendance($db, $today, array $user_map)
    {
        if (!my_works_daily_pulse_has_access(array('attendance', 'attendance_list', 'leaves', 'leaves_list'))
            && empty($user_map)
        ) {
            return null;
        }
        if (!my_works_daily_pulse_has_access(array('attendance', 'attendance_list', 'leaves', 'leaves_list'))) {
            return null;
        }

        $on_leave = array();
        $wfh = array();
        $leave_user_ids = array();

        if ($db->table_exists('leave_requests')) {
            $db->reset_query();
            $has_types = $db->table_exists('leave_types');
            if ($has_types) {
                $db->select('lr.user_id, lr.status, lr.start_date, lr.end_date, lr.reason, u.name AS user_name, lt.name AS leave_type', false);
            } else {
                $db->select('lr.user_id, lr.status, lr.start_date, lr.end_date, lr.reason, u.name AS user_name, NULL AS leave_type', false);
            }
            $db->from('leave_requests lr');
            $db->join('users u', 'u.id = lr.user_id', 'left');
            if ($has_types) {
                $db->join('leave_types lt', 'lt.id = lr.type_id', 'left');
            }
            $db->where('lr.start_date <=', $today);
            $db->where('lr.end_date >=', $today);
            $db->where_in('lr.status', array('lead_approved', 'hr_approved', 'approved'));
            if (!empty($user_map)) {
                $db->where_in('lr.user_id', array_keys($user_map));
            }
            $db->order_by('u.name', 'ASC');
            $db->limit(100);
            foreach ($db->get()->result() as $row) {
                $uid = (int) $row->user_id;
                $leave_user_ids[$uid] = true;
                $type_name = isset($row->leave_type) ? trim((string) $row->leave_type) : '';
                $is_wfh = leave_type_name_is_wfh($type_name);
                $notes = isset($row->reason) ? trim((string) $row->reason) : '';
                if ($is_wfh && stripos($notes, 'WFH:') === 0) {
                    $notes = trim(substr($notes, 4));
                }
                $item = array(
                    'user_id'    => $uid,
                    'name'       => (string) ($row->user_name ?: ('User #' . $uid)),
                    'leave_type' => $type_name !== '' ? $type_name : 'Leave',
                    'status'     => (string) $row->status,
                    'notes'      => $notes,
                    'check_in'   => '',
                    'check_out'  => '',
                );
                if ($is_wfh) {
                    $wfh[$uid] = $item;
                } else {
                    $on_leave[] = $item;
                }
            }
        }

        $checked_in = array();
        $checked_out = array();
        $not_checked_in = array();
        $punched_ids = array();
        $punch_by_user = array();

        if ($db->table_exists('attendance')) {
            $CI =& get_instance();
            $CI->load->model('Attendance_model', 'attendance_model');
            $cols = $CI->attendance_model->get_columns();
            $date_col = $cols['date'];
            $in_col = $cols['punch_in'];
            $out_col = $cols['punch_out'];

            $db->reset_query();
            $db->select('a.user_id, a.status, u.name AS user_name, a.' . $in_col . ' AS punch_in, a.' . $out_col . ' AS punch_out', false);
            $db->from('attendance a');
            $db->join('users u', 'u.id = a.user_id', 'left');
            $db->where('a.' . $date_col, $today);
            if (!empty($user_map)) {
                $db->where_in('a.user_id', array_keys($user_map));
            }
            $db->order_by('u.name', 'ASC');
            $db->limit(200);
            foreach ($db->get()->result() as $row) {
                $uid = (int) $row->user_id;
                $status = strtolower(trim((string) (isset($row->status) ? $row->status : '')));
                $punch_in = my_works_daily_pulse_format_time(isset($row->punch_in) ? $row->punch_in : '');
                $punch_out = my_works_daily_pulse_format_time(isset($row->punch_out) ? $row->punch_out : '');
                $punch_by_user[$uid] = array(
                    'check_in'  => $punch_in,
                    'check_out' => $punch_out,
                );

                if ($status === 'work_from_home' || $status === 'wfh') {
                    if (!isset($leave_user_ids[$uid])) {
                        $wfh[$uid] = array(
                            'user_id'    => $uid,
                            'name'       => (string) ($row->user_name ?: ('User #' . $uid)),
                            'leave_type' => 'Work From Home',
                            'status'     => $status,
                            'notes'      => '',
                            'check_in'   => $punch_in,
                            'check_out'  => $punch_out,
                        );
                        $leave_user_ids[$uid] = true;
                    }
                }

                if ($punch_in !== '') {
                    $punched_ids[$uid] = true;
                    $entry = array(
                        'user_id'   => $uid,
                        'name'      => (string) ($row->user_name ?: ('User #' . $uid)),
                        'check_in'  => $punch_in,
                        'check_out' => $punch_out,
                        'status'    => $status,
                    );
                    $checked_in[] = $entry;
                    if ($punch_out !== '') {
                        $checked_out[] = $entry;
                    }
                }
            }
        }

        // Attach today's punch times onto WFH rows when attendance has them.
        foreach ($wfh as $uid => $item) {
            if (isset($punch_by_user[$uid])) {
                $wfh[$uid]['check_in'] = $punch_by_user[$uid]['check_in'];
                $wfh[$uid]['check_out'] = $punch_by_user[$uid]['check_out'];
            }
        }
        $wfh = array_values($wfh);

        foreach ($user_map as $uid => $u) {
            $uid = (int) $uid;
            if (isset($leave_user_ids[$uid]) || isset($punched_ids[$uid])) {
                continue;
            }
            $not_checked_in[] = array(
                'user_id' => $uid,
                'name'    => (string) (!empty($u->name) ? $u->name : ('User #' . $uid)),
            );
        }

        return array(
            'on_leave'       => my_works_daily_pulse_trim_list($on_leave),
            'wfh'            => my_works_daily_pulse_trim_list($wfh),
            'checked_in'     => my_works_daily_pulse_trim_list($checked_in),
            'checked_out'    => my_works_daily_pulse_trim_list($checked_out),
            'not_checked_in' => my_works_daily_pulse_trim_list($not_checked_in),
        );
    }
}

if (!function_exists('my_works_daily_pulse_work_history')) {
    /**
     * Task activity history for Daily Pulse: every task the login can see.
     */
    function my_works_daily_pulse_work_history($db, $from, $to, $can_view_all, $user_id)
    {
        $CI =& get_instance();
        $CI->load->helper(array('my_works', 'my_works_status', 'my_works_access', 'schema_columns', 'multi_assignee'));
        $CI->load->model('Task_model');

        $has_project = schema_table_has_column($db, 'tasks', 'project_id');
        $has_client = schema_table_has_column($db, 'tasks', 'client_id');
        $has_assignee = schema_table_has_column($db, 'tasks', 'assigned_to');
        $join_projects = $has_project && $db->table_exists('projects');
        $join_clients = $has_client && $db->table_exists('clients');

        $select = 'a.id, a.task_id AS work_id, a.action, a.old_value, a.new_value, a.created_at, a.user_id, w.title, w.status AS task_status, u.name AS user_name';
        if ($has_project) {
            $select .= ', w.project_id';
        }
        if ($has_client) {
            $select .= ', w.client_id';
        }
        if ($has_assignee) {
            $select .= ', w.assigned_to';
        }
        if ($join_projects) {
            $select .= ', p.name AS project_name';
        } else {
            $select .= ', NULL AS project_name';
        }
        if ($join_clients) {
            $select .= ', cl.company_name AS client_name, cl.id AS history_client_id';
        } else {
            $select .= ', NULL AS client_name';
        }

        $db->reset_query();
        $db->select($select, false);
        $db->from('task_activity a');
        $db->join('tasks w', 'w.id = a.task_id', 'inner');
        $db->join('users u', 'u.id = a.user_id', 'left');
        if ($join_projects) {
            $db->join('projects p', 'p.id = w.project_id', 'left');
        }
        if ($join_clients) {
            $client_on = 'cl.id = w.client_id';
            if ($join_projects && schema_table_has_column($db, 'projects', 'client_id')) {
                $client_on = 'cl.id = IF(w.client_id > 0, w.client_id, p.client_id)';
            }
            $db->join('clients cl', $client_on, 'left', false);
        }
        $db->where('a.created_at >=', $from);
        $db->where('a.created_at <=', $to);

        my_works_apply_list_scope($db, $can_view_all, $user_id);
        $db->order_by('a.created_at', 'DESC');
        $db->limit(6000);
        $rows = $db->get()->result();

        // Who each task is assigned to now, for the "Assigned to" column.
        $holder_ids = array();
        foreach ($rows as $r) {
            $holder_ids[(int) $r->work_id] = array();
            if ($has_assignee && (int) $r->assigned_to > 0) {
                $holder_ids[(int) $r->work_id][] = (int) $r->assigned_to;
            }
        }
        $holder_map = multi_assignees_ids_map('task_assignees', 'task_id', array_keys($holder_ids));
        $all_holders = array();
        foreach ($holder_ids as $work_id => $ids) {
            if (isset($holder_map[$work_id])) {
                $ids = array_unique(array_merge($ids, array_map('intval', $holder_map[$work_id])));
            }
            $holder_ids[$work_id] = $ids;
            $all_holders = array_merge($all_holders, $ids);
        }
        $holder_names = array();
        if (!empty($all_holders)) {
            $db->reset_query();
            $users = $db->select('id, name, email')->from('users')->where_in('id', array_unique($all_holders))->get()->result();
            foreach ($users as $u) {
                $holder_names[(int) $u->id] = (string) ($u->name ?: $u->email);
            }
        }

        // A new or re-assigned task also counts for the people it is assigned to (Employee filter).
        $task_ids = array();
        foreach ($rows as $r) {
            if ($r->action === 'created' || $r->action === 'assigned') {
                $task_ids[] = (int) $r->work_id;
            }
        }
        $assignee_map = multi_assignees_ids_map('task_assignees', 'task_id', $task_ids);

        $out = array();
        $seen = array();
        foreach ($rows as $r) {
            $assignee_ids = array();
            if ($r->action === 'created' || $r->action === 'assigned') {
                $new = json_decode((string) $r->new_value, true);
                if (isset($new['assignee_ids'])) {
                    // Who held the task when this entry was written.
                    $assignee_ids = array_map('intval', (array) $new['assignee_ids']);
                } elseif ($r->action === 'assigned' && is_int($new)) {
                    // An MCP re-assign stores the new assignee's id.
                    $assignee_ids = array($new);
                } else {
                    // Older entries have no stored assignee: use the current ones.
                    if (isset($assignee_map[(int) $r->work_id])) {
                        $assignee_ids = $assignee_map[(int) $r->work_id];
                    }
                    if ($has_assignee && (int) $r->assigned_to > 0) {
                        $assignee_ids[] = (int) $r->assigned_to;
                    }
                }
            }
            $full = $CI->Task_model->format_activity_detail($r);
            $detail = my_works_daily_pulse_short_text($full);
            // Nothing to read, for example an edit that stored only field names.
            if ($detail === '') {
                continue;
            }
            // The same point by the same person on a task is listed once (rows come newest first).
            // Full text and user in the key: the Employee filter runs after this.
            $key = (int) $r->work_id . '|' . (int) $r->user_id . '|' . $r->action . '|' . $full;
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            // One line per line of the note; the card shows each as a point.
            $lines = array();
            foreach (preg_split('#<br\s*/?>|</p>|</li>|[\r\n]+#i', $full) as $line) {
                $line = my_works_daily_pulse_short_text($line, 2000);
                if ($line !== '') {
                    $lines[] = $line;
                }
            }
            $assigned_names = array();
            foreach ($holder_ids[(int) $r->work_id] as $holder_id) {
                if (!empty($holder_names[$holder_id])) {
                    $assigned_names[] = $holder_names[$holder_id];
                }
            }
            $out[] = array(
                'work_id'      => (int) $r->work_id,
                'user_id'      => (int) $r->user_id,
                'assignee_ids' => $assignee_ids,
                'assigned_to'  => implode(', ', $assigned_names),
                'title'        => (string) ($r->title ?: ''),
                'action'       => (string) ($r->action ?: ''),
                'detail'       => $detail,
                'full_text'    => implode("\n", $lines),
                'status'       => my_works_status_label((string) $r->task_status),
                'status_color' => my_works_status_hex_color((string) $r->task_status),
                'user_name'    => (string) ($r->user_name ?: ''),
                'project_name' => (string) (isset($r->project_name) ? $r->project_name : ''),
                'client_name'  => (string) (isset($r->client_name) ? $r->client_name : ''),
                'client_id'    => (int) (isset($r->history_client_id) ? $r->history_client_id : 0),
                'project_id'   => (int) (isset($r->project_id) ? $r->project_id : 0),
                'at'           => (string) $r->created_at,
                'url'          => site_url('my-works/' . (int) $r->work_id),
            );
        }
        return my_works_daily_pulse_trim_list($out, 0);
    }
}

if (!function_exists('my_works_daily_pulse_requirements')) {
    function my_works_daily_pulse_requirements($db, $from, $to)
    {
        if (!my_works_daily_pulse_has_access(array('requirements', 'requirements_list'))
            || !$db->table_exists('requirements')
        ) {
            return null;
        }
        $db->reset_query();
        $select = 'id, title, status, created_at';
        if (schema_table_has_column($db, 'requirements', 'req_number')) {
            $select .= ', req_number';
        }
        if (schema_table_has_column($db, 'requirements', 'project_id')) {
            $select .= ', project_id';
        }
        $db->select($select);
        $db->from('requirements');
        $db->where('created_at >=', $from);
        $db->where('created_at <=', $to);
        $scopeCols = array();
        foreach (array('created_by', 'assigned_to', 'owner_id') as $c) {
            if (schema_table_has_column($db, 'requirements', $c)) {
                $scopeCols[] = 'requirements.' . $c;
            }
        }
        data_scope_apply_owner_or_assignee($db, $scopeCols, array(array('requirement_assignees', 'requirement_id', 'requirements.id')));
        $db->order_by('created_at', 'DESC');
        $db->limit(100);
        $rows = $db->get()->result();
        $out = array();
        foreach ($rows as $r) {
            $out[] = array(
                'id'         => (int) $r->id,
                'req_number' => (string) (isset($r->req_number) ? $r->req_number : ('#' . (int) $r->id)),
                'title'      => (string) ($r->title ?: ''),
                'project_id' => isset($r->project_id) ? (int) $r->project_id : 0,
                'status'     => (string) (isset($r->status) ? $r->status : ''),
                'url'        => site_url('requirements/view/' . (int) $r->id),
            );
        }
        return my_works_daily_pulse_trim_list($out);
    }
}

if (!function_exists('my_works_daily_pulse_defects')) {
    function my_works_daily_pulse_defects($db, $from, $to)
    {
        if (!my_works_daily_pulse_has_access(array('defects', 'defects_list'))
            || !$db->table_exists('project_defects')
        ) {
            return null;
        }
        $db->reset_query();
        $select = 'id, title, status, created_at';
        if (schema_table_has_column($db, 'project_defects', 'defect_number')) {
            $select .= ', defect_number';
        }
        if (schema_table_has_column($db, 'project_defects', 'severity')) {
            $select .= ', severity';
        }
        if (schema_table_has_column($db, 'project_defects', 'project_id')) {
            $select .= ', project_id';
        }
        $db->select($select);
        $db->from('project_defects');
        $db->where('created_at >=', $from);
        $db->where('created_at <=', $to);
        if (schema_table_has_column($db, 'project_defects', 'is_deleted')) {
            $db->where('is_deleted', 0);
        }
        $scopeCols = array();
        foreach (array('reported_by', 'assigned_to') as $c) {
            if (schema_table_has_column($db, 'project_defects', $c)) {
                $scopeCols[] = 'project_defects.' . $c;
            }
        }
        data_scope_apply_owner_or_assignee($db, $scopeCols);
        $db->order_by('created_at', 'DESC');
        $db->limit(100);
        $rows = $db->get()->result();
        $out = array();
        foreach ($rows as $r) {
            $out[] = array(
                'id'            => (int) $r->id,
                'defect_number' => (string) (isset($r->defect_number) ? $r->defect_number : ('#' . (int) $r->id)),
                'title'         => (string) ($r->title ?: ''),
                'severity'      => (string) (isset($r->severity) ? $r->severity : ''),
                'project_id'    => isset($r->project_id) ? (int) $r->project_id : 0,
                'status'        => (string) (isset($r->status) ? $r->status : ''),
                'url'           => site_url('defects/view/' . (int) $r->id),
            );
        }
        return my_works_daily_pulse_trim_list($out);
    }
}

if (!function_exists('my_works_daily_pulse_overview_today')) {
    function my_works_daily_pulse_overview_today($db, $can_view_all, $user_id)
    {
        $CI =& get_instance();
        $CI->load->helper(array('my_works', 'my_works_query'));
        $filters = array(
            'status'          => '',
            'tag'             => '',
            'q'               => '',
            'created_for'     => 0,
            'created_by'      => 0,
            'client_id'       => 0,
            'project_id'      => 0,
            'work_type'       => '',
            'involvement'     => 'all',
            'urgent_only'     => 0,
            'important_only'  => 0,
            'overdue_only'    => 0,
            'current_user_id' => (int) $user_id,
        );
        $rows = my_works_fetch_rows($db, $filters, $can_view_all, $user_id, 500, 0, true);
        $dash = my_works_build_dashboard_sections($rows, true);
        $adhoc = isset($dash['sections']['ad_hoc']['todays_plan']) ? $dash['sections']['ad_hoc']['todays_plan'] : array();
        $project = isset($dash['sections']['project']['todays_plan']) ? $dash['sections']['project']['todays_plan'] : array();

        $map_items = function ($list) {
            $out = array();
            foreach ($list as $r) {
                $out[] = array(
                    'id'    => (int) $r->id,
                    'title' => (string) ($r->title ?: ''),
                    'url'   => site_url('my-works/' . (int) $r->id),
                );
            }
            return my_works_daily_pulse_trim_list($out);
        };

        return array(
            'ad_hoc'  => $map_items($adhoc),
            'project' => $map_items($project),
            'url'     => site_url('my-works?tab=overview'),
            'focus_url' => site_url('my-works/todays-focus'),
        );
    }
}


if (!function_exists('my_works_daily_pulse_project_history_overall')) {
    function my_works_daily_pulse_project_history_overall($db, $from, $to)
    {
        if (!my_works_daily_pulse_has_access(array('projects', 'projects_list'))
            || !$db->table_exists('project_activity') || !$db->table_exists('projects')
        ) {
            return my_works_daily_pulse_trim_list(array());
        }
        $db->reset_query();
        $select = 'a.id, a.project_id, a.user_id, a.action, a.detail, a.created_at, u.name AS user_name, p.name AS project_name';
        $join_clients = $db->table_exists('clients') && schema_table_has_column($db, 'projects', 'client_id');
        if ($join_clients) {
            $select .= ', cl.company_name AS client_name, cl.id AS history_client_id';
        }
        $db->select($select, false);
        $db->from('project_activity a');
        $db->join('projects p', 'p.id = a.project_id', 'inner');
        $db->join('users u', 'u.id = a.user_id', 'left');
        if ($join_clients) {
            $db->join('clients cl', 'cl.id = p.client_id', 'left');
        }
        $db->where('a.created_at >=', $from);
        $db->where('a.created_at <=', $to);
        data_scope_apply_project_scope($db, 'p');
        $db->order_by('a.created_at', 'DESC');
        $db->limit(2000);
        $rows = $db->get()->result();

        $out = array();
        foreach ($rows as $r) {
            $action = (string) $r->action;
            $detail = my_works_daily_pulse_short_text($r->detail);
            if ($detail === '') {
                $detail = ucfirst(str_replace('_', ' ', $action));
            }

            $out[] = array(
                'title'        => 'Project Update',
                'user_id'      => (int) $r->user_id,
                'action'       => $action,
                'detail'       => $detail,
                'user_name'    => (string) ($r->user_name ?: ''),
                'project_name' => (string) ($r->project_name ?: ''),
                'client_name'  => (string) (isset($r->client_name) ? $r->client_name : ''),
                'client_id'    => (int) (isset($r->history_client_id) ? $r->history_client_id : 0),
                'project_id'   => (int) $r->project_id,
                'at'           => (string) $r->created_at,
                'url'          => site_url('projects/show/' . (int) $r->project_id),
            );
        }
        return my_works_daily_pulse_trim_list($out, 0);
    }
}

if (!function_exists('my_works_daily_pulse_client_history_overall')) {
    function my_works_daily_pulse_client_history_overall($db, $from, $to)
    {
        if (!my_works_daily_pulse_has_access(array('clients', 'clients_list'))
            || !$db->table_exists('client_activity') || !$db->table_exists('clients')
        ) {
            return my_works_daily_pulse_trim_list(array());
        }
        $db->reset_query();
        $db->select('a.id, a.client_id, a.user_id, a.action, a.new_value, a.created_at, u.name AS user_name, c.company_name AS client_name', false);
        $db->from('client_activity a');
        $db->join('clients c', 'c.id = a.client_id', 'inner');
        $db->join('users u', 'u.id = a.user_id', 'left');
        $db->where('a.created_at >=', $from);
        $db->where('a.created_at <=', $to);
        $scopeCols = array();
        foreach (array('created_by', 'account_manager_id') as $c) {
            if (schema_table_has_column($db, 'clients', $c)) {
                $scopeCols[] = 'c.' . $c;
            }
        }
        data_scope_apply_owner_or_assignee($db, $scopeCols);
        $db->order_by('a.created_at', 'DESC');
        $db->limit(2000);
        $rows = $db->get()->result();

        $out = array();
        foreach ($rows as $r) {
            $action = (string) $r->action;
            $detail = ucfirst(str_replace('_', ' ', $action));
            if ($action === 'commented' || $action === 'note') {
                $detail = 'Added a note';
                $new = json_decode((string)$r->new_value, true);
                foreach (array('text', 'comment', 'detail') as $key) {
                    if (is_array($new) && !empty($new[$key])) {
                        $detail = my_works_daily_pulse_short_text($new[$key]);
                        break;
                    }
                }
            }

            $out[] = array(
                'title'        => 'Client Update',
                'user_id'      => (int) $r->user_id,
                'action'       => $action,
                'detail'       => $detail,
                'user_name'    => (string) ($r->user_name ?: ''),
                'project_name' => '',
                'client_name'  => (string) ($r->client_name ?: ''),
                'client_id'    => (int) $r->client_id,
                'project_id'   => 0,
                'at'           => (string) $r->created_at,
                'url'          => site_url('clients/view/' . (int) $r->client_id),
            );
        }
        // Client name A to Z, newest update first inside one client.
        usort($out, function ($a, $b) {
            if (strcasecmp($a['client_name'], $b['client_name']) !== 0) {
                return strcasecmp($a['client_name'], $b['client_name']);
            }
            return strcmp($b['at'], $a['at']);
        });
        return my_works_daily_pulse_trim_list($out, 0);
    }
}

if (!function_exists('my_works_daily_pulse_history_range')) {
    /**
     * Date range for the Updates tab. Empty or bad values fall back to the current week.
     *
     * @return array{0:string,1:string} from, to (Y-m-d)
     */
    function my_works_daily_pulse_history_range($from, $to, $week_start, $week_end)
    {
        $dates = array('from' => (string) $from, 'to' => (string) $to);
        foreach ($dates as $key => $value) {
            $d = DateTime::createFromFormat('!Y-m-d', $value);
            if (!$d || $d->format('Y-m-d') !== $value) {
                $dates[$key] = '';
            }
        }
        $from = $dates['from'] !== '' ? $dates['from'] : $week_start;
        $to = $dates['to'] !== '' ? $dates['to'] : $week_end;
        if ($dates['to'] === '' && $from > $to) {
            $to = date('Y-m-d');
        }
        if ($dates['from'] === '' && $from > $to) {
            $from = $to;
        }
        if ($from > $to) {
            $tmp = $from;
            $from = $to;
            $to = $tmp;
        }
        // Keep the page light: not more than 92 days at a time.
        $min_from = date('Y-m-d', strtotime($to . ' -91 days'));
        if ($from < $min_from) {
            $from = $min_from;
        }
        return array($from, $to);
    }
}

if (!function_exists('my_works_daily_pulse_history_filter')) {
    /**
     * Employee, Client and Project filters of the Updates tab. 0 means all.
     * $project_client_id also keeps that client's entries that have no project.
     */
    function my_works_daily_pulse_history_filter(array $block, $user_id, $client_id, $project_id, $project_client_id = 0)
    {
        if ($user_id < 1 && $client_id < 1 && $project_id < 1) {
            return $block;
        }
        $items = array();
        foreach ($block['items'] as $item) {
            $assignee_ids = isset($item['assignee_ids']) ? $item['assignee_ids'] : array();
            if ($user_id > 0 && $item['user_id'] !== $user_id && !in_array($user_id, $assignee_ids, true)) {
                continue;
            }
            if ($client_id > 0 && $item['client_id'] !== $client_id) {
                continue;
            }
            if ($project_id > 0 && $item['project_id'] !== $project_id) {
                $client_only = $project_client_id > 0 && $item['project_id'] === 0 && $item['client_id'] === $project_client_id;
                if (!$client_only) {
                    continue;
                }
            }
            $items[] = $item;
        }
        return my_works_daily_pulse_trim_list($items, 0);
    }
}

if (!function_exists('my_works_build_daily_pulse')) {
    /**
     * @param array $history_filters user_id, client_id, project_id, from, to - only for the three history lists
     * @return array
     */
    function my_works_build_daily_pulse($db, $user_id, $can_view_all, $role_id = 0, array $history_filters = array())
    {
        $CI =& get_instance();
        $CI->load->helper(array('schema_columns', 'my_works_access', 'my_works_form', 'hierarchy_filter'));
        // Warm column maps before section queries so list_fields does not reset QB mid-build.
        schema_table_has_column($db, 'users', 'status');
        schema_table_has_column($db, 'tasks', 'project_id');
        schema_table_has_column($db, 'tasks', 'client_id');
        schema_table_has_column($db, 'requirements', 'req_number');
        schema_table_has_column($db, 'requirements', 'project_id');
        schema_table_has_column($db, 'requirements', 'created_by');
        schema_table_has_column($db, 'project_defects', 'defect_number');
        schema_table_has_column($db, 'project_defects', 'severity');
        schema_table_has_column($db, 'project_defects', 'project_id');
        schema_table_has_column($db, 'project_defects', 'is_deleted');
        schema_table_has_column($db, 'project_defects', 'reported_by');

        $today = date('Y-m-d');
        $user_map = my_works_daily_pulse_scoped_users($db, $can_view_all, $user_id, $role_id);
        $week_start = date('Y-m-d', strtotime('monday this week'));
        $week_end = date('Y-m-d', strtotime('sunday this week'));
        $from = $week_start . ' 00:00:00';
        $to = $week_end . ' 23:59:59';

        list($history_from, $history_to) = my_works_daily_pulse_history_range(
            isset($history_filters['from']) ? $history_filters['from'] : '',
            isset($history_filters['to']) ? $history_filters['to'] : '',
            $week_start,
            $week_end
        );
        $h_from = $history_from . ' 00:00:00';
        $h_to = $history_to . ' 23:59:59';

        // Project and Client History list updates made on the record itself; all task updates are in Ad hoc History.
        $project_history = my_works_daily_pulse_project_history_overall($db, $h_from, $h_to);
        $client_history = my_works_daily_pulse_client_history_overall($db, $h_from, $h_to);
        $adhoc_history = my_works_daily_pulse_work_history($db, $h_from, $h_to, $can_view_all, $user_id);

        // Employee options: users this login can already pick, plus whoever shows in "By".
        $history_users = array();
        foreach ($user_map as $uid => $u) {
            if (!empty($u->name)) {
                $history_users[(int) $uid] = (string) $u->name;
            }
        }
        foreach (array($project_history, $client_history, $adhoc_history) as $block) {
            foreach ($block['items'] as $item) {
                if ($item['user_id'] > 0 && $item['user_name'] !== '') {
                    $history_users[$item['user_id']] = $item['user_name'];
                }
            }
        }
        natcasesort($history_users);

        $history_user_id = isset($history_filters['user_id']) ? (int) $history_filters['user_id'] : 0;
        if (!isset($history_users[$history_user_id])) {
            $history_user_id = 0;
        }

        // Client and Project options: the ones this login can pick, plus whatever shows in the lists.
        $history_clients = array();
        if (my_works_daily_pulse_has_access(array('clients', 'clients_list'))) {
            foreach (my_works_clients_for_dropdown($db) as $client) {
                $history_clients[(int) $client->id] = (string) $client->company_name;
            }
        }
        $history_projects = array();
        foreach (my_works_projects_for_dropdown($db) as $project) {
            $history_projects[(int) $project->id] = (string) $project->name;
        }
        foreach (array($project_history, $client_history, $adhoc_history) as $block) {
            foreach ($block['items'] as $item) {
                if ($item['client_id'] > 0 && $item['client_name'] !== '') {
                    $history_clients[$item['client_id']] = $item['client_name'];
                }
                if ($item['project_id'] > 0 && $item['project_name'] !== '') {
                    $history_projects[$item['project_id']] = $item['project_name'];
                }
            }
        }
        natcasesort($history_clients);
        natcasesort($history_projects);

        $history_client_id = isset($history_filters['client_id']) ? (int) $history_filters['client_id'] : 0;
        if (!isset($history_clients[$history_client_id])) {
            $history_client_id = 0;
        }
        $history_project_id = isset($history_filters['project_id']) ? (int) $history_filters['project_id'] : 0;
        if (!isset($history_projects[$history_project_id])) {
            $history_project_id = 0;
        }

        // A client update has no project, so a chosen project shows the updates of its client.
        $client_block_id = $history_client_id;
        $project_client_id = 0;
        if ($history_project_id > 0) {
            if (schema_table_has_column($db, 'projects', 'client_id')) {
                $row = $db->select('client_id')->from('projects')->where('id', $history_project_id)->get()->row();
                $project_client_id = $row ? (int) $row->client_id : 0;
            }
            if ($project_client_id < 1 || ($history_client_id > 0 && $history_client_id !== $project_client_id)) {
                $client_history = my_works_daily_pulse_trim_list(array());
            }
            $client_block_id = $project_client_id;
        }

        return array(
            'date'               => $today,
            'week_start'         => $week_start,
            'week_end'           => $week_end,
            'clients_added'      => my_works_daily_pulse_clients_added($db, $from, $to),
            'attendance'         => my_works_daily_pulse_attendance($db, $today, $user_map),
            'project_history'    => my_works_daily_pulse_history_filter($project_history, $history_user_id, $history_client_id, $history_project_id),
            'client_history'     => my_works_daily_pulse_history_filter($client_history, $history_user_id, $client_block_id, 0),
            'adhoc_history'      => my_works_daily_pulse_history_filter($adhoc_history, $history_user_id, $history_client_id, $history_project_id, $project_client_id),
            'history_users'      => $history_users,
            'history_user_id'    => $history_user_id,
            'history_clients'    => $history_clients,
            'history_client_id'  => $history_client_id,
            'history_projects'   => $history_projects,
            'history_project_id' => $history_project_id,
            'history_from'       => $history_from,
            'history_to'         => $history_to,
            'requirements_added' => my_works_daily_pulse_requirements($db, $from, $to),
            'defects_added'      => my_works_daily_pulse_defects($db, $from, $to),
            'overview_today'     => my_works_daily_pulse_overview_today($db, $can_view_all, $user_id),
        );
    }
}
