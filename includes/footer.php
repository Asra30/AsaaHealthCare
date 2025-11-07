        <!-- Page Content Ends Here -->
        </div>

<!-- Footer (Optional) -->
<footer class="footer mt-auto py-3" style="background: white; border-top: 1px solid rgba(32, 125, 135, 0.1); margin-left: 280px;">
    <div class="container-fluid px-4">
        <div class="row align-items-center">
            <div class="col-md-6">
                <p class="mb-0 text-muted">
                    <small>
                        &copy; <?= date('Y') ?> ASAA Healthcare. All rights reserved.
                    </small>
                </p>
            </div>
            <div class="col-md-6 text-end">
                <small class="text-muted">
                    <i class="fas fa-shield-alt me-1"></i>
                    Secure & Confidential Healthcare Platform
                </small>
            </div>
        </div>
    </div>
</footer>

<!-- Bootstrap JavaScript -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

<!-- jQuery -->
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>

<!-- Common JavaScript Functions -->
<script>
    // CSRF Token Management
    function getCSRFToken() {
        return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || 
               document.querySelector('input[name="csrf_token"]')?.value || '';
    }

    // Toast Notifications
    function showToast(message, type = 'info', duration = 5000) {
        const toastContainer = getToastContainer();
        const toastId = 'toast-' + Date.now();

        const bgClass = {
            'success': 'bg-success',
            'error': 'bg-danger', 
            'warning': 'bg-warning',
            'info': 'bg-info'
        }[type] || 'bg-info';

        const iconClass = {
            'success': 'fas fa-check-circle',
            'error': 'fas fa-exclamation-triangle',
            'warning': 'fas fa-exclamation-circle', 
            'info': 'fas fa-info-circle'
        }[type] || 'fas fa-info-circle';

        const toastHtml = `
            <div id="${toastId}" class="toast align-items-center text-white border-0 ${bgClass}" role="alert" style="border-radius: 12px;">
                <div class="d-flex">
                    <div class="toast-body fw-bold">
                        <i class="${iconClass} me-2"></i>
                        ${message}
                    </div>
                    <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
                </div>
            </div>
        `;

        toastContainer.insertAdjacentHTML('beforeend', toastHtml);

        const toastElement = document.getElementById(toastId);
        const toast = new bootstrap.Toast(toastElement, { delay: duration });
        toast.show();

        // Auto remove from DOM after hiding
        toastElement.addEventListener('hidden.bs.toast', () => {
            toastElement.remove();
        });
    }

    function getToastContainer() {
        let container = document.getElementById('toastContainer');
        if (!container) {
            container = document.createElement('div');
            container.id = 'toastContainer';
            container.className = 'toast-container position-fixed top-0 end-0 p-3';
            container.style.zIndex = '1100';
            document.body.appendChild(container);
        }
        return container;
    }

    // Loading States for Forms
    function setLoadingState(button, loading = true) {
        if (loading) {
            button.disabled = true;
            const originalText = button.innerHTML;
            button.dataset.originalText = originalText;
            button.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Processing...';
        } else {
            button.disabled = false;
            button.innerHTML = button.dataset.originalText || button.innerHTML;
        }
    }

    // AJAX Helper Function
    function makeAjaxRequest(url, options = {}) {
        const defaults = {
            method: 'GET',
            headers: {
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            }
        };

        // Add CSRF token for POST requests
        if (options.method === 'POST' || options.method === 'PUT' || options.method === 'DELETE') {
            const csrfToken = getCSRFToken();
            if (csrfToken) {
                defaults.headers['X-CSRF-Token'] = csrfToken;
            }
        }

        const config = { ...defaults, ...options };

        return fetch(url, config)
            .then(response => {
                if (!response.ok) {
                    throw new Error(`HTTP error! status: ${response.status}`);
                }
                return response.json();
            })
            .catch(error => {
                console.error('AJAX request failed:', error);
                showToast('Request failed. Please try again.', 'error');
                throw error;
            });
    }

    // Form Validation Helpers
    function validateRequired(form) {
        const requiredFields = form.querySelectorAll('[required]');
        let isValid = true;

        requiredFields.forEach(field => {
            if (!field.value.trim()) {
                field.classList.add('is-invalid');
                isValid = false;
            } else {
                field.classList.remove('is-invalid');
            }
        });

        return isValid;
    }

    // Auto-hide alerts after 5 seconds
    document.addEventListener('DOMContentLoaded', function() {
        const alerts = document.querySelectorAll('.alert:not(.alert-permanent)');
        alerts.forEach(alert => {
            setTimeout(() => {
                const bsAlert = new bootstrap.Alert(alert);
                bsAlert.close();
            }, 5000);
        });
    });

    // Enhanced form submission with loading states
    document.addEventListener('DOMContentLoaded', function() {
        const forms = document.querySelectorAll('form[data-loading="true"]');
        forms.forEach(form => {
            form.addEventListener('submit', function(e) {
                if (!validateRequired(form)) {
                    e.preventDefault();
                    showToast('Please fill all required fields', 'warning');
                    return;
                }

                const submitBtn = form.querySelector('button[type="submit"], input[type="submit"]');
                if (submitBtn) {
                    setLoadingState(submitBtn, true);

                    // Reset loading state after 10 seconds as failsafe
                    setTimeout(() => {
                        setLoadingState(submitBtn, false);
                    }, 10000);
                }
            });
        });
    });

    // Smooth scrolling for anchor links
    document.addEventListener('DOMContentLoaded', function() {
        document.querySelectorAll('a[href^="#"]').forEach(anchor => {
            anchor.addEventListener('click', function(e) {
                e.preventDefault();
                const target = document.querySelector(this.getAttribute('href'));
                if (target) {
                    target.scrollIntoView({
                        behavior: 'smooth',
                        block: 'start'
                    });
                }
            });
        });
    });

    // Mobile sidebar toggle (if needed)
    function toggleSidebar() {
        const sidebar = document.querySelector('.sidebar');
        const mainContent = document.querySelector('.main-content');

        if (window.innerWidth <= 768) {
            sidebar.style.transform = sidebar.style.transform === 'translateX(-100%)' ? 'translateX(0)' : 'translateX(-100%)';
        }
    }

    // Auto-refresh functionality for dashboards (optional)
    function enableAutoRefresh(interval = 300000) { // 5 minutes default
        if (document.querySelector('.dashboard, [data-auto-refresh="true"]')) {
            setInterval(() => {
                if (document.hasFocus()) {
                    // Only refresh if user is active
                    const currentUrl = window.location.href;
                    fetch(currentUrl, {
                        headers: {
                            'X-Requested-With': 'XMLHttpRequest'
                        }
                    })
                    .then(() => {
                        console.log('Dashboard data refreshed');
                    })
                    .catch(() => {
                        console.log('Auto-refresh failed');
                    });
                }
            }, interval);
        }
    }

    // Initialize auto-refresh on dashboard pages
    document.addEventListener('DOMContentLoaded', function() {
        if (document.querySelector('.dashboard, [data-auto-refresh="true"]')) {
            enableAutoRefresh();
        }
    });

    // Print functionality
    function printPage() {
        window.print();
    }

    // Export table to CSV
    function exportTableToCSV(tableId, filename = 'export.csv') {
        const table = document.getElementById(tableId);
        if (!table) return;

        let csv = [];
        const rows = table.querySelectorAll('tr');

        rows.forEach(row => {
            const cols = row.querySelectorAll('td, th');
            const rowData = Array.from(cols).map(col => {
                return '"' + col.textContent.trim().replace(/"/g, '""') + '"';
            });
            csv.push(rowData.join(','));
        });

        const csvContent = csv.join('\n');
        const blob = new Blob([csvContent], { type: 'text/csv' });
        const url = window.URL.createObjectURL(blob);

        const a = document.createElement('a');
        a.href = url;
        a.download = filename;
        a.click();

        window.URL.revokeObjectURL(url);
    }

    // Session timeout warning (25 minutes)
    let sessionWarningShown = false;
    setTimeout(() => {
        if (!sessionWarningShown) {
            sessionWarningShown = true;
            showToast('Your session will expire in 5 minutes. Please save your work.', 'warning', 8000);
        }
    }, 25 * 60 * 1000);
</script>

<!-- Mobile responsive footer -->
<style>
    @media (max-width: 768px) {
        .footer {
            margin-left: 0 !important;
        }

        .footer .col-md-6 {
            text-align: center !important;
            margin-bottom: 0.5rem;
        }
    }
</style>
</body>
</html>