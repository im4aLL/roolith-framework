<?php

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Core\Storage;
use App\Services\Admin\AdminThemeManager;

/**
 * Admin controller for viewing and selecting the default admin panel theme.
 */
class AdminThemeController extends AdminBaseController
{
    private const FLASH_SUCCESS_KEY = '_admin_theme_success';
    private const FLASH_ERROR_KEY = '_admin_theme_error';

    private AdminThemeManager $_themeManager;

    /**
     * Create an admin theme controller.
     *
     * @param AdminThemeManager|null $themeManager Optional theme manager service for DI/testing.
     */
    public function __construct(?AdminThemeManager $themeManager = null)
    {
        parent::__construct();
        $this->_themeManager = $themeManager ?? new AdminThemeManager();
    }

    /**
     * Display the admin theme selector page.
     *
     * @return string Rendered admin theme selector HTML.
     */
    public function index(): string
    {
        $flashSuccess = Storage::getTemp(self::FLASH_SUCCESS_KEY);
        $flashError = Storage::getTemp(self::FLASH_ERROR_KEY);

        return $this->view('admin/theme/admin-theme', [
            'title' => 'Themes',
            'themes' => $this->_themeManager->themes(),
            'activeTheme' => $this->_themeManager->getActiveTheme(),
            'success_message' => is_string($flashSuccess) && $flashSuccess !== '' ? $flashSuccess : null,
            'error_message' => is_string($flashError) && $flashError !== '' ? $flashError : null,
        ]);
    }

    /**
     * Validate and persist the selected default admin theme.
     *
     * @return Response Redirect response back to the theme selector.
     */
    public function update(): Response
    {
        $rawTheme = Request::input('theme', '');
        $theme = is_string($rawTheme) ? trim($rawTheme) : '';

        if (!$this->_themeManager->isValidTheme($theme)) {
            Storage::temp(self::FLASH_ERROR_KEY, 'Invalid theme selected.');

            return Response::redirect((string) route('admin.themes.index'), 303);
        }

        if ($this->_themeManager->setActiveTheme($theme)) {
            $themes = $this->_themeManager->themes();
            $themeName = $themes[$theme]['name'] ?? $theme;
            Storage::temp(self::FLASH_SUCCESS_KEY, 'Default admin theme updated to "' . $themeName . '".');
        } else {
            Storage::temp(self::FLASH_ERROR_KEY, 'Unable to save default admin theme.');
        }

        return Response::redirect((string) route('admin.themes.index'), 303);
    }
}
