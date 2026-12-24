<?php $this->load->view('partials/header', ['title' => 'Project Details', 'extra_css' => ['assets/css/projects.css']]); ?>

<div class="container-fluid py-1 px-2 project-detail-page project-detail-compact">
  <?php if ($this->session->flashdata('success')): ?><div class="alert alert-success py-1 px-2 mb-1 small"><?php echo esc_view($this->session->flashdata('success')); ?></div><?php endif; ?>
  <?php if ($this->session->flashdata('error')): ?><div class="alert alert-danger py-1 px-2 mb-1 small"><?php echo esc_view($this->session->flashdata('error')); ?></div><?php endif; ?>
  <?php $this->load->view('partials/import_errors'); ?>

  <div class="project-detail-toolbar mb-1">
    <a class="project-detail-back" href="<?php echo site_url('projects'); ?>" title="Back to Projects">
      <i class="bi bi-arrow-left"></i>
    </a>
    <div class="project-detail-title-row">
      <a class="project-detail-crumb" href="<?php echo site_url('projects'); ?>">Projects</a>
      <span class="project-detail-sep" aria-hidden="true">/</span>
      <?php if (!empty($project->code)): ?>
      <span class="project-detail-code"><?php echo esc_view($project->code); ?></span>
      <span class="project-detail-dot" aria-hidden="true">·</span>
      <?php endif; ?>
      <h1 class="project-detail-name" title="<?php echo esc_view($project->name); ?>"><?php echo esc_view($project->name); ?></h1>
      <?php echo module_status_badge((string) $project->status, 'projects'); ?>
      <?php
        $complete_view_on = !empty($complete_view_on);
        $show_complete_toggle = !in_array((string) $this->input->get('tab'), array('releases', 'history'), true);
      ?>
    </div>
    <div class="project-detail-actions">
    <div class="project-detail-complete-toggle<?php echo $show_complete_toggle ? '' : ' d-none'; ?>" id="projDetailCompleteToggleWrap">
      <div class="form-check form-switch mb-0">
        <input class="form-check-input" type="checkbox" role="switch" id="projDetailCompleteToggle"<?php echo $complete_view_on ? ' checked' : ''; ?>>
        <label class="form-check-label" for="projDetailCompleteToggle">Completed</label>
      </div>
    </div>
      <a class="btn btn-outline-secondary btn-sm" href="<?php echo site_url('projects/dashboard'); ?>" title="Project Dashboard"><i class="bi bi-speedometer2"></i><span class="d-none d-md-inline ms-1">Dashboard</span></a>
      <?php if (function_exists('has_module_access') && (has_module_access('projects_edit') || has_module_access('projects'))): ?>
      <a class="btn btn-primary btn-sm" href="<?php echo site_url('projects/'.$project->id.'/edit'); ?>" title="Edit project"><i class="bi bi-pencil"></i></a>
      <?php endif; ?>
      <?php if (function_exists('has_module_access') && (has_module_access('projects_delete') || has_module_access('projects'))): ?>
      <form method="post" action="<?php echo site_url('projects/'.$project->id.'/delete'); ?>" class="d-inline" onsubmit="return confirm('Delete this project?');">
        <input type="hidden" name="<?php echo $this->security->get_csrf_token_name(); ?>" value="<?php echo $this->security->get_csrf_hash(); ?>">
        <button type="submit" class="btn btn-danger btn-sm" title="Delete project"><i class="bi bi-trash"></i></button>
      </form>
      <?php endif; ?>
    </div>
  </div>

  <?php if (!empty($project->reference_url)): ?>
  <div class="project-detail-ref mb-1">
    <?php $this->load->view('partials/reference_url_display', ['reference_url' => $project->reference_url, 'wrapper_class' => 'mb-0']); ?>
  </div>
  <?php endif; ?>

  <!-- Stats Row -->
  <div class="project-detail-stats mb-1">
    <div class="project-detail-stat-card project-detail-stat-progress">
      <span class="project-detail-stat-label">Progress</span>
      <strong class="project-detail-stat-value"><?php echo (int) $progress; ?>%</strong>
      <div class="project-detail-progress-bar" role="progressbar" aria-valuenow="<?php echo (int) $progress; ?>" aria-valuemin="0" aria-valuemax="100">
        <span style="width:<?php echo (int) $progress; ?>%;"></span>
      </div>
    </div>
    <div class="project-detail-stat-card">
      <span class="project-detail-stat-label">Pending</span>
      <strong class="project-detail-stat-value text-secondary"><?php echo (int) $stats['pending']; ?></strong>
    </div>
    <div class="project-detail-stat-card">
      <span class="project-detail-stat-label">In Progress</span>
      <strong class="project-detail-stat-value text-info"><?php echo (int) $stats['in_progress']; ?></strong>
    </div>
    <div class="project-detail-stat-card">
      <span class="project-detail-stat-label">Blocked</span>
      <strong class="project-detail-stat-value text-danger"><?php echo (int) $stats['blocked']; ?></strong>
    </div>
    <div class="project-detail-stat-card">
      <span class="project-detail-stat-label">Completed</span>
      <strong class="project-detail-stat-value text-success"><?php echo (int) $stats['completed']; ?></strong>
    </div>
    <div class="project-detail-stat-card project-detail-stat-meta">
      <span class="project-detail-stat-label">Dates</span>
      <div class="project-detail-dates text-muted">
        <span><i class="bi bi-calendar-event"></i> <?php echo $project->start_date ? date('M j, Y', strtotime($project->start_date)) : '—'; ?></span>
        <span><i class="bi bi-calendar-check"></i> <?php echo $project->end_date ? date('M j, Y', strtotime($project->end_date)) : '—'; ?></span>
      </div>
    </div>
    <div class="project-detail-stat-card">
      <span class="project-detail-stat-label">Estimate (hrs)</span>
      <strong class="project-detail-stat-value">
        <?php
          if (!function_exists('estimate_hours_display')) {
              $this->load->helper('estimate_hours');
          }
          echo esc_view(estimate_hours_display(isset($project->estimate_hours) ? $project->estimate_hours : null));
        ?>
      </strong>
    </div>
    <div class="project-detail-stat-card project-detail-stat-team">
      <span class="project-detail-stat-label">Team</span>
      <div class="project-detail-team-row">
        <div class="project-detail-avatars">
          <?php $count = 0; foreach ($members as $m): if ($count > 3) { break; } ?>
          <span class="project-detail-avatar" title="<?php echo esc_view($m->name ?: $m->email); ?>"><?php echo strtoupper(substr($m->name ?: $m->email, 0, 1)); ?></span>
          <?php $count++; endforeach; ?>
          <?php if (count($members) > 4): ?>
          <span class="project-detail-avatar project-detail-avatar-more">+<?php echo count($members) - 4; ?></span>
          <?php endif; ?>
          <?php if (empty($members)): ?>
          <span class="small text-muted">—</span>
          <?php endif; ?>
        </div>
        <?php if (function_exists('has_module_access') && (has_module_access('projects_edit') || has_module_access('projects') || (function_exists('is_admin_group') && is_admin_group()))): ?>
        <a href="<?php echo site_url('projects/' . $project->id . '/members'); ?>" class="btn btn-outline-primary btn-sm project-detail-members-btn">Members</a>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <?php
    $history = isset($history) && is_array($history) ? $history : array();
    $can_note = function_exists('has_module_access') && (has_module_access('projects') || has_module_access('projects_list'));
    $project_action_label = function ($action) {
      $map = array(
        'created' => 'Created',
        'updated' => 'Updated',
        'note' => 'Note',
        'comment' => 'Note',
      );
      $key = strtolower((string) $action);
      return isset($map[$key]) ? $map[$key] : ucfirst(str_replace('_', ' ', (string) $action));
    };
  ?>

  <!-- Main Content Tabs -->
  <?php
    $show_defects_tab = function_exists('has_module_access') && (has_module_access('defects') || has_module_access('defects_list'));
    $show_releases_tab = function_exists('has_module_access') && (has_module_access('releases') || has_module_access('releases_list'));
    $defects = isset($defects) ? $defects : array();
    $releases = isset($releases) ? $releases : array();
    $assignable_users = isset($assignable_users) ? $assignable_users : array();
    $can_manage_tasks = !empty($can_manage_tasks);
    $can_manage_requirements = !empty($can_manage_requirements);
    $can_manage_defects = !empty($can_manage_defects);
    $can_manage_releases = !empty($can_manage_releases);
    $can_delete_tasks = !empty($can_delete_tasks);
    $can_delete_requirements = !empty($can_delete_requirements);
    $can_delete_defects = !empty($can_delete_defects);
    $can_delete_releases = !empty($can_delete_releases);
    $client_names = isset($client_names) ? $client_names : array();
    $project_client_id = !empty($project->client_id) ? (int) $project->client_id : 0;
    $active_tab = trim((string) $this->input->get('tab'));
    if ($active_tab === '' || !in_array($active_tab, array('tasks', 'requirements', 'defects', 'releases', 'history'), true)) {
      $active_tab = 'tasks';
    }
    if ($active_tab === 'defects' && !$show_defects_tab) {
      $active_tab = 'tasks';
    }
    if ($active_tab === 'releases' && !$show_releases_tab) {
      $active_tab = 'tasks';
    }

    $task_statuses = module_status_codes('tasks');
    $req_statuses = module_status_codes('requirements');
    $defect_statuses = module_status_codes('defects');
    $release_statuses = module_status_codes('releases');
    $task_priorities = array('low', 'medium', 'high', 'urgent');
    $defect_priorities = array('low', 'medium', 'high', 'critical');
    $req_priorities = array('low', 'medium', 'high', 'critical');

    $project_view_user_label = function ($u) {
      if (isset($u->emp_name) && trim((string) $u->emp_name) !== '') {
        return trim((string) $u->emp_name);
      }
      if (isset($u->full_name) && trim((string) $u->full_name) !== '') {
        return trim((string) $u->full_name);
      }
      if (isset($u->name) && trim((string) $u->name) !== '') {
        return trim((string) $u->name);
      }
      return isset($u->email) ? (string) $u->email : '';
    };

    $project_view_assignee_label = function ($row) {
      if (!empty($row->assignee_name)) {
        return (string) $row->assignee_name;
      }
      if (!empty($row->assignee_email)) {
        $parts = explode('@', (string) $row->assignee_email);
        return $parts[0];
      }
      return '—';
    };

    ob_start();
    foreach ($assignable_users as $u) {
      $uid = (int) $u->id;
      $ulabel = $project_view_user_label($u);
      echo '<option value="' . $uid . '">' . esc_view($ulabel) . '</option>';
    }
    $inline_user_options = ob_get_clean();

    $inline_client_options = '<option value="">—</option>';
    foreach ($client_names as $cid => $cname) {
        $inline_client_options .= '<option value="' . (int) $cid . '"' . ($project_client_id === (int) $cid ? ' selected' : '') . '>' . esc_view($cname) . '</option>';
    }

    $complete_view_on = !empty($complete_view_on);
  ?>
  <div class="project-detail-tabs-row mb-1">
    <ul class="nav nav-tabs nav-tabs-sm project-detail-tabs mb-0" id="projectTabs" role="tablist">
      <li class="nav-item" role="presentation">
          <button class="nav-link<?php echo $active_tab === 'tasks' ? ' active' : ''; ?>" id="tasks-tab" data-bs-toggle="tab" data-bs-target="#tasks" type="button" role="tab" aria-controls="tasks" aria-selected="<?php echo $active_tab === 'tasks' ? 'true' : 'false'; ?>"><i class="bi bi-list-check me-1"></i>Tasks <span class="badge rounded-pill bg-light text-dark border ms-1"><?php echo count($tasks); ?></span></button>
      </li>
      <li class="nav-item" role="presentation">
          <button class="nav-link<?php echo $active_tab === 'requirements' ? ' active' : ''; ?>" id="requirements-tab" data-bs-toggle="tab" data-bs-target="#requirements" type="button" role="tab" aria-controls="requirements" aria-selected="<?php echo $active_tab === 'requirements' ? 'true' : 'false'; ?>"><i class="bi bi-clipboard-check me-1"></i>Requirements <span class="badge rounded-pill bg-light text-dark border ms-1"><?php echo count($requirements); ?></span></button>
      </li>
      <?php if ($show_defects_tab): ?>
      <li class="nav-item" role="presentation">
          <button class="nav-link<?php echo $active_tab === 'defects' ? ' active' : ''; ?>" id="defects-tab" data-bs-toggle="tab" data-bs-target="#defects" type="button" role="tab" aria-controls="defects" aria-selected="<?php echo $active_tab === 'defects' ? 'true' : 'false'; ?>"><i class="bi bi-bug me-1"></i>Defects <span class="badge rounded-pill bg-light text-dark border ms-1"><?php echo count($defects); ?></span></button>
      </li>
      <?php endif; ?>
      <?php if ($show_releases_tab): ?>
      <li class="nav-item" role="presentation">
          <button class="nav-link<?php echo $active_tab === 'releases' ? ' active' : ''; ?>" id="releases-tab" data-bs-toggle="tab" data-bs-target="#releases" type="button" role="tab" aria-controls="releases" aria-selected="<?php echo $active_tab === 'releases' ? 'true' : 'false'; ?>"><i class="bi bi-rocket-takeoff me-1"></i>Releases <span class="badge rounded-pill bg-light text-dark border ms-1"><?php echo count($releases); ?></span></button>
      </li>
      <?php endif; ?>
      <li class="nav-item" role="presentation">
          <button class="nav-link<?php echo $active_tab === 'history' ? ' active' : ''; ?>" id="history-tab" data-bs-toggle="tab" data-bs-target="#history" type="button" role="tab" aria-controls="history" aria-selected="<?php echo $active_tab === 'history' ? 'true' : 'false'; ?>"><i class="bi bi-clock-history me-1"></i>History <span class="badge rounded-pill bg-light text-dark border ms-1"><?php echo count($history); ?></span></button>
      </li>
    </ul>
  </div>

  <div class="tab-content" id="projectTabsContent">
    <!-- Tasks Tab -->
    <div class="tab-pane fade<?php echo $active_tab === 'tasks' ? ' show active' : ''; ?>" id="tasks" role="tabpanel" aria-labelledby="tasks-tab">
        <div class="card shadow-sm border-0 project-detail-panel">
            <div class="card-header bg-white py-2 px-3 d-flex justify-content-between align-items-center">
                <h6 class="mb-0 small fw-semibold text-uppercase text-muted">Tasks</h6>
                <div class="d-flex gap-1">
                    <?php if ($can_manage_tasks): ?>
                    <button type="button" class="btn btn-sm btn-outline-primary project-inline-add-trigger py-0 px-2" data-inline-target="task" title="Add task"><i class="bi bi-plus-lg"></i></button>
                    <?php endif; ?>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle mb-0 project-inline-table" data-inline-type="task" data-save-url="<?php echo site_url('projects/' . (int) $project->id . '/inline-save'); ?>" data-delete-url="<?php echo site_url('projects/' . (int) $project->id . '/inline-delete'); ?>" data-can-manage="<?php echo $can_manage_tasks ? '1' : '0'; ?>" data-can-delete="<?php echo $can_delete_tasks ? '1' : '0'; ?>">
                    <thead class="table-light">
                        <tr>
                            <th style="width:14%;min-width:170px">Client</th>
                            <th width="28%">Title</th>
                            <th width="14%">Status</th>
                            <th width="12%">Priority</th>
                            <th width="16%">Assignee</th>
                            <th class="text-end" width="9%">Est.hr</th>
                            <th class="text-end" width="9%">Spent.hr</th>
                            <th width="12%"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($tasks) && !$can_manage_tasks): ?>
                        <tr class="project-inline-empty"><td colspan="8" class="text-center py-3 text-muted small">No tasks found for this project.</td></tr>
                        <?php else: foreach ($tasks as $t): ?>
                        <?php
                          $t_priority = isset($t->priority) ? (string) $t->priority : 'medium';
                          $t_status = $t->status ?: 'pending';
                          $t_assigned = !empty($t->assigned_to) ? (int) $t->assigned_to : 0;
                          if (!function_exists('estimate_hours_display')) {
                              $this->load->helper('estimate_hours');
                          }
                          $t_est_input = (isset($t->estimate_hours) && $t->estimate_hours !== null && $t->estimate_hours !== '')
                            ? estimate_hours_display($t->estimate_hours)
                            : '';
                          $t_est_row = estimate_hours_row(isset($t->estimate_hours) ? $t->estimate_hours : null);
                        ?>
                        <tr class="project-inline-row" data-id="<?php echo (int) $t->id; ?>">
                            <td class="small text-nowrap">
                                <?php $row_client_id = !empty($t->client_id) ? (int) $t->client_id : $project_client_id; ?>
                                <?php if ($can_manage_tasks): ?>
                                <select class="form-select form-select-sm project-inline-client">
                                    <option value="">—</option>
                                    <?php foreach ($client_names as $cid => $cname): ?>
                                    <option value="<?php echo (int) $cid; ?>" <?php echo $row_client_id === (int) $cid ? 'selected' : ''; ?>><?php echo esc_view($cname); ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <?php else: ?>
                                <?php echo esc_view(isset($client_names[$row_client_id]) ? $client_names[$row_client_id] : '—'); ?>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($can_manage_tasks): ?>
                                <input type="text" class="form-control form-control-sm project-inline-title" value="<?php echo esc_view($t->title, ENT_QUOTES, 'UTF-8'); ?>" maxlength="500">
                                <?php else: ?>
                                <a href="<?php echo site_url('tasks/' . (int) $t->id); ?>" class="fw-medium text-dark text-decoration-none"><?php echo esc_view($t->title); ?></a>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($can_manage_tasks): ?>
                                <select class="form-select form-select-sm project-inline-status">
                                    <?php foreach ($task_statuses as $st): ?>
                                    <option value="<?php echo esc_view($st); ?>" <?php echo $t_status === $st ? 'selected' : ''; ?>><?php echo esc_view(module_status_label($st, 'tasks')); ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <?php else: ?>
                                <?php
                                $status_colors = array('pending' => 'secondary', 'in_progress' => 'info', 'completed' => 'success', 'blocked' => 'danger');
                                $s_color = isset($status_colors[$t_status]) ? $status_colors[$t_status] : 'secondary';
                                ?>
                                <?php echo module_status_badge($t_status, 'tasks'); ?>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($can_manage_tasks): ?>
                                <select class="form-select form-select-sm project-inline-priority">
                                    <?php foreach ($task_priorities as $pr): ?>
                                    <option value="<?php echo esc_view($pr); ?>" <?php echo $t_priority === $pr ? 'selected' : ''; ?>><?php echo ucfirst($pr); ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <?php else: ?>
                                <?php
                                $p_colors = array('low' => 'success', 'medium' => 'warning', 'high' => 'danger', 'urgent' => 'dark');
                                $p_color = isset($p_colors[$t_priority]) ? $p_colors[$t_priority] : 'secondary';
                                ?>
                                <span class="badge bg-<?php echo $p_color; ?>"><?php echo $t_priority ? ucfirst($t_priority) : '-'; ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($can_manage_tasks): ?>
                                <select class="form-select form-select-sm project-inline-assignee">
                                    <option value="">Unassigned</option>
                                    <?php foreach ($assignable_users as $u): ?>
                                    <option value="<?php echo (int) $u->id; ?>" <?php echo $t_assigned === (int) $u->id ? 'selected' : ''; ?>><?php echo esc_view($project_view_user_label($u)); ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <?php else: ?>
                                <span class="small"><?php echo esc_view($t->assigned_to ? $project_view_assignee_label($t) : '-'); ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end text-nowrap">
                                <?php if ($can_manage_tasks): ?>
                                <input type="number" class="form-control form-control-sm project-inline-estimate text-end" min="0" max="9999.99" step="0.01" placeholder="—" title="Estimate (hrs)" value="<?php echo esc_view($t_est_input, ENT_QUOTES, 'UTF-8'); ?>">
                                <?php else: ?>
                                <span class="small text-muted"><?php echo esc_view($t_est_row); ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end text-nowrap">
                                <?php $t_spent = (isset($t->actual_hours) && $t->actual_hours !== null && $t->actual_hours !== '') ? estimate_hours_display($t->actual_hours) : ''; ?>
                                <?php if ($can_manage_tasks): ?>
                                <input type="number" class="form-control form-control-sm project-inline-actual text-end" min="0" max="9999.99" step="0.01" placeholder="—" title="Spent (hrs)" value="<?php echo esc_view($t_spent, ENT_QUOTES, 'UTF-8'); ?>">
                                <?php else: ?>
                                <span class="small text-muted"><?php echo esc_view($t_spent !== '' ? $t_spent : '—'); ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end text-nowrap">
                                <span class="project-inline-state text-muted small me-1"></span>
                                <a href="<?php echo site_url('tasks/' . (int) $t->id); ?>" class="btn btn-sm btn-light" title="View"><i class="bi bi-box-arrow-up-right"></i></a>
                                <?php if ($can_delete_tasks): ?>
                                <button type="button" class="btn btn-sm btn-outline-danger project-inline-delete" title="Delete"><i class="bi bi-trash"></i></button>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Requirements Tab -->
    <div class="tab-pane fade<?php echo $active_tab === 'requirements' ? ' show active' : ''; ?>" id="requirements" role="tabpanel" aria-labelledby="requirements-tab">
        <div class="card shadow-sm border-0 project-detail-panel">
            <div class="card-header bg-white py-2 px-3 d-flex justify-content-between align-items-center">
                <h6 class="mb-0 small fw-semibold text-uppercase text-muted">Requirements</h6>
                <div class="d-flex gap-1">
                    <?php if ($can_manage_requirements): ?>
                    <button type="button" class="btn btn-sm btn-outline-primary project-inline-add-trigger py-0 px-2" data-inline-target="requirement" title="Add requirement"><i class="bi bi-plus-lg"></i></button>
                    <?php endif; ?>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle mb-0 project-inline-table" data-inline-type="requirement" data-save-url="<?php echo site_url('projects/' . (int) $project->id . '/inline-save'); ?>" data-delete-url="<?php echo site_url('projects/' . (int) $project->id . '/inline-delete'); ?>" data-can-manage="<?php echo $can_manage_requirements ? '1' : '0'; ?>" data-can-delete="<?php echo $can_delete_requirements ? '1' : '0'; ?>">
                    <thead class="table-light">
                        <tr>
                            <th style="width:14%;min-width:170px">Client</th>
                            <th width="38%">Title</th>
                            <th width="16%">Status</th>
                            <th width="14%">Priority</th>
                            <th width="22%">Assignee</th>
                            <th class="text-end" style="width:9%">Est.hr</th>
                            <th class="text-end" style="width:9%">Spent.hr</th>
                            <th width="10%"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($requirements) && !$can_manage_requirements): ?>
                        <tr class="project-inline-empty"><td colspan="8" class="text-center py-3 text-muted small">No requirements linked to this project.</td></tr>
                        <?php else: foreach ($requirements as $r): ?>
                        <?php
                          $r_status = isset($r->status) ? (string) $r->status : 'received';
                          $r_priority = isset($r->priority) ? (string) $r->priority : 'medium';
                          $r_assigned = !empty($r->assigned_to) ? (int) $r->assigned_to : 0;
                        ?>
                        <tr class="project-inline-row" data-id="<?php echo (int) $r->id; ?>" data-ref="<?php echo esc_view($r->req_number, ENT_QUOTES, 'UTF-8'); ?>">
                            <td class="small text-nowrap">
                                <?php $row_client_id = !empty($r->client_id) ? (int) $r->client_id : $project_client_id; ?>
                                <?php if ($can_manage_requirements): ?>
                                <select class="form-select form-select-sm project-inline-client">
                                    <option value="">—</option>
                                    <?php foreach ($client_names as $cid => $cname): ?>
                                    <option value="<?php echo (int) $cid; ?>" <?php echo $row_client_id === (int) $cid ? 'selected' : ''; ?>><?php echo esc_view($cname); ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <?php else: ?>
                                <?php echo esc_view(isset($client_names[$row_client_id]) ? $client_names[$row_client_id] : '—'); ?>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($can_manage_requirements): ?>
                                <input type="text" class="form-control form-control-sm project-inline-title" value="<?php echo esc_view($r->title, ENT_QUOTES, 'UTF-8'); ?>" maxlength="500">
                                <?php else: ?>
                                <?php echo esc_view($r->title); ?>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($can_manage_requirements): ?>
                                <select class="form-select form-select-sm project-inline-status">
                                    <?php foreach ($req_statuses as $st): ?>
                                    <option value="<?php echo esc_view($st); ?>" <?php echo $r_status === $st ? 'selected' : ''; ?>><?php echo esc_view(module_status_label($st, 'requirements')); ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <?php else: ?>
                                <?php echo module_status_badge($r_status, 'requirements'); ?>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($can_manage_requirements): ?>
                                <select class="form-select form-select-sm project-inline-priority">
                                    <?php foreach ($req_priorities as $pr): ?>
                                    <option value="<?php echo esc_view($pr); ?>" <?php echo $r_priority === $pr ? 'selected' : ''; ?>><?php echo ucfirst($pr); ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <?php else: ?>
                                <span class="badge bg-secondary"><?php echo esc_view($r_priority); ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($can_manage_requirements): ?>
                                <select class="form-select form-select-sm project-inline-assignee">
                                    <option value="">Unassigned</option>
                                    <?php foreach ($assignable_users as $u): ?>
                                    <option value="<?php echo (int) $u->id; ?>" <?php echo $r_assigned === (int) $u->id ? 'selected' : ''; ?>><?php echo esc_view($project_view_user_label($u)); ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <?php else: ?>
                                <span class="small"><?php echo esc_view($r_assigned ? $project_view_assignee_label($r) : '-'); ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end text-nowrap">
                                <?php $est_value = (isset($r->estimate_hours) && $r->estimate_hours !== null) ? rtrim(rtrim((string) $r->estimate_hours, '0'), '.') : ''; ?>
                                <?php if ($can_manage_requirements): ?>
                                <input type="number" class="form-control form-control-sm project-inline-estimate text-end" min="0" max="9999.99" step="0.01" placeholder="—" title="Estimate (hrs)" value="<?php echo esc_view($est_value, ENT_QUOTES, 'UTF-8'); ?>">
                                <?php else: ?>
                                <span class="small text-muted"><?php echo esc_view($est_value !== '' ? $est_value : '—'); ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end text-nowrap">
                                <?php $spent_value = (isset($r->actual_hours) && $r->actual_hours !== null) ? rtrim(rtrim((string) $r->actual_hours, '0'), '.') : ''; ?>
                                <?php if ($can_manage_requirements): ?>
                                <input type="number" class="form-control form-control-sm project-inline-actual text-end" min="0" max="9999.99" step="0.01" placeholder="—" title="Spent (hrs)" value="<?php echo esc_view($spent_value, ENT_QUOTES, 'UTF-8'); ?>">
                                <?php else: ?>
                                <span class="small text-muted"><?php echo esc_view($spent_value !== '' ? $spent_value : '—'); ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end text-nowrap">
                                <span class="project-inline-state text-muted small me-1"></span>
                                <a href="<?php echo site_url('requirements/view/' . (int) $r->id); ?>" class="btn btn-sm btn-light" title="View"><i class="bi bi-box-arrow-up-right"></i></a>
                                <?php if ($can_delete_requirements): ?>
                                <button type="button" class="btn btn-sm btn-outline-danger project-inline-delete" title="Delete"><i class="bi bi-trash"></i></button>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <?php if ($show_defects_tab): ?>
    <!-- Defects Tab -->
    <div class="tab-pane fade<?php echo $active_tab === 'defects' ? ' show active' : ''; ?>" id="defects" role="tabpanel" aria-labelledby="defects-tab">
        <div class="card shadow-sm border-0 project-detail-panel">
            <div class="card-header bg-white py-2 px-3 d-flex justify-content-between align-items-center">
                <h6 class="mb-0 small fw-semibold text-uppercase text-muted">Defects</h6>
                <div class="d-flex gap-1">
                    <?php if ($can_manage_defects): ?>
                    <button type="button" class="btn btn-sm btn-outline-primary project-inline-add-trigger py-0 px-2" data-inline-target="defect" title="Add defect"><i class="bi bi-plus-lg"></i></button>
                    <?php endif; ?>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle mb-0 project-inline-table" data-inline-type="defect" data-save-url="<?php echo site_url('projects/' . (int) $project->id . '/inline-save'); ?>" data-delete-url="<?php echo site_url('projects/' . (int) $project->id . '/inline-delete'); ?>" data-can-manage="<?php echo $can_manage_defects ? '1' : '0'; ?>" data-can-delete="<?php echo $can_delete_defects ? '1' : '0'; ?>">
                    <thead class="table-light">
                        <tr>
                            <th style="width:14%;min-width:170px">Client</th>
                            <th width="38%">Title</th>
                            <th width="16%">Status</th>
                            <th width="14%">Priority</th>
                            <th width="22%">Assignee</th>
                            <th class="text-end" style="width:9%">Est.hr</th>
                            <th class="text-end" style="width:9%">Spent.hr</th>
                            <th width="10%"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($defects) && !$can_manage_defects): ?>
                        <tr class="project-inline-empty"><td colspan="8" class="text-center py-3 text-muted small">No defects logged for this project.</td></tr>
                        <?php else: foreach ($defects as $d): ?>
                        <?php
                          $d_status = isset($d->status) ? (string) $d->status : 'open';
                          $d_priority = isset($d->priority) ? (string) $d->priority : 'medium';
                          $d_assigned = !empty($d->assigned_to) ? (int) $d->assigned_to : 0;
                        ?>
                        <tr class="project-inline-row" data-id="<?php echo (int) $d->id; ?>" data-ref="<?php echo esc_view($d->defect_number, ENT_QUOTES, 'UTF-8'); ?>">
                            <td class="small text-nowrap">
                                <?php $row_client_id = !empty($d->client_id) ? (int) $d->client_id : $project_client_id; ?>
                                <?php if ($can_manage_defects): ?>
                                <select class="form-select form-select-sm project-inline-client">
                                    <option value="">—</option>
                                    <?php foreach ($client_names as $cid => $cname): ?>
                                    <option value="<?php echo (int) $cid; ?>" <?php echo $row_client_id === (int) $cid ? 'selected' : ''; ?>><?php echo esc_view($cname); ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <?php else: ?>
                                <?php echo esc_view(isset($client_names[$row_client_id]) ? $client_names[$row_client_id] : '—'); ?>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($can_manage_defects): ?>
                                <input type="text" class="form-control form-control-sm project-inline-title" value="<?php echo esc_view($d->title, ENT_QUOTES, 'UTF-8'); ?>" maxlength="500">
                                <?php else: ?>
                                <?php echo esc_view($d->title); ?>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($can_manage_defects): ?>
                                <select class="form-select form-select-sm project-inline-status">
                                    <?php foreach ($defect_statuses as $st): ?>
                                    <option value="<?php echo esc_view($st); ?>" <?php echo $d_status === $st ? 'selected' : ''; ?>><?php echo esc_view(module_status_label($st, 'defects')); ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <?php else: ?>
                                <?php echo module_status_badge($d_status, 'defects'); ?>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($can_manage_defects): ?>
                                <select class="form-select form-select-sm project-inline-priority">
                                    <?php foreach ($defect_priorities as $pr): ?>
                                    <option value="<?php echo esc_view($pr); ?>" <?php echo $d_priority === $pr ? 'selected' : ''; ?>><?php echo ucfirst($pr); ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <?php else: ?>
                                <span class="badge bg-light text-dark border"><?php echo esc_view($d_priority); ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($can_manage_defects): ?>
                                <select class="form-select form-select-sm project-inline-assignee">
                                    <option value="">Unassigned</option>
                                    <?php foreach ($assignable_users as $u): ?>
                                    <option value="<?php echo (int) $u->id; ?>" <?php echo $d_assigned === (int) $u->id ? 'selected' : ''; ?>><?php echo esc_view($project_view_user_label($u)); ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <?php else: ?>
                                <?php echo esc_view(!empty($d->assignee_name) ? $d->assignee_name : '—'); ?>
                                <?php endif; ?>
                            </td>
                            <td class="text-end text-nowrap">
                                <?php $est_value = (isset($d->estimate_hours) && $d->estimate_hours !== null) ? rtrim(rtrim((string) $d->estimate_hours, '0'), '.') : ''; ?>
                                <?php if ($can_manage_defects): ?>
                                <input type="number" class="form-control form-control-sm project-inline-estimate text-end" min="0" max="9999.99" step="0.01" placeholder="—" title="Estimate (hrs)" value="<?php echo esc_view($est_value, ENT_QUOTES, 'UTF-8'); ?>">
                                <?php else: ?>
                                <span class="small text-muted"><?php echo esc_view($est_value !== '' ? $est_value : '—'); ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end text-nowrap">
                                <?php $spent_value = (isset($d->actual_hours) && $d->actual_hours !== null) ? rtrim(rtrim((string) $d->actual_hours, '0'), '.') : ''; ?>
                                <?php if ($can_manage_defects): ?>
                                <input type="number" class="form-control form-control-sm project-inline-actual text-end" min="0" max="9999.99" step="0.01" placeholder="—" title="Spent (hrs)" value="<?php echo esc_view($spent_value, ENT_QUOTES, 'UTF-8'); ?>">
                                <?php else: ?>
                                <span class="small text-muted"><?php echo esc_view($spent_value !== '' ? $spent_value : '—'); ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end text-nowrap">
                                <span class="project-inline-state text-muted small me-1"></span>
                                <a href="<?php echo site_url('defects/view/' . (int) $d->id); ?>" class="btn btn-sm btn-light" title="View"><i class="bi bi-box-arrow-up-right"></i></a>
                                <?php if ($can_delete_defects): ?>
                                <button type="button" class="btn btn-sm btn-outline-danger project-inline-delete" title="Delete"><i class="bi bi-trash"></i></button>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($show_releases_tab): ?>
    <!-- Releases Tab -->
    <div class="tab-pane fade<?php echo $active_tab === 'releases' ? ' show active' : ''; ?>" id="releases" role="tabpanel" aria-labelledby="releases-tab">
        <div class="card shadow-sm border-0 project-detail-panel">
            <div class="card-header bg-white py-2 px-3 d-flex justify-content-between align-items-center">
                <h6 class="mb-0 small fw-semibold text-uppercase text-muted">Releases</h6>
                <div class="d-flex gap-1">
                    <?php if ($can_manage_releases): ?>
                    <button type="button" class="btn btn-sm btn-outline-primary project-inline-add-trigger py-0 px-2" data-inline-target="release" title="Add release"><i class="bi bi-plus-lg"></i></button>
                    <?php endif; ?>
                </div>
            </div>
            <div class="table-responsive w-100">
                <table class="table table-sm table-hover align-middle mb-0 w-100 project-inline-table" data-no-datatable data-inline-type="release" data-save-url="<?php echo site_url('projects/' . (int) $project->id . '/inline-save'); ?>" data-delete-url="<?php echo site_url('projects/' . (int) $project->id . '/inline-delete'); ?>" data-can-manage="<?php echo $can_manage_releases ? '1' : '0'; ?>" data-can-delete="<?php echo $can_delete_releases ? '1' : '0'; ?>">
                    <thead class="table-light">
                        <tr>
                            <th style="width:38%">Title</th>
                            <th style="width:16%">Status</th>
                            <th style="width:18%">Planned</th>
                            <th style="width:16%">Released</th>
                            <th class="text-end" style="width:9%">Est.hr</th>
                            <th class="text-end" style="width:9%">Spent.hr</th>
                            <th style="width:12%" class="text-end"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($releases) && !$can_manage_releases): ?>
                        <tr class="project-inline-empty"><td colspan="7" class="text-center py-3 text-muted small">No releases for this project.</td></tr>
                        <?php else: foreach ($releases as $rel): ?>
                        <?php $rel_status = isset($rel->status) ? (string) $rel->status : 'planned'; ?>
                        <tr class="project-inline-row" data-id="<?php echo (int) $rel->id; ?>">
                            <td>
                                <?php if ($can_manage_releases): ?>
                                <input type="text" class="form-control form-control-sm project-inline-title" value="<?php echo esc_view($rel->title, ENT_QUOTES, 'UTF-8'); ?>" maxlength="255" title="<?php echo esc_view(!empty($rel->version) ? 'Version ' . $rel->version : '', ENT_QUOTES, 'UTF-8'); ?>">
                                <?php else: ?>
                                <?php echo esc_view($rel->title); ?><?php if (!empty($rel->version)): ?> <span class="text-muted small">(<?php echo esc_view($rel->version); ?>)</span><?php endif; ?>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($can_manage_releases): ?>
                                <select class="form-select form-select-sm project-inline-status">
                                    <?php foreach (module_status_codes('releases') as $st): ?>
                                    <option value="<?php echo esc_view($st); ?>" <?php echo $rel_status === $st ? 'selected' : ''; ?>><?php echo esc_view(module_status_label($st, 'releases')); ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <?php else: ?>
                                <?php echo module_status_badge($rel_status, 'releases'); ?>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($can_manage_releases): ?>
                                <input type="date" class="form-control form-control-sm project-inline-planned" value="<?php echo esc_view(!empty($rel->planned_date) ? substr($rel->planned_date, 0, 10) : '', ENT_QUOTES, 'UTF-8'); ?>">
                                <?php else: ?>
                                <?php echo esc_view(!empty($rel->planned_date) ? $rel->planned_date : '—'); ?>
                                <?php endif; ?>
                            </td>
                            <td class="small text-muted"><?php echo esc_view(!empty($rel->released_at) ? $rel->released_at : '—'); ?></td>
                            <td class="text-end text-nowrap">
                                <?php $est_value = (isset($rel->estimate_hours) && $rel->estimate_hours !== null) ? rtrim(rtrim((string) $rel->estimate_hours, '0'), '.') : ''; ?>
                                <?php if ($can_manage_releases): ?>
                                <input type="number" class="form-control form-control-sm project-inline-estimate text-end" min="0" max="9999.99" step="0.01" placeholder="—" title="Estimate (hrs)" value="<?php echo esc_view($est_value, ENT_QUOTES, 'UTF-8'); ?>">
                                <?php else: ?>
                                <span class="small text-muted"><?php echo esc_view($est_value !== '' ? $est_value : '—'); ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end text-nowrap">
                                <?php $spent_value = (isset($rel->actual_hours) && $rel->actual_hours !== null) ? rtrim(rtrim((string) $rel->actual_hours, '0'), '.') : ''; ?>
                                <?php if ($can_manage_releases): ?>
                                <input type="number" class="form-control form-control-sm project-inline-actual text-end" min="0" max="9999.99" step="0.01" placeholder="—" title="Spent (hrs)" value="<?php echo esc_view($spent_value, ENT_QUOTES, 'UTF-8'); ?>">
                                <?php else: ?>
                                <span class="small text-muted"><?php echo esc_view($spent_value !== '' ? $spent_value : '—'); ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end text-nowrap">
                                <span class="project-inline-state text-muted small me-1"></span>
                                <a href="<?php echo site_url('releases/view/' . (int) $rel->id); ?>" class="btn btn-sm btn-light" title="View"><i class="bi bi-box-arrow-up-right"></i></a>
                                <?php if ($can_delete_releases): ?>
                                <button type="button" class="btn btn-sm btn-outline-danger project-inline-delete" title="Delete"><i class="bi bi-trash"></i></button>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <div class="tab-pane fade<?php echo $active_tab === 'history' ? ' show active' : ''; ?>" id="history" role="tabpanel" aria-labelledby="history-tab">
      <div class="card shadow-sm border-0 project-detail-panel mb-0">
        <div class="card-body py-2 px-3">
          <?php if ($can_note): ?>
            <div class="small text-muted fw-semibold mb-1">Save note</div>
            <form method="post" action="<?php echo site_url('projects/add-comment/' . (int) $project->id); ?>" enctype="multipart/form-data" class="mb-3">
              <?php echo form_hidden($this->security->get_csrf_token_name(), $this->security->get_csrf_hash()); ?>
              <textarea name="note" id="projectHistoryNote" class="form-control form-control-sm mb-2" rows="2" placeholder="Add a note to history…"></textarea>
              <input type="number" name="spent_hours" class="form-control form-control-sm mb-2" min="0" max="9999.99" step="0.01" placeholder="Spent hr (optional)" aria-label="Spent hours" style="max-width:12rem;">
              <input type="file" name="attachments[]" class="form-control form-control-sm mb-2" multiple title="Optional. Up to 5 files, 5 MB each." accept=".jpg,.jpeg,.png,.gif,.webp,.pdf,.doc,.docx,.xls,.xlsx,.txt,.zip">
              <button type="submit" class="btn btn-sm btn-primary"><i class="bi bi-plus-lg me-1"></i>Save note</button>
            </form>
          <?php endif; ?>
          <div class="d-flex align-items-center justify-content-between mb-1">
            <div class="small text-muted fw-semibold">History</div>
            <span class="text-muted small"><?php echo count($history); ?></span>
          </div>
          <?php
          get_instance()->load->helper('history_attachment');
          $this->load->helper('history_spent');
          $spent_map = history_spent_map('projects', $history);
          $oms_history_rows = array();
          foreach ($history as $h) {
              $who = ($h->user_name !== '') ? $h->user_name : 'System';
              $changed = trim((string) $h->detail);
              $act = strtolower((string) $h->action);
              if ($changed === '') {
                  $changed = $project_action_label($h->action);
              } elseif ($act !== 'note' && $act !== 'comment' && $act !== 'commented') {
                  if (strpos($changed, ':') === false && strpos($changed, '→') === false) {
                      $changed = $project_action_label($h->action) . ': ' . $changed;
                  }
              }
              $oms_history_rows[] = array(
                  'date' => $h->created_at,
                  'who' => $who,
                  'parts' => preg_split('/\s*;\s*/', $changed),
                  'text' => $changed,
                  'spent' => history_spent_value($spent_map, $h),
                  'files' => history_attachment_links('projects', (int) $project->id, $h),
              );
          }
          $this->load->view('partials/history_table', array('history_rows' => $oms_history_rows));
        ?>

        </div>
      </div>
    </div>

  </div>
