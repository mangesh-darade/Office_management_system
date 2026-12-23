<?php
defined('BASEPATH') OR exit('No direct script access allowed');
// Tints Status dropdowns with the colours set in Settings > Statuses.
$CI =& get_instance();
$page_modules = array('tasks' => 'tasks', 'requirements' => 'requirements', 'defects' => 'defects', 'releases' => 'releases', 'projects' => 'projects');
$segment = (string) $CI->uri->segment(1);
$page_type = isset($page_modules[$segment]) ? $page_modules[$segment] : '';
$status_color_map = array();
foreach (array('task' => 'tasks', 'requirement' => 'requirements', 'defect' => 'defects', 'release' => 'releases', 'page' => $page_type) as $inline_type => $status_type) {
    if ($status_type === '') {
        continue;
    }
    foreach (module_status_records($status_type) as $st) {
        $status_color_map[$inline_type][$st->code] = $st->color;
    }
}
?>
<script>
(function () {
  var colors = <?php echo json_encode($status_color_map, JSON_HEX_TAG); ?>;
  var selector = 'select.project-inline-status, select[name="status"], select[class*="inline-status"]';
  function paint(select) {
    var table = select.closest('[data-inline-type]');
    var list = colors[table ? table.getAttribute('data-inline-type') : 'page'] || {};
    var color = list[select.value];
    if (!/^#[0-9a-fA-F]{6}$/.test(color || '')) {
      select.style.backgroundColor = '';
      select.style.borderColor = '';
      return;
    }
    select.style.backgroundColor = color + '26';
    select.style.borderColor = color;
  }
  function paintAll() {
    document.querySelectorAll(selector).forEach(paint);
  }
  document.addEventListener('change', function (e) {
    if (e.target.matches(selector)) { paint(e.target); }
  });
  paintAll();
  // Rows added with "+" are painted too.
  new MutationObserver(paintAll).observe(document.body, { childList: true, subtree: true });
})();
</script>
