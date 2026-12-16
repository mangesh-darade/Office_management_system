<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/*
| Master MCP tool definitions (used by controllers/Mcp_master.php).
|
| Per master:
|   table, label, actions (tools to expose), fields, unique, unique_live_only, filters, hidden,
|   soft      = array(col, deleted value, live value, deleted_at column yes/no)  (omit when no soft delete)
|   auto      = array(field => array(model, method))  value made when the field is not sent on create
|   protected_ids / protected_where = rows that can never be soft deleted
| Field = array(type, max length, required, allowed values for enum)
| Types: string, text, int, decimal, bool, date, time, datetime, enum
*/

$all = array('list', 'get', 'create', 'update', 'soft_delete', 'restore');
$no_delete = array('list', 'get', 'create', 'update');
$read_only = array('list', 'get');

$status_soft = array('col' => 'status', 'deleted' => 'inactive', 'live' => 'active', 'deleted_at' => true);
$status_soft_plain = array('col' => 'status', 'deleted' => 'inactive', 'live' => 'active', 'deleted_at' => false);
$active_soft = array('col' => 'is_active', 'deleted' => '0', 'live' => '1', 'deleted_at' => false);
$flag_soft = array('col' => 'is_deleted', 'deleted' => '1', 'live' => '0', 'deleted_at' => false);

