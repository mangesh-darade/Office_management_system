<?php
$page_title = isset($page_title) ? (string) $page_title : 'Team Dashboard';
$group_mode = isset($group_mode) ? (string) $group_mode : 'employee';
$group_cards = isset($group_cards) ? $group_cards : array();
$is_admin_view = !empty($is_admin_view);
$type_counts = isset($type_counts) ? $type_counts : array(
    'total'        => isset($task_total) ? (int) $task_total : 0,
    'project_task' => 0,
    'my_work'      => 0,
    'ad_hoc'       => 0,
    'requirement'  => 0,
);
$my_works_status_rows = isset($my_works_status_rows) ? $my_works_status_rows : array();
$requirement_status_rows = isset($requirement_status_rows) ? $requirement_status_rows : array();
$team_dash_status_options = isset($team_dash_status_options) ? $team_dash_status_options : array(
    'task'        => $status_rows,
    'my_work'     => $my_works_status_rows,
    'requirement' => $requirement_status_rows,
);
$complete_view_on = !empty($complete_view_on);
$can_add_task = !empty($can_add_task);
$dash_clients = isset($dash_clients) && is_array($dash_clients) ? $dash_clients : array();
$dash_projects = isset($dash_projects) && is_array($dash_projects) ? $dash_projects : array();
$empty_message = 'No tasks, requirements, Second Brain items, or ad hoc items found for your team.';

$embed = isset($embed) ? (bool)$embed : (isset($_GET['embed']) ? (bool)$_GET['embed'] : (bool)$this->input->get('embed'));
if (!$embed):
  $this->load->view('partials/header', array(
    'title' => $page_title,
    'extra_css' => array('assets/css/project-dashboard.css'),
    'embed' => $embed,
  )); ?>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<?php endif; ?>

<style>
.project-dash-section {
    border-bottom: 1px dashed #cbd5e1;
    margin-bottom: 0.5rem;
    padding-bottom: 0.5rem;
}
.project-dash-section:last-child {
    border-bottom: none;
    margin-bottom: 0;
    padding-bottom: 0;
}
.project-dash-section-title {
    font-size: 0.72rem;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.4px;
    color: #64748b;
    margin-bottom: 0.35rem;
    padding-left: 0.35rem;
}
#unifiedEmployeeTasksTable {
    border-collapse: separate;
    border-spacing: 0;
    width: 100%;
}
#unifiedEmployeeTasksTable thead th {
    background-color: #f8fafc;
    color: #475569;
    font-size: 0.7rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.4px;
    border-bottom: 1px solid #e2e8f0;
    padding: 6px 10px;
}
#unifiedEmployeeTasksTable tbody td {
    padding: 6px 10px;
    border-bottom: 1px solid #f1f5f9;
    vertical-align: middle;
    font-size: 0.8125rem;
}
#unifiedEmployeeTasksTable tbody tr:last-child td {
    border-bottom: none;
}
#unifiedEmployeeTasksTable tbody tr:hover {
    background-color: #f8fafc !important;
}
.employee-dash-badge {
    box-shadow: 0 1px 2px rgba(0,0,0,0.05);
    border-radius: 6px;
    font-weight: 600;
    font-size: 0.68rem !important;
    text-transform: uppercase;
    letter-spacing: 0.3px;
    padding: 2px 6px;
}
.team-dash-focus-table-wrap {
    padding: 0.5rem !important;
    margin-top: 0.35rem !important;
    border-radius: 8px !important;
}
.team-dash-index:not(.is-user-filtered) .team-dash-items-table {
    table-layout: fixed;
    width: 100%;
}
.team-dash-index:not(.is-user-filtered) .team-dash-items-table th,
.team-dash-index:not(.is-user-filtered) .team-dash-items-table td {
    padding: 4px 3px !important;
}
.team-dash-index:not(.is-user-filtered) .team-dash-items-table th:nth-child(1),
.team-dash-index:not(.is-user-filtered) .team-dash-items-table td:nth-child(1) {
    width: auto;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}
.team-dash-index:not(.is-user-filtered) .team-dash-items-table th:nth-child(2),
.team-dash-index:not(.is-user-filtered) .team-dash-items-table td:nth-child(2) {
    width: 46px !important;
    text-align: center;
    white-space: nowrap;
}
.team-dash-index:not(.is-user-filtered) .team-dash-items-table th:nth-child(3),
.team-dash-index:not(.is-user-filtered) .team-dash-items-table td:nth-child(3) {
    width: 50px !important;
    text-align: right;
    white-space: nowrap;
}
.team-dash-index:not(.is-user-filtered) .team-dash-items-table th:nth-child(4),
.team-dash-index:not(.is-user-filtered) .team-dash-items-table td:nth-child(4) {
    width: 100px !important;
    text-align: left;
}
.team-dash-index:not(.is-user-filtered) .project-dash-status-select {
    width: 100% !important;
    max-width: 100% !important;
    min-width: 0 !important;
    font-size: 0.65rem !important;
    font-weight: 600;
    line-height: 1.2;
    padding: 0.1rem 1.15rem 0.1rem 0.3rem !important;
    border-radius: 4px !important;
    min-height: 1.45rem;
    height: auto;
    background-position: right 0.25rem center !important;
    background-size: 10px 8px !important;
}
</style>

<?php
$filter_user_id = isset($filter_user_id) ? (int) $filter_user_id : -1;
$assign_users = isset($assign_users) && is_array($assign_users) ? $assign_users : array();
$filter_department_id = isset($filter_department_id) ? (int) $filter_department_id : -1;
$filter_departments = isset($filter_departments) ? $filter_departments : array();
$filter_users = isset($filter_users) ? $filter_users : array();
$focus_raw = $this->input->get('focus');
$is_user_focused = ($filter_user_id > 0 && in_array((string) $focus_raw, array('1', 'true'), true));
?>

<div class="container-fluid project-dash-compact team-dash-index<?php echo $is_user_focused ? ' is-user-filtered' : ''; ?>">
<?php
$status_labels = array();
$status_colors = array();
$default_colors = array(
    'pending'     => '#6b7280',
    'in_progress' => '#0284c7',
    'completed'   => '#16a34a',
    'blocked'     => '#dc2626',
);
foreach ($status_rows as $sr) {
    $code = (string) $sr->code;
    $status_labels[$code] = (string) $sr->name;
    $color = isset($sr->color) ? trim((string) $sr->color) : '';
    if ($color === '' && isset($default_colors[$code])) {
        $color = $default_colors[$code];
    }
    if ($color !== '') {
        $status_colors[$code] = $color;
    }
}

$total_groups = count($group_cards);
$total_items = isset($type_counts['total']) ? (int) $type_counts['total'] : 0;

$subtitle = isset($subtitle) ? (string) $subtitle : 'Employee tasks, requirements, Second Brain, and ad hoc items';

$head_actions = '<a class="btn btn-outline-secondary btn-sm" href="' . site_url('tasks/board') . '"><i class="bi bi-kanban me-1"></i>Task Board</a>';
$head_actions .= '<a class="btn btn-outline-secondary btn-sm" href="' . site_url('tasks') . '"><i class="bi bi-list me-1"></i>All Tasks</a>';
if (function_exists('has_module_access') && (has_module_access('my_works') || has_module_access('my_works_list'))) {
    $head_actions .= '<a class="btn btn-outline-secondary btn-sm" href="' . site_url('my-works?view=overview') . '"><i class="oms-icon-brain me-1" aria-hidden="true"></i>Second Brain</a>';
}
if (function_exists('has_module_access') && (has_module_access('projects') || has_module_access('projects_list'))) {
    $head_actions .= '<a class="btn btn-outline-secondary btn-sm" href="' . site_url('projects/dashboard') . '"><i class="bi bi-speedometer2 me-1"></i>Project Dashboard</a>';
}

