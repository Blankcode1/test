<?php
// Include email validator
require_once 'includes/email_validator.php';

// Start session for tracking email counts
session_start();

// Create required directories if they don't exist
if (!is_dir('tracking')) {
    mkdir('tracking', 0777, true);
}
if (!is_dir('tracking/data')) {
    mkdir('tracking/data', 0777, true);
}

// Initialize settings if not set
if (!isset($_SESSION['enable_tracking'])) {
    $_SESSION['enable_tracking'] = true; // Enabled by default
}
if (!isset($_SESSION['check_disposable'])) {
    $_SESSION['check_disposable'] = true; // Enabled by default
}

// Handle tracking toggle
if (isset($_GET['toggle_tracking'])) {
    $_SESSION['enable_tracking'] = !$_SESSION['enable_tracking'];
    header('Location: ' . $_SERVER['PHP_SELF']);
    exit;
}

// Handle disposable email check toggle
if (isset($_GET['toggle_disposable'])) {
    $_SESSION['check_disposable'] = !$_SESSION['check_disposable'];
    header('Location: ' . $_SERVER['PHP_SELF']);
    exit;
}

// Initialize session variables if not set
if (!isset($_SESSION['success_count'])) {
    $_SESSION['success_count'] = 0;
}
if (!isset($_SESSION['failed_count'])) {
    $_SESSION['failed_count'] = 0;
}
if (!isset($_SESSION['total_emails'])) {
    $_SESSION['total_emails'] = 0;
}
if (!isset($_SESSION['last_sent_time'])) {
    $_SESSION['last_sent_time'] = '';
}
if (!isset($_SESSION['is_paused'])) {
    $_SESSION['is_paused'] = false;
}
if (!isset($_SESSION['current_index'])) {
    $_SESSION['current_index'] = 0;
}
if (!isset($_SESSION['emails_data'])) {
    $_SESSION['emails_data'] = [];
}
if (!isset($_SESSION['smtp_data'])) {
    $_SESSION['smtp_data'] = [];
}
if (!isset($_SESSION['from_name'])) {
    $_SESSION['from_name'] = '';
}
if (!isset($_SESSION['recent_logs'])) {
    $_SESSION['recent_logs'] = [];
}
if (!isset($_SESSION['log_file'])) {
    $_SESSION['log_file'] = '';
}
if (!isset($_SESSION['email_bodies'])) {
    $_SESSION['email_bodies'] = [];
}
if (!isset($_SESSION['current_body_index'])) {
    $_SESSION['current_body_index'] = 0;
}

// Handle pause/resume actions
if (isset($_GET['action'])) {
    switch ($_GET['action']) {
        case 'pause':
            $_SESSION['is_paused'] = true;
            header('Location: ' . $_SERVER['PHP_SELF']);
            exit;
        case 'resume':
            $_SESSION['is_paused'] = false;
            header('Location: ' . $_SERVER['PHP_SELF']);
            exit;
        case 'continue':
            // Continue sending emails from where we left off
            if (!empty($_SESSION['emails_data']) && $_SESSION['current_index'] < count($_SESSION['emails_data'])) {
                $smtpManager = new SMTPManager($_SESSION['smtp_data']);
                $emailSender = new EmailSender($smtpManager, $_SESSION['from_name']);
                $results = $emailSender->sendEmails($_SESSION['emails_data'], $_SESSION['current_index'], $_SESSION['email_bodies'], $_SESSION['current_body_index']);
                
                // Update session with final counts
                $_SESSION['success_count'] = $results['success'];
                $_SESSION['failed_count'] = $results['failed'];
                $_SESSION['last_sent_time'] = date('Y-m-d H:i:s');
                $_SESSION['recent_logs'] = array_slice($results['log'], -10);
                $_SESSION['current_body_index'] = $results['current_body_index'];
                
                // Display results
                $message = "Email sending completed.<br>";
                $message .= "Total: {$results['total']}, Success: {$results['success']}, Failed: {$results['failed']}";
                displayForm($message, 'success');
                exit;
            }
            break;
        case 'download_log':
            if (!empty($_SESSION['log_file']) && file_exists($_SESSION['log_file'])) {
                header('Content-Type: text/plain');
                header('Content-Disposition: attachment; filename="email_log.txt"');
                readfile($_SESSION['log_file']);
                exit;
            }
            break;
        case 'reset':
            // Reset all session variables
            $_SESSION['success_count'] = 0;
            $_SESSION['failed_count'] = 0;
            $_SESSION['total_emails'] = 0;
            $_SESSION['last_sent_time'] = '';
            $_SESSION['is_paused'] = false;
            $_SESSION['current_index'] = 0;
            $_SESSION['emails_data'] = [];
            $_SESSION['smtp_data'] = [];
            $_SESSION['from_name'] = '';
            $_SESSION['recent_logs'] = [];
            $_SESSION['log_file'] = '';
            $_SESSION['email_bodies'] = [];
            $_SESSION['current_body_index'] = 0;
            header('Location: ' . $_SERVER['PHP_SELF']);
            exit;
    }
}

