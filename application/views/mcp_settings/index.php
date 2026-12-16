<?php $this->load->view('partials/header', ['title' => 'Master MCP']); ?>

<div class="d-flex justify-content-between align-items-center mb-4">
  <h1 class="h3 mb-0"><i class="bi bi-hdd-network me-2"></i>Master MCP</h1>
</div>

<?php
$flash_error = $this->session->flashdata('error');
$flash_success = $this->session->flashdata('success');
?>
<?php if ($flash_error): ?>
  <div class="alert alert-danger alert-dismissible fade show" role="alert">
    <i class="bi bi-exclamation-triangle me-1"></i><?php echo esc_view($flash_error); ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
  </div>
<?php endif; ?>
<?php if ($flash_success): ?>
  <div class="alert alert-success alert-dismissible fade show" role="alert">
    <i class="bi bi-check-circle me-1"></i><?php echo esc_view($flash_success); ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
  </div>
<?php endif; ?>

<?php if ($new_token !== ''): ?>
  <div class="alert alert-warning border-warning" role="alert">
    <div class="fw-bold mb-1"><i class="bi bi-key me-1"></i>New <?php echo esc_view($new_token_scope); ?> token. Copy it now. It will not be shown again.</div>
    <div class="input-group">
      <input type="text" class="form-control font-monospace" id="mcpNewToken" value="<?php echo esc_view($new_token); ?>" readonly>
      <button type="button" class="btn btn-outline-dark" onclick="navigator.clipboard.writeText(document.getElementById('mcpNewToken').value);this.textContent='Copied';">Copy</button>
    </div>
  </div>
<?php endif; ?>

<div class="row g-3 mb-3">
  <div class="col-lg-7">
    <div class="card shadow-sm h-100">
      <div class="card-header fw-semibold">Connection</div>
      <div class="card-body">
        <div class="mb-2 text-muted small">Endpoint (POST, JSON-RPC)</div>
        <div class="input-group mb-3">
          <input type="text" class="form-control font-monospace" id="mcpUrl" value="<?php echo esc_view($endpoint_url); ?>" readonly>
          <button type="button" class="btn btn-outline-secondary" onclick="navigator.clipboard.writeText(document.getElementById('mcpUrl').value);this.textContent='Copied';">Copy</button>
        </div>
        <div class="small text-muted mb-1">Send header <code>Authorization: Bearer &lt;token&gt;</code>. Live server needs HTTPS.</div>
        <div class="mt-3">
          <span class="badge text-bg-primary"><?php echo (int) $tool_count; ?> tools</span>
          <span class="badge text-bg-secondary"><?php echo (int) $module_count; ?> modules</span>
        </div>
        <div class="small text-muted mt-2"><?php echo esc_view(implode(', ', $modules)); ?></div>
      </div>
    </div>
  </div>
  <div class="col-lg-5">
    <div class="card shadow-sm h-100">
      <div class="card-header fw-semibold">Last 24 hours</div>
      <div class="card-body">
        <?php if (!$audit_ready): ?>
          <div class="text-danger small">Table mcp_audit_log is missing. Run <code>database/mcp_audit_log.sql</code> once.</div>
        <?php else: ?>
          <div class="row text-center">
            <div class="col"><div class="h3 mb-0"><?php echo (int) $summary['total']; ?></div><div class="small text-muted">Requests</div></div>
            <div class="col"><div class="h3 mb-0 <?php echo $summary['failed'] > 0 ? 'text-danger' : ''; ?>"><?php echo (int) $summary['failed']; ?></div><div class="small text-muted">Failed</div></div>
            <div class="col"><div class="h3 mb-0"><?php echo (int) $summary['ips']; ?></div><div class="small text-muted">IPs</div></div>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<div class="card shadow-sm mb-3">
  <div class="card-header fw-semibold">Connect with claude.ai (OAuth, no key)</div>
  <div class="card-body">
    <ol class="mb-2">
      <li>In Claude: Settings &rarr; Connectors &rarr; Add custom connector.</li>
      <li>Paste the endpoint URL above and save.</li>
      <li>Click Connect. You sign in to this app and press Allow. No key or token is typed anywhere.</li>
    </ol>
    <div class="small text-muted">Needs a public HTTPS address. Read access needs the Master MCP permission; write access needs a Super Admin. Access lasts 1 hour and renews itself while the app stays connected (30 days). Remove an app below to stop it at once.</div>
  </div>
</div>

