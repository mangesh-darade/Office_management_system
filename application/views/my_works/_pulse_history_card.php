<?php
defined('BASEPATH') OR exit('No direct script access allowed');
$items = (is_array($block) && !empty($block['items'])) ? $block['items'] : array();
$columns = array('client' => 'Client');
$page_size = isset($page_size) ? (int) $page_size : 0;
// One row per record, all its updates under the title. Items keep their order.
$records = array();
foreach ($items as $row) {
    $records[$row['url']][] = $row;
}
?>
<div class="premium-card"<?php echo $page_size > 0 ? ' data-page-size="' . $page_size . '"' : ''; ?>>
  <div class="premium-card-header">
    <div class="premium-icon-box <?php echo $color; ?>">
      <i class="bi <?php echo $icon; ?>"></i>
    </div>
    <div>
      <h3 class="premium-card-title"><?php echo $title; ?></h3>
      <p class="premium-card-subtitle"><?php echo $subtitle; ?></p>
    </div>
    <div class="premium-card-menu"><span class="mw-pulse-count"><?php echo count($items); ?></span></div>
  </div>

  <?php if (empty($items)): ?>
  <p class="text-muted" style="font-size:0.9rem;">No activity found.</p>
  <?php else: ?>
  <div class="premium-table-wrap">
    <table class="premium-table">
      <thead>
        <tr>
          <?php if ($first_column !== ''): ?><th><?php echo $columns[$first_column]; ?></th><?php endif; ?>
          <th>Update</th>
          <th>Action</th>
          <th>By</th>
          <th>Time</th>
        </tr>
      </thead>
      <?php foreach ($records as $record_url => $updates): ?>
      <?php
        $row = $updates[0];
        // Every history row opens its record straight on the History tab.
        $url = esc_view($record_url . '?tab=history', ENT_QUOTES, 'UTF-8');
      ?>
      <tbody>
        <tr data-href="<?php echo $url; ?>">
          <?php if ($first_column !== ''): ?>
          <td class="fw-semibold" rowspan="<?php echo count($updates) + 1; ?>"><?php echo esc_view($row[$first_column . '_name'] ?: '-', ENT_QUOTES, 'UTF-8'); ?></td>
          <?php endif; ?>
          <td colspan="4" class="border-0 pb-0">
            <a href="<?php echo $url; ?>" class="premium-title-link"><?php echo esc_view($row['title'], ENT_QUOTES, 'UTF-8'); ?></a>
            <?php // Client work can carry a project. ?>
            <?php if ($first_column === 'client' && $row['project_name'] !== ''): ?>
            <div class="small text-muted"><?php echo esc_view($row['project_name'], ENT_QUOTES, 'UTF-8'); ?></div>
            <?php endif; ?>
          </td>
        </tr>
        <?php foreach ($updates as $update): ?>
        <?php
          $action_lower = strtolower($update['action']);
          $badge_class = 'badge-gray-light';
          if (strpos($action_lower, 'add') !== false || strpos($action_lower, 'create') !== false) $badge_class = 'badge-success-light';
          elseif (strpos($action_lower, 'updat') !== false || strpos($action_lower, 'edit') !== false) $badge_class = 'badge-info-light';
          elseif (strpos($action_lower, 'delet') !== false || strpos($action_lower, 'remov') !== false) $badge_class = 'badge-warning-light';
          elseif (strpos($action_lower, 'note') !== false || strpos($action_lower, 'comment') !== false) $badge_class = 'badge-purple-light';
        ?>
        <tr data-href="<?php echo $url; ?>">
          <td class="small text-muted" style="overflow-wrap:anywhere;"><?php echo esc_view($update['detail'], ENT_QUOTES, 'UTF-8'); ?></td>
          <td><span class="premium-badge <?php echo $badge_class; ?>"><?php echo esc_view($update['action'], ENT_QUOTES, 'UTF-8'); ?></span></td>
          <td class="small"><?php echo esc_view($update['user_name'], ENT_QUOTES, 'UTF-8'); ?></td>
          <td class="small text-nowrap text-muted"><?php echo esc_view(date('M j, H:i', strtotime($update['at'])), ENT_QUOTES, 'UTF-8'); ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
      <?php endforeach; ?>
    </table>
  </div>
  <?php if ($page_size > 0 && count($records) > $page_size): ?>
  <div class="d-flex align-items-center justify-content-end gap-2 mt-2">
    <button type="button" class="btn btn-sm btn-outline-secondary" data-page="-1">Previous</button>
    <span class="small text-muted pulse-page-info"></span>
    <button type="button" class="btn btn-sm btn-outline-secondary" data-page="1">Next</button>
  </div>
  <?php endif; ?>
  <?php endif; ?>

  <div class="premium-footer">
    <a href="<?php echo $link_url; ?>" class="premium-footer-link">View All <?php echo $title; ?> <i class="bi bi-chevron-right" style="font-size:0.75rem;"></i></a>
  </div>
</div>
