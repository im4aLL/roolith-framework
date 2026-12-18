<?php
namespace App\Utils\Admin;

use App\Core\Logger;
use DirectoryIterator;
use stdClass;
use Throwable;

/**
 * Safe log directory reader, parser, filterer, paginator, and truncator.
 */
class LogViewer
{
    public const MAX_SCAN_BYTES = 2097152;
    public const DEFAULT_PER_PAGE = 50;
    public const ALLOWED_PER_PAGE = [25, 50, 100];
    public const MAX_LINE_DISPLAY_LENGTH = 8192;
    public const PSR_LEVELS = [
        'EMERGENCY',
        'ALERT',
        'CRITICAL',
        'ERROR',
        'WARNING',
        'NOTICE',
        'INFO',
        'DEBUG',
    ];

    private string $_logDirectory;
    private string $_defaultFile;

    /**
     * Create a log viewer for a log directory and default filename.
     *
     * @param string|null $logDirectory Absolute or relative log directory path.
     * @param string|null $defaultFile Default log filename to select when present.
     */
    public function __construct(?string $logDirectory = null, ?string $defaultFile = null)
    {
        $defaultPath = Logger::defaultLogPath();
        $this->_logDirectory = $logDirectory !== null && $logDirectory !== ''
            ? $logDirectory
            : dirname($defaultPath);
        $this->_defaultFile = $defaultFile !== null && $defaultFile !== ''
            ? $defaultFile
            : basename($defaultPath);
    }

    /**
     * Get the configured default log filename.
     *
     * @return string Default log filename.
     */
    public function defaultFile(): string
    {
        return $this->_defaultFile;
    }

    /**
     * List readable log files directly inside the log directory, newest first.
     *
     * @return array<int, array{name: string, size: int, formattedSize: string, modifiedAt: int, modifiedAtFormatted: string}>
     */
    public function listFiles(): array
    {
        $realBaseDir = realpath($this->_logDirectory);

        if ($realBaseDir === false || !is_dir($realBaseDir)) {
            return [];
        }

        try {
            $iterator = new DirectoryIterator($realBaseDir);
        } catch (Throwable) {
            return [];
        }

        $files = [];

        foreach ($iterator as $item) {
            if ($item->isDot() || !$item->isFile()) {
                continue;
            }

            $name = $item->getFilename();

            if ($this->resolveSafeFilePath($name) === null) {
                continue;
            }

            $size = (int) $item->getSize();
            $modifiedAt = (int) $item->getMTime();

            $files[] = [
                'name' => $name,
                'size' => $size,
                'formattedSize' => self::formatBytes($size),
                'modifiedAt' => $modifiedAt,
                'modifiedAtFormatted' => date('Y-m-d H:i:s', $modifiedAt),
            ];
        }

        usort($files, static function (array $a, array $b): int {
            if ($a['modifiedAt'] !== $b['modifiedAt']) {
                return $b['modifiedAt'] <=> $a['modifiedAt'];
            }

            return strcmp($a['name'], $b['name']);
        });

        return $files;
    }

    /**
     * Validate a basename-only log filename and return its canonical path if safe.
     *
     * @param string $filename Untrusted log filename.
     * @return string|null Canonical file path or null when invalid/unreadable.
     */
    public function resolveSafeFilePath(string $filename): ?string
    {
        if (
            $filename === ''
            || str_contains($filename, "\0")
            || str_contains($filename, '/')
            || str_contains($filename, '\\')
            || str_contains($filename, '..')
            || str_starts_with($filename, '.')
            || preg_match('/[\x00-\x1F\x7F]/', $filename) === 1
        ) {
            return null;
        }

        $isAllowedExtension = str_ends_with(strtolower($filename), '.log')
            || ($this->_defaultFile !== '' && $filename === $this->_defaultFile);

        if (!$isAllowedExtension) {
            return null;
        }

        $realBaseDir = realpath($this->_logDirectory);

        if ($realBaseDir === false || !is_dir($realBaseDir)) {
            return null;
        }

        $realCandidate = realpath($realBaseDir . DIRECTORY_SEPARATOR . $filename);

        if ($realCandidate === false || !is_file($realCandidate) || !is_readable($realCandidate)) {
            return null;
        }

        if (
            !str_starts_with($realCandidate, $realBaseDir . DIRECTORY_SEPARATOR)
            || dirname($realCandidate) !== $realBaseDir
        ) {
            return null;
        }

        return $realCandidate;
    }

