<?php

/**
 * backup.php
 * * Admin Database Backup Management Page
 * Location: /public/admin/backup.php
 */

session_start();
require_once(__DIR__ . '/../../config/config.php');
require_once(__DIR__ . '/../../config/database.php');

// ✅ Check admin authorization
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'admin') {
    header('Location: ' . BASE_URL . '/auth/login.php');
    exit;
}

// Get backup directory info
$backupDir = __DIR__ . '/../../backups';
$lastBackup = null;


if (is_dir($backupDir)) {
    $files = scandir($backupDir, SCANDIR_SORT_DESCENDING);
    $files = array_filter($files, function ($f) {
        return strpos($f, '.sql') !== false;
    });

    if (!empty($files)) {
        $lastFile = reset($files);
        $lastBackup = [
            'file' => $lastFile,
            'date' => date('d-m-Y H:i', filemtime($backupDir . '/' . $lastFile)),
            'size' => number_format(filesize($backupDir . '/' . $lastFile) / 1024 / 1024, 2) . ' MB'
        ];
    }
}

// Include header
require_once('../../includes/header.php');
?>

<style>
    .backup-container {
        max-width: 900px;
        margin: 0 auto;
    }

    .backup-card {
        background: white;
        padding: 2rem;
        border-radius: 8px;
        box-shadow: 0 2px 10px rgba(32, 125, 135, 0.1);
        margin-bottom: 2rem;
    }

    .backup-card h4 {
        color: #207d87;
        margin-bottom: 1.5rem;
        border-bottom: 2px solid #207d87;
        padding-bottom: 0.5rem;
    }

    .btn-backup {
        background: #207d87 !important;
        border: none;
        color: white;
        padding: 0.75rem 2rem;
        font-weight: 600;
    }

    .btn-backup:hover {
        background: #186670 !important;
        color: white;
    }

    .btn-download {
        background: #198754 !important;
        border: none;
        color: white;
    }

    .btn-download:hover {
        background: #157347 !important;
        color: white;
    }

    .backup-info {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
        gap: 1.5rem;
        margin-bottom: 1.5rem;
    }

    .info-box {
        background: #f8f9fa;
        padding: 1rem;
        border-radius: 8px;
        border-left: 4px solid #207d87;
    }

    .info-box strong {
        display: block;
        color: #207d87;
        margin-bottom: 0.5rem;
    }

    .info-box span {
        color: #666;
        font-size: 0.9rem;
    }

    .backup-list {
        list-style: none;
        padding: 0;
        margin: 0;
    }

    .backup-item {
        background: #f8f9fa;
        padding: 1rem;
        border-radius: 8px;
        margin-bottom: 0.75rem;
        display: flex;
        justify-content: space-between;
        align-items: center;
    }

    .backup-item-info strong {
        display: block;
        margin-bottom: 0.25rem;
    }

    .backup-item-info small {
        color: #999;
    }

    .loader {
        display: none;
        margin-right: 0.5rem;
    }

    .loader.active {
        display: inline-block;
    }

    .success-message {
        display: none;
        background: #d4edda;
        border: 1px solid #c3e6cb;
        color: #155724;
        padding: 1rem;
        border-radius: 8px;
        margin-bottom: 1.5rem;
    }

    .error-message {
        display: none;
        background: #f8d7da;
        border: 1px solid #f5c6cb;
        color: #721c24;
        padding: 1rem;
        border-radius: 8px;
        margin-bottom: 1.5rem;
    }
</style>

