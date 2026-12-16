<?php
namespace Tests;

use App\Utils\Util;
use PHPUnit\Framework\TestCase;

/**
 * Covers Util::get() and Util::dot() path resolution and flattening.
 */
class UtilGetTest extends TestCase
{
    /**
     * @var array<string, mixed>
     */
    private array $data = [
        'welcome' => 'Welcome',
        'errors' => [
            'required' => 'This field is required',
            'empty_group' => [],
        ],
        'flags' => [
            'off' => false,
            'zero' => 0,
        ],
    ];

    /**
     * Get should resolve scalar leaves at any depth.
     *
     * @return void
     */
    public function testGetResolvesScalarLeaves(): void
    {
        $this->assertSame('Welcome', Util::get($this->data, 'welcome'));
        $this->assertSame('This field is required', Util::get($this->data, 'errors.required'));
    }

    /**
     * Get should return the subtree itself for intermediate keys.
     *
     * @return void
     */
    public function testGetReturnsSubtrees(): void
    {
        $this->assertSame($this->data['errors'], Util::get($this->data, 'errors'));
        $this->assertSame([], Util::get($this->data, 'errors.empty_group'));
    }

    /**
     * Get should return falsy leaf values unchanged.
     *
     * @return void
     */
    public function testGetReturnsFalsyValues(): void
    {
        $this->assertFalse(Util::get($this->data, 'flags.off'));
        $this->assertSame(0, Util::get($this->data, 'flags.zero'));
    }

    /**
     * Get should return null for missing paths and for paths through scalars.
     *
     * @return void
     */
    public function testGetReturnsNullForMissingPaths(): void
    {
        $this->assertNull(Util::get($this->data, 'nope'));
        $this->assertNull(Util::get($this->data, 'errors.nope'));
        $this->assertNull(Util::get($this->data, 'welcome.nope'));
    }

    /**
     * Get should read object properties along the path.
     *
     * @return void
     */
    public function testGetReadsObjectProperties(): void
    {
        $data = [
            'user' => (object) ['name' => 'Hadi', 'meta' => ['role' => 'admin']],
        ];

        $this->assertSame('Hadi', Util::get($data, 'user.name'));
        $this->assertSame('admin', Util::get($data, 'user.meta.role'));
        $this->assertSame($data['user'], Util::get($data, 'user'));
    }

    /**
     * Get should treat each dotted segment as a literal key.
     *
     * @return void
     */
    public function testGetUsesLiteralSegments(): void
    {
        $this->assertSame('nested', Util::get(['a' => ['b' => 'nested']], 'a.b'));
        $this->assertNull(Util::get(['a.b' => 'literal'], 'a.b'));
    }

    /**
     * Dot should flatten nested arrays and objects without emitting warnings.
     *
     * @return void
     */
    public function testDotFlattensArraysAndObjects(): void
    {
        $data = [
            'user' => (object) ['name' => 'Hadi', 'meta' => ['role' => 'admin']],
            'empty' => [],
        ];

        $errors = [];
        set_error_handler(function (int $level, string $message) use (&$errors): bool {
            $errors[] = $message;

            return true;
        });

        try {
            $flat = Util::dot($data);
        } finally {
            restore_error_handler();
        }

        $this->assertSame(
            ['user.name' => 'Hadi', 'user.meta.role' => 'admin'],
            $flat
        );
        $this->assertSame([], $errors);
    }
}