</div>

<?php if ($can_manage_tasks || $can_manage_requirements || $can_manage_defects || $can_manage_releases || $can_delete_tasks || $can_delete_requirements || $can_delete_defects || $can_delete_releases): ?>
<template id="project-inline-row-template-task">
<tr class="project-inline-row project-inline-row-new" data-id="0">
  <td><select class="form-select form-select-sm project-inline-client"><?php echo $inline_client_options; ?></select></td>
  <td><input type="text" class="form-control form-control-sm project-inline-title" value="" maxlength="500" placeholder="Title"></td>
  <td><select class="form-select form-select-sm project-inline-status"><?php foreach ($task_statuses as $st): ?><option value="<?php echo esc_view($st); ?>"><?php echo esc_view(module_status_label($st, 'tasks')); ?></option><?php endforeach; ?></select></td>
  <td><select class="form-select form-select-sm project-inline-priority"><?php foreach ($task_priorities as $pr): ?><option value="<?php echo esc_view($pr); ?>" <?php echo $pr === 'medium' ? 'selected' : ''; ?>><?php echo ucfirst($pr); ?></option><?php endforeach; ?></select></td>
  <td><select class="form-select form-select-sm project-inline-assignee"><option value="">Unassigned</option><?php echo $inline_user_options; ?></select></td>
  <td class="text-end"><input type="number" class="form-control form-control-sm project-inline-estimate text-end" min="0" max="9999.99" step="0.01" placeholder="—" title="Estimate (hrs)" value=""></td>
  <td class="text-end"><input type="number" class="form-control form-control-sm project-inline-actual text-end" min="0" max="9999.99" step="0.01" placeholder="—" title="Spent (hrs)" value=""></td>
  <td class="text-end text-nowrap"><span class="project-inline-state text-muted small me-1"></span><?php if ($can_delete_tasks): ?><button type="button" class="btn btn-sm btn-outline-danger project-inline-delete" title="Delete"><i class="bi bi-trash"></i></button><?php endif; ?></td>