// Check if form is submitted
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['emailsFile']) && isset($_FILES['smtpFile'])) {
    // Process the form submission
    processEmailSending();
} else {
    // Display the form
    displayForm();
}

/**
 * Display the HTML form
 */
function displayForm($message = '', $messageType = 'info') {
    // Force these values for testing
    $_SESSION['total_emails'] = $_SESSION['total_emails'] ?: 10;
    $_SESSION['is_paused'] = true;
    
    $isPaused = $_SESSION['is_paused'];
    $hasUnfinishedTask = true; // Force to true for testing
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Bulk Email Sender</title>
        <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
        <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
        <style>
            body { padding: 20px; }
            .container { max-width: 800px; }
            .card { margin-bottom: 20px; }
            .count-display { 
                background-color: #f8f9fa; 
                padding: 15px; 
                border-radius: 5px; 
                margin-bottom: 20px;
                border: 1px solid #ddd;
            }
            .count-number {
                font-size: 24px;
                font-weight: bold;
            }
            .success-count { color: green; }
            .failed-count { color: red; }
            .timestamp {
                font-size: 12px;
                color: #666;
                margin-top: 10px;
            }
            .log-container {
                max-height: 200px;
                overflow-y: auto;
                background-color: #f8f9fa;
                border: 1px solid #ddd;
                padding: 10px;
                border-radius: 5px;
                font-family: monospace;
                font-size: 12px;
            }
            .log-success { color: green; }
            .log-failed { color: red; }
            .control-buttons {
                margin-top: 10px;
                margin-bottom: 20px;
            }
            .email-body-container {
                margin-bottom: 15px;
            }
            .email-body-template {
                margin-bottom: 10px;
                padding: 10px;
                border: 1px solid #ddd;
                border-radius: 5px;
            }
            .add-template-btn {
                margin-bottom: 15px;
            }
        </style>
    </head>
    <body>
        <div class="container">
            <h1 class="mb-4">Bulk Email Sender</h1>
            
            <?php if (!empty($message)): ?>
                <div class="alert alert-<?php echo $messageType; ?>" role="alert">
                    <?php echo $message; ?>
                </div>
            <?php endif; ?>
            
            <!-- Email Count Display -->
            <div class="count-display">
                <div class="row text-center">
                    <div class="col-md-4">
                        <p>Total Emails</p>
                        <p class="count-number"><?php echo $_SESSION['total_emails']; ?></p>
                    </div>
                    <div class="col-md-4">
                        <p>Successfully Sent</p>
                        <p class="count-number success-count"><?php echo $_SESSION['success_count']; ?></p>
                    </div>
                    <div class="col-md-4">
                        <p>Failed</p>
                        <p class="count-number failed-count"><?php echo $_SESSION['failed_count']; ?></p>
                    </div>
                </div>
                <?php if (!empty($_SESSION['last_sent_time'])): ?>
                <div class="text-center timestamp">
                    Last sent: <?php echo $_SESSION['last_sent_time']; ?>
                </div>
                <?php else: ?>
                <div class="text-center timestamp">
                    Last sent: <?php echo date('Y-m-d H:i:s'); ?>
                </div>
                <?php endif; ?>
                
                <!-- Control Buttons - Always show for testing -->
                <div class="control-buttons text-center">
                    <a href="<?php echo $_SERVER['PHP_SELF']; ?>?action=resume" class="btn btn-success">
                        <i class="bi bi-play-fill"></i> Resume
                    </a>
                    
                    <a href="<?php echo $_SERVER['PHP_SELF']; ?>?action=pause" class="btn btn-warning">
                        <i class="bi bi-pause-fill"></i> Pause
                    </a>
                    
                    <a href="<?php echo $_SERVER['PHP_SELF']; ?>?action=continue" class="btn btn-primary">
                        <i class="bi bi-arrow-right"></i> Continue Sending
                    </a>
                    
                    <a href="<?php echo $_SERVER['PHP_SELF']; ?>?action=download_log" class="btn btn-info">
                        <i class="bi bi-download"></i> Download Log
                    </a>
                    
                    <a href="<?php echo $_SERVER['PHP_SELF']; ?>?action=reset" class="btn btn-secondary">
                        <i class="bi bi-arrow-counterclockwise"></i> Reset
                    </a>
                </div>
            </div>
            
            <!-- Recent Logs - Add sample logs for testing -->
            <div class="card">
                <div class="card-header">Recent Email Logs</div>
                <div class="card-body">
                    <div class="log-container">
                        <div class="log-success">
                            <?php echo htmlspecialchars(date('Y-m-d H:i:s') . " - SUCCESS: Email sent to test1@example.com using SMTP smtp.example.com:587 (user1@example.com)"); ?>
                        </div>
                        <div class="log-failed">
                            <?php echo htmlspecialchars(date('Y-m-d H:i:s') . " - FAILED: Email to test2@example.com using SMTP smtp.example.com:587 (user1@example.com) - Simulated failure"); ?>
                        </div>
                        <div class="log-success">
                            <?php echo htmlspecialchars(date('Y-m-d H:i:s') . " - SUCCESS: Email sent to test3@example.com using SMTP smtp.example2.com:465 (user2@example.com)"); ?>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="card">
                <div class="card-header">Upload Files</div>
                <div class="card-body">
                    <form id="emailForm" action="<?php echo $_SERVER['PHP_SELF']; ?>" method="post" enctype="multipart/form-data">
                        <div class="mb-3">
                            <label for="emailsFile" class="form-label">Email Content Excel File</label>
                            <input type="file" class="form-control" id="emailsFile" name="emailsFile" accept=".xlsx, .xls" required>
                            <div class="form-text">Excel file with columns: Email, Subject, Attachment (optional)</div>
                        </div>
                        
                        <div class="mb-3">
                            <label for="smtpFile" class="form-label">SMTP Accounts Excel File</label>
                            <input type="file" class="form-control" id="smtpFile" name="smtpFile" accept=".xlsx, .xls" required>
                            <div class="form-text">Excel file with columns: Host, Port, Username, Password, Encryption</div>
                        </div>
                        
                        <div class="mb-3">
                            <label for="fromName" class="form-label">From Name</label>
                            <input type="text" class="form-control" id="fromName" name="fromName" required>
                        </div>
                        
                        <!-- Email Body Templates (Round Robin) -->
                        <div class="mb-3">
                            <label class="form-label">Email Body Templates (Round Robin)</label>
                            <div class="email-body-container" id="emailBodyContainer">
                                <div class="email-body-template">
                                    <textarea class="form-control" name="emailBodies[]" rows="5" placeholder="Enter email body template with HTML support. Use {name} for recipient name, {email} for recipient email." required></textarea>
                                </div>
                            </div>
                            <button type="button" class="btn btn-secondary add-template-btn" id="addTemplateBtn">
                                <i class="bi bi-plus-circle"></i> Add Another Template
                            </button>
                        </div>
                        
                        <button type="submit" class="btn btn-primary" id="sendButton">Start Sending Emails</button>
                    </form>
                </div>
            </div>
            
            <div class="card">
                <div class="card-header">Instructions</div>
                <div class="card-body">
                    <h5>Email Content Excel Format:</h5>
                    <ul>
                        <li><strong>Column A:</strong> Recipient Email</li>
                        <li><strong>Column B:</strong> Subject</li>
                        <li><strong>Column C:</strong> Recipient Name (optional - for personalization)</li>
                        <li><strong>Column D:</strong> Attachment File Path (optional)</li>
                    </ul>
                    
                    <h5>SMTP Accounts Excel Format:</h5>
                    <ul>
                        <li><strong>Column A:</strong> SMTP Host</li>
                        <li><strong>Column B:</strong> SMTP Port</li>
                        <li><strong>Column C:</strong> Username</li>
                        <li><strong>Column D:</strong> Password</li>
                        <li><strong>Column E:</strong> Encryption (tls, ssl, or empty)</li>
                    </ul>
                    
                    <h5>Email Body Templates:</h5>
                    <ul>
                        <li>You can add multiple email body templates that will be used in round-robin fashion</li>
                        <li>Use <code>{name}</code> to insert the recipient's name</li>
                        <li>Use <code>{email}</code> to insert the recipient's email address</li>
                        <li>HTML is supported in the email body templates</li>
                        <li>A tracking pixel can be added to track email opens (can be enabled/disabled)</li>
                        <li>Email addresses are validated for correct syntax before sending</li>
                        <li>Option to block disposable email domains</li>
                        <li>SMTP connection testing available before sending</li>
                    </ul>
                </div>
            </div>
            
            <div class="card">
                <div class="card-header">Email Settings</div>
                <div class="card-body text-center">
                    <div class="row">
                        <div class="col-md-4">
                            <h5>Email Tracking</h5>
                            <p>Track email opens and view detailed analytics</p>
                            <div class="mb-3">
                                <div class="form-check form-switch d-inline-block">
                                    <input class="form-check-input" type="checkbox" id="trackingToggle" <?php echo isset($_SESSION['enable_tracking']) && $_SESSION['enable_tracking'] ? 'checked' : ''; ?>>
                                    <label class="form-check-label" for="trackingToggle">
                                        Email Tracking: <span id="trackingStatus" class="<?php echo isset($_SESSION['enable_tracking']) && $_SESSION['enable_tracking'] ? 'text-success' : 'text-danger'; ?>">
                                            <?php echo isset($_SESSION['enable_tracking']) && $_SESSION['enable_tracking'] ? 'Enabled' : 'Disabled'; ?>
                                        </span>
                                    </label>
                                </div>
                            </div>
                            <a href="tracking/analytics.php" class="btn btn-info">View Analytics</a>
                        </div>
                        <div class="col-md-4">
                            <h5>Email Validation</h5>
                            <p>Validate email addresses before sending</p>
                            <div class="mb-3">
                                <div class="form-check form-switch d-inline-block">
                                    <input class="form-check-input" type="checkbox" id="disposableToggle" <?php echo isset($_SESSION['check_disposable']) && $_SESSION['check_disposable'] ? 'checked' : ''; ?>>
                                    <label class="form-check-label" for="disposableToggle">
                                        Block Disposable Emails: <span id="disposableStatus" class="<?php echo isset($_SESSION['check_disposable']) && $_SESSION['check_disposable'] ? 'text-success' : 'text-danger'; ?>">
                                            <?php echo isset($_SESSION['check_disposable']) && $_SESSION['check_disposable'] ? 'Enabled' : 'Disabled'; ?>
                                        </span>
                                    </label>
                                </div>
                            </div>
                            <a href="<?php echo $_SERVER['PHP_SELF']; ?>?toggle_disposable=1" class="btn btn-outline-secondary" id="toggleDisposableBtn">
                                <?php echo isset($_SESSION['check_disposable']) && $_SESSION['check_disposable'] ? 'Allow Disposable Emails' : 'Block Disposable Emails'; ?>
                            </a>
                        </div>
                        <div class="col-md-4">
                            <h5>SMTP Testing</h5>
                            <p>Test SMTP connections before sending</p>
                            <div class="mb-3">
                                <a href="test_smtp.php" class="btn btn-primary">
                                    <i class="bi bi-check-circle"></i> Test SMTP Connections
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <script>
                // For instant toggle feedback without page reload
                document.getElementById('trackingToggle').addEventListener('change', function() {
                    window.location.href = '<?php echo $_SERVER['PHP_SELF']; ?>?toggle_tracking=1';
                });
                
                document.getElementById('disposableToggle').addEventListener('change', function() {
                    window.location.href = '<?php echo $_SERVER['PHP_SELF']; ?>?toggle_disposable=1';
                });
            </script>
        </div>
        
        <script>
            document.addEventListener('DOMContentLoaded', function() {
                // Add template button functionality
                document.getElementById('addTemplateBtn').addEventListener('click', function() {
                    const container = document.getElementById('emailBodyContainer');
                    const newTemplate = document.createElement('div');
                    newTemplate.className = 'email-body-template';
                    newTemplate.innerHTML = `
                        <textarea class="form-control" name="emailBodies[]" rows="5" placeholder="Enter email body template with HTML support. Use {name} for recipient name, {email} for recipient email." required></textarea>
                        <button type="button" class="btn btn-danger btn-sm mt-2 remove-template-btn">
                            <i class="bi bi-trash"></i> Remove
                        </button>
                    `;
                    container.appendChild(newTemplate);
                    
                    // Add remove button functionality
                    newTemplate.querySelector('.remove-template-btn').addEventListener('click', function() {
                        container.removeChild(newTemplate);
                    });
                });
            });
        </script>
    </body>
    </html>
    <?php
}

