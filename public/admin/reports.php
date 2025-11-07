<?php
/**
 * reports.php
 * 
 * Admin Reports Dashboard
 * Location: /public/admin/reports.php
 * 
 * Features:
 * - Appointment Reports (by date range, doctor, status)
 * - Payment Reports (revenue, payment methods)
 * - User Reports (staff, patients, active users)
 * - CSV Export
 */

session_start();
require_once(__DIR__ . '/../../config/config.php');
require_once(__DIR__ . '/../../config/database.php');

// ✅ Check admin authorization
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'admin') {
    header('Location: ' . BASE_URL . '/auth/login.php');
    exit;
}

$reportType = $_GET['type'] ?? 'appointments';
$startDate = $_GET['start_date'] ?? date('Y-m-01');
$endDate = $_GET['end_date'] ?? date('Y-m-d');

// Include header
require_once('../../includes/header.php');
?>

<style>
    .report-filters {
        background: white;
        padding: 1.5rem;
        border-radius: 8px;
        box-shadow: 0 2px 10px rgba(32, 125, 135, 0.1);
        margin-bottom: 2rem;
    }

    .report-stats {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
        gap: 1.5rem;
        margin-bottom: 2rem;
    }

    .stat-card {
        background: white;
        padding: 1.5rem;
        border-radius: 8px;
        box-shadow: 0 2px 10px rgba(32, 125, 135, 0.1);
        text-align: center;
    }

    .stat-card .stat-value {
        font-size: 2rem;
        font-weight: bold;
        color: #207d87;
        margin: 0.5rem 0;
    }

    .stat-card .stat-label {
        font-size: 0.9rem;
        color: #666;
        text-transform: uppercase;
    }

    .report-table {
        background: white;
        border-radius: 8px;
        overflow: hidden;
        box-shadow: 0 2px 10px rgba(32, 125, 135, 0.1);
    }

    .export-btn {
        background: #207d87 !important;
        border: none;
    }

    .export-btn:hover {
        background: #186670 !important;
    }

    .date-range-input {
        max-width: 150px;
    }
</style>

<div class="container-fluid px-4 py-4">
    <!-- Page Header -->
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h1 class="h3">
            <i class="fas fa-chart-bar" style="color: #207d87;"></i> Reports & Analytics
        </h1>
        <button class="btn btn-sm export-btn text-white" id="exportBtn">
            <i class="fas fa-download"></i> Export CSV
        </button>
    </div>

    <!-- Filter Section -->
    <div class="report-filters">
        <form id="reportForm" method="GET" class="row g-3 align-items-end">
            <div class="col-md-3">
                <label class="form-label">Report Type</label>
                <select class="form-select" name="type" id="reportType" onchange="document.getElementById('reportForm').submit()">
                    <option value="appointments" <?= $reportType === 'appointments' ? 'selected' : '' ?>>Appointments</option>
                    <option value="payments" <?= $reportType === 'payments' ? 'selected' : '' ?>>Payments</option>
                    <option value="users" <?= $reportType === 'users' ? 'selected' : '' ?>>Users</option>
                </select>
            </div>

            <div class="col-md-3">
                <label class="form-label">Start Date</label>
                <input type="date" class="form-control date-range-input" name="start_date" value="<?= $startDate ?>">
            </div>

            <div class="col-md-3">
                <label class="form-label">End Date</label>
                <input type="date" class="form-control date-range-input" name="end_date" value="<?= $endDate ?>">
            </div>

            <div class="col-md-3">
                <button type="submit" class="btn" style="background: #207d87; color: white;">
                    <i class="fas fa-filter"></i> Filter
                </button>
            </div>
        </form>
    </div>

    <!-- Statistics Cards -->
    <div class="report-stats" id="statsContainer">
        <!-- Loaded via AJAX -->
    </div>

    <!-- Reports Table -->
    <div class="report-table">
        <table class="table table-hover mb-0" id="reportsTable">
            <thead>
                <!-- Loaded via AJAX -->
            </thead>
            <tbody id="reportsTableBody">
                <!-- Loaded via AJAX -->
            </tbody>
        </table>
    </div>

    <!-- No Data Message -->
    <div id="noDataMessage" style="display:none; text-align: center; padding: 3rem;">
        <i class="fas fa-inbox" style="font-size: 3rem; color: #207d87; margin-bottom: 1rem;"></i>
        <p>No data available for selected criteria</p>
    </div>
</div>

<script>
const reportType = '<?= $reportType ?>';
const startDate = '<?= $startDate ?>';
const endDate = '<?= $endDate ?>';

// Load report data
function loadReport() {
    const url = `<?= BASE_URL ?>/api/report/report_${reportType}.php?start_date=${startDate}&end_date=${endDate}`;
    
    fetch(url)
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                renderReport(data.data, data.stats, data.headers);
            } else {
                showNoData();
            }
        })
        .catch(error => {
            console.error('Error loading report:', error);
            showNoData();
        });
}

function renderReport(data, stats, headers) {
    // Render stats
    const statsHtml = stats.map(stat => `
        <div class="stat-card">
            <div class="stat-label">${stat.label}</div>
            <div class="stat-value">${stat.value}</div>
        </div>
    `).join('');
    
    document.getElementById('statsContainer').innerHTML = statsHtml || '';

    // Render table headers
    const headerHtml = headers.map(h => `<th>${h}</th>`).join('');
    document.querySelector('#reportsTable thead').innerHTML = `<tr>${headerHtml}</tr>`;

    // Render table rows
    if (data && data.length > 0) {
        const rowsHtml = data.map(row => {
            const cells = Object.values(row).map(v => `<td>${v}</td>`).join('');
            return `<tr>${cells}</tr>`;
        }).join('');
        
        document.getElementById('reportsTableBody').innerHTML = rowsHtml;
        document.getElementById('noDataMessage').style.display = 'none';
        document.getElementById('reportsTable').style.display = 'table';
    } else {
        showNoData();
    }
}

function showNoData() {
    document.getElementById('noDataMessage').style.display = 'block';
    document.getElementById('reportsTable').style.display = 'none';
}

// Export to CSV
document.getElementById('exportBtn').addEventListener('click', function() {
    const table = document.getElementById('reportsTable');
    const csv = [];
    
    // Header
    const headers = Array.from(table.querySelectorAll('thead th')).map(th => th.textContent);
    csv.push(headers.join(','));
    
    // Rows
    Array.from(table.querySelectorAll('tbody tr')).forEach(tr => {
        const row = Array.from(tr.querySelectorAll('td')).map(td => `"${td.textContent}"`);
        csv.push(row.join(','));
    });
    
    // Download
    const blob = new Blob([csv.join('\n')], { type: 'text/csv' });
    const url = window.URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = `report-${reportType}-${new Date().toISOString().split('T')[0]}.csv`;
    a.click();
});

// Load on page load
document.addEventListener('DOMContentLoaded', loadReport);
</script>

<?php require_once('../../includes/footer.php'); ?>