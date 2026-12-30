// Loaded from partials/footer.php, embed pages included.
if (!window.omsPost) {
// Attachment inputs: each "Choose files" adds to the files already picked, with a remove button per file.
// Second Brain (.mw-attachment-input) has its own file list.
(function(){
  function setFiles(input, files){
    var dt = new DataTransfer();
    files.forEach(function(file){ dt.items.add(file); });
    input.files = dt.files;
    input._omsFiles = files;
  }

  function showList(input){
    var list = input._omsList;
    if (!list) {
      list = document.createElement('ul');
      list.className = 'list-unstyled small mb-0 mt-1';
      input.parentNode.insertBefore(list, input.nextSibling);
      input._omsList = list;
    }
    list.innerHTML = '';
    input._omsFiles.forEach(function(file, index){
      var li = document.createElement('li');
      li.className = 'd-flex align-items-center gap-2';
      var name = document.createElement('span');
      name.className = 'text-truncate';
      name.textContent = file.name;
      var btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'btn btn-sm btn-link text-danger p-0';
      btn.title = 'Remove';
      btn.innerHTML = '<i class="bi bi-x-lg"></i>';
      btn.addEventListener('click', function(e){
        e.preventDefault();
        var files = input._omsFiles.slice();
        files.splice(index, 1);
        setFiles(input, files);
        showList(input);
        input.dispatchEvent(new Event('change'));
      });
      li.appendChild(name);
      li.appendChild(btn);
      list.appendChild(li);
    });
  }

  document.addEventListener('change', function(e){
    var input = e.target;
    if (!input.matches || !input.matches('input[type="file"][name="attachments[]"][multiple]')) { return; }
    if (input.classList.contains('mw-attachment-input') || typeof DataTransfer === 'undefined') { return; }
    var files = (input._omsFiles || []).slice();
    Array.prototype.forEach.call(input.files, function(file){
      var found = files.some(function(f){
        return f.name === file.name && f.size === file.size && f.lastModified === file.lastModified;
      });
      if (!found) { files.push(file); }
    });
    // History forms: the server takes 20 files and one request holds 100 MB.
    var total = files.reduce(function(sum, f){ return sum + f.size; }, 0);
    if (input.getAttribute('data-oms-bulk') && (files.length > 20 || total > 100 * 1024 * 1024)) {
      window.alert('You can attach up to 20 files, 100 MB in total.');
      files = input._omsFiles || [];
    }
    setFiles(input, files);
    showList(input);
  }, true);
})();

// Posts a history form in the background and resolves with the page HTML; shows the upload percentage.
window.omsPost = function(form){
  return new Promise(function(resolve, reject){
    var input = form.querySelector('input[type="file"]');
    var total = 0;
    if (input && input.files) {
      Array.prototype.forEach.call(input.files, function(f){ total += f.size; });
    }
    var bar = null;
    var label = null;
    if (input && input.files && input.files.length) {
      var box = document.createElement('div');
      box.className = 'my-1';
      box.innerHTML = '<div class="progress"><div class="progress-bar" style="width:0%"></div></div><div class="small text-muted"></div>';
      form.appendChild(box);
      bar = box.querySelector('.progress-bar');
      label = box.querySelector('.text-muted');
      label.textContent = 'Uploading 0%';
    }
    var xhr = new XMLHttpRequest();
    xhr.open('POST', form.action, true);
    xhr.upload.addEventListener('progress', function(e){
      if (!bar || !e.lengthComputable) { return; }
      var pct = Math.round((e.loaded / e.total) * 100);
      bar.style.width = pct + '%';
      var mb = (total / 1048576).toFixed(1);
      label.textContent = pct < 100 ? 'Uploading ' + pct + '% of ' + mb + ' MB' : 'Uploaded 100% - saving...';
    });
    xhr.onload = function(){
      if (xhr.status >= 400 && bar) {
        window.alert('Upload failed (HTTP ' + xhr.status + '). Try fewer or smaller files.');
      }
      resolve(xhr.responseText);
    };
    xhr.onerror = function(){
      if (bar) { window.alert('Upload failed. Check the connection and try again.'); }
      reject(new Error('network'));
    };
    xhr.send(new FormData(form));
  });
};
}
