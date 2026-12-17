<?php

namespace App\Controllers\Admin;

use App\Controllers\Admin\Traits\AdminFilterTrait;
use App\Core\ApiResponseTransformer;
use App\Core\Exceptions\Exception;
use App\Core\Interfaces\FileInterface;
use App\Core\LazyLoad;
use App\Core\Request;
use App\Core\Rules;
use App\Core\Validator;
use App\Models\Admin\AdminCategory;
use App\Models\Admin\AdminCustomField;
use App\Models\Admin\AdminCustomFieldValue;
use App\Models\Admin\AdminModule;
use App\Models\Admin\AdminPage;
use App\Models\Admin\AdminPageCategory;
use App\Models\Admin\AdminPageModule;
use App\Models\Admin\AdminUser;
use App\Utils\Util;

class AdminPageController extends AdminBaseController
{
    use AdminFilterTrait;

    private string $_uploadDir = APP_ADMIN_FILE_MANAGER_MODULE_DATA_DIR;

    /**
     * @var array<int, string>
     */
    private array $_acceptedImages = APP_ADMIN_ALLOWED_IMAGE_TYPES;

    /**
     * @var array<int, string>
     */
    private array $_acceptedFiles = APP_ADMIN_ALLOWED_FILE_TYPES;

    /**
     * Show a list of pages with pagination
     *
     * @return string|bool
     */
    public function index(): string|bool
    {
        [
            'selectArray' => $selectArray,
            'filterUrlString' => $filterUrlString,
            'filterInput' => $filterInput,
            'whereConditions' => $whereConditions,
        ] = $this->filterData();

        $total = AdminPage::orm()->select($selectArray)->count();

        $queryString = 'SELECT * FROM ' . AdminPage::tableName() . ' ORDER by id DESC';
        if ($filterInput) {
            $queryString = 'SELECT * FROM ' . AdminPage::tableName() . ' WHERE ' . implode(' AND ', $whereConditions) . ' ORDER by id DESC';
        }

        $pagination = AdminPage::raw()->query($queryString)->paginate([
            'perPage' => APP_ADMIN_PAGINATION_PER_PAGE,
            'total' => $total,
            'pageUrl' => route('admin.pages.index') . ($filterUrlString ? "?$filterUrlString" : "")
        ]);
        $paginationData = $pagination->getDetails();

        $lazyLoad = new LazyLoad($paginationData->data, ['add_array' => true]);
        $lazyLoad->with(AdminUser::class, 'user_id')->with(AdminPageCategory::class, 'id', 'page_id')->with(AdminPageModule::class, 'id', 'page_id')->get();

        $this->_attachCategoryNames($paginationData->data);

        $data = [
            'title' => 'Pages',
            'pages' => $paginationData,
            'pageNumbers' => $pagination->pageNumbers(),
            'total' => $total,
            'filterInput' => $filterInput,
        ];

        return $this->view('admin/page/admin-page', $data);
    }

    /**
     * Show add a new page form
     *
     * @return bool|string
     */
    public function create(): bool|string
    {
        $categories = AdminCategory::all();
        $modules = AdminModule::all();
        $customFields = AdminCustomField::allPageFields();

        $data = [
            'title' => 'Create Page',
            'loadEditor' => true,
            'categories' => $categories,
            'modules' => $modules,
            'customFields' => $customFields,
            'acceptedImages' => $this->_getExtensionString($this->_acceptedImages),
            'acceptedFiles' => $this->_getExtensionString($this->_acceptedFiles),
        ];

        return $this->view('admin/page/admin-page-create', $data);
    }

