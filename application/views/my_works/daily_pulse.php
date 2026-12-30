<?php
$embed = !empty($embed);
$pulse = isset($pulse) && is_array($pulse) ? $pulse : array();
$pulse_date = isset($pulse_date) ? (string) $pulse_date : date('Y-m-d');
$week_start = isset($pulse['week_start']) ? $pulse['week_start'] : $pulse_date;
$week_end = isset($pulse['week_end']) ? $pulse['week_end'] : $pulse_date;
$date_label = date('D, M j', strtotime($week_start)) . ' – ' . date('D, M j, Y', strtotime($week_end));

$updates_active = !empty($updates_active);
$history_from = isset($pulse['history_from']) ? $pulse['history_from'] : $week_start;
$history_to = isset($pulse['history_to']) ? $pulse['history_to'] : $week_end;
$history_users = isset($pulse['history_users']) ? $pulse['history_users'] : array();
$history_user_id = isset($pulse['history_user_id']) ? (int) $pulse['history_user_id'] : 0;
$history_clients = isset($pulse['history_clients']) ? $pulse['history_clients'] : array();
$history_client_id = isset($pulse['history_client_id']) ? (int) $pulse['history_client_id'] : 0;
$history_projects = isset($pulse['history_projects']) ? $pulse['history_projects'] : array();
$history_project_id = isset($pulse['history_project_id']) ? (int) $pulse['history_project_id'] : 0;
if ($history_from === $week_start && $history_to === $week_end) {
    $history_period = 'this week';
} else {
    $history_period = date('M j, Y', strtotime($history_from)) . ' – ' . date('M j, Y', strtotime($history_to));
}

if (!$embed) {
    $this->load->view('partials/header', array(
        'title' => 'Daily Pulse',
        'extra_css' => array('assets/css/my-works.css'),
    ));
}

$section = function ($key, $default = null) use ($pulse) {
    return array_key_exists($key, $pulse) ? $pulse[$key] : $default;
};

$render_more = function ($block) {
    if (!is_array($block) || empty($block['more'])) {
        return;
    }
    echo '<div class="mw-pulse-more text-muted">+' . (int) $block['more'] . ' more</div>';
};

$pulse_count_badge = function ($total) {
    $n = (int) $total;
    $cls = $n > 0 ? 'mw-pulse-count' : 'mw-pulse-count mw-pulse-count--zero';
    echo '<span class="' . $cls . '">' . $n . '</span>';
};
?>

<div class="mw-pulse-page<?php echo $embed ? ' mw-pulse-page--embed' : ''; ?>">
  <div class="mw-pulse-head">
    <h2 class="mw-pulse-title">Daily Pulse</h2>
    <span class="mw-pulse-sub"><?php echo esc_view($date_label, ENT_QUOTES, 'UTF-8'); ?></span>
  </div>


  <ul class="nav nav-tabs mb-4 mw-pulse-tabs" id="pulseTabs" role="tablist" style="margin-top: 1.5rem;">
    <li class="nav-item" role="presentation">
      <button class="nav-link<?php echo $updates_active ? '' : ' active'; ?>" id="pulse-summary-tab" data-bs-toggle="tab" data-bs-target="#pulse-summary" type="button" role="tab" aria-controls="pulse-summary" aria-selected="<?php echo $updates_active ? 'false' : 'true'; ?>">Summary</button>
    </li>
    <li class="nav-item" role="presentation">
      <button class="nav-link<?php echo $updates_active ? ' active' : ''; ?>" id="pulse-updates-tab" data-bs-toggle="tab" data-bs-target="#pulse-updates" type="button" role="tab" aria-controls="pulse-updates" aria-selected="<?php echo $updates_active ? 'true' : 'false'; ?>">Updates</button>
    </li>
  </ul>

  <div class="tab-content" id="pulseTabsContent">
    <div class="tab-pane fade<?php echo $updates_active ? '' : ' show active'; ?>" id="pulse-summary" role="tabpanel" aria-labelledby="pulse-summary-tab">
