<?php
namespace App\Controllers\Admin;

use App\Core\ApiResponseTransformer;
use App\Core\Exceptions\Exception;
use App\Core\Request;
use App\Core\Response;
use App\Core\Rules;
use App\Core\Storage;
use App\Core\Validator;
use App\Models\Admin\AdminCustomField;

/**
 * Admin controller for managing custom field definitions.
 */
class AdminCustomFieldController extends AdminBaseController
{
    /**
     * Form error key for storing validation errors in temporary storage.
     */
    private string $formErrorKey = 'custom_field_error';

    /**
     * Display a listing of custom fields.
     *
     * @return string
     */
    public function index(): string
    {
        $total = AdminCustomField::orm()->select([
            'field' => ['id']
        ])->count();

        $pagination = AdminCustomField::orm()->query('SELECT * FROM ' . AdminCustomField::tableName() . ' ORDER by id DESC')->paginate([
            'perPage' => APP_ADMIN_PAGINATION_PER_PAGE,
            'total' => $total,
            'pageUrl' => route('admin.custom-fields.index'),
        ]);

        $paginationData = $pagination->getDetails();

        $data = [
            'title' => 'Custom Fields',
            'customFields' => $paginationData,
            'pageNumbers' => $pagination->pageNumbers(),
            'total' => $total
        ];

        return $this->view('admin/custom-field/admin-custom-field', $data);
    }

    /**
     * Show the form for creating a new custom field.
     *
     * @return string
     */
    public function create(): string
    {
        $errors = Storage::getTemp($this->formErrorKey);

        $data = [
            'title' => 'Create Custom Field',
        ];

        if ($errors) {
            $data['error_message'] = Validator::errorsToString($errors);
        }

        return $this->view('admin/custom-field/admin-custom-field-create', $data);
    }

    /**
     * Store a newly created custom field.
     *
     * @return Response|string
     */
    public function store(): Response|string
    {
        $data = Request::only(['entity_type', 'field_type', 'label', 'instructions', 'field_key']);

        $validator = new Validator();
        $validator->check($data, [
            'entity_type' => Rules::set()->isRequired(),
            'field_type' => Rules::set()->isRequired(),
            'label' => Rules::set()->isRequired(),
            'field_key' => Rules::set()->isRequired(),
        ]);

        if ($validator->fails()) {
            Storage::temp($this->formErrorKey, $validator->errors());
            return redirectToRoute('admin.custom-fields.create');
        }

        $existingField = AdminCustomField::orm()->select([
            'field' => ['id']
        ])->where('field_key', $data['field_key'])->where('entity_type', $data['entity_type'])->first();

        if ($existingField) {
            Storage::temp($this->formErrorKey, ['field_key' => ['already in use']]);
            return redirectToRoute('admin.custom-fields.create');
        }

        $insert = AdminCustomField::orm()->insert($data);

        if ($insert->success()) {
            return redirectToRoute('admin.custom-fields.index');
        }

        return 'We tried really hard... and still failed. Classic us!';
    }

    /**
     * Display the specified custom field.
     *
     * @param int|string $id
     * @return void
     */
    public function show(int|string $id): void
    {
        throw new Exception("Nothing here for custom field id $id");
    }

    /**
     * Show the form for editing the specified custom field.
     *
     * @param int|string $id
     * @return string
     */
    public function edit(int|string $id): string
    {
        $customField = AdminCustomField::orm()->find($id);

        if (!is_object($customField)) {
            throw new Exception("Custom field $id not found");
        }

        $errors = Storage::getTemp($this->formErrorKey);

        $data = [
            'title' => 'Edit Custom Field - ' . $customField->label,
            'customField' => $customField,
        ];

        if ($errors) {
            $data['error_message'] = Validator::errorsToString($errors);
        }

        return $this->view('admin/custom-field/admin-custom-field-edit', $data);
    }

    /**
     * Update the specified custom field.
     *
     * @param int|string $id
     * @return Response|string
     */
    public function update(int|string $id): Response|string
    {
        $customField = AdminCustomField::orm()->find($id);

        if (!is_object($customField)) {
            throw new Exception("Custom field $id not found");
        }

        $data = Request::only(['entity_type', 'field_type', 'label', 'instructions', 'field_key']);

        $validator = new Validator();
        $validator->check($data, [
            'entity_type' => Rules::set()->isRequired(),
            'field_type' => Rules::set()->isRequired(),
            'label' => Rules::set()->isRequired(),
            'field_key' => Rules::set()->isRequired(),
        ]);

        if ($validator->fails()) {
            Storage::temp($this->formErrorKey, $validator->errors());
            return redirectToRoute('admin.custom-fields.edit', ['param' => $customField->id]);
        }

        $existingField = AdminCustomField::orm()->select([
            'field' => ['id']
        ])->where('field_key', $data['field_key'])
            ->where('entity_type', $data['entity_type'])
            ->where('id', '!=', $customField->id)
            ->first();

        if ($existingField) {
            Storage::temp($this->formErrorKey, ['field_key' => ['already in use']]);
            return redirectToRoute('admin.custom-fields.edit', ['param' => $customField->id]);
        }

        $update = AdminCustomField::orm()->update($data, ['id' => $customField->id]);

        if ($update->success()) {
            return redirectToRoute('admin.custom-fields.index');
        }

        return 'We tried really hard... and still failed. Classic us!';
    }

    /**
     * Remove the specified custom field.
     *
     * @param int|string $id
     * @return array{status: string, payload: mixed, message: string}
     */
    public function destroy(int|string $id): array
    {
        $customField = AdminCustomField::orm()->find($id);

        if (!is_object($customField)) {
            return ApiResponseTransformer::error(null, 'Well, this is awkward. You\'re trying to delete a custom field that\'s already living its best ghost life.');
        }

        $delete = AdminCustomField::orm()->delete(['id' => $id]);

        if (!$delete->success()) {
            return ApiResponseTransformer::error(null, 'Error! This item seems to have developed an unhealthy attachment to us. We just can\'t seem to get rid of it!');
        }

        return ApiResponseTransformer::success(['redirect' => route('admin.custom-fields.index')]);
    }
}
