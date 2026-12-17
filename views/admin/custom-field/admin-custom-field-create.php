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
            <li class="breadcrumb-item active">Add new</li>
        </ol>
        <!-- breadcrumb -->

        <!-- content -->
        <?php
            $this->inject('admin/custom-field/admin-custom-field-form', [
                'form_action_url' => route('admin.custom-fields.store'),
                'form_action_url_method' => 'post',
                'form_button_text' => 'Save',
                'form_header' => 'Add new custom field',
                'form_data' => null,
            ]);
        ?>
        <!-- content -->
    </div>
    <!-- right -->
</main>
<!-- main -->

<?php $this->inject('admin/partials/admin-footer') ?>
