<?php
use App\Utils\Admin\LogViewer;

$this->inject('admin/partials/admin-header');

$indexUrl = (string) route('admin.logs.index');
$downloadUrl = (string) route('admin.logs.download');
$clearUrl = (string) route('admin.logs.clear');
?>

<!-- main -->
<main class="layout<?= getUiStateByKey('compact') == 'compact' ? ' layout-compact' : null ?>" id="js-layout">
    <?php $this->inject('admin/partials/admin-layout-header-n-primary') ?>

    <!-- right -->
    <div class="layout-secondary">
        <!-- block header -->
        <div class="block-header">
            <!-- breadcrumb -->
            <ol class="breadcrumb">
                <li class="breadcrumb-item"><a href="<?= route('admin.home') ?>">Dashboard</a></li>
                <li class="breadcrumb-item active">Logs</li>
            </ol>
            <!-- breadcrumb -->

            <!-- block header container -->
            <div class="block-header-container">
                <div class="block-header-primary">
                    <h5 class="block-header-title">Application Logs (<?= (int) $total ?>)</h5>
                    <p class="block-header-subtitle">
                        <?php if (is_array($selectedFileMeta)) : ?>
                            Viewing <?= escape($selectedFileMeta['name']) ?> (<?= escape($selectedFileMeta['formattedSize']) ?>, updated <?= escape($selectedFileMeta['modifiedAtFormatted']) ?>)
                        <?php else : ?>
                            Inspect application log files
                        <?php endif; ?>
                    </p>
                </div>

                <?php if ($selectedFile !== '') : ?>
                    <div class="block-header-secondary">
                        <nav class="action-menu action-menu-primary">
                            <ul class="action-menu-list">
                                <li class="action-menu-item">
                                    <a href="<?= escape($downloadUrl . '?' . http_build_query(['file' => $selectedFile])) ?>" class="action-menu-link">
                                        <i class="iconoir-download action-menu-icon"></i>
                                        <span class="action-menu-label">Download</span>
                                    </a>
                                </li>
                                <li class="action-menu-item">
                                    <form method="post" action="<?= $clearUrl ?>" class="log-viewer__clear-form">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="file" value="<?= escape($selectedFile) ?>">
                                        <button
                                            type="submit"
                                            class="action-menu-link log-viewer__clear-button"
                                            data-confirm="Clear all entries in this log file? This cannot be undone."
                                        >
                                            <i class="iconoir-trash action-menu-icon"></i>
                                            <span class="action-menu-label">Clear log</span>
                                        </button>
                                    </form>
                                </li>
                            </ul>
                        </nav>
                    </div>
                <?php endif; ?>
            </div>
            <!-- block header container -->
        </div>
        <!-- block header -->

        <?php if (!empty($error_message)) : ?>
            <div class="message message-danger"><?= escape((string) $error_message) ?></div>
            <div class="spacer-20"></div>
        <?php endif; ?>

        <?php if (!empty($success_message)) : ?>
            <div class="message message-success"><?= escape((string) $success_message) ?></div>
            <div class="spacer-20"></div>
        <?php endif; ?>

        <?php if (!empty($isTruncated)) : ?>
            <div class="message message-warning log-viewer__notice">
                Showing entries from the latest <?= escape((string) $scanLimitFormatted) ?> of this file.
                <a href="<?= escape($downloadUrl . '?' . http_build_query(['file' => $selectedFile])) ?>">Download the full log file</a> to inspect older entries.
            </div>
            <div class="spacer-20"></div>
        <?php endif; ?>

        <?php if ($files === []) : ?>
            <div class="message">No log files found.</div>
        <?php else : ?>
            <!-- filter -->
            <div class="block-inline">
                <form action="<?= $indexUrl ?>" class="form block-inline-form" method="get">
                    <div class="form-field">
                        <label for="log-file" class="form-label">File</label>
                        <select name="file" id="log-file" class="form-select">
                            <?php foreach ($files as $file) : ?>
                                <option value="<?= escape($file['name']) ?>"<?= $selectedFile === $file['name'] ? ' selected' : '' ?>>
                                    <?= escape($file['name']) ?> (<?= escape($file['formattedSize']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-field">
                        <label for="log-level" class="form-label">Level</label>
                        <select name="level" id="log-level" class="form-select">
                            <option value="">All levels</option>
                            <?php foreach ($allowedLevels as $levelOption) : ?>
                                <option value="<?= escape($levelOption) ?>"<?= $filters['level'] === $levelOption ? ' selected' : '' ?>>
                                    <?= escape($levelOption) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-field">
                        <label for="log-trace" class="form-label">Trace ID</label>
                        <input
                            type="text"
                            name="trace"
                            id="log-trace"
                            class="form-input"
                            placeholder="Trace ID..."
                            value="<?= escape((string) $filters['trace']) ?>"
                        />
                    </div>

                    <div class="form-field form-field-search">
                        <span class="form-field-search-icon"><i class="icon icon-search"></i></span>
                        <input
                            type="text"
                            name="q"
                            class="form-input"
                            placeholder="Search message or context..."
                            value="<?= escape((string) $filters['q']) ?>"
                        />
                    </div>

                    <div class="form-field">
                        <label for="log-per-page" class="form-label">Per page</label>
                        <select name="per_page" id="log-per-page" class="form-select">
                            <?php foreach ($allowedPerPage as $perPageOption) : ?>
                                <option value="<?= (int) $perPageOption ?>"<?= (int) $filters['per_page'] === (int) $perPageOption ? ' selected' : '' ?>>
                                    <?= (int) $perPageOption ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="block-inline-button-group">
                        <button type="submit" class="button button-primary">Filter</button>
                        <?php if ($hasActiveFilters) : ?>
                            <a href="<?= escape($indexUrl . '?' . http_build_query(['file' => $selectedFile])) ?>" class="button button-outline">Reset filter</a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
            <!-- filter -->

            <!-- content -->
            <div class="table-responsive">
                <table class="table table-primary full-width log-viewer__table">
                    <thead>
                        <tr>
                            <th>Timestamp</th>
                            <th>Level</th>
                            <th>Trace ID</th>
                            <th>Message</th>
                            <th>Context</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($entries as $entry) : ?>
                            <?php
                            $entryLevel = strtoupper((string) $entry['level']);
                            $badgeClass = 'badge log-viewer__level';
                            if (in_array($entryLevel, ['EMERGENCY', 'ALERT', 'CRITICAL', 'ERROR'], true)) {
                                $badgeClass .= ' badge-danger';
                            } elseif ($entryLevel === 'WARNING') {
                                $badgeClass .= ' badge-warning';
                            } elseif (in_array($entryLevel, ['NOTICE', 'INFO'], true)) {
                                $badgeClass .= ' badge-info';
                            } else {
                                $badgeClass .= ' badge-secondary';
                            }

                            $messageText = (string) $entry['message'];
                            $isLongMessage = strlen($messageText) > LogViewer::MAX_LINE_DISPLAY_LENGTH;
                            $displayMessage = $isLongMessage
                                ? LogViewer::truncateUtf8($messageText, LogViewer::MAX_LINE_DISPLAY_LENGTH) . '... (truncated)'
                                : $messageText;

                            $contextText = is_string($entry['contextPretty']) ? $entry['contextPretty'] : '';
                            $isLongContext = $contextText !== '' && strlen($contextText) > LogViewer::MAX_LINE_DISPLAY_LENGTH;
                            $displayContext = $isLongContext
                                ? LogViewer::truncateUtf8($contextText, LogViewer::MAX_LINE_DISPLAY_LENGTH) . "\n... (truncated; download full log to inspect)"
                                : $contextText;
                            ?>
                            <tr>
                                <td class="log-viewer__timestamp"><?= escape((string) ($entry['timestamp'] !== '' ? $entry['timestamp'] : '-')) ?></td>
                                <td><span class="<?= $badgeClass ?>"><?= escape($entryLevel) ?></span></td>
                                <td class="log-viewer__trace">
                                    <?php if ($entry['traceId'] !== '') : ?>
                                        <a
                                            href="<?= escape($indexUrl . '?' . http_build_query(['file' => $selectedFile, 'trace' => $entry['traceId']])) ?>"
                                            class="log-viewer__trace-link"
                                            title="Filter by trace ID"
                                        >
                                            <?= escape((string) $entry['traceId']) ?>
                                        </a>
                                    <?php else : ?>
                                        -
                                    <?php endif; ?>
                                </td>
                                <td class="log-viewer__message"><?= escape($displayMessage) ?></td>
                                <td class="log-viewer__context">
                                    <?php if ($displayContext !== '') : ?>
                                        <details class="log-viewer__details">
                                            <summary class="log-viewer__summary">Context</summary>
                                            <pre class="log-viewer__pre"><?= escape($displayContext) ?></pre>
                                        </details>
                                    <?php else : ?>
                                        -
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>

                        <?php if ($entries === []) : ?>
                            <tr>
                                <td colspan="5">No log entries found.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <?php $this->inject('admin/partials/admin-pagination', ['p_data' => $pagination, 'p_page_numbers' => $pageNumbers]) ?>
            <!-- content -->
        <?php endif; ?>
    </div>
    <!-- right -->
</main>
<!-- main -->

<?php $this->inject('admin/partials/admin-footer') ?>