    /**
     * Save new page
     *
     * @return array{status: string, payload: mixed, message: string}
     */
    public function store(): array
    {
        $formData = Request::only(['title', 'type', 'status', 'body', 'category_id', 'module_id']);

        $validator = new Validator();
        $validator->check($formData, [
            'title' => Rules::set()->isRequired(),
            'type' => Rules::set()->isRequired(),
            'status' => Rules::set()->isRequired(),
            'body' => Rules::set()->isRequired(),
            'category_id' => Rules::set()->isArray(),
        ]);

        if ($validator->fails()) {
            return ApiResponseTransformer::error($validator->errors());
        }

        $formData['slug'] = Util::slug($formData['title']);
        $formData['user_id'] = AdminUser::getUserId();
        $formData['body'] = Request::unsafeInput('body');
        $categoryIds = $formData['category_id'];
        unset($formData['category_id']);
        $moduleIds = $formData['module_id'];
        unset($formData['module_id']);

        $insert = AdminPage::orm()->insert($formData, ['slug']);
        if ($insert->success()) {
            $pageId = $insert->insertedId();
            $this->_addCategoryToPage($categoryIds, $pageId);
            $this->_addModuleToPage($moduleIds, $pageId);
            $this->_addCustomFieldValuesToPage($pageId);

            return ApiResponseTransformer::success(['redirect' => route('admin.pages.index')]);
        } elseif ($insert->isDuplicate()) {
            return ApiResponseTransformer::error(null, 'Oops! Looks like that page name is already taken—just like all the good usernames on the internet.');
        }

        return ApiResponseTransformer::error(null, 'Uh-oh! Our page-maker just took a coffee break. Try again in a bit.');
    }

    /**
     * @throws Exception
     *
     * @param int|string $id
     * @return int
     */
    public function show(int|string $id): int
    {
        throw new Exception("Nothing here for page id $id");
    }

    /**
     * Show an edit form for a page
     *
     * @param int|string $id
     * @return bool|string
     */
    public function edit(int|string $id): bool|string
    {
        $page = AdminPage::orm()->find($id);

        if (!is_object($page)) {
            throw new Exception("Page $id not found");
        }

        $pageCategories = AdminPageCategory::orm()->where('page_id', $id)->get();
        $page->category_ids = Util::pluck($pageCategories, 'category_id');
        $page->modules = AdminPageModule::orm()->select([
            'orderBy' => 'position ASC',
        ])->where('page_id', $id)->get();

        $categories = AdminCategory::all();
        $modules = AdminModule::all();
        $customFields = AdminCustomField::allPageFields();
        $customFieldValues = AdminCustomFieldValue::getByEntity((int) $page->id, 'page');

        $data = [
            'title' => 'Edit Page - ' . $page->title,
            'page' => $page,
            'loadEditor' => true,
            'categories' => $categories,
            'modules' => $modules,
            'customFields' => $customFields,
            'customFieldValues' => $customFieldValues,
            'acceptedImages' => $this->_getExtensionString($this->_acceptedImages),
            'acceptedFiles' => $this->_getExtensionString($this->_acceptedFiles),
        ];

        return $this->view('admin/page/admin-page-edit', $data);
    }

