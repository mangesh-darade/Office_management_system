<?php
defined('BASEPATH') OR exit('No direct script access allowed');
// Project History: each project once, with its latest updates under it.
$items = (is_array($block) && !empty($block['items'])) ? $block['items'] : array();
// Items come newest first, so projects keep that order. A repeated note is kept once.
$projects = array();
$total = 0;
foreach ($items as $row) {
    $url = $row['url'] . '?tab=history';
    if (!isset($projects[$url])) {
        $projects[$url] = array('name' => $row['project_name'], 'client_name' => $row['client_name'], 'updates' => array());
    }
    $key = $row['user_id'] . '|' . $row['action'] . '|' . $row['detail'];
    if (!isset($projects[$url]['updates'][$key])) {
        $projects[$url]['updates'][$key] = $row;
        $total++;
    }
}
?>
<div class="premium-card">
  <div class="premium-card-header">
    <div class="premium-icon-box bg-light-green">
      <i class="bi bi-kanban"></i>
    </div>
    <div>
      <h3 class="premium-card-title">Project History</h3>
      <p class="premium-card-subtitle"><?php echo $subtitle; ?></p>
    </div>
    <div class="premium-card-menu"><span class="mw-pulse-count"><?php echo $total; ?></span></div>
  </div>

  <?php if (empty($items)): ?>
  <p class="text-muted" style="font-size:0.9rem;">No activity found.</p>
  <?php else: ?>
  <div class="premium-table-wrap">
    <ul class="list-unstyled mb-0">
      <?php foreach ($projects as $url => $project): ?>
      <li class="border-bottom px-2 py-2" data-href="<?php echo esc_view($url, ENT_QUOTES, 'UTF-8'); ?>">
        <div class="d-flex justify-content-between gap-2">
          <span>
            <a href="<?php echo esc_view($url, ENT_QUOTES, 'UTF-8'); ?>" class="premium-title-link"><?php echo esc_view($project['name'] !== '' ? $project['name'] : '-', ENT_QUOTES, 'UTF-8'); ?></a>
            <?php if ($project['client_name'] !== ''): ?>
            <span class="small text-muted">Client: <?php echo esc_view($project['client_name'], ENT_QUOTES, 'UTF-8'); ?></span>
            <?php endif; ?>
          </span>
          <span class="small text-muted"><?php echo count($project['updates']); ?></span>
        </div>
        <?php foreach (array_slice($project['updates'], 0, 3) as $update): ?>
        <div class="small text-muted" style="overflow-wrap:anywhere;">
          &bull; <?php echo esc_view(date('M j, H:i', strtotime($update['at'])), ENT_QUOTES, 'UTF-8'); ?>,
          <?php echo esc_view($update['user_name'], ENT_QUOTES, 'UTF-8'); ?>:
          <?php echo esc_view($update['detail'], ENT_QUOTES, 'UTF-8'); ?>
        </div>
        <?php endforeach; ?>
        <?php if (count($project['updates']) > 3): ?>
        <div class="small text-muted">+ <?php echo count($project['updates']) - 3; ?> more</div>
        <?php endif; ?>
      </li>
      <?php endforeach; ?>
    </ul>
  </div>
  <?php endif; ?>

  <div class="premium-footer">
    <a href="<?php echo site_url('projects'); ?>" class="premium-footer-link">View All Project History <i class="bi bi-chevron-right" style="font-size:0.75rem;"></i></a>
  </div>
</div>