    /**
     * Read and parse the newest entries from a log file within the scan cap.
     *
     * @param string $filename Log filename.
     * @param int $limit Maximum number of entries to return.
     * @param int $maxBytes Maximum bytes to scan backward from EOF.
     * @return array<int, array{timestamp: string, traceId: string, level: string, message: string, context: array<mixed>|null, contextPretty: string|null, raw: string, isRaw: bool}>
     */
    public function readEntries(string $filename, int $limit = self::DEFAULT_PER_PAGE, int $maxBytes = self::MAX_SCAN_BYTES): array
    {
        $path = $this->resolveSafeFilePath($filename);

        if ($path === null) {
            return [];
        }

        $tail = $this->_readTailLines($path, max(1, $maxBytes));
        $entries = [];
        $max = max(1, $limit);

        foreach ($tail['lines'] as $line) {
            $entries[] = $this->parseLine($line);

            if (count($entries) >= $max) {
                break;
            }
        }

        return $entries;
    }

    /**
     * Query, filter, and paginate log entries from a log file.
     *
     * @param string $filename Log filename.
     * @param array{level?: string, trace?: string, q?: string} $filters Active filter values.
     * @param int $page Requested 1-based page number.
     * @param int $perPage Requested entries per page.
     * @param string $baseUrl Base pagination URL including active non-page query params.
     * @param int $maxBytes Maximum bytes to scan backward from EOF.
     * @return array{entries: array<int, array{timestamp: string, traceId: string, level: string, message: string, context: array<mixed>|null, contextPretty: string|null, raw: string, isRaw: bool}>, total: int, isTruncated: bool, pagination: stdClass, pageNumbers: array<int, int>}
     */
    public function queryEntries(
        string $filename,
        array $filters = [],
        int $page = 1,
        int $perPage = self::DEFAULT_PER_PAGE,
        string $baseUrl = '',
        int $maxBytes = self::MAX_SCAN_BYTES
    ): array {
        $resolvedPerPage = in_array($perPage, self::ALLOWED_PER_PAGE, true)
            ? $perPage
            : self::DEFAULT_PER_PAGE;

        $path = $this->resolveSafeFilePath($filename);

        if ($path === null) {
            return [
                'entries' => [],
                'total' => 0,
                'isTruncated' => false,
                'pagination' => $this->_buildPaginationDetails(0, $resolvedPerPage, 1, $baseUrl),
                'pageNumbers' => [1],
            ];
        }

        $tail = $this->_readTailLines($path, max(1, $maxBytes));
        $levelFilter = strtoupper(trim((string) ($filters['level'] ?? '')));
        $traceFilter = trim((string) ($filters['trace'] ?? ''));
        $queryFilter = trim((string) ($filters['q'] ?? ''));

        $matched = [];

        foreach ($tail['lines'] as $line) {
            $entry = $this->parseLine($line);

            if ($this->_matchesFilters($entry, $levelFilter, $traceFilter, $queryFilter)) {
                $matched[] = $entry;
            }
        }

        $total = count($matched);
        $lastPage = max(1, (int) ceil($total / $resolvedPerPage));
        $currentPage = max(1, min($page, $lastPage));
        $offset = ($currentPage - 1) * $resolvedPerPage;
        $entries = array_slice($matched, $offset, $resolvedPerPage);

        return [
            'entries' => $entries,
            'total' => $total,
            'isTruncated' => $tail['isTruncated'],
            'pagination' => $this->_buildPaginationDetails($total, $resolvedPerPage, $currentPage, $baseUrl),
            'pageNumbers' => $this->_buildPageNumbers($currentPage, $lastPage),
        ];
    }

    /**
     * Parse a single Logger line into structured fields, falling back to RAW.
     *
     * @param string $line Single log line without trailing newline.
     * @return array{timestamp: string, traceId: string, level: string, message: string, context: array<mixed>|null, contextPretty: string|null, raw: string, isRaw: bool}
     */
    public function parseLine(string $line): array
    {
        $cleanLine = $this->_scrubUtf8(rtrim($line, "\r\n"));

        if (preg_match('/^\[(\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})\] \[([^\]]*)\] \[([A-Z]+)\] (.*)$/', $cleanLine, $matches) !== 1) {
            return [
                'timestamp' => '',
                'traceId' => '',
                'level' => 'RAW',
                'message' => $cleanLine,
                'context' => null,
                'contextPretty' => null,
                'raw' => $cleanLine,
                'isRaw' => true,
            ];
        }

        [$message, $context, $contextPretty] = $this->_splitMessageAndContext($matches[4]);

        return [
            'timestamp' => $matches[1],
            'traceId' => $matches[2],
            'level' => $matches[3],
            'message' => $message,
            'context' => $context,
            'contextPretty' => $contextPretty,
            'raw' => $cleanLine,
            'isRaw' => false,
        ];
    }

