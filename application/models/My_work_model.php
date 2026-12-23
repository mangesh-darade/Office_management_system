<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Second Brain items. They are rows of the tasks table (with task_assignees, task_activity,
 * task_comments and task_attachments); the screens still use the old field names below.
 */
class My_work_model extends CI_Model
{
    private $table = 'tasks';

    public function __construct()
    {
        parent::__construct();
        $this->load->database();
        $this->load->model('Task_model');
    }

    /**
     * Columns for a Second Brain row: tasks.* plus the old names the screens read.
     *
     * @param string $alias
     * @return string
     */
    public function select_fields($alias = 'w')
    {
        return $alias . '.*, ' . $alias . '.description AS details, ' . $alias . '.assigned_to AS created_for, '
            . $alias . '.reference_url AS url, ' . $alias . '.completed_at AS closed_at';
    }

    /**
     * Turn a Second Brain payload into tasks columns.
     *
     * @param array $data
     * @return array
     */
    private function _task_columns(array $data)
    {
        $names = array(
            'details'     => 'description',
            'created_for' => 'assigned_to',
            'url'         => 'reference_url',
            'closed_at'   => 'completed_at',
        );
        foreach ($names as $old => $new) {
            if (array_key_exists($old, $data)) {
                $data[$new] = $data[$old];
                unset($data[$old]);
            }
        }
        // Files are kept in task_attachments only.
        unset($data['attachment_original'], $data['attachment_stored'], $data['task_id']);
        if (array_key_exists('project_id', $data) && empty($data['project_id'])) {
            $data['project_id'] = 0;
        }
        if (isset($data['is_urgent']) && isset($data['is_important'])) {
            if ((int) $data['is_urgent'] === 1) {
                $data['priority'] = 'urgent';
            } elseif ((int) $data['is_important'] === 1) {
                $data['priority'] = 'high';
            } else {
                $data['priority'] = 'medium';
            }
        }
        return $data;
    }

    public function find($id)
    {
        return $this->db->select($this->select_fields(), false)
            ->from($this->table . ' w')
            ->where('w.id', (int) $id)
            ->get()
            ->row();
    }

    public function insert(array $data)
    {
        $now = date('Y-m-d H:i:s');
        $data = $this->_task_columns($data);
        $data['created_at'] = $now;
        $data['updated_at'] = $now;
        if (!isset($data['project_id'])) {
            $data['project_id'] = 0;
        }
        if (!empty($data['status'])) {
            $CI =& get_instance();
            $CI->load->helper('my_works_status');
            if (my_works_status_is_closed($data['status'])) {
                $data['completed_at'] = $now;
            }
        }
        $this->db->insert($this->table, $data);
        return (int) $this->db->insert_id();
    }

    public function update($id, array $data)
    {
        $data = $this->_task_columns($data);
        $data['updated_at'] = date('Y-m-d H:i:s');
        $old = $this->db->select('is_urgent, is_important, completed_at')
            ->where('id', (int) $id)->get($this->table)->row();
        // Keep the priority set on the task screen unless urgent / important changed here.
        if ($old && isset($data['is_urgent'], $data['is_important'])
            && (int) $data['is_urgent'] === (int) $old->is_urgent
            && (int) $data['is_important'] === (int) $old->is_important) {
            unset($data['priority']);
        }
        if (isset($data['status'])) {
            $CI =& get_instance();
            $CI->load->helper('my_works_status');
            if (!my_works_status_is_closed($data['status'])) {
                $data['completed_at'] = null;
            } elseif (!$old || empty($old->completed_at)) {
                $data['completed_at'] = date('Y-m-d H:i:s');
            }
        }
        $this->db->where('id', (int) $id)->update($this->table, $data);
        return $this->db->affected_rows() >= 0;
    }

    public function delete($id)
    {
        $id = (int) $id;
        $this->db->where('task_id', $id)->delete('task_attachments');
        $this->db->where('task_id', $id)->delete('task_comments');
        $this->db->where('task_id', $id)->delete('task_activity');
        $this->db->where('task_id', $id)->delete('task_assignees');
        $this->db->where('id', $id)->delete($this->table);
        return $this->db->affected_rows() > 0;
    }

