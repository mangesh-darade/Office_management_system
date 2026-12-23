<?php
  $this->load->view('partials/header', array('title' => 'New Work Item', 'extra_css' => array('assets/css/my-works.css')));
?>

<div class="oms-form-compact">
<div class="container-fluid py-2 mw-form-page mw-form-create-page">

  <?php if ($this->session->flashdata('error')): ?>
    <div class="alert alert-danger py-2"><?php echo esc_view((string) $this->session->flashdata('error'), ENT_QUOTES, 'UTF-8'); ?></div>
  <?php endif; ?>

  <?php if (!empty($scope) && !empty($scope['message'])): ?>
    <?php $this->load->view('my_works/_scope_banner', array('scope' => $scope)); ?>
  <?php endif; ?>

  <div class="card shadow-sm border-0 mw-new-card">
    <div class="card-header bg-white py-3 px-4 d-flex align-items-center gap-2">
      <?php $this->load->view('my_works/_back_btn', array('back_url' => site_url('my-works'))); ?>
      <h1 class="h6 mb-0 fw-semibold">New work item</h1>
    </div>
    <?php $this->load->view('my_works/_new_form'); ?>
  </div>
</div>
<style>.mw-new-card { max-width: 560px; margin: 0 auto; }</style>

<?php $this->load->view('my_works/_media_preview_modal'); ?>
<?php $this->load->view('my_works/_media_preview_scripts'); ?>
</div>
<?php $this->load->view('partials/footer'); ?>
<?php
  $this->load->view('partials/oms_select2_multi', array(
    'oms_select2_selectors' => array('#mw-form-created-for'),
    'oms_select2_placeholder' => 'Select assignee(s)…',
  ));
?>
