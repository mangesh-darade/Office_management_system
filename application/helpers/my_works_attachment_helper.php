<?php
defined('BASEPATH') OR exit('No direct script access allowed');

if (!function_exists('my_works_attachments_upload_dir')) {
    function my_works_attachments_upload_dir()
    {
        return 'uploads/my_works/';
    }
}

if (!function_exists('my_works_max_attachments_per_submit')) {
    function my_works_max_attachments_per_submit()
    {
        return 10;
    }
}

if (!function_exists('my_works_attachment_item_meta')) {
    /**
     * @param int    $work_id
     * @param object $att Row from task_attachments (file_name, file_path)
     * @return array
     */
    function my_works_attachment_item_meta($work_id, $att)
    {
        $work_id = (int) $work_id;
        $stored = (string) $att->file_path;
        $name = !empty($att->file_name) ? (string) $att->file_name : basename($stored);
        $kind = my_works_attachment_kind($name, $stored);
        $size_label = '';
        if (!empty($att->size_bytes)) {
            $size_label = my_works_format_file_size((int) $att->size_bytes);
        }
        return array(
            'id'           => (int) $att->id,
            'work_id'      => $work_id,
            'name'         => $name,
            'stored_name'  => $stored,
            'kind'         => $kind,
            'icon'         => my_works_attachment_icon_class($kind),
            'label'        => my_works_attachment_badge_label($kind),
            'size_label'   => $size_label,
            'download_url' => site_url('my-works/' . $work_id . '/attachment/' . (int) $att->id . '/download'),
            'preview_url'  => site_url('my-works/' . $work_id . '/attachment/' . (int) $att->id . '/preview'),
            'can_preview'  => in_array($kind, array('video', 'image', 'audio'), true),
            'is_video'     => ($kind === 'video'),
        );
    }
}

if (!function_exists('my_works_attachments_for_work')) {
    function my_works_attachments_for_work($db, $work_id)
    {
        $work_id = (int) $work_id;
        if ($work_id < 1) {
            return array();
        }
        $rows = $db->from('task_attachments')
            ->where('task_id', $work_id)
            ->order_by('id', 'ASC')
            ->get()
            ->result();
        $out = array();
        foreach ($rows as $row) {
            $out[] = my_works_attachment_item_meta($work_id, $row);
        }
        return $out;
    }
}

if (!function_exists('my_works_history_file_links')) {
    /**
     * Files to show on each history row: the ones saved with a history note, and the
     * item's own uploads (task_attachments) matched to the entry written at the same time.
     *
     * @param array $history rows from Task_model::list_history()
     * @return array row index => list of array('name' => string, 'url' => string)
     */
    function my_works_history_file_links($db, $work_id, array $history)
    {
        $work_id = (int) $work_id;
        get_instance()->load->helper('history_attachment');
        $out = array();
        foreach ($history as $i => $h) {
            $out[$i] = history_attachment_links('tasks', $work_id, $h);
        }

        $files = $db->from('task_attachments')
            ->where('task_id', $work_id)
            ->order_by('id', 'ASC')
            ->get()
            ->result();
        // A note wins over the other entries saved in the same second.
        $rank = array('commented' => 1, 'attachment_added' => 2, 'created' => 3, 'updated' => 4);
        foreach ($files as $file) {
            $best = null;
            $best_score = 0;
            foreach ($history as $i => $h) {
                if ($h->source !== 'activity' || !isset($rank[$h->action])
                    || (int) $h->user_id !== (int) $file->uploaded_by
                ) {
                    continue;
                }
                $gap = abs(strtotime($h->created_at) - strtotime($file->created_at));
                if ($gap > 10) {
                    continue;
                }
                $score = $rank[$h->action] * 100 + $gap;
                if ($best === null || $score < $best_score) {
                    $best = $i;
                    $best_score = $score;
                }
            }
            if ($best !== null) {
                $out[$best][] = array(
                    'name' => (string) $file->file_name,
                    'url'  => site_url('my-works/' . $work_id . '/attachment/' . (int) $file->id . '/download'),
                );
            }
        }
        return $out;
    }
}

if (!function_exists('my_works_attachments_bulk_map')) {
    /**
     * @param int[] $work_ids
     * @return array<int, array> task id => attachment meta arrays
     */
    function my_works_attachments_bulk_map($db, array $work_ids)
    {
        $map = array();
        $work_ids = array_values(array_unique(array_filter(array_map('intval', $work_ids))));
        if (empty($work_ids)) {
            return $map;
        }
        $db->from('task_attachments')
            ->where_in('task_id', $work_ids)
            ->order_by('id', 'ASC');
        $rows = $db->get()->result();
        foreach ($rows as $row) {
            $wid = (int) $row->task_id;
            if (!isset($map[$wid])) {
                $map[$wid] = array();
            }
            $map[$wid][] = my_works_attachment_item_meta($wid, $row);
        }
        return $map;
    }
}

if (!function_exists('my_works_attachments_summary')) {
    /**
     * Compact summary for list badges.
     *
     * @param array $attachments attachment meta arrays
     * @return array|null
     */
    function my_works_attachments_summary(array $attachments)
    {
        if (empty($attachments)) {
            return null;
        }
        $kinds = array();
        foreach ($attachments as $att) {
            $kinds[$att['kind']] = true;
        }
        return array(
            'count'  => count($attachments),
            'kinds'  => array_keys($kinds),
            'items'  => $attachments,
            'label'  => count($attachments) === 1
                ? $attachments[0]['label']
                : count($attachments) . ' files',
        );
    }
}

if (!function_exists('my_works_row_attachments')) {
    /**
     * Attachments for a list/detail row.
     *
     * @param object     $row
     * @param array|null $attachments_map work_id => meta arrays
     * @return array
     */
    function my_works_row_attachments($row, $attachments_map = null)
    {
        if (!$row || empty($row->id)) {
            return array();
        }
        $work_id = (int) $row->id;
        if (is_array($attachments_map) && isset($attachments_map[$work_id])) {
            return $attachments_map[$work_id];
        }
        $CI =& get_instance();
        return my_works_attachments_for_work($CI->db, $work_id);
    }
}

if (!function_exists('my_works_delete_attachment_file')) {
    /**
     * @param string $stored_name Path under the site root (task_attachments.file_path),
     *                            or a bare file name in the Second Brain upload folder.
     */
    function my_works_delete_attachment_file($stored_name)
    {
        $stored_name = trim((string) $stored_name);
        if ($stored_name === '' || strpos($stored_name, '..') !== false) {
            return;
        }
        if (strpos($stored_name, '/') === false) {
            $stored_name = my_works_attachments_upload_dir() . $stored_name;
        }
        if (strpos($stored_name, 'uploads/my_works/') !== 0 && strpos($stored_name, 'uploads/tasks/') !== 0) {
            return;
        }
        $path = FCPATH . $stored_name;
        if (is_file($path)) {
            @unlink($path);
        }
    }
}