if (!$embed) {
    $this->load->view('partials/oms_page_head', array(
        'title'        => $page_title,
        'icon'         => 'bi-people',
        'subtitle'     => $subtitle,
        'actions_html' => $head_actions,
        'mb'           => 'mb-0',
    ));
}
?>

<?php if (!$is_user_focused): ?>
  <?php if (!$embed || !empty($filter_users)): ?>
  <div class="project-dash-filters<?php echo !$embed ? ' project-dash-filters--with-toggle' : ''; ?>">
  <?php if (!empty($filter_users)): ?>
  <div class="project-dash-filter-fields">
    <form method="get" action="<?php echo site_url('tasks/my-dashboard'); ?>" class="project-dash-filter-form" id="teamDashFilterForm">
      <?php if ($embed): ?>
      <input type="hidden" name="embed" value="1">
      <?php endif; ?>
      <?php if (!empty($complete_view_on)): ?>
      <input type="hidden" name="complete_view" value="1">
      <?php endif; ?>
      <?php if ($this->input->get('parent_tab')): ?>
      <input type="hidden" name="parent_tab" value="<?php echo esc_view($this->input->get('parent_tab'), ENT_QUOTES, 'UTF-8'); ?>">
      <?php endif; ?>
      <?php if (!empty($filter_departments)): ?>
      <label class="project-dash-filter-label">
        <span class="project-dash-filter-label-text">Department</span>
        <select name="department_id" class="form-select form-select-sm project-dash-filter-select">
          <option value="all"<?php echo $filter_department_id < 1 ? ' selected' : ''; ?>>All Departments</option>
          <?php
            $seen_dept_ids = array();
            $unique_departments = array();
            foreach ($filter_departments as $fd) {
                $dept_id = isset($fd->id) ? (int) $fd->id : 0;
                if ($dept_id < 1 || isset($seen_dept_ids[$dept_id])) {
                    continue;
                }
                $seen_dept_ids[$dept_id] = true;
                $unique_departments[] = $fd;
            }
            usort($unique_departments, function ($a, $b) {
                return strcasecmp((string) $a->dept_name, (string) $b->dept_name);
            });
          ?>
          <?php foreach ($unique_departments as $fd): ?>
            <option value="<?php echo (int) $fd->id; ?>"<?php echo $filter_department_id === (int) $fd->id ? ' selected' : ''; ?>><?php echo esc_view($fd->dept_name, ENT_QUOTES, 'UTF-8'); ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <?php endif; ?>

      <?php if (!empty($filter_projects)): ?>
      <label class="project-dash-filter-label">
        <span class="project-dash-filter-label-text">Project</span>
        <select name="project_id" class="form-select form-select-sm project-dash-filter-select">
          <option value="all"<?php echo $filter_project_id < 0 ? ' selected' : ''; ?>>All Projects</option>
          <?php foreach ($filter_projects as $fp): ?>
            <option value="<?php echo (int)$fp->id; ?>"<?php echo $filter_project_id === (int)$fp->id ? ' selected' : ''; ?>><?php echo esc_view($fp->name, ENT_QUOTES, 'UTF-8'); ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <?php endif; ?>

      <label class="project-dash-filter-label">
        <span class="project-dash-filter-label-text">Status</span>
        <select name="status" class="form-select form-select-sm project-dash-filter-select">
          <option value="all"<?php echo $filter_status === 'all' ? ' selected' : ''; ?>>All Statuses</option>
          <?php foreach ($status_rows as $sr): ?>
            <option value="<?php echo esc_view($sr->code, ENT_QUOTES, 'UTF-8'); ?>"<?php echo $filter_status === $sr->code ? ' selected' : ''; ?>><?php echo esc_view($sr->name, ENT_QUOTES, 'UTF-8'); ?></option>
          <?php endforeach; ?>
        </select>
      </label>

      <label class="project-dash-filter-label">
        <span class="project-dash-filter-label-text">Employee</span>
        <select name="user_id" class="form-select form-select-sm project-dash-filter-select">
          <option value="all"<?php echo $filter_user_id < 0 ? ' selected' : ''; ?>>All Employees</option>
          <?php foreach ($filter_users as $fu): ?>
            <?php
              $fu_id = (int) $fu->id;
              $fu_name = isset($fu->name) ? trim((string) $fu->name) : '';
              $fu_label = $fu_name !== '' ? $fu_name : ($fu_id > 0 ? 'User #' . $fu_id : 'Unassigned');
            ?>
            <option value="<?php echo $fu_id; ?>"<?php echo $filter_user_id === $fu_id ? ' selected' : ''; ?>><?php echo esc_view($fu_label, ENT_QUOTES, 'UTF-8'); ?></option>
          <?php endforeach; ?>
        </select>
      </label>

      <label class="project-dash-filter-label project-dash-filter-search">
        <span class="project-dash-filter-label-text">Search</span>
        <input type="search" id="teamDashSearch" value=""
               class="form-control form-control-sm project-dash-filter-select"
               placeholder="Employee or task…"
               autocomplete="off"
               aria-label="Search employees or tasks">
      </label>
    </form>
  </div>
  <?php endif; ?>
    <?php if (!$embed): ?>
    <div class="project-dash-complete-toggle" id="teamDashCompleteToggleWrap">
      <div class="form-check form-switch mb-0">
        <input class="form-check-input" type="checkbox" role="switch" id="teamDashCompleteToggle"<?php echo $complete_view_on ? ' checked' : ''; ?>>
        <label class="form-check-label" for="teamDashCompleteToggle">Completed</label>
      </div>
    </div>
    <?php endif; ?>
  </div>
  <?php endif; ?>

  <div class="project-dash-summary">
    <div class="project-dash-stat">
      <div class="project-dash-stat-label">Employees</div>
      <div class="project-dash-stat-value"><?php echo (int) $total_groups; ?></div>
    </div>
    <div class="project-dash-stat">
      <div class="project-dash-stat-label">Total Items</div>
      <div class="project-dash-stat-value"><?php echo (int) $total_items; ?></div>
    </div>
    <div class="project-dash-stat">
      <div class="project-dash-stat-label">Project Tasks</div>
      <div class="project-dash-stat-value"><?php echo (int) (isset($type_counts['project_task']) ? $type_counts['project_task'] : 0); ?></div>
    </div>
    <div class="project-dash-stat">
      <div class="project-dash-stat-label">Requirements</div>
      <div class="project-dash-stat-value"><?php echo (int) (isset($type_counts['requirement']) ? $type_counts['requirement'] : 0); ?></div>
    </div>
    <div class="project-dash-stat">
      <div class="project-dash-stat-label">Ad Hoc</div>
      <div class="project-dash-stat-value"><?php echo (int) (isset($type_counts['ad_hoc']) ? $type_counts['ad_hoc'] : 0); ?></div>
    </div>
  </div>
