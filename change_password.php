<?php
require_once 'config.php';

// Handle Cancel Action BEFORE header includes
if (isset($_GET['cancel'])) {
    unset($_SESSION['otp_for_password']);
    header('Location: ' . (isset($_SESSION['user_id']) ? 'profile.php' : 'index.php'));
    exit();
}

$isLoggedIn = isset($_SESSION['user_id']);

// Load standard page header if logged in, otherwise simple HTML shell
if ($isLoggedIn) {
    require_once 'header.php';
} else {
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Reset Password – UNIMY Sports Club</title>
        <link rel="icon" type="image/png" href="../assets/unimy_logo.png">
        <style>
            *{margin:0;padding:0;box-sizing:border-box;}
            body{font-family:'Segoe UI',sans-serif;min-height:100vh;background:linear-gradient(135deg,#0f2640 0%,#1a3a5c 50%,#0d4a8a 100%);display:flex;align-items:center;justify-content:center;padding:20px;}
            .form-box{background:#fff;padding:40px 36px;width:100%;max-width:420px;border-radius:16px;box-shadow:0 24px 64px rgba(0,0,0,.45);display:flex;flex-direction:column;justify-content:center;}
            .form-box h2{font-size:22px;font-weight:800;color:#1a3a5c;margin-bottom:4px;}
            .form-box .subtitle{font-size:13px;color:#718096;margin-bottom:24px;}
            .form-group{margin-bottom:16px;}
            label{display:block;font-size:12px;font-weight:700;color:#4a5568;margin-bottom:5px;text-transform:uppercase;letter-spacing:.4px;}
            input[type=email],input[type=password],input[type=text]{width:100%;padding:11px 14px;border:1.5px solid #cbd5e0;border-radius:8px;font-size:14px;transition:border .2s;}
            input:focus{outline:none;border-color:#1a3a5c;}
            .btn{display:inline-block;padding:12px 16px;border:none;border-radius:8px;font-weight:700;cursor:pointer;text-decoration:none;font-size:14px;transition:all .2s;}
            .btn-primary{background:#1a3a5c;color:#fff;}.btn-primary:hover{background:#0f2640;}
            .btn-success{background:#38a169;color:#fff;}.btn-success:hover{background:#2f855a;}
            .btn-warning{background:#f6c90e;color:#1a3a5c;}.btn-warning:hover{background:#d4a800;}
            .btn-danger{background:#e53e3e;color:#fff;}.btn-danger:hover{background:#c53030;}
            .alert{padding:11px 14px;border-radius:7px;font-size:13px;margin-bottom:16px;}
            .alert-error{background:#fed7d7;color:#742a2a;border-left:4px solid #e53e3e;}
            .alert-info{background:#bee3f8;color:#2a4365;border-left:4px solid #3182ce;}
            .alert-success{background:#c6f6d5;color:#22543d;border-left:4px solid #38a169;}
            .back-link{text-align:center;margin-top:18px;font-size:13px;color:#718096;}
            .back-link a{color:#1a3a5c;font-weight:700;text-decoration:none;}
            .otp-hint{font-size:11px;color:#a0aec0;margin-top:4px;}
        </style>
    </head>
    <body>
    <div class="form-box">
    <?php
}

$msg = '';

// Determine target UserID and Email
$uid = $isLoggedIn ? $_SESSION['user_id'] : null;
$userEmail = '';
$userName = '';

if ($isLoggedIn) {
    $stmt = $conn->prepare("SELECT Email, Name FROM users WHERE UserID=?");
    $stmt->bind_param('i', $uid); $stmt->execute();
    $res = $stmt->get_result()->fetch_assoc(); $stmt->close();
    $userEmail = $res['Email'];
    $userName  = $res['Name'];
}

// ── Step 1: Send OTP to email
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['request_otp'])) {
    verifyCsrf();

    if (!$isLoggedIn) {
        // Use session email on resend (email field not shown after Step 1)
        $userEmail = trim($_POST['email'] ?? '') ?: ($_SESSION['reset_target_email'] ?? '');
        $userName  = $_SESSION['reset_target_name'] ?? '';
        $stmt = $conn->prepare("SELECT UserID, Name FROM users WHERE Email=?");
        $stmt->bind_param('s', $userEmail); $stmt->execute();
        $found = $stmt->get_result()->fetch_assoc(); $stmt->close();

        if ($found) {
            $uid = $found['UserID'];
            $userName = $found['Name'];
            $_SESSION['reset_target_uid']   = $uid;
            $_SESSION['reset_target_email'] = $userEmail;
            $_SESSION['reset_target_name']  = $userName;
        } else {
            $msg = '<div class="alert alert-error">❌ No account associated with that email.</div>';
        }
    }

    // On resend, uid may come from session
    if (!$uid && isset($_SESSION['reset_target_uid'])) {
        $uid = $_SESSION['reset_target_uid'];
        $userEmail = $_SESSION['reset_target_email'] ?? $userEmail;
        $userName  = $_SESSION['reset_target_name']  ?? $userName;
    }

    if ($uid) {
        $otp       = str_pad(random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $expiresAt = date('Y-m-d H:i:s', strtotime('+10 minutes'));

        $del = $conn->prepare("DELETE FROM email_verifications WHERE UserID=?");
        $del->bind_param('i', $uid); $del->execute(); $del->close();

        $ins = $conn->prepare("INSERT INTO email_verifications (UserID, OTP, ExpiresAt) VALUES (?,?,?)");
        $ins->bind_param('iss', $uid, $otp, $expiresAt); $ins->execute(); $ins->close();

        if (sendPasswordOTP($userEmail, $userName, $otp)) {
            $_SESSION['otp_for_password'] = true;
            $msg = '<div class="alert alert-info">📧 OTP sent to <strong>' . e($userEmail) . '</strong>. Valid for 10 minutes.</div>';
        } else {
            $msg = '<div class="alert alert-error">❌ Failed to send OTP. Please check SMTP settings.</div>';
        }
    }
}

// ── Step 2: Verify OTP and Update Password
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['verify_otp_password'])) {
    verifyCsrf();
    $targetUid  = $isLoggedIn ? $uid : ($_SESSION['reset_target_uid'] ?? null);
    $enteredOtp = trim($_POST['otp_code'] ?? '');
    $new        = $_POST['new_password']  ?? '';
    $confirm    = $_POST['confirm_password'] ?? '';

    if (!$targetUid) {
        $msg = '<div class="alert alert-error">❌ Invalid session state. Please start over.</div>';
    } elseif (!preg_match('/^\d{6}$/', $enteredOtp)) {
        $msg = '<div class="alert alert-error">❌ Please enter a valid 6-digit OTP.</div>';
    } elseif (strlen($new) < 8) {
        $msg = '<div class="alert alert-error">❌ Password must be at least 8 characters.</div>';
    } elseif ($new !== $confirm) {
        $msg = '<div class="alert alert-error">❌ Passwords do not match.</div>';
    } else {
        $stmt = $conn->prepare("SELECT VerifyID FROM email_verifications WHERE UserID=? AND OTP=? AND ExpiresAt > NOW()");
        $stmt->bind_param('is', $targetUid, $enteredOtp); $stmt->execute(); $stmt->store_result();

        if ($stmt->num_rows > 0) {
            $stmt->close();
            $hash = password_hash($new, PASSWORD_BCRYPT);
            $upd  = $conn->prepare("UPDATE users SET Password=? WHERE UserID=?");
            $upd->bind_param('si', $hash, $targetUid); $upd->execute(); $upd->close();

            $del = $conn->prepare("DELETE FROM email_verifications WHERE UserID=?");
            $del->bind_param('i', $targetUid); $del->execute(); $del->close();
            unset($_SESSION['otp_for_password'], $_SESSION['reset_target_uid'], $_SESSION['reset_target_email'], $_SESSION['reset_target_name']);

            $msg = '<div class="alert alert-success">✅ Password changed successfully!</div>';
        } else {
            $stmt->close();
            $msg = '<div class="alert alert-error">❌ Invalid or expired OTP. Please try again.</div>';
        }
    }
}

// SMTP Helper Function
function sendPasswordOTP(string $toEmail, string $toName, string $otp): bool {
    $host     = 'ssl://smtp.gmail.com';
    $port     = 465;
    $user     = ''; // Gmail
    $pass     = ''; // Gmail SMTP Password
    $fromName = 'UNIMY Sports Club';
    $subject  = 'UNIMY Sports Club — Password Reset OTP';
    $body     = "Dear $toName,\r\n\r\n"
              . "Your OTP to reset your UNIMY Sports Club password is:\r\n\r\n"
              . "    $otp\r\n\r\n"
              . "This OTP is valid for 10 minutes.\r\n"
              . "If you did not request this, please ignore this email.\r\n\r\n"
              . "UNIMY Sports Club Management System";
    
    try {
        $smtp = fsockopen($host, $port, $errno, $errstr, 10);
        if (!$smtp) return false;
        fgets($smtp, 512);
        fputs($smtp, "EHLO " . gethostname() . "\r\n");
        while ($line = fgets($smtp, 512)) { if (substr($line, 3, 1) === ' ') break; }
        fputs($smtp, "AUTH LOGIN\r\n"); fgets($smtp, 512);
        fputs($smtp, base64_encode($user) . "\r\n"); fgets($smtp, 512);
        fputs($smtp, base64_encode($pass) . "\r\n");
        $auth = fgets($smtp, 512);
        if (substr($auth, 0, 3) !== '235') { fclose($smtp); return false; }
        fputs($smtp, "MAIL FROM: <$user>\r\n"); fgets($smtp, 512);
        fputs($smtp, "RCPT TO: <$toEmail>\r\n"); fgets($smtp, 512);
        fputs($smtp, "DATA\r\n"); fgets($smtp, 512);
        $headers  = "From: $fromName <$user>\r\nTo: $toName <$toEmail>\r\nSubject: $subject\r\nMIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\n";
        fputs($smtp, $headers . "\r\n" . $body . "\r\n.\r\n"); fgets($smtp, 512);
        fputs($smtp, "QUIT\r\n"); fclose($smtp);
        return true;
    } catch (Exception $e) { return false; }
}

$otpSent = isset($_SESSION['otp_for_password']);
?>

<?php if ($isLoggedIn): ?>
<div class="card" style="max-width:480px;">
    <h3 style="color:#1a3a5c;margin-bottom:6px;font-size:18px;">🔒 Reset / Change Password</h3>
<?php else: ?>
    <h2>🔒 Reset Password</h2>
    <p class="subtitle">Enter your email to receive a verification code.</p>
<?php endif; ?>
    <?= $msg ?>

    <?php if (!$otpSent): ?>
        <?php if ($isLoggedIn): ?>
        <p style="color:#718096;font-size:13px;margin-bottom:20px;">
            An OTP will be sent to your registered email address.
        </p>
        <?php endif; ?>
        <form method="POST">
            <?= csrfField() ?>
            <?php if (!$isLoggedIn): ?>
            <div class="form-group">
                <label>Email Address</label>
                <input type="email" name="email" placeholder="yourname@unimy.edu.my" required>
            </div>
            <?php endif; ?>
            <button type="submit" name="request_otp" class="btn btn-primary" style="width:100%;">
                📧 Send OTP
            </button>
        </form>
    <?php else: ?>
        <form method="POST" autocomplete="off">
            <?= csrfField() ?>
            <div class="form-group">
                <label>OTP Code</label>
                <input type="text" name="otp_code" placeholder="6-digit OTP" maxlength="6" inputmode="numeric" style="font-size:22px;letter-spacing:8px;text-align:center;" required>
            </div>
            <div class="form-group">
                <label>New Password</label>
                <input type="password" name="new_password" placeholder="Min. 8 characters" required>
            </div>
            <div class="form-group">
                <label>Confirm New Password</label>
                <input type="password" name="confirm_password" placeholder="Repeat new password" required>
            </div>
            <button type="submit" name="verify_otp_password" class="btn btn-success" style="width:100%;">
                ✓ Update Password
            </button>
        </form>
        <div style="margin-top:12px;display:flex;gap:8px;">
            <form method="POST" style="flex:1;">
                <?= csrfField() ?>
                <button type="submit" name="request_otp" class="btn btn-warning" style="width:100%;font-size:13px;">
                    🔄 Resend OTP
                </button>
            </form>
            <form method="GET" action="change_password.php" style="flex:1;">
                <input type="hidden" name="cancel" value="1">
                <button type="submit" class="btn btn-danger" style="width:100%;font-size:13px;">
                    ✕ Cancel
                </button>
            </form>
        </div>
    <?php endif; ?>

    <div class="back-link" style="margin-top:20px;">
        <a href="<?= $isLoggedIn ? 'profile.php' : 'index.php' ?>">
            ← Back to <?= $isLoggedIn ? 'Profile' : 'Login' ?>
        </a>
    </div>
<?php if ($isLoggedIn): ?></div><?php endif; ?>

<?php if ($isLoggedIn): ?>
</div>
<?php else: ?>
    </div><!-- form-box -->
    </body></html>
<?php endif; ?>