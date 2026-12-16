<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex">
  <title>Connect app</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<div class="container py-5" style="max-width:520px;">
  <div class="card shadow-sm">
    <div class="card-body p-4">
      <?php if (isset($error_message)): ?>
        <h1 class="h5 text-danger mb-3">Cannot connect</h1>
        <p class="mb-0"><?php echo esc_view($error_message); ?></p>
      <?php else: ?>
        <h1 class="h5 mb-3">Allow this app to use the Master MCP?</h1>
        <p class="mb-1"><strong><?php echo esc_view($client_name); ?></strong> wants to connect to the Office Management System as <strong><?php echo esc_view($user_name); ?></strong>.</p>
        <p class="small text-muted mb-1">It will return to <code class="text-break"><?php echo esc_view($redirect_uri); ?></code></p>
        <p class="small text-muted">App id <code><?php echo esc_view($client_id); ?></code>. Only continue if you started this connection and recognise the address.</p>
        <ul class="mb-3">
          <?php if (in_array('mcp:read', $granted, true)): ?><li>Read master data, people and project work</li><?php endif; ?>
          <?php if (in_array('mcp:write', $granted, true)): ?><li class="text-danger">Add, change, soft delete and restore records</li><?php endif; ?>
        </ul>
        <?php if (!empty($downgraded)): ?>
          <div class="alert alert-warning small">Write access was asked for, but only a Super Admin can give it. This connection will be read only.</div>
        <?php endif; ?>
        <form method="post" action="<?php echo site_url('oauth/authorize'); ?>" class="d-flex gap-2">
          <input type="hidden" name="<?php echo $this->security->get_csrf_token_name(); ?>" value="<?php echo $this->security->get_csrf_hash(); ?>">
          <input type="hidden" name="nonce" value="<?php echo esc_view($nonce); ?>">
          <button type="submit" name="decision" value="allow" class="btn btn-primary">Allow</button>
          <button type="submit" name="decision" value="deny" class="btn btn-outline-secondary">Cancel</button>
        </form>
        <p class="small text-muted mt-3 mb-0">You can remove this connection later in Settings &rarr; Master MCP.</p>
      <?php endif; ?>
    </div>
  </div>
</div>
</body>
</html>