    /**
     * Update a page
     *
     * @param int|string $id
     * @return array{status: string, payload: mixed, message: string}
     */
    public function update(int|string $id): array
    {
        $page = AdminPage::orm()->find($id);

        if (!is_object($page)) {
            return ApiResponseTransformer::error(null, 'Well, this is awkward. Looks like the page you\'re looking for went on a coffee break and forgot to tell anyone.');
        }

        $pageCategories = AdminPageCategory::orm()->where('page_id', $id)->get();
        $oldCategoryIds = Util::pluck($pageCategories, 'category_id');

        $pageModules = AdminPageModule::orm()->where('page_id', $id)->get();
        $oldModuleIds = Util::pluck($pageModules, 'module_id');

        $formData = Request::only(['title', 'type', 'status', 'body', 'category_id', 'slug', 'module_id']);

        $validator = new Validator();
        $validator->check($formData, [
            'title' => Rules::set()->isRequired(),
            'type' => Rules::set()->isRequired(),
            'status' => Rules::set()->isRequired(),
            'body' => Rules::set()->isRequired(),
            'category_id' => Rules::set()->isArray(),
            'slug' => Rules::set()->isRequired(),
            'module_id' => Rules::set()->isArray(),
        ]);

        if ($validator->fails()) {
            return ApiResponseTransformer::error($validator->errors());
        }

        $formData['body'] = Request::unsafeInput('body');
        $newCategoryIds = $formData['category_id'];
        unset($formData['category_id']);

        $newModuleIds = $formData['module_id'];
        $isModuleChanged = $this->_isModuleChanged($oldModuleIds, $newModuleIds);
        unset($formData['module_id']);

        $update = AdminPage::orm()->update($formData, ['id' => $page->id], ['slug']);

        if ($update->isDuplicate()) {
            return ApiResponseTransformer::error(null, 'Oops! That slug\'s taken. Try a new one!');
        }

        if ($update->success()) {
            $categoryChangeResult = Util::compareArrays($oldCategoryIds, $newCategoryIds);
            $this->_removeCategoryFromPage($categoryChangeResult['removed'], $page->id);
            $this->_addCategoryToPage($categoryChangeResult['added'], $page->id);

            if ($isModuleChanged) {
                $this->_updatePageModules($newModuleIds, $page->id);
            }

            $this->_updateCustomFieldValuesForPage((int) $page->id);

            return ApiResponseTransformer::success(['redirect' => route('admin.pages.edit', ['param' => $page->id])]);
        }

        return ApiResponseTransformer::error(null, 'We checked. It\'s perfect. Nothing to update here!');
    }

    /**
     * Delete a page
     *
     * @param int|string $id
     * @return array{status: string, payload: mixed, message: string}
     */
    public function destroy(int|string $id): array
    {
        $page = AdminPage::orm()->find($id);

        if (!is_object($page)) {
            return ApiResponseTransformer::error(null, 'Well, this is awkward. You\'re trying to delete a page that\'s already living its best ghost life.');
        }

        $pageCategories = AdminPageCategory::orm()->where('page_id', $id)->get();
        $categoryIds = Util::pluck($pageCategories, 'category_id');

        $this->_removeCategoryFromPage($categoryIds, $page->id);
        $this->_deleteAllPageModules($page->id);
        $this->_deleteAllPageCustomFieldValues((int) $page->id);
        $delete = AdminPage::orm()->delete(['id' => $id]);

        if (!$delete->success()) {
            return ApiResponseTransformer::error(null, 'Error! This item seems to have developed an unhealthy attachment to us. We just can\'t seem to get rid of it!');
        }

        return ApiResponseTransformer::success(['redirect' => route('admin.pages.index')]);
    }

    public function fileUpload(): string
    {
        $fileInput = Request::file('image');
        $fileName = $fileInput->upload(APP_ADMIN_FILE_MANAGER_MODULE_DATA_DIR);

        return url(APP_ADMIN_FILE_MANAGER_MODULE_DATA_DIR . $fileName);
    }

    /**
     * Add categories to a page
     *
     * @param array<int, mixed> $categoryIds
     * @param int $pageId
     * @return void
     */
    private function _addCategoryToPage(array $categoryIds, int $pageId): void
    {
        $categories = Util::compact($categoryIds);

        if (count($categories) === 0) {
            return;
        }

        foreach ($categories as $categoryId) {
            $data = [];
            $data['page_id'] = $pageId;
            $data['category_id'] = $categoryId;

            AdminPageCategory::orm()->insert($data);
        }
    }

    /**
     * Add module to pages
     *
     * @param array<int, mixed> $moduleIds
     * @param int $pageId
     * @return void
     */
    private function _addModuleToPage(array $moduleIds, int $pageId): void
    {
        $moduleIdArray = Util::compact($moduleIds);

        if (count($moduleIdArray) === 0) {
            return;
        }

        foreach ($moduleIdArray as $index => $moduleId) {
            $data = [];
            $data['page_id'] = $pageId;
            $data['module_id'] = $moduleId;
            $data['position'] = $index + 1;

            AdminPageModule::orm()->insert($data);
        }
    }

