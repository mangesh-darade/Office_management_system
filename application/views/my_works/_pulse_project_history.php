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
    <?php // A list, so it has its own header row for the sort; it opens newest first. ?>
    <div class="pulse-list-head d-flex gap-2 px-2 py-1" role="row">
      <span role="columnheader" class="flex-grow-1"><button type="button" class="pulse-sort" data-sort="project">Project</button></span>
      <span role="columnheader" class="pulse-list-by d-none d-sm-block"><button type="button" class="pulse-sort" data-sort="by">By</button></span>
      <span role="columnheader" class="pulse-list-count"><button type="button" class="pulse-sort" data-sort="updates">Updates</button></span>
      <span role="columnheader" class="pulse-list-date" aria-sort="descending"><button type="button" class="pulse-sort" data-sort="date">Date</button></span>
    </div>
    <ul class="list-unstyled mb-0">
      <?php foreach ($projects as $url => $project): ?>
      <?php $latest = reset($project['updates']); ?>
      <li class="border-bottom px-2 py-2" data-href="<?php echo esc_view($url, ENT_QUOTES, 'UTF-8'); ?>" data-sort-project="<?php echo esc_view($project['name'], ENT_QUOTES, 'UTF-8'); ?>" data-sort-by="<?php echo esc_view($latest['user_name'], ENT_QUOTES, 'UTF-8'); ?>" data-sort-updates="<?php echo count($project['updates']); ?>" data-sort-date="<?php echo esc_view($latest['at'], ENT_QUOTES, 'UTF-8'); ?>">
        <div class="d-flex align-items-start gap-2">
          <span class="flex-grow-1 d-flex align-items-start gap-1">
            <?php // Updates start closed; the arrow opens them. ?>
            <button type="button" class="btn btn-sm btn-link text-secondary py-0 px-1 pulse-history-toggle" aria-expanded="false" aria-label="Show history" title="Show history"><i class="bi bi-chevron-right"></i></button>
            <span>
              <a href="<?php echo esc_view($url, ENT_QUOTES, 'UTF-8'); ?>" class="premium-title-link"><?php echo esc_view($project['name'] !== '' ? $project['name'] : '-', ENT_QUOTES, 'UTF-8'); ?></a>
              <?php if ($project['client_name'] !== ''): ?>
              <span class="small text-muted">Client: <?php echo esc_view($project['client_name'], ENT_QUOTES, 'UTF-8'); ?></span>
              <?php endif; ?>
            </span>
          </span>
          <span class="small pulse-list-by d-none d-sm-block"><span class="pulse-history-latest"><?php echo esc_view($latest['user_name'], ENT_QUOTES, 'UTF-8'); ?></span></span>
          <span class="small text-muted pulse-list-count"><?php echo count($project['updates']); ?></span>
          <span class="small text-muted pulse-list-date"><span class="pulse-history-latest"><?php echo esc_view(date('M j, H:i', strtotime($latest['at'])), ENT_QUOTES, 'UTF-8'); ?></span></span>
        </div>
        <div class="pulse-history-detail d-none">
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
        </div>
      </li>
      <?php endforeach; ?>
    </ul>
  </div>
  <?php endif; ?>

  <div class="premium-footer">
    <a href="<?php echo site_url('projects'); ?>" class="premium-footer-link">View All Project History <i class="bi bi-chevron-right" style="font-size:0.75rem;"></i></a>
  </div>
</div>