$config['mcp_masters'] = array(

    // ---------- Master data ----------
    'departments' => array(
        'table' => 'departments', 'label' => 'Department', 'actions' => $all, 'soft' => $status_soft,
        'unique' => array('dept_code'), 'unique_live_only' => true,
        'fields' => array(
            'dept_code' => array('string', 20, true), 'dept_name' => array('string', 100, true),
            'description' => array('text'), 'manager_id' => array('int'),
        ),
    ),
    'designations' => array(
        'table' => 'designations', 'label' => 'Designation', 'actions' => $all, 'soft' => $status_soft,
        'unique' => array('designation_code'), 'unique_live_only' => true,
        'fields' => array(
            'designation_code' => array('string', 20, true), 'designation_name' => array('string', 100, true),
            'designation_key' => array('string', 20), 'department_id' => array('int'), 'level' => array('int'),
        ),
    ),
    'leave_types' => array(
        'table' => 'leave_types', 'label' => 'Leave type', 'actions' => $all, 'soft' => $status_soft,
        'unique' => array('name'),
        'fields' => array(
            'name' => array('string', 50, true), 'description' => array('string', 255),
            'annual_quota' => array('decimal'), 'is_paid' => array('bool'),
        ),
    ),
    'holidays' => array(
        'table' => 'holidays', 'label' => 'Holiday', 'actions' => $all, 'soft' => $status_soft_plain,
        'unique' => array('holiday_date'),
        'fields' => array('holiday_date' => array('date', 0, true), 'name' => array('string', 255, true)),
    ),
    'statuses' => array(
        'table' => 'statuses', 'label' => 'Status', 'actions' => $all, 'soft' => $active_soft,
        'unique' => array('type', 'code'),
        'fields' => array(
            'name' => array('string', 100, true), 'code' => array('string', 50, true), 'type' => array('string', 50, true),
            'color' => array('string', 20), 'icon' => array('string', 50), 'display_order' => array('int'), 'description' => array('text'),
        ),
    ),
    'module_types' => array(
        'table' => 'module_types', 'label' => 'Module type', 'actions' => $all, 'soft' => $active_soft,
        'unique' => array('module', 'code'),
        'fields' => array(
            'name' => array('string', 100, true), 'code' => array('string', 50, true), 'module' => array('string', 50, true),
            'display_order' => array('int'), 'description' => array('text'),
        ),
    ),
    'shifts' => array(
        'table' => 'shifts', 'label' => 'Shift', 'actions' => $all, 'soft' => $active_soft,
        'fields' => array(
            'name' => array('string', 100, true), 'start_time' => array('time', 0, true), 'end_time' => array('time', 0, true),
            'late_grace_period' => array('int'), 'early_exit_grace_period' => array('int'),
        ),
    ),
    'roles' => array(
        'table' => 'roles', 'label' => 'Role', 'actions' => $all, 'soft' => $active_soft,
        'unique' => array('name'), 'protected_ids' => array(1),
        'fields' => array(
            'name' => array('string', 50, true), 'group_type' => array('string', 50),
            'sort_order' => array('int'), 'description' => array('string', 255),
        ),
    ),

    // Role access (same table as the Permission Manager screen). One row per role + module. Super Admin (role 1) is never changed.
    'permissions' => array(
        'table' => 'permissions', 'label' => 'Role access', 'actions' => array('list', 'get', 'create', 'update'),
        'unique' => array('role_id', 'module'), 'protected_where' => array('role_id' => 1),
        'filters' => array('role_id', 'module', 'can_access'),
        'fields' => array(
            'role_id' => array('int', 0, true), 'module' => array('string', 100, true), 'can_access' => array('bool', 0, true),
        ),
    ),

    // System activity log (history of who changed what). Read only: the app and MCP write it, nobody edits it.
    'activity_log' => array(
        'table' => 'activity_log', 'label' => 'Activity log', 'actions' => $read_only,
        'filters' => array('actor_id', 'entity_type', 'entity_id', 'action'),
        'hidden' => array('ip_address', 'user_agent'),
        'fields' => array(
            'entity_type' => array('string', 100), 'action' => array('string', 100), 'changes' => array('text'),
        ),
    ),

    // ---------- People ----------
    // No create (password and verification flow stay in the app). No role change (privilege safety).
    'users' => array(
        'table' => 'users', 'label' => 'User', 'actions' => array('list', 'get', 'update', 'soft_delete', 'restore'), 'soft' => $status_soft_plain,
        'dependents' => array(array('open tasks', 'tasks', 'assigned_to', array('status !=' => 'completed'))),
        'filters' => array('status', 'role_id'), 'hidden' => array('password_hash', 'email_verify_token'),
        'protected_where' => array('role_id' => 1),
        'fields' => array('name' => array('string', 120), 'phone' => array('string', 30), 'notify_attendance' => array('bool')),
    ),
    // Bank, PAN and salary columns are never returned or written.
    'employees' => array(
        'table' => 'employees', 'label' => 'Employee', 'actions' => $no_delete,
        'unique' => array('emp_code'), 'filters' => array('user_id', 'department', 'designation', 'shift_id', 'reporting_to', 'employment_type'),
        'hidden' => array('bank_name', 'bank_ac_no', 'pan_no', 'salary_ctc'),
        'auto' => array('emp_code' => array('Employee_model', 'generate_emp_code')),
        'fields' => array(
            'user_id' => array('int'), 'emp_code' => array('string', 50), 'first_name' => array('string', 80, true), 'last_name' => array('string', 80),
            'gender' => array('enum', 0, false, array('male', 'female', 'other')), 'dob' => array('date'), 'personal_email' => array('string', 190),
            'phone' => array('string', 30), 'address' => array('text'), 'city' => array('string', 100), 'state' => array('string', 100),
            'country' => array('string', 100), 'zipcode' => array('string', 20), 'join_date' => array('date'), 'probation_end' => array('date'),
            'department' => array('string', 120), 'location' => array('string', 120), 'designation' => array('string', 120),
            'shift_id' => array('int'), 'reporting_to' => array('int'),
            'employment_type' => array('enum', 0, false, array('full_time', 'part_time', 'contract', 'intern')),
            'emergency_contact_name' => array('string', 120), 'emergency_contact_phone' => array('string', 30),
        ),
    ),
    // DB connection columns are never returned or written.
    'clients' => array(
        'table' => 'clients', 'label' => 'Client', 'actions' => $all, 'soft' => $status_soft_plain,
        'actor_fields' => array('created_by'),
        'dependents' => array(array('active projects', 'projects', 'client_id', array()), array('requirements', 'requirements', 'client_id', array())),
        'unique' => array('client_code'), 'filters' => array('status', 'client_type', 'account_manager_id'),
        'hidden' => array('db_name', 'db_username', 'db_password', 'db_host', 'db_port'),
        'auto' => array('client_code' => array('Client_model', 'generate_client_code')),
        'fields' => array(
            'client_code' => array('string', 50), 'company_name' => array('string', 255, true), 'contact_person' => array('string', 200),
            'email' => array('string', 255), 'phone' => array('string', 20), 'alternate_phone' => array('string', 20),
            'website' => array('string', 255), 'demo_url' => array('string', 255), 'pos_url' => array('string', 255), 'address' => array('text'),
            'city' => array('string', 100), 'state' => array('string', 100), 'country' => array('string', 100), 'zip_code' => array('string', 20),
            'gstin' => array('string', 50), 'pan_number' => array('string', 20), 'industry' => array('string', 100), 'onboarding_date' => array('date'),
            'client_type' => array('string', 30), 'client_version' => array('string', 50), 'account_manager_id' => array('int'), 'notes' => array('text'),
        ),
    ),
    'lead_mapping' => array(
        'table' => 'lead_user_mapping', 'label' => 'Lead mapping', 'actions' => $no_delete,
        'unique' => array('lead_id', 'user_id'), 'filters' => array('lead_id', 'user_id'),
        'fields' => array('lead_id' => array('int', 0, true), 'user_id' => array('int', 0, true)),
    ),

    // ---------- Projects and work ----------
    'projects' => array(
        'table' => 'projects', 'label' => 'Project', 'actions' => $no_delete,
        'unique' => array('code'), 'filters' => array('status', 'client_id', 'manager_id', 'department_id', 'project_type'),
        'fields' => array(
            'code' => array('string', 50, true), 'name' => array('string', 190, true), 'client_id' => array('int'), 'db_name' => array('string', 191),
            'description' => array('text'), 'start_date' => array('date'), 'end_date' => array('date'), 'estimate_hours' => array('decimal'),
            'status' => array('enum', 0, false, array('planned', 'active', 'on_hold', 'completed', 'cancelled')),
            'project_type' => array('string', 50), 'manager_id' => array('int'), 'reference_url' => array('string', 500), 'department_id' => array('int'),
        ),
    ),
    'tasks' => array(
        'table' => 'tasks', 'label' => 'Task', 'actions' => $no_delete,
        'actor_fields' => array('created_by'),
        'filters' => array('project_id', 'assigned_to', 'status', 'priority', 'created_by'),
        'fields' => array(
            'project_id' => array('int'), 'title' => array('string', 190, true), 'description' => array('text'), 'assigned_to' => array('int'),
            'status' => array('enum', 0, false, array('pending', 'in_progress', 'completed', 'blocked')),
            'priority' => array('enum', 0, false, array('low', 'medium', 'high', 'urgent')),
            'start_date' => array('date'), 'due_date' => array('date'), 'estimate_hours' => array('decimal'), 'reference_url' => array('string', 500),
        ),
    ),
    // Task History tab. Create adds a history note (same as the History note box on the task screen). Old rows are never edited.
    'task_history' => array(
        'table' => 'task_activity', 'label' => 'Task history', 'actions' => array('list', 'get', 'create'),
        'filters' => array('task_id', 'user_id', 'action'),
        'fields' => array(
            'task_id' => array('int', 0, true), 'note' => array('text', 0, true),
        ),
    ),
    'requirements' => array(
        'table' => 'requirements', 'label' => 'Requirement', 'actions' => $no_delete,
        'actor_fields' => array('created_by'), 'status_type' => 'requirements',
        'filters' => array('client_id', 'project_id', 'status', 'priority', 'assigned_to', 'owner_id'),
        'fields' => array(
            'client_id' => array('int'), 'project_id' => array('int'), 'title' => array('string', 500, true), 'description' => array('text'),
            'requirement_type' => array('string', 50), 'priority' => array('string', 20), 'status' => array('string', 50),
            'budget_estimate' => array('decimal'), 'currency' => array('string', 10), 'expected_delivery_date' => array('date'),
            'received_date' => array('date'), 'owner_id' => array('int'), 'guide_id' => array('int'), 'assigned_to' => array('int'),
            'reference_url' => array('string', 500),
        ),
    ),
    // Read only: totals, submit and approve are handled by the app.
    'timesheets' => array(
        'table' => 'timesheets', 'label' => 'Timesheet', 'actions' => $read_only,
        'filters' => array('user_id', 'status', 'week_start_date', 'approved_by'), 'fields' => array(),
    ),
    'timesheet_entries' => array(
        'table' => 'timesheet_entries', 'label' => 'Timesheet entry', 'actions' => $read_only,
        'filters' => array('timesheet_id', 'project_id', 'task_id', 'work_date'), 'fields' => array(),
    ),
    'releases' => array(
        'table' => 'project_releases', 'label' => 'Release', 'actions' => $all, 'soft' => $flag_soft,
        'actor_fields' => array('created_by'),
        'dependents' => array(array('active defects', 'project_defects', 'release_id', array('is_deleted' => 0))),
        'filters' => array('project_id', 'status'),
        'fields' => array(
            'project_id' => array('int', 0, true), 'version' => array('string', 50, true), 'title' => array('string', 255), 'description' => array('text'),
            'planned_date' => array('date'), 'status' => array('enum', 0, false, array('planned', 'in_progress', 'released', 'cancelled')),
        ),
    ),
    'defects' => array(
        'table' => 'project_defects', 'label' => 'Defect', 'actions' => $all, 'soft' => $flag_soft,
        'actor_fields' => array('reported_by'),
        'filters' => array('project_id', 'release_id', 'task_id', 'status', 'severity', 'priority', 'assigned_to', 'reported_by'),
        'auto' => array('defect_number' => array('Defect_model', 'next_defect_number')),
        'fields' => array(
            'title' => array('string', 255, true), 'project_id' => array('int'), 'release_id' => array('int'), 'task_id' => array('int'),
            'description' => array('text'), 'steps_to_reproduce' => array('text'),
            'severity' => array('enum', 0, false, array('low', 'medium', 'high', 'critical')),
            'priority' => array('enum', 0, false, array('low', 'medium', 'high', 'critical')),
            'status' => array('enum', 0, false, array('open', 'in_progress', 'fixed', 'verified', 'closed', 'rejected')),
            'assigned_to' => array('int'), 'due_date' => array('date'),
        ),
    ),
    'my_works' => array(
        'table' => 'my_works', 'label' => 'Second Brain item', 'actions' => $no_delete,
        'actor_fields' => array('created_by'), 'status_type' => 'my_works',
        'filters' => array('created_for', 'created_by', 'status', 'project_id', 'client_id', 'task_id', 'work_type'),
        'fields' => array(
            'title' => array('string', 255, true), 'details' => array('text'), 'tag' => array('string', 255), 'url' => array('string', 500),
            'created_for' => array('int', 0, true), 'status' => array('string', 50), 'is_urgent' => array('bool'), 'is_important' => array('bool'),
            'due_date' => array('date'), 'estimate_hours' => array('decimal'), 'actual_hours' => array('decimal'),
            'task_id' => array('int'), 'client_id' => array('int'), 'project_id' => array('int'), 'work_type' => array('string', 50),
        ),
    ),
    'todays_plan' => array(
        'table' => 'todays_plan_items', 'label' => "Today's plan item", 'actions' => $no_delete,
        'filters' => array('user_id', 'plan_date', 'status'),
        'fields' => array(
            'user_id' => array('int', 0, true), 'plan_date' => array('date', 0, true), 'plan_time' => array('time'), 'title' => array('string', 255, true),
            'details' => array('text'), 'link_type' => array('string', 30), 'link_id' => array('int'), 'status' => array('string', 20),
            'repeat_type' => array('string', 20),
        ),
    ),
    'daily_activity' => array(
        'table' => 'daily_work_logs', 'label' => 'Daily activity', 'actions' => $no_delete,
        'filters' => array('user_id', 'task_id', 'work_date'),
        'fields' => array(
            'user_id' => array('int', 0, true), 'task_id' => array('int'), 'activity_title' => array('string', 255),
            'work_date' => array('date', 0, true), 'description' => array('text', 0, true),
        ),
    ),
    // Soft delete = cancel the meeting. Password and participants stay in the app.
    'meetings' => array(
        'table' => 'scheduled_meetings', 'label' => 'Scheduled meeting', 'actions' => $all,
        'actor_fields' => array('created_by'),
        'soft' => array('col' => 'status', 'deleted' => 'cancelled', 'live' => 'scheduled', 'deleted_at' => false),
        'filters' => array('host_user_id', 'status', 'conversation_id'), 'hidden' => array('meeting_password', 'participants_json'),
        'auto' => array('room_name' => array('Meeting_model', 'generate_secure_room_name')),
        'fields' => array(
            'title' => array('string', 255, true), 'scheduled_at' => array('datetime', 0, true), 'host_user_id' => array('int', 0, true),
            'duration_minutes' => array('int'), 'notes' => array('text'), 'conversation_id' => array('int'),
        ),
    ),
);

// Permission Manager module needed to use each master (non Super Admin OAuth users). Not listed = admin only.
$config['mcp_master_modules'] = array(
    'departments' => 'departments', 'designations' => 'designations', 'leave_types' => 'leave_types', 'holidays' => 'holidays',
    'statuses' => 'statuses', 'module_types' => 'types', 'shifts' => 'shifts', 'roles' => 'roles', 'permissions' => 'permissions',
    'activity_log' => 'activity', 'users' => 'users', 'employees' => 'employees', 'clients' => 'clients', 'lead_mapping' => 'lead_mapping',
    'projects' => 'projects', 'tasks' => 'tasks', 'task_history' => 'tasks', 'requirements' => 'requirements',
    'timesheets' => 'timesheets', 'timesheet_entries' => 'timesheets', 'releases' => 'releases', 'defects' => 'defects',
    'my_works' => 'my_works', 'todays_plan' => 'todays_plan', 'daily_activity' => 'daily_activity',
);