    /**
     * Safely truncate a log file to zero bytes under an exclusive lock.
     *
     * @param string $filename Log filename.
     * @return bool True on successful truncation, false otherwise.
     */
    public function clearFile(string $filename): bool
    {
        $path = $this->resolveSafeFilePath($filename);

        if ($path === null || !is_writable($path)) {
            return false;
        }

        $handle = $this->_openFile($path, 'c+b');

        if ($handle === false) {
            return false;
        }

        $cleared = false;

        try {
            if (flock($handle, LOCK_EX)) {
                $cleared = ftruncate($handle, 0) && fflush($handle);
                flock($handle, LOCK_UN);
            }
        } finally {
            fclose($handle);
        }

        return $cleared;
    }

    /**
     * Sanitize a log filename for safe use in Content-Disposition headers.
     *
     * @param string $filename Raw filename.
     * @return string Sanitized ASCII filename.
     */
    public static function sanitizeDownloadFilename(string $filename): string
    {
        $sanitized = preg_replace('/[^A-Za-z0-9._-]/', '_', $filename);

        if (!is_string($sanitized) || $sanitized === '' || str_starts_with($sanitized, '.')) {
            return 'app.log';
        }

        return $sanitized;
    }

    /**
     * Format a byte count into a human-readable string.
     *
     * @param int $bytes Byte count.
     * @return string Formatted size string.
     */
    public static function formatBytes(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $value = max(0, $bytes);
        $power = $value > 0 ? (int) floor(log($value, 1024)) : 0;
        $power = min($power, count($units) - 1);
        $scaled = $value / (1024 ** $power);

        if ($power === 0) {
            return $value . ' B';
        }

        return round($scaled, 2) . ' ' . $units[$power];
    }

    /**
     * Truncate a string to at most $maxBytes bytes on a valid UTF-8 boundary.
     *
     * @param string $value Input string.
     * @param int $maxBytes Maximum byte length.
     * @return string Truncated UTF-8 string.
     */
    public static function truncateUtf8(string $value, int $maxBytes): string
    {
        $limit = max(0, $maxBytes);

        if (strlen($value) <= $limit) {
            return $value;
        }

        if (function_exists('mb_strcut')) {
            return mb_strcut($value, 0, $limit, 'UTF-8');
        }

        return substr($value, 0, $limit);
    }

    /**
     * Scrub invalid UTF-8 byte sequences so HTML escaping never drops content.
     *
     * @param string $value Raw string.
     * @return string Valid UTF-8 string.
     */
    private function _scrubUtf8(string $value): string
    {
        if (function_exists('mb_convert_encoding')) {
            return mb_convert_encoding($value, 'UTF-8', 'UTF-8');
        }

        if (function_exists('iconv')) {
            $converted = iconv('UTF-8', 'UTF-8//IGNORE', $value);

            return is_string($converted) ? $converted : $value;
        }

        return $value;
    }

    /**
     * Read lines from the tail of a file in reverse order within a byte cap.
     *
     * @param string $path Canonical readable file path.
     * @param int $maxBytes Maximum bytes to read from EOF.
     * @return array{lines: array<int, string>, isTruncated: bool}
     */
    private function _readTailLines(string $path, int $maxBytes): array
    {
        $handle = $this->_openFile($path, 'rb');

        if ($handle === false) {
            return ['lines' => [], 'isTruncated' => false];
        }

        try {
            $stat = fstat($handle);
            $fileSize = is_array($stat) ? (int) $stat['size'] : 0;

            if ($fileSize <= 0) {
                return ['lines' => [], 'isTruncated' => false];
            }

            $isTruncated = $fileSize > $maxBytes;
            $bytesToRead = $isTruncated ? $maxBytes : $fileSize;
            $offset = $fileSize - $bytesToRead;

            if (fseek($handle, $offset, SEEK_SET) !== 0) {
                return ['lines' => [], 'isTruncated' => false];
            }

            $buffer = '';
            $remaining = $bytesToRead;

            while ($remaining > 0 && !feof($handle)) {
                $chunk = fread($handle, min(65536, $remaining));

                if (!is_string($chunk) || $chunk === '') {
                    break;
                }

                $buffer .= $chunk;
                $remaining -= strlen($chunk);
            }
        } finally {
            fclose($handle);
        }

        if ($isTruncated) {
            $firstNewline = strpos($buffer, "\n");

            if ($firstNewline !== false) {
                $buffer = substr($buffer, $firstNewline + 1);
            }
        }

        $rawLines = explode("\n", str_replace("\r\n", "\n", $buffer));
        $lines = [];

        foreach ($rawLines as $rawLine) {
            if ($rawLine === '') {
                continue;
            }

            $lines[] = $rawLine;
        }

        return [
            'lines' => array_reverse($lines),
            'isTruncated' => $isTruncated,
        ];
    }

