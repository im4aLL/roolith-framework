<?php
namespace App\Controllers\Admin;

use App\Core\Log;
use App\Core\Request;
use App\Core\Response;
use App\Core\Storage;
use App\Models\Admin\AdminUser;
use App\Utils\Admin\LogViewer;

/**
 * Admin controller for inspecting, downloading, and clearing application logs.
 */
class AdminLogController extends AdminBaseController
{
    private const FLASH_SUCCESS_KEY = '_admin_log_success';
    private const FLASH_ERROR_KEY = '_admin_log_error';

    private LogViewer $_logViewer;

    /**
     * Create an admin log controller.
     *
     * @param LogViewer|null $logViewer Optional log viewer service for DI/testing.
     */
    public function __construct(?LogViewer $logViewer = null)
    {
        parent::__construct();
        $this->_logViewer = $logViewer ?? new LogViewer();
    }

    /**
     * Display the log viewer page with file list, filters, parsed entries, and pagination.
     *
     * @return string Rendered admin log viewer HTML.
     */
    public function index(): string
    {
        $files = $this->_logViewer->listFiles();
        $requestedFile = $this->_stringInput('file');
        $selectedFile = '';
        $flashError = Storage::getTemp(self::FLASH_ERROR_KEY);
        $errorMessage = is_string($flashError) ? $flashError : '';
        $flashSuccess = Storage::getTemp(self::FLASH_SUCCESS_KEY);
        $successMessage = is_string($flashSuccess) ? $flashSuccess : '';

        if ($requestedFile !== '') {
            if ($this->_logViewer->resolveSafeFilePath($requestedFile) !== null) {
                $selectedFile = $requestedFile;
            } elseif ($errorMessage === '') {
                $errorMessage = 'Requested log file is invalid or unavailable.';
            }
        }

        if ($selectedFile === '' && $files !== []) {
            $selectedFile = $this->_resolveDefaultSelectedFile($files);
        }

        $rawLevel = strtoupper($this->_stringInput('level'));
        $allowedLevels = array_merge(LogViewer::PSR_LEVELS, ['RAW']);
        $level = in_array($rawLevel, $allowedLevels, true) ? $rawLevel : '';
        $trace = $this->_stringInput('trace');
        $searchQuery = $this->_stringInput('q');
        $rawPerPage = (int) Request::input('per_page', LogViewer::DEFAULT_PER_PAGE);
        $perPage = in_array($rawPerPage, LogViewer::ALLOWED_PER_PAGE, true)
            ? $rawPerPage
            : LogViewer::DEFAULT_PER_PAGE;
        $page = max(1, (int) Request::input('page', 1));

        $baseUrl = $this->_buildPaginationBaseUrl($selectedFile, $level, $trace, $searchQuery, $perPage);
        $result = $this->_logViewer->queryEntries(
            $selectedFile,
            [
                'level' => $level,
                'trace' => $trace,
                'q' => $searchQuery,
            ],
            $page,
            $perPage,
            $baseUrl
        );

        $selectedFileMeta = $this->_findFileMeta($files, $selectedFile);
        $hasActiveFilters = $level !== '' || $trace !== '' || $searchQuery !== '' || $perPage !== LogViewer::DEFAULT_PER_PAGE;

        return $this->view('admin/log/admin-log', [
            'title' => 'Application Logs',
            'files' => $files,
            'selectedFile' => $selectedFile,
            'selectedFileMeta' => $selectedFileMeta,
            'entries' => $result['entries'],
            'total' => $result['total'],
            'isTruncated' => $result['isTruncated'],
            'pagination' => $result['pagination'],
            'pageNumbers' => $result['pageNumbers'],
            'filters' => [
                'level' => $level,
                'trace' => $trace,
                'q' => $searchQuery,
                'per_page' => $perPage,
            ],
            'hasActiveFilters' => $hasActiveFilters,
            'allowedLevels' => $allowedLevels,
            'allowedPerPage' => LogViewer::ALLOWED_PER_PAGE,
            'scanLimitFormatted' => LogViewer::formatBytes(LogViewer::MAX_SCAN_BYTES),
            'error_message' => $errorMessage !== '' ? $errorMessage : null,
            'success_message' => $successMessage !== '' ? $successMessage : null,
        ]);
    }