</tr>
</template>
<template id="project-inline-row-template-requirement">
<tr class="project-inline-row project-inline-row-new" data-id="0">
  <td><select class="form-select form-select-sm project-inline-client"><?php echo $inline_client_options; ?></select></td>
  <td><input type="text" class="form-control form-control-sm project-inline-title" value="" maxlength="500" placeholder="Title"></td>
  <td><select class="form-select form-select-sm project-inline-status"><?php foreach ($req_statuses as $st): ?><option value="<?php echo esc_view($st); ?>" <?php echo $st === 'received' ? 'selected' : ''; ?>><?php echo esc_view(module_status_label($st, 'requirements')); ?></option><?php endforeach; ?></select></td>
  <td><select class="form-select form-select-sm project-inline-priority"><?php foreach ($req_priorities as $pr): ?><option value="<?php echo esc_view($pr); ?>" <?php echo $pr === 'medium' ? 'selected' : ''; ?>><?php echo ucfirst($pr); ?></option><?php endforeach; ?></select></td>
  <td><select class="form-select form-select-sm project-inline-assignee"><option value="">Unassigned</option><?php echo $inline_user_options; ?></select></td>
  <td class="text-end"><input type="number" class="form-control form-control-sm project-inline-estimate text-end" min="0" max="9999.99" step="0.01" placeholder="—" title="Estimate (hrs)" value=""></td>
  <td class="text-end"><input type="number" class="form-control form-control-sm project-inline-actual text-end" min="0" max="9999.99" step="0.01" placeholder="—" title="Spent (hrs)" value=""></td>
  <td class="text-end text-nowrap"><span class="project-inline-state text-muted small me-1"></span><?php if ($can_delete_requirements): ?><button type="button" class="btn btn-sm btn-outline-danger project-inline-delete" title="Delete"><i class="bi bi-trash"></i></button><?php endif; ?></td>
