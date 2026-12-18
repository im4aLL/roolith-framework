<?php
namespace App\Controllers\Admin;

use App\Core\ApiResponseTransformer;
use App\Core\Exceptions\Exception;
use App\Core\Request;
use App\Core\Rules;
use App\Core\Validator;
use App\Models\Admin\AdminCategory;
use App\Utils\Util;

class AdminCategoryController extends AdminBaseController
{
    public function index(): bool|string
    {
        $total = AdminCategory::orm()->select([
            'field' => ['id']
        ])->count();

        $pagination = AdminCategory::raw()->query('SELECT * FROM ' . AdminCategory::tableName() . ' ORDER by id DESC')->paginate([
            'perPage' => APP_ADMIN_PAGINATION_PER_PAGE,
            'total' => $total,
            'pageUrl' => route('admin.categories.index')
        ]);
        $paginationData = $pagination->getDetails();

        $data = [
            'title' => 'Categories',
            'categories' => $paginationData,
            'pageNumbers' => $pagination->pageNumbers(),
            'total' => $total
        ];

        return $this->view('admin/category/admin-category', $data);
    }

    public function create(): bool|string
    {
        $data = [
            'title' => 'Create Category',
            'loadEditor' => true,
        ];

        return $this->view('admin/category/admin-category-create', $data);
    }

    /**
     * Store a new category
     *
     * @return array{status: string, payload: mixed, message: string}
     */
    public function store(): array
    {
        $formData = Request::only(['name', 'body']);

        $validator = new Validator();
        $validator->check($formData, [
            'name' => Rules::set()->isRequired(),
        ]);

        if ($validator->fails()) {
            return ApiResponseTransformer::error($validator->errors());
        }

        $formData['slug'] = Util::slug($formData['name']);
        $formData['body'] = Request::unsafeInput('body');

        $insert = AdminCategory::orm()->insert($formData, ['slug']);

        if ($insert->success()) {
            return ApiResponseTransformer::success(['redirect' => route('admin.categories.index')]);
        } elseif ($insert->isDuplicate()) {
            return ApiResponseTransformer::error(null, 'Oops! Looks like that page name is already taken—just like all the good usernames on the internet.');
        }

        return ApiResponseTransformer::error(null, 'Uh-oh! Our page-maker just took a coffee break. Try again in a bit.');
    }

    /**
     * Show a single category
     *
     * @param int|string $id
     * @return void
     */
    public function show(int|string $id): void
    {
    }

    /**
     * Show the category edit form
     *
     * @param int|string $id
     * @return bool|string
     */
    public function edit(int|string $id): bool|string
    {
        $category = AdminCategory::orm()->find($id);

        if (!is_object($category)) {
            throw new Exception("Category $id not found");
        }

        $data = [
            'title' => 'Edit Category - ' . $category->name,
            'category' => $category,
            'loadEditor' => true,
        ];

        return $this->view('admin/category/admin-category-edit', $data);
    }

    /**
     * Update a category
     *
     * @param int|string $id
     * @return array{status: string, payload: mixed, message: string}
     */
    public function update(int|string $id): array
    {
        $category = AdminCategory::orm()->find($id);

        if (!is_object($category)) {
            return ApiResponseTransformer::error(null, 'Well, this is awkward. Looks like the category you\'re looking for went on a coffee break and forgot to tell anyone.');
        }

        $formData = Request::only(['name', 'slug', 'body']);

        $validator = new Validator();
        $validator->check($formData, [
            'name' => Rules::set()->isRequired(),
            'slug' => Rules::set()->isRequired(),
        ]);

        if ($validator->fails()) {
            return ApiResponseTransformer::error($validator->errors());
        }

        $formData['body'] = Request::unsafeInput('body');

        $update = AdminCategory::orm()->update($formData, ['id' => $category->id], ['slug']);

        if ($update->isDuplicate()) {
            return ApiResponseTransformer::error(null, 'Oops! That slug\'s taken. Try a new one!');
        }

        if ($update->success()) {
            return ApiResponseTransformer::success(['redirect' => route('admin.categories.edit', ['param' => $category->id])]);
        }

        return ApiResponseTransformer::error(null, 'We checked. It\'s perfect. Nothing to update here!');
    }

    /**
     * Delete a category
     *
     * @param int|string $id
     * @return array{status: string, payload: mixed, message: string}
     */
    public function destroy(int|string $id): array
    {
        $category = AdminCategory::orm()->find($id);

        if (!is_object($category)) {
            return ApiResponseTransformer::error(null, 'Well, this is awkward. You\'re trying to delete a category that\'s already living its best ghost life.');
        }

        $delete = AdminCategory::orm()->delete(['id' => $id]);

        if (!$delete->success()) {
            return ApiResponseTransformer::error(null, 'Error! This item seems to have developed an unhealthy attachment to us. We just can\'t seem to get rid of it!');
        }

        return ApiResponseTransformer::success(['redirect' => route('admin.categories.index')]);
    }
}
