<?php
defined('BASEPATH') OR exit('No direct script access allowed');
// New work item form: used by the full page (form_create) and the Second Brain popup (_new_modal).
  $tags = isset($tags) ? $tags : array();
  $clients = isset($clients) ? $clients : array();
  $projects = isset($projects) ? $projects : array();
  $projects_have_client = !empty($projects_have_client);
  $uid = (int) $this->session->userdata('user_id');

  $field = function ($key, $default = '') use ($item) {
    if ($item && isset($item->$key) && $item->$key !== null && $item->$key !== '') {
      return $item->$key;
    }
    return $default;
  };

  $curClient = (int) $field('client_id', 0);
  $curProject = (int) $field('project_id', 0);
  $curForIds = array();
  if (isset($assigned_user_ids) && is_array($assigned_user_ids)) {
    $curForIds = array_map('intval', $assigned_user_ids);
  } elseif ($item && isset($item->created_for)) {
    if (is_array($item->created_for)) {
      $curForIds = array_map('intval', $item->created_for);
    } elseif ((int) $item->created_for > 0) {
      $curForIds = array((int) $item->created_for);
    }
  }
  if (empty($curForIds)) {
    $curForIds = array($uid);
  }
  $show_more = $field('tag') !== '' || $field('url') !== '';
  $status = ($item && isset($item->status)) ? (string) $item->status : my_works_status_default_code();

  $this->load->helper('my_works_status');
  $statusRecords = my_works_status_records();
  $statusLabels = my_works_status_labels();
?>
    <form method="post" enctype="multipart/form-data" action="<?php echo site_url('my-works/create'); ?>" id="mw-work-form" class="mw-upload-form">
      <?php $this->load->view('my_works/_csrf'); ?>
      <?php if (!empty($in_popup)): ?><input type="hidden" name="from_popup" value="1"><?php endif; ?>
      <input type="hidden" name="status" value="<?php echo esc_view($status, ENT_QUOTES, 'UTF-8'); ?>">

      <div class="card-body px-4">
        <div class="row g-3">
          <div class="col-12">
            <label class="form-label mw-create-label" for="mw-form-title">Title <span class="text-danger">*</span></label>
            <input type="text" name="title" id="mw-form-title" class="form-control mw-create-control" required maxlength="255" value="<?php echo esc_view((string) $field('title'), ENT_QUOTES, 'UTF-8'); ?>" placeholder="e.g. Follow up with client on proposal" autofocus>
          </div>

          <div class="col-sm-6">
            <label class="form-label mw-create-label" for="mw-form-created-for">Assigned to <span class="text-danger">*</span></label>
            <select name="created_for[]" id="mw-form-created-for" class="form-select mw-create-control oms-select2-multi" multiple style="width: 100%;" required>
              <?php foreach ((array) $users as $u): ?>
                <option value="<?php echo (int) $u->id; ?>" <?php echo in_array((int) $u->id, $curForIds, true) ? 'selected' : ''; ?>>
                  <?php echo esc_view(my_works_user_label($u->name, $u->email, $u->id), ENT_QUOTES, 'UTF-8'); ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-sm-6">
            <label class="form-label mw-create-label" for="mw-form-due-date">Due date <span class="text-danger">*</span></label>
            <input type="date" name="due_date" id="mw-form-due-date" class="form-control mw-create-control" required value="<?php echo esc_view((string) $field('due_date'), ENT_QUOTES, 'UTF-8'); ?>">
          </div>

          <div class="col-sm-6">
            <label class="form-label mw-create-label" for="mw-client-select">Client</label>
            <select name="client_id" id="mw-client-select" class="form-select mw-create-control" <?php echo empty($clients) ? 'disabled' : ''; ?>>
              <option value="0">Select client</option>
              <?php foreach ($clients as $c): ?>
                <option value="<?php echo (int) $c->id; ?>" <?php echo $curClient === (int) $c->id ? 'selected' : ''; ?>>
                  <?php echo esc_view($c->company_name); ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-sm-6">
            <label class="form-label mw-create-label" for="mw-project-select">Project</label>
            <select name="project_id" id="mw-project-select" class="form-select mw-create-control" <?php echo empty($projects) ? 'disabled' : ''; ?>>
              <option value="0">Select project</option>
              <?php foreach ($projects as $p): ?>
                <option value="<?php echo (int) $p->id; ?>"
                        data-client-id="<?php echo ($projects_have_client && isset($p->client_id)) ? (int) $p->client_id : 0; ?>"
                        <?php echo $curProject === (int) $p->id ? 'selected' : ''; ?>>
                  <?php echo esc_view($p->name ? $p->name : ('Project #' . (int) $p->id), ENT_QUOTES, 'UTF-8'); ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="col-sm-6">
            <label class="form-label mw-create-label" for="mw-estimate-hours">Estimate (hours)</label>
            <input type="number" name="estimate_hours" id="mw-estimate-hours" class="form-control mw-create-control" min="0" max="9999.99" step="0.01"
                   value="<?php $est_val = $field('estimate_hours'); echo esc_view($est_val !== '' && function_exists('estimate_hours_display') ? estimate_hours_display($est_val) : (string) $est_val, ENT_QUOTES, 'UTF-8'); ?>" placeholder="e.g. 2">
          </div>
          <div class="col-sm-6">
            <label class="form-label mw-create-label">Priority</label>
            <div class="mw-flag-pills d-flex gap-2">
              <input type="checkbox" class="btn-check" name="is_urgent" value="1" id="isUrgent" <?php echo (int) $field('is_urgent', 0) === 1 ? 'checked' : ''; ?>>
              <label class="btn btn-outline-danger btn-sm rounded-pill px-3" for="isUrgent"><i class="bi bi-exclamation-triangle me-1"></i>Urgent</label>
              <input type="checkbox" class="btn-check" name="is_important" value="1" id="isImportant" <?php echo (int) $field('is_important', 0) === 1 ? 'checked' : ''; ?>>
              <label class="btn btn-outline-warning btn-sm rounded-pill px-3" for="isImportant"><i class="bi bi-star me-1"></i>Important</label>
            </div>
          </div>

          <div class="col-12">
            <label class="form-label mw-create-label" for="mw-form-details">Description</label>
            <textarea id="mw-form-details" name="details" class="form-control" rows="3" placeholder="Notes, steps, background, or context…"><?php echo esc_view((string) $field('details'), ENT_QUOTES, 'UTF-8'); ?></textarea>
          </div>

          <div class="col-12">
            <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none" data-bs-toggle="collapse" data-bs-target="#mw-form-more">+ Add tag, link or files</button>
          </div>
          <div class="col-12 collapse<?php echo $show_more ? ' show' : ''; ?>" id="mw-form-more">
            <div class="row g-3">
              <div class="col-sm-6">
                <label class="form-label mw-create-label" for="mw-form-tag">Tag</label>
                <input type="text" name="tag" id="mw-form-tag" class="form-control mw-create-control" maxlength="255" list="mw-form-tags" value="<?php echo esc_view((string) $field('tag'), ENT_QUOTES, 'UTF-8'); ?>" placeholder="follow-up, demo">
                <datalist id="mw-form-tags">
                  <?php foreach ($tags as $t): ?>
                    <option value="<?php echo esc_view($t); ?>">
                  <?php endforeach; ?>
                </datalist>
              </div>
              <div class="col-sm-6">
                <label class="form-label mw-create-label" for="mw-form-url">Ref URL</label>
                <input type="text" name="url" id="mw-form-url" class="form-control mw-create-control" value="<?php echo esc_view((string) $field('url'), ENT_QUOTES, 'UTF-8'); ?>" placeholder="https://example.com">
              </div>
              <div class="col-12 mw-create-field--attach">
                <label class="form-label mw-create-label" for="mw-form-attachment">Attach file</label>
                <?php $this->load->view('my_works/_attachment_field', array(
                  'input_id' => 'mw-form-attachment',
                  'show_help' => false,
                  'inline_row' => true,
                )); ?>
              </div>
            </div>
          </div>
        </div>
      </div>

      <div class="card-footer bg-white d-flex justify-content-end gap-2 py-3 px-4">
        <?php if (!empty($in_popup)): ?>
          <button type="button" class="btn btn-outline-secondary btn-sm px-3" data-bs-dismiss="modal">Cancel</button>
        <?php else: ?>
          <a class="btn btn-outline-secondary btn-sm px-3" href="<?php echo site_url('my-works'); ?>">Cancel</a>
        <?php endif; ?>
        <button type="submit" class="btn btn-primary btn-sm px-3">Create work item</button>
      </div>
    </form>