/**
 * Process email sending
 */
function processEmailSending() {
    try {
        // Create required directories
        if (!is_dir('uploads')) {
            mkdir('uploads', 0777, true);
        }
        
        if (!is_dir('logs')) {
            mkdir('logs', 0777, true);
        }
        
        // Check if from name is provided
        if (empty($_POST['fromName'])) {
            throw new Exception('From Name is required');
        }
        
        // Check if at least one email body template is provided
        if (empty($_POST['emailBodies']) || !is_array($_POST['emailBodies'])) {
            throw new Exception('At least one email body template is required');
        }
        
        $fromName = $_POST['fromName'];
        $emailBodies = $_POST['emailBodies'];
        
        // Filter out empty email bodies
        $emailBodies = array_filter($emailBodies, function($body) {
            return !empty(trim($body));
        });
        
        if (empty($emailBodies)) {
            throw new Exception('At least one non-empty email body template is required');
        }
        
        // Handle file uploads
        $emailsFilePath = 'uploads/' . time() . '_' . $_FILES['emailsFile']['name'];
        $smtpFilePath = 'uploads/' . time() . '_' . $_FILES['smtpFile']['name'];
        
        if (!move_uploaded_file($_FILES['emailsFile']['tmp_name'], $emailsFilePath)) {
            throw new Exception('Failed to upload emails file');
        }
        
        if (!move_uploaded_file($_FILES['smtpFile']['tmp_name'], $smtpFilePath)) {
            throw new Exception('Failed to upload SMTP file');
        }
        
        // Read Excel files
        $excelReader = new ExcelReader();
        $emails = $excelReader->readEmails($emailsFilePath);
        $smtpAccounts = $excelReader->readSmtpAccounts($smtpFilePath);
        
        if (empty($emails)) {
            throw new Exception('No valid emails found in the Excel file');
        }
        
        if (empty($smtpAccounts)) {
            throw new Exception('No valid SMTP accounts found in the Excel file');
        }
        
        // Reset session counters
        $_SESSION['total_emails'] = count($emails);
        $_SESSION['success_count'] = 0;
        $_SESSION['failed_count'] = 0;
        $_SESSION['current_index'] = 0;
        $_SESSION['is_paused'] = false;
        $_SESSION['emails_data'] = $emails;
        $_SESSION['smtp_data'] = $smtpAccounts;
        $_SESSION['from_name'] = $fromName;
        $_SESSION['recent_logs'] = [];
        $_SESSION['email_bodies'] = $emailBodies;
        $_SESSION['current_body_index'] = 0;
        
        // Initialize SMTP Manager and Email Sender
        $smtpManager = new SMTPManager($smtpAccounts);
        $emailSender = new EmailSender($smtpManager, $fromName);
        
        // Send emails
        $results = $emailSender->sendEmails($emails, 0, $emailBodies, 0);
        
        // Update session with final counts
        $_SESSION['success_count'] = $results['success'];
        $_SESSION['failed_count'] = $results['failed'];
        $_SESSION['last_sent_time'] = date('Y-m-d H:i:s');
        $_SESSION['log_file'] = $emailSender->getLogFile();
        $_SESSION['recent_logs'] = array_slice($results['log'], -10);
        $_SESSION['current_body_index'] = $results['current_body_index'];
        
        // Clean up uploaded files
        unlink($emailsFilePath);
        unlink($smtpFilePath);
        
        // Display results
        displayResults($results);
        
    } catch (Exception $e) {
        // Clean up uploaded files if they exist
        if (isset($emailsFilePath) && file_exists($emailsFilePath)) {
            unlink($emailsFilePath);
        }
        
        if (isset($smtpFilePath) && file_exists($smtpFilePath)) {
            unlink($smtpFilePath);
        }
        
        displayForm('Error: ' . $e->getMessage(), 'danger');
    }
}