<?php else: ?>
  <header class="mw-focus-screen-head">
    <?php 
      $backParams = $_GET;
      unset($backParams['user_id'], $backParams['focus']);
      $parentTab = isset($backParams['parent_tab']) ? trim((string) $backParams['parent_tab']) : '';
      if ($embed) {
          $backParams['embed'] = 1;
          $backUrl = site_url('tasks/my-dashboard') . (empty($backParams) ? '' : '?' . http_build_query($backParams));
      } elseif ($parentTab !== '') {
          unset($backParams['parent_tab']);
          $backParams['tab'] = $parentTab;
          $backUrl = site_url('my-works') . '?' . http_build_query($backParams);
      } else {
          $backUrl = site_url('tasks/my-dashboard') . (empty($backParams) ? '' : '?' . http_build_query($backParams));
      }
    ?>
    <a class="btn btn-outline-secondary btn-sm mw-focus-back-btn" href="<?php echo esc_view($backUrl); ?>" title="Back to Team Dashboard">
      <i class="bi bi-arrow-left me-1"></i>Back
    </a>
    <?php 
      // Use display_name from controller (set based on filtered user_id), fallback to first card entity name
      $display_name_header = isset($display_name) && !empty($display_name) ? $display_name : '';
      if (empty($display_name_header) && !empty($group_cards[0]['entity']->name)) {
          $display_name_header = $group_cards[0]['entity']->name;
      }
      if (empty($display_name_header)) $display_name_header = 'Employee';
      $focus_item_count = isset($task_total) ? (int) $task_total : 0;
      if (!empty($group_cards[0]['items']) && is_array($group_cards[0]['items'])) {
          $focus_item_count = count($group_cards[0]['items']);
      }
    ?>
    <h1 class="mw-focus-screen-title"><?php echo esc_view($display_name_header); ?></h1>
    <span class="badge bg-primary-subtle text-primary border border-primary-subtle ms-2 align-self-center"><?php echo (int) $focus_item_count; ?> item<?php echo (int) $focus_item_count === 1 ? '' : 's'; ?></span>
    <?php if (!$embed): ?>
    <div class="project-dash-complete-toggle ms-auto" id="teamDashCompleteToggleWrap">
      <div class="form-check form-switch mb-0">
        <input class="form-check-input" type="checkbox" role="switch" id="teamDashCompleteToggle"<?php echo $complete_view_on ? ' checked' : ''; ?>>
        <label class="form-check-label" for="teamDashCompleteToggle">Completed</label>
      </div>
    </div>
    <?php endif; ?>
  </header>
<?php endif; ?>


<?php if (empty($group_cards)): ?>
  <div class="card project-dash-card">
    <div class="card-body text-center py-4 text-muted">
      <i class="bi bi-inbox d-block mb-2" style="font-size:2rem;"></i>
      <?php echo esc_view($empty_message); ?>
    </div>
  </div>
