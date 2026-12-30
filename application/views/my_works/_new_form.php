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
    <form method="post" enctype="multipart/form-data" action="<?php echo site_url('my-works/create'); ?>" id="mw-work-form" class="mw-upload-form" data-tinymce-id="mw-new-details">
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

          <?php $this->load->view('my_works/_client_project', array('curClient' => $curClient, 'curProject' => $curProject, 'col_class' => 'col-sm-6')); ?>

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
            <label class="form-label mw-create-label" for="mw-new-details">Description</label>
            <textarea id="mw-new-details" name="details" class="form-control" rows="3" placeholder="Notes, steps, background, or context…"><?php echo esc_view((string) $field('details'), ENT_QUOTES, 'UTF-8'); ?></textarea>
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

<script src="<?php echo base_url('assets/js/my-works-attachment.js'); ?>"></script>
<script src="https://cdn.jsdelivr.net/npm/tinymce@6.8.3/tinymce.min.js" referrerpolicy="origin"></script>
<script>
(function () {
  function initNewEditor() {
    if (typeof tinymce === 'undefined' || tinymce.get('mw-new-details')) {
      return;
    }
    tinymce.init({
      selector: '#mw-new-details',
      menubar: false,
      statusbar: false,
      plugins: 'lists link autolink',
      toolbar: 'bold italic underline | bullist numlist | link | removeformat',
      placeholder: 'Notes, steps, background, or context…',
      branding: false,
      height: 220,
      width: '100%',
      convert_urls: false,
      default_link_target: '_blank',
      content_style: 'body { font-family: Arial, sans-serif; font-size: 14px; line-height: 1.5; }'
    });
  }
  // Inside the popup the editor is built once the popup is visible, so it gets the right width.
  var modal = document.getElementById('mwNewWorkModal');
  if (modal) {
    modal.addEventListener('shown.bs.modal', initNewEditor);
  } else {
    initNewEditor();
  }
})();
</script>