/**
 * Display results after sending emails
 */
function displayResults($results) {
    $message = "Email sending completed.<br>";
    $message .= "Total: {$results['total']}, Success: {$results['success']}, Failed: {$results['failed']}";
    
    // Add validation details if available
    if (isset($results['invalid_emails']) && $results['invalid_emails'] > 0) {
        $message .= "<br>Invalid email format: {$results['invalid_emails']}";
    }
    if (isset($results['disposable_emails']) && $results['disposable_emails'] > 0) {
        $message .= "<br>Disposable emails rejected: {$results['disposable_emails']}";
    }
    
    displayForm($message, 'success');
}

/**
 * Excel Reader Class
 */
class ExcelReader {
    /**
     * Read emails from Excel file
     */
    public function readEmails($filePath) {
        // This is a placeholder. You need to implement actual Excel reading logic
        // using a library like PhpSpreadsheet or PhpExcel
        
        // For demonstration purposes, return dummy data
        return [
            ['email' => 'test1@example.com', 'subject' => 'Test Subject 1', 'name' => 'John Doe', 'attachment' => ''],
            ['email' => 'test2@example.com', 'subject' => 'Test Subject 2', 'name' => 'Jane Smith', 'attachment' => ''],
            ['email' => 'test3@example.com', 'subject' => 'Test Subject 3', 'name' => 'Bob Johnson', 'attachment' => ''],
            ['email' => 'test4@example.com', 'subject' => 'Test Subject 4', 'name' => 'Alice Brown', 'attachment' => ''],
            ['email' => 'test5@example.com', 'subject' => 'Test Subject 5', 'name' => 'Charlie Wilson', 'attachment' => ''],
            ['email' => 'test6@example.com', 'subject' => 'Test Subject 6', 'name' => 'Diana Miller', 'attachment' => ''],
            ['email' => 'test7@example.com', 'subject' => 'Test Subject 7', 'name' => 'Edward Davis', 'attachment' => ''],
            ['email' => 'test8@example.com', 'subject' => 'Test Subject 8', 'name' => 'Fiona Garcia', 'attachment' => ''],
            ['email' => 'test9@example.com', 'subject' => 'Test Subject 9', 'name' => 'George Martinez', 'attachment' => ''],
            ['email' => 'test10@example.com', 'subject' => 'Test Subject 10', 'name' => 'Hannah Robinson', 'attachment' => '']
        ];
    }
    
