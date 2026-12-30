<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Clients extends CI_Controller {
    public function __construct(){
        parent::__construct();
        $this->load->database();
        $this->load->helper(['url','form','permission','error_handler','schema_columns','types','validation','estimate_hours']);
        $this->load->library(['session']);
        
        // RBAC Audit: Centralized module access check
        require_controller_access('clients', true);
        
        $this->ensure_schema();
        $this->load->model('Client_model','clients');
        $this->clients->enable_scope();
        $this->load->model('Client_url_model', 'client_urls');
    }

    private function ensure_schema() {
        $this->load->helper('clients_schema');
        clients_schema_ensure($this->db);
        $this->load->model('Type_model', 'module_types');
    }

    private function _client_type_options()
    {
        return module_type_options_resolved('clients');
    }

    private function _resolve_client_type($posted)
    {
        $type = module_type_validate_code($posted, 'clients', false, 'company');
        return $type === false ? 'company' : $type;
    }

    /**
     * @return array<string,string>
     */
    private function _client_version_options()
    {
        return module_type_options_resolved('client_versions');
    }

    /**
     * Optional client version code; empty string if none / invalid.
     *
     * @param mixed $posted
     * @return string
     */
    private function _resolve_client_version($posted)
    {
        $code = module_type_validate_code($posted, 'client_versions', true, null);
        if ($code === false || $code === null) {
            return '';
        }
        return (string) $code;
    }

    /**
     * @param string $field_label
     * @param string $redirect_path
     * @return string|null
     */
    private function _normalize_client_url($field_name, $field_label, $redirect_path)
    {
        $normalized = normalize_optional_url($this->input->post($field_name));
        if ($normalized === false) {
            $this->session->set_flashdata('error', 'Please enter a valid ' . $field_label . ' or leave it blank.');
            redirect($redirect_path);
            exit;
        }
        return $normalized;
    }

    private function upload_logo($existing = null){
        if (!isset($_FILES['logo']) || empty($_FILES['logo']['name'])){
            return $existing;
        }
        $base_path = FCPATH.'uploads/clients';
        if (!is_dir($base_path)){
            @mkdir($base_path, 0755, true);
        }
        $config = [
            'upload_path' => $base_path,
            'allowed_types' => 'gif|jpg|jpeg|png|webp|svg',
            'max_size' => 2048,
            'encrypt_name' => true,
        ];
        $this->load->library('upload', $config);
        if (!$this->upload->do_upload('logo')){
            $error = trim(strip_tags($this->upload->display_errors('', '')));
            if ($error !== ''){
                $this->session->set_flashdata('error', $error);
            }
            return $existing;
        }
        $data = $this->upload->data();
        return 'uploads/clients/'.$data['file_name'];
    }

    // GET /clients
    public function index(){
        require_module_access(['clients_list', 'clients'], true);
        $client_types = $this->_client_type_options();
        $active_tab = $this->input->get('tab');
        if ($active_tab === 'cart') {
            $active_tab = 'cart';
        } elseif ($active_tab === 'urls') {
            $active_tab = 'urls';
        } else {
            $active_tab = 'list';
        }

        if ($active_tab === 'urls') {
            $filter_client_id = (int) $this->input->get('client_id');
            $filter_url_type = strtolower(trim((string) $this->input->get('url_type')));
            $filter_version = trim((string) $this->input->get('version'));
            $filter_q = trim((string) $this->input->get('q'));

            $url_type_opts = $this->_client_url_type_options();
            if ($filter_url_type !== '' && !isset($url_type_opts[$filter_url_type])) {
                $filter_url_type = '';
            }
            if (strlen($filter_version) > 50) {
                $filter_version = substr($filter_version, 0, 50);
            }
            if (strlen($filter_q) > 100) {
                $filter_q = substr($filter_q, 0, 100);
            }

            $url_filters = array();
            if ($filter_client_id > 0) {
                $url_filters['client_id'] = $filter_client_id;
            }
            if ($filter_url_type !== '') {
                $url_filters['url_type'] = $filter_url_type;
            }
            if ($filter_version !== '') {
                $url_filters['version'] = $filter_version;
            }
            if ($filter_q !== '') {
                $url_filters['q'] = $filter_q;
            }

            $url_rows = $this->client_urls->list_all($url_filters);
            $clients_list = $this->clients->get_clients(array(), null, 0);
            $url_versions = $this->client_urls->list_versions();
            $this->load->view('clients/index', array(
                'active_tab'    => 'urls',
                'client_types'  => $client_types,
                'rows'          => array(),
                'lanes'         => array(),
                'show_lanes'    => false,
                'filters'       => array(),
                'type_counts'   => array(),
                'status_counts' => array(),
                'stats_total'   => is_array($url_rows) ? count($url_rows) : 0,
                'pagination'    => array(
                    'page' => 1,
                    'per_page' => 25,
                    'total' => 0,
                    'total_pages' => 1,
                ),
                'url_rows'      => $url_rows,
                'clients_list'  => $clients_list,
                'url_versions'  => $url_versions,
                'url_filters'   => array(
                    'client_id' => $filter_client_id > 0 ? $filter_client_id : '',
                    'url_type'  => $filter_url_type,
                    'version'   => $filter_version,
                    'q'         => $filter_q,
                ),
                'url_types'     => $url_type_opts,
            ));
            return;
        }

        if ($active_tab === 'cart') {
            $cart = $this->_build_client_cart_data(array(
                'status'      => $this->input->get('status'),
                'client_type' => $this->input->get('client_type'),
                'search'      => $this->input->get('q'),
                'project_id'  => $this->input->get('project_id'),
            ));
            $this->load->view('clients/index', array_merge($cart, array(
                'active_tab'   => 'cart',
                'client_types' => isset($cart['client_types']) ? $cart['client_types'] : $client_types,
                'rows'         => array(),
                'lanes'        => array(),
                'show_lanes'   => false,
                'type_counts'  => array(),
                'status_counts'=> array(),
                'stats_total'  => isset($cart['client_cards']) ? count($cart['client_cards']) : 0,
                'pagination'   => array(
                    'page' => 1,
                    'per_page' => 25,
                    'total' => 0,
                    'total_pages' => 1,
                ),
                'embed'        => (bool) $this->input->get('embed'),
            )));
            return;
        }

        try {
            $client_versions = $this->_client_version_options();
            $filters = [
                'status' => $this->input->get('status'),
                'client_type' => $this->input->get('client_type'),
                'client_version' => $this->input->get('client_version'),
                'search' => $this->input->get('q'),
                'sort' => $this->input->get('sort'),
                'dir' => $this->input->get('dir'),
            ];
            if (!empty($filters['client_type']) && !isset($client_types[$filters['client_type']])) {
                $filters['client_type'] = '';
            }
            if (!empty($filters['client_version']) && !isset($client_versions[$filters['client_version']])) {
                $filters['client_version'] = '';
            }
            $this->load->helper('module_status');
            if (!empty($filters['status']) && !module_status_is_valid($filters['status'], 'clients')) {
                $filters['status'] = '';
            }

            $status_counts = array();
            $sc = safe_db_operation(function () use ($filters) {
                return $this->clients->counts_by_status($filters);
            }, 'Unable to load status counts.');
            if (!empty($sc['success']) && is_array($sc['data'])) {
                $status_counts = $sc['data'];
            }

            $type_counts = array();
            $tc = safe_db_operation(function () use ($filters) {
                return $this->clients->counts_by_client_type($filters);
            }, 'Unable to load type counts.');
            if (!empty($tc['success']) && is_array($tc['data'])) {
                $raw = $tc['data'];
                foreach ($client_types as $code => $_label) {
                    $type_counts[$code] = isset($raw[$code]) ? (int) $raw[$code] : 0;
                }
            }

            $version_counts = array();
            $vc = safe_db_operation(function () use ($filters) {
                return $this->clients->counts_by_client_version($filters);
            }, 'Unable to load version counts.');
            if (!empty($vc['success']) && is_array($vc['data'])) {
                $raw_v = $vc['data'];
                foreach ($client_versions as $vcode => $_vlabel) {
                    $version_counts[$vcode] = isset($raw_v[$vcode]) ? (int) $raw_v[$vcode] : 0;
                }
                foreach ($raw_v as $vcode => $cnt) {
                    if (!isset($version_counts[$vcode])) {
                        $version_counts[$vcode] = (int) $cnt;
                    }
                }
                arsort($version_counts, SORT_NUMERIC);
            }

            $stats_base = $filters;
            unset($stats_base['status']);
            $stats_total = 0;
            $st = safe_db_operation(function () use ($stats_base) {
                return (int) $this->clients->count_clients($stats_base);
            }, 'Unable to count clients.');
            if (!empty($st['success'])) {
                $stats_total = (int) $st['data'];
            }

            // Card/lane board: Clients (all) or Active status, with no type filter
            $status_filter = isset($filters['status']) ? (string) $filters['status'] : '';
            $type_filter = isset($filters['client_type']) ? (string) $filters['client_type'] : '';
            $show_lanes = ($type_filter === '' && ($status_filter === '' || $status_filter === 'active'));

            $rows = array();
            $lanes = array();
            $pagination = array(
                'page' => 1,
                'per_page' => 25,
                'total' => 0,
                'total_pages' => 1,
            );

            if ($show_lanes) {
                $board_filters = $filters;
                unset($board_filters['client_type']);
                $result = safe_db_operation(function () use ($board_filters) {
                    return $this->clients->get_clients($board_filters, 1000, 0);
                }, 'Unable to load clients. Please try again.');
                if (!$result['success']) {
                    $this->session->set_flashdata('error', $result['error']);
                } else {
                    $rows = $result['data'];
                }
                foreach ($client_types as $code => $_label) {
                    $lanes[$code] = array();
                }
                foreach ($rows as $row) {
                    $code = isset($row->client_type) ? (string) $row->client_type : 'company';
                    if (!isset($lanes[$code])) {
                        if (!isset($client_types[$code])) {
                            continue;
                        }
                        $lanes[$code] = array();
                    }
                    $lanes[$code][] = $row;
                }
                $pagination['total'] = is_array($rows) ? count($rows) : 0;
            } else {
                $per_page = 25;
                $page = max(1, (int) $this->input->get('page'));
                $offset = ($page - 1) * $per_page;
                $total = 0;

                $total_result = safe_db_operation(function () use ($filters) {
                    return (int) $this->clients->count_clients($filters);
                }, 'Unable to count clients.');
                if (!empty($total_result['success'])) {
                    $total = (int) $total_result['data'];
                }
                $total_pages = max(1, (int) ceil($total / $per_page));
                if ($page > $total_pages) {
                    $page = $total_pages;
                    $offset = ($page - 1) * $per_page;
                }

                $result = safe_db_operation(function () use ($filters, $per_page, $offset) {
                    return $this->clients->get_clients($filters, $per_page, $offset);
                }, 'Unable to load clients. Please try again.');

                if (!$result['success']) {
                    $this->session->set_flashdata('error', $result['error']);
                } else {
                    $rows = $result['data'];
                }

                $pagination = array(
                    'page' => $page,
                    'per_page' => $per_page,
                    'total' => $total,
                    'total_pages' => $total_pages,
                );
            }

            if (!empty($client_types) && is_array($type_counts)) {
                uksort($client_types, function ($a, $b) use ($type_counts) {
                    $ca = isset($type_counts[$a]) ? (int) $type_counts[$a] : 0;
                    $cb = isset($type_counts[$b]) ? (int) $type_counts[$b] : 0;
                    if ($ca === $cb) {
                        return 0;
                    }
                    return ($ca > $cb) ? -1 : 1;
                });
            }

            $this->load->view('clients/index', [
                'rows' => $rows,
                'lanes' => $lanes,
                'show_lanes' => $show_lanes,
                'filters' => $filters,
                'client_types' => $client_types,
                'client_versions' => $client_versions,
                'type_counts' => $type_counts,
                'version_counts' => $version_counts,
                'status_counts' => $status_counts,
                'stats_total' => $stats_total,
                'pagination' => $pagination,
                'active_tab' => 'list',
            ]);

        } catch (Exception $e) {
            $error_message = handle_database_error($e, 'Unable to load clients list. Please try again.');
            $this->session->set_flashdata('error', $error_message);
            $this->load->view('clients/index', $this->_clients_index_empty($client_types));
        } catch (Throwable $e) {
            $error_message = handle_database_error($e, 'Unable to load clients list. Please try again.');
            $this->session->set_flashdata('error', $error_message);
            $this->load->view('clients/index', $this->_clients_index_empty($client_types));
        }
    }

    private function _clients_index_empty($client_types)
    {
        return array(
            'rows' => array(),
            'lanes' => array(),
            'show_lanes' => true,
            'filters' => array(),
            'client_types' => $client_types,
            'client_versions' => $this->_client_version_options(),
            'type_counts' => array(),
            'version_counts' => array(),
            'status_counts' => array(),
            'stats_total' => 0,
            'pagination' => array(
                'page' => 1,
                'per_page' => 25,
                'total' => 0,
                'total_pages' => 1,
            ),
            'active_tab' => 'list',
        );
    }

    /**
     * Client cart data: clients with nested projects and tasks (alphabetical).
     *
     * @param array $filters Optional: status, client_type, search, project_id
     * @return array{client_cards:array,total_projects:int,total_tasks:int,filters:array,client_types:array,filter_projects:array,filter_project_id:int}
     */
    private function _build_client_cart_data(array $filters = array())
    {
        $this->load->helper(array('types', 'module_status'));
        $client_types = $this->_client_type_options();

        $status = isset($filters['status']) ? trim((string) $filters['status']) : '';
        $client_type = isset($filters['client_type']) ? trim((string) $filters['client_type']) : '';
        $search = isset($filters['search']) ? trim((string) $filters['search']) : '';
        $filter_project_id = isset($filters['project_id']) ? (int) $filters['project_id'] : 0;
        if ($filter_project_id < 1) {
            $filter_project_id = 0;
        }
        if ($client_type !== '' && !isset($client_types[$client_type])) {
            $client_type = '';
        }
        if ($status !== '' && function_exists('module_status_is_valid') && !module_status_is_valid($status, 'clients')) {
            $status = '';
        }

        $query_filters = array(
            'sort' => 'company_name',
            'dir'  => 'asc',
        );
        if ($status !== '') {
            $query_filters['status'] = $status;
        }
        if ($client_type !== '') {
            $query_filters['client_type'] = $client_type;
        }
        if ($search !== '') {
            $query_filters['search'] = $search;
        }

        $clients = safe_db_operation(function () use ($query_filters) {
            return $this->clients->get_clients($query_filters, 500, 0);
        }, 'Unable to load clients.');
        $client_rows = (!empty($clients['success']) && is_array($clients['data'])) ? $clients['data'] : array();

        $projects_by_client = array();
        $tasks_by_project = array();
        $all_project_ids = array();
        $filter_projects = array();

        if ($this->db->table_exists('projects')
            && schema_table_has_column($this->db, 'projects', 'client_id')
        ) {
            // Dropdown: all client-linked projects (name ASC).
            $this->db->select('id, name, client_id');
            $this->db->from('projects');
            data_scope_apply_project_scope($this->db, 'projects');
            $this->db->where('client_id IS NOT NULL', null, false);
            $this->db->where('client_id >', 0);
            $this->db->order_by('name', 'ASC');
            $filter_projects = $this->db->get()->result();

            if ($filter_project_id > 0) {
                $found = false;
                foreach ($filter_projects as $fp) {
                    if ((int) $fp->id === $filter_project_id) {
                        $found = true;
                        break;
                    }
                }
                if (!$found) {
                    $filter_project_id = 0;
                }
            }

            if (!empty($client_rows)) {
                $client_ids = array();
                foreach ($client_rows as $c) {
                    $client_ids[] = (int) $c->id;
                }
                $client_ids = array_values(array_filter($client_ids));

                if (!empty($client_ids)) {
                    $this->db->from('projects');
                    data_scope_apply_project_scope($this->db, 'projects');
                    $this->db->where_in('client_id', $client_ids);
                    if ($filter_project_id > 0) {
                        $this->db->where('id', $filter_project_id);
                    }
                    $this->db->order_by('name', 'ASC');
                    foreach ($this->db->get()->result() as $project) {
                        $cid = (int) $project->client_id;
                        $pid = (int) $project->id;
                        if (!isset($projects_by_client[$cid])) {
                            $projects_by_client[$cid] = array();
                        }
                        $projects_by_client[$cid][] = $project;
                        $all_project_ids[] = $pid;
                    }
                }
            }
        }

        if ($this->db->table_exists('tasks') && !empty($all_project_ids)) {
            $sel = array('t.id', 't.title', 't.status', 't.project_id');
            if (schema_table_has_column($this->db, 'tasks', 'due_date')) {
                $sel[] = 't.due_date';
            }
            if (schema_table_has_column($this->db, 'tasks', 'estimate_hours')) {
                $sel[] = 't.estimate_hours';
            }
            if (schema_table_has_column($this->db, 'tasks', 'assigned_to')) {
                $sel[] = 't.assigned_to';
            }
            $this->db->select(implode(',', $sel));
            $this->db->from('tasks t');
            data_scope_apply_owner_or_assignee($this->db, array('t.created_by', 't.assigned_to'), array(array('task_assignees', 'task_id', 't.id')));
            $this->db->where_in('t.project_id', $all_project_ids);
            if (schema_table_has_column($this->db, 'tasks', 'assigned_to')
                && $this->db->table_exists('users')
            ) {
                $this->db->select('u.name AS assignee_name, u.email AS assignee_email', false);
                $this->db->join('users u', 'u.id = t.assigned_to', 'left');
            }
            $this->db->order_by('t.id', 'DESC');
            foreach ($this->db->get()->result() as $task) {
                $pid = (int) $task->project_id;
                if (!isset($tasks_by_project[$pid])) {
                    $tasks_by_project[$pid] = array();
                }
                $tasks_by_project[$pid][] = $task;
            }
        }

        $defects_by_project = array();
        if ($this->db->table_exists('project_defects') && !empty($all_project_ids)) {
            $this->db->select('d.id, d.project_id');
            $this->db->from('project_defects d');
            data_scope_apply_owner_or_assignee($this->db, array('d.reported_by', 'd.assigned_to'));
            $this->db->where_in('d.project_id', $all_project_ids);
            if (schema_table_has_column($this->db, 'project_defects', 'is_deleted')) {
                $this->db->group_start();
                $this->db->where('d.is_deleted', 0);
                $this->db->or_where('d.is_deleted IS NULL', null, false);
                $this->db->group_end();
            }
            foreach ($this->db->get()->result() as $defect) {
                $pid = (int) $defect->project_id;
                if (!isset($defects_by_project[$pid])) {
                    $defects_by_project[$pid] = 0;
                }
                $defects_by_project[$pid]++;
            }
        }

        $client_cards = array();
        $total_projects = 0;
        $total_tasks = 0;
        $total_defects = 0;
        foreach ($client_rows as $c) {
            $cid = (int) $c->id;
            $projects = isset($projects_by_client[$cid]) ? $projects_by_client[$cid] : array();
            // Project filter: skip clients that do not own the selected project.
            if ($filter_project_id > 0 && empty($projects)) {
                continue;
            }
            $project_sections = array();
            $client_task_count = 0;
            $client_defect_count = 0;
            foreach ($projects as $project) {
                $pid = (int) $project->id;
                $tasks = isset($tasks_by_project[$pid]) ? $tasks_by_project[$pid] : array();
                $client_task_count += count($tasks);
                $client_defect_count += isset($defects_by_project[$pid]) ? (int) $defects_by_project[$pid] : 0;
                $project_sections[] = array(
                    'project' => $project,
                    'tasks'   => $tasks,
                );
            }
            $total_projects += count($project_sections);
            $total_tasks += $client_task_count;
            $total_defects += $client_defect_count;
            $client_cards[] = array(
                'client'        => $c,
                'projects'      => $project_sections,
                'project_count' => count($project_sections),
                'task_count'    => $client_task_count,
                'defect_count'  => $client_defect_count,
            );
        }

        usort($client_cards, function ($a, $b) {
            $an = isset($a['client']->company_name) ? strtolower(trim((string) $a['client']->company_name)) : '';
            $bn = isset($b['client']->company_name) ? strtolower(trim((string) $b['client']->company_name)) : '';
            return strcmp($an, $bn);
        });

        $filters_active = ($status !== '' || $client_type !== '' || $search !== '' || $filter_project_id > 0);
        if ($filters_active && !empty($client_cards)) {
            if (!function_exists('dashboard_sort_nonempty_first')) {
                $this->load->helper('my_works');
            }
            $client_cards = dashboard_sort_nonempty_first(
                $client_cards,
                function ($card) {
                    $tasks = isset($card['task_count']) ? (int) $card['task_count'] : 0;
                    $projects = isset($card['project_count']) ? (int) $card['project_count'] : 0;
                    return ($tasks > 0) ? $tasks : $projects;
                },
                function ($a, $b) {
                    $an = isset($a['client']->company_name) ? strtolower(trim((string) $a['client']->company_name)) : '';
                    $bn = isset($b['client']->company_name) ? strtolower(trim((string) $b['client']->company_name)) : '';
                    return strcmp($an, $bn);
                }
            );
        }

        return array(
            'client_cards'       => $client_cards,
            'total_projects'     => $total_projects,
            'total_tasks'        => $total_tasks,
            'total_defects'      => $total_defects,
            'filters'            => array(
                'status'      => $status,
                'client_type' => $client_type,
                'search'      => $search,
                'project_id'  => $filter_project_id,
            ),
            'client_types'       => $client_types,
            'filter_projects'    => $filter_projects,
            'filter_project_id'  => $filter_project_id,
        );
    }

    // GET/POST /clients/create
    public function create(){
        require_module_access(['clients_add', 'clients'], true);
        if ($this->input->method() === 'post'){
            try {
                // Validation rules - Mandatory fields
                $this->load->library('form_validation');
                
                // Mandatory fields
                $this->form_validation->set_rules('company_name', 'Company Name', 'required|trim|min_length[2]|max_length[255]');
                $this->form_validation->set_rules('contact_person', 'Contact Person', 'required|trim|min_length[2]|max_length[200]');
                $this->form_validation->set_rules('phone', 'Phone', 'trim|max_length[20]|regex_match[/^[0-9+\s\-\(\)]*$/]');
                
                if ($this->form_validation->run() == FALSE) {
                    $errors = validation_errors();
                    $this->session->set_flashdata('error', handle_validation_error($errors));
                    redirect('clients/create');
                    return;
                }
                
                // Additional business logic validation
                $company_name = trim($this->input->post('company_name'));
                $contact_person = trim($this->input->post('contact_person'));
                $email = trim($this->input->post('email'));
                $phone = trim($this->input->post('phone'));
                
                // Double-check mandatory fields (server-side validation)
                if (empty($company_name)) {
                    $this->session->set_flashdata('error', 'Company Name is required.');
                    redirect('clients/create');
                    return;
                }
                if (empty($contact_person)) {
                    $this->session->set_flashdata('error', 'Contact Person is required.');
                    redirect('clients/create');
                    return;
                }
                
                // Check if email already exists
                if (!empty($email)) {
                    if ($this->clients->email_exists($email)) {
                        $this->session->set_flashdata('error', 'This email address is already registered. Please use a different email.');
                        redirect('clients/create');
                        return;
                    }
                }
                
                // Check if phone already exists
                if (!empty($phone)) {
                    if ($this->clients->phone_exists($phone)) {
                        $this->session->set_flashdata('error', 'This phone number is already registered. Please use a different phone number.');
                        redirect('clients/create');
                        return;
                    }
                }
                
                // Generate client code
                $client_code = $this->clients->generate_client_code();
                if (empty($client_code)) {
                    $this->session->set_flashdata('error', 'Unable to generate client code. Please try again.');
                    redirect('clients/create');
                    return;
                }
                
                // Upload logo
                $logo_path = $this->upload_logo();

                $url_catalog_rows = $this->_parse_posted_client_envs();
                if ($url_catalog_rows === false) {
                    redirect('clients/create');
                    return;
                }
                $from_envs = $this->_client_fields_from_envs($url_catalog_rows);
                
                $client_version = $this->_resolve_client_version($this->input->post('client_version'));
                // Prepare data
                $data = [
                    'client_code' => $client_code,
                    'company_name' => $company_name,
                    'contact_person' => $contact_person,
                    'email' => $email,
                    'phone' => $phone,
                    'alternate_phone' => trim($this->input->post('alternate_phone')),
                    'website' => $from_envs['website'],
                    'demo_url' => $from_envs['demo_url'],
                    'pos_url' => $from_envs['pos_url'],
                    'address' => trim($this->input->post('address')),
                    'city' => trim($this->input->post('city')),
                    'state' => trim($this->input->post('state')),
                    'country' => trim($this->input->post('country')) ?: 'India',
                    'zip_code' => trim($this->input->post('zip_code')),
                    'gstin' => trim($this->input->post('gstin')),
                    'pan_number' => trim($this->input->post('pan_number')),
                    'industry' => trim($this->input->post('industry')),
                    'onboarding_date' => $this->input->post('onboarding_date') ?: null,
                    'client_type' => $this->_resolve_client_type($this->input->post('client_type')),
                    'client_version' => ($client_version !== '') ? $client_version : null,
                    'account_manager_id' => $this->input->post('account_manager_id') !== '' ? (int)$this->input->post('account_manager_id') : null,
                    'notes' => trim($this->input->post('notes')),
                    'db_name' => $from_envs['db_name'],
                    'db_username' => $from_envs['db_username'],
                    'db_password' => $from_envs['db_password'],
                    'db_host' => $from_envs['db_host'],
                    'db_port' => $from_envs['db_port'],
                    'logo' => $logo_path,
                    'status' => 'active',
                    'created_by' => (int)$this->session->userdata('user_id'),
                    'created_at' => date('Y-m-d H:i:s'),
                    'updated_at' => date('Y-m-d H:i:s'),
                ];
                
                // Create client with error handling
                $result = safe_db_operation(function() use ($data) {
                    return $this->clients->create_client($data);
                }, 'Failed to create client. Please try again.');
                
                if (!$result['success']) {
                    $this->session->set_flashdata('error', $result['error']);
                    redirect('clients/create');
                    return;
                }
                
                $id = $result['data'];
                if (empty($id) || $id <= 0) {
                    $error_msg = get_notification_message('clients', 'create', 'error');
                    $this->session->set_flashdata('error', $error_msg);
                    redirect('clients/create');
                    return;
                }

                $this->_save_posted_client_envs((int) $id, $url_catalog_rows);

                $uid = (int) $this->session->userdata('user_id');
                $this->clients->log_activity((int) $id, $uid, 'created', null, array(
                    'detail' => $company_name . ' (' . $client_code . ')',
                ));
                if (!empty($url_catalog_rows)) {
                    $this->clients->log_activity((int) $id, $uid, 'urls_changed', null, array(
                        'detail' => count($url_catalog_rows) . ' URL/DB set(s)',
                    ));
                }
                
                $success_msg = get_notification_message('clients', 'create', 'success');
                $this->session->set_flashdata('success', $success_msg);
                redirect($this->_view_url($id));
                return;
                
            } catch (Exception $e) {
                $error_message = handle_database_error($e, 'An error occurred while creating the client. Please try again.');
                $this->session->set_flashdata('error', $error_message);
                redirect('clients/create');
                return;
            } catch (Throwable $e) {
                $error_message = handle_database_error($e, 'An error occurred while creating the client. Please try again.');
                $this->session->set_flashdata('error', $error_message);
                redirect('clients/create');
                return;
            }
        }
        
        try {
            $managers = $this->clients->get_account_managers();
            $this->load->view('clients/create', [
                'managers'=>$managers,
                'client_types'=>$this->_client_type_options(),
                'client_versions'=>$this->_client_version_options(),
                'url_types'=>$this->_client_url_type_options(),
            ]);
        } catch (Exception $e) {
            $error_message = handle_database_error($e, 'Unable to load client creation form. Please try again.');
            $this->session->set_flashdata('error', $error_message);
            redirect('clients');
            return;
        }
    }

    /**
     * Second Brain → Clients tab: alphabetical client cards with projects;
     * click a project row to expand its tasks.
     * GET /clients/dashboard?embed=1
     */
    public function dashboard()
    {
        require_module_access(array('clients_list', 'clients_view', 'clients'), true);

        $embed = (bool) $this->input->get('embed');
        $cart = $this->_build_client_cart_data(array(
            'status'      => $this->input->get('status'),
            'client_type' => $this->input->get('client_type'),
            'search'      => $this->input->get('q'),
            'project_id'  => $this->input->get('project_id'),
        ));

        $this->load->view('clients/dashboard', array_merge($cart, array(
            'embed' => $embed,
        )));
    }

    // GET /clients/view/{id}
    public function view($id = 0){
        require_module_access(['clients_view', 'clients'], true);
        $id = (int) $id;
        if ($id <= 0) {
            show_404();
            return;
        }

        try {
            $result = safe_db_operation(function() use ($id) {
                return $this->clients->get_client($id);
            }, 'Unable to load client details. Please try again.');

            if (!$result['success'] || !$result['data']) {
                if (!$result['data']) {
                    show_404();
                    return;
                }
                $this->session->set_flashdata('error', $result['error']);
                redirect('clients');
                return;
            }

            $c = $result['data'];
            $related = $this->_client_related_work($id);

            $history_filters = array(
                'q' => trim((string) $this->input->get('q')),
                'action' => trim((string) $this->input->get('action')),
                'user_id' => (int) $this->input->get('user_id'),
                'date_from' => trim((string) $this->input->get('date_from')),
                'date_to' => trim((string) $this->input->get('date_to')),
            );

            $this->load->view('clients/view', array_merge(array(
                'client' => $c,
                'history' => $this->clients->list_history($id, $history_filters),
                'history_filters' => $history_filters,
                'documents' => $this->clients->list_history($id),
                'history_users' => $this->_client_history_users($id),
                'assignable_users' => $this->_load_assignable_users(),
                'can_manage_tasks' => function_exists('has_module_access')
                    && (has_module_access('tasks_add') || has_module_access('tasks_edit') || has_module_access('tasks')),
                'can_manage_requirements' => function_exists('has_module_access')
                    && (has_module_access('requirements_add') || has_module_access('requirements_edit') || has_module_access('requirements')),
                'can_manage_defects' => function_exists('has_module_access')
                    && (has_module_access('defects_add') || has_module_access('defects_edit') || has_module_access('defects')),
                'can_delete_tasks' => function_exists('has_module_access')
                    && (has_module_access('tasks_delete') || has_module_access('tasks')),
                'can_delete_requirements' => function_exists('has_module_access')
                    && (has_module_access('requirements_delete') || has_module_access('requirements')),
                'can_delete_defects' => function_exists('has_module_access')
                    && (has_module_access('defects_delete') || has_module_access('defects')),
            ), $related));

        } catch (Exception $e) {
            $error_message = handle_database_error($e, 'Unable to load client details. Please try again.');
            $this->session->set_flashdata('error', $error_message);
            redirect('clients');
            return;
        } catch (Throwable $e) {
            $error_message = handle_database_error($e, 'Unable to load client details. Please try again.');
            $this->session->set_flashdata('error', $error_message);
            redirect('clients');
            return;
        }
    }

    private function _view_url($id, $tab = '')
    {
        $q = array();
        if ($tab !== '') {
            $q['tab'] = $tab;
        }
        foreach (array('embed', 'parent_tab') as $k) {
            $v = $this->input->post_get($k);
            if ($v !== null && $v !== '') {
                $q[$k] = $v;
            }
        }
        return 'clients/view/' . (int) $id . ($q ? '?' . http_build_query($q) : '');
    }

    // POST /clients/add-comment/{id}
    public function add_comment($id = 0)
    {
        require_module_access(['clients_view', 'clients'], true);
        $id = (int) $id;
        if ($this->input->method() !== 'post') {
            show_error('Invalid request', 405);
            return;
        }
        if ($id <= 0) {
            show_404();
            return;
        }

        $client = $this->clients->get_client($id);
        if (!$client) {
            show_404();
            return;
        }

        $uid = (int) $this->session->userdata('user_id');
        $note_raw = (string) $this->input->post('note');
        if (trim($note_raw) === '') {
            $note_raw = (string) $this->input->post('comment');
        }
        $note = sanitize_html_output($note_raw);
        $note_plain = trim(preg_replace('/\s+/u', ' ', strip_tags($note)));

        $attachments = $this->_upload_client_history_attachments($id);
        $this->load->helper('history_spent');
        $spent = history_spent_posted();
        if ($note_plain === '' && $spent !== null) {
            $note = sanitize_html_output('<p>Spent ' . $spent . ' hr</p>');
            $note_plain = trim(strip_tags($note));
        }
        if ($note_plain === '' && empty($attachments)) {
            $this->session->set_flashdata('error', 'Add a note or attachment.');
            redirect($this->_view_url($id, 'history'));
            return;
        }
        if ($note_plain === '' && !empty($attachments)) {
            $names = array();
            foreach ($attachments as $att) {
                $names[] = $att['original_name'];
            }
            $note = sanitize_html_output('<p>Attachment: ' . esc_view(implode(', ', $names)) . '</p>');
            $note_plain = trim(strip_tags($note));
        }

        $payload = array(
            'detail' => $note,
            'comment' => mb_substr($note_plain, 0, 2000),
            'is_html' => 1,
        );
        if (!empty($attachments)) {
            $payload['attachments'] = $attachments;
        }

        $activity_id = $this->clients->log_activity($id, $uid, 'note', null, $payload);
        history_spent_save('clients', $activity_id, $spent);
        $this->load->helper('activity');
        $label = '';
        if (!empty($client->client_code)) {
            $label = (string) $client->client_code;
        } elseif (!empty($client->company_name)) {
            $label = (string) $client->company_name;
        }
        log_activity('clients', 'note', $id, 'History note on client: ' . $label);

        $this->session->set_flashdata('success', 'History entry added.');
        redirect($this->_view_url($id, 'history'));
    }

    /**
     * GET /clients/history-attachment/{client_id}/{activity_id}/{index}
     */
    public function history_attachment($client_id, $activity_id, $index = 0)
    {
        require_module_access(['clients_view', 'clients'], true);
        $client_id = (int) $client_id;
        $activity_id = (int) $activity_id;
        $index = (int) $index;
        if (!$this->clients->get_client($client_id)) {
            show_404();
            return;
        }
        $att = $this->clients->get_history_attachment($client_id, $activity_id, $index);
        if (!$att) {
            show_404();
            return;
        }
        $path = FCPATH . ltrim(str_replace(array('/', '\\'), DIRECTORY_SEPARATOR, $att->path), DIRECTORY_SEPARATOR);
        $real = realpath($path);
        $root = realpath(FCPATH . 'uploads' . DIRECTORY_SEPARATOR . 'clients' . DIRECTORY_SEPARATOR . 'history');
        if ($real === false || $root === false || strpos($real, $root) !== 0 || !is_file($real)) {
            show_404();
            return;
        }
        $this->load->helper('history_attachment');
        history_attachment_stream($real, $att->original_name, (bool) $this->input->get('view'));
    }

    /**
     * Upload optional history attachments for a client note.
     *
     * @param int $client_id
     * @return array
     */
    private function _upload_client_history_attachments($client_id)
    {
        $client_id = (int) $client_id;
        if (empty($_FILES['attachments']) || !is_array($_FILES['attachments']['name'])) {
            return array();
        }
        $names = $_FILES['attachments']['name'];
        $tmp = $_FILES['attachments']['tmp_name'];
        $errors = $_FILES['attachments']['error'];
        $sizes = $_FILES['attachments']['size'];
        // "received" = document from the client, "provided" = document given by us.
        $doc_type = $this->input->post('doc_type') === 'provided' ? 'provided' : 'received';
        $folder = 'uploads/clients/history/' . $client_id . '/' . $doc_type . '/';
        $dir = FCPATH . $folder;
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        // Files are served only through the history-attachment route, never by direct URL.
        $guard = FCPATH . 'uploads/clients/history/.htaccess';
        if (!is_file($guard)) {
            file_put_contents($guard, "Require all denied\n");
        }
        $out = array();
        $count = is_array($names) ? count($names) : 0;
        for ($i = 0; $i < $count && count($out) < 20; $i++) {
            if (!isset($errors[$i]) || (int) $errors[$i] !== UPLOAD_ERR_OK) {
                continue;
            }
            $orig = (string) $names[$i];
            if ((int) $sizes[$i] > 100 * 1024 * 1024) {
                continue;
            }
            // Any type is accepted; the stored name never has the real extension, so nothing can run.
            $safe = bin2hex(random_bytes(8)) . '.upload';
            $dest = $dir . $safe;
            if (!is_uploaded_file($tmp[$i]) || !move_uploaded_file($tmp[$i], $dest)) {
                continue;
            }
            $out[] = array(
                'path' => $folder . $safe,
                'original_name' => $orig,
                'size' => (int) $sizes[$i],
            );
        }
        return $out;
    }

    /**
     * Distinct users who have written client history (for filter dropdown).
     *
     * @param int $client_id
     * @return array
     */
    private function _client_history_users($client_id)
    {
        $client_id = (int) $client_id;
        if ($client_id < 1 || !$this->db->table_exists('client_activity')) {
            return array();
        }
        $select = array('u.id');
        if (schema_table_has_column($this->db, 'users', 'name')) {
            $select[] = 'u.name';
        }
        if (schema_table_has_column($this->db, 'users', 'full_name')) {
            $select[] = 'u.full_name';
        }
        $select[] = 'u.email';
        $this->db->distinct();
        $this->db->select(implode(', ', $select), false);
        $this->db->from('client_activity a');
        $this->db->join('users u', 'u.id = a.user_id', 'inner');
        $this->db->where('a.client_id', $client_id);
        $this->db->where('a.user_id IS NOT NULL', null, false);
        $this->db->order_by('u.email', 'ASC');
        return $this->db->get()->result();
    }

    /**
     * Related work for client detail tabs (projects / requirements / tasks / defects).
     *
     * @param int $client_id
     * @return array
     */
    private function _client_related_work($client_id)
    {
        $client_id = (int) $client_id;
        $projects = array();
        $requirements = array();
        $tasks = array();
        $defects = array();
        $project_ids = array();

        if ($client_id > 0 && $this->db->table_exists('projects')
            && schema_table_has_column($this->db, 'projects', 'client_id')
        ) {
            $this->db->from('projects');
            data_scope_apply_project_scope($this->db, 'projects');
            $this->db->where('client_id', $client_id);
            $this->db->order_by('name', 'ASC');
            $projects = $this->db->get()->result();
            foreach ($projects as $p) {
                $project_ids[] = (int) $p->id;
            }
        }

        if ($client_id > 0 && $this->db->table_exists('requirements')
            && schema_table_has_column($this->db, 'requirements', 'client_id')
        ) {
            $sel = array('r.id', 'r.title', 'r.status', 'r.priority', 'r.project_id', 'r.created_at');
            if (schema_table_has_column($this->db, 'requirements', 'req_number')) {
                $sel[] = 'r.req_number';
            }
            if (schema_table_has_column($this->db, 'requirements', 'assigned_to')) {
                $sel[] = 'r.assigned_to';
            }
            foreach (array('estimate_hours', 'actual_hours') as $col) {
                if (schema_table_has_column($this->db, 'requirements', $col)) {
                    $sel[] = 'r.' . $col;
                }
            }
            $this->db->select(implode(',', $sel));
            $this->db->from('requirements r');
            data_scope_apply_owner_or_assignee($this->db, array('r.created_by', 'r.assigned_to', 'r.owner_id'), array(array('requirement_assignees', 'requirement_id', 'r.id')));
            $this->db->where('r.client_id', $client_id);
            if ($this->db->table_exists('projects')) {
                $this->db->select('p.name AS project_name', false);
                $this->db->join('projects p', 'p.id = r.project_id', 'left');
            }
            if (schema_table_has_column($this->db, 'requirements', 'assigned_to')
                && $this->db->table_exists('users')
            ) {
                $this->db->select('u.name AS assignee_name, u.email AS assignee_email', false);
                $this->db->join('users u', 'u.id = r.assigned_to', 'left');
            }
            $this->db->order_by('r.id', 'DESC');
            $this->db->limit(200);
            $requirements = $this->db->get()->result();
        }

        // Include projects referenced by this client's requirements (legacy rows may lack client_id).
        if ($this->db->table_exists('projects')) {
            $extra_project_ids = array();
            foreach ($requirements as $req_row) {
                $pid = !empty($req_row->project_id) ? (int) $req_row->project_id : 0;
                if ($pid > 0 && !in_array($pid, $project_ids, true)) {
                    $extra_project_ids[] = $pid;
                }
            }
            if (!empty($extra_project_ids)) {
                data_scope_apply_project_scope($this->db, 'projects');
                $extra_rows = $this->db->from('projects')
                    ->where_in('id', $extra_project_ids)
                    ->order_by('name', 'ASC')
                    ->get()
                    ->result();
                foreach ($extra_rows as $ep) {
                    $projects[] = $ep;
                    $project_ids[] = (int) $ep->id;
                }
                usort($projects, function ($a, $b) {
                    return strcasecmp((string) $a->name, (string) $b->name);
                });
            }
        }

        $requirement_ids = array();
        foreach ($requirements as $req_row) {
            $rid = (int) $req_row->id;
            if ($rid > 0) {
                $requirement_ids[] = $rid;
            }
        }

        $has_task_project_filter = !empty($project_ids);
        $has_task_req_filter = !empty($requirement_ids)
            && schema_table_has_column($this->db, 'tasks', 'requirement_id');

        if ($this->db->table_exists('tasks')
            && ($has_task_project_filter || $has_task_req_filter)
        ) {
            $sel = array('t.id', 't.title', 't.status', 't.project_id');
            if (schema_table_has_column($this->db, 'tasks', 'priority')) {
                $sel[] = 't.priority';
            }
            if (schema_table_has_column($this->db, 'tasks', 'due_date')) {
                $sel[] = 't.due_date';
            }
            if (schema_table_has_column($this->db, 'tasks', 'estimate_hours')) {
                $sel[] = 't.estimate_hours';
            }
            if (schema_table_has_column($this->db, 'tasks', 'actual_hours')) {
                $sel[] = 't.actual_hours';
            }
            if (schema_table_has_column($this->db, 'tasks', 'assigned_to')) {
                $sel[] = 't.assigned_to';
            }
            $this->db->select(implode(',', $sel));
            $this->db->from('tasks t');
            data_scope_apply_owner_or_assignee($this->db, array('t.created_by', 't.assigned_to'), array(array('task_assignees', 'task_id', 't.id')));
            $this->db->group_start();
            if ($has_task_project_filter) {
                $this->db->where_in('t.project_id', $project_ids);
            }
            if ($has_task_req_filter) {
                if ($has_task_project_filter) {
                    $this->db->or_where_in('t.requirement_id', $requirement_ids);
                } else {
                    $this->db->where_in('t.requirement_id', $requirement_ids);
                }
            }
            $this->db->group_end();
            if ($this->db->table_exists('projects')) {
                $this->db->select('p.name AS project_name', false);
                $this->db->join('projects p', 'p.id = t.project_id', 'left');
            }
            if (schema_table_has_column($this->db, 'tasks', 'assigned_to')
                && $this->db->table_exists('users')
            ) {
                $this->db->select('u.name AS assignee_name, u.email AS assignee_email', false);
                $this->db->join('users u', 'u.id = t.assigned_to', 'left');
            }
            $this->db->order_by('t.id', 'DESC');
            $this->db->limit(300);
            $tasks = $this->db->get()->result();
        }

        if (!empty($project_ids) && $this->db->table_exists('project_defects')) {
            $sel = array('d.id', 'd.title', 'd.status', 'd.project_id');
            if (schema_table_has_column($this->db, 'project_defects', 'defect_number')) {
                $sel[] = 'd.defect_number';
            }
            if (schema_table_has_column($this->db, 'project_defects', 'priority')) {
                $sel[] = 'd.priority';
            }
            if (schema_table_has_column($this->db, 'project_defects', 'assigned_to')) {
                $sel[] = 'd.assigned_to';
            }
            foreach (array('estimate_hours', 'actual_hours') as $col) {
                if (schema_table_has_column($this->db, 'project_defects', $col)) {
                    $sel[] = 'd.' . $col;
                }
            }
            $this->db->select(implode(',', $sel));
            $this->db->from('project_defects d');
            data_scope_apply_owner_or_assignee($this->db, array('d.reported_by', 'd.assigned_to'));
            $this->db->where_in('d.project_id', $project_ids);
            if (schema_table_has_column($this->db, 'project_defects', 'is_deleted')) {
                $this->db->group_start();
                $this->db->where('d.is_deleted', 0);
                $this->db->or_where('d.is_deleted IS NULL', null, false);
                $this->db->group_end();
            }
            if ($this->db->table_exists('projects')) {
                $this->db->select('p.name AS project_name', false);
                $this->db->join('projects p', 'p.id = d.project_id', 'left');
            }
            if (schema_table_has_column($this->db, 'project_defects', 'assigned_to')
                && $this->db->table_exists('users')
            ) {
                $this->db->select('u.name AS assignee_name, u.email AS assignee_email', false);
                $this->db->join('users u', 'u.id = d.assigned_to', 'left');
            }
            $this->db->order_by('d.id', 'DESC');
            $this->db->limit(300);
            $defects = $this->db->get()->result();
        }

        return array(
            'projects' => $projects,
            'requirements' => $requirements,
            'tasks' => $tasks,
            'defects' => $defects,
        );
    }

    public function edit($id = 0){
        require_module_access(['clients_edit', 'clients'], true);
        $id = (int)$id;
        if ($id <= 0) {
            show_404();
            return;
        }
        
        try {
            $c = $this->clients->get_client($id);
            if (!$c) { 
                show_404();
                return;
            }
            
            if ($this->input->method() === 'post'){
                try {
                    // Validation - Mandatory fields only
                    $this->load->library('form_validation');
                    
                    // Mandatory fields
                    $this->form_validation->set_rules('company_name', 'Company Name', 'required|trim|min_length[2]|max_length[255]');
                    $this->form_validation->set_rules('contact_person', 'Contact Person', 'required|trim|min_length[2]|max_length[200]');
                    $this->form_validation->set_rules('phone', 'Phone', 'trim|max_length[20]|regex_match[/^[0-9+\s\-\(\)]*$/]');
                    
                    if ($this->form_validation->run() == FALSE) {
                        $errors = validation_errors();
                        $this->session->set_flashdata('error', handle_validation_error($errors));
                        redirect('clients/edit/'.$id);
                        return;
                    }
                    
                    // Extract and validate mandatory fields
                    $company_name = trim($this->input->post('company_name'));
                    $contact_person = trim($this->input->post('contact_person'));
                    $phone = trim($this->input->post('phone'));
                    $email = trim($this->input->post('email'));
                    
                    // Double-check mandatory fields (server-side validation)
                    if (empty($company_name)) {
                        $this->session->set_flashdata('error', 'Company Name is required.');
                        redirect('clients/edit/'.$id);
                        return;
                    }
                    if (empty($contact_person)) {
                        $this->session->set_flashdata('error', 'Contact Person is required.');
                        redirect('clients/edit/'.$id);
                        return;
                    }
                    
                    // Check email uniqueness (excluding current client)
                    if (!empty($email) && method_exists($this->clients, 'email_exists')) {
                        if ($this->clients->email_exists($email, $id)) {
                            $this->session->set_flashdata('error', 'This email address is already registered to another client.');
                            redirect('clients/edit/'.$id);
                            return;
                        }
                    }
                    
                    // Check phone uniqueness (excluding current client)
                    if (!empty($phone) && method_exists($this->clients, 'phone_exists')) {
                        if ($this->clients->phone_exists($phone, $id)) {
                            $this->session->set_flashdata('error', 'This phone number is already registered to another client.');
                            redirect('clients/edit/'.$id);
                            return;
                        }
                    }
                    
                    $logo_path = $this->upload_logo(isset($c->logo) ? $c->logo : null);

                    $url_catalog_rows = $this->_parse_posted_client_envs();
                    if ($url_catalog_rows === false) {
                        redirect('clients/edit/'.$id);
                        return;
                    }
                    $from_envs = $this->_client_fields_from_envs($url_catalog_rows);
                    $client_version = $this->_resolve_client_version($this->input->post('client_version'));
                    $data = [
                        'company_name' => $company_name,
                        'contact_person' => $contact_person,
                        'email' => $email,
                        'phone' => $phone,
                        'alternate_phone' => trim($this->input->post('alternate_phone')),
                        'website' => $from_envs['website'],
                        'demo_url' => $from_envs['demo_url'],
                        'pos_url' => $from_envs['pos_url'],
                        'address' => trim($this->input->post('address')),
                        'city' => trim($this->input->post('city')),
                        'state' => trim($this->input->post('state')),
                        'country' => trim($this->input->post('country')) ?: 'India',
                        'zip_code' => trim($this->input->post('zip_code')),
                        'gstin' => trim($this->input->post('gstin')),
                        'pan_number' => trim($this->input->post('pan_number')),
                        'industry' => trim($this->input->post('industry')),
                        'onboarding_date' => $this->input->post('onboarding_date') ?: null,
                        'client_type' => $this->_resolve_client_type($this->input->post('client_type')),
                        'client_version' => ($client_version !== '') ? $client_version : null,
                        'account_manager_id' => $this->input->post('account_manager_id') !== '' ? (int)$this->input->post('account_manager_id') : null,
                        'notes' => trim($this->input->post('notes')),
                        'db_name' => $from_envs['db_name'],
                        'db_username' => $from_envs['db_username'],
                        'db_password' => $from_envs['db_password'] !== null && $from_envs['db_password'] !== ''
                            ? $from_envs['db_password']
                            : (isset($c->db_password) ? $c->db_password : null),
                        'db_host' => $from_envs['db_host'],
                        'db_port' => $from_envs['db_port'],
                        'logo' => $logo_path,
                        'updated_at' => date('Y-m-d H:i:s'),
                    ];
                    $status = $this->input->post('status');
                    if ($status !== null && $status !== ''){
                        $this->load->helper('module_status');
                        $status = module_status_sanitize($status, 'clients', isset($c->status) ? (string) $c->status : 'active');
                        if ($status === false) {
                            $this->session->set_flashdata('error', 'Invalid client status selected.');
                            redirect('clients/edit/'.$id);
                            return;
                        }
                        $data['status'] = $status;
                    }
                    
                    // Update with error handling
                    $result = safe_db_operation(function() use ($id, $data) {
                        return $this->clients->update_client($id, $data);
                    }, 'Failed to update client. Please try again.');
                    
                    if (!$result['success']) {
                        $this->session->set_flashdata('error', $result['error']);
                        redirect('clients/edit/'.$id);
                        return;
                    }

                    $uid = (int) $this->session->userdata('user_id');
                    $urls_before = $this->client_urls->get_by_client((int) $id);
                    $this->_save_posted_client_envs((int) $id, $url_catalog_rows);
                    $this->clients->log_client_changes((int) $id, $uid, $c, $data);
                    if ($this->_client_url_rows_signature($urls_before) !== $this->_client_url_rows_signature($url_catalog_rows)) {
                        $this->clients->log_activity((int) $id, $uid, 'urls_changed', null, array(
                            'detail' => count($url_catalog_rows) . ' URL/DB set(s)',
                        ));
                    }
                    
                    $success_msg = get_notification_message('clients', 'update', 'success');
                    $this->session->set_flashdata('success', $success_msg);
                    redirect($this->_view_url($id));
                    return;
                    
                } catch (Exception $e) {
                    $error_message = handle_database_error($e, 'An error occurred while updating the client. Please try again.');
                    $this->session->set_flashdata('error', $error_message);
                    redirect('clients/edit/'.$id);
                    return;
                } catch (Throwable $e) {
                    $error_message = handle_database_error($e, 'An error occurred while updating the client. Please try again.');
                    $this->session->set_flashdata('error', $error_message);
                    redirect('clients/edit/'.$id);
                    return;
                }
            }
            
            $managers = $this->clients->get_account_managers();
            $existing_urls = $this->client_urls->get_by_client((int) $id);
            if (empty($existing_urls)) {
                $existing_urls = $this->_seed_envs_from_client($c);
            }
            $this->load->view('clients/edit', [
                'client'=>$c,
                'managers'=>$managers,
                'client_types'=>$this->_client_type_options(),
                'client_versions'=>$this->_client_version_options(),
                'url_types'=>$this->_client_url_type_options(),
                'existing_urls'=>$existing_urls,
            ]);
            
        } catch (Exception $e) {
            $error_message = handle_database_error($e, 'Unable to load client. Please try again.');
            $this->session->set_flashdata('error', $error_message);
            redirect('clients');
            return;
        }
    }
    
    // GET /clients/export
    public function export(){
        require_module_access(['clients_export', 'clients'], true);
        $filters = [
            'status' => $this->input->get('status'),
            'client_type' => $this->input->get('client_type'),
            'client_version' => $this->input->get('client_version'),
            'search' => $this->input->get('q')
        ];
        $ids_raw = $this->input->get('ids');
        if ($ids_raw !== null && $ids_raw !== '') {
            if (is_array($ids_raw)) {
                $filters['ids'] = $ids_raw;
            } else {
                $filters['ids'] = preg_split('/\s*,\s*/', (string) $ids_raw);
            }
        }

        $clients = $this->clients->get_clients($filters, null, 0);
        $columns = $this->_client_csv_columns();

        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="clients_export_' . date('Y-m-d') . '.csv"');
        header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
        header('Expires: 0');

        $output = fopen('php://output', 'w');
        fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));
        fputcsv($output, array_column($columns, 'header'), ',', '"', '');

        foreach ($clients as $client) {
            $row = array();
            foreach ($columns as $col) {
                $field = $col['field'];
                $row[] = isset($client->$field) ? $client->$field : '';
            }
            fputcsv($output, $row, ',', '"', '');
        }

        fclose($output);
        exit;
    }

    // GET/POST /clients/import
    public function import()
    {
        require_module_access(['clients_import', 'clients'], true);

        if ($this->input->method() === 'post') {
            $this->load->helper(['csv_import', 'module_status', 'validation', 'types']);
            $opened = csv_import_open('file');
            if (!$opened['ok']) {
                $this->session->set_flashdata('error', $opened['error']);
                redirect('clients');
                return;
            }
            $columns = csv_import_require_columns($opened['map'], array('phone'), array(
                array('company_name', 'company name'),
                array('contact_person', 'contact person'),
            ));
            if (!$columns['ok']) {
                fclose($opened['handle']);
                $this->session->set_flashdata('error', $columns['error']);
                redirect('clients');
                return;
            }

            $inserted = 0;
            $updated = 0;
            $skipped = 0;
            $row_errors = array();
            $line = 1;
            $max_rows = 1000;
            $prev_debug = $this->db->db_debug;
            $this->db->db_debug = false;
            $user_id = (int) $this->session->userdata('user_id');
            $now = date('Y-m-d H:i:s');

            while (($row = fgetcsv($opened['handle'], null, ',', '"', '')) !== false) {
                $line++;
                if (($line - 1) > $max_rows) {
                    csv_import_add_row_error($row_errors, $line, 'Import limit is ' . $max_rows . ' rows per file.');
                    break;
                }

                $client_code = $this->_csv_client_get($opened['map'], $row, 'client_code');
                $existing = null;
                $existing_id = 0;
                if ($client_code !== '') {
                    $existing = $this->clients->get_client_by_code($client_code);
                    if ($existing) {
                        $existing_id = (int) $existing->id;
                    }
                }

                // An existing client keeps its value where the file leaves these blank.
                $company_name = $this->_csv_client_get($opened['map'], $row, 'company_name', $existing ? (string) $existing->company_name : '');
                $contact_person = $this->_csv_client_get($opened['map'], $row, 'contact_person', $existing ? (string) $existing->contact_person : '');
                $phone = $this->_csv_client_get($opened['map'], $row, 'phone');

                if ($company_name === '' || ($contact_person === '' && !$existing)) {
                    $skipped++;
                    csv_import_add_row_error($row_errors, $line, 'company_name and contact_person are required.');
                    continue;
                }
                if ($phone !== '' && strlen(preg_replace('/\D+/', '', $phone)) < 10) {
                    $skipped++;
                    csv_import_add_row_error($row_errors, $line, 'phone must be at least 10 digits.');
                    continue;
                }

                $email = $this->_csv_client_get($opened['map'], $row, 'email');

                if ($email !== '' && $this->clients->email_exists($email, $existing_id > 0 ? $existing_id : null)) {
                    $skipped++;
                    csv_import_add_row_error($row_errors, $line, 'Email already registered to another client.');
                    continue;
                }
                if ($this->clients->phone_exists($phone, $existing_id > 0 ? $existing_id : null)) {
                    $skipped++;
                    csv_import_add_row_error($row_errors, $line, 'Phone already registered to another client.');
                    continue;
                }

                $client_type_raw = $this->_csv_client_get($opened['map'], $row, 'client_type', $existing ? (string) $existing->client_type : 'company');
                $client_type = module_type_validate_code($client_type_raw, 'clients', false, 'company');
                if ($existing && $client_type_raw === (string) $existing->client_type) {
                    $client_type = $client_type_raw;
                }
                if ($client_type === false) {
                    $skipped++;
                    csv_import_add_row_error($row_errors, $line, 'Invalid client_type "' . $client_type_raw . '".');
                    continue;
                }

                $client_version_raw = $this->_csv_client_get($opened['map'], $row, 'client_version');
                $client_version = '';
                if ($existing && isset($existing->client_version) && $client_version_raw === (string) $existing->client_version) {
                    $client_version = $client_version_raw;
                } elseif ($client_version_raw !== '') {
                    $cv = module_type_validate_code($client_version_raw, 'client_versions', true, null);
                    if ($cv === false) {
                        $skipped++;
                        csv_import_add_row_error($row_errors, $line, 'Invalid client_version "' . $client_version_raw . '".');
                        continue;
                    }
                    $client_version = ($cv !== null) ? (string) $cv : '';
                }

                $status_raw = $this->_csv_client_get($opened['map'], $row, 'status', $existing ? (string) $existing->status : 'active');
                $status = module_status_sanitize($status_raw, 'clients', 'active');
                if ($existing && $status_raw === (string) $existing->status) {
                    $status = $status_raw;
                }
                if ($status === false) {
                    $skipped++;
                    csv_import_add_row_error($row_errors, $line, 'Invalid status "' . $status_raw . '".');
                    continue;
                }

                $website = $this->_csv_client_normalize_url($this->_csv_client_get($opened['map'], $row, 'website'), 'URL', $line, $row_errors);
                if ($website === false) {
                    $skipped++;
                    continue;
                }
                $demo_url = $this->_csv_client_normalize_url($this->_csv_client_get($opened['map'], $row, 'demo_url'), 'Demo URL', $line, $row_errors);
                if ($demo_url === false) {
                    $skipped++;
                    continue;
                }
                $pos_url = $this->_csv_client_normalize_url($this->_csv_client_get($opened['map'], $row, 'pos_url'), 'POS URL', $line, $row_errors);
                if ($pos_url === false) {
                    $skipped++;
                    continue;
                }

                $onboarding_raw = $this->_csv_client_get($opened['map'], $row, 'onboarding_date');
                $onboarding_date = $this->_csv_client_date($onboarding_raw);
                if ($onboarding_date === false && $existing && $onboarding_raw === (string) $existing->onboarding_date) {
                    $onboarding_date = $onboarding_raw;
                }
                if ($onboarding_date === false) {
                    $skipped++;
                    csv_import_add_row_error($row_errors, $line, 'Invalid onboarding_date "' . $onboarding_raw . '". Use YYYY-MM-DD or DD-MM-YYYY.');
                    continue;
                }

                $data = array(
                    'company_name' => $company_name,
                    'contact_person' => $contact_person,
                    'email' => $email,
                    'phone' => $phone,
                    'alternate_phone' => $this->_csv_client_get($opened['map'], $row, 'alternate_phone'),
                    'website' => $website,
                    'demo_url' => $demo_url,
                    'pos_url' => $pos_url,
                    'address' => $this->_csv_client_get($opened['map'], $row, 'address'),
                    'city' => $this->_csv_client_get($opened['map'], $row, 'city'),
                    'state' => $this->_csv_client_get($opened['map'], $row, 'state'),
                    'country' => $this->_csv_client_get($opened['map'], $row, 'country', 'India') ?: 'India',
                    'zip_code' => $this->_csv_client_get($opened['map'], $row, 'zip_code'),
                    'gstin' => $this->_csv_client_get($opened['map'], $row, 'gstin'),
                    'pan_number' => $this->_csv_client_get($opened['map'], $row, 'pan_number'),
                    'industry' => $this->_csv_client_get($opened['map'], $row, 'industry'),
                    'onboarding_date' => $onboarding_date,
                    'client_type' => $client_type,
                    'client_version' => ($client_version !== '') ? $client_version : null,
                    'status' => $status,
                    'notes' => $this->_csv_client_get($opened['map'], $row, 'notes'),
                    'updated_at' => $now,
                );

                if ($existing_id > 0) {
                    // Columns the file does not have stay as they are.
                    foreach (array_keys($data) as $field) {
                        if ($field !== 'updated_at' && !$this->_csv_client_has($opened['map'], $field)) {
                            unset($data[$field]);
                        }
                    }
                    $ok = $this->clients->update_client($existing_id, $data);
                    if ($ok) {
                        $updated++;
                    } else {
                        $skipped++;
                        $db_error = $this->db->error();
                        $reason = !empty($db_error['message']) ? $db_error['message'] : 'Database update failed.';
                        csv_import_add_row_error($row_errors, $line, $reason);
                        log_message('error', 'Client import update error: ' . $reason);
                    }
                    continue;
                }

                if ($client_code === '') {
                    $client_code = $this->clients->generate_client_code();
                    if ($client_code === '') {
                        $skipped++;
                        csv_import_add_row_error($row_errors, $line, 'Unable to generate client code.');
                        continue;
                    }
                } else {
                    if ($this->clients->get_client_by_code($client_code)) {
                        $skipped++;
                        csv_import_add_row_error($row_errors, $line, 'client_code already exists: ' . $client_code . '.');
                        continue;
                    }
                }

                $data['client_code'] = $client_code;
                $data['created_by'] = $user_id > 0 ? $user_id : null;
                $data['created_at'] = $now;
                $data['status'] = $status;

                $new_id = $this->clients->create_client($data);
                if ($new_id) {
                    $inserted++;
                } else {
                    $skipped++;
                    $db_error = $this->db->error();
                    $reason = !empty($db_error['message']) ? $db_error['message'] : 'Database insert failed.';
                    csv_import_add_row_error($row_errors, $line, $reason);
                    log_message('error', 'Client import insert error: ' . $reason);
                }
            }

            $this->db->db_debug = $prev_debug;
            fclose($opened['handle']);

            $total_saved = $inserted + $updated;
            if ($total_saved === 0) {
                csv_import_finish(0, $skipped, $row_errors, 'clients', 'clients', 'clients');
                return;
            }

            $msg = array();
            if ($inserted > 0) {
                $msg[] = 'Imported ' . $inserted . ' client(s)';
            }
            if ($updated > 0) {
                $msg[] = 'updated ' . $updated . ' client(s)';
            }
            $flash = implode('; ', $msg) . '.';
            if ($skipped > 0) {
                $flash .= ' ' . (int) $skipped . ' row(s) skipped.';
            }
            $this->session->set_flashdata('success', $flash);
            if (!empty($row_errors)) {
                $this->session->set_flashdata('import_errors', array_slice($row_errors, 0, 15));
            }
            redirect('clients');
            return;
        }

        redirect('clients');
    }

    /**
     * CSV column map shared by export and import docs.
     *
     * @return array<int, array{header:string,field:string}>
     */
    private function _client_csv_columns()
    {
        return array(
            array('header' => 'client_code', 'field' => 'client_code'),
            array('header' => 'company_name', 'field' => 'company_name'),
            array('header' => 'contact_person', 'field' => 'contact_person'),
            array('header' => 'email', 'field' => 'email'),
            array('header' => 'phone', 'field' => 'phone'),
            array('header' => 'alternate_phone', 'field' => 'alternate_phone'),
            array('header' => 'website', 'field' => 'website'),
            array('header' => 'demo_url', 'field' => 'demo_url'),
            array('header' => 'pos_url', 'field' => 'pos_url'),
            array('header' => 'address', 'field' => 'address'),
            array('header' => 'city', 'field' => 'city'),
            array('header' => 'state', 'field' => 'state'),
            array('header' => 'country', 'field' => 'country'),
            array('header' => 'zip_code', 'field' => 'zip_code'),
            array('header' => 'gstin', 'field' => 'gstin'),
            array('header' => 'pan_number', 'field' => 'pan_number'),
            array('header' => 'industry', 'field' => 'industry'),
            array('header' => 'onboarding_date', 'field' => 'onboarding_date'),
            array('header' => 'client_type', 'field' => 'client_type'),
            array('header' => 'client_version', 'field' => 'client_version'),
            array('header' => 'status', 'field' => 'status'),
            array('header' => 'notes', 'field' => 'notes'),
        );
    }

    /**
     * @param array $map
     * @param array $row
     * @param string $key
     * @param string $default
     * @return string
     */
    private function _csv_client_get($map, $row, $key, $default = '')
    {
        $value = csv_import_get_any($map, $row, $this->_csv_client_aliases($key), $default);
        // Excel's plain "CSV" save is not UTF-8; the database would cut the text at the first such letter.
        if (!mb_check_encoding($value, 'UTF-8')) {
            $value = mb_convert_encoding($value, 'UTF-8', 'Windows-1252');
        }
        return $value;
    }

    /**
     * Excel rewrites dates as DD-MM-YYYY or DD/MM/YYYY when the file is saved.
     *
     * @return string|false|null YYYY-MM-DD, null when blank, false when not a date
     */
    private function _csv_client_date($value)
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        foreach (array('Y-m-d', 'd-m-Y', 'd/m/Y') as $format) {
            $date = DateTime::createFromFormat('!' . $format, $value);
            $errors = DateTime::getLastErrors();
            if ($date && (!$errors || ($errors['warning_count'] === 0 && $errors['error_count'] === 0)) && (int) $date->format('Y') > 1900) {
                return $date->format('Y-m-d');
            }
        }
        return false;
    }

    private function _csv_client_has($map, $key)
    {
        foreach ($this->_csv_client_aliases($key) as $col) {
            if (isset($map[$col])) {
                return true;
            }
        }
        return false;
    }

    private function _csv_client_aliases($key)
    {
        $aliases = array(
            'client_code' => array('client_code', 'client code'),
            'company_name' => array('company_name', 'company name'),
            'contact_person' => array('contact_person', 'contact person'),
            'email' => array('email'),
            'phone' => array('phone'),
            'alternate_phone' => array('alternate_phone', 'alternate phone'),
            'website' => array('website', 'url'),
            'demo_url' => array('demo_url', 'demo url'),
            'pos_url' => array('pos_url', 'pos url'),
            'address' => array('address'),
            'city' => array('city'),
            'state' => array('state'),
            'country' => array('country'),
            'zip_code' => array('zip_code', 'zip code', 'zip'),
            'gstin' => array('gstin'),
            'pan_number' => array('pan_number', 'pan number'),
            'industry' => array('industry'),
            'onboarding_date' => array('onboarding_date', 'onboarding date'),
            'client_type' => array('client_type', 'client type'),
            'client_version' => array('client_version', 'client version', 'version'),
            'status' => array('status'),
            'notes' => array('notes'),
        );
        return isset($aliases[$key]) ? $aliases[$key] : array($key);
    }

    /**
     * @param string $value
     * @param string $label
     * @param int $line
     * @param array $row_errors
     * @return string|false|null
     */
    private function _csv_client_normalize_url($value, $label, $line, &$row_errors)
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        $normalized = normalize_optional_url($value);
        if ($normalized === false) {
            csv_import_add_row_error($row_errors, $line, 'Invalid ' . $label . ' "' . $value . '".');
            return false;
        }
        return $normalized;
    }

    /**
     * POST /clients/delete/{id}
     */
    public function delete($id = null){
        $id = (int)$id;
        if (!$id) { show_404(); }
        if ($this->input->method() !== 'post') { show_error('Method Not Allowed', 405); }

        require_module_access(['clients_delete', 'clients'], true);

        $client = $this->clients->get_client($id);
        if (!$client) { show_404(); }

        $this->clients->delete_client($id);
        $this->session->set_flashdata('success', 'Client "' . esc_view($client->company_name) . '" deleted successfully.');
        redirect('clients');
    }

    /**
     * POST /clients/bulk-delete
     */
    public function bulk_delete()
    {
        if ($this->input->method() !== 'post') {
            show_error('Method Not Allowed', 405);
            return;
        }
        require_module_access(['clients_delete', 'clients'], true);
        $ids = $this->input->post('ids');
        if (!is_array($ids)) {
            $ids = array();
        }
        $deleted = $this->clients->delete_clients_by_ids($ids);
        if ($deleted > 0) {
            $this->session->set_flashdata('success', $deleted . ' client(s) deleted successfully.');
        } else {
            $this->session->set_flashdata('error', 'No clients selected for delete.');
        }
        redirect('clients');
    }

    /**
     * GET /clients/{id}/contacts
     * View contacts for a specific client (JSON or view)
     */
    public function contacts($id = null){
        $id = (int)$id;
        if (!$id) { show_404(); }

        $client = $this->clients->get_client($id);
        if (!$client) { show_404(); }

        // Return JSON if AJAX, otherwise redirect to client view
        if ($this->input->is_ajax_request()) {
            $contacts = array();
            if ($this->db->table_exists('client_contacts')) {
                $contacts = $this->db->where('client_id', $id)->order_by('id', 'ASC')->get('client_contacts')->result();
            }
            header('Content-Type: application/json');
            echo json_encode(['ok' => true, 'contacts' => $contacts]);
            exit;
        }

        redirect($this->_view_url($id));
    }

    // POST /clients/{id}/inline-save — quick add/update from client detail tabs
    public function inline_save($client_id)
    {
        if ($this->input->method() !== 'post') {
            show_404();
            return;
        }

        require_module_access(array('clients_view', 'clients'), true);

        $client_id = (int) $client_id;
        $client = $this->clients->get_client($client_id);
        if (!$client) {
            return $this->_inline_json(false, array(), 'Client not found', 404);
        }

        $type = trim((string) $this->input->post('type'));
        $item_id = (int) $this->input->post('id');
        $title = trim((string) $this->input->post('title'));
        $status = trim((string) $this->input->post('status'));
        $priority = trim((string) $this->input->post('priority'));
        $assigned_raw = $this->input->post('assigned_to');
        $assigned_to = ($assigned_raw !== '' && $assigned_raw !== null) ? (int) $assigned_raw : null;
        $project_raw = $this->input->post('project_id');
        $project_id = ($project_raw !== '' && $project_raw !== null) ? (int) $project_raw : 0;
        // Estimate / spent hours; only the posted ones are saved. Empty box clears the value.
        $hours = array();
        foreach (array('estimate_hours', 'actual_hours') as $col) {
            if (!array_key_exists($col, $_POST)) {
                continue;
            }
            $value = estimate_hours_parse($this->input->post($col));
            if ($value === false) {
                return $this->_inline_json(false, array(), 'Hours must be a number between 0 and 9999.99.', 400);
            }
            $hours[$col] = $value;
        }

        if ($type === 'task') {
            return $this->_inline_save_task($client_id, $item_id, $title, $status, $priority, $assigned_to, $project_id, $hours);
        }
        if ($type === 'requirement') {
            return $this->_inline_save_requirement($client_id, $item_id, $title, $status, $priority, $assigned_to, $project_id, $hours);
        }
        if ($type === 'defect') {
            return $this->_inline_save_defect($client_id, $item_id, $title, $status, $priority, $assigned_to, $project_id, $hours);
        }

        return $this->_inline_json(false, array(), 'Invalid type', 400);
    }

    // POST /clients/{id}/inline-delete — delete row from client detail tabs
    public function inline_delete($client_id)
    {
        if ($this->input->method() !== 'post') {
            show_404();
            return;
        }

        require_module_access(array('clients_view', 'clients'), true);

        $client_id = (int) $client_id;
        $client = $this->clients->get_client($client_id);
        if (!$client) {
            return $this->_inline_json(false, array(), 'Client not found', 404);
        }

        $type = trim((string) $this->input->post('type'));
        $item_id = (int) $this->input->post('id');
        if ($item_id < 1) {
            return $this->_inline_json(false, array(), 'Invalid id', 400);
        }

        if ($type === 'task') {
            return $this->_inline_delete_task($client_id, $item_id);
        }
        if ($type === 'requirement') {
            return $this->_inline_delete_requirement($client_id, $item_id);
        }
        if ($type === 'defect') {
            return $this->_inline_delete_defect($client_id, $item_id);
        }

        return $this->_inline_json(false, array(), 'Invalid type', 400);
    }

    private function _inline_json($ok, $data = array(), $error = '', $status = 200)
    {
        $payload = array('ok' => (bool) $ok);
        if ($ok) {
            $payload = array_merge($payload, $data);
        } else {
            $payload['error'] = $error !== '' ? $error : 'Request failed';
        }
        return $this->output
            ->set_status_header((int) $status)
            ->set_content_type('application/json')
            ->set_output(json_encode($payload));
    }

    private function _load_assignable_users()
    {
        if (!$this->db->table_exists('users')) {
            return array();
        }

        if ($this->db->table_exists('employees') && schema_table_has_column($this->db, 'employees', 'user_id')) {
            $select = array('users.id', 'users.email');
            if (schema_table_has_column($this->db, 'users', 'name')) {
                $select[] = 'users.name';
            }
            if (schema_table_has_column($this->db, 'users', 'full_name')) {
                $select[] = 'users.full_name';
            }
            $has_emp_name = schema_table_has_column($this->db, 'employees', 'name');
            if ($has_emp_name) {
                $select[] = 'employees.name AS emp_name';
            }
            $this->db->select(implode(',', $select))
                ->from('users')
                ->join('employees', 'employees.user_id = users.id', 'left');
            if ($has_emp_name) {
                $this->db->order_by('employees.name IS NULL ASC', '', false)
                    ->order_by('employees.name', 'ASC');
            }
            $this->db->order_by('users.email', 'ASC');
            return $this->db->get()->result();
        }

        $user_select = array('id', 'email');
        if (schema_table_has_column($this->db, 'users', 'full_name')) {
            $user_select[] = 'full_name';
        }
        if (schema_table_has_column($this->db, 'users', 'name')) {
            $user_select[] = 'name';
        }

        return $this->db->select(implode(',', $user_select))
            ->from('users')
            ->order_by('email', 'ASC')
            ->get()->result();
    }

    private function _project_belongs_to_client($project_id, $client_id)
    {
        $project_id = (int) $project_id;
        $client_id = (int) $client_id;
        if ($project_id < 1 || $client_id < 1 || !$this->db->table_exists('projects')) {
            return false;
        }
        if (schema_table_has_column($this->db, 'projects', 'client_id')) {
            $row = $this->db->select('id')
                ->where('id', $project_id)
                ->where('client_id', $client_id)
                ->get('projects')
                ->row();
            if ($row) {
                return true;
            }
        }
        // Allow projects linked via this client's requirements (legacy / missing client_id).
        if ($this->db->table_exists('requirements')
            && schema_table_has_column($this->db, 'requirements', 'client_id')
            && schema_table_has_column($this->db, 'requirements', 'project_id')
        ) {
            $linked = $this->db->select('id')
                ->where('client_id', $client_id)
                ->where('project_id', $project_id)
                ->limit(1)
                ->get('requirements')
                ->row();
            if ($linked) {
                return true;
            }
        }
        return false;
    }

    private function _task_belongs_to_client($task, $client_id)
    {
        if (!$task) {
            return false;
        }
        $client_id = (int) $client_id;
        $project_id = !empty($task->project_id) ? (int) $task->project_id : 0;
        if ($project_id > 0 && $this->_project_belongs_to_client($project_id, $client_id)) {
            return true;
        }
        if (!empty($task->requirement_id)
            && $this->db->table_exists('requirements')
            && schema_table_has_column($this->db, 'requirements', 'client_id')
        ) {
            $req = $this->db->select('id')
                ->where('id', (int) $task->requirement_id)
                ->where('client_id', $client_id)
                ->get('requirements')
                ->row();
            if ($req) {
                return true;
            }
        }
        return false;
    }

    private function _inline_delete_task($client_id, $item_id)
    {
        if (!has_module_access('tasks_delete') && !has_module_access('tasks')) {
            return $this->_inline_json(false, array(), 'Access denied', 403);
        }

        $task = $this->db->where('id', $item_id)->get('tasks')->row();
        if (!$task || !$this->_task_belongs_to_client($task, $client_id)) {
            return $this->_inline_json(false, array(), 'Task not found', 404);
        }

        $current_user = (int) $this->session->userdata('user_id');
        $can_manage_all = is_admin_group() || has_module_access('tasks_delete_all');
        if ($current_user > 0 && !$can_manage_all) {
            $assigned = isset($task->assigned_to) ? (int) $task->assigned_to : 0;
            $creator = isset($task->created_by) ? (int) $task->created_by : 0;
            if ($assigned !== $current_user && $creator !== $current_user) {
                return $this->_inline_json(false, array(), 'Access denied', 403);
            }
        }

        $this->load->helper('change_tracker');
        $old_data = (array) $task;
        $this->db->where('id', $item_id)->delete('tasks');
        $description = 'Task deleted' . (isset($task->title) ? ': ' . $task->title : '');
        auto_log_delete('tasks', 'tasks', $item_id, $old_data, $description);

        return $this->_inline_json(true, array('id' => $item_id));
    }

    private function _inline_delete_requirement($client_id, $item_id)
    {
        if (!$this->db->table_exists('requirements')) {
            return $this->_inline_json(false, array(), 'Requirements module unavailable', 400);
        }
        if (!has_module_access('requirements_delete') && !has_module_access('requirements')) {
            return $this->_inline_json(false, array(), 'Access denied', 403);
        }

        $req = $this->db->where('id', $item_id)->where('client_id', (int) $client_id)->get('requirements')->row();
        if (!$req) {
            return $this->_inline_json(false, array(), 'Requirement not found', 404);
        }

        $current_user = (int) $this->session->userdata('user_id');
        $can_manage_all = is_admin_group() || has_module_access('requirements_delete_all');
        if ($current_user > 0 && !$can_manage_all) {
            $creator = isset($req->created_by) ? (int) $req->created_by : 0;
            $owner = isset($req->owner_id) ? (int) $req->owner_id : 0;
            if ($creator !== $current_user && $owner !== $current_user) {
                return $this->_inline_json(false, array(), 'Access denied', 403);
            }
        }

        if ($this->db->table_exists('tasks') && schema_table_has_column($this->db, 'tasks', 'requirement_id')) {
            $this->db->where('requirement_id', $item_id)->update('tasks', array('requirement_id' => null));
        }
        if ($this->db->table_exists('requirement_versions')) {
            $this->db->where('requirement_id', $item_id)->delete('requirement_versions');
        }
        if ($this->db->table_exists('requirement_comments')) {
            $this->db->where('requirement_id', $item_id)->delete('requirement_comments');
        }
        if ($this->db->table_exists('requirement_attachments')) {
            $this->db->where('requirement_id', $item_id)->delete('requirement_attachments');
        }
        $this->db->where('id', $item_id)->delete('requirements');

        return $this->_inline_json(true, array('id' => $item_id));
    }

    private function _inline_delete_defect($client_id, $item_id)
    {
        if (!$this->db->table_exists('project_defects')) {
            return $this->_inline_json(false, array(), 'Defects module unavailable', 400);
        }
        if (!has_module_access('defects_delete') && !has_module_access('defects')) {
            return $this->_inline_json(false, array(), 'Access denied', 403);
        }

        $this->load->model('Defect_model', 'project_defects');
        $this->load->helper(array('change_tracker', 'activity'));
        $defect = $this->project_defects->get_defect($item_id);
        if (!$defect || !$this->_project_belongs_to_client((int) $defect->project_id, $client_id)) {
            return $this->_inline_json(false, array(), 'Defect not found', 404);
        }

        auto_log_delete('defects', 'project_defects', $item_id, (array) $defect, 'Defect deleted: ' . $defect->defect_number);
        $this->project_defects->delete_defect($item_id);
        return $this->_inline_json(true, array('id' => $item_id));
    }

    private function _inline_save_task($client_id, $item_id, $title, $status, $priority, $assigned_to, $project_id, array $hours = array())
    {
        $allowed_status = module_status_codes('tasks');
        $allowed_priority = array('low', 'medium', 'high', 'urgent');
        if ($status === '' || !in_array($status, $allowed_status, true)) {
            $status = 'pending';
        }
        if ($priority === '' || !in_array($priority, $allowed_priority, true)) {
            $priority = 'medium';
        }

        $task_fields = $this->db->list_fields('tasks');
        $hours = array_intersect_key($hours, array_flip($task_fields));

        if ($item_id > 0) {
            if (!has_module_access('tasks_edit') && !has_module_access('tasks')) {
                return $this->_inline_json(false, array(), 'Access denied', 403);
            }
            $task = $this->db->where('id', $item_id)->get('tasks')->row();
            if (!$task || !$this->_task_belongs_to_client($task, $client_id)) {
                return $this->_inline_json(false, array(), 'Task not found', 404);
            }
            if ($title === '') {
                return $this->_inline_json(false, array(), 'Title is required', 400);
            }
            $update = array(
                'title' => $title,
                'status' => $status,
                'assigned_to' => $assigned_to,
            );
            if (in_array('priority', $task_fields, true)) {
                $update['priority'] = $priority;
            }
            $update = array_merge($update, $hours);
            if ($project_id > 0) {
                if (!$this->_project_belongs_to_client($project_id, $client_id)) {
                    return $this->_inline_json(false, array(), 'Invalid project', 400);
                }
                $update['project_id'] = $project_id;
            }
            $this->db->where('id', $item_id)->update('tasks', $update);
            return $this->_inline_json(true, array('id' => $item_id, 'project_id' => $project_id > 0 ? $project_id : (int) $task->project_id));
        }

        if (!has_module_access('tasks_add') && !has_module_access('tasks')) {
            return $this->_inline_json(false, array(), 'Access denied', 403);
        }
        if ($project_id < 1 || !$this->_project_belongs_to_client($project_id, $client_id)) {
            return $this->_inline_json(false, array(), 'Select a project for this client', 400);
        }
        if ($title === '') {
            $title = 'New task';
        }

        $user_id = (int) $this->session->userdata('user_id');
        $insert = array(
            'project_id' => $project_id,
            'title' => $title,
            'status' => $status,
            'assigned_to' => $assigned_to,
            'created_by' => $user_id,
        );
        if (in_array('priority', $task_fields, true)) {
            $insert['priority'] = $priority;
        }
        $insert = array_merge($insert, $hours);
        $this->db->insert('tasks', $insert);
        $new_id = (int) $this->db->insert_id();
        return $this->_inline_json(true, array('id' => $new_id, 'project_id' => $project_id));
    }

    private function _inline_save_requirement($client_id, $item_id, $title, $status, $priority, $assigned_to, $project_id, array $hours = array())
    {
        if (!$this->db->table_exists('requirements')) {
            return $this->_inline_json(false, array(), 'Requirements module unavailable', 400);
        }

        $hours = array_intersect_key($hours, array_flip($this->db->list_fields('requirements')));
        $allowed_status = module_status_codes('requirements');
        $allowed_priority = array('low', 'medium', 'high', 'critical');
        if ($status === '' || !in_array($status, $allowed_status, true)) {
            $status = 'received';
        }
        if ($priority === 'urgent') {
            $priority = 'critical';
        }
        if ($priority === '' || !in_array($priority, $allowed_priority, true)) {
            $priority = 'medium';
        }

        $resolved_project_id = null;
        if ($project_id > 0) {
            if (!$this->_project_belongs_to_client($project_id, $client_id)) {
                return $this->_inline_json(false, array(), 'Invalid project', 400);
            }
            $resolved_project_id = $project_id;
        }

        if ($item_id > 0) {
            if (!has_module_access('requirements_edit') && !has_module_access('requirements')) {
                return $this->_inline_json(false, array(), 'Access denied', 403);
            }
            $req = $this->db->where('id', $item_id)->where('client_id', (int) $client_id)->get('requirements')->row();
            if (!$req) {
                return $this->_inline_json(false, array(), 'Requirement not found', 404);
            }
            if ($title === '') {
                return $this->_inline_json(false, array(), 'Title is required', 400);
            }
            $update = array(
                'title' => $title,
                'status' => $status,
                'priority' => $priority,
                'assigned_to' => $assigned_to,
                'updated_at' => date('Y-m-d H:i:s'),
            );
            if (schema_table_has_column($this->db, 'requirements', 'project_id')) {
                $update['project_id'] = $resolved_project_id;
            }
            $this->db->where('id', $item_id)->update('requirements', array_merge($update, $hours));
            return $this->_inline_json(true, array(
                'id' => $item_id,
                'req_number' => $req->req_number,
                'project_id' => $resolved_project_id,
            ));
        }

        if (!has_module_access('requirements_add') && !has_module_access('requirements')) {
            return $this->_inline_json(false, array(), 'Access denied', 403);
        }
        if ($title === '') {
            $title = 'New requirement';
        }

        $user_id = (int) $this->session->userdata('user_id');
        $req_number = $this->_inline_generate_req_number();
        $now = date('Y-m-d H:i:s');
        $insert = array(
            'req_number' => $req_number,
            'client_id' => (int) $client_id,
            'title' => $title,
            'description' => '',
            'requirement_type' => 'new_feature',
            'priority' => $priority,
            'status' => $status,
            'received_date' => date('Y-m-d'),
            'owner_id' => $user_id,
            'assigned_to' => $assigned_to,
            'created_by' => $user_id,
            'created_at' => $now,
            'updated_at' => $now,
        );
        if (schema_table_has_column($this->db, 'requirements', 'project_id')) {
            $insert['project_id'] = $resolved_project_id;
        }
        $this->db->insert('requirements', array_merge($insert, $hours));
        $new_id = (int) $this->db->insert_id();

        if ($this->db->table_exists('requirement_versions')) {
            $this->db->insert('requirement_versions', array(
                'requirement_id' => $new_id,
                'version_no' => 1,
                'title' => $title,
                'description' => '',
                'requirement_type' => 'new_feature',
                'priority' => $priority,
                'status' => $status,
                'received_date' => date('Y-m-d'),
                'owner_id' => $user_id,
                'assigned_to' => $assigned_to,
                'created_by' => $user_id,
                'created_at' => $now,
            ));
        }

        return $this->_inline_json(true, array(
            'id' => $new_id,
            'req_number' => $req_number,
            'project_id' => $resolved_project_id,
        ));
    }

    private function _inline_save_defect($client_id, $item_id, $title, $status, $priority, $assigned_to, $project_id, array $hours = array())
    {
        if (!$this->db->table_exists('project_defects')) {
            return $this->_inline_json(false, array(), 'Defects module unavailable', 400);
        }

        $hours = array_intersect_key($hours, array_flip($this->db->list_fields('project_defects')));
        $allowed_status = module_status_codes('defects');
        $allowed_priority = array('low', 'medium', 'high', 'critical');
        if ($status === '' || !in_array($status, $allowed_status, true)) {
            $status = 'open';
        }
        if ($priority === '' || !in_array($priority, $allowed_priority, true)) {
            $priority = 'medium';
        }

        $this->load->model('Defect_model', 'project_defects');
        $this->load->helper(array('defects_releases', 'change_tracker', 'activity'));

        if ($item_id > 0) {
            if (!has_module_access('defects_edit') && !has_module_access('defects')) {
                return $this->_inline_json(false, array(), 'Access denied', 403);
            }
            $defect = $this->project_defects->get_defect($item_id);
            if (!$defect || !$this->_project_belongs_to_client((int) $defect->project_id, $client_id)) {
                return $this->_inline_json(false, array(), 'Defect not found', 404);
            }
            if ($title === '') {
                return $this->_inline_json(false, array(), 'Title is required', 400);
            }
            $uid = (int) $this->session->userdata('user_id');
            $old_assignee = (int) $defect->assigned_to;
            $save = array(
                'title' => $title,
                'status' => $status,
                'priority' => $priority,
                'assigned_to' => $assigned_to,
            );
            if ($project_id > 0) {
                if (!$this->_project_belongs_to_client($project_id, $client_id)) {
                    return $this->_inline_json(false, array(), 'Invalid project', 400);
                }
                $save['project_id'] = $project_id;
            }
            $this->project_defects->save_defect(array_merge($save, $hours), $item_id);
            if ($assigned_to && (int) $assigned_to !== $old_assignee) {
                defect_notify_assignee($item_id, (int) $assigned_to, $title, $uid);
            }
            return $this->_inline_json(true, array(
                'id' => $item_id,
                'defect_number' => $defect->defect_number,
                'project_id' => $project_id > 0 ? $project_id : (int) $defect->project_id,
            ));
        }

        if (!has_module_access('defects_add') && !has_module_access('defects')) {
            return $this->_inline_json(false, array(), 'Access denied', 403);
        }
        if ($project_id < 1 || !$this->_project_belongs_to_client($project_id, $client_id)) {
            return $this->_inline_json(false, array(), 'Select a project for this client', 400);
        }
        if ($title === '') {
            $title = 'New defect';
        }

        $uid = (int) $this->session->userdata('user_id');
        $defect_number = $this->project_defects->next_defect_number();
        $new_id = $this->project_defects->save_defect(array_merge($hours, array(
            'defect_number' => $defect_number,
            'project_id' => $project_id,
            'title' => $title,
            'description' => '',
            'severity' => 'medium',
            'priority' => $priority,
            'status' => $status,
            'reported_by' => $uid,
            'assigned_to' => $assigned_to,
        )));
        $this->project_defects->log_activity($new_id, $uid, 'created', 'Created from client tab');
        if ($assigned_to) {
            defect_notify_assignee($new_id, (int) $assigned_to, $title, $uid);
        }

        return $this->_inline_json(true, array(
            'id' => $new_id,
            'defect_number' => $defect_number,
            'project_id' => $project_id,
        ));
    }

    private function _inline_generate_req_number()
    {
        $year = date('Y');
        $prefix = 'REQ-' . $year . '-';
        $row = $this->db->like('req_number', $prefix, 'after')->order_by('id', 'DESC')->limit(1)->get('requirements')->row();
        $num = 0;
        if ($row && isset($row->req_number)) {
            $tail = substr($row->req_number, -5);
            if (ctype_digit($tail)) {
                $num = (int) $tail;
            }
        }
        $num++;
        return $prefix . str_pad((string) $num, 5, '0', STR_PAD_LEFT);
    }

    private function _client_url_type_options()
    {
        return array(
            'website' => 'Website',
            'demo' => 'Demo',
            'pos' => 'POS',
            'other' => 'Other',
        );
    }

    private function _resolve_url_type($posted)
    {
        $posted = strtolower(trim((string) $posted));
        $opts = $this->_client_url_type_options();
        if ($posted !== '' && isset($opts[$posted])) {
            return $posted;
        }
        return 'other';
    }

    /**
     * Seed multi-set UI from legacy clients columns when client_urls is empty.
     *
     * @param object $c
     * @return array
     */
    private function _seed_envs_from_client($c)
    {
        $out = array();
        if (!$c) {
            return $out;
        }
        if (!empty($c->website) || !empty($c->db_name) || !empty($c->db_host)) {
            $out[] = (object) array(
                'id' => 0,
                'url_type' => 'website',
                'version' => '1.0',
                'url' => isset($c->website) ? $c->website : '',
                'db_name' => isset($c->db_name) ? $c->db_name : '',
                'db_username' => isset($c->db_username) ? $c->db_username : '',
                'db_password' => isset($c->db_password) ? $c->db_password : '',
                'db_host' => isset($c->db_host) ? $c->db_host : '',
                'db_port' => isset($c->db_port) ? $c->db_port : '',
            );
        }
        if (!empty($c->demo_url)) {
            $out[] = (object) array(
                'id' => 0,
                'url_type' => 'demo',
                'version' => '1.0',
                'url' => $c->demo_url,
                'db_name' => '',
                'db_username' => '',
                'db_password' => '',
                'db_host' => '',
                'db_port' => '',
            );
        }
        if (!empty($c->pos_url)) {
            $out[] = (object) array(
                'id' => 0,
                'url_type' => 'pos',
                'version' => '1.0',
                'url' => $c->pos_url,
                'db_name' => '',
                'db_username' => '',
                'db_password' => '',
                'db_host' => '',
                'db_port' => '',
            );
        }
        return $out;
    }

    /**
     * Parse client_sets[] — each set has website/demo/pos URLs + one DB block.
     *
     * @return array|false
     */
    private function _parse_posted_client_envs()
    {
        $raw = $this->input->post('client_sets');
        if (!is_array($raw) || empty($raw)) {
            // Backward compat with older client_envs[] posts.
            $legacy = $this->input->post('client_envs');
            if (is_array($legacy) && !empty($legacy)) {
                return $this->_parse_legacy_client_envs($legacy);
            }
            return array();
        }

        $out = array();
        $set_num = 0;
        foreach ($raw as $set) {
            if (!is_array($set)) {
                continue;
            }
            $set_num++;
            $version = ($set_num === 1) ? '1.0' : (string) $set_num . '.0';

            $db_name = isset($set['db_name']) ? trim((string) $set['db_name']) : '';
            $db_username = isset($set['db_username']) ? trim((string) $set['db_username']) : '';
            $db_password = isset($set['db_password']) ? trim((string) $set['db_password']) : '';
            $db_host = isset($set['db_host']) ? trim((string) $set['db_host']) : '';
            $db_port = isset($set['db_port']) ? trim((string) $set['db_port']) : '';
            $has_db = ($db_name !== '' || $db_username !== '' || $db_password !== '' || $db_host !== '' || $db_port !== '');

            $urls = array(
                'website' => isset($set['website_url']) ? trim((string) $set['website_url']) : '',
                'demo' => isset($set['demo_url']) ? trim((string) $set['demo_url']) : '',
                'pos' => isset($set['pos_url']) ? trim((string) $set['pos_url']) : '',
            );

            $any_url = false;
            foreach ($urls as $url_raw) {
                if ($url_raw !== '') {
                    $any_url = true;
                    break;
                }
            }
            if (!$any_url && !$has_db) {
                continue;
            }

            $db_attached = false;
            foreach ($urls as $type => $url_raw) {
                if ($url_raw === '') {
                    continue;
                }
                $normalized = normalize_optional_url($url_raw);
                if ($normalized === false || $normalized === null || $normalized === '') {
                    $this->session->set_flashdata('error', 'URLs & Database: please enter a valid ' . strtoupper($type) . ' URL.');
                    return false;
                }
                $row = array(
                    'version' => $version,
                    'url' => $normalized,
                    'url_type' => $type,
                    'db_name' => '',
                    'db_username' => '',
                    'db_password' => '',
                    'db_host' => '',
                    'db_port' => '',
                );
                if ($has_db && !$db_attached) {
                    $row['db_name'] = $db_name;
                    $row['db_username'] = $db_username;
                    $row['db_password'] = $db_password;
                    $row['db_host'] = $db_host;
                    $row['db_port'] = $db_port;
                    $db_attached = true;
                }
                $out[] = $row;
            }

            // DB-only set (no URLs yet) — keep as website type with empty URL.
            if ($has_db && !$db_attached) {
                $out[] = array(
                    'version' => $version,
                    'url' => '',
                    'url_type' => 'website',
                    'db_name' => $db_name,
                    'db_username' => $db_username,
                    'db_password' => $db_password,
                    'db_host' => $db_host,
                    'db_port' => $db_port,
                );
            }
        }

        return $out;
    }

    /**
     * @param array $raw
     * @return array|false
     */
    private function _parse_legacy_client_envs($raw)
    {
        $out = array();
        foreach ($raw as $row) {
            if (!is_array($row)) {
                continue;
            }
            $version = isset($row['version']) ? trim((string) $row['version']) : '';
            $url_raw = isset($row['url']) ? trim((string) $row['url']) : '';
            $url_type = $this->_resolve_url_type(isset($row['url_type']) ? $row['url_type'] : 'other');
            $db_name = isset($row['db_name']) ? trim((string) $row['db_name']) : '';
            $db_username = isset($row['db_username']) ? trim((string) $row['db_username']) : '';
            $db_password = isset($row['db_password']) ? trim((string) $row['db_password']) : '';
            $db_host = isset($row['db_host']) ? trim((string) $row['db_host']) : '';
            $db_port = isset($row['db_port']) ? trim((string) $row['db_port']) : '';

            $has_db = ($db_name !== '' || $db_username !== '' || $db_password !== '' || $db_host !== '' || $db_port !== '');
            if ($url_raw === '' && !$has_db) {
                continue;
            }
            if (strlen($version) > 50) {
                $this->session->set_flashdata('error', 'URLs & Database: Version max 50 characters.');
                return false;
            }
            $normalized = '';
            if ($url_raw !== '') {
                $normalized = normalize_optional_url($url_raw);
                if ($normalized === false || $normalized === null || $normalized === '') {
                    $this->session->set_flashdata('error', 'URLs & Database: please enter a valid URL.');
                    return false;
                }
            }
            if ($version === '') {
                $version = '1.0';
            }
            $out[] = array(
                'version' => $version,
                'url' => $normalized,
                'url_type' => $url_type,
                'db_name' => $db_name,
                'db_username' => $db_username,
                'db_password' => $db_password,
                'db_host' => $db_host,
                'db_port' => $db_port,
            );
        }
        return $out;
    }

    /**
     * Derive clients.website / demo_url / pos_url / db_* from first matching sets.
     *
     * @param array $rows
     * @return array
     */
    private function _client_fields_from_envs(array $rows)
    {
        $out = array(
            'website' => null,
            'demo_url' => null,
            'pos_url' => null,
            'db_name' => null,
            'db_username' => null,
            'db_password' => null,
            'db_host' => null,
            'db_port' => null,
        );
        foreach ($rows as $row) {
            $type = isset($row['url_type']) ? (string) $row['url_type'] : 'other';
            $url = isset($row['url']) ? (string) $row['url'] : '';
            if ($url !== '') {
                if ($type === 'website' && $out['website'] === null) {
                    $out['website'] = $url;
                } elseif ($type === 'demo' && $out['demo_url'] === null) {
                    $out['demo_url'] = $url;
                } elseif ($type === 'pos' && $out['pos_url'] === null) {
                    $out['pos_url'] = $url;
                } elseif ($out['website'] === null && $type === 'other') {
                    $out['website'] = $url;
                }
            }
            if ($out['db_name'] === null) {
                $has_db = !empty($row['db_name']) || !empty($row['db_username']) || !empty($row['db_host']);
                if ($has_db) {
                    $out['db_name'] = !empty($row['db_name']) ? $row['db_name'] : null;
                    $out['db_username'] = !empty($row['db_username']) ? $row['db_username'] : null;
                    $out['db_password'] = !empty($row['db_password']) ? $row['db_password'] : null;
                    $out['db_host'] = !empty($row['db_host']) ? $row['db_host'] : null;
                    $out['db_port'] = !empty($row['db_port']) ? $row['db_port'] : null;
                }
            }
        }
        if ($out['website'] === null) {
            foreach ($rows as $row) {
                if (!empty($row['url'])) {
                    $out['website'] = $row['url'];
                    break;
                }
            }
        }
        return $out;
    }

    /**
     * @param int $client_id
     * @param array $rows
     * @return void
     */
    private function _save_posted_client_envs($client_id, array $rows)
    {
        $client_id = (int) $client_id;
        if ($client_id < 1) {
            return;
        }
        $uid = (int) $this->session->userdata('user_id');
        $this->client_urls->replace_for_client($client_id, $rows, $uid > 0 ? $uid : null);
    }

    /**
     * Compare URL/DB catalog rows without passwords (for activity logging).
     *
     * @param array $rows objects or associative arrays
     * @return string
     */
    private function _client_url_rows_signature($rows)
    {
        $parts = array();
        foreach ((array) $rows as $row) {
            $r = is_object($row) ? (array) $row : (array) $row;
            $parts[] = implode('|', array(
                isset($r['version']) ? trim((string) $r['version']) : '',
                isset($r['url']) ? trim((string) $r['url']) : '',
                isset($r['url_type']) ? trim((string) $r['url_type']) : '',
                isset($r['db_name']) ? trim((string) $r['db_name']) : '',
                isset($r['db_username']) ? trim((string) $r['db_username']) : '',
                isset($r['db_host']) ? trim((string) $r['db_host']) : '',
                isset($r['db_port']) ? trim((string) $r['db_port']) : '',
            ));
        }
        sort($parts);
        return implode("\n", $parts);
    }

    /**
     * GET /clients/urls — redirect into Clients tab.
     */
    public function urls()
    {
        require_module_access(array('clients_urls', 'clients', 'clients_list'), true);

        $client_id = (int) $this->input->get('client_id');
        $qs = 'tab=urls';
        if ($client_id > 0) {
            $qs .= '&client_id=' . $client_id;
        }
        redirect('clients?' . $qs);
    }

    /**
     * GET|POST /clients/urls/create — folded into clients create/edit.
     */
    public function url_create()
    {
        require_module_access(array('clients_urls', 'clients', 'clients_add'), true);

        $preselect_client_id = (int) $this->input->get('client_id');
        if ($preselect_client_id <= 0) {
            $preselect_client_id = (int) $this->input->post('client_id');
        }

        if ($preselect_client_id > 0 && $this->clients->get_client($preselect_client_id)) {
            $this->session->set_flashdata('info', 'Add more URL / DB sets in the URLs & Database section below.');
            redirect('clients/edit/' . $preselect_client_id . '#client-urls');
            return;
        }

        $this->session->set_flashdata('info', 'Add URL + DB sets in the URLs & Database section (use Add set for more).');
        redirect('clients/create#client-urls');
    }

    /**
     * Open client edit for a catalog row.
     */
    public function url_edit($id = null)
    {
        require_module_access(array('clients_urls', 'clients', 'clients_edit'), true);
        $id = (int) $id;
        $row = $id > 0 ? $this->client_urls->get($id) : null;
        if ($row && !empty($row->client_id)) {
            redirect('clients/edit/' . (int) $row->client_id . '#client-urls');
            return;
        }
        redirect('clients?tab=urls');
    }

    /**
     * POST /clients/urls/delete/{id}
     */
    public function url_delete($id = null)
    {
        require_module_access(array('clients_urls', 'clients', 'clients_delete'), true);

        $id = (int) $id;
        if ($id <= 0) {
            show_404();
            return;
        }
        if (strtolower((string) $this->input->method()) !== 'post') {
            show_error('Method Not Allowed', 405);
            return;
        }

        $row = $this->client_urls->get($id);
        if (!$row) {
            show_404();
            return;
        }

        $client_id = (int) $row->client_id;
        $this->client_urls->delete($id);
        if ($client_id > 0) {
            $uid = (int) $this->session->userdata('user_id');
            $url_label = isset($row->url) ? trim((string) $row->url) : '';
            $this->clients->log_activity($client_id, $uid, 'urls_changed', null, array(
                'detail' => 'Removed URL/DB set' . ($url_label !== '' ? (': ' . $url_label) : ''),
            ));
        }
        $this->session->set_flashdata('success', 'URL / DB set deleted.');
        redirect('clients?tab=urls' . ($client_id > 0 ? ('&client_id=' . $client_id) : ''));
    }

    /**
     * POST /clients/urls/delete-set — delete all rows in one env set.
     */
    public function url_delete_set()
    {
        require_module_access(array('clients_urls', 'clients', 'clients_delete'), true);

        if (strtolower((string) $this->input->method()) !== 'post') {
            show_error('Method Not Allowed', 405);
            return;
        }

        $client_id = (int) $this->input->post('client_id');
        $ids_raw = $this->input->post('ids');
        $ids = array();
        if (is_array($ids_raw)) {
            foreach ($ids_raw as $id) {
                $id = (int) $id;
                if ($id > 0) {
                    $ids[] = $id;
                }
            }
        }
        $ids = array_values(array_unique($ids));
        if (empty($ids)) {
            $this->session->set_flashdata('error', 'Nothing to delete.');
            redirect('clients?tab=urls' . ($client_id > 0 ? ('&client_id=' . $client_id) : ''));
            return;
        }

        $deleted = 0;
        foreach ($ids as $id) {
            $row = $this->client_urls->get($id);
            if (!$row) {
                continue;
            }
            if ($client_id > 0 && (int) $row->client_id !== $client_id) {
                continue;
            }
            if ($client_id <= 0) {
                $client_id = (int) $row->client_id;
            }
            $this->client_urls->delete($id);
            $deleted++;
        }

        if ($client_id > 0 && $deleted > 0) {
            $uid = (int) $this->session->userdata('user_id');
            $this->clients->log_activity($client_id, $uid, 'urls_changed', null, array(
                'detail' => 'Removed ' . $deleted . ' URL/DB row(s)',
            ));
        }

        $this->session->set_flashdata('success', 'URL / DB set deleted.');
        redirect('clients?tab=urls' . ($client_id > 0 ? ('&client_id=' . $client_id) : ''));
    }
}