</tr>
</template>
<template id="project-inline-row-template-defect">
<tr class="project-inline-row project-inline-row-new" data-id="0">
  <td><select class="form-select form-select-sm project-inline-client"><?php echo $inline_client_options; ?></select></td>
  <td><input type="text" class="form-control form-control-sm project-inline-title" value="" maxlength="500" placeholder="Title"></td>
  <td><select class="form-select form-select-sm project-inline-status"><?php foreach ($defect_statuses as $st): ?><option value="<?php echo esc_view($st); ?>" <?php echo $st === 'open' ? 'selected' : ''; ?>><?php echo esc_view(module_status_label($st, 'defects')); ?></option><?php endforeach; ?></select></td>
  <td><select class="form-select form-select-sm project-inline-priority"><?php foreach ($defect_priorities as $pr): ?><option value="<?php echo esc_view($pr); ?>" <?php echo $pr === 'medium' ? 'selected' : ''; ?>><?php echo ucfirst($pr); ?></option><?php endforeach; ?></select></td>
  <td><select class="form-select form-select-sm project-inline-assignee"><option value="">Unassigned</option><?php echo $inline_user_options; ?></select></td>
  <td class="text-end"><input type="number" class="form-control form-control-sm project-inline-estimate text-end" min="0" max="9999.99" step="0.01" placeholder="—" title="Estimate (hrs)" value=""></td>
  <td class="text-end"><input type="number" class="form-control form-control-sm project-inline-actual text-end" min="0" max="9999.99" step="0.01" placeholder="—" title="Spent (hrs)" value=""></td>
  <td class="text-end text-nowrap"><span class="project-inline-state text-muted small me-1"></span><?php if ($can_delete_defects): ?><button type="button" class="btn btn-sm btn-outline-danger project-inline-delete" title="Delete"><i class="bi bi-trash"></i></button><?php endif; ?></td>
