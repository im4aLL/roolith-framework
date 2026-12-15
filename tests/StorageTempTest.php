<?php

namespace Tests;

use App\Core\Storage;
use PHPUnit\Framework\TestCase;

/**
 * Covers two-stage flash aging in Storage::temp().
 */
class StorageTempTest extends TestCase
{
    /**
     * Reset Storage state and seed an empty flash bucket before each test.
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        Storage::resetForTests();
        $_SESSION = [
            '_temp_' => ['current' => [], 'next' => []],
        ];
    }

    /**
     * Clean up session and Storage state after each test.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        $_SESSION = [];
        Storage::resetForTests();
        parent::tearDown();
    }

    /**
     * Verify flash data survives a redirect and expires on the next complete.
     *
     * @return void
     */
    public function testFlashSurvivesRedirectAndExpiresOnNextComplete(): void
    {
        $this->assertTrue(Storage::temp('custom_field_error', ['label' => 'Required']));

        Storage::ageTemp();

        $this->assertSame(['label' => 'Required'], Storage::getTemp('custom_field_error'));
        $this->assertSame(['label' => 'Required'], Storage::getTemp('custom_field_error'));

        Storage::ageTemp();

        $this->assertFalse(Storage::getTemp('custom_field_error'));
        $this->assertArrayNotHasKey('_temp_', $_SESSION);
    }

    /**
     * Verify flash data is readable in the same request it was written.
     *
     * @return void
     */
    public function testFlashIsReadableInSameRequest(): void
    {
        $this->assertTrue(Storage::temp('notice', 'Saved'));
        $this->assertSame('Saved', Storage::getTemp('notice'));
    }

    /**
     * Verify removeTemp() clears both current and next flash buckets.
     *
     * @return void
     */
    public function testRemoveTempClearsAllFlashData(): void
    {
        Storage::temp('first', 'one');
        Storage::ageTemp();
        Storage::temp('second', 'two');

        $this->assertTrue(Storage::removeTemp());
        $this->assertFalse(Storage::getTemp('first'));
        $this->assertFalse(Storage::getTemp('second'));
    }
}