<div class="card shadow-sm mb-3">
  <div class="card-header fw-semibold">Connected apps</div>
  <div class="card-body">
    <div class="table-responsive">
      <table class="table table-sm align-middle mb-0">
        <thead><tr><th>App</th><th>User</th><th>Access</th><th>Connected</th><th>Last used</th><th>IP</th><th class="text-end">Action</th></tr></thead>
        <tbody>
        <?php if (empty($apps)): ?>
          <tr><td colspan="7" class="text-center text-muted py-3">No app is connected through OAuth.</td></tr>
        <?php endif; ?>
        <?php foreach ($apps as $a): ?>
          <tr>
            <td><?php echo esc_view($a->client_name); ?></td>
            <td><?php echo esc_view($a->user_name); ?> <span class="small text-muted"><?php echo esc_view($a->user_email); ?></span></td>
            <td><?php echo strpos($a->scope, 'mcp:write') !== false ? '<span class="badge text-bg-danger">Read + write</span>' : '<span class="badge text-bg-secondary">Read</span>'; ?></td>
            <td class="text-nowrap"><?php echo esc_view($a->created_at); ?></td>
            <td class="text-nowrap"><?php echo esc_view($a->last_used_at); ?></td>
            <td class="font-monospace small"><?php echo esc_view($a->created_ip); ?></td>
            <td class="text-end">
              <?php if ($is_super_admin): ?>
              <form method="post" action="<?php echo site_url('mcp-settings/revoke-app'); ?>" class="d-inline" onsubmit="return confirm('Remove this app? It is refused at once.');">
                <input type="hidden" name="<?php echo $this->security->get_csrf_token_name(); ?>" value="<?php echo $this->security->get_csrf_hash(); ?>">
                <input type="hidden" name="id" value="<?php echo (int) $a->id; ?>">
                <button type="submit" class="btn btn-sm btn-outline-danger">Remove</button>
              </form>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<div class="card shadow-sm mb-3">
  <div class="card-header fw-semibold">Tokens (for scripts and Claude Code)</div>
  <div class="card-body">
    <div class="table-responsive">
      <table class="table align-middle mb-0">
        <thead><tr><th>Type</th><th>Can do</th><th>Status</th><th class="text-end">Action</th></tr></thead>
        <tbody>
        <?php foreach (array('write' => array('Write', 'All tools: list, get, create, update, soft delete, restore', $write_token_id), 'read' => array('Read', 'list and get only', $read_token_id)) as $scope => $info): ?>
          <tr>
            <td class="fw-semibold"><?php echo esc_view($info[0]); ?></td>
            <td class="small"><?php echo esc_view($info[1]); ?></td>
            <td>
              <?php if ($info[2] !== ''): ?>
                <span class="badge text-bg-success">Active</span> <span class="font-monospace small text-muted">id <?php echo esc_view($info[2]); ?></span>
              <?php else: ?>
                <span class="badge text-bg-secondary">Not created</span>
              <?php endif; ?>
            </td>
            <td class="text-end">
              <?php if ($is_super_admin): ?>
                <form method="post" action="<?php echo site_url('mcp-settings/generate-token'); ?>" class="d-inline" onsubmit="return confirm('<?php echo $info[2] !== '' ? 'Create a new token? The old one stops working now.' : 'Create a token?'; ?>');">
                  <input type="hidden" name="<?php echo $this->security->get_csrf_token_name(); ?>" value="<?php echo $this->security->get_csrf_hash(); ?>">
                  <input type="hidden" name="scope" value="<?php echo esc_view($scope); ?>">
                  <button type="submit" class="btn btn-sm btn-primary"><?php echo $info[2] !== '' ? 'Regenerate' : 'Create'; ?></button>
                </form>
                <?php if ($info[2] !== ''): ?>
                <form method="post" action="<?php echo site_url('mcp-settings/revoke-token'); ?>" class="d-inline" onsubmit="return confirm('Revoke this token? Clients using it are refused at once.');">
                  <input type="hidden" name="<?php echo $this->security->get_csrf_token_name(); ?>" value="<?php echo $this->security->get_csrf_hash(); ?>">
                  <input type="hidden" name="scope" value="<?php echo esc_view($scope); ?>">
                  <button type="submit" class="btn btn-sm btn-outline-danger">Revoke</button>
                </form>
                <?php endif; ?>
              <?php else: ?>
                <span class="small text-muted">Super Admin only</span>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div class="small text-muted mt-2">Only a fingerprint (id) is stored. A lost token cannot be shown again; create a new one.</div>
  </div>
</div>