</tr>
</template>
<template id="project-inline-row-template-release">
<tr class="project-inline-row project-inline-row-new" data-id="0">
  <td><input type="text" class="form-control form-control-sm project-inline-title" value="" maxlength="255" placeholder="Title"></td>
  <td><select class="form-select form-select-sm project-inline-status"><?php foreach (module_status_codes('releases') as $st): ?><option value="<?php echo esc_view($st); ?>" <?php echo $st === 'planned' ? 'selected' : ''; ?>><?php echo esc_view(module_status_label($st, 'releases')); ?></option><?php endforeach; ?></select></td>
  <td><input type="date" class="form-control form-control-sm project-inline-planned" value=""></td>
  <td class="small text-muted">—</td>
  <td class="text-end"><input type="number" class="form-control form-control-sm project-inline-estimate text-end" min="0" max="9999.99" step="0.01" placeholder="—" title="Estimate (hrs)" value=""></td>
  <td class="text-end"><input type="number" class="form-control form-control-sm project-inline-actual text-end" min="0" max="9999.99" step="0.01" placeholder="—" title="Spent (hrs)" value=""></td>
  <td class="text-end text-nowrap"><span class="project-inline-state text-muted small me-1"></span><?php if ($can_delete_releases): ?><button type="button" class="btn btn-sm btn-outline-danger project-inline-delete" title="Delete"><i class="bi bi-trash"></i></button><?php endif; ?></td>