    /**
     * Stream a validated log file as a plain-text download attachment.
     *
     * @return Response Streamed file response or 404 text response.
     */
    public function download(): Response
    {
        $filename = $this->_stringInput('file');
        $path = $this->_logViewer->resolveSafeFilePath($filename);

        if ($path === null) {
            return Response::text('Log file not found.', 404);
        }

        $safeFilename = LogViewer::sanitizeDownloadFilename($filename);
        $headers = [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $safeFilename . '"',
            'X-Content-Type-Options' => 'nosniff',
        ];

        $size = filesize($path);

        if (is_int($size)) {
            $headers['Content-Length'] = (string) $size;
        }

        return Response::streamFile($path, 200, $headers);
    }

    /**
     * Truncate a validated log file and redirect back with an audit log entry.
     *
     * @return Response Redirect response back to the log viewer.
     */
    public function clear(): Response
    {
        $filename = $this->_stringInput('file');
        $path = $this->_logViewer->resolveSafeFilePath($filename);

        if ($path === null) {
            Storage::temp(self::FLASH_ERROR_KEY, 'Invalid or unavailable log file.');

            return Response::redirect(route('admin.logs.index'), 303);
        }

        $cleared = $this->_logViewer->clearFile($filename);

        if ($cleared) {
            $currentUser = AdminUser::current();
            $userEmail = is_object($currentUser) && isset($currentUser->email) && is_string($currentUser->email)
                ? $currentUser->email
                : 'unknown';

            Log::warning('admin cleared log file', [
                'file' => $filename,
                'user' => $userEmail,
            ]);

            Storage::temp(self::FLASH_SUCCESS_KEY, 'Log file "' . $filename . '" cleared.');
        } else {
            Storage::temp(self::FLASH_ERROR_KEY, 'Unable to clear log file "' . $filename . '".');
        }

        $target = route('admin.logs.index') . '?' . http_build_query(['file' => $filename]);

        return Response::redirect($target, 303);
    }

    /**
     * Read a trimmed string query/POST parameter safely.
     *
     * @param string $key Request input key.
     * @return string Trimmed string value or empty string.
     */
    private function _stringInput(string $key): string
    {
        $value = Request::input($key, '');

        return is_string($value) ? trim($value) : '';
    }

    /**
     * Pick the default selected file from available log files.
     *
     * @param array<int, array{name: string, size: int, formattedSize: string, modifiedAt: int, modifiedAtFormatted: string}> $files
     * @return string Selected filename.
     */
    private function _resolveDefaultSelectedFile(array $files): string
    {
        $defaultFile = $this->_logViewer->defaultFile();

        foreach ($files as $file) {
            if ($file['name'] === $defaultFile) {
                return $defaultFile;
            }
        }

        return $files[0]['name'];
    }

    /**
     * Find metadata for the selected filename from the listed files.
     *
     * @param array<int, array{name: string, size: int, formattedSize: string, modifiedAt: int, modifiedAtFormatted: string}> $files
     * @param string $selectedFile Selected filename.
     * @return array{name: string, size: int, formattedSize: string, modifiedAt: int, modifiedAtFormatted: string}|null
     */
    private function _findFileMeta(array $files, string $selectedFile): ?array
    {
        foreach ($files as $file) {
            if ($file['name'] === $selectedFile) {
                return $file;
            }
        }

        return null;
    }

    /**
     * Build the base pagination URL preserving active non-page query parameters.
     *
     * @param string $selectedFile Selected log filename.
     * @param string $level Active level filter.
     * @param string $trace Active trace ID filter.
     * @param string $searchQuery Active search query.
     * @param int $perPage Active per-page limit.
     * @return string Base URL for pagination links.
     */
    private function _buildPaginationBaseUrl(
        string $selectedFile,
        string $level,
        string $trace,
        string $searchQuery,
        int $perPage
    ): string {
        $indexUrl = (string) route('admin.logs.index');
        $params = [];

        if ($selectedFile !== '') {
            $params['file'] = $selectedFile;
        }

        if ($level !== '') {
            $params['level'] = $level;
        }

        if ($trace !== '') {
            $params['trace'] = $trace;
        }

        if ($searchQuery !== '') {
            $params['q'] = $searchQuery;
        }

        if ($perPage !== LogViewer::DEFAULT_PER_PAGE) {
            $params['per_page'] = $perPage;
        }

        return $params !== [] ? $indexUrl . '?' . http_build_query($params) : $indexUrl;
    }
}
