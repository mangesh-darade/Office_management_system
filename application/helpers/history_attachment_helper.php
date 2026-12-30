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
     * Files from the "attachments[]" field: any type, 100 MB each, max 20.
     */
    function history_attachment_picked()
    {
        $out = array();
        if (empty($_FILES['attachments']) || !is_array($_FILES['attachments']['name'])) {
            return $out;
        }
        $files = $_FILES['attachments'];
        foreach ($files['name'] as $i => $name) {
            if (count($out) >= 20) {
                break;
            }
            if ((int) $files['error'][$i] !== UPLOAD_ERR_OK || (int) $files['size'][$i] > 100 * 1024 * 1024) {
                continue;
            }
            $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            $ext = substr(preg_replace('/[^a-z0-9]+/', '', $ext), 0, 10);
            // Stored as "name~ext.upload", so no uploaded file of any type can run on the server.
            $base = preg_replace('/[^A-Za-z0-9_-]+/', '_', pathinfo($name, PATHINFO_FILENAME));
            $out[] = array(
                'tmp' => $files['tmp_name'][$i],
                'name' => (string) $name,
                'safe' => bin2hex(random_bytes(8)) . '__' . substr($base, 0, 80) . ($ext !== '' ? '~' . $ext : '') . '.upload',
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
        $name = isset($parts[1]) ? $parts[1] : $parts[0];
        // Older files were stored with their own extension and need no change.
        if (substr($name, -7) === '.upload') {
            $name = str_replace('~', '.', substr($name, 0, -7));
        }
        return $name;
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
        history_attachment_stream($files[$index], history_attachment_name($files[$index]));
    }
}

if (!function_exists('history_attachment_view_type')) {
    // Types the browser can show without running anything from the file. No html or svg.
    function history_attachment_view_type($name)
    {
        $types = array(
            'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif',
            'webp' => 'image/webp', 'bmp' => 'image/bmp', 'pdf' => 'application/pdf',
            'txt' => 'text/plain; charset=UTF-8', 'log' => 'text/plain; charset=UTF-8', 'csv' => 'text/plain; charset=UTF-8',
            'mp4' => 'video/mp4', 'webm' => 'video/webm', 'mp3' => 'audio/mpeg', 'wav' => 'audio/wav',
        );
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        return isset($types[$ext]) ? $types[$ext] : '';
    }
}

if (!function_exists('history_attachment_stream')) {
    // A download unless $view is asked for a viewable type. Read in chunks so a large video does not hit the memory limit.
    function history_attachment_stream($path, $name, $view = false)
    {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        $name = str_replace(array('"', "\r", "\n"), '', $name);
        $type = $view ? history_attachment_view_type($name) : '';
        header('Content-Type: ' . ($type !== '' ? $type : 'application/octet-stream'));
        header('Content-Disposition: ' . ($type !== '' ? 'inline' : 'attachment') . '; filename="' . $name . '"; filename*=UTF-8\'\'' . rawurlencode($name));
        header('Content-Length: ' . filesize($path));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store');
        readfile($path);
        exit;
    }
}