    /**
     * Remove categories from a page
     *
     * @param array<int, mixed> $categoryIds
     * @param int $pageId
     * @return void
     */
    private function _removeCategoryFromPage(array $categoryIds, int $pageId): void
    {
        $categories = Util::compact($categoryIds);

        if (count($categories) === 0) {
            return;
        }

        foreach ($categories as $categoryId) {
            $data = [];
            $data['page_id'] = $pageId;
            $data['category_id'] = $categoryId;

            AdminPageCategory::orm()->delete($data);
        }
    }

    /**
     * Attach category names to a paginated result
     *
     * @param array<int|string, mixed> $paginatedData
     * @return void
     */
    private function _attachCategoryNames(array $paginatedData): void
    {
        $categoryIds = [];
        foreach ($paginatedData as $data) {
            if (!$data->admin_page_category_array) {
                continue;
            }

            $ids = Util::pluck($data->admin_page_category_array, 'category_id');
            $categoryIds = array_merge($categoryIds, $ids);
        }

        if (count($categoryIds) === 0) {
            return;
        }

        $categories = AdminCategory::orm()->select([
            'field' => ['id', 'name'],
            'condition' => 'WHERE id IN (' . implode(',', $categoryIds) . ')'
        ])->get();

        foreach ($paginatedData as $data) {
            if (!$data->admin_page_category_array) {
                continue;
            }

            foreach ($data->admin_page_category_array as $category) {
                $matchedCategory = Util::find($categories, function ($cat) use ($category) {
                    return $cat->id == $category->category_id;
                });

                if (!$matchedCategory) {
                    continue;
                }

                $category->name = $matchedCategory->name;
            }

            $data->categoryNames = implode(', ', Util::pluck($data->admin_page_category_array, 'name'));
        }
    }

    /**
     * Remove page modules and add new modules
     *
     * @param array<int, mixed> $moduleIds
     * @param int $pageId
     * @return void
     */
    private function _updatePageModules(array $moduleIds, int $pageId): void
    {
        $delete = $this->_deleteAllPageModules($pageId);

        if (!$delete) {
            return;
        }

        $this->_addModuleToPage($moduleIds, $pageId);
    }

    /**
     * Delete page modules
     *
     * @param int $pageId
     * @return bool
     */
    private function _deleteAllPageModules(int $pageId): bool
    {
        $delete = AdminPageModule::orm()->delete(['page_id' => $pageId]);

        return $delete->success();
    }

    /**
     * Is module order changed or added new modules?
     *
     * @param array<int, mixed> $oldModuleArray
     * @param array<int, mixed> $newModuleArray
     * @return bool
     */
    private function _isModuleChanged(array $oldModuleArray, array $newModuleArray): bool
    {
        $isModuleChanged = false;

        if (count($oldModuleArray) != count($newModuleArray)) {
            return true;
        }

        foreach ($oldModuleArray as $index => $oldModuleId) {
            if ($oldModuleId != $newModuleArray[$index]) {
                $isModuleChanged = true;
                break;
            }
        }

        return $isModuleChanged;
    }

    /**
     * Save custom field values for a page.
     *
     * @param int $pageId
     * @return void
     */
    private function _addCustomFieldValuesToPage(int $pageId): void
    {
        $customFields = AdminCustomField::allPageFields();

        if (count($customFields) === 0) {
            return;
        }

        $customFieldInputs = Request::allKeyStartsWith('custom_field_');
        $uploadedFiles = Request::allFiles();

        foreach ($customFields as $customField) {
            $inputName = 'custom_field_' . $customField->field_key;
            $fieldValue = $this->_resolveCustomFieldValue(
                $customField->field_type,
                $inputName,
                $customFieldInputs,
                $uploadedFiles
            );

            if ($fieldValue === null) {
                continue;
            }

            AdminCustomFieldValue::orm()->insert([
                'custom_field_id' => $customField->id,
                'field_key' => $customField->field_key,
                'field_value' => $fieldValue,
                'entity_id' => $pageId,
                'entity_type' => $customField->entity_type,
            ]);
        }
    }