<?php else: ?>
  <?php
  $render_team_dash_items_table = function (array $section_items, array $options = array()) use ($team_dash_status_options, $complete_view_on, $can_add_task, $assign_users, $filter_user_id) {
      $table_id = isset($options['table_id']) ? (string) $options['table_id'] : '';
      $table_class = isset($options['table_class']) ? (string) $options['table_class'] : 'table table-sm project-dash-task-table mb-0';
      $is_full = !empty($options['full_width']);
      $show_client_project = isset($options['show_client_project']) ? !empty($options['show_client_project']) : $is_full;
      $show_created_at = isset($options['show_created_at']) ? !empty($options['show_created_at']) : $is_full;
      $show_assign = false; // Assigned To column is hidden on request.
      $show_act = $is_full || !empty($complete_view_on); // Spent Hr: always on the employee list.
      $allow_add = $can_add_task && !empty($options['allow_add']);

      if (empty($section_items) && !$allow_add) {
          echo '<div class="project-dash-section-empty"><span>No items</span></div>';
          return;
      }

      if ($allow_add && empty($options['no_add_bar'])) {
          echo '<div class="team-dash-add-bar d-flex justify-content-end mb-1">';
          echo '<button type="button" class="btn btn-outline-primary btn-sm team-dash-add-btn" title="Add task" aria-label="Add task"><i class="bi bi-plus-lg"></i></button>';
          echo '</div>';
      }

      // Full list opens with the newest Created At first.
      $order_attr = '';
      if ($is_full && $show_created_at) {
          $created_col = $show_client_project ? 5 : 3;
          $order_attr = ' data-order=\'[[' . $created_col . ',"desc"]]\'';
      }
      echo '<table' . ($table_id !== '' ? ' id="' . esc_view($table_id, ENT_QUOTES, 'UTF-8') . '"' : '') . ' class="' . esc_view($table_class, ENT_QUOTES, 'UTF-8') . ' team-dash-items-table"' . $order_attr . ' data-can-add="' . ($allow_add ? '1' : '0') . '" data-show-client-project="' . ($show_client_project ? '1' : '0') . '" data-show-created-at="' . ($show_created_at ? '1' : '0') . '" data-show-act="' . ($show_act ? '1' : '0') . '">';
      echo '<thead><tr>';
      // Full: Client, Project, Task, Created By, Date, Created At, Est Hrs, Status
      if ($show_client_project) {
          echo '<th>Client</th>';
          echo '<th>Project</th>';
      }
      echo '<th class="team-col-task">Task</th>';
      if ($show_created_at) {
          echo '<th>Created By</th>';
      }
      echo '<th class="team-col-date">Date</th>';
      if ($show_created_at) {
          echo '<th>Created At</th>';
      }
      echo '<th class="text-end team-col-est">Est Hrs</th>';
      if ($show_act) {
          echo '<th class="text-end team-col-act">Spent Hr</th>';
      }
      echo '<th class="text-start team-col-status">Status</th>';
      if ($show_assign) {
          echo '<th class="text-start">Assigned To</th>';
      }
      echo '</tr></thead><tbody>';

      if (!function_exists('estimate_hours_row')) {
          $this->load->helper('estimate_hours');
      }

      foreach ($section_items as $item) {
          $item_status = isset($item['status']) ? (string) $item['status'] : 'pending';
          $item_label = isset($item['status_label']) ? (string) $item['status_label'] : ucfirst(str_replace('_', ' ', $item_status));
          $item_date = isset($item['date']) ? (string) $item['date'] : '—';
          $item_date_sort = 0;
          if ($item_date !== '' && $item_date !== '—') {
              $parsed = strtotime($item_date);
              if ($parsed) {
                  $item_date = date('d M', $parsed);
                  $item_date_sort = $parsed;
              }
          }
          $item_created_at = '';
          $item_created_sort = 0;
          if (!empty($item['created_at'])) {
              $cat_ts = strtotime((string) $item['created_at']);
              if ($cat_ts) {
                  $item_created_at = date('d M Y', $cat_ts);
                  $item_created_sort = $cat_ts;
              }
          }
          $item_created_by = isset($item['created_by_name']) ? trim((string) $item['created_by_name']) : '';
          $badge_color = isset($item['status_color']) ? (string) $item['status_color'] : '#6b7280';
          $item_title = isset($item['title']) ? (string) $item['title'] : '';
          $item_url = isset($item['url']) ? (string) $item['url'] : '#';
          $item_detail = isset($item['detail']) ? trim((string) $item['detail']) : '';
          $item_client = isset($item['client_name']) ? trim((string) $item['client_name']) : '';
          $item_project = isset($item['project_name']) ? trim((string) $item['project_name']) : '';
          $item_est = estimate_hours_row(isset($item['estimate_hours']) ? $item['estimate_hours'] : null);
          $item_act = $show_act
              ? estimate_hours_row(isset($item['actual_hours']) ? $item['actual_hours'] : null)
              : '';
          $status_scope = isset($item['status_scope']) ? (string) $item['status_scope'] : 'task';
          $item_status_options = isset($team_dash_status_options[$status_scope]) ? $team_dash_status_options[$status_scope] : (isset($team_dash_status_options['task']) ? $team_dash_status_options['task'] : array());
          $has_status_match = false;
          foreach ($item_status_options as $sr) {
              if (isset($sr->code) && (string) $sr->code === $item_status) {
                  $has_status_match = true;
                  break;
              }
          }
          $row_bg = $badge_color . ($is_full ? '08' : '14');
          ?>
          <tr class="project-dash-task-row project-dash-task-row-<?php echo esc_view($item_status); ?>" data-est="<?php echo isset($item['estimate_hours']) ? (float) $item['estimate_hours'] : 0; ?>" data-act="<?php echo isset($item['actual_hours']) ? (float) $item['actual_hours'] : 0; ?>" data-date="<?php echo !empty($item['date']) && strtotime((string) $item['date']) ? date('Y-m-d', strtotime((string) $item['date'])) : ''; ?>" data-client="<?php echo esc_view($item_client, ENT_QUOTES, 'UTF-8'); ?>" data-project="<?php echo esc_view($item_project, ENT_QUOTES, 'UTF-8'); ?>" style="--pd-row-status-color:<?php echo esc_view($badge_color, ENT_QUOTES, 'UTF-8'); ?>;background:<?php echo esc_view($row_bg, ENT_QUOTES, 'UTF-8'); ?>;">
            <?php if ($show_client_project): ?>
            <td><span class="team-dash-client text-muted" title="<?php echo esc_view($item_client !== '' ? $item_client : '—', ENT_QUOTES, 'UTF-8'); ?>"><?php echo esc_view($item_client !== '' ? $item_client : '—'); ?></span></td>
            <td><span class="team-dash-project text-muted" title="<?php echo esc_view($item_project !== '' ? $item_project : '—', ENT_QUOTES, 'UTF-8'); ?>"><?php echo esc_view($item_project !== '' ? $item_project : '—'); ?></span></td>
            <?php endif; ?>
            <td>
              <a href="<?php echo esc_view($item_url, ENT_QUOTES, 'UTF-8'); ?>" class="project-dash-task-title" title="<?php echo esc_view($item_title, ENT_QUOTES, 'UTF-8'); ?><?php echo $item_detail !== '' ? ' — ' . esc_view($item_detail, ENT_QUOTES, 'UTF-8') : ''; ?>">
                <?php echo esc_view($item_title); ?>
              </a>
              <?php if (!$show_client_project && ($item_project !== '' || $item_client !== '')): ?>
              <div class="text-muted" style="font-size:0.7rem;line-height:1.1;" title="<?php echo esc_view(trim($item_client . ' / ' . $item_project, ' /'), ENT_QUOTES, 'UTF-8'); ?>"><?php echo esc_view($item_project !== '' ? $item_project : $item_client); ?></div>
              <?php endif; ?>
            </td>
            <?php if ($show_created_at): ?>
            <td class="text-nowrap text-muted" style="font-size:0.75rem;" title="<?php echo esc_view($item_created_by !== '' ? $item_created_by : '—', ENT_QUOTES, 'UTF-8'); ?>"><?php echo esc_view($item_created_by !== '' ? $item_created_by : '—'); ?></td>
            <?php endif; ?>
            <td data-order="<?php echo (int) $item_date_sort; ?>">
              <span class="project-dash-date" title="<?php echo esc_view($item_date, ENT_QUOTES, 'UTF-8'); ?>"><?php echo esc_view($item_date); ?></span>
            </td>
            <?php if ($show_created_at): ?>
            <td class="text-nowrap text-muted" style="font-size:0.75rem;" data-order="<?php echo (int) $item_created_sort; ?>"><?php echo esc_view($item_created_at !== '' ? $item_created_at : '—'); ?></td>
            <?php endif; ?>
            <td class="text-end text-nowrap project-dash-est" title="Estimate (hrs)"><?php echo esc_view($item_est); ?></td>
            <?php if ($show_act): ?>
            <td class="text-end text-nowrap project-dash-act" title="Spent (hrs)"><?php echo esc_view($item_act); ?></td>
            <?php endif; ?>
            <td>
              <select class="form-select form-select-sm project-dash-status-select"
                      data-item-id="<?php echo (int) $item['id']; ?>"
                      data-item-type="<?php echo esc_view($item['item_type'], ENT_QUOTES, 'UTF-8'); ?>"
                      data-item-source="<?php echo esc_view(isset($item['item_source']) ? (string) $item['item_source'] : '', ENT_QUOTES, 'UTF-8'); ?>"
                      data-estimate-hours="<?php echo esc_view(isset($item['estimate_hours']) && $item['estimate_hours'] !== null && $item['estimate_hours'] !== '' ? (string) $item['estimate_hours'] : '', ENT_QUOTES, 'UTF-8'); ?>"
                      data-actual-hours="<?php echo esc_view(isset($item['actual_hours']) && $item['actual_hours'] !== null && $item['actual_hours'] !== '' ? (string) $item['actual_hours'] : '', ENT_QUOTES, 'UTF-8'); ?>"
                      data-prev-status="<?php echo esc_view($item_status, ENT_QUOTES, 'UTF-8'); ?>"
                      style="color:<?php echo esc_view($badge_color, ENT_QUOTES, 'UTF-8'); ?>;background-color:<?php echo esc_view($badge_color, ENT_QUOTES, 'UTF-8'); ?>1a;border-color:<?php echo esc_view($badge_color, ENT_QUOTES, 'UTF-8'); ?>40;"
                      title="<?php echo esc_view($item_label, ENT_QUOTES, 'UTF-8'); ?>"
                      aria-label="Status for <?php echo esc_view($item_title, ENT_QUOTES, 'UTF-8'); ?>">
                <?php if (!$has_status_match && $item_label !== ''): ?>
                  <option value="<?php echo esc_view($item_status, ENT_QUOTES, 'UTF-8'); ?>" selected data-color="<?php echo esc_view($badge_color, ENT_QUOTES, 'UTF-8'); ?>">
                    <?php echo esc_view($item_label); ?>
                  </option>
                <?php endif; ?>
                <?php foreach ($item_status_options as $sr): ?>
                  <option value="<?php echo esc_view($sr->code, ENT_QUOTES, 'UTF-8'); ?>"
                          data-color="<?php echo esc_view($sr->color, ENT_QUOTES, 'UTF-8'); ?>"
                          <?php echo $sr->code === $item_status ? 'selected' : ''; ?>>
                    <?php echo esc_view($sr->name); ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </td>
            <?php if ($show_assign): ?>
            <td>
              <select class="form-select form-select-sm team-dash-assign-select"
                      data-item-id="<?php echo (int) $item['id']; ?>"
                      data-item-type="<?php echo esc_view($item['item_type'], ENT_QUOTES, 'UTF-8'); ?>"
                      data-item-source="<?php echo esc_view(isset($item['item_source']) ? (string) $item['item_source'] : '', ENT_QUOTES, 'UTF-8'); ?>"
                      data-prev="<?php echo (int) $filter_user_id; ?>">
                <?php foreach ($assign_users as $au): ?>
                  <option value="<?php echo (int) $au->user_id; ?>"<?php echo (int) $au->user_id === (int) $filter_user_id ? ' selected' : ''; ?>><?php echo esc_view($au->name); ?></option>
                <?php endforeach; ?>
              </select>
            </td>
            <?php endif; ?>
          </tr>
          <?php
      }
      echo '</tbody>';
      if ($is_full) {
          // Totals of the listed items; rewritten by the filters.
          $sum_est = 0;
          $sum_act = 0;
          foreach ($section_items as $item) {
              $sum_est += isset($item['estimate_hours']) ? (float) $item['estimate_hours'] : 0;
              $sum_act += isset($item['actual_hours']) ? (float) $item['actual_hours'] : 0;
          }
          echo '<tfoot class="table-light"><tr><th>Total</th>';
          if ($show_client_project) {
              echo '<th></th><th></th>';
          }
          if ($show_created_at) {
              echo '<th></th><th></th><th></th>';
          } else {
              echo '<th></th>';
          }
          echo '<th class="text-end team-total-est">' . round($sum_est, 2) . '</th>';
          echo '<th class="text-end team-total-act">' . round($sum_act, 2) . '</th>';
          echo '<th></th>';
          if ($show_assign) {
              echo '<th></th>';
          }
          echo '</tr></tfoot>';
      }
      echo '</table>';
  };
  ?>
  <?php if ($is_user_focused && !empty($group_cards)): ?>
    <?php
      $card = $group_cards[0];
      $items = isset($card['items']) ? $card['items'] : array();
      $focus_item_count = count($items);
    ?>
    <div class="table-responsive bg-white border shadow-sm team-dash-focus-table-wrap">
      <?php
        // Total est hours stat for focused user
        $total_est_hrs = 0;
        foreach ($items as $_it) {
            if (!empty($_it['estimate_hours'])) {
                $total_est_hrs += (float) $_it['estimate_hours'];
            }
        }
      ?>
      <?php if ($total_est_hrs > 0): ?>
      <div class="d-flex gap-4 px-3 py-2 justify-content-end align-items-center" style="background:#f8fafc;border-bottom:1px solid #e2e8f0;">
        <div class="d-flex flex-column align-items-end" style="line-height:1.2;">
          <span class="text-muted" style="font-size:0.65rem;text-transform:uppercase;letter-spacing:0.5px;font-weight:600;">Items</span>
          <span class="fw-bold text-dark" style="font-size:0.9rem;"><?php echo (int) $focus_item_count; ?></span>
        </div>
        <div class="d-flex flex-column align-items-end" style="line-height:1.2;">
          <span class="text-muted" style="font-size:0.65rem;text-transform:uppercase;letter-spacing:0.5px;font-weight:600;">Total Estimated</span>
          <span class="fw-bold text-primary" style="font-size:0.9rem;"><?php echo number_format($total_est_hrs, 1); ?> <span style="font-size:0.75rem;font-weight:500;">hrs</span></span>
        </div>
      </div>
      <?php endif; ?>
      <?php if (empty($items) && !$can_add_task): ?>
        <div class="text-center py-3 text-muted small">
          <i class="bi bi-inbox d-block mb-1" style="font-size:1.5rem;"></i>
          No items found for this employee.
        </div>
      <?php else: ?>
        <?php
          // Filter lists are made from the rows shown in this table.
          $filter_statuses = array();
          $filter_clients = array();
          $filter_projects = array();
          foreach ($items as $_it) {
              $_code = isset($_it['status']) ? (string) $_it['status'] : '';
              if ($_code !== '') {
                  $filter_statuses[$_code] = !empty($_it['status_label']) ? (string) $_it['status_label'] : ucfirst(str_replace('_', ' ', $_code));
              }
              if (!empty($_it['client_name'])) {
                  $filter_clients[trim((string) $_it['client_name'])] = trim((string) $_it['client_name']);
              }
              if (!empty($_it['project_name'])) {
                  $filter_projects[trim((string) $_it['project_name'])] = trim((string) $_it['project_name']);
              }
          }
          asort($filter_statuses);
          natcasesort($filter_clients);
          natcasesort($filter_projects);
          $filter_lists = array(
              'teamDashStatusFilter'  => array('All status', $filter_statuses),
              'teamDashClientFilter'  => array('All clients', $filter_clients),
              'teamDashProjectFilter' => array('All projects', $filter_projects),
          );
        ?>
        <div class="d-flex flex-wrap align-items-center gap-2 px-2 py-2">
          <?php foreach ($filter_lists as $filter_id => $filter_list): ?>
          <select id="<?php echo $filter_id; ?>" autocomplete="off" class="form-select form-select-sm w-auto team-dash-row-filter" style="max-width:14rem;" aria-label="<?php echo esc_view($filter_list[0]); ?>">
            <option value=""><?php echo esc_view($filter_list[0]); ?></option>
            <?php foreach ($filter_list[1] as $value => $label): ?>
            <option value="<?php echo esc_view((string) $value, ENT_QUOTES, 'UTF-8'); ?>"><?php echo esc_view($label); ?></option>
            <?php endforeach; ?>
          </select>
          <?php endforeach; ?>
          <select id="teamDashDateFilter" autocomplete="off" class="form-select form-select-sm w-auto" aria-label="Filter tasks by date">
            <option value="">All dates</option>
            <option value="<?php echo date('Y-m-d'); ?>">Today</option>
            <option value="<?php echo date('Y-m-d', strtotime('-1 day')); ?>">Last day</option>
          </select>
          <label class="small text-muted mb-0" for="teamDashDateFrom">From</label>
          <input type="date" id="teamDashDateFrom" autocomplete="off" class="form-control form-control-sm w-auto team-dash-row-filter">
          <label class="small text-muted mb-0" for="teamDashDateTo">To</label>
          <input type="date" id="teamDashDateTo" autocomplete="off" class="form-control form-control-sm w-auto team-dash-row-filter">
        </div>
        <?php $render_team_dash_items_table($items, array(
          'table_id'            => 'unifiedEmployeeTasksTable',
          'table_class'         => 'table table-hover table-striped datatable sortable-table align-middle mb-0',
          'full_width'          => true,
          'allow_add'           => true,
          'no_add_bar'          => true,
          'show_client_project' => true,
        )); ?>
      <?php endif; ?>
    </div>
  <?php else: ?>
    <div class="row project-dash-grid align-items-start">
      <?php foreach ($group_cards as $card): ?>
        <?php
          $entity = isset($card['entity']) ? $card['entity'] : null;
          $items = isset($card['items']) ? $card['items'] : array();
          $item_count = count($items);
          $entity_name = ($entity && isset($entity->name)) ? (string) $entity->name : '';
          $grid_col_class = $is_user_focused ? 'col-12 team-dash-grid-col-full' : 'col-sm-6 col-lg-4 col-xl-3 team-dash-grid-col';
          $team_search_bits = array(strtolower($entity_name));
          foreach ($items as $it) {
              if (!empty($it['title'])) {
                  $team_search_bits[] = strtolower((string) $it['title']);
              }
              if (!empty($it['client_name'])) {
                  $team_search_bits[] = strtolower((string) $it['client_name']);
              }
              if (!empty($it['project_name'])) {
                  $team_search_bits[] = strtolower((string) $it['project_name']);
              }
          }
          $team_search_hay = implode(' ', $team_search_bits);
          $card_assignee_id = ($group_mode === 'employee' && $entity && isset($entity->id)) ? (int) $entity->id : 0;
        ?>
        <div class="<?php echo esc_view($grid_col_class); ?>" data-team-search="<?php echo esc_view($team_search_hay, ENT_QUOTES, 'UTF-8'); ?>"<?php echo $card_assignee_id > 0 ? ' data-assignee-id="' . $card_assignee_id . '"' : ''; ?>>
          <div class="card project-dash-card">
            <div class="card-body">
              <div class="project-dash-head d-flex align-items-start">
                  <?php if ($entity && isset($entity->id)): ?>
                    <?php 
                      $paramName = ($group_mode === 'employee') ? 'user_id' : 'project_id';
                      $linkParams = $_GET;
                      unset($linkParams['embed'], $linkParams['focus']);
                      $linkExtra = array($paramName => (int) $entity->id, 'focus' => 1);
                      if ($embed) {
                          $linkParams['embed'] = 1;
                      }
                      if ($complete_view_on) {
                          $linkParams['complete_view'] = 1;
                      } else {
                          unset($linkParams['complete_view']);
                      }
                      if ($this->input->get('parent_tab')) {
                          $linkParams['parent_tab'] = (string) $this->input->get('parent_tab');
                      }
                      $targetUrl = site_url('tasks/my-dashboard') . '?' . http_build_query(array_merge($linkParams, $linkExtra)); 
                    ?>
                    <a href="<?php echo esc_view($targetUrl); ?>" class="project-dash-head-link text-decoration-none d-flex align-items-start justify-content-between flex-grow-1" title="View all items for <?php echo esc_view($entity_name, ENT_QUOTES, 'UTF-8'); ?>">
                      <div class="project-dash-head-main">
                        <span class="project-dash-project-name text-primary fw-semibold"><?php echo esc_view($entity_name); ?></span>
                      </div>
                      <span class="project-dash-count<?php echo $item_count < 1 ? ' is-zero' : ''; ?>" title="<?php echo (int) $item_count; ?> item(s)">
                        <?php echo (int) $item_count; ?>
                      </span>
                    </a>
                    <?php if ($can_add_task): ?>
                    <button type="button" class="btn btn-outline-primary btn-sm team-dash-add-btn ms-1 flex-shrink-0" title="Add task" aria-label="Add task"><i class="bi bi-plus-lg"></i></button>
                    <?php endif; ?>
                  <?php else: ?>
                    <div class="project-dash-head-main">
                      <span class="project-dash-project-name text-body" title="<?php echo esc_view($entity_name, ENT_QUOTES, 'UTF-8'); ?>"><?php echo esc_view($entity_name); ?></span>
                    </div>
                    <span class="project-dash-count<?php echo $item_count < 1 ? ' is-zero' : ''; ?>" title="<?php echo (int) $item_count; ?> item(s)">
                      <?php echo (int) $item_count; ?>
                    </span>
                  <?php endif; ?>
              </div>

              <?php if (empty($items) && !$can_add_task): ?>
                <div class="project-dash-task-list">
                  <div class="project-dash-empty">
                    <i class="bi bi-inbox"></i>
                    <span>No items</span>
                  </div>
                </div>
              <?php else: ?>
                <div class="project-dash-task-list project-dash-task-list-section">
                  <?php $render_team_dash_items_table($items, array('allow_add' => true, 'no_add_bar' => true)); ?>
                </div>
              <?php endif; ?>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