<div class="container-fluid px-4 py-4">
    <div class="backup-container">
        <div class="mb-4">
            <h1 class="h3">
                <i class="fas fa-database" style="color: #207d87;"></i> Database Backup
            </h1>
            <p class="text-muted">Manage database backups and ensure data safety</p>
        </div>

        <div id="successMessage" class="success-message">
            <i class="fas fa-check-circle"></i> <span id="successText"></span>
        </div>
        <div id="errorMessage" class="error-message">
            <i class="fas fa-exclamation-circle"></i> <span id="errorText"></span>
        </div>

        <div class="backup-card">
            <h4><i class="fas fa-info-circle"></i> Backup Status</h4>

            <div class="backup-info">
                <div class="info-box">
                    <strong>Database</strong>
                    <span><?= DB_NAME ?></span>
                </div>
                <div class="info-box">
                    <strong>Host</strong>
                    <span><?= DB_HOST ?></span>
                </div>
                <?php if ($lastBackup): ?>
                    <div class="info-box">
                        <strong>Last Backup</strong>
                        <span><?= $lastBackup['date'] ?></span>
                    </div>
                    <div class="info-box">
                        <strong>Size</strong>
                        <span><?= $lastBackup['size'] ?></span>
                    </div>
                <?php else: ?>
                    <div class="info-box">
                        <strong>Last Backup</strong>
                        <span style="color: #dc3545;">No backups yet</span>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="backup-card">
            <h4><i class="fas fa-download"></i> Backup Actions</h4>

            <div class="d-grid gap-2 d-sm-flex">
                <button id="backupBtn" class="btn btn-backup" type="button">
                    <span class="loader" id="backupLoader">
                        <span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span>
                    </span>
                    <i class="fas fa-download"></i> Create Backup
                </button>

                <?php if ($lastBackup): ?>
                    <a href="<?= BASE_URL ?>/api/backup/download_backup.php?file=<?= urlencode($lastBackup['file']) ?>" class="btn btn-download">
                        <i class="fas fa-file-download"></i> Download Last Backup
                    </a>
                <?php endif; ?>
            </div>
        </div>

        <?php if (is_dir($backupDir)): ?>
            <div class="backup-card">
                <h4><i class="fas fa-history"></i> Recent Backups</h4>

                <?php
                $backupFiles = array_filter(
                    scandir($backupDir, SCANDIR_SORT_DESCENDING),
                    function ($f) {
                        return strpos($f, '.sql') !== false;
                    }
                );

                if (!empty($backupFiles)):
                    $backupFiles = array_slice($backupFiles, 0, 10);
                ?>
                    <ul class="backup-list">
                        <?php foreach ($backupFiles as $file): ?>
                            <li class="backup-item">
                                <div class="backup-item-info">
                                    <strong><?= htmlspecialchars($file) ?></strong>
                                    <small>
                                        <?= date('d-m-Y H:i', filemtime($backupDir . '/' . $file)) ?>
                                        • <?= number_format(filesize($backupDir . '/' . $file) / 1024 / 1024, 2) ?> MB
                                    </small>
                                </div>
                                <a href="<?= BASE_URL ?>/api/backup/download_backup.php?file=<?= urlencode($file) ?>"
                                    class="btn btn-sm btn-download" title="Download">
                                    <i class="fas fa-download"></i>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php else: ?>
                    <p class="text-muted">No backups available yet</p>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <div class="backup-card">
            <h4><i class="fas fa-shield-alt"></i> Backup Information</h4>
            <ul style="margin: 0;">
                <li>✅ Backups are stored in <code>C:\xampp\htdocs\asaa_healthcare\backups</code></li>
                <li>✅ Each backup contains complete database structure and data</li>
                <li>✅ Backups are created as SQL files (.sql format)</li>
                <li>✅ Download and store backups in a safe location regularly</li>
                <li>✅ Keep multiple backup copies for disaster recovery</li>
            </ul>
        </div>
    </div>
</div>

<script>
    document.getElementById('backupBtn').addEventListener('click', async function() {
        const btn = this;
        const loader = document.getElementById('backupLoader');

        btn.disabled = true;
        loader.classList.add('active');

        try {
            const response = await fetch('<?= BASE_URL ?>/api/backup/create_backup.php', {
                method: 'POST'
            });

            const result = await response.json();

            if (result.success) {
                showMessage('success', 'Backup created successfully! Download started.');
                // Trigger download
                setTimeout(() => {
                    window.location.href = '<?= BASE_URL ?>/api/download_backup.php?file=' + encodeURIComponent(result.file);
                    location.reload();
                }, 1000);
            } else {
                showMessage('error', 'Error creating backup: ' + result.message);
            }
        } catch (error) {
            console.error('Error:', error);
            showMessage('error', 'Error creating backup');
        } finally {
            btn.disabled = false;
            loader.classList.remove('active');
        }
    });

    function showMessage(type, text) {
        const successDiv = document.getElementById('successMessage');
        const errorDiv = document.getElementById('errorMessage');

        if (type === 'success') {
            document.getElementById('successText').textContent = text;
            successDiv.style.display = 'block';
            errorDiv.style.display = 'none';
            setTimeout(() => {
                successDiv.style.display = 'none';
            }, 5000);
        } else {
            document.getElementById('errorText').textContent = text;
            errorDiv.style.display = 'block';
            successDiv.style.display = 'none';
            setTimeout(() => {
                errorDiv.style.display = 'none';
            }, 5000);
        }
    }
</script>

<?php require_once('../../includes/footer.php'); ?>