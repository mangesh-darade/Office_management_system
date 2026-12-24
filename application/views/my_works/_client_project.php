<?php
defined('BASEPATH') OR exit('No direct script access allowed');
// Client and Project fields of the add-task forms. At least one of the two is required.
?>
          <div class="<?php echo $col_class; ?>">
            <label class="form-label mw-create-label" for="mw-client-select">Client <span class="text-danger">*</span></label>
            <select name="client_id" id="mw-client-select" class="form-select mw-create-control" <?php echo empty($clients) ? 'disabled' : ''; ?>>
              <option value="0">Select client</option>
              <?php foreach ($clients as $c): ?>
                <option value="<?php echo (int) $c->id; ?>" <?php echo $curClient === (int) $c->id ? 'selected' : ''; ?>>
                  <?php echo esc_view($c->company_name); ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="<?php echo $col_class; ?>">
            <label class="form-label mw-create-label" for="mw-project-select">Project <span class="text-danger">*</span></label>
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

          <div class="col-12 mt-1"><div class="form-text"><span class="text-danger">*</span> Select a Client or a Project.</div></div>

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

<script>
(function () {
  var clientSelect = document.getElementById('mw-client-select');
  var projectSelect = document.getElementById('mw-project-select');
  if (!clientSelect || !projectSelect) { return; }
  function checkClientOrProject() {
    var missing = (clientSelect.value || '0') === '0' && (projectSelect.value || '0') === '0';
    var target = clientSelect.disabled ? projectSelect : clientSelect;
    target.setCustomValidity(missing ? 'Select a Client or a Project.' : '');
  }
  clientSelect.addEventListener('change', checkClientOrProject);
  projectSelect.addEventListener('change', checkClientOrProject);
  checkClientOrProject();
})();
</script>