<?php endif; ?>
</div>
<?php if ($can_add_task): ?>
<template id="teamDashInlineRowTpl">
<tr class="team-dash-inline-row project-dash-task-row">
  <td class="team-dash-inline-client-cell">
    <select class="form-select form-select-sm team-dash-inline-client" aria-label="Client">
      <option value="">Client</option>
      <?php foreach ($dash_clients as $cl): ?>
        <option value="<?php echo (int) $cl->id; ?>"><?php echo esc_view(isset($cl->company_name) ? $cl->company_name : ''); ?></option>
      <?php endforeach; ?>
    </select>
  </td>
  <td class="team-dash-inline-project-cell">
    <select class="form-select form-select-sm team-dash-inline-project" aria-label="Project">
      <option value="">Project</option>
      <?php foreach ($dash_projects as $pr): ?>
        <option value="<?php echo (int) $pr->id; ?>" data-client-id="<?php echo isset($pr->client_id) ? (int) $pr->client_id : 0; ?>"><?php echo esc_view(isset($pr->name) ? $pr->name : ''); ?></option>
      <?php endforeach; ?>
    </select>
  </td>
  <td><input type="text" class="form-control form-control-sm team-dash-inline-title" maxlength="500" placeholder="Title" aria-label="Task title"></td>
  <td class="text-muted team-dash-inline-created-by-cell" style="font-size:0.75rem;">—</td>
  <td data-order="0"><span class="project-dash-date text-muted">—</span></td>
  <td class="text-muted team-dash-inline-created-cell" style="font-size:0.75rem;" data-order="9999999999">—</td>
  <td class="text-end text-nowrap project-dash-est text-muted">—</td>
  <td class="text-end text-nowrap project-dash-act text-muted">—</td>
  <td class="text-nowrap">
    <div class="d-flex align-items-center gap-1 justify-content-between">
      <span class="text-muted small team-dash-inline-hint">Auto-saves</span>
      <button type="button" class="btn btn-outline-secondary btn-sm team-dash-inline-cancel" title="Cancel" aria-label="Cancel"><i class="bi bi-x-lg"></i></button>
    </div>
  </td>
