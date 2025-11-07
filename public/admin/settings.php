<?php
/**
 * settings.php
 * 
 * Admin Settings & Configuration Page
 * Location: /public/admin/settings.php
 */

session_start();
require_once(__DIR__ . '/../../config/config.php');
require_once(__DIR__ . '/../../config/database.php');

// ✅ Check admin authorization
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'admin') {
    header('Location: ' . BASE_URL . '/auth/login.php');
    exit;
}

// Get current settings
$settings = [
    'site_name' => 'ASAA Healthcare',
    'site_email' => 'asaahealth@gmail.com',
    'site_phone' => '+94 77 123 4567',
    'site_address' => 'Dematagoda, Sri Lanka',
    'appointment_duration' => 60,
    'max_patients_per_slot' => 1,
    'working_hours_start' => '08:00',
    'working_hours_end' => '22:00',
    'enable_email_notifications' => true,
    'enable_sms_notifications' => false
];

// Include header
require_once('../../includes/header.php');
?>

<style>
    .settings-container {
        max-width: 1000px;
        margin: 0 auto;
    }

    .settings-section {
        background: white;
        padding: 2rem;
        border-radius: 8px;
        box-shadow: 0 2px 10px rgba(32, 125, 135, 0.1);
        margin-bottom: 2rem;
    }

    .settings-section h4 {
        color: #207d87;
        border-bottom: 2px solid #207d87;
        padding-bottom: 0.5rem;
        margin-bottom: 1.5rem;
    }

    .form-group {
        margin-bottom: 1.5rem;
    }

    .form-group label {
        font-weight: 600;
        color: #343a40;
        margin-bottom: 0.5rem;
    }

    .form-group input,
    .form-group select,
    .form-group textarea {
        border-radius: 8px;
        border: 1px solid #dee2e6;
    }

    .form-group input:focus,
    .form-group select:focus,
    .form-group textarea:focus {
        border-color: #207d87;
        box-shadow: 0 0 0 0.2rem rgba(32, 125, 135, 0.25);
    }

    .save-btn {
        background: #207d87 !important;
        border: none;
    }

    .save-btn:hover {
        background: #186670 !important;
    }

    .toggle-switch {
        position: relative;
        display: inline-block;
        width: 50px;
        height: 24px;
    }

    .toggle-switch input {
        opacity: 0;
        width: 0;
        height: 0;
    }

    .slider {
        position: absolute;
        cursor: pointer;
        top: 0;
        left: 0;
        right: 0;
        bottom: 0;
        background-color: #ccc;
        transition: .4s;
        border-radius: 24px;
    }

    .slider:before {
        position: absolute;
        content: "";
        height: 18px;
        width: 18px;
        left: 3px;
        bottom: 3px;
        background-color: white;
        transition: .4s;
        border-radius: 50%;
    }

    input:checked + .slider {
        background-color: #207d87;
    }

    input:checked + .slider:before {
        transform: translateX(26px);
    }
</style>

<div class="container-fluid px-4 py-4">
    <div class="settings-container">
        <!-- Page Header -->
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h1 class="h3">
                <i class="fas fa-cog" style="color: #207d87;"></i> System Settings
            </h1>
            <div class="mb-3">
        <a href="backup.php" class="mt-3 d-flex align-items-center gap-2 text-decoration-none btn btn-primary">
            <i class="fas fa-hdd"></i> Backup Database
        </a>
    </div>
        </div>

        <form id="settingsForm">
            <!-- General Settings -->
            <div class="settings-section">
                <h4><i class="fas fa-info-circle"></i> General Settings</h4>
                
                <div class="row">
                    <div class="col-md-6">
                        <div class="form-group">
                            <label>Site Name</label>
                            <input type="text" class="form-control" name="site_name" value="<?= $settings['site_name'] ?>" required>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group">
                            <label>Site Email</label>
                            <input type="email" class="form-control" name="site_email" value="<?= $settings['site_email'] ?>" required>
                        </div>
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-6">
                        <div class="form-group">
                            <label>Contact Phone</label>
                            <input type="text" class="form-control" name="site_phone" value="<?= $settings['site_phone'] ?>">
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group">
                            <label>Location Address</label>
                            <input type="text" class="form-control" name="site_address" value="<?= $settings['site_address'] ?>">
                        </div>
                    </div>
                </div>
            </div>

            <!-- Appointment Settings -->
            <div class="settings-section">
                <h4><i class="fas fa-calendar"></i> Appointment Settings</h4>
                
                <div class="row">
                    <div class="col-md-6">
                        <div class="form-group">
                            <label>Appointment Duration (minutes)</label>
                            <input type="number" class="form-control" name="appointment_duration" value="<?= $settings['appointment_duration'] ?>" min="15" max="120">
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group">
                            <label>Max Patients per Time Slot</label>
                            <input type="number" class="form-control" name="max_patients_per_slot" value="<?= $settings['max_patients_per_slot'] ?>" min="1" max="20">
                        </div>
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-6">
                        <div class="form-group">
                            <label>Working Hours Start</label>
                            <input type="time" class="form-control" name="working_hours_start" value="<?= $settings['working_hours_start'] ?>">
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group">
                            <label>Working Hours End</label>
                            <input type="time" class="form-control" name="working_hours_end" value="<?= $settings['working_hours_end'] ?>">
                        </div>
                    </div>
                </div>
            </div>

            <!-- Notification Settings -->
            <div class="settings-section">
                <h4><i class="fas fa-bell"></i> Notification Settings</h4>
                
                <div class="form-group">
                    <div class="d-flex justify-content-between align-items-center">
                        <label style="margin-bottom: 0;">Enable Email Notifications</label>
                        <label class="toggle-switch">
                            <input type="checkbox" name="enable_email_notifications" <?= $settings['enable_email_notifications'] ? 'checked' : '' ?>>
                            <span class="slider"></span>
                        </label>
                    </div>
                </div>

                <div class="form-group">
                    <div class="d-flex justify-content-between align-items-center">
                        <label style="margin-bottom: 0;">Enable SMS Notifications</label>
                        <label class="toggle-switch">
                            <input type="checkbox" name="enable_sms_notifications" <?= $settings['enable_sms_notifications'] ? 'checked' : '' ?>>
                            <span class="slider"></span>
                        </label>
                    </div>
                </div>
            </div>

            <!-- Action Buttons -->
            <div class="d-flex gap-2 justify-content-end">
                <button type="reset" class="btn btn-outline-secondary">
                    <i class="fas fa-redo"></i> Reset
                </button>
                <button type="submit" class="btn save-btn text-white">
                    <i class="fas fa-save"></i> Save Settings
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Toast Notification -->
<div class="toast-container position-fixed bottom-0 end-0 p-3">
    <div id="settingsToast" class="toast" role="alert">
        <div class="toast-body bg-success text-white">
            <i class="fas fa-check-circle"></i> Settings saved successfully!
        </div>
    </div>
</div>

<script>
document.getElementById('settingsForm').addEventListener('submit', async function(e) {
    e.preventDefault();
    
    const formData = new FormData(this);
    const data = Object.fromEntries(formData);
    
    try {
        const response = await fetch('<?= BASE_URL ?>/api/settings/save_settings.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json'
            },
            body: JSON.stringify(data)
        });
        
        const result = await response.json();
        
        if (result.success) {
            // Show toast
            const toast = new bootstrap.Toast(document.getElementById('settingsToast'));
            toast.show();
        } else {
            alert('Error saving settings: ' + result.message);
        }
    } catch (error) {
        console.error('Error:', error);
        alert('Error saving settings');
    }
});
</script>

<?php require_once('../../includes/footer.php'); ?>