<div class="card shadow-sm mb-3">
  <div class="card-header fw-semibold">Options</div>
  <div class="card-body">
    <form method="post" action="<?php echo site_url('mcp-settings/save-options'); ?>" class="row g-3 align-items-end">
      <input type="hidden" name="<?php echo $this->security->get_csrf_token_name(); ?>" value="<?php echo $this->security->get_csrf_hash(); ?>">
      <div class="col-md-4">
        <label class="form-label">Service user id</label>
        <input type="number" min="0" class="form-control" name="actor_user_id" value="<?php echo (int) $actor_user_id; ?>" <?php echo $is_super_admin ? '' : 'disabled'; ?>>
        <div class="form-text">Shown as creator of records made by MCP. 0 = first active Super Admin.</div>
      </div>
      <div class="col-md-4">
        <label class="form-label">Keep audit log (days)</label>
        <input type="number" min="1" max="3650" class="form-control" name="retention_days" value="<?php echo (int) $retention_days; ?>" <?php echo $is_super_admin ? '' : 'disabled'; ?>>
      </div>
      <div class="col-md-6">
        <label class="form-label">Public address (https)</label>
        <input type="text" class="form-control" name="public_url" placeholder="https://office.example.com/" value="<?php echo esc_view($public_url); ?>" <?php echo $is_super_admin ? '' : 'disabled'; ?>>
        <div class="form-text">Used in OAuth links. Set it on the live server so a forged Host header cannot change them. Empty = automatic.</div>
      </div>
      <div class="col-md-6">
        <label class="form-label">Allowed connector hosts</label>
        <input type="text" class="form-control" name="redirect_hosts" value="<?php echo esc_view($redirect_hosts); ?>" <?php echo $is_super_admin ? '' : 'disabled'; ?>>
        <div class="form-text">Only these hosts may receive login codes (default claude.ai, claude.com).</div>
      </div>
      <div class="col-md-4">
        <?php if ($is_super_admin): ?><button type="submit" class="btn btn-primary">Save</button><?php endif; ?>
      </div>
    </form>
  </div>
</div>

<div class="card shadow-sm">
  <div class="card-header fw-semibold">Audit log (latest 200)</div>
  <div class="card-body">
    <form method="get" action="<?php echo site_url('mcp-settings'); ?>" class="row g-2 mb-3">
      <div class="col-md-3">
        <select name="module" class="form-select form-select-sm">
          <option value="">All modules</option>
          <?php foreach ($modules as $m): ?>
            <option value="<?php echo esc_view($m); ?>" <?php echo $filter_module === $m ? 'selected' : ''; ?>><?php echo esc_view($m); ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-2">
        <select name="result" class="form-select form-select-sm">
          <option value="">Any result</option>
          <option value="ok" <?php echo $filter_result === 'ok' ? 'selected' : ''; ?>>Success</option>
          <option value="failed" <?php echo $filter_result === 'failed' ? 'selected' : ''; ?>>Failed</option>
        </select>
      </div>
      <div class="col-md-3"><input type="text" name="ip" class="form-control form-control-sm" placeholder="IP address" value="<?php echo esc_view($filter_ip); ?>"></div>
      <div class="col-md-4"><button class="btn btn-sm btn-outline-primary" type="submit">Filter</button> <a class="btn btn-sm btn-light border" href="<?php echo site_url('mcp-settings'); ?>">Reset</a></div>
    </form>
    <div class="table-responsive">
      <table class="table table-sm table-hover align-middle" style="font-size:0.85rem;">
        <thead><tr><th>Time</th><th>IP</th><th>Token</th><th>Tool / method</th><th>Record</th><th>Result</th><th>Message</th><th>Sent</th><th class="text-end">ms</th></tr></thead>
        <tbody>
        <?php if (empty($rows)): ?>
          <tr><td colspan="9" class="text-center text-muted py-4">No log rows.</td></tr>
        <?php endif; ?>
        <?php foreach ($rows as $r): ?>
          <tr>
            <td class="text-nowrap"><?php echo esc_view($r->created_at); ?></td>
            <td class="font-monospace"><?php echo esc_view($r->ip_address); ?></td>
            <td><?php echo esc_view($r->token_scope); ?> <span class="font-monospace text-muted"><?php echo esc_view($r->token_id); ?></span></td>
            <td><?php echo esc_view($r->tool !== null && $r->tool !== '' ? $r->tool : $r->rpc_method); ?></td>
            <td><?php echo $r->record_id !== null ? (int) $r->record_id : ''; ?></td>
            <td><?php echo (int) $r->success === 1 ? '<span class="badge text-bg-success">OK</span>' : '<span class="badge text-bg-danger">' . (int) $r->http_status . ' Failed</span>'; ?></td>
            <td><?php echo esc_view($r->message); ?></td>
            <td class="small text-muted" style="max-width:220px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;" title="<?php echo esc_view($r->arguments); ?>"><?php echo esc_view($r->arguments); ?></td>
            <td class="text-end"><?php echo (int) $r->duration_ms; ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<?php $this->load->view('partials/footer'); ?>
