<!-- block header container -->
<div class="block-header-container">
    <div class="block-header-primary">
        <h5 class="block-header-title"><?= $form_header ?></h5>
    </div>

    <?php if ($form_data) : ?>
        <div class="block-header-secondary">
            <button data-url="<?= route('admin.custom-fields.destroy', ['param' => $form_data->id]) ?>" class="button button-danger button-text" id="delete-button">Delete permanently</button>
        </div>
    <?php endif; ?>
</div>
<!-- block header container -->

<div class="spacer-20"></div>

<form action="<?= $form_action_url ?>" method="<?= $form_action_url_method ?>" class="form">
    <?= csrf_field() ?>
    <?php if (isset($error_message)) : ?>
        <div class="message message-danger"><?= $error_message ?></div>
    <?php endif; ?>

    <?php
        $selectedEntityType = !is_null($form_data) ? $form_data->entity_type : 'page';
        $selectedFieldType = !is_null($form_data) ? $form_data->field_type : 'text';
    ?>

    <div class="form-field">
        <label class="form-label" for="entity_type">For</label>
        <select class="form-select" id="entity_type" name="entity_type">
            <option value="page" <?= $selectedEntityType == 'page' ? 'selected' : '' ?>>Page</option>
            <option value="category" <?= $selectedEntityType == 'category' ? 'selected' : '' ?>>Category</option>
        </select>
    </div>

    <div class="form-field">
        <label class="form-label" for="field_type">Field Type</label>
        <select name="field_type" id="field_type" class="form-select">
            <option value="">Select field type</option>
            <option value="text" <?= $selectedFieldType == 'text' ? 'selected' : '' ?>>Text</option>
            <option value="textarea" <?= $selectedFieldType == 'textarea' ? 'selected' : '' ?>>Textarea</option>
            <option value="rich-text" <?= $selectedFieldType == 'rich-text' ? 'selected' : '' ?>>Rich text editor</option>
            <option value="image" <?= $selectedFieldType == 'image' ? 'selected' : '' ?>>Image upload</option>
            <option value="image-multiple" <?= $selectedFieldType == 'image-multiple' ? 'selected' : '' ?>>Multiple image upload</option>
            <option value="file" <?= $selectedFieldType == 'file' ? 'selected' : '' ?>>File upload</option>
            <option value="file-multiple" <?= $selectedFieldType == 'file-multiple' ? 'selected' : '' ?>>Multiple file upload</option>
        </select>
    </div>

    <div class="form-field">
        <label class="form-label" for="label">Field Label</label>
        <input type="text" name="label" id="label" class="form-input" value="<?= formValue($form_data, 'label') ?>">
    </div>

    <div class="form-field">
        <label class="form-label" for="instructions">Field instructions</label>
        <input type="text" name="instructions" id="instructions" class="form-input" value="<?= formValue($form_data, 'instructions') ?>">
    </div>

    <div class="form-field">
        <label class="form-label" for="field_key">Field Key</label>
        <input type="text" name="field_key" id="field_key" class="form-input" value="<?= formValue($form_data, 'field_key') ?>">
    </div>

    <div class="form-field">
        <div class="button-bundle">
            <button class="button" type="submit"><?= $form_button_text ?></button>
            <div id="error-container" class="form__general-error"></div>
        </div>
    </div>

</form>

<script nonce="<?= cspNonce() ?>">
    function autoGenerateFieldKey() {
        const $labelInput = $('#label');
        const $fieldKeyInput = $('#field_key');

        $labelInput.on('blur', () => {
            if ($fieldKeyInput.val().trim() !== '') {
                return;
            }

            const label = $labelInput.val();
            const fieldKey = label.toLowerCase().replace(/[^a-z0-9]/g, '_');
            $fieldKeyInput.val(fieldKey);
        });
    }

    document.addEventListener('DOMContentLoaded', () => {
        autoGenerateFieldKey();
    });
</script>
