<?php

namespace Tests;

use App\Core\Rules;
use App\Core\Validator;
use PHPUnit\Framework\TestCase;

class ValidatorErrorsToStringTest extends TestCase
{
    /**
     * Empty errors should return an empty string.
     */
    public function testEmptyErrorsReturnsEmptyString(): void
    {
        $this->assertSame('', Validator::errorsToString([]));
    }

    /**
     * Multiple fields and multiple rules should all be included and formatted meaningfully.
     */
    public function testMultipleFieldsAndRulesAreFormatted(): void
    {
        $errors = [
            'entity_type' => ['required'],
            'email' => ['email', 'notExistsInTable'],
            'password' => ['minLength'],
            'bio' => ['maxLength'],
            'tags' => ['isArray'],
            'website' => ['url'],
            'age' => ['numeric'],
            'category_id' => [['existsInTable', ['condition' => 'Category', 'localKey' => 'id']]],
        ];

        $expected = implode('<br>', [
            'Entity type is required.',
            'Email must be a valid email address.',
            'Email already exists.',
            'Password is too short.',
            'Bio is too long.',
            'Tags must be an array.',
            'Website must be a valid URL.',
            'Age must be numeric.',
            'Category id does not exist.',
        ]);

        $this->assertSame($expected, Validator::errorsToString($errors));
    }

    /**
     * Complex array rules like requiredArray and requiredIf should format their details.
     */
    public function testRequiredArrayAndRequiredIfAreFormatted(): void
    {
        $errors = [
            'settings' => [['requiredArray', ['field_name', 'field_type']]],
            'items' => [['requiredArray', []]],
            'field_key' => [['requiredIf', ['entity_type', 'equals', 'post']]],
            'entity_type' => [['isEnum', ['page', 'category']]],
            'custom' => ['unknownRule'],
        ];

        $expected = implode("\n", [
            'Settings must include: Field name, Field type.',
            'Items is required.',
            'Field key is required when Entity type equals post.',
            'Entity type must be one of: page, category.',
            'Custom is invalid (unknownRule).',
        ]);

        $this->assertSame($expected, Validator::errorsToString($errors, "\n"));
    }

    /**
     * Integration check with Validator::errors() output.
     */
    public function testIntegrationWithValidatorOutput(): void
    {
        $validator = new Validator();
        $validator->check([
            'email' => 'not-an-email',
            'website' => 'not-a-url',
            'status' => 'archived',
        ], [
            'entity_type' => Rules::set()->isRequired(),
            'email' => Rules::set()->isEmail(),
            'website' => Rules::set()->isUrl(),
            'status' => Rules::set()->isEnum('draft', 'published'),
        ]);

        $expected = implode('<br>', [
            'Entity type is required.',
            'Email must be a valid email address.',
            'Website must be a valid URL.',
            'Status must be one of: draft, published.',
        ]);

        $this->assertSame($expected, Validator::errorsToString($validator->errors()));
    }
}
