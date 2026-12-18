<?php

namespace App\Services\Admin;

use App\Models\Admin\AdminSetting;
use Closure;
use Throwable;

/**
 * Manages available admin theme presets and persists the default selection.
 */
class AdminThemeManager
{
    public const SETTING_KEY = 'admin-theme';
    public const SETTING_TYPE = 'feature';
    public const DEFAULT_THEME = 'indigo';

    /**
     * @var (Closure(): ?string)|null
     */
    private ?Closure $_reader;

    /**
     * @var (Closure(string): bool)|null
     */
    private ?Closure $_writer;

    /**
     * Create an admin theme manager.
     *
     * @param (callable(): ?string)|null $reader Optional reader callback for testing.
     * @param (callable(string): bool)|null $writer Optional writer callback for testing.
     */
    public function __construct(?callable $reader = null, ?callable $writer = null)
    {
        $this->_reader = $reader !== null ? Closure::fromCallable($reader) : null;
        $this->_writer = $writer !== null ? Closure::fromCallable($writer) : null;
    }

    /**
     * Return all supported admin theme definitions in display order.
     *
     * @return array<string, array{
     *     key: string,
     *     name: string,
     *     description: string,
     *     swatches: array{light: array<int, string>, dark: array<int, string>}
     * }>
     */
    public function themes(): array
    {
        return [
            'default' => [
                'key' => 'default',
                'name' => 'Classic',
                'description' => 'Standard Roolith CSS admin interface with clean neutral styling.',
                'swatches' => [
                    'light' => ['#2563eb', '#f5f5f5', '#ffffff'],
                    'dark' => ['#3b82f6', '#0c0c0c', '#181818'],
                ],
            ],
            'indigo' => [
                'key' => 'indigo',
                'name' => 'Indigo Slate',
                'description' => 'Cool slate surfaces with indigo accents and frosted header polish.',
                'swatches' => [
                    'light' => ['#4f46e5', '#f8fafc', '#ffffff'],
                    'dark' => ['#6366f1', '#0f1523', '#151c2c'],
                ],
            ],
            'emerald' => [
                'key' => 'emerald',
                'name' => 'Emerald Forest',
                'description' => 'Crisp sage-tinted canvas with calm emerald and teal accents.',
                'swatches' => [
                    'light' => ['#059669', '#f6faf8', '#ffffff'],
                    'dark' => ['#10b981', '#0d1815', '#13221e'],
                ],
            ],
            'amber' => [
                'key' => 'amber',
                'name' => 'Amber Stone',
                'description' => 'Warm alabaster and charcoal surfaces with terracotta-amber accents.',
                'swatches' => [
                    'light' => ['#c2410c', '#f4f0ea', '#ffffff'],
                    'dark' => ['#f59e0b', '#1a1613', '#221d19'],
                ],
            ],
            'rose' => [
                'key' => 'rose',
                'name' => 'Rose Obsidian',
                'description' => 'Pearl-blush light surfaces and deep plum dark surfaces with rose accents.',
                'swatches' => [
                    'light' => ['#be123c', '#f7eef1', '#ffffff'],
                    'dark' => ['#fb7185', '#181017', '#211720'],
                ],
            ],
        ];
    }

    /**
     * Check whether a theme key is in the supported allowlist.
     *
     * @param string $theme Theme key to validate.
     * @return bool
     */
    public function isValidTheme(string $theme): bool
    {
        return array_key_exists($theme, $this->themes());
    }

    /**
     * Resolve the active admin theme, falling back to the default when missing or invalid.
     *
     * @return string
     */
    public function getActiveTheme(): string
    {
        try {
            $stored = $this->_reader !== null
                ? ($this->_reader)()
                : $this->_readStoredTheme();
        } catch (Throwable) {
            return self::DEFAULT_THEME;
        }

        if (!is_string($stored)) {
            return self::DEFAULT_THEME;
        }

        $normalized = trim($stored);

        return $this->isValidTheme($normalized) ? $normalized : self::DEFAULT_THEME;
    }

    /**
     * Validate and persist the active admin theme.
     *
     * @param string $theme Theme key to persist.
     * @return bool
     */
    public function setActiveTheme(string $theme): bool
    {
        $normalized = trim($theme);

        if (!$this->isValidTheme($normalized)) {
            return false;
        }

        try {
            return $this->_writer !== null
                ? (bool) ($this->_writer)($normalized)
                : $this->_writeStoredTheme($normalized);
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Read the persisted admin theme value from the settings table.
     *
     * @return string|null
     */
    private function _readStoredTheme(): ?string
    {
        $row = AdminSetting::orm()->where('item', self::SETTING_KEY)->first();

        if (!is_object($row) || !isset($row->value) || !is_string($row->value)) {
            return null;
        }

        return $row->value;
    }

    /**
     * Insert or update the admin theme value in the settings table.
     *
     * @param string $theme Validated theme key.
     * @return bool
     */
    private function _writeStoredTheme(string $theme): bool
    {
        $existing = AdminSetting::orm()->where('item', self::SETTING_KEY)->first();

        if ($existing) {
            $result = AdminSetting::orm()->update(
                ['value' => $theme, 'type' => self::SETTING_TYPE],
                ['item' => self::SETTING_KEY]
            );
        } else {
            $result = AdminSetting::orm()->insert([
                'item' => self::SETTING_KEY,
                'value' => $theme,
                'type' => self::SETTING_TYPE,
            ]);
        }

        return (bool) $result->success();
    }
}