<?php if (!empty($clients) && !empty($projects)): ?>
<script>
(function () {
  var clientSelect = document.getElementById('mw-client-select');
  var projectSelect = document.getElementById('mw-project-select');
  if (!clientSelect || !projectSelect) { return; }
  var allOptions = [];
  for (var i = 0; i < projectSelect.options.length; i++) {
    var opt = projectSelect.options[i];
    allOptions.push({ value: opt.value, text: opt.textContent, clientId: opt.getAttribute('data-client-id') || '0', selected: opt.selected });
  }
  function filterProjects() {
    var clientId = String(clientSelect.value || '0');
    var current = projectSelect.value;
    projectSelect.innerHTML = '';
    var none = document.createElement('option');
    none.value = '0';
    none.textContent = 'Select project';
    projectSelect.appendChild(none);
    var hasMatch = false;
    for (var j = 0; j < allOptions.length; j++) {
      var row = allOptions[j];
      if (row.value === '0') { continue; }
      if (clientId === '0' || row.clientId === '0' || row.clientId === clientId) {
        var o = document.createElement('option');
        o.value = row.value;
        o.textContent = row.text;
        o.setAttribute('data-client-id', row.clientId);
        if (row.value === current) { o.selected = true; hasMatch = true; }
        projectSelect.appendChild(o);
      }
    }
    if (!hasMatch) { projectSelect.value = '0'; }
  }
  <?php if ($projects_have_client): ?>
  clientSelect.addEventListener('change', filterProjects);
  if (clientSelect.value && clientSelect.value !== '0') { filterProjects(); }
  <?php endif; ?>
})();
</script>
<?php endif; ?>

<script src="<?php echo base_url('assets/js/my-works-attachment.js'); ?>"></script>
