<?php $this->inject('admin/partials/admin-header') ?>

<!-- main -->
<main class="layout<?= getUiStateByKey('compact') == 'compact' ? ' layout-compact' : null ?>" id="js-layout">
    <?php $this->inject('admin/partials/admin-layout-header-n-primary') ?>

    <!-- right -->
    <div class="layout-secondary">
        <!-- breadcrumb -->
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="<?= route('admin.home') ?>">Dashboard</a></li>
            <li class="breadcrumb-item"><a href="<?= route('admin.custom-fields.index') ?>">Custom Fields</a></li>
            <li class="breadcrumb-item active"><?= $customField->label ?></li>
        </ol>
        <!-- breadcrumb -->

        <!-- content -->
        <?php
            $this->inject('admin/custom-field/admin-custom-field-form', [
                'form_action_url' => route('admin.custom-fields._update', ['param' => $customField->id]),
                'form_action_url_method' => 'post',
                'form_button_text' => 'Save changes',
                'form_header' => 'Edit custom field - ' . $customField->label,
                'form_data' => $customField,
            ]);
        ?>
        <!-- content -->
    </div>
    <!-- right -->
</main>
<!-- main -->

<?php $this->inject('admin/partials/admin-footer') ?>
