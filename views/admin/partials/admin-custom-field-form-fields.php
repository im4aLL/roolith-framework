<?php if (isset($customFields) && is_array($customFields) && count($customFields) > 0) : ?>
    <?php foreach ($customFields as $customField) : ?>

    <?php
    $fieldKey = $customField->field_key;
    $fieldName = "custom_field_" . $fieldKey;
    $fieldType = $customField->field_type;
    $fieldLabel = $customField->label;
    $fieldInstruction = $customField->instructions;
    $fieldValueRow = isset($customFieldValues) && is_array($customFieldValues)
        ? ($customFieldValues[(int) $customField->id] ?? null)
        : null;
    $fieldValue = is_object($fieldValueRow) ? $fieldValueRow->field_value : null;
    ?>

    <div class="form-field<?= $fieldType == 'rich-text' ? ' form-field--editor' : '' ?>">
        <?php if ($fieldType == 'text') : ?>
        <label for="<?= $fieldKey ?>" class="form-label"><?= $fieldLabel ?></label>
        <input type="text" name="<?= $fieldName ?>" id="<?= $fieldKey ?>" class="form-input" value="<?= $fieldValue ?? '' ?>">
        <?php elseif ($fieldType == 'textarea') : ?>
        <label for="<?= $fieldKey ?>" class="form-label"><?= $fieldLabel ?></label>
        <textarea name="<?= $fieldName ?>" id="<?= $fieldKey ?>" class="form-input form--textarea" rows="8"><?= $fieldValue ?? '' ?></textarea>
        <?php elseif ($fieldType == 'rich-text') : ?>
        <label class="form-label"><?= $fieldLabel ?></label>
        <div class="form__editor"></div>
        <div class="form__editor-value" data-input-name="<?= $fieldName ?>" style="display: none;"><?= $fieldValue ?? '' ?></div>
        <?php elseif ($fieldType == 'image') : ?>
        <label for="<?= $fieldKey ?>" class="form-label"><?= $fieldLabel ?></label>
        <?php if ($fieldValue !== null && trim($fieldValue) !== '') : ?>
        <ul class="form__image-list">
            <li class="form__image-item">
                <?php $imageUrl = getModuleImageUrl($fieldValue); ?>
                <a href="<?= $imageUrl ?>" target="_blank">
                    <img src="<?= $imageUrl ?>" alt="<?= $fieldLabel ?>" class="form__image">
                </a>
            </li>
        </ul>
        <?php endif; ?>
        <input type="file" name="<?= $fieldName ?>" id="<?= $fieldKey ?>" class="form-file" accept="<?= $acceptedImages ?>" />
        <?php elseif ($fieldType == 'image-multiple') : ?>
        <label for="<?= $fieldKey ?>" class="form-label"><?= $fieldLabel ?></label>
        <?php if ($fieldValue !== null && trim($fieldValue) !== '') : ?>
            <?php $multiImages = json_decode($fieldValue, true); ?>
            <?php if (is_array($multiImages) && count($multiImages) > 0) : ?>
            <ul class="form__image-list">
                <?php foreach ($multiImages as $singleImage) : ?>
                <li class="form__image-item">
                    <?php $imageUrl = getModuleImageUrl($singleImage); ?>
                    <a href="<?= $imageUrl ?>" target="_blank">
                        <img src="<?= $imageUrl ?>" alt="<?= $fieldLabel ?>" class="form__image">
                    </a>
                </li>
                <?php endforeach; ?>
            </ul>
            <?php endif; ?>
        <?php endif; ?>
        <input type="file" name="<?= $fieldName ?>[]" id="<?= $fieldKey ?>" class="form-file" accept="<?= $acceptedImages ?>" multiple>
        <?php elseif ($fieldType == 'file') : ?>
        <label for="<?= $fieldKey ?>" class="form-label"><?= $fieldLabel ?></label>
        <?php if ($fieldValue !== null && trim($fieldValue) !== '') : ?>
        <ul class="form__file-list">
            <li class="form__file-item">
                <?php $fileUrl = getModuleImageUrl($fieldValue); ?>
                <a href="<?= $fileUrl ?>" target="_blank">
                    <?= $fieldValue ?>
                </a>
            </li>
        </ul>
        <?php endif; ?>
        <input type="file" name="<?= $fieldName ?>" id="<?= $fieldKey ?>" class="form-file" accept="<?= $acceptedFiles ?>">
        <?php elseif ($fieldType == 'file-multiple') : ?>
        <label for="<?= $fieldKey ?>" class="form-label"><?= $fieldLabel ?></label>
        <?php if ($fieldValue !== null && trim($fieldValue) !== '') : ?>
            <?php $multiFiles = json_decode($fieldValue, true); ?>
            <?php if (is_array($multiFiles) && count($multiFiles) > 0) : ?>
            <ul class="form__file-list">
                <?php foreach ($multiFiles as $singleFile) : ?>
                <li class="form__file-item">
                    <?php $singleFileUrl = getModuleImageUrl($singleFile); ?>
                    <a href="<?= $singleFileUrl ?>" target="_blank">
                        <?= $singleFile ?>
                    </a>
                </li>
                <?php endforeach; ?>
            </ul>
            <?php endif; ?>
        <?php endif; ?>
        <input type="file" name="<?= $fieldName ?>[]" id="<?= $fieldKey ?>" class="form-file" accept="<?= $acceptedFiles ?>" multiple>
        <?php endif; ?>

        <?php if (trim((string) $fieldInstruction) !== "") : ?>
        <small class="form-text"><?= $fieldInstruction ?></small>
        <?php endif; ?>
    </div>

    <?php endforeach; ?>
<?php endif; ?>