    /**
     * Split the remainder of a parsed log line into message and optional JSON context.
     *
     * @param string $rest Line remainder after the [LEVEL] prefix.
     * @return array{0: string, 1: array<mixed>|null, 2: string|null}
     */
    private function _splitMessageAndContext(string $rest): array
    {
        $trimmed = rtrim($rest, ' ');

        if ($trimmed === '') {
            return ['', null, null];
        }

        $lastChar = $trimmed[strlen($trimmed) - 1];

        if ($lastChar !== '}' && $lastChar !== ']') {
            return [$trimmed, null, null];
        }

        $length = strlen($trimmed);

        for ($i = 0; $i < $length - 1; $i++) {
            if ($trimmed[$i] !== ' ') {
                continue;
            }

            $nextChar = $trimmed[$i + 1];

            if ($nextChar !== '{' && $nextChar !== '[') {
                continue;
            }

            $candidate = substr($trimmed, $i + 1);
            $decoded = json_decode($candidate, true);

            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                $pretty = json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

                return [
                    substr($trimmed, 0, $i),
                    $decoded,
                    is_string($pretty) ? $pretty : $candidate,
                ];
            }
        }

        if ($trimmed[0] === '{' || $trimmed[0] === '[') {
            $decoded = json_decode($trimmed, true);

            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                $pretty = json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

                return [
                    '',
                    $decoded,
                    is_string($pretty) ? $pretty : $trimmed,
                ];
            }
        }

        return [$trimmed, null, null];
    }

    /**
     * Check whether a parsed log entry matches active filters.
     *
     * @param array{timestamp: string, traceId: string, level: string, message: string, context: array<mixed>|null, contextPretty: string|null, raw: string, isRaw: bool} $entry
     * @param string $levelFilter Uppercase level filter or empty string.
     * @param string $traceFilter Trace ID filter or empty string.
     * @param string $queryFilter Free-text search filter or empty string.
     * @return bool True when the entry matches all active filters.
     */
    private function _matchesFilters(array $entry, string $levelFilter, string $traceFilter, string $queryFilter): bool
    {
        if ($levelFilter !== '' && strtoupper($entry['level']) !== $levelFilter) {
            return false;
        }

        if ($traceFilter !== '' && !str_starts_with(strtolower($entry['traceId']), strtolower($traceFilter))) {
            return false;
        }

        if ($queryFilter !== '') {
            $haystack = $entry['message'] . ' ' . ($entry['contextPretty'] ?? '') . ' ' . $entry['traceId'] . ' ' . $entry['raw'];

            if (stripos($haystack, $queryFilter) === false) {
                return false;
            }
        }

        return true;
    }

    /**
     * Build a pagination stdClass matching admin-pagination.php expectations.
     *
     * @param int $total Total matched entries.
     * @param int $perPage Entries per page.
     * @param int $currentPage Active 1-based page number.
     * @param string $baseUrl Base URL without page query parameter.
     * @return stdClass Pagination metadata object.
     */
    private function _buildPaginationDetails(int $total, int $perPage, int $currentPage, string $baseUrl): stdClass
    {
        $lastPage = max(1, (int) ceil($total / $perPage));
        $prevPage = max(1, $currentPage - 1);
        $nextPage = min($lastPage, $currentPage + 1);

        $details = new stdClass();
        $details->total = $total;
        $details->perPage = $perPage;
        $details->currentPage = $currentPage;
        $details->lastPage = $lastPage;
        $details->path = $baseUrl;
        $details->firstPageUrl = $this->_pageUrl($baseUrl, 1);
        $details->prevPageUrl = $this->_pageUrl($baseUrl, $prevPage);
        $details->nextPageUrl = $this->_pageUrl($baseUrl, $nextPage);
        $details->lastPageUrl = $this->_pageUrl($baseUrl, $lastPage);

        return $details;
    }

    /**
     * Build a windowed list of page numbers around the current page.
     *
     * @param int $currentPage Active 1-based page number.
     * @param int $lastPage Last 1-based page number.
     * @return array<int, int> Page numbers to display.
     */
    private function _buildPageNumbers(int $currentPage, int $lastPage): array
    {
        $start = max(1, $currentPage - 3);
        $end = min($lastPage, $currentPage + 3);

        return range($start, $end);
    }

    /**
     * Append a page query parameter to a base URL.
     *
     * @param string $baseUrl Base URL.
     * @param int $page 1-based page number.
     * @return string URL with page parameter.
     */
    private function _pageUrl(string $baseUrl, int $page): string
    {
        $separator = str_contains($baseUrl, '?') ? '&' : '?';

        return $baseUrl . $separator . 'page=' . $page;
    }

    /**
     * Open a file without emitting PHP warnings on failure.
     *
     * @param string $path File path.
     * @param string $mode fopen mode.
     * @return resource|false File handle or false on failure.
     */
    private function _openFile(string $path, string $mode)
    {
        set_error_handler(static function (): bool {
            return true;
        });

        try {
            return fopen($path, $mode);
        } finally {
            restore_error_handler();
        }
    }
}
