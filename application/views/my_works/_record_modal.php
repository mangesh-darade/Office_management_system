<?php
// Second Brain: a row / record click opens the record in this popup (no iframe, no redirect).
?>
<div class="modal fade" id="omsRecordModal" tabindex="-1" data-bs-focus="false" aria-labelledby="omsRecordModalTitle" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-scrollable modal-fullscreen-lg-down">
    <div class="modal-content">
      <div class="modal-header py-2 px-3">
        <h6 class="modal-title" id="omsRecordModalTitle">Details</h6>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body bg-light p-3" id="omsRecordBody"></div>
    </div>
  </div>
</div>
<style>
/* No transform, so the record's own popups (history, logo) are not trapped inside this one. */
#omsRecordModal > .modal-dialog { transform: none !important; }
#unifiedDashboardContent tbody tr, #unifiedDashboardContent [data-href] { cursor: pointer; }
</style>
<script>
(function () {
  var content = document.getElementById('unifiedDashboardContent');
  var modalEl = document.getElementById('omsRecordModal');
  var body = document.getElementById('omsRecordBody');
  if (!content || !modalEl || !body) { return; }

  var dirty = false;
  var loadedScripts = {};
  var recordPath = /\/(tasks|tasks\/view|projects|projects\/show|my-works|requirements\/view|defects\/view|clients\/view|releases\/view)\/\d+\/?$/i;

  var recordDelete = /\/((tasks|projects|my-works)\/\d+\/delete|(clients|requirements|defects|releases)\/delete\/\d+)\/?$/i;

  function recordUrl(href) {
    if (!href || href.charAt(0) === '#') { return ''; }
    try {
      var url = new URL(href, window.location.href);
      if (url.origin !== window.location.origin || !recordPath.test(url.pathname)) { return ''; }
      return url.pathname + url.search;
    } catch (e) {
      return '';
    }
  }

  function showError() {
    body.innerHTML = '<div class="alert alert-danger m-2">Could not open this record.</div>';
  }

  // Library scripts are loaded once, before the record's own inline scripts run.
  function loadScripts(list, done) {
    if (!list.length) { done(); return; }
    var src = list.shift();
    if (loadedScripts[src] || document.querySelector('script[src="' + src + '"]')) { loadScripts(list, done); return; }
    var tag = document.createElement('script');
    tag.src = src;
    tag.onload = function () { loadedScripts[src] = true; loadScripts(list, done); };
    tag.onerror = function () { loadScripts(list, done); };
    document.body.appendChild(tag);
  }

  // Record pages wait for DOMContentLoaded, which has already fired here: run those callbacks now.
  function insert(html) {
    var ready = [];
    var original = document.addEventListener;
    document.addEventListener = function (type, fn, opts) {
      if (type === 'DOMContentLoaded') { ready.push(fn); return; }
      original.call(document, type, fn, opts);
    };
    try {
      $(body).html(html);
    } finally {
      document.addEventListener = original;
    }
    ready.forEach(function (fn) { fn(); });
    if (window.mwInitMediaPreview) { window.mwInitMediaPreview(); }
  }

  function cleanUp() {
    if (window.tinymce) { window.tinymce.remove('#omsRecordBody textarea'); }
    body.querySelectorAll('.modal').forEach(function (el) {
      var inner = bootstrap.Modal.getInstance(el);
      if (inner) { inner.dispose(); }
    });
    document.body.classList.remove('defect-view-active');
  }

  function load(url) {
    window.omsRecordUrl = url;
    cleanUp();
    body.innerHTML = '<div class="text-center py-5"><div class="spinner-border text-primary" role="status"></div></div>';
    var embedUrl = new URL(url, window.location.origin);
    embedUrl.searchParams.set('embed', '1');
    fetch(embedUrl.toString(), { credentials: 'same-origin' })
      .then(function (res) {
        if (!res.ok) { throw new Error('load'); }
        return res.text();
      })
      .then(function (html) {
        if (window.omsRecordUrl !== url) { return; }
        // A full layout here means a redirect (no access / not found), not the record.
        if (html.indexOf('id="appSidebar"') >= 0 || html.indexOf('id="sidebarShell"') >= 0) { showError(); return; }
        var scripts = [];
        html = html.replace(/<script[^>]*\ssrc="([^"]+)"[^>]*>\s*<\/script>/gi, function (tag, src) {
          scripts.push(src);
          return '';
        });
        loadScripts(scripts, function () {
          if (window.omsRecordUrl === url) { insert(html); }
        });
      })
      .catch(showError);
  }

  window.omsRecordOpen = function (url) {
    bootstrap.Modal.getOrCreateInstance(modalEl).show();
    load(url);
  };
  window.omsRecordReload = function () {
    dirty = true;
    load(window.omsRecordUrl);
  };

  function openFromClick(e, url) {
    e.preventDefault();
    e.stopImmediatePropagation();
    window.omsRecordOpen(url);
  }

  // Registered before the tab link handler, so record clicks never leave Second Brain.
  content.addEventListener('click', function (e) {
    if (e.defaultPrevented || e.button !== 0 || e.ctrlKey || e.metaKey || e.shiftKey) { return; }
    var anchor = e.target.closest('a');
    if (anchor) {
      var linkUrl = anchor.getAttribute('target') === '_blank' ? '' : recordUrl(anchor.getAttribute('href'));
      if (linkUrl) { openFromClick(e, linkUrl); }
      return;
    }
    if (e.target.closest('button, input, label, select, textarea')) { return; }
    var row = e.target.closest('[data-href], tbody tr, li');
    if (!row || String(window.getSelection()) !== '') { return; }
    // A row being edited inline stays put.
    if (row.querySelector('input[type="text"], textarea')) { return; }
    var url = recordUrl(row.getAttribute('data-href'));
    if (!url) {
      var links = Array.prototype.filter.call(row.querySelectorAll('a[href]'), function (a) {
        return recordUrl(a.getAttribute('href')) !== '';
      });
      var own = links.filter(function (a) { return a.getAttribute('href').indexOf('/projects/') < 0; });
      if (own.length || links.length) { url = recordUrl((own[0] || links[0]).getAttribute('href')); }
    }
    if (url) { openFromClick(e, url); }
  }, true);

  // Inside the popup: Back closes it, links to other records open here too.
  body.addEventListener('click', function (e) {
    var anchor = e.target.closest('a');
    if (!anchor || e.ctrlKey || e.metaKey || e.shiftKey) { return; }
    if (anchor.matches('.defect-view-back, .project-detail-back, .client-detail-back, .mw-back-btn')) {
      e.preventDefault();
      e.stopPropagation();
      bootstrap.Modal.getOrCreateInstance(modalEl).hide();
      return;
    }
    var url = anchor.getAttribute('target') === '_blank' ? '' : recordUrl(anchor.getAttribute('href'));
    if (url) {
      e.preventDefault();
      load(url);
    }
  });

  body.addEventListener('change', function () { dirty = true; });
  body.addEventListener('submit', function () { dirty = true; }, true);

  // Forms the record page does not post by itself are posted in the background.
  window.addEventListener('submit', function (e) {
    var form = e.target;
    if (e.defaultPrevented || !body.contains(form)) { return; }
    var action = form.getAttribute('action') || window.omsRecordUrl;
    if ((form.getAttribute('method') || 'get').toLowerCase() !== 'post') {
      // Filter forms reload the popup instead of the whole page.
      if (recordUrl(action)) {
        e.preventDefault();
        var filterUrl = new URL(action, window.location.href);
        new FormData(form).forEach(function (value, key) { filterUrl.searchParams.set(key, value); });
        load(filterUrl.pathname + filterUrl.search);
      }
      return;
    }
    e.preventDefault();
    var btn = e.submitter;
    var data = new FormData(form);
    if (btn && btn.name) { data.append(btn.name, btn.value); }
    if (btn) { btn.disabled = true; }
    fetch(action, { method: 'POST', body: data, credentials: 'same-origin' })
      .then(function (res) {
        if (!res.ok) { throw new Error('save'); }
        return res.text().then(function (html) {
          // The server reports a rejected save as a message on the page it redirects to.
          var error = new DOMParser().parseFromString(html, 'text/html').querySelector('.alert-danger');
          if (error) { window.alert(error.textContent.trim()); }
          if (!error && recordDelete.test(new URL(action, window.location.href).pathname)) {
            bootstrap.Modal.getOrCreateInstance(modalEl).hide();
            return;
          }
          load(window.omsRecordUrl);
        });
      })
      .catch(function () {
        if (btn) { btn.disabled = false; }
        window.alert('Could not save. Please try again.');
      });
  });

  modalEl.addEventListener('hidden.bs.modal', function (e) {
    if (e.target !== modalEl) { return; }
    cleanUp();
    body.innerHTML = '';
    window.omsRecordUrl = '';
    if (!dirty) { return; }
    dirty = false;
    var tab = document.querySelector('#unifiedDashboardTabs button.active');
    if (tab) {
      tab.setAttribute('data-force-reload', '1');
      tab.click();
    }
  });
})();
</script>
