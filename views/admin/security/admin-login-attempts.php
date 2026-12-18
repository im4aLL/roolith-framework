<?php $this->inject('admin/partials/admin-header') ?>

<!-- main -->
<main class="layout<?= getUiStateByKey('compact') == 'compact' ? ' layout-compact' : null ?>" id="js-layout">
    <?php $this->inject('admin/partials/admin-layout-header-n-primary') ?>

    <!-- right -->
    <div class="layout-secondary">
        <div class="block-header">
            <!-- breadcrumb -->
            <ol class="breadcrumb">
                <li class="breadcrumb-item"><a href="<?= route('admin.home') ?>">Dashboard</a></li>
                <li class="breadcrumb-item active">Login Activity</li>
            </ol>
            <!-- breadcrumb -->

            <!-- block header container -->
            <div class="block-header-container">
                <div class="block-header-primary">
                    <h5 class="block-header-title">Login Activity (<?= (int) $total ?>)</h5>
                    <p class="block-header-subtitle">Audit log of admin authentication attempts</p>
                </div>
            </div>
            <!-- block header container -->
        </div>

        <div class="button-bundle">
            <?php
            $filterOptions = [
                'all' => 'All',
                'failed' => 'Failed',
                'locked' => 'Locked',
                'success' => 'Success',
            ];
            $baseUrl = route('admin.security.loginAttempts');
            ?>
            <?php foreach ($filterOptions as $key => $label) : ?>
                <?php
                $href = $key === 'all' ? $baseUrl : $baseUrl . '?status=' . urlencode($key);
                $btnClass = $status === $key ? 'button button-primary button-small' : 'button button-small';
                ?>
                <a href="<?= $href ?>" class="<?= $btnClass ?>"><?= $label ?></a>
            <?php endforeach; ?>
        </div>

        <div class="spacer-20"></div>

        <!-- content -->
        <div class="table-responsive">
            <table class="table table-primary full-width">
                <thead>
                    <tr>
                        <th>Status</th>
                        <th>Email</th>
                        <th>IP Address</th>
                        <th>Reason</th>
                        <th>User Agent</th>
                        <th>Time</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($attempts->data as $attempt) : ?>
                        <?php
                        $attemptStatus = (string) ($attempt->status ?? '');
                        $badgeClass = 'badge';
                        if ($attemptStatus === 'failed') {
                            $badgeClass .= ' badge-warning';
                        } elseif ($attemptStatus === 'locked') {
                            $badgeClass .= ' badge-danger';
                        } elseif ($attemptStatus === 'success') {
                            $badgeClass .= ' badge-success';
                        }
                        ?>
                        <tr>
                            <td><span class="<?= $badgeClass ?>"><?= escape($attemptStatus) ?></span></td>
                            <td><?= escape((string) ($attempt->email ?? '')) ?></td>
                            <td><code><?= escape((string) ($attempt->ip_address ?? '')) ?></code></td>
                            <td><?= escape((string) ($attempt->reason ?? '-')) ?></td>
                            <td><?= escape((string) ($attempt->user_agent ?? '-')) ?></td>
                            <td><?= escape((string) ($attempt->created_at ?? '')) ?></td>
                        </tr>
                    <?php endforeach; ?>

                    <?php if ((int) $total === 0) : ?>
                        <tr>
                            <td colspan="6">No login attempts recorded yet.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <?php $this->inject('admin/partials/admin-pagination', ['p_data' => $attempts, 'p_page_numbers' => $pageNumbers]) ?>
        <!-- content -->
    </div>
    <!-- right -->
</main>
<!-- main -->

<?php $this->inject('admin/partials/admin-footer') ?>
