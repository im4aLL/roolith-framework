<?php
namespace Tests;

use App\Core\Rules;
use App\Core\Validator;
use App\Core\ValidatorRules;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * Covers Validator loud failures and missing-field handling.
 */
class ValidatorTest extends TestCase
{
    /**
     * Unknown rule names must throw instead of passing silently.
     *
     * @return void
     */
    public function testUnknownRuleThrows(): void
    {
        $rules = new ValidatorRules();

        $ref = new \ReflectionClass($rules);
        $prop = $ref->getProperty('rules');
        $prop->setValue($rules, ['noSuchRule' => true]);

        $validator = new Validator();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/Unknown validation rule/');

        $validator->check(['field' => 'value'], ['field' => $rules]);
    }

    /**
     * Missing field with required must fail.
     *
     * @return void
     */
    public function testMissingFieldWithRequiredFails(): void
    {
        $validator = new Validator();
        $validator->check([], ['name' => Rules::set()->isRequired()]);

        $this->assertTrue($validator->fails());
        $this->assertFalse($validator->success());
        $this->assertArrayHasKey('name', (array) $validator->errors());
    }

    /**
     * Missing optional field must pass (non-presence rules skipped).
     *
     * @return void
     */
    public function testMissingFieldWithoutRequiredEvaluatesRule(): void
    {
        $validator = new Validator();
        $validator->check([], ['email' => Rules::set()->isEmail()]);

        $this->assertTrue($validator->success());
        $this->assertFalse($validator->fails());
    }

    /**
     * Missing optional field with several non-presence rules must pass.
     *
     * @return void
     */
    public function testMissingOptionalFieldPasses(): void
    {
        $validator = new Validator();
        $validator->check(
            [],
            [
                'nickname' => Rules::set()->minLength(2)->maxLength(20),
                'website' => Rules::set()->isUrl(),
                'age' => Rules::set()->isNumeric(),
            ]
        );

        $this->assertTrue($validator->success());
        $this->assertFalse($validator->fails());
    }

    /**
     * Present but invalid optional field must still fail.
     *
     * @return void
     */
    public function testPresentInvalidOptionalFieldFails(): void
    {
        $validator = new Validator();
        $validator->check(['email' => 'not-an-email'], ['email' => Rules::set()->isEmail()]);

        $this->assertTrue($validator->fails());
        $this->assertArrayHasKey('email', (array) $validator->errors());
    }

    /**
     * Missing field with requiredIf met must fail, unmet must pass.
     *
     * @return void
     */
    public function testMissingFieldWithRequiredIfRespectsCondition(): void
    {
        $failing = new Validator();
        $failing->check(['age' => 18], ['company' => Rules::set()->isRequiredIf('age:greater_than:10')]);

        $this->assertTrue($failing->fails());

        $passing = new Validator();
        $passing->check(['age' => 5], ['company' => Rules::set()->isRequiredIf('age:greater_than:10')]);

        $this->assertTrue($passing->success());
    }

    /**
     * Valid inputs must pass with no errors.
     *
     * @return void
     */
    public function testValidInputsPass(): void
    {
        $validator = new Validator();
        $validator->check(
            ['name' => '0', 'count' => 0],
            ['name' => Rules::set()->isRequired(), 'count' => Rules::set()->isRequired()]
        );

        $this->assertTrue($validator->success());
        $this->assertFalse($validator->fails());
    }

    /**
     * isEnum must pass for allowed values in both variadic and array forms and skip missing optional fields.
     *
     * @return void
     */
    public function testIsEnumValidAndOptionalBehavior(): void
    {
        $validator = new Validator();
        $validator->check(
            ['type' => 'page', 'scope' => 'category'],
            [
                'type' => Rules::set()->isRequired()->isEnum('page', 'category'),
                'scope' => Rules::set()->isEnum(['page', 'category']),
                'optional_type' => Rules::set()->isEnum('page', 'category'),
            ]
        );

        $this->assertTrue($validator->success());
        $this->assertFalse($validator->fails());
    }

    /**
     * isEnum must fail for disallowed values and record the allowed list in errors.
     *
     * @return void
     */
    public function testIsEnumFailsForDisallowedValue(): void
    {
        $validator = new Validator();
        $validator->check(
            ['entity_type' => 'post'],
            ['entity_type' => Rules::set()->isEnum('page', 'category')]
        );

        $this->assertTrue($validator->fails());
        $this->assertSame(
            ['entity_type' => [['isEnum', ['page', 'category']]]],
            (array) $validator->errors()
        );
    }
}