    /**
     * Update custom field values for a page.
     *
     * @param int $pageId
     * @return void
     */
    private function _updateCustomFieldValuesForPage(int $pageId): void
    {
        $customFields = AdminCustomField::allPageFields();

        if (count($customFields) === 0) {
            return;
        }

        $existingValues = AdminCustomFieldValue::getByEntity($pageId, 'page');
        $customFieldInputs = Request::allKeyStartsWith('custom_field_');
        $uploadedFiles = Request::allFiles();

        foreach ($customFields as $customField) {
            $inputName = 'custom_field_' . $customField->field_key;
            $existing = $existingValues[(int) $customField->id] ?? null;
            $isFileField = in_array($customField->field_type, ['image', 'image-multiple', 'file', 'file-multiple'], true);

            if ($isFileField) {
                $newFileValue = $this->_uploadCustomFieldFiles($customField->field_type, $inputName, $uploadedFiles);

                if ($newFileValue === null) {
                    continue;
                }

                if ($existing !== null) {
                    $finalValue = $newFileValue;

                    if (in_array($customField->field_type, ['image-multiple', 'file-multiple'], true)) {
                        $existingFiles = Util::isJson($existing->field_value)
                            ? (array) json_decode($existing->field_value, true)
                            : [];
                        $newlyUploaded = (array) json_decode($newFileValue, true);
                        $encoded = json_encode(array_values(array_merge($existingFiles, $newlyUploaded)));
                        $finalValue = $encoded !== false ? $encoded : $newFileValue;
                    } else {
                        $this->_deleteUploadedFile((string) $existing->field_value);
                    }

                    AdminCustomFieldValue::orm()->update([
                        'field_key' => $customField->field_key,
                        'field_value' => $finalValue,
                    ], [
                        'id' => $existing->id,
                    ]);
                } else {
                    AdminCustomFieldValue::orm()->insert([
                        'custom_field_id' => $customField->id,
                        'field_key' => $customField->field_key,
                        'field_value' => $newFileValue,
                        'entity_id' => $pageId,
                        'entity_type' => $customField->entity_type,
                    ]);
                }

                continue;
            }

            if (!array_key_exists($inputName, $customFieldInputs)) {
                continue;
            }

            $fieldValue = $this->_resolveCustomFieldValue(
                $customField->field_type,
                $inputName,
                $customFieldInputs,
                $uploadedFiles
            );

            if ($fieldValue === null) {
                if ($existing !== null) {
                    AdminCustomFieldValue::orm()->delete(['id' => $existing->id]);
                }

                continue;
            }

            if ($existing !== null) {
                if ($existing->field_value !== $fieldValue || $existing->field_key !== $customField->field_key) {
                    AdminCustomFieldValue::orm()->update([
                        'field_key' => $customField->field_key,
                        'field_value' => $fieldValue,
                    ], [
                        'id' => $existing->id,
                    ]);
                }
            } else {
                AdminCustomFieldValue::orm()->insert([
                    'custom_field_id' => $customField->id,
                    'field_key' => $customField->field_key,
                    'field_value' => $fieldValue,
                    'entity_id' => $pageId,
                    'entity_type' => $customField->entity_type,
                ]);
            }
        }
    }

    /**
     * Delete all custom field values and uploaded files for a page.
     *
     * @param int $pageId
     * @return void
     */
    private function _deleteAllPageCustomFieldValues(int $pageId): void
    {
        $existingValues = AdminCustomFieldValue::getByEntity($pageId, 'page');

        if (count($existingValues) === 0) {
            return;
        }

        $customFields = AdminCustomField::allPageFields();
        $fieldTypesById = [];

        foreach ($customFields as $customField) {
            $fieldTypesById[(int) $customField->id] = $customField->field_type;
        }

        foreach ($existingValues as $customFieldId => $valueRow) {
            $fieldType = $fieldTypesById[$customFieldId] ?? null;

            if ($fieldType === 'image' || $fieldType === 'file') {
                $this->_deleteUploadedFile((string) $valueRow->field_value);
            } elseif ($fieldType === 'image-multiple' || $fieldType === 'file-multiple') {
                if (Util::isJson($valueRow->field_value)) {
                    $files = json_decode($valueRow->field_value, true);

                    if (is_array($files)) {
                        foreach ($files as $fileName) {
                            $this->_deleteUploadedFile((string) $fileName);
                        }
                    }
                }
            }
        }

        AdminCustomFieldValue::orm()->delete([
            'entity_id' => $pageId,
            'entity_type' => 'page',
        ]);
    }

