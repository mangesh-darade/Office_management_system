<?php defined('BASEPATH') OR exit('No direct script access allowed'); ?>
<div class="modal fade" id="mwNewWorkModal" tabindex="-1" aria-labelledby="mwNewWorkTitle" aria-hidden="true" data-bs-focus="false">
  <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable mw-new-dialog">
    <div class="modal-content oms-form-compact mw-form-page mw-form-create-page">
      <div class="modal-header py-3 px-4">
        <h5 class="modal-title h6 mb-0 fw-semibold" id="mwNewWorkTitle">New work item</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body p-0">
        <?php $this->load->view('my_works/_new_form', array('item' => null, 'in_popup' => true)); ?>
      </div>
    </div>
  </div>
</div>
<style>
.mw-new-dialog { max-width: 560px; }
.mw-new-dialog .modal-content.mw-form-page { padding: 0; }
.select2-container--open { z-index: 1060; }
body.modal-open .ai-float-btn { display: none !important; }
</style>
<?php $this->load->view('my_works/_media_preview_modal'); ?>
<?php $this->load->view('my_works/_media_preview_scripts'); ?>
<?php
$this->load->view('partials/oms_select2_multi', array(
    'oms_select2_selectors' => array('#mw-form-created-for'),
    'oms_select2_placeholder' => 'Select assignee(s)…',
));
?>