<div class="pulse-updates-wrapper mw-pulse-summary">

    <?php
      // "Attendance today" card is hidden for now; set true to show it again.
      $show_attendance = false;
      $att = $section('attendance'); if ($show_attendance && is_array($att)):
    ?>
    <?php
      $pulse_att_times = function ($row) {
          $in = isset($row['check_in']) ? trim((string) $row['check_in']) : '';
          $out = isset($row['check_out']) ? trim((string) $row['check_out']) : '';
          if ($in === '' && $out === '') {
              return;
          }
          echo '<span class="mw-pulse-item-meta mw-pulse-att-times">';
          if ($in !== '') {
              echo '<span class="mw-pulse-att-time" title="Check-in"><i class="bi bi-box-arrow-in-right"></i>In ' . esc_view($in, ENT_QUOTES, 'UTF-8') . '</span>';
          }
          if ($out !== '') {
              echo '<span class="mw-pulse-att-time" title="Check-out"><i class="bi bi-box-arrow-right"></i>Out ' . esc_view($out, ENT_QUOTES, 'UTF-8') . '</span>';
          } elseif ($in !== '') {
              echo '<span class="mw-pulse-att-time mw-pulse-att-time--pending" title="Not checked out yet">Out —</span>';
          }
          echo '</span>';
      };
    ?>
    <div class="premium-card mw-pulse-summary-wide">
      <div class="premium-card-header">
        <div class="premium-icon-box bg-light-green">
            <i class="bi bi bi-person-check"></i>
        </div>
        <div>
            <h3 class="premium-card-title">Attendance today</h3>
            <p class="premium-card-subtitle">Snapshot of today's records</p>
        </div>
        <div class="premium-card-menu">
            
        </div>
      </div>
      <div class="mw-pulse-cols mw-pulse-cols--4">
        <div class="mw-pulse-col">
          <div class="mw-pulse-col-head">
            <span class="mw-pulse-mini-title">Leave</span>
            <?php $pulse_count_badge($att['on_leave']['total']); ?>
          </div>
          <?php if (empty($att['on_leave']['items'])): ?>
          <p class="mw-pulse-empty mb-0">None</p>
          <?php else: ?>
          <ul class="mw-pulse-list mw-pulse-list--compact">
            <?php foreach ($att['on_leave']['items'] as $row): ?>
            <?php
              $leave_note = isset($row['notes']) ? trim((string) $row['notes']) : '';
            ?>
            <li class="mw-pulse-note-row<?php echo $leave_note !== '' ? ' mw-pulse-note-row--has' : ''; ?>">
              <span class="mw-pulse-item-primary"><?php echo esc_view($row['name'], ENT_QUOTES, 'UTF-8'); ?></span>
              <?php if (!empty($row['leave_type'])): ?>
              <span class="mw-pulse-item-meta"><?php echo esc_view($row['leave_type'], ENT_QUOTES, 'UTF-8'); ?></span>
              <?php endif; ?>
              <?php if ($leave_note !== ''): ?>
              <button type="button"
                      class="btn btn-link p-0 border-0 mw-pulse-note-btn"
                      data-note-name="<?php echo esc_view($row['name'], ENT_QUOTES, 'UTF-8'); ?>"
                      data-note-text="<?php echo esc_view($leave_note, ENT_QUOTES, 'UTF-8'); ?>"
                      title="View notes"
                      aria-label="View notes for <?php echo esc_view($row['name'], ENT_QUOTES, 'UTF-8'); ?>">
                <i class="bi bi-chat-left-text mw-pulse-note-icon" aria-hidden="true"></i>
              </button>
              <?php endif; ?>
            </li>
            <?php endforeach; ?>
          </ul>
          <?php $render_more($att['on_leave']); ?>
          <?php endif; ?>
        </div>
        <div class="mw-pulse-col">
          <div class="mw-pulse-col-head">
            <span class="mw-pulse-mini-title">WFH</span>
            <?php $pulse_count_badge($att['wfh']['total']); ?>
          </div>
          <?php if (empty($att['wfh']['items'])): ?>
          <p class="mw-pulse-empty mb-0">None</p>
          <?php else: ?>
          <ul class="mw-pulse-list mw-pulse-list--compact">
            <?php foreach ($att['wfh']['items'] as $row): ?>
            <?php
              $wfh_note = isset($row['notes']) ? trim((string) $row['notes']) : '';
            ?>
            <li class="mw-pulse-note-row<?php echo $wfh_note !== '' ? ' mw-pulse-note-row--has' : ''; ?>">
              <span class="mw-pulse-item-primary"><?php echo esc_view($row['name'], ENT_QUOTES, 'UTF-8'); ?></span>
              <?php if ($wfh_note !== ''): ?>
              <button type="button"
                      class="btn btn-link p-0 border-0 mw-pulse-note-btn"
                      data-note-name="<?php echo esc_view($row['name'], ENT_QUOTES, 'UTF-8'); ?>"
                      data-note-text="<?php echo esc_view($wfh_note, ENT_QUOTES, 'UTF-8'); ?>"
                      title="View notes"
                      aria-label="View notes for <?php echo esc_view($row['name'], ENT_QUOTES, 'UTF-8'); ?>">
                <i class="bi bi-chat-left-text mw-pulse-note-icon" aria-hidden="true"></i>
              </button>
              <?php endif; ?>
            </li>
            <?php endforeach; ?>
          </ul>
          <?php $render_more($att['wfh']); ?>
          <?php endif; ?>
        </div>
        <div class="mw-pulse-col">
          <div class="mw-pulse-col-head">
            <span class="mw-pulse-mini-title">Check-in / Out</span>
            <?php $pulse_count_badge($att['checked_in']['total']); ?>
          </div>
          <?php if (empty($att['checked_in']['items'])): ?>
          <p class="mw-pulse-empty mb-0">None</p>
          <?php else: ?>
          <ul class="mw-pulse-list mw-pulse-list--compact">
            <?php foreach ($att['checked_in']['items'] as $row): ?>
            <li>
              <span class="mw-pulse-item-primary"><?php echo esc_view($row['name'], ENT_QUOTES, 'UTF-8'); ?></span>
              <?php $pulse_att_times($row); ?>
            </li>
            <?php endforeach; ?>
          </ul>
          <?php $render_more($att['checked_in']); ?>
          <?php endif; ?>
        </div>
        <div class="mw-pulse-col<?php echo !empty($att['not_checked_in']['items']) ? ' mw-pulse-col--warn' : ''; ?>">
          <div class="mw-pulse-col-head">
            <span class="mw-pulse-mini-title">Not in</span>
            <?php $pulse_count_badge($att['not_checked_in']['total']); ?>
          </div>
          <?php if (empty($att['not_checked_in']['items'])): ?>
          <p class="mw-pulse-empty mb-0">None</p>
          <?php else: ?>
          <ul class="mw-pulse-list mw-pulse-list--compact mw-pulse-list--missing">
            <?php foreach ($att['not_checked_in']['items'] as $row): ?>
            <li><span class="mw-pulse-item-primary"><?php echo esc_view($row['name'], ENT_QUOTES, 'UTF-8'); ?></span></li>
            <?php endforeach; ?>
          </ul>
          <?php $render_more($att['not_checked_in']); ?>
          <?php endif; ?>
        </div>
      </div>
    </div>
    <?php endif; ?>
    <?php $clients = $section('clients_added'); if ($clients !== null): ?>
    <div class="premium-card">
      <div class="premium-card-header">
        <div class="premium-icon-box bg-light-blue">
            <i class="bi bi bi-building"></i>
        </div>
        <div>
            <h3 class="premium-card-title">Clients added</h3>
            <p class="premium-card-subtitle">Added this week</p>
        </div>
        <div class="premium-card-menu">
            <?php $pulse_count_badge($clients['total']); ?>
        </div>
      </div>
      <?php if (empty($clients['items'])): ?>
      <p class="mw-pulse-empty">No clients added this week.</p>
      <?php else: ?>
      <ul class="mw-pulse-chips">
        <?php foreach ($clients['items'] as $c): ?>
        <li>
          <a class="mw-pulse-chip" href="<?php echo esc_view($c['url'], ENT_QUOTES, 'UTF-8'); ?>"<?php echo !empty($c['client_code']) ? ' title="' . esc_view($c['client_code'], ENT_QUOTES, 'UTF-8') . '"' : ''; ?>>
            <?php echo esc_view($c['company_name'] !== '' ? $c['company_name'] : 'Client #' . (int) $c['id'], ENT_QUOTES, 'UTF-8'); ?>
          </a>
        </li>
        <?php endforeach; ?>
      </ul>
      <?php $render_more($clients); ?>
      <?php endif; ?>
    </div>
    <?php endif; ?>


    <?php $reqs = $section('requirements_added'); if ($reqs !== null): ?>
    <div class="premium-card">
      <div class="premium-card-header">
        <div class="premium-icon-box bg-light-orange">
            <i class="bi bi bi-clipboard-check"></i>
        </div>
        <div>
            <h3 class="premium-card-title">Requirements added</h3>
            <p class="premium-card-subtitle">Added this week</p>
        </div>
        <div class="premium-card-menu">
            <?php $pulse_count_badge($reqs['total']); ?>
        </div>
      </div>
      <?php if (empty($reqs['items'])): ?>
      <p class="mw-pulse-empty">No requirements added this week.</p>
      <?php else: ?>
      <ul class="mw-pulse-list mw-pulse-list--compact">
        <?php foreach ($reqs['items'] as $row): ?>
        <li title="<?php echo esc_view($row['req_number'], ENT_QUOTES, 'UTF-8'); ?>">
          <a class="mw-pulse-item-primary" href="<?php echo esc_view($row['url'], ENT_QUOTES, 'UTF-8'); ?>"><?php echo esc_view($row['title'], ENT_QUOTES, 'UTF-8'); ?></a>
        </li>
        <?php endforeach; ?>
      </ul>
      <?php $render_more($reqs); ?>
      <?php endif; ?>
    </div>
    <?php endif; ?>

    <?php $defs = $section('defects_added'); if ($defs !== null): ?>
    <div class="premium-card">
      <div class="premium-card-header">
        <div class="premium-icon-box bg-light-purple">
            <i class="bi bi bi-bug"></i>
        </div>
        <div>
            <h3 class="premium-card-title">Defects added</h3>
            <p class="premium-card-subtitle">Added this week</p>
        </div>
        <div class="premium-card-menu">
            <?php $pulse_count_badge($defs['total']); ?>
        </div>
      </div>
      <?php if (empty($defs['items'])): ?>
      <p class="mw-pulse-empty">No defects added this week.</p>
      <?php else: ?>
      <ul class="mw-pulse-list mw-pulse-list--compact">
        <?php foreach ($defs['items'] as $row): ?>
        <li title="<?php echo esc_view($row['defect_number'], ENT_QUOTES, 'UTF-8'); ?>">
          <a class="mw-pulse-item-primary" href="<?php echo esc_view($row['url'], ENT_QUOTES, 'UTF-8'); ?>"><?php echo esc_view($row['title'], ENT_QUOTES, 'UTF-8'); ?></a>
          <?php if ($row['severity'] !== ''): ?><span class="mw-pulse-tag"><?php echo esc_view($row['severity'], ENT_QUOTES, 'UTF-8'); ?></span><?php endif; ?>
        </li>
        <?php endforeach; ?>
      </ul>
      <?php $render_more($defs); ?>
      <?php endif; ?>
    </div>
    <?php endif; ?>

    <?php $ov = $section('overview_today'); if (is_array($ov)): ?>
    <div class="premium-card mw-pulse-summary-wide">
      <div class="premium-card-header">
        <div class="premium-icon-box bg-light-blue">
            <i class="bi bi bi-sunrise"></i>
        </div>
        <div>
            <h3 class="premium-card-title">Overview — Today</h3>
            <p class="premium-card-subtitle">Snapshot of today's records</p>
        </div>
        <div class="premium-card-menu">
            <a class="btn btn-sm btn-outline-primary mw-pulse-action" href="<?php echo esc_view($ov['url'], ENT_QUOTES, 'UTF-8'); ?>">Open Overview</a>
        </div>
      </div>
      <div class="mw-pulse-cols mw-pulse-cols--2">
        <div class="mw-pulse-col">
          <div class="mw-pulse-col-head">
            <span class="mw-pulse-mini-title">Ad hoc</span>
            <?php $pulse_count_badge($ov['ad_hoc']['total']); ?>
          </div>
          <?php if (empty($ov['ad_hoc']['items'])): ?>
          <p class="mw-pulse-empty mb-0">None</p>
          <?php else: ?>
          <ul class="mw-pulse-list mw-pulse-list--compact">
            <?php foreach ($ov['ad_hoc']['items'] as $row): ?>
            <li><a class="mw-pulse-item-primary" href="<?php echo esc_view($row['url'], ENT_QUOTES, 'UTF-8'); ?>"><?php echo esc_view($row['title'], ENT_QUOTES, 'UTF-8'); ?></a></li>
            <?php endforeach; ?>
          </ul>
          <?php $render_more($ov['ad_hoc']); ?>
          <?php endif; ?>
        </div>
        <div class="mw-pulse-col">
          <div class="mw-pulse-col-head">
            <span class="mw-pulse-mini-title">Project</span>
            <?php $pulse_count_badge($ov['project']['total']); ?>
          </div>
          <?php if (empty($ov['project']['items'])): ?>
          <p class="mw-pulse-empty mb-0">None</p>
          <?php else: ?>
          <ul class="mw-pulse-list mw-pulse-list--compact">
            <?php foreach ($ov['project']['items'] as $row): ?>
            <li><a class="mw-pulse-item-primary" href="<?php echo esc_view($row['url'], ENT_QUOTES, 'UTF-8'); ?>"><?php echo esc_view($row['title'], ENT_QUOTES, 'UTF-8'); ?></a></li>
            <?php endforeach; ?>
          </ul>
          <?php $render_more($ov['project']); ?>
          <?php endif; ?>
        </div>
      </div>
    </div>
    <?php endif; ?>
  </div>