    /**
     * Delete an uploaded file from the upload directory.
     *
     * @param string $fileName
     * @return bool
     */
    private function _deleteUploadedFile(string $fileName): bool
    {
        if (trim($fileName) === '') {
            return false;
        }

        $path = $this->_uploadDir . basename($fileName);

        if (is_file($path)) {
            return unlink($path);
        }

        return false;
    }

    /**
     * Resolve a single custom field value from request inputs or uploaded files.
     *
     * @param string $fieldType
     * @param string $inputName
     * @param array<int|string, mixed> $customFieldInputs
     * @param array<string, mixed> $uploadedFiles
     * @return string|null
     */
    private function _resolveCustomFieldValue(
        string $fieldType,
        string $inputName,
        array $customFieldInputs,
        array $uploadedFiles
    ): ?string {
        if (in_array($fieldType, ['image', 'image-multiple', 'file', 'file-multiple'], true)) {
            return $this->_uploadCustomFieldFiles($fieldType, $inputName, $uploadedFiles);
        }

        if (!array_key_exists($inputName, $customFieldInputs)) {
            return null;
        }

        $value = $customFieldInputs[$inputName];

        if ($value === null) {
            return null;
        }

        if (is_array($value)) {
            $compacted = Util::compact($value);

            if (count($compacted) === 0) {
                return null;
            }

            $encoded = json_encode($compacted);

            return $encoded !== false ? $encoded : null;
        }

        $stringValue = (string) $value;

        return trim($stringValue) !== '' ? $stringValue : null;
    }

    /**
     * Upload single or multiple files for a custom field.
     *
     * @param string $fieldType
     * @param string $inputName
     * @param array<string, mixed> $uploadedFiles
     * @return string|null
     */
    private function _uploadCustomFieldFiles(string $fieldType, string $inputName, array $uploadedFiles): ?string
    {
        if (!isset($uploadedFiles[$inputName])) {
            return null;
        }

        $fileInput = $uploadedFiles[$inputName];
        $allowedTypes = in_array($fieldType, ['image', 'image-multiple'], true)
            ? $this->_acceptedImages
            : $this->_acceptedFiles;

        if (is_array($fileInput)) {
            $storedFiles = [];

            foreach ($fileInput as $file) {
                if (!$file instanceof FileInterface) {
                    continue;
                }

                $file->setAllowedFileTypes($allowedTypes);
                $uploadedFileName = $file->upload($this->_uploadDir);

                if ($uploadedFileName !== false) {
                    $storedFiles[] = $uploadedFileName;
                }
            }

            if (count($storedFiles) === 0) {
                return null;
            }

            $encoded = json_encode($storedFiles);

            return $encoded !== false ? $encoded : null;
        }

        if (!$fileInput instanceof FileInterface) {
            return null;
        }

        $fileInput->setAllowedFileTypes($allowedTypes);
        $uploadedFileName = $fileInput->upload($this->_uploadDir);

        if ($uploadedFileName === false) {
            return null;
        }

        if (in_array($fieldType, ['image-multiple', 'file-multiple'], true)) {
            $encoded = json_encode([$uploadedFileName]);

            return $encoded !== false ? $encoded : null;
        }

        return $uploadedFileName;
    }

    /**
     * Get a string of accepted file extensions for input field.
     *
     * @param array<int, string> $extensions
     * @return string
     */
    private function _getExtensionString(array $extensions): string
    {
        return implode(', ', array_map(function ($ext) {
            return '.' . $ext;
        }, $extensions));
    }
}
