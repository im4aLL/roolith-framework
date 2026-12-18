<?php
namespace App\Controllers\Admin;

use App\Core\ApiResponseTransformer;
use App\Core\Exceptions\Exception;
use App\Core\Request;
use App\Core\Response;
use App\Core\Rules;
use App\Core\Validator;
use App\Models\Admin\AdminMessage;

class AdminMessageController extends AdminBaseController
{
    public function index(): bool|string
    {
        $total = AdminMessage::orm()->select([
            'field' => ['id']
        ])->count();

        $pagination = AdminMessage::raw()->query('SELECT * FROM ' . AdminMessage::tableName() . ' ORDER by created_at DESC')->paginate([
            'perPage' => APP_ADMIN_PAGINATION_PER_PAGE,
            'total' => $total,
            'pageUrl' => route('admin.messages.index')
        ]);
        $paginationData = $pagination->getDetails();

        $data = [
            'title' => 'Messages',
            'messages' => $paginationData,
            'pageNumbers' => $pagination->pageNumbers(),
            'total' => $total
        ];

        return $this->view('admin/message/admin-message', $data);
    }

    /**
     * Show the message create form
     *
     * @return void
     */
    public function create(): void
    {
    }

    /**
     * Store a new message
     *
     * @return void
     */
    public function store(): void
    {
    }

    /**
     * Show a single message
     *
     * @param int|string $id
     * @return bool|string
     */
    public function show(int|string $id): bool|string
    {
        $message = AdminMessage::orm()->find($id);

        if (!is_object($message)) {
            throw new Exception("Message $id not found");
        }

        $message->fields = $this->_decodeFields($message->fields ?? null);

        $data = [
            'title' => 'Message',
            'message' => $message,
        ];

        return $this->view('admin/message/admin-message-show', $data);
    }

    /**
     * Show the message edit form
     *
     * @param int|string $id
     * @return void
     */
    public function edit(int|string $id): void
    {
    }

    /**
     * Toggle the seen state of a message
     *
     * @param int|string $id
     * @return Response
     */
    public function update(int|string $id): Response
    {
        $message = AdminMessage::orm()->find($id);

        if (is_object($message)) {
            AdminMessage::orm()->update(['is_seen' => $message->is_seen === 1 ? 0 : 1], ['id' => $id]);
        }

        return redirectToRoute('admin.messages.index');
    }

    /**
     * Delete a message
     *
     * @param int|string $id
     * @return Response
     */
    public function destroy(int|string $id): Response
    {
        AdminMessage::orm()->delete(['id' => $id]);

        return redirectToRoute('admin.messages.index');
    }

    /**
     * Store message from api
     *
     * @return array{status: string, payload: mixed, message: string}
     */
    public function sendMessage(): array
    {
        $formData = Request::only(['name', 'type', 'email', 'message', 'fields']);

        $validator = new Validator();
        $validator->check($formData, [
            'name' => Rules::set()->isRequired(),
            'type' => Rules::set()->isRequired(),
            'email' => Rules::set()->isRequired(),
            'message' => Rules::set()->isRequired(),
        ]);

        if ($validator->fails()) {
            return ApiResponseTransformer::error($validator->errors());
        }

        if (array_key_exists('fields', $formData)) {
            $rawFields = $formData['fields'];

            if (is_array($rawFields)) {
                if (count($rawFields) === 0) {
                    $formData['fields'] = null;
                } else {
                    $encodedFields = json_encode($rawFields);

                    if ($encodedFields === false) {
                        return ApiResponseTransformer::error(['fields' => ['Fields could not be encoded as JSON.']], 'Invalid fields payload');
                    }

                    $formData['fields'] = $encodedFields;
                }
            } elseif (is_string($rawFields)) {
                if (trim($rawFields) === '') {
                    $formData['fields'] = null;
                } else {
                    $decoded = json_decode($rawFields, true);

                    if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
                        return ApiResponseTransformer::error(['fields' => ['Fields must be a valid JSON object or array.']], 'Invalid fields payload');
                    }

                    $formData['fields'] = count($decoded) > 0 ? $rawFields : null;
                }
            } elseif ($rawFields === null) {
                $formData['fields'] = null;
            } else {
                return ApiResponseTransformer::error(['fields' => ['Fields must be an array, JSON string, or null.']], 'Invalid fields payload');
            }
        }
        $formData['reference'] = generateUniqueNumber();

        $insert = AdminMessage::orm()->insert($formData);

        if (!$insert->success()) {
            return ApiResponseTransformer::error(null, "Unable to send message");
        }

        return ApiResponseTransformer::success(['reference' => $formData['reference']], "Message sent successfully");
    }

    /**
     * Decode stored message fields into an array.
     *
     * @param mixed $rawFields Raw fields value from storage or input.
     * @return array<int|string, mixed>
     */
    private function _decodeFields(mixed $rawFields): array
    {
        if (is_array($rawFields)) {
            return $rawFields;
        }

        if (!is_string($rawFields) || trim($rawFields) === '') {
            return [];
        }

        $decoded = json_decode($rawFields, true);

        return is_array($decoded) ? $decoded : [];
    }
}