</div>
<div class="tab-pane fade<?php echo $updates_active ? ' show active' : ''; ?>" id="pulse-updates" role="tabpanel" aria-labelledby="pulse-updates-tab">
      
<style>
.pulse-updates-wrapper {
    margin-top: 16px;
}
/* Summary tab: cards in a row share the full width and height, one column on phones */
.mw-pulse-summary {
    display: flex;
    flex-wrap: wrap;
    gap: 16px;
}
.mw-pulse-summary > .premium-card {
    flex: 1 1 280px;
    min-width: 0;
    height: auto;
}
.mw-pulse-summary > .mw-pulse-summary-wide {
    flex-basis: 100%;
}
.mw-pulse-summary .premium-card-header {
    margin-bottom: 8px;
}
.mw-pulse-summary .mw-pulse-list {
    max-height: 20rem;
}
.mw-pulse-summary .mw-pulse-list li {
    align-items: flex-start;
    padding: 0.4rem 0;
    font-size: 0.8rem;
}
/* Long titles wrap to two lines instead of one cut line */
.mw-pulse-summary .mw-pulse-list .mw-pulse-item-primary {
    display: -webkit-box;
    -webkit-box-orient: vertical;
    -webkit-line-clamp: 2;
    white-space: normal;
    overflow-wrap: anywhere;
}
@media (max-width: 767.98px) {
    .mw-pulse-summary .mw-pulse-list {
        max-height: none;
    }
}
.mw-pulse-cols--2 {
    gap: 24px;
}
.premium-card {
    background: #ffffff;
    border-radius: 12px;
    border: 1px solid #f1f3f5;
    box-shadow: 0px 2px 12px rgba(0, 0, 0, 0.04);
    padding: 16px;
    display: flex;
    flex-direction: column;
    height: 100%;
}
.premium-card-header {
    display: flex;
    align-items: center;
    margin-bottom: 16px;
}
.premium-icon-box {
    width: 36px;
    height: 36px;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 16px;
    margin-right: 12px;
    flex-shrink: 0;
}
.bg-light-blue { background: #e0e7ff; color: #4f46e5; }
.bg-light-green { background: #dcfce7; color: #16a34a; }
.bg-light-purple { background: #f3e8ff; color: #9333ea; }
.bg-light-orange { background: #ffedd5; color: #ea580c; }

.premium-card-title {
    font-size: 1rem;
    font-weight: 600;
    color: #111827;
    margin: 0;
    line-height: 1.2;
}
.premium-card-subtitle {
    font-size: 0.75rem;
    color: #6b7280;
    margin: 2px 0 0 0;
}
.premium-card-menu {
    margin-left: auto;
    color: #9ca3af;
    cursor: pointer;
    padding: 8px;
}

.premium-table-wrap {
    flex-grow: 1;
    overflow-x: auto;
}
/* Left column cards scroll so that Client and Project history are both on screen */
.pulse-history-half .premium-table-wrap {
    max-height: 340px;
    overflow-y: auto;
}
/* A history entry shows two lines; the click opens all of it. */
.pulse-history-row { cursor: pointer; }
.pulse-history-full {
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
}
.pulse-history-half .premium-table thead th {
    position: sticky;
    top: 0;
}
.pulse-sort {
    border: 0;
    background: none;
    padding: 0;
    font: inherit;
    color: inherit;
    letter-spacing: inherit;
    text-transform: inherit;
}
.pulse-sort::after { content: '\2195'; margin-left: 4px; opacity: 0.4; }
[aria-sort="ascending"] > .pulse-sort::after { content: '\2191'; opacity: 1; }
[aria-sort="descending"] > .pulse-sort::after { content: '\2193'; opacity: 1; }
.pulse-list-head {
    background: #f8fafc;
    color: #64748b;
    font-weight: 600;
    text-transform: uppercase;
    font-size: 0.65rem;
    letter-spacing: 0.05em;
    border-radius: 6px;
    position: sticky;
    top: 0;
}
.pulse-list-by { width: 7rem; flex-shrink: 0; }
.pulse-list-count { width: 4.5rem; flex-shrink: 0; text-align: right; }
.pulse-list-date { width: 6rem; flex-shrink: 0; }
.premium-table {
    width: 100%;
    border-collapse: separate;
    border-spacing: 0;
    font-size: 0.8rem;
}
.premium-table thead th {
    background: #f8fafc;
    color: #64748b;
    font-weight: 600;
    text-transform: uppercase;
    font-size: 0.65rem;
    padding: 6px 8px;
    border: none;
    letter-spacing: 0.05em;
    white-space: normal;
}
.premium-table thead th:first-child {
    border-top-left-radius: 6px;
    border-bottom-left-radius: 6px;
}
.premium-table thead th:last-child {
    border-top-right-radius: 6px;
    border-bottom-right-radius: 6px;
}
.premium-table tbody td {
    padding: 6px 8px;
    color: #334155;
    border-bottom: 1px solid #f1f5f9;
    vertical-align: middle;
    line-height: 1.3;
}
.premium-table tbody tr:last-child td {
    border-bottom: none;
}
.premium-title-link {
    color: #0f172a;
    font-weight: 500;
    text-decoration: none;
}
.premium-title-link:hover {
    color: #4f46e5;
}
.premium-badge {
    padding: 2px 8px;
    border-radius: 12px;
    font-size: 0.7rem;
    font-weight: 500;
    white-space: nowrap;
    display: inline-block;
}
.badge-success-light { background: #dcfce7; color: #16a34a; }
.badge-warning-light { background: #ffedd5; color: #ea580c; }
.badge-info-light { background: #e0f2fe; color: #0284c7; }
.badge-purple-light { background: #f3e8ff; color: #9333ea; }
.badge-gray-light { background: #f1f5f9; color: #64748b; }

.premium-footer {
    margin-top: 12px;
    padding-top: 12px;
    border-top: 1px solid #f1f5f9;
}
.premium-footer-link {
    font-size: 0.8rem;
    font-weight: 600;
    color: #4f46e5;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    gap: 4px;
}
.premium-footer-link:hover {
    text-decoration: underline;
}
</style>
      <div class="pulse-updates-wrapper">
        <form method="get" action="<?php echo site_url('my-works/daily-pulse'); ?>" class="row g-2 align-items-end mb-3">
          <div class="col-sm-auto">
            <label class="form-label small mb-1" for="pulseUser">Employee</label>
            <select class="form-select form-select-sm" id="pulseUser" name="pulse_user">
              <option value="0">All employees</option>
              <?php foreach ($history_users as $uid => $name): ?>
              <option value="<?php echo (int) $uid; ?>"<?php echo (int) $uid === $history_user_id ? ' selected' : ''; ?>><?php echo esc_view($name, ENT_QUOTES, 'UTF-8'); ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-sm-auto">
            <label class="form-label small mb-1" for="pulseClient">Client</label>
            <select class="form-select form-select-sm" id="pulseClient" name="pulse_client" style="max-width:14rem;">
              <option value="0">All clients</option>
              <?php foreach ($history_clients as $client_id => $client_name): ?>
              <option value="<?php echo (int) $client_id; ?>"<?php echo (int) $client_id === $history_client_id ? ' selected' : ''; ?>><?php echo esc_view($client_name, ENT_QUOTES, 'UTF-8'); ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-sm-auto">
            <label class="form-label small mb-1" for="pulseProject">Project</label>
            <select class="form-select form-select-sm" id="pulseProject" name="pulse_project" style="max-width:14rem;">
              <option value="0">All projects</option>
              <?php foreach ($history_projects as $project_id => $project_name): ?>
              <option value="<?php echo (int) $project_id; ?>"<?php echo (int) $project_id === $history_project_id ? ' selected' : ''; ?>><?php echo esc_view($project_name, ENT_QUOTES, 'UTF-8'); ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-sm-auto">
            <div class="btn-group btn-group-sm" role="group" aria-label="Quick date range">
              <?php
                $pulse_ranges = array(
                    'Today'     => array(date('Y-m-d'), date('Y-m-d')),
                    'Last day'  => array(date('Y-m-d', strtotime('-1 day')), date('Y-m-d', strtotime('-1 day'))),
                    'This week' => array(date('Y-m-d', strtotime('monday this week')), date('Y-m-d', strtotime('sunday this week'))),
                );
              ?>
              <?php foreach ($pulse_ranges as $label => $range): ?>
              <button type="button" class="btn btn-outline-primary pulse-range<?php echo ($history_from === $range[0] && $history_to === $range[1]) ? ' active' : ''; ?>" data-from="<?php echo $range[0]; ?>" data-to="<?php echo $range[1]; ?>"><?php echo $label; ?></button>
              <?php endforeach; ?>
            </div>
          </div>
          <div class="col-sm-auto">
            <label class="form-label small mb-1" for="pulseFrom">From</label>
            <input type="date" class="form-control form-control-sm" id="pulseFrom" name="pulse_from" value="<?php echo esc_view($history_from, ENT_QUOTES, 'UTF-8'); ?>">
          </div>
          <div class="col-sm-auto">
            <label class="form-label small mb-1" for="pulseTo">To</label>
            <input type="date" class="form-control form-control-sm" id="pulseTo" name="pulse_to" value="<?php echo esc_view($history_to, ENT_QUOTES, 'UTF-8'); ?>">
          </div>
          <div class="col-sm-auto">
            <a class="btn btn-sm btn-outline-secondary" href="<?php echo site_url('my-works/daily-pulse?pulse_user=0'); ?>">Reset</a>
          </div>
          <div class="col-sm-auto">
            <?php
              $export_query = http_build_query(array(
                  'pulse_user'    => $history_user_id,
                  'pulse_client'  => $history_client_id,
                  'pulse_project' => $history_project_id,
                  'pulse_from'    => $history_from,
                  'pulse_to'      => $history_to,
              ));
            ?>
            <a class="btn btn-sm btn-outline-success" href="<?php echo esc_view(site_url('my-works/daily-pulse/export') . '?' . $export_query, ENT_QUOTES, 'UTF-8'); ?>" title="Download task history"><i class="bi bi-file-earmark-excel me-1"></i>Export Excel</a>
          </div>
        </form>
        <div class="row g-3">
          <div class="col-lg-6 d-flex flex-column gap-3">
            <div>
              <?php $this->load->view('my_works/_pulse_history_card', array(
                  'page_size' => 10,
                  'title' => 'Client History', 'subtitle' => 'Client updates ' . $history_period, 'icon' => 'bi-building', 'color' => 'bg-light-blue',
                  'block' => $section('client_history'), 'first_column' => 'client', 'link_url' => site_url('clients'),
              )); ?>
            </div>
            <div class="pulse-history-half">
              <?php $this->load->view('my_works/_pulse_project_history', array(
                  'subtitle' => 'Project updates ' . $history_period,
                  'block' => $section('project_history'),
              )); ?>
            </div>
          </div>
          <div class="col-lg-6">
            <?php $this->load->view('my_works/_pulse_history_card', array(
                'page_size' => 25,
                'title' => 'Ad hoc History', 'subtitle' => 'All task updates ' . $history_period, 'icon' => 'bi-lightning', 'color' => 'bg-light-orange',
                'block' => $section('adhoc_history'), 'first_column' => '', 'link_url' => site_url('my-works'),
            )); ?>
          </div>
        </div>
      </div>
    </div>
  </div>
<div class="modal fade" id="pulseHistoryModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg">
    <div class="modal-content">
      <div class="modal-header py-2 px-3">
        <div>
          <h6 class="modal-title mb-1" id="pulseHmTitle"></h6>
          <div class="small text-muted" id="pulseHmMeta"></div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body small" id="pulseHmBody"></div>
    </div>
  </div>
</div>
</div>

<script>
(function() {
    // The popup moves to <body> when opened; drop the one left by an earlier load of this tab.
    var oldPopup = document.querySelector('body > #pulseHistoryModal');
    if (oldPopup) {
        oldPopup.remove();
    }
    if (!window.pulseHistoryBound) {
        window.pulseHistoryBound = true;
        document.addEventListener('click', function(e) {
            var toggle = e.target.closest('.pulse-history-toggle');
            if (toggle) {
                var open = toggle.getAttribute('aria-expanded') !== 'true';
                // One record: a tbody in a table, an li in the project list.
                var group = toggle.closest('[data-sort-date]');
                group.querySelectorAll('.pulse-history-detail').forEach(function(detail) {
                    detail.classList.toggle('d-none', !open);
                });
                // Open history sits close under its title, without a line between them.
                group.querySelectorAll('tr:first-child td:not([rowspan])').forEach(function(cell) {
                    cell.classList.toggle('border-0', open);
                    cell.classList.toggle('pb-0', open);
                });
                // The open rows name who and when, so the title row hides its copy.
                group.querySelectorAll('.pulse-history-latest').forEach(function(latest) {
                    latest.classList.toggle('invisible', open);
                });
                toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
                toggle.setAttribute('aria-label', open ? 'Hide history' : 'Show history');
                toggle.setAttribute('title', open ? 'Hide history' : 'Show history');
                toggle.querySelector('i').className = open ? 'bi bi-chevron-down' : 'bi bi-chevron-right';
                return;
            }
            var row = e.target.closest('.pulse-history-row');
            var popup = document.getElementById('pulseHistoryModal');
            if (!row || !popup) {
                return;
            }
            if (popup.parentNode !== document.body) {
                document.body.appendChild(popup);
            }
            popup.querySelector('#pulseHmTitle').textContent = row.closest('tbody').querySelector('.premium-title-link').textContent;
            popup.querySelector('#pulseHmMeta').textContent = row.cells[2].textContent.trim() + ', ' + row.cells[1].textContent.trim();
            popup.querySelector('#pulseHmBody').innerHTML = row.querySelector('.pulse-history-full').innerHTML;
            bootstrap.Modal.getOrCreateInstance(popup).show();
        });
    }

    document.querySelectorAll('.premium-card[data-page-size]').forEach(function(card) {
        // One tbody per record, so a record's updates stay on one page.
        var rows = card.querySelectorAll('tbody');
        var size = parseInt(card.getAttribute('data-page-size'), 10);
        var pages = Math.ceil(rows.length / size);
        var page = 0;
        function showPage(step) {
            page = Math.min(Math.max(page + step, 0), pages - 1);
            rows.forEach(function(row, i) {
                row.style.display = (i >= page * size && i < (page + 1) * size) ? '' : 'none';
            });
            var info = card.querySelector('.pulse-page-info');
            if (info) {
                info.textContent = 'Page ' + (page + 1) + ' of ' + pages;
                card.querySelector('[data-page="-1"]').disabled = page === 0;
                card.querySelector('[data-page="1"]').disabled = page === pages - 1;
            }
        }
        card.querySelectorAll('[data-page]').forEach(function(btn) {
            btn.addEventListener('click', function() {
                showPage(parseInt(btn.getAttribute('data-page'), 10));
            });
        });
        // A sorted list starts again from page 1.
        card.addEventListener('pulse-sorted', function() {
            rows = card.querySelectorAll('tbody');
            showPage(-page);
        });
        if (pages > 0) {
            showPage(0);
        }
    });

    // Header click sorts the whole list of a history card, not only the page on screen.
    document.querySelectorAll('.premium-card .pulse-sort').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var card = btn.closest('.premium-card');
            var key = 'data-sort-' + btn.getAttribute('data-sort');
            var head = btn.parentNode;
            var ascending = head.getAttribute('aria-sort') !== 'ascending';
            // One group per record: a tbody in a table, an li in the project list.
            Array.prototype.slice.call(card.querySelectorAll('[data-sort-date]')).sort(function(a, b) {
                var result = a.getAttribute(key).localeCompare(b.getAttribute(key), undefined, { sensitivity: 'base', numeric: true });
                return ascending ? result : -result;
            }).forEach(function(group) {
                group.parentNode.appendChild(group);
            });
            head.parentNode.querySelectorAll('[aria-sort]').forEach(function(cell) {
                cell.removeAttribute('aria-sort');
            });
            head.setAttribute('aria-sort', ascending ? 'ascending' : 'descending');
            card.dispatchEvent(new Event('pulse-sorted'));
        });
    });

    // Employee, client, project and date filters apply on change. The wait lets a typed date finish.
    var pulseTimer = null;
    document.querySelectorAll('#pulseUser, #pulseClient, #pulseProject, #pulseFrom, #pulseTo').forEach(function(field) {
        field.addEventListener('change', function() {
            clearTimeout(pulseTimer);
            pulseTimer = setTimeout(function() {
                // A half typed year reads as 0002, 0020, 0202.
                if (field.type === 'date' && field.value !== '' && field.value < '2000') {
                    return;
                }
                field.form.requestSubmit();
            }, field.type === 'date' ? 1000 : 0);
        });
    });

    document.querySelectorAll('.pulse-range').forEach(function(btn) {
        btn.addEventListener('click', function() {
            clearTimeout(pulseTimer);
            var from = document.getElementById('pulseFrom');
            from.value = btn.getAttribute('data-from');
            document.getElementById('pulseTo').value = btn.getAttribute('data-to');
            from.form.requestSubmit();
        });
    });

    var urlParams = new URLSearchParams(window.location.search);
    var currentTab = urlParams.get('tab');
    
    if (currentTab === 'pulse-updates' || currentTab === 'pulse-summary') {
        var tabBtn = document.getElementById(currentTab + '-tab');
        if (tabBtn && typeof bootstrap !== 'undefined') {
            var bsTab = new bootstrap.Tab(tabBtn);
            bsTab.show();
        }
    }

    var tabs = document.querySelectorAll('#pulseTabs .nav-link');
    tabs.forEach(function(tab) {
        tab.addEventListener('shown.bs.tab', function(e) {
            var id = e.target.id.replace('-tab', '');
            var url = new URL(window.location.href);
            url.searchParams.set('tab', id);
            window.history.replaceState({}, '', url);
        });
    });
})();
</script>

<?php if (!$embed): ?>
<?php $this->load->view('partials/footer'); ?>
<script src="<?php echo base_url('assets/js/my-works-lane-status.js'); ?>"></script>
<?php endif; ?>
