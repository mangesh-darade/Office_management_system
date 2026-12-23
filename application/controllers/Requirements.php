<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Requirements extends CI_Controller {
    public function __construct(){
        parent::__construct();
        $this->load->database();
        $this->load->helper(['url','form','permission','hierarchy_filter','schema_columns','types','validation','multi_assignee']);
        $this->load->model('Type_model', 'module_types');
        $this->load->library(['session','upload']);
        
        // RBAC Audit: Centralized module access check
        require_controller_access('requirements', true);
        
        $this->ensure_schema();
        $this->load->model(['Requirement_model'=>'requirements','Client_model'=>'clients']);
    }

    private function ensure_schema() {
        $this->load->helper('requirements_schema');
        requirements_schema_ensure($this->db);
        multi_assignees_ensure_schema($this->db);
    }

    private function _requirement_type_options()
    {
        return module_type_options_resolved('requirements');
    }

    private function _requirement_create_redirect_path()
    {
        $redirect = '';
        if ($this->input->method() === 'post') {
            $redirect = trim((string) $this->input->post('redirect'));
        }
        if ($redirect === '') {
            $redirect = trim((string) $this->input->get('redirect'));
        }
        if ($redirect === '' || strpos($redirect, '://') !== false) {
            return '';
        }
        if ($redirect[0] === '/') {
            return ltrim($redirect, '/');
        }
        return $redirect;
    }

    private function _redirect_requirement_create_form($redirect_path = '')
    {
        $url = 'requirements/create';
        if ($redirect_path !== '') {
            $url .= '?redirect=' . rawurlencode($redirect_path);
        }
        redirect($url);
    }

    private function _resolve_requirement_type($posted, $fallback = 'new_feature')
    {
        $type = module_type_validate_code($posted, 'requirements', false, $fallback);
        return $type === false ? $fallback : $type;
    }

    // GET /requirements
    public function index(){
        require_module_access(['requirements_list', 'requirements'], true);
        $filters = [
            'status' => $this->input->get('status'),
            'priority' => $this->input->get('priority'),
            'requirement_type' => $this->input->get('requirement_type'),
            'client_id' => $this->input->get('client_id'),
            'assigned_to' => $this->input->get('assigned_to'),
            'search' => $this->input->get('q'),
        ];
        $rows = $this->requirements->get_requirements($filters, null, 0);
        $clients = $this->requirements->get_clients_for_filter(true);
        $members = $this->requirements->get_team_members(true);
        $assignee_names_map = array();
        if (!empty($rows) && function_exists('multi_assignees_names_map')) {
            $req_ids = array();
            foreach ($rows as $row) {
                if (!empty($row->id)) {
                    $req_ids[] = (int) $row->id;
                }
            }
            $assignee_names_map = multi_assignees_names_map('requirement_assignees', 'requirement_id', $req_ids);
        }
        $this->load->view('requirements/index', [
            'rows'=>$rows,
            'filters'=>$filters,
            'clients'=>$clients,
            'members'=>$members,
            'requirement_types'=>$this->_requirement_type_options(),
            'assignee_names_map' => $assignee_names_map,
            'inline_clients' => $this->requirements->get_clients_for_filter(false),
            'inline_members' => $this->requirements->get_team_members(false),
        ]);
    }

    // GET/POST /requirements/create
    public function create(){
        require_module_access(['requirements_add', 'requirements'], true);
        $redirect_path = $this->_requirement_create_redirect_path();
        if ($this->input->method() === 'post'){
            $owner_raw = $this->input->post('owner_id');
            if ($owner_raw === '' || $owner_raw === null) {
                $this->session->set_flashdata('error', 'Owner is required.');
                $this->_redirect_requirement_create_form($redirect_path);
                return;
            }
            $received_date = $this->input->post('received_date') ?: date('Y-m-d');
            $expected_delivery_date = $this->input->post('expected_delivery_date') ?: null;
            
            // Server-side date validation
            if ($received_date && $expected_delivery_date && $expected_delivery_date < $received_date) {
                $this->session->set_flashdata('error', 'Expected delivery date must be on or after received date.');
                $this->_redirect_requirement_create_form($redirect_path);
                return;
            }

            $reference_url = normalize_optional_url($this->input->post('reference_url'));
            if ($reference_url === false) {
                $this->session->set_flashdata('error', 'Please enter a valid URL or leave it blank.');
                $this->_redirect_requirement_create_form($redirect_path);
                return;
            }
            
            $assignee_ids = multi_assignees_normalize_ids($this->input->post('assigned_to'));
            $primary_assignee = multi_assignees_primary($assignee_ids);
            $client_id_raw = $this->input->post('client_id');
            $client_id = ($client_id_raw !== '' && $client_id_raw !== null) ? (int) $client_id_raw : null;
            if ($client_id !== null && $client_id < 1) {
                $client_id = null;
            }

            $data = [
                'req_number' => $this->generate_req_number(),
                'client_id' => $client_id,
                'project_id' => $this->input->post('project_id') !== '' ? (int)$this->input->post('project_id') : null,
                'title' => trim($this->input->post('title')),
                'description' => $this->input->post('description'),
                'requirement_type' => $this->_resolve_requirement_type($this->input->post('requirement_type')),
                'priority' => $this->input->post('priority') ?: 'medium',
                'status' => $this->input->post('status') ?: 'received',
                'expected_delivery_date' => $expected_delivery_date,
                'received_date' => $received_date,
                'owner_id' => (int)$owner_raw,
                'assigned_to' => $primary_assignee,
                'created_by' => (int)$this->session->userdata('user_id'),
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s'),
                'reference_url' => $reference_url,
            ];
            $id = $this->requirements->create_requirement($data);
            multi_assignees_sync('requirement_assignees', 'requirement_id', (int) $id, $assignee_ids);
            // create initial version 1
            $this->requirements->create_version($id, 1, $data);
            $this->requirements->log_activity((int) $id, (int) $this->session->userdata('user_id'), 'created', 'Requirement created');
            
            // Notify owner + all assignees: in-app + SMTP email with portal link (NOT Google Calendar)
            $notify_users = [];
            if (isset($data['owner_id']) && (int)$data['owner_id'] > 0) {
                $notify_users[] = (int)$data['owner_id'];
            }
            foreach ($assignee_ids as $aid) {
                $aid = (int) $aid;
                if ($aid > 0 && !in_array($aid, $notify_users, true)) {
                    $notify_users[] = $aid;
                }
            }
            
            if (!empty($notify_users)) {
                $req_number = isset($data['req_number']) ? $data['req_number'] : 'REQ-'.date('Y').'-'.str_pad($id, 5, '0', STR_PAD_LEFT);
                $req_title = isset($data['title']) ? mb_substr($data['title'], 0, 80) : 'New Requirement';
                $view_url = site_url('requirements/view/'.$id);
                $email_data = (object) array(
                    'id' => (int) $id,
                    'req_number' => $req_number,
                    'title' => $req_title,
                    'priority' => isset($data['priority']) ? $data['priority'] : '',
                    'status' => isset($data['status']) ? $data['status'] : '',
                    'expected_delivery_date' => isset($data['expected_delivery_date']) ? $data['expected_delivery_date'] : '',
                    'assigned_to' => isset($data['assigned_to']) ? (int) $data['assigned_to'] : 0,
                );

                if (!function_exists('send_user_notification_email')) {
                    $this->load->helper('email_settings');
                }
                $this->load->helper('notification');
                
                foreach ($notify_users as $uid) {
                    if (function_exists('create_notification')) {
                        create_notification(
                            $uid,
                            'New requirement assigned: '.$req_number,
                            'You have been assigned to requirement: '.$req_title,
                            'info',
                            'requirements',
                            (int) $id,
                            $view_url
                        );
                    }
                    send_user_notification_email($uid, 'requirements', 'created', $email_data);
                }
            }
            // attachments (optional)
            if (!empty($_FILES['attachments']['name'][0])){
                $upload_path = FCPATH.'uploads/requirements/';
                if (!is_dir($upload_path)) { @mkdir($upload_path, 0755, true); }
                $config = [
                    'upload_path' => $upload_path,
                    'allowed_types' => 'pdf|doc|docx|xls|xlsx|ppt|pptx|jpg|jpeg|png|gif|zip',
                    'max_size' => 10240,
                    'encrypt_name' => true,
                ];
                $this->upload->initialize($config);
                $count = count($_FILES['attachments']['name']);
                for ($i=0; $i<$count; $i++){
                    $_FILES['file']['name'] = $_FILES['attachments']['name'][$i];
                    $_FILES['file']['type'] = $_FILES['attachments']['type'][$i];
                    $_FILES['file']['tmp_name'] = $_FILES['attachments']['tmp_name'][$i];
                    $_FILES['file']['error'] = $_FILES['attachments']['error'][$i];
                    $_FILES['file']['size'] = $_FILES['attachments']['size'][$i];
                    if ($this->upload->do_upload('file')){
                        $up = $this->upload->data();
                        $this->requirements->add_attachment([
                            'requirement_id' => (int)$id,
                            'file_name' => $up['file_name'],
                            'original_name' => $_FILES['file']['name'],
                            'file_path' => 'uploads/requirements/'.$up['file_name'],
                            'file_size' => $up['file_size'],
                            'file_type' => $up['file_type'],
                            'uploaded_by' => (int)$this->session->userdata('user_id'),
                            'uploaded_at' => date('Y-m-d H:i:s'),
                        ]);
                    }
                }
            }
            $this->session->set_flashdata('success','Requirement created');
            if ($redirect_path !== '') {
                $this->load->helper('my_works');
                redirect(my_works_safe_redirect($redirect_path, 'my-works'));
                return;
            }
            redirect('requirements/view/'.$id);
            return;
        }
        $clients = $this->clients->get_clients([], null, 0);
        $members = $this->requirements->get_team_members();
        $projects = [];
        if ($this->db->table_exists('projects')) {
            $this->db->select('id,name')->from('projects');
            data_scope_apply_project_scope($this->db, 'projects');
            $projects = $this->db->order_by('name','ASC')->get()->result();
        }
        
        // Load statuses from database
        $this->load->model('Status_model', 'statuses');
        $statuses_list = $this->statuses->get_by_type('requirements', true);
        
        $this->load->view('requirements/create', [
            'clients'=>$clients,
            'members'=>$members,
            'projects'=>$projects,
            'statuses'=>$statuses_list,
            'requirement_types'=>$this->_requirement_type_options(),
            'redirect_path' => $redirect_path,
        ]);
    }

    // GET/POST /requirements/edit/{id}
    public function edit($id){
        require_module_access(['requirements_edit', 'requirements'], true);
        $row = $this->requirements->get_requirement((int)$id);
        if (!$row) { show_404(); }
        if ($this->input->method() === 'post'){
            $owner_raw = $this->input->post('owner_id');
            if ($owner_raw === '' || $owner_raw === null) {
                $this->session->set_flashdata('error', 'Owner is required.');
                redirect('requirements/edit/'.$id);
                return;
            }
            $received_date = $this->input->post('received_date') ?: $row->received_date;
            $expected_delivery_date = $this->input->post('expected_delivery_date') ?: null;
            
            // Server-side date validation
            if ($received_date && $expected_delivery_date && $expected_delivery_date < $received_date) {
                $this->session->set_flashdata('error', 'Expected delivery date must be on or after received date.');
                redirect('requirements/edit/'.$id);
                return;
            }

            $reference_url = normalize_optional_url($this->input->post('reference_url'));
            if ($reference_url === false) {
                $this->session->set_flashdata('error', 'Please enter a valid URL or leave it blank.');
                redirect('requirements/edit/'.$id);
                return;
            }
            
            $assignee_ids = multi_assignees_normalize_ids($this->input->post('assigned_to'));
            $primary_assignee = multi_assignees_primary($assignee_ids);
            $old_assignee_ids = multi_assignees_resolve_for_edit(
                'requirement_assignees',
                'requirement_id',
                (int) $id,
                isset($row->assigned_to) ? $row->assigned_to : null
            );

            $data = [
                'client_id' => ($this->input->post('client_id') !== '' && $this->input->post('client_id') !== null && (int) $this->input->post('client_id') > 0)
                    ? (int) $this->input->post('client_id')
                    : null,
                'project_id' => $this->input->post('project_id') !== '' ? (int)$this->input->post('project_id') : null,
                'title' => trim($this->input->post('title')),
                'description' => $this->input->post('description'),
                'requirement_type' => $this->_resolve_requirement_type($this->input->post('requirement_type'), isset($row->requirement_type) ? $row->requirement_type : 'new_feature'),
                'priority' => $this->input->post('priority') ?: $row->priority,
                'status' => $this->input->post('status') ?: $row->status,
                'expected_delivery_date' => $expected_delivery_date,
                'received_date' => $received_date,
                'owner_id' => $this->input->post('owner_id') !== '' ? (int)$this->input->post('owner_id') : null,
                'assigned_to' => $primary_assignee,
                'updated_at' => date('Y-m-d H:i:s'),
                'reference_url' => $reference_url,
            ];
            // Check if status / assignee changed
            $old_status = $row->status;
            $new_status = $data['status'] ?: $row->status;
            $status_changed = ($old_status !== $new_status);
            $new_assignee = isset($data['assigned_to']) ? (int) $data['assigned_to'] : 0;
            $added_assignees = array_values(array_diff($assignee_ids, $old_assignee_ids));
            $assignee_changed = !empty($added_assignees);
            
            $this->requirements->update_requirement((int)$id, $data);
            multi_assignees_sync('requirement_assignees', 'requirement_id', (int) $id, $assignee_ids);
            // compute next version number
            $nextVer = $this->requirements->next_version_no((int)$id);
            $verData = $data;
            $verData['created_by'] = (int)$this->session->userdata('user_id');
            $verData['created_at'] = date('Y-m-d H:i:s');
            $this->requirements->create_version((int)$id, $nextVer, $verData);

            $uid = (int) $this->session->userdata('user_id');
            $change_lines = $this->requirements->build_change_details($row, $data);
            if (!empty($change_lines)) {
                $this->requirements->log_activity((int) $id, $uid, 'updated', implode('; ', $change_lines));
            } else {
                $this->requirements->log_activity((int) $id, $uid, 'updated', 'Details updated');
            }
            if ($status_changed) {
                $this->requirements->log_activity((int) $id, $uid, 'status', $old_status . ' → ' . $new_status);
            }
            if ($assignee_changed) {
                $old_primary = !empty($old_assignee_ids) ? (int) $old_assignee_ids[0] : (int) (isset($row->assigned_to) ? $row->assigned_to : 0);
                $this->requirements->log_activity(
                    (int) $id,
                    $uid,
                    'reassigned',
                    'Assignee: ' . $this->requirements->user_display_name($old_primary) . ' → ' . $this->requirements->user_display_name($new_assignee)
                );
            }
            
            $req_number = isset($row->req_number) ? $row->req_number : '#'.$id;
            $req_title = isset($data['title']) ? mb_substr($data['title'], 0, 80) : (isset($row->title) ? mb_substr($row->title, 0, 80) : 'Requirement');
            $view_url = site_url('requirements/view/'.$id);
            if (!function_exists('send_user_notification_email')) {
                $this->load->helper('email_settings');
            }
            $this->load->helper('notification');

            // Newly added assignees: SMTP email + link (not Google Calendar)
            if ($assignee_changed) {
                $email_data = (object) array(
                    'id' => (int) $id,
                    'req_number' => $req_number,
                    'title' => $req_title,
                    'priority' => isset($data['priority']) ? $data['priority'] : '',
                    'status' => $new_status,
                    'assigned_to' => $new_assignee,
                );
                foreach ($added_assignees as $notify_uid) {
                    $notify_uid = (int) $notify_uid;
                    if ($notify_uid < 1) {
                        continue;
                    }
                    if (function_exists('create_notification')) {
                        create_notification(
                            $notify_uid,
                            'Requirement assigned: '.$req_number,
                            'You have been assigned to requirement: '.$req_title,
                            'info',
                            'requirements',
                            (int) $id,
                            $view_url
                        );
                    }
                    send_user_notification_email($notify_uid, 'requirements', 'created', $email_data);
                }
            }

            // Status change: notify NEW owner/assignees/creator via SMTP + link
            if ($status_changed) {
                $notify_users = [];
                $new_owner = isset($data['owner_id']) ? (int) $data['owner_id'] : (isset($row->owner_id) ? (int) $row->owner_id : 0);
                if ($new_owner > 0) {
                    $notify_users[] = $new_owner;
                }
                foreach ($assignee_ids as $aid) {
                    $aid = (int) $aid;
                    if ($aid > 0 && !in_array($aid, $notify_users, true)) {
                        $notify_users[] = $aid;
                    }
                }
                if (isset($row->created_by) && (int)$row->created_by > 0 && !in_array((int)$row->created_by, $notify_users, true)) {
                    $notify_users[] = (int)$row->created_by;
                }
                // If we already emailed new assignees for reassignment in same save, skip duplicate status email to them
                if ($assignee_changed) {
                    $notify_users = array_values(array_filter($notify_users, function ($uid) use ($added_assignees) {
                        return !in_array((int) $uid, $added_assignees, true);
                    }));
                }

                $status_from = ucwords(str_replace('_', ' ', $old_status));
                $status_to = ucwords(str_replace('_', ' ', $new_status));
                $email_data = (object) array(
                    'id' => (int) $id,
                    'req_number' => $req_number,
                    'title' => $req_title,
                    'status' => $new_status,
                    'status_from' => $status_from,
                    'status_to' => $status_to,
                    'assigned_to' => $new_assignee,
                );
                foreach ($notify_users as $uid) {
                    if (function_exists('create_notification')) {
                        create_notification(
                            $uid,
                            'Requirement status changed: '.$req_number,
                            'Status changed from "'.$status_from.'" to "'.$status_to.'" for: '.$req_title,
                            'info',
                            'requirements',
                            (int) $id,
                            $view_url
                        );
                    }
                    send_user_notification_email($uid, 'requirements', 'status_changed', $email_data);
                }
            }
            
            $this->session->set_flashdata('success','Requirement updated');
            redirect('requirements/view/'.$id);
            return;
        }
        $clients = $this->clients->get_clients([], null, 0);
        $members = $this->requirements->get_team_members();
        $projects = [];
        if ($this->db->table_exists('projects')) {
            $this->db->select('id,name')->from('projects');
            data_scope_apply_project_scope($this->db, 'projects');
            $projects = $this->db->order_by('name','ASC')->get()->result();
        }
        
        // Load statuses from database
        $this->load->model('Status_model', 'statuses');
        $statuses_list = $this->statuses->get_by_type('requirements', true);
        
        $this->load->view('requirements/edit', [
            'row'=>$row,
            'clients'=>$clients,
            'members'=>$members,
            'projects'=>$projects,
            'statuses'=>$statuses_list,
            'requirement_types'=>$this->_requirement_type_options(),
            'assigned_user_ids' => multi_assignees_resolve_for_edit(
                'requirement_assignees',
                'requirement_id',
                (int) $id,
                isset($row->assigned_to) ? $row->assigned_to : null
            ),
        ]);
    }

    // GET /requirements/view/{id}
    public function view($id){
        require_module_access(['requirements_view', 'requirements'], true);
        $req = $this->requirements->get_requirement((int)$id);
        if (!$req) { show_404(); }
        $attachments = $this->requirements->get_attachments((int)$id);
        $type = $this->input->get('type');
        $versions = $this->requirements->get_versions((int)$id, $type);
        $comments = $this->requirements->get_requirement_comments((int)$id);
        $history = $this->requirements->list_history((int) $id);
        $assignee_names_map = multi_assignees_names_map('requirement_assignees', 'requirement_id', array((int) $id));
        $this->load->view('requirements/view', [
            'req'=>$req,
            'attachments'=>$attachments,
            'versions'=>$versions,
            'comments'=>$comments,
            'history' => $history,
            'type_filter'=>$type,
            'requirement_types'=>$this->_requirement_type_options(),
            'assignee_names' => isset($assignee_names_map[(int) $id]) ? $assignee_names_map[(int) $id] : array(),
        ]);
    }

    // GET /requirements/version/{versionId}
    public function version($versionId){
        require_module_access(['requirements_view', 'requirements'], true);
        $ver = $this->requirements->get_version_by_id((int)$versionId);
        if (!$ver) { show_404(); }
        $req = $this->requirements->get_requirement((int)$ver->requirement_id);
        $prev = $this->requirements->get_previous_version((int)$ver->requirement_id, (int)$ver->version_no);
        $this->load->view('requirements/version', [
            'req' => $req,
            'ver' => $ver,
            'prev' => $prev
        ]);
    }

    private function generate_req_number(){
        $year = date('Y');
        $prefix = 'REQ-'.$year.'-';
        $row = $this->db->like('req_number',$prefix,'after')->order_by('id','DESC')->limit(1)->get('requirements')->row();
        $num = 0;
        if ($row && isset($row->req_number)){
            $tail = substr($row->req_number, -5);
            if (ctype_digit($tail)) { $num = (int)$tail; }
        }
        $num++;
        return $prefix.str_pad($num, 5, '0', STR_PAD_LEFT);
    }

    // GET /requirements/board
    public function board(){
        require_module_access(['requirements_board', 'requirements'], true);
        $columns = module_status_codes('requirements');
        $data = array();
        foreach ($columns as $st){
            $data[$st] = $this->requirements->get_requirements(array('status'=>$st), null, 0);
        }
        $this->load->view('requirements/board', array('columns'=>$data));
    }

    // GET /requirements/calendar
    public function calendar(){
        require_module_access(['requirements_calendar', 'requirements'], true);
        $rows = $this->requirements->get_requirements(array(), null, 0);
        $this->load->view('requirements/calendar', array('rows'=>$rows));
    }

    // GET/POST /requirements/import
    public function import()
    {
        require_module_access(['requirements_add', 'requirements'], true);
        if ($this->input->method() === 'post') {
            $user_id = (int) $this->session->userdata('user_id');
            if (!$user_id) {
                redirect('login');
                return;
            }
            $this->load->helper('csv_import');
            $opened = csv_import_open('file');
            if (!$opened['ok']) {
                csv_import_fail_redirect($opened['error'], 'requirements/import');
                return;
            }
            $columns = csv_import_require_columns($opened['map'], array('title', 'client_name'));
            if (!$columns['ok']) {
                fclose($opened['handle']);
                csv_import_fail_redirect($columns['error'], 'requirements/import');
                return;
            }
            $inserted = 0;
            $skipped = 0;
            $row_errors = array();
            $client_cache = array();
            $project_cache = array();
            $line = 1;
            $allowed_priority = array('low', 'medium', 'high', 'critical', 'urgent');
            $allowed_status = module_status_codes('requirements');
            $prev_debug = $this->db->db_debug;
            $this->db->db_debug = false;
            while (($row = fgetcsv($opened['handle'])) !== false) {
                $line++;
                $title = csv_import_get($opened['map'], $row, 'title');
                if ($title === '') {
                    $skipped++;
                    csv_import_add_row_error($row_errors, $line, 'Missing requirement title.');
                    continue;
                }
                $client_name = csv_import_get_any($opened['map'], $row, array('client_name', 'client'), '');
                $client_id = csv_import_resolve_client_id($this->db, $client_name, $client_cache);
                if ($client_id <= 0) {
                    $skipped++;
                    csv_import_add_row_error($row_errors, $line, 'Unknown client name or code.');
                    continue;
                }
                $project_id = null;
                $project_name = csv_import_get_any($opened['map'], $row, array('project_name', 'project'), '');
                if ($project_name !== '') {
                    $resolved_project = csv_import_resolve_project_id($this->db, $opened['map'], $row, $project_cache);
                    if ($resolved_project <= 0) {
                        $skipped++;
                        csv_import_add_row_error($row_errors, $line, 'Unknown project name or code.');
                        continue;
                    }
                    $project_id = $resolved_project;
                }
                $priority = csv_import_validate_enum(
                    csv_import_get($opened['map'], $row, 'priority', 'medium'),
                    $allowed_priority,
                    'medium',
                    $row_errors,
                    $line,
                    'priority'
                );
                if ($priority === false) {
                    $skipped++;
                    continue;
                }
                if ($priority === 'urgent') {
                    $priority = 'critical';
                }
                $status = csv_import_validate_enum(
                    csv_import_get($opened['map'], $row, 'status', 'received'),
                    $allowed_status,
                    'received',
                    $row_errors,
                    $line,
                    'status'
                );
                if ($status === false) {
                    $skipped++;
                    continue;
                }
                $data = array(
                    'req_number' => $this->generate_req_number(),
                    'client_id' => $client_id,
                    'project_id' => $project_id,
                    'title' => $title,
                    'description' => csv_import_get($opened['map'], $row, 'description', null) ?: null,
                    'requirement_type' => $this->_resolve_requirement_type(csv_import_get($opened['map'], $row, 'requirement_type', 'new_feature')),
                    'priority' => $priority,
                    'status' => $status,
                    'received_date' => csv_import_get($opened['map'], $row, 'received_date', date('Y-m-d')) ?: date('Y-m-d'),
                    'expected_delivery_date' => csv_import_get($opened['map'], $row, 'expected_delivery_date', null) ?: null,
                    'owner_id' => $user_id,
                    'assigned_to' => null,
                    'created_by' => $user_id,
                    'created_at' => date('Y-m-d H:i:s'),
                    'updated_at' => date('Y-m-d H:i:s'),
                );
                $id = $this->requirements->create_requirement($data);
                if ($id) {
                    $this->requirements->create_version((int) $id, 1, $data);
                    $inserted++;
                } else {
                    $skipped++;
                    $db_error = $this->db->error();
                    $reason = !empty($db_error['message']) ? $db_error['message'] : 'Database insert failed.';
                    csv_import_add_row_error($row_errors, $line, $reason);
                    log_message('error', 'Requirement import error: ' . $reason);
                }
            }
            $this->db->db_debug = $prev_debug;
            fclose($opened['handle']);
            csv_import_finish($inserted, $skipped, $row_errors, 'requirements', 'requirements', 'requirements/import');
            return;
        }
        $this->load->view('requirements/import');
    }

    // POST /requirements/inline-save — quick add / edit from the list (JSON)
    public function inline_save()
    {
        $json = function ($ok, $data = array(), $err = '', $code = 200) {
            $this->output->set_status_header($code)->set_content_type('application/json')
                ->set_output(json_encode(array_merge(array('ok' => (bool) $ok, 'error' => $err), $data)));
        };
        if ($this->input->method() !== 'post') {
            return $json(false, array(), 'Invalid request', 405);
        }
        $uid = (int) $this->session->userdata('user_id');
        if ($uid < 1) {
            return $json(false, array(), 'Not authenticated', 401);
        }

        $id = (int) $this->input->post('id');
        $title = trim((string) $this->input->post('title'));
        $status = trim((string) $this->input->post('status'));
        $priority = trim((string) $this->input->post('priority'));
        $client_id = (int) $this->input->post('client_id');
        $assigned = (int) $this->input->post('assigned_to');
        $expected = trim((string) $this->input->post('expected_delivery_date'));

        $allowed_status = module_status_codes('requirements');
        $allowed_priority = array('low', 'medium', 'high', 'critical');
        if (!in_array($status, $allowed_status, true)) {
            $status = 'received';
        }
        if (!in_array($priority, $allowed_priority, true)) {
            $priority = 'medium';
        }
        $expected = preg_match('/^\d{4}-\d{2}-\d{2}$/', $expected) ? $expected : null;
        if ($title === '') {
            return $json(false, array(), 'Title is required', 400);
        }
        $now = date('Y-m-d H:i:s');

        if ($id > 0) {
            if (!has_module_access('requirements_edit') && !has_module_access('requirements')) {
                return $json(false, array(), 'Access denied', 403);
            }
            $req = $this->requirements->get_requirement($id);
            if (!$req) {
                return $json(false, array(), 'Requirement not found', 404);
            }
            $data = array(
                'title' => $title,
                'status' => $status,
                'priority' => $priority,
                'client_id' => $client_id > 0 ? $client_id : null,
                'expected_delivery_date' => $expected,
                'updated_at' => $now,
            );
            $assignee_changed = ((int) $req->assigned_to !== $assigned) && ($assigned > 0 || (int) $req->assigned_to > 0);
            if ($assignee_changed) {
                $data['assigned_to'] = $assigned > 0 ? $assigned : null;
            }
            $this->requirements->update_requirement($id, $data);
            if ($assignee_changed) {
                multi_assignees_sync('requirement_assignees', 'requirement_id', $id, $assigned > 0 ? array($assigned) : array());
            }
            $changes = array();
            foreach (array('title' => 'Title', 'status' => 'Status', 'priority' => 'Priority') as $k => $label) {
                if ((string) $req->$k !== (string) $data[$k]) {
                    $changes[] = $label . ': ' . $req->$k . ' → ' . $data[$k];
                }
            }
            if ($assignee_changed) {
                $changes[] = 'Reassigned';
            }
            if (!empty($changes)) {
                $this->requirements->log_activity($id, $uid, 'updated', implode('; ', $changes));
            }
            $new_id = $id;
            $req_number = $req->req_number;
        } else {
            if (!has_module_access('requirements_add') && !has_module_access('requirements')) {
                return $json(false, array(), 'Access denied', 403);
            }
            $req_number = $this->generate_req_number();
            $data = array(
                'req_number' => $req_number,
                'client_id' => $client_id > 0 ? $client_id : null,
                'title' => $title,
                'description' => null,
                'requirement_type' => $this->_resolve_requirement_type('new_feature'),
                'priority' => $priority,
                'status' => $status,
                'received_date' => date('Y-m-d'),
                'expected_delivery_date' => $expected,
                'owner_id' => $uid,
                'assigned_to' => $assigned > 0 ? $assigned : null,
                'created_by' => $uid,
                'created_at' => $now,
                'updated_at' => $now,
            );
            $new_id = $this->requirements->create_requirement($data);
            if (!$new_id) {
                return $json(false, array(), 'Save failed', 500);
            }
            multi_assignees_sync('requirement_assignees', 'requirement_id', (int) $new_id, $assigned > 0 ? array($assigned) : array());
            $this->requirements->create_version($new_id, 1, $data);
            $this->requirements->log_activity((int) $new_id, $uid, 'created', 'Requirement created');
        }

        $name_of = function ($table, $col, $val) {
            if ($val < 1 || !$this->db->table_exists($table)) {
                return '';
            }
            $r = $this->db->select($col)->where('id', (int) $val)->get($table)->row();
            return $r ? (string) $r->$col : '';
        };
        return $json(true, array(
            'id' => (int) $new_id,
            'req_number' => (string) $req_number,
            'client_name' => $name_of('clients', 'company_name', $client_id),
            'assigned_name' => $name_of('users', 'name', $assigned),
            'created_by_name' => $name_of('users', 'name', isset($req) && $id > 0 ? (int) $req->created_by : $uid),
            'status' => $status,
            'priority' => $priority,
            'expected' => (string) ($expected ?: ''),
            'view_url' => site_url('requirements/view/' . (int) $new_id),
        ));
    }

    // POST /requirements/update-status (JSON)
    public function update_status()
    {
        $json = function ($ok, $data = array(), $err = '', $code = 200) {
            $this->output->set_status_header($code)->set_content_type('application/json')
                ->set_output(json_encode(array_merge(array('ok' => (bool) $ok, 'error' => $err), $data)));
        };
        if ($this->input->method() !== 'post') {
            return $json(false, array(), 'Invalid request', 405);
        }
        $uid = (int) $this->session->userdata('user_id');
        if ($uid < 1) {
            return $json(false, array(), 'Not authenticated', 401);
        }
        $id = (int) $this->input->post('id');
        $status = trim((string) $this->input->post('status'));
        $this->load->helper('module_status');
        if (!has_module_access('requirements_edit') && !has_module_access('requirements')) {
            return $json(false, array(), 'Access denied', 403);
        }
        $req = $id > 0 ? $this->requirements->get_requirement($id) : null;
        if (!$req) {
            return $json(false, array(), 'Requirement not found', 404);
        }
        $old = (string) $req->status;
        $new = module_status_sanitize($status, 'requirements', $old);
        if ($new === false) {
            return $json(false, array(), 'Invalid status', 400);
        }
        if ($new !== $old) {
            $this->requirements->update_requirement($id, array('status' => $new, 'updated_at' => date('Y-m-d H:i:s')));
            $this->requirements->log_activity($id, $uid, 'status', $old . ' → ' . $new);
        }
        return $json(true, array('status' => $new));
    }

    // GET /requirements/export
    public function export(){
        require_module_access(['requirements_export', 'requirements'], true);
        $filters = array(
            'status' => $this->input->get('status'),
            'priority' => $this->input->get('priority'),
            'client_id' => $this->input->get('client_id'),
            'project_id' => (int) $this->input->get('project_id'),
            'requirement_type' => $this->input->get('requirement_type'),
            'assigned_to' => $this->input->get('assigned_to'),
            'search' => $this->input->get('q'),
        );
        $rows = $this->requirements->get_requirements($filters, null, 0);
        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename="requirements_'.date('Y-m-d').'.csv"');
        $out = fopen('php://output', 'w');
        fputcsv($out, array('Req Number','Client','Title','Priority','Status','Expected','Assigned To','Created By'), ',', '"', '');
        foreach ($rows as $r){
            $assigned = isset($r->assigned_to_name) ? $r->assigned_to_name : '';
            $client = isset($r->client_name) ? $r->client_name : '';
            $expected = isset($r->expected_delivery_date) ? $r->expected_delivery_date : '';
            fputcsv($out, array(isset($r->req_number)?$r->req_number:'', $client, $r->title, isset($r->priority)?$r->priority:'', isset($r->status)?$r->status:'', $expected, $assigned, isset($r->created_by_name) ? $r->created_by_name : ''), ',', '"', '');
        }
        fclose($out);
        exit;
    }

    // GET /requirements/history-attachment/{id}/{activity_id}/{index}
    public function history_attachment($id, $activity_id, $index = 0)
    {
        require_module_access(['requirements_view', 'requirements'], true);
        if (!$this->requirements->get_requirement((int) $id)) {
            show_404();
        }
        $this->load->helper('history_attachment');
        history_attachment_send('requirements', (int) $id, (int) $activity_id, (int) $index);
    }

    // POST /requirements/add-comment/{id}  (same pattern as defects/add-comment/{id})
    public function add_comment($requirement_id)
    {
        $requirement_id = (int) $requirement_id;
        $user_id = (int) $this->session->userdata('user_id');
        if (!$user_id) {
            redirect('auth/login');
            return;
        }
        if ($this->input->method() !== 'post') {
            show_error('Invalid request', 405);
            return;
        }

        $req = $this->requirements->get_requirement($requirement_id);
        if (!$req) {
            show_404();
            return;
        }

        $note = trim((string) $this->input->post('note'));
        if ($note === '') {
            $note = trim((string) $this->input->post('comment'));
        }
        $this->load->helper('history_attachment');
        $picked = history_attachment_picked();
        $this->load->helper('history_spent');
        $spent = history_spent_posted();
        if ($note === '' && !empty($picked)) {
            $note = 'Attachment: ' . implode(', ', array_column($picked, 'name'));
        }

        if ($note === '' && $spent !== null) {
            $note = 'Spent ' . $spent . ' hr';
        }
        if ($note === '') {
            $this->session->set_flashdata('error', 'Add a note or attachment.');
            redirect('requirements/view/' . $requirement_id . '?tab=history');
            return;
        }

        // Persist in requirement_activity (History table) — same concept as Defects.
        $this->requirements->log_activity($requirement_id, $user_id, 'note', $note);
        $activity_id = (int) $this->db->insert_id();
        history_attachment_save('requirements', $requirement_id, $activity_id, $picked);
        history_spent_save('requirements', $activity_id, $spent);
        $this->load->helper('activity');
        log_activity('requirements', 'note', $requirement_id, mb_substr($note, 0, 120));

        $notify_users = array();
        if (isset($req->owner_id) && (int) $req->owner_id > 0 && (int) $req->owner_id !== $user_id) {
            $notify_users[] = (int) $req->owner_id;
        }
        if (isset($req->assigned_to) && (int) $req->assigned_to > 0 && (int) $req->assigned_to !== $user_id && !in_array((int) $req->assigned_to, $notify_users, true)) {
            $notify_users[] = (int) $req->assigned_to;
        }

        if (!empty($notify_users)) {
            $this->load->model('Notification_model');
            $req_ref = !empty($req->req_number) ? $req->req_number : ('#' . $requirement_id);
            $this->Notification_model->create_bulk(
                $notify_users,
                'History note on requirement ' . $req_ref,
                mb_substr($note, 0, 200),
                'info',
                'requirements',
                $requirement_id,
                site_url('requirements/view/' . $requirement_id)
            );
        }

        $this->session->set_flashdata('success', 'History note saved.');
        redirect('requirements/view/' . $requirement_id . '?tab=history');
    }

    // GET /requirements/{requirement_id}/comments (AJAX JSON)
    public function get_comments($requirement_id)
    {
        $requirement_id = (int)$requirement_id;
        $user_id = (int)$this->session->userdata('user_id');
        if (!$user_id) { $this->output->set_content_type('application/json')->set_output(json_encode(['ok'=>false,'error'=>'unauthorized'])); return; }
        $req = $this->requirements->get_requirement($requirement_id);
        if (!$req) { $this->output->set_content_type('application/json')->set_output(json_encode(['ok'=>false,'error'=>'not_found'])); return; }
        $rows = $this->requirements->get_requirement_comments($requirement_id);
        $this->output->set_content_type('application/json')->set_output(json_encode(['ok'=>true,'comments'=>$rows]));
    }

    // POST /requirements/comment/{comment_id}/delete or GET mapped route
    public function delete_comment($comment_id)
    {
        $comment_id = (int)$comment_id;
        $user_id = (int)$this->session->userdata('user_id');
        if (!$user_id) { redirect('auth/login'); return; }

        // If user has 'requirements_edit' or 'requirements' access, allow delete unconditionally
        $can_delete_all = is_admin_group() || has_module_access('requirements_delete_all');
        if ($can_delete_all) {
            $this->db->where('id', $comment_id)->delete('requirement_comments');
            $this->session->set_flashdata('success', 'Comment deleted.');
            $ref = $this->input->get('ref');
            if ($ref) { redirect($ref); return; }
            redirect('requirements');
            return;
        }

        // Owner-only delete
        $ok = $this->requirements->delete_comment($comment_id, $user_id);
        if ($ok) { $this->session->set_flashdata('success', 'Comment deleted.'); }
        else { $this->session->set_flashdata('error', 'Cannot delete this comment.'); }
        $ref = $this->input->get('ref');
        if ($ref) { redirect($ref); return; }
        redirect('requirements');
    }
}
