<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Attachments for history notes (projects, tasks, requirements, defects).
 * Files are kept in uploads/history/{module}/{record_id}/{activity_id}/ so no table change is needed.
 */

if (!function_exists('history_attachment_dir')) {
    function history_attachment_dir($module, $record_id)
    {
        return FCPATH . 'uploads/history/' . $module . '/' . (int) $record_id . '/';
    }
}

if (!function_exists('history_attachment_picked')) {
    /**
     * Valid files from the "attachments[]" field: allowed type, 5 MB each, max 5.
     */
    function history_attachment_picked()
    {
        $out = array();
        if (empty($_FILES['attachments']) || !is_array($_FILES['attachments']['name'])) {
            return $out;
        }
        $allowed_ext = array('jpg', 'jpeg', 'png', 'gif', 'webp', 'pdf', 'doc', 'docx', 'xls', 'xlsx', 'txt', 'zip');
        $files = $_FILES['attachments'];
        foreach ($files['name'] as $i => $name) {
            if (count($out) >= 5) {
                break;
            }
            if ((int) $files['error'][$i] !== UPLOAD_ERR_OK || (int) $files['size'][$i] > 5 * 1024 * 1024) {
                continue;
            }
            $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            if (!in_array($ext, $allowed_ext, true)) {
                continue;
            }
            // Only one dot is kept in the stored name, so "x.php.jpg" cannot run as a script.
            $base = preg_replace('/[^A-Za-z0-9_-]+/', '_', pathinfo($name, PATHINFO_FILENAME));
            $out[] = array(
                'tmp' => $files['tmp_name'][$i],
                'name' => (string) $name,
                'safe' => bin2hex(random_bytes(8)) . '__' . substr($base, 0, 80) . '.' . $ext,
            );
        }
        return $out;
    }
}

if (!function_exists('history_attachment_save')) {
    function history_attachment_save($module, $record_id, $activity_id, array $picked)
    {
        if ((int) $activity_id < 1 || empty($picked)) {
            return;
        }
        $dir = history_attachment_dir($module, $record_id) . (int) $activity_id . '/';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        // Files are served only through the history-attachment routes, never by direct URL.
        $guard = FCPATH . 'uploads/history/.htaccess';
        if (!is_file($guard)) {
            file_put_contents($guard, "Require all denied\n");
        }
        foreach ($picked as $file) {
            if (is_uploaded_file($file['tmp'])) {
                move_uploaded_file($file['tmp'], $dir . $file['safe']);
            }
        }
    }
}

if (!function_exists('history_attachment_files')) {
    function history_attachment_files($module, $record_id, $activity_id)
    {
        $files = glob(history_attachment_dir($module, $record_id) . (int) $activity_id . '/*');
        if (empty($files)) {
            return array();
        }
        sort($files);
        return $files;
    }
}

if (!function_exists('history_attachment_name')) {
    function history_attachment_name($path)
    {
        $parts = explode('__', basename($path), 2);
        return isset($parts[1]) ? $parts[1] : $parts[0];
    }
}

if (!function_exists('history_attachment_links')) {
    /**
     * @return array list of array('name' => string, 'url' => string)
     */
    function history_attachment_links($module, $record_id, $h)
    {
        $out = array();
        // Legacy comment rows use their own id range, so they never carry files.
        if (isset($h->source) && $h->source !== 'activity') {
            return $out;
        }
        foreach (history_attachment_files($module, $record_id, $h->id) as $index => $path) {
            $out[] = array(
                'name' => history_attachment_name($path),
                'url' => site_url($module . '/history-attachment/' . (int) $record_id . '/' . (int) $h->id . '/' . $index),
            );
        }
        return $out;
    }
}

if (!function_exists('history_attachment_send')) {
    function history_attachment_send($module, $record_id, $activity_id, $index)
    {
        $files = history_attachment_files($module, $record_id, $activity_id);
        $index = (int) $index;
        if (!isset($files[$index]) || !is_file($files[$index])) {
            show_404();
            return;
        }
        $CI =& get_instance();
        $CI->load->helper('download');
        force_download(history_attachment_name($files[$index]), file_get_contents($files[$index]));
    }
}