</tr>
</template>
<script>
(function () {
  var canDelete = {
    task: <?php echo $can_delete_tasks ? 'true' : 'false'; ?>,
    requirement: <?php echo $can_delete_requirements ? 'true' : 'false'; ?>,
    defect: <?php echo $can_delete_defects ? 'true' : 'false'; ?>,
    release: <?php echo $can_delete_releases ? 'true' : 'false'; ?>
  };
  var defaultTitles = { task: 'New task', requirement: 'New requirement', defect: 'New defect', release: 'New release' };
  var deleteLabels = { task: 'task', requirement: 'requirement', defect: 'defect', release: 'release' };
  var viewUrls = {
    task: <?php echo json_encode(site_url('tasks/')); ?>,
    requirement: <?php echo json_encode(site_url('requirements/view/')); ?>,
    defect: <?php echo json_encode(site_url('defects/view/')); ?>,
    release: <?php echo json_encode(site_url('releases/view/')); ?>
  };

  function buildActionsHtml(type, id) {
    var html = '<span class="project-inline-state text-muted small me-1"></span>';
    html += '<a href="' + viewUrls[type] + id + '" class="btn btn-sm btn-light" title="View"><i class="bi bi-box-arrow-up-right"></i></a>';
    if (canDelete[type]) {
      html += ' <button type="button" class="btn btn-sm btn-outline-danger project-inline-delete" title="Delete"><i class="bi bi-trash"></i></button>';
    }
    return html;
  }

  function maybeShowEmptyRow(table) {
    var tbody = table.querySelector('tbody');
    if (!tbody || tbody.querySelector('.project-inline-row')) {
      return;
    }
    var canManage = table.getAttribute('data-can-manage') === '1';
    if (!canManage) {
      var type = table.getAttribute('data-inline-type');
      var messages = {
        task: 'No tasks found for this project.',
        requirement: 'No requirements linked to this project.',
        defect: 'No defects logged for this project.',
        release: 'No releases for this project.'
      };
      var tr = document.createElement('tr');
      tr.className = 'project-inline-empty';
      var colCount = table.querySelectorAll('thead th').length || 5;
      tr.innerHTML = '<td colspan="' + colCount + '" class="text-center py-3 text-muted small">' + (messages[type] || 'No items found.') + '</td>';
      tbody.appendChild(tr);
    }
  }

  function rowPayload(row) {
    var estimateEl = row.querySelector('.project-inline-estimate');
    var plannedEl = row.querySelector('.project-inline-planned');
    var payload = {
      planned_date: plannedEl ? (plannedEl.value || '') : '',
      type: row.closest('.project-inline-table').getAttribute('data-inline-type'),
      id: row.getAttribute('data-id') || '0',
      title: (row.querySelector('.project-inline-title') || {}).value || '',
      status: (row.querySelector('.project-inline-status') || {}).value || '',
      priority: (row.querySelector('.project-inline-priority') || {}).value || '',
      assigned_to: (row.querySelector('.project-inline-assignee') || {}).value || '',
      estimate_hours: estimateEl ? (estimateEl.value || '') : '',
      actual_hours: (row.querySelector('.project-inline-actual') || {}).value || ''
    };
    var clientEl = row.querySelector('.project-inline-client');
    if (clientEl) {
      payload.client_id = clientEl.value;
    }
    return payload;
  }

  function setRowState(row, text, isError) {
    var el = row.querySelector('.project-inline-state');
    if (!el) {
      return;
    }
    el.textContent = text || '';
    el.classList.toggle('text-danger', !!isError);
    el.classList.toggle('text-success', !isError && text === 'Saved');
  }

  function removeEmptyRow(table) {
    var empty = table.querySelector('tbody .project-inline-empty');
    if (empty) {
      empty.remove();
    }
  }

  function saveRow(row, forceCreate) {
    if (row.getAttribute('data-saving') === '1') {
      return;
    }
    var table = row.closest('.project-inline-table');
    if (!table || table.getAttribute('data-can-manage') !== '1') {
      return;
    }
    var payload = rowPayload(row);
    var isNew = !payload.id || payload.id === '0';
    if (isNew && !forceCreate && !payload.title.trim()) {
      return;
    }
    if (!isNew && !payload.title.trim()) {
      setRowState(row, 'Title required', true);
      return;
    }

    row.setAttribute('data-saving', '1');
    setRowState(row, 'Saving…');

    var body = new URLSearchParams();
    Object.keys(payload).forEach(function (key) {
      body.append(key, payload[key]);
    });

    fetch(table.getAttribute('data-save-url'), {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: body.toString(),
      credentials: 'same-origin'
    })
      .then(function (res) { return res.json().then(function (json) { return { ok: res.ok, json: json }; }); })
      .then(function (result) {
        if (!result.json || !result.json.ok) {
          throw new Error((result.json && result.json.error) ? result.json.error : 'Save failed');
        }
        var data = result.json;
        row.setAttribute('data-id', String(data.id));
        row.classList.remove('project-inline-row-new');
        if (data.req_number) {
          row.setAttribute('data-ref', data.req_number);
        }
        if (data.defect_number) {
          row.setAttribute('data-ref', data.defect_number);
        }
        var actionsCell = row.querySelector('td:last-child');
        if (actionsCell) {
          actionsCell.innerHTML = buildActionsHtml(payload.type, data.id);
        }
        setRowState(row, 'Saved');
        setTimeout(function () { setRowState(row, ''); }, 1200);
      })
      .catch(function (err) {
        setRowState(row, err.message || 'Error', true);
      })
      .finally(function () {
        row.removeAttribute('data-saving');
      });
  }

  var debounceTimers = new WeakMap();
  function scheduleSave(row) {
    if (debounceTimers.has(row)) {
      clearTimeout(debounceTimers.get(row));
    }
    debounceTimers.set(row, setTimeout(function () {
      saveRow(row, false);
    }, 450));
  }

  // Footer row with Est.hr / Spent.hr totals of the rows shown in the grid.
  function updateTotals(table) {
    var heads = table.querySelectorAll('thead th');
    var cells = [];
    var hasHours = false;
    heads.forEach(function (th, index) {
      var name = th.textContent.trim();
      if (name !== 'Est.hr' && name !== 'Spent.hr') {
        cells.push(index === 0 ? '<th>Total</th>' : '<th></th>');
        return;
      }
      var total = 0;
      table.querySelectorAll('tbody .project-inline-row').forEach(function (row) {
        var cell = row.cells[index];
        var input = cell.querySelector('input');
        total += parseFloat(input ? input.value : cell.textContent) || 0;
      });
      hasHours = true;
      cells.push('<th class="text-end">' + (Math.round(total * 100) / 100) + '</th>');
    });
    if (!hasHours) {
      return;
    }
    var foot = table.tFoot || table.createTFoot();
    foot.className = 'table-light';
    foot.innerHTML = '<tr>' + cells.join('') + '</tr>';
  }

  document.querySelectorAll('.project-inline-table').forEach(function (table) {
    updateTotals(table);
    table.addEventListener('input', function () {
      updateTotals(table);
    });
    new MutationObserver(function () {
      updateTotals(table);
    }).observe(table.querySelector('tbody'), { childList: true });

    var type = table.getAttribute('data-inline-type');
    var canManage = table.getAttribute('data-can-manage') === '1';
    var canDeleteTable = table.getAttribute('data-can-delete') === '1';

    table.addEventListener('click', function (e) {
      var delBtn = e.target.closest('.project-inline-delete');
      if (delBtn) {
        if (!canDeleteTable) {
          return;
        }
        var row = delBtn.closest('.project-inline-row');
        if (!row) {
          return;
        }
        var rowId = row.getAttribute('data-id') || '0';
        if (!rowId || rowId === '0') {
          row.remove();
          maybeShowEmptyRow(table);
          return;
        }
        var label = deleteLabels[type] || 'item';
        if (!window.confirm('Delete this ' + label + '?')) {
          return;
        }
        row.setAttribute('data-saving', '1');
        setRowState(row, 'Deleting…');
        var body = new URLSearchParams();
        body.append('type', type);
        body.append('id', rowId);
        fetch(table.getAttribute('data-delete-url'), {
          method: 'POST',
          headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
          body: body.toString(),
          credentials: 'same-origin'
        })
          .then(function (res) { return res.json().then(function (json) { return { ok: res.ok, json: json }; }); })
          .then(function (result) {
            if (!result.json || !result.json.ok) {
              throw new Error((result.json && result.json.error) ? result.json.error : 'Delete failed');
            }
            row.remove();
            maybeShowEmptyRow(table);
          })
          .catch(function (err) {
            row.removeAttribute('data-saving');
            setRowState(row, err.message || 'Error', true);
          });
        return;
      }

      if (!canManage) {
        return;
      }
    });

    if (!canManage) {
      return;
    }

    table.addEventListener('change', function (e) {
      var row = e.target.closest('.project-inline-row');
      if (!row) {
        return;
      }
      saveRow(row, false);
    });

    table.addEventListener('blur', function (e) {
      if (!e.target.classList.contains('project-inline-title') && !e.target.classList.contains('project-inline-estimate') && !e.target.classList.contains('project-inline-actual')) {
        return;
      }
      var row = e.target.closest('.project-inline-row');
      if (!row) {
        return;
      }
      scheduleSave(row);
    }, true);

    table.addEventListener('keydown', function (e) {
      if (e.key !== 'Enter' || (!e.target.classList.contains('project-inline-title') && !e.target.classList.contains('project-inline-estimate') && !e.target.classList.contains('project-inline-actual'))) {
        return;
      }
      e.preventDefault();
      var row = e.target.closest('.project-inline-row');
      if (row) {
        saveRow(row, false);
        e.target.blur();
      }
    });
  });

  function addInlineRow(table) {
    if (!table || table.getAttribute('data-can-manage') !== '1') {
      return;
    }
    var type = table.getAttribute('data-inline-type');
    var existing = table.querySelector('tbody .project-inline-row-new');
    if (existing) {
      var t0 = existing.querySelector('.project-inline-title');
      if (t0) { t0.focus(); }
      return;
    }
    var tpl = document.getElementById('project-inline-row-template-' + type);
    if (!tpl || !tpl.content) {
      return;
    }
    removeEmptyRow(table);
    var row = tpl.content.firstElementChild.cloneNode(true);
    var tbody = table.querySelector('tbody');
    tbody.insertBefore(row, tbody.firstChild);
    var titleInput = row.querySelector('.project-inline-title');
    if (titleInput) {
      titleInput.focus();
    }
  }
  document.querySelectorAll('.project-inline-add-trigger').forEach(function (trigger) {
    trigger.addEventListener('click', function () {
      var type = trigger.getAttribute('data-inline-target');
      addInlineRow(document.querySelector('.project-inline-table[data-inline-type="' + type + '"]'));
    });
  });
})();
</script>
<?php endif; ?>
<script>
(function () {
  var toggle = document.getElementById('projDetailCompleteToggle');
  var wrap = document.getElementById('projDetailCompleteToggleWrap');
  if (!toggle || !wrap) {
    return;
  }

  function updateToggleVisibility(tabId) {
    var show = tabId === 'tasks' || tabId === 'requirements' || tabId === 'defects';
    wrap.classList.toggle('d-none', !show);
  }

  toggle.addEventListener('change', function () {
    if (window.omsRecordUrl) {
      var popupUrl = new URL(window.omsRecordUrl, window.location.origin);
      popupUrl.searchParams.set('complete_view', this.checked ? '1' : '0');
      window.omsRecordOpen(popupUrl.pathname + popupUrl.search);
      return;
    }
    var params = new URLSearchParams(window.location.search);
    if (this.checked) {
      params.set('complete_view', '1');
    } else {
      params.delete('complete_view');
    }
    window.location.search = params.toString();
  });

  document.querySelectorAll('#projectTabs button[data-bs-toggle="tab"]').forEach(function (btn) {
    btn.addEventListener('shown.bs.tab', function (e) {
      var tabId = (e.target.getAttribute('data-bs-target') || '').replace('#', '');
      var params = new URLSearchParams(window.location.search);
      if (tabId !== '') {
        params.set('tab', tabId);
      }
      if (toggle.checked) {
        params.set('complete_view', '1');
      } else {
        params.delete('complete_view');
      }
      var qs = params.toString();
      if (!window.omsRecordUrl) {
        history.replaceState(null, '', window.location.pathname + (qs ? '?' + qs : ''));
      }
      updateToggleVisibility(tabId);
    });
  });
})();
</script>

<?php $this->load->view('projects/partials/import_modals', array('project' => $project)); ?>

<?php $this->load->view('partials/footer'); ?>