</tr>
</template>
<?php endif; ?>
<script>
(function () {
  var completeToggle = document.getElementById('teamDashCompleteToggle');
  if (completeToggle) {
    completeToggle.addEventListener('change', function () {
      var params = new URLSearchParams(window.location.search);
      if (this.checked) {
        params.set('complete_view', '1');
      } else {
        params.delete('complete_view');
      }
      window.location.search = params.toString();
    });
  }

  var form = document.getElementById('teamDashFilterForm');
  if (form) {
    var selects = form.querySelectorAll('select.project-dash-filter-select');
    selects.forEach(function (select) {
      select.addEventListener('change', function () {
        form.submit();
      });
    });
  }

  var teamSearch = document.getElementById('teamDashSearch');
  var teamGrid = document.querySelector('.team-dash-index .project-dash-grid');
  function applyTeamSearch() {
    if (!teamSearch || !teamGrid) {
      return;
    }
    var q = String(teamSearch.value || '').trim().toLowerCase();
    teamGrid.querySelectorAll('[data-team-search]').forEach(function (col) {
      var hay = String(col.getAttribute('data-team-search') || '');
      col.style.display = (q === '' || hay.indexOf(q) >= 0) ? '' : 'none';
    });
  }
  if (teamSearch) {
    teamSearch.addEventListener('input', applyTeamSearch);
    teamSearch.addEventListener('search', applyTeamSearch);
    teamSearch.addEventListener('keydown', function (e) {
      if (e.key === 'Enter') {
        e.preventDefault();
      }
    });
  }

  var csrfName = <?php echo json_encode($this->security->get_csrf_token_name()); ?>;
  var csrfHash = <?php echo json_encode($this->security->get_csrf_hash()); ?>;
  var createUrl = <?php echo json_encode(site_url('tasks/ajax-dashboard-create-task')); ?>;
  var focusAssigneeId = <?php echo (int) $filter_user_id; ?>;
  var showClientProject = <?php echo !empty($show_client_project) ? 'true' : 'false'; ?>;
  var canAddTask = <?php echo $can_add_task ? 'true' : 'false'; ?>;
  <?php
  $team_dash_status_js = array();
  foreach ($team_dash_status_options as $scope_key => $scope_rows) {
      $team_dash_status_js[$scope_key] = array();
      if (!is_array($scope_rows)) {
          continue;
      }
      foreach ($scope_rows as $sr) {
          if (!is_object($sr) || !isset($sr->code)) {
              continue;
          }
          $team_dash_status_js[$scope_key][] = array(
              'code'  => (string) $sr->code,
              'name'  => isset($sr->name) ? (string) $sr->name : (string) $sr->code,
              'color' => isset($sr->color) && (string) $sr->color !== '' ? (string) $sr->color : '#6b7280',
          );
      }
  }
  if (empty($team_dash_status_js['task'])) {
      $team_dash_status_js['task'] = array(
          array('code' => 'pending', 'name' => 'Pending', 'color' => '#6c757d'),
          array('code' => 'in_progress', 'name' => 'In Progress', 'color' => '#007bff'),
          array('code' => 'completed', 'name' => 'Completed', 'color' => '#28a745'),
          array('code' => 'blocked', 'name' => 'Blocked', 'color' => '#dc3545'),
      );
  }
  ?>
  var teamDashStatusOptions = <?php echo json_encode($team_dash_status_js); ?>;

  function filterProjectOptions(projectSelect, clientId) {
    if (!projectSelect) {
      return;
    }
    var cid = parseInt(clientId, 10) || 0;
    var options = projectSelect.querySelectorAll('option');
    var keepVal = '';
    options.forEach(function (opt) {
      if (!opt.value) {
        opt.hidden = false;
        return;
      }
      var optClient = parseInt(opt.getAttribute('data-client-id') || '0', 10) || 0;
      var show = (cid < 1) || (optClient === cid) || (optClient === 0);
      opt.hidden = !show;
      if (show && opt.value === projectSelect.value) {
        keepVal = opt.value;
      }
    });
    projectSelect.value = keepVal;
  }

  function escapeHtml(text) {
    return $('<div>').text(text == null ? '' : String(text)).html();
  }

  function statusOptionsForScope(scope) {
    var key = scope || 'task';
    if (teamDashStatusOptions[key] && teamDashStatusOptions[key].length) {
      return teamDashStatusOptions[key];
    }
    return teamDashStatusOptions.task || [];
  }

  function buildSavedRowHtml(data) {
    var status = data.status || 'pending';
    var scope = data.status_scope || 'task';
    var statusOpts = statusOptionsForScope(scope);
    var color = data.status_color || '#6b7280';
    var label = data.status_label || 'Pending';
    var matched = false;
    statusOpts.forEach(function (opt) {
      if (opt.code === status) {
        matched = true;
        if (!data.status_color && opt.color) {
          color = opt.color;
        }
        if (!data.status_label && opt.name) {
          label = opt.name;
        }
      }
    });
    var bg = color + '14';
    var title = data.title || '';
    var url = data.url || '#';
    var client = data.client_name || '—';
    var project = data.project_name || '—';
    var showCP = $table && $table.length ? ($table.attr('data-show-client-project') === '1') : false;
    var showCreatedAt = $table && $table.length ? ($table.attr('data-show-created-at') === '1') : false;
    var html = '<tr class="project-dash-task-row project-dash-task-row-' + escapeHtml(status) + '" style="--pd-row-status-color:' + escapeHtml(color) + ';background:' + escapeHtml(bg) + ';">';
    if (showCP) {
      html += '<td><span class="team-dash-client text-muted" title="' + escapeHtml(client) + '">' + escapeHtml(client) + '</span></td>';
      html += '<td><span class="team-dash-project text-muted" title="' + escapeHtml(project) + '">' + escapeHtml(project) + '</span></td>';
    }
    html += '<td><a href="' + escapeHtml(url) + '" class="project-dash-task-title" title="' + escapeHtml(title) + '">' + escapeHtml(title) + '</a></td>';
    if (showCreatedAt) {
      var createdBy = data.created_by_name ? String(data.created_by_name) : '—';
      html += '<td class="text-muted" style="font-size:0.75rem;" title="' + escapeHtml(createdBy) + '">' + escapeHtml(createdBy) + '</td>';
    }
    html += '<td data-order="0"><span class="project-dash-date">—</span></td>';
    if (showCreatedAt) {
      var createdAt = '—';
      var createdSort = 0;
      if (data.created_at) {
        var catTs = Date.parse(String(data.created_at).replace(/-/g, '/'));
        if (!isNaN(catTs)) {
          var d = new Date(catTs);
          var months = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
          createdAt = ('0' + d.getDate()).slice(-2) + ' ' + months[d.getMonth()] + ' ' + d.getFullYear();
          createdSort = Math.floor(catTs / 1000);
        }
      }
      html += '<td class="text-muted" style="font-size:0.75rem;" data-order="' + createdSort + '">' + escapeHtml(createdAt) + '</td>';
    }
    html += '<td class="text-end text-nowrap project-dash-est">—</td>';
    if ($table && $table.length && $table.attr('data-show-act') === '1') {
      html += '<td class="text-end text-nowrap project-dash-act">—</td>';
    }
    html += '<td><select class="form-select form-select-sm project-dash-status-select"';
    html += ' data-item-id="' + (data.id || 0) + '"';
    html += ' data-item-type="' + escapeHtml(data.item_type || 'project_task') + '"';
    html += ' data-item-source="' + escapeHtml(data.item_source || 'tasks') + '"';
    html += ' data-estimate-hours="" data-actual-hours="" data-prev-status="' + escapeHtml(status) + '"';
    html += ' style="color:' + escapeHtml(color) + ';background-color:' + escapeHtml(color) + '1a;border-color:' + escapeHtml(color) + '40;"';
    html += ' title="' + escapeHtml(label) + '">';
    if (!matched) {
      html += '<option value="' + escapeHtml(status) + '" selected data-color="' + escapeHtml(color) + '">' + escapeHtml(label) + '</option>';
    }
    statusOpts.forEach(function (opt) {
      html += '<option value="' + escapeHtml(opt.code) + '" data-color="' + escapeHtml(opt.color || '#6b7280') + '"' + (opt.code === status ? ' selected' : '') + '>' + escapeHtml(opt.name) + '</option>';
    });
    html += '</select></td></tr>';
    return html;
  }

  // Status / client / project / date filters. Other rows are taken out and DataTables is rebuilt,
  // so it also works where the table has no search or has more than one page.
  var teamDashHiddenRows = [];
  // Today / Last day is a short way to fill From and To.
  $(document).off('change.teamDashDate').on('change.teamDashDate', '#teamDashDateFilter', function () {
    $('#teamDashDateFrom, #teamDashDateTo').val(this.value);
    applyTeamDashFilters();
  });
  $(document).off('change.teamDashRow').on('change.teamDashRow', '.team-dash-row-filter', function () {
    if (this.type === 'date') {
      $('#teamDashDateFilter').val('');
    }
    applyTeamDashFilters();
  });

  function applyTeamDashFilters() {
    var $table = $('#unifiedEmployeeTasksTable');
    var status = $('#teamDashStatusFilter').val();
    var client = $('#teamDashClientFilter').val();
    var project = $('#teamDashProjectFilter').val();
    var from = $('#teamDashDateFrom').val();
    var to = $('#teamDashDateTo').val();
    if (!$table.length) {
      return;
    }
    destroyTeamDashDataTable($table);
    var $body = $table.find('tbody');
    $body.append(teamDashHiddenRows);
    teamDashHiddenRows = [];
    $body.find('tr[data-date]').each(function () {
      var date = this.getAttribute('data-date');
      var show = true;
      if (status && $(this).find('.project-dash-status-select').val() !== status) {
        show = false;
      }
      if (client && this.getAttribute('data-client') !== client) {
        show = false;
      }
      if (project && this.getAttribute('data-project') !== project) {
        show = false;
      }
      // Rows without a date are left out when a date is chosen.
      if ((from && (!date || date < from)) || (to && (!date || date > to))) {
        show = false;
      }
      if (!show) {
        teamDashHiddenRows.push(this);
        $(this).detach();
      }
    });
    // Totals of the rows left in the table, taken before DataTables splits them into pages.
    var est = 0;
    var act = 0;
    $body.find('tr[data-date]').each(function () {
      est += parseFloat(this.getAttribute('data-est')) || 0;
      act += parseFloat(this.getAttribute('data-act')) || 0;
    });
    $table.find('.team-total-est').text(Math.round(est * 100) / 100);
    $table.find('.team-total-act').text(Math.round(act * 100) / 100);
    initTeamDashDataTable($table);
  }

  function destroyTeamDashDataTable($table) {
    if (!$table || !$table.length) {
      return false;
    }
    var tbl = $table[0];
    var wasDt = false;
    try {
      if ($.fn.dataTable && $.fn.dataTable.isDataTable && $.fn.dataTable.isDataTable(tbl)) {
        $table.DataTable().destroy();
        wasDt = true;
      }
    } catch (e) {}
    tbl.classList.remove('dataTable');
    delete tbl.dataset.dtInited;
    $table.find('tbody tr td.dataTables_empty').closest('tr').remove();
    return wasDt || $table.hasClass('datatable') || $table.hasClass('sortable-table');
  }

  function initTeamDashDataTable($table) {
    if (!$table || !$table.length || !window.DataTable) {
      return;
    }
    var tbl = $table[0];
    if (tbl.dataset.dtInited === '1' || tbl.classList.contains('dataTable')) {
      return;
    }
    if (!$table.hasClass('datatable') && !$table.hasClass('sortable-table')) {
      return;
    }
    try {
      new DataTable(tbl);
      tbl.dataset.dtInited = '1';
    } catch (e) {}
  }

  function bumpTeamDashCounts($table, delta) {
    delta = parseInt(delta, 10) || 0;
    if (!delta) {
      return;
    }
    var $badge = $('.mw-focus-screen-head .badge').first();
    if ($badge.length) {
      var n = (parseInt($badge.text(), 10) || 0) + delta;
      if (n < 0) {
        n = 0;
      }
      $badge.text(n + ' item' + (n === 1 ? '' : 's'));
    }
    var $card = $table.closest('.project-dash-card');
    var $count = $card.find('.project-dash-count').first();
    if ($count.length) {
      var c = (parseInt($count.text(), 10) || 0) + delta;
      if (c < 0) {
        c = 0;
      }
      $count.text(c);
      $count.toggleClass('is-zero', c < 1);
      $count.attr('title', c + ' item(s)');
    }
  }

  if (canAddTask) {
    $(document).on('click', '.team-dash-add-btn', function () {
      var $wrap = $(this).closest('.team-dash-add-bar').parent();
      var $table = $wrap.find('table.team-dash-items-table').first();
      if (!$table.length) {
        $table = $(this).closest('.project-dash-card, .team-dash-focus-table-wrap').find('table.team-dash-items-table').first();
      }
      var tpl = document.getElementById('teamDashInlineRowTpl');
      if (!$table.length || !tpl || !tpl.content) {
        return;
      }
      if ($table.find('tbody .team-dash-inline-row').length) {
        $table.find('.team-dash-inline-title').first().focus();
        return;
      }
      destroyTeamDashDataTable($table);
      var row = tpl.content.firstElementChild.cloneNode(true);
      if ($table.attr('data-show-client-project') !== '1') {
        $(row).find('.team-dash-inline-client-cell, .team-dash-inline-project-cell').remove();
      }
      if ($table.attr('data-show-created-at') !== '1') {
        $(row).find('.team-dash-inline-created-cell, .team-dash-inline-created-by-cell').remove();
      }
      var $col = $(this).closest('[data-assignee-id]');
      if ($col.length) {
        row.setAttribute('data-assignee-id', $col.attr('data-assignee-id') || '');
      } else if (focusAssigneeId > 0) {
        row.setAttribute('data-assignee-id', String(focusAssigneeId));
      }
      if ($table.attr('data-show-act') !== '1') {
        $(row).find('.project-dash-act').remove();
      }
      $table.find('tbody').prepend(row);
      $(row).find('.team-dash-inline-title').focus();
    });

    $(document).on('change', '.team-dash-inline-client', function () {
      var $row = $(this).closest('tr');
      filterProjectOptions($row.find('.team-dash-inline-project')[0], $(this).val());
    });

    $(document).on('mousedown', '.team-dash-inline-cancel', function () {
      $(this).closest('tr.team-dash-inline-row').attr('data-cancel', '1');
    });

    $(document).on('click', '.team-dash-inline-cancel', function () {
      var $row = $(this).closest('tr.team-dash-inline-row');
      var $table = $row.closest('table');
      $row.remove();
      initTeamDashDataTable($table);
    });

    function saveInlineRow($row, opts) {
      opts = opts || {};
      if (!$row || !$row.length || !$row.hasClass('team-dash-inline-row')) {
        return;
      }
      if ($row.attr('data-saving') === '1' || $row.attr('data-cancel') === '1') {
        return;
      }
      var title = String($row.find('.team-dash-inline-title').val() || '').trim();
      if (!title) {
        if (opts.quiet) {
          var $tableEmpty = $row.closest('table');
          $row.remove();
          initTeamDashDataTable($tableEmpty);
          return;
        }
        $row.find('.team-dash-inline-title').focus();
        return;
      }
      var payload = {
        title: title,
        client_id: $row.find('.team-dash-inline-client').length ? ($row.find('.team-dash-inline-client').val() || '') : '',
        project_id: $row.find('.team-dash-inline-project').length ? ($row.find('.team-dash-inline-project').val() || '') : ''
      };
      var assignee = parseInt($row.attr('data-assignee-id') || '0', 10) || 0;
      if (assignee > 0) {
        payload.assigned_to = assignee;
      }
      payload[csrfName] = csrfHash;
      $row.attr('data-saving', '1');
      $row.find('.team-dash-inline-title, .team-dash-inline-client, .team-dash-inline-project, .team-dash-inline-cancel').prop('disabled', true);
      $.ajax({
        url: createUrl,
        type: 'POST',
        dataType: 'json',
        data: payload,
        success: function (response) {
          if (!response || !response.success) {
            alert((response && response.error) ? response.error : 'Failed to create task.');
            $row.removeAttr('data-saving');
            $row.find('.team-dash-inline-title, .team-dash-inline-client, .team-dash-inline-project, .team-dash-inline-cancel').prop('disabled', false);
            return;
          }
          if (response.data) {
            var $table = $row.closest('table');
            destroyTeamDashDataTable($table);
            $row.replaceWith(buildSavedRowHtml(response.data));
            bumpTeamDashCounts($table, 1);
            initTeamDashDataTable($table);
          } else {
            window.location.reload();
          }
        },
        error: function () {
          alert('An error occurred while creating the task.');
          $row.removeAttr('data-saving');
          $row.find('.team-dash-inline-title, .team-dash-inline-client, .team-dash-inline-project, .team-dash-inline-cancel').prop('disabled', false);
        }
      });
    }

    $(document).on('keydown', '.team-dash-inline-title', function (e) {
      if (e.key === 'Enter') {
        e.preventDefault();
        saveInlineRow($(this).closest('tr.team-dash-inline-row'));
      } else if (e.key === 'Escape') {
        e.preventDefault();
        var $row = $(this).closest('tr.team-dash-inline-row');
        $row.attr('data-cancel', '1');
        var $table = $row.closest('table');
        $row.remove();
        initTeamDashDataTable($table);
      }
    });

    $(document).on('focusout', 'tr.team-dash-inline-row', function () {
      var $row = $(this);
      setTimeout(function () {
        if (!$row.closest('body').length) {
          return;
        }
        if ($row.attr('data-cancel') === '1' || $row.attr('data-saving') === '1') {
          return;
        }
        if ($row.has(document.activeElement).length) {
          return;
        }
        saveInlineRow($row, { quiet: true });
      }, 120);
    });
  }

  $(document).on('change', '.team-dash-assign-select', function() {
      var $s = $(this), prev = $s.data('prev');
      $.post(<?php echo json_encode(site_url('tasks/ajax_update_item_assignee')); ?>, {
          id: $s.data('item-id'), type: $s.data('item-type'), source: $s.data('item-source') || '', assignee: $s.val()
      }, null, 'json').done(function (r) {
          if (r && r.success) { $s.closest('tr').fadeOut(300); } else { alert((r && r.error) || 'Failed'); $s.val(prev); }
      }).fail(function () { alert('Failed'); $s.val(prev); });
  });
  $(document).on('change', '.project-dash-status-select', function() {
      var $select = $(this);
      var itemId = $select.data('item-id');
      var itemType = $select.data('item-type');
      var itemSource = $select.data('item-source') || '';
      var newStatus = $select.val();
      var $selectedOption = $select.find('option:selected');
      var newColor = $selectedOption.data('color');
      
      $select.css({
          'color': newColor,
          'background-color': newColor + '1a',
          'border-color': newColor + '40'
      });
      $select.closest('tr').css({
          '--pd-row-status-color': newColor,
          'background-color': newColor + '14'
      });
      
      $.ajax({
          url: '<?php echo site_url('tasks/ajax_update_item_status'); ?>',
          type: 'POST',
          dataType: 'json',
          data: {
              id: itemId,
              type: itemType,
              source: itemSource,
              status: newStatus,
              actual_hours: $select.attr('data-actual-hours') || '',
              <?php echo $this->security->get_csrf_token_name(); ?>: '<?php echo $this->security->get_csrf_hash(); ?>'
          },
          success: function(response) {
              if (!response.success) {
                  if (response.need_actual_hours && window.omsActualHours) {
                      window.omsActualHours.prompt({
                          estimate: $select.attr('data-estimate-hours') || null
                      }).then(function (hours) {
                          if (hours === null) {
                              var prev = $select.attr('data-prev-status');
                              if (prev) { $select.val(prev); }
                              return;
                          }
                          $select.attr('data-actual-hours', String(hours));
                          $select.trigger('change');
                      });
                      return;
                  }
                  alert(response.error || 'Failed to update status.');
                  var prev = $select.attr('data-prev-status');
                  if (prev) {
                      $select.val(prev);
                  }
              } else {
                  $select.attr('data-prev-status', newStatus);
                  $select.removeAttr('data-actual-hours');
              }
          },
          error: function() {
              alert('An error occurred while updating the status.');
          }
      });
  });
})();
</script>
<?php if (!$embed) {
  $this->load->view('partials/footer');
} else {
  echo '<script src="' . base_url('assets/js/actual-hours-complete.js') . '"></script>';
} ?>
