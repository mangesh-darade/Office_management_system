<?php
defined('BASEPATH') OR exit('No direct script access allowed');
$items = (is_array($block) && !empty($block['items'])) ? $block['items'] : array();
$columns = array('client' => 'Client', 'project' => 'Project');
$page_size = isset($page_size) ? (int) $page_size : 0;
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
  <p class="text-muted" style="font-size:0.9rem;">No activity this week.</p>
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
      <tbody>
        <?php foreach ($items as $row): ?>
        <?php
          $action_lower = strtolower($row['action']);
          $badge_class = 'badge-gray-light';
          if (strpos($action_lower, 'add') !== false || strpos($action_lower, 'create') !== false) $badge_class = 'badge-success-light';
          elseif (strpos($action_lower, 'updat') !== false || strpos($action_lower, 'edit') !== false) $badge_class = 'badge-info-light';
          elseif (strpos($action_lower, 'delet') !== false || strpos($action_lower, 'remov') !== false) $badge_class = 'badge-warning-light';
          elseif (strpos($action_lower, 'note') !== false || strpos($action_lower, 'comment') !== false) $badge_class = 'badge-purple-light';

          // Project tasks can belong to a client, and client work can carry no project.
          $other = '';
          if ($first_column === 'client') {
              $other = $row['project_name'];
          } elseif ($first_column === 'project' && $row['client_name'] !== '') {
              $other = 'Client: ' . $row['client_name'];
          }
        ?>
        <tr>
          <?php if ($first_column !== ''): ?>
          <td class="fw-semibold"><?php echo esc_view($row[$first_column . '_name'] ?: '-', ENT_QUOTES, 'UTF-8'); ?></td>
          <?php endif; ?>
          <td>
            <a href="<?php echo esc_view($row['url'], ENT_QUOTES, 'UTF-8'); ?>" class="premium-title-link"><?php echo esc_view($row['title'], ENT_QUOTES, 'UTF-8'); ?></a>
            <?php if ($row['detail'] !== ''): ?>
            <div class="text-muted" style="overflow-wrap:anywhere;"><?php echo esc_view($row['detail'], ENT_QUOTES, 'UTF-8'); ?></div>
            <?php endif; ?>
            <?php if ($other !== ''): ?>
            <div class="small text-muted"><?php echo esc_view($other, ENT_QUOTES, 'UTF-8'); ?></div>
            <?php endif; ?>
          </td>
          <td><span class="premium-badge <?php echo $badge_class; ?>"><?php echo esc_view($row['action'], ENT_QUOTES, 'UTF-8'); ?></span></td>
          <td><?php echo esc_view($row['user_name'], ENT_QUOTES, 'UTF-8'); ?></td>
          <td class="text-nowrap text-muted"><?php echo esc_view(date('M j, H:i', strtotime($row['at'])), ENT_QUOTES, 'UTF-8'); ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php if ($page_size > 0 && count($items) > $page_size): ?>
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