    /**
     * Attachment rows with the names the screens read: stored_name is the path under the site root.
     *
     * @return string
     */
    private function _attachment_fields()
    {
        return 'a.id, a.task_id AS work_id, a.file_name AS original_name, a.file_path AS stored_name, '
            . 'a.size_bytes AS file_size, a.created_at';
    }

    public function list_attachments($work_id)
    {
        $work_id = (int) $work_id;
        if ($work_id < 1) {
            return array();
        }
        return $this->db->select($this->_attachment_fields(), false)
            ->from('task_attachments a')
            ->where('a.task_id', $work_id)
            ->order_by('a.id', 'ASC')
            ->get()
            ->result();
    }

    public function find_attachment($work_id, $attachment_id)
    {
        $work_id = (int) $work_id;
        $attachment_id = (int) $attachment_id;
        if ($work_id < 1 || $attachment_id < 1) {
            return null;
        }
        return $this->db->select($this->_attachment_fields(), false)
            ->from('task_attachments a')
            ->where('a.id', $attachment_id)
            ->where('a.task_id', $work_id)
            ->get()
            ->row();
    }

    /**
     * @param int    $work_id
     * @param string $original_name
     * @param string $file_path Path under the site root, e.g. uploads/my_works/abc.png
     * @param int    $file_size
     * @return int
     */
    public function insert_attachment($work_id, $original_name, $file_path, $file_size = 0)
    {
        $this->db->insert('task_attachments', array(
            'task_id'     => (int) $work_id,
            'file_name'   => (string) $original_name,
            'file_path'   => (string) $file_path,
            'size_bytes'  => (int) $file_size,
            'uploaded_by' => (int) $this->session->userdata('user_id'),
            'created_at'  => date('Y-m-d H:i:s'),
        ));
        return (int) $this->db->insert_id();
    }

    public function delete_attachment($work_id, $attachment_id)
    {
        $work_id = (int) $work_id;
        $attachment_id = (int) $attachment_id;
        if ($work_id < 1 || $attachment_id < 1) {
            return false;
        }
        $this->db->where('id', $attachment_id)->where('task_id', $work_id)->delete('task_attachments');
        return $this->db->affected_rows() > 0;
    }

    /**
     * Second Brain history line, saved in task_activity.
     *
     * @return int task_activity id
     */
    public function log_activity($work_id, $user_id, $action, $detail = '')
    {
        $action = (string) $action;
        $detail = (string) $detail;
        $labels = array('status' => 'Status', 'lane' => 'Lane', 'due_date' => 'Due date', 'priority' => 'Priority');
        if (isset($labels[$action]) && $detail !== '' && strpos($detail, ':') === false) {
            $detail = $labels[$action] . ': ' . $detail;
        }
        $task_action = 'updated';
        if ($action === 'created') {
            $task_action = 'created';
        } elseif ($action === 'status' || $action === 'status_changed') {
            $task_action = 'status_changed';
        } elseif ($action === 'reassigned' || $action === 'assigned') {
            $task_action = 'assigned';
        } elseif ($action === 'note' || $action === 'comment') {
            $task_action = 'commented';
        } elseif ($action === 'attachment') {
            $task_action = 'attachment_added';
        }
        return $this->Task_model->log_activity($work_id, $user_id, $task_action, null, array('detail' => $detail));
    }

    public function distinct_tags_scoped($scope_callback = null, $limit = 50)
    {
        $this->db->select('w.tag');
        $this->db->from($this->table . ' w');
        $this->db->where('w.tag IS NOT NULL', null, false);
        $this->db->where('w.tag !=', '');
        if (is_callable($scope_callback)) {
            call_user_func($scope_callback);
        }
        $this->db->group_by('w.tag');
        $this->db->order_by('w.tag', 'ASC');
        $this->db->limit((int) $limit);
        $rows = $this->db->get()->result();
        $tags = array();
        foreach ($rows as $r) {
            if (!empty($r->tag)) {
                foreach (my_works_parse_tags($r->tag) as $t) {
                    $tags[$t] = $t;
                }
            }
        }
        sort($tags);
        return array_values($tags);
    }

    public function list_history($work_id)
    {
        return $this->Task_model->list_history((int) $work_id);
    }
}