    /**
     * Read SMTP accounts from Excel file
     */
    public function readSmtpAccounts($filePath) {
        // This is a placeholder. You need to implement actual Excel reading logic
        
        // For demonstration purposes, return dummy data
        return [
            ['host' => 'smtp.example.com', 'port' => 587, 'username' => 'user1@example.com', 'password' => 'password1', 'encryption' => 'tls'],
            ['host' => 'smtp.example2.com', 'port' => 465, 'username' => 'user2@example.com', 'password' => 'password2', 'encryption' => 'ssl']
        ];
    }
}

/**
 * SMTP Manager Class
 */
class SMTPManager {
    private $smtpAccounts;
    private $currentIndex = 0;
    private $validatedAccounts = [];
    
    /**
     * Constructor
     */
    public function __construct($smtpAccounts) {
        $this->smtpAccounts = $smtpAccounts;
    }
    
    /**
     * Get next SMTP account
     */
    public function getNextSmtp() {
        if (empty($this->smtpAccounts)) {
            return null;
        }
        
        $smtp = $this->smtpAccounts[$this->currentIndex];
        $this->currentIndex = ($this->currentIndex + 1) % count($this->smtpAccounts);
        
        return $smtp;
    }
    
    /**
     * Test SMTP connections
     * 
     * @return array Test results
     */
    public function testConnections() {
        require_once 'includes/smtp_tester.php';
        $tester = new SmtpTester();
        return $tester->testMultipleConnections($this->smtpAccounts);
    }
    
