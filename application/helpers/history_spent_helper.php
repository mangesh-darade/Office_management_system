<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Spent hours typed with a history note. Table: database/history_spent_hours.sql
 */

if (!function_exists('history_spent_posted')) {
    /**
     * @return float|null hours from the "spent_hours" field, null when empty or not valid
     */
    function history_spent_posted()
    {
        $CI =& get_instance();
        $raw = trim((string) $CI->input->post('spent_hours'));
        if ($raw === '' || !is_numeric($raw)) {
            return null;
        }
        $hours = round((float) $raw, 2);
        if ($hours <= 0 || $hours > 9999.99) {
            return null;
        }
        return $hours;
    }
}

if (!function_exists('history_spent_save')) {
    function history_spent_save($module, $activity_id, $hours, $task_id = 0)
    {
        $CI =& get_instance();
        if ($hours === null || (int) $activity_id < 1 || !$CI->db->table_exists('history_spent_hours')) {
            return;
        }
        $CI->db->trans_start();
        $CI->db->insert('history_spent_hours', array(
            'module' => $module,
            'activity_id' => (int) $activity_id,
            'hours' => $hours,
            'created_at' => date('Y-m-d H:i:s'),
        ));
        // Task notes also add up in the task's Actual (hrs).
        if ($module === 'tasks' && (int) $task_id > 0 && $CI->db->field_exists('actual_hours', 'tasks')) {
            $CI->db->set('actual_hours', 'LEAST(COALESCE(actual_hours, 0) + ' . (float) $hours . ', 9999.99)', false);
            $CI->db->where('id', (int) $task_id)->update('tasks');
        }
        $CI->db->trans_complete();
    }
}

if (!function_exists('history_spent_map')) {
    /**
     * Hours of the listed history rows, in one query.
     *
     * @return array activity_id => hours text
     */
    function history_spent_map($module, $history)
    {
        $CI =& get_instance();
        $ids = array();
        foreach ((array) $history as $h) {
            if (isset($h->id) && (!isset($h->source) || $h->source === 'activity')) {
                $ids[] = (int) $h->id;
            }
        }
        if (empty($ids) || !$CI->db->table_exists('history_spent_hours')) {
            return array();
        }
        $rows = $CI->db->where('module', $module)->where_in('activity_id', $ids)->get('history_spent_hours')->result();
        $map = array();
        foreach ($rows as $row) {
            $map[(int) $row->activity_id] = rtrim(rtrim((string) $row->hours, '0'), '.');
        }
        return $map;
    }
}

if (!function_exists('history_spent_value')) {
    function history_spent_value($map, $h)
    {
        if (isset($h->source) && $h->source !== 'activity') {
            return '';
        }
        return isset($map[(int) $h->id]) ? $map[(int) $h->id] : '';
    }
}
