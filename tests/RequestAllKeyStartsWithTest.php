<?php

namespace Tests;

use App\Core\Request;
use PHPUnit\Framework\TestCase;

/**
 * Tests for Request::allKeyStartsWith().
 */
class RequestAllKeyStartsWithTest extends TestCase
{
    /** @var array<string, mixed> */
    private array $originalServer = [];

    /** @var array<int|string, mixed> */
    private array $originalPost = [];

    /** @var array<string, mixed> */
    private array $originalFiles = [];

    /**
     * Save superglobals and reset request caches before each test.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->originalServer = $_SERVER;
        $this->originalPost = $_POST;
        $this->originalFiles = $_FILES;

        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = [];
        $_FILES = [];

        Request::resetForTests();
    }

    /**
     * Restore superglobals and reset request caches after each test.
     */
    protected function tearDown(): void
    {
        $_SERVER = $this->originalServer;
        $_POST = $this->originalPost;
        $_FILES = $this->originalFiles;

        Request::resetForTests();

        parent::tearDown();
    }

    /**
     * Matching keys should be returned with their original keys and values preserved.
     */
    public function testReturnsMatchingEntriesWithKeysPreserved(): void
    {
        $_POST = [
            'meta_title' => 'Hello',
            'meta_description' => 'World',
            'title' => 'Ignored',
            'my_meta_tag' => 'Not a prefix',
        ];

        $this->assertSame(
            [
                'meta_title' => 'Hello',
                'meta_description' => 'World',
            ],
            Request::allKeyStartsWith('meta_')
        );
    }

    /**
     * Falsy and null values should be retained when their keys match.
     */
    public function testPreservesFalsyAndNullValues(): void
    {
        $_POST = [
            'flag_false' => false,
            'flag_zero' => 0,
            'flag_empty' => '',
            'flag_null' => null,
            'flag_array' => [],
            'other' => true,
        ];

        $this->assertSame(
            [
                'flag_false' => false,
                'flag_zero' => 0,
                'flag_empty' => '',
                'flag_null' => null,
                'flag_array' => [],
            ],
            Request::allKeyStartsWith('flag_')
        );
    }

    /**
     * Matching should be case-sensitive and return an empty array when nothing matches.
     */
    public function testCaseSensitiveAndNoMatches(): void
    {
        $_POST = [
            'Meta_title' => 'Upper',
            'other' => 'Value',
        ];

        $this->assertSame([], Request::allKeyStartsWith('meta_'));

        $_POST = [];

        $this->assertSame([], Request::allKeyStartsWith('meta_'));
    }

    /**
     * Numeric keys should match string prefixes and an empty prefix should return all entries.
     */
    public function testNumericKeysAndEmptyPrefix(): void
    {
        $input = [
            '100' => 'hundred',
            '10_extra' => 'ten extra',
            '200' => 'two hundred',
        ];
        $_POST = $input;

        $this->assertSame(
            [
                100 => 'hundred',
                '10_extra' => 'ten extra',
            ],
            Request::allKeyStartsWith('10')
        );

        $this->assertSame($input, Request::allKeyStartsWith(''));
    }
}