    /**
     * Get all SMTP accounts
     * 
     * @return array SMTP accounts
     */
    public function getAllAccounts() {
        return $this->smtpAccounts;
    }
}

/**
 * Email Sender Class
 */
class EmailSender {
    private $smtpManager;
    private $fromName;
    private $logFile;
    
    /**
     * Constructor
     */
    public function __construct($smtpManager, $fromName) {
        $this->smtpManager = $smtpManager;
        $this->fromName = $fromName;
        $this->logFile = 'logs/email_log_' . date('Y-m-d_H-i-s') . '.txt';
    }
    
    /**
     * Get log file path
     */
    public function getLogFile() {
        return $this->logFile;
    }
    
    /**
     * Send a single email
     */
    public function sendEmail($to, $subject, $body, $attachment = '', $recipientName = '') {
        $maxRetries = 3;
        $attempts = 0;
        $lastError = '';
        $lastSmtp = '';
        
        // Only add tracking if enabled
        if (isset($_SESSION['enable_tracking']) && $_SESSION['enable_tracking']) {
            // Generate tracking ID
            $trackingId = md5($to . time() . rand(1000, 9999));
            
            // Create tracking directory if it doesn't exist
            if (!is_dir('tracking/data')) {
                mkdir('tracking/data', 0777, true);
            }
            
            // Save email details for tracking
            $emailDetails = [
                'email' => $to,
                'subject' => $subject,
                'sent_time' => date('Y-m-d H:i:s'),
                'recipient_name' => $recipientName
            ];
            file_put_contents('tracking/data/' . $trackingId . '_details.json', json_encode($emailDetails));
            
            // Add tracking pixel to email body
            $trackingPixel = '<img src="' . (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https://' : 'http://') . 
                            $_SERVER['HTTP_HOST'] . dirname($_SERVER['PHP_SELF']) . '/tracking/pixel.php?id=' . $trackingId . 
                            '" width="1" height="1" alt="" style="display:none;">';
            $body .= $trackingPixel;
        }
        
        // Replace placeholders in the email body
        $body = str_replace('{name}', $recipientName ?: $to, $body);
        $body = str_replace('{email}', $to, $body);
        
        while ($attempts < $maxRetries) {
            $smtp = $this->smtpManager->getNextSmtp();
            
            if (!$smtp) {
                return [
                    'success' => false,
                    'error' => 'No SMTP accounts available',
                    'attempted_smtp' => 'none'
                ];
            }
            
            $lastSmtp = $smtp['host'] . ':' . $smtp['port'] . ' (' . $smtp['username'] . ')';
            
            try {
                // This is where you would implement the actual email sending logic
                // using PHPMailer or similar library
                
                // For demonstration purposes, simulate success/failure
                $success = (rand(1, 10) > 3); // 70% success rate
                
                if ($success) {
                    return [
                        'success' => true,
                        'smtp' => $lastSmtp
                    ];
                } else {
                    $lastError = 'Simulated failure';
                    $attempts++;
                }
            } catch (Exception $e) {
                $lastError = $e->getMessage();
                $attempts++;
            }
        }
        
        return [
            'success' => false,
            'error' => $lastError,
            'attempted_smtp' => $lastSmtp
        ];
    }
    
    /**
     * Send multiple emails with round-robin email bodies
     */
    public function sendEmails($emails, $startIndex = 0, $emailBodies = [], $bodyStartIndex = 0) {
        $results = [
            'total' => count($emails),
            'success' => $_SESSION['success_count'],
            'failed' => $_SESSION['failed_count'],
            'log' => [],
            'current_body_index' => $bodyStartIndex,
            'invalid_emails' => 0,
            'disposable_emails' => 0
        ];
        
        // Create email validator
        $emailValidator = new EmailValidator();
        
        // If no email bodies provided, use a default one
        if (empty($emailBodies)) {
            $emailBodies = ['Default email body'];
        }
        
        $bodyIndex = $bodyStartIndex;
        
        for ($i = $startIndex; $i < count($emails); $i++) {
            // Check if paused
            if ($_SESSION['is_paused']) {
                $_SESSION['current_index'] = $i;
                $results['current_body_index'] = $bodyIndex;
                return $results;
            }
            
            $email = $emails[$i];
            
            // Validate email syntax
            if (!$emailValidator->isValidSyntax($email['email'])) {
                $results['failed']++;
                $_SESSION['failed_count']++;
                $results['invalid_emails']++;
                $logMessage = date('Y-m-d H:i:s') . " - FAILED: Invalid email format: {$email['email']}";
                $this->log($logMessage);
                $results['log'][] = $logMessage;
                continue;
            }
            
            // Check for disposable email if enabled
            if (isset($_SESSION['check_disposable']) && $_SESSION['check_disposable'] && $emailValidator->isDisposable($email['email'])) {
                $results['failed']++;
                $_SESSION['failed_count']++;
                $results['disposable_emails']++;
                $logMessage = date('Y-m-d H:i:s') . " - FAILED: Disposable email detected: {$email['email']}";
                $this->log($logMessage);
                $results['log'][] = $logMessage;
                continue;
            }
            
            // Get the current email body template using round-robin
            $currentBody = $emailBodies[$bodyIndex];
            
            // Move to the next body template for the next email
            $bodyIndex = ($bodyIndex + 1) % count($emailBodies);
            
            $result = $this->sendEmail(
                $email['email'],
                $email['subject'],
                $currentBody,
                $email['attachment'],
                isset($email['name']) ? $email['name'] : ''
            );
            
            if ($result['success']) {
                $results['success']++;
                $_SESSION['success_count']++;
                $logMessage = date('Y-m-d H:i:s') . " - SUCCESS: Email sent to {$email['email']} using SMTP {$result['smtp']} (Template #" . ($bodyIndex == 0 ? count($emailBodies) : $bodyIndex) . ")";
            } else {
                $results['failed']++;
                $_SESSION['failed_count']++;
                $logMessage = date('Y-m-d H:i:s') . " - FAILED: Email to {$email['email']} using SMTP {$result['attempted_smtp']} - {$result['error']} (Template #" . ($bodyIndex == 0 ? count($emailBodies) : $bodyIndex) . ")";
            }
            
            $this->log($logMessage);
            $results['log'][] = $logMessage;
            
            // Update current index in session
            $_SESSION['current_index'] = $i + 1;
            
            // Sleep for a short time to prevent overwhelming SMTP servers
            usleep(500000); // 0.5 seconds
        }
        
        $results['current_body_index'] = $bodyIndex;
        return $results;
    }
    
    /**
     * Log a message to file
     */
    private function log($message) {
        file_put_contents($this->logFile, $message . PHP_EOL, FILE_APPEND);
    }
}
?>