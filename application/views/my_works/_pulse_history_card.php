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
// Badge colour of a client history action.
$action_badge = function ($action) {
    $action_lower = strtolower($action);
    $badge_class = 'badge-gray-light';
    if (strpos($action_lower, 'add') !== false || strpos($action_lower, 'create') !== false) $badge_class = 'badge-success-light';
    elseif (strpos($action_lower, 'updat') !== false || strpos($action_lower, 'edit') !== false) $badge_class = 'badge-info-light';
    elseif (strpos($action_lower, 'delet') !== false || strpos($action_lower, 'remov') !== false) $badge_class = 'badge-warning-light';
    elseif (strpos($action_lower, 'note') !== false || strpos($action_lower, 'comment') !== false) $badge_class = 'badge-purple-light';
    return $badge_class;
};
// History starts closed; this arrow opens it. It sits at the start of the row.
$toggle_button = '<button type="button" class="btn btn-sm btn-link text-secondary py-0 px-1 pulse-history-toggle" aria-expanded="false" aria-label="Show history" title="Show history"><i class="bi bi-chevron-right"></i></button>';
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
          <?php
            // Every header sorts on a click. Task history opens newest first, client history by client name.
            if ($first_column === '') {
                $heads = array('update' => 'Update', 'assigned' => 'Assigned to', 'by' => 'By', 'date' => 'Date', 'status' => 'Status');
                $opened_key = 'date';
                $opened_order = 'descending';
            } else {
                $heads = array('client' => $columns[$first_column], 'update' => 'Update', 'action' => 'Action', 'by' => 'By', 'date' => 'Time');
                $opened_key = 'client';
                $opened_order = 'ascending';
            }
          ?>
          <?php foreach ($heads as $sort_key => $label): ?>
          <th<?php echo $sort_key === $opened_key ? ' aria-sort="' . $opened_order . '"' : ''; ?>><button type="button" class="pulse-sort" data-sort="<?php echo $sort_key; ?>"><?php echo $label; ?></button></th>
          <?php endforeach; ?>
        </tr>
      </thead>
      <?php foreach ($records as $record_url => $updates): ?>
      <?php
        $row = $updates[0];
        // Every history row opens its record straight on the History tab.
        $url = esc_view($record_url . '?tab=history', ENT_QUOTES, 'UTF-8');
        // What the header click compares: the newest update of this record.
        $sort_values = array('update' => $row['title'], 'by' => $row['user_name'], 'date' => $row['at']);
        if ($first_column === '') {
            $sort_values['status'] = $row['status'];
            $sort_values['assigned'] = $row['assigned_to'];
        } else {
            $sort_values['client'] = $row['client_name'];
            $sort_values['action'] = $row['action'];
        }
      ?>
      <tbody<?php foreach ($sort_values as $sort_key => $sort_value): ?> data-sort-<?php echo $sort_key; ?>="<?php echo esc_view($sort_value, ENT_QUOTES, 'UTF-8'); ?>"<?php endforeach; ?>>
        <tr data-href="<?php echo $url; ?>">
          <?php if ($first_column !== ''): ?>
          <td class="fw-semibold align-top" rowspan="<?php echo count($updates) + 1; ?>">
            <div class="d-flex align-items-start gap-1">
              <?php echo $toggle_button; ?>
              <span><?php echo esc_view($row[$first_column . '_name'] ?: '-', ENT_QUOTES, 'UTF-8'); ?></span>
            </div>
          </td>
          <?php endif; ?>
          <td class="align-top">
            <div class="d-flex align-items-start gap-1">
              <?php if ($first_column === '') echo $toggle_button; ?>
              <div>
                <a href="<?php echo $url; ?>" class="premium-title-link"><?php echo esc_view($row['title'], ENT_QUOTES, 'UTF-8'); ?></a>
                <?php if ($row['project_name'] !== ''): ?>
                <div class="small text-muted"><?php echo esc_view($row['project_name'], ENT_QUOTES, 'UTF-8'); ?></div>
                <?php endif; ?>
                <?php // A task card has no Client column, so name the client here. ?>
                <?php if ($first_column === '' && $row['client_name'] !== ''): ?>
                <div class="small text-muted">Client: <?php echo esc_view($row['client_name'], ENT_QUOTES, 'UTF-8'); ?></div>
                <?php endif; ?>
              </div>
            </div>
          </td>
          <?php if ($first_column === ''): // The task's assignees, once for all its history. ?>
          <td rowspan="<?php echo count($updates) + 1; ?>" class="small align-top"><?php echo esc_view($row['assigned_to'] ?: '-', ENT_QUOTES, 'UTF-8'); ?></td>
          <?php endif; ?>
          <?php // The newest update, shown while the history is closed. ?>
          <?php if ($first_column !== ''): ?>
          <td class="align-top"><span class="pulse-history-latest"><span class="premium-badge <?php echo $action_badge($row['action']); ?>"><?php echo esc_view($row['action'], ENT_QUOTES, 'UTF-8'); ?></span></span></td>
          <?php endif; ?>
          <td class="small align-top"><span class="pulse-history-latest"><?php echo esc_view($row['user_name'], ENT_QUOTES, 'UTF-8'); ?></span></td>
          <td class="small align-top text-nowrap text-muted"><span class="pulse-history-latest"><?php echo esc_view(date('M j, H:i', strtotime($row['at'])), ENT_QUOTES, 'UTF-8'); ?></span></td>
          <?php if ($first_column === ''): // The task's status, once for all its history. ?>
          <td rowspan="<?php echo count($updates) + 1; ?>" class="align-top">
            <?php $status_color = esc_view($row['status_color'], ENT_QUOTES, 'UTF-8'); ?>
            <span class="premium-badge text-nowrap" style="color:<?php echo $status_color; ?>;background:<?php echo $status_color; ?>1a;"><?php echo esc_view($row['status'], ENT_QUOTES, 'UTF-8'); ?></span>
          </td>
          <?php endif; ?>
        </tr>
        <?php foreach ($updates as $update): ?>
        <?php // A task's history row opens a popup with the whole entry; other rows open the record. ?>
        <tr <?php echo $first_column === '' ? 'class="pulse-history-row pulse-history-detail d-none" title="Click to view full details"' : 'class="pulse-history-detail d-none" data-href="' . $url . '"'; ?>>
          <?php if ($first_column === ''): ?>
          <?php
            // Numbered notes (1. .. 2. ..) become points, and keep a ';' inside a sentence.
            $split = '/\s*;\s*|\n/';
            if (preg_match('/(^|\s)1\.\s.*\s2\.\s/s', $update['full_text'])) {
                $split = '/\n|\s+(?=\d{1,2}\.\s)/';
            }
            $parts = preg_split($split, $update['full_text'], -1, PREG_SPLIT_NO_EMPTY);
          ?>
          <td class="small text-muted" style="overflow-wrap:anywhere;">
            <div class="pulse-history-full">
              <?php foreach ($parts as $part): ?>
              <div><?php echo esc_view($part, ENT_QUOTES, 'UTF-8'); ?></div>
              <?php endforeach; ?>
            </div>
          </td>
          <?php else: ?>
          <td class="small text-muted" style="overflow-wrap:anywhere;"><?php echo esc_view($update['detail'], ENT_QUOTES, 'UTF-8'); ?></td>
          <td><span class="premium-badge <?php echo $action_badge($update['action']); ?>"><?php echo esc_view($update['action'], ENT_QUOTES, 'UTF-8'); ?></span></td>
          <?php endif; ?>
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
