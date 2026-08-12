<?php
require_once 'config.php';

if (isset($_SESSION['user_id'])) {
    header('Location: dashboard.php');
    exit();
}

// ── Gmail SMTP settings — change these to your Gmail credentials
define('SMTP_HOST', '');
define('SMTP_PORT', 465);
define('SMTP_USER', ''); // Gmail
define('SMTP_PASS', ''); // Gmail SMTP Password
define('SMTP_FROM', ''); // Gamil
define('SMTP_NAME', 'UNIMY Sports Club');

// ── Send email via Gmail SMTP (no PHPMailer needed)
function sendOTPEmail(string $toEmail, string $toName, string $otp): bool {
    $host     = SMTP_HOST;
    $port     = SMTP_PORT;
    $from     = SMTP_FROM;
    $fromName = SMTP_NAME;

    $subject = 'UNIMY Sports Club — Email Verification OTP';
    $body    = "Dear " . $toName . ",\r\n\r\n"
             . "Your OTP for UNIMY Sports Club registration is:\r\n\r\n"
             . "    " . $otp . "\r\n\r\n"
             . "This OTP is valid for 15 minutes.\r\n"
             . "If you did not register, please ignore this email.\r\n\r\n"
             . "UNIMY Sports Club Management System";

    try {
        $smtp = fsockopen($host, $port, $errno, $errstr, 10);
        if (!$smtp) return false;

        $resp = fgets($smtp, 512);

        // EHLO
        fputs($smtp, "EHLO " . gethostname() . "\r\n");
        while ($line = fgets($smtp, 512)) { if (substr($line, 3, 1) === ' ') break; }

        // AUTH LOGIN
        fputs($smtp, "AUTH LOGIN\r\n");
        fgets($smtp, 512);
        fputs($smtp, base64_encode(SMTP_USER) . "\r\n");
        fgets($smtp, 512);
        fputs($smtp, base64_encode(SMTP_PASS) . "\r\n");
        $authResp = fgets($smtp, 512);
        if (substr($authResp, 0, 3) !== '235') { fclose($smtp); return false; }

        // MAIL FROM
        fputs($smtp, "MAIL FROM: <{$from}>\r\n");
        fgets($smtp, 512);

        // RCPT TO
        fputs($smtp, "RCPT TO: <{$toEmail}>\r\n");
        fgets($smtp, 512);

        // DATA
        fputs($smtp, "DATA\r\n");
        fgets($smtp, 512);

        $headers  = "From: {$fromName} <{$from}>\r\n";
        $headers .= "To: {$toName} <{$toEmail}>\r\n";
        $headers .= "Subject: {$subject}\r\n";
        $headers .= "MIME-Version: 1.0\r\n";
        $headers .= "Content-Type: text/plain; charset=UTF-8\r\n";

        fputs($smtp, $headers . "\r\n" . $body . "\r\n.\r\n");
        fgets($smtp, 512);

        fputs($smtp, "QUIT\r\n");
        fclose($smtp);
        return true;
    } catch (Exception $e) {
        return false;
    }
}

$error   = '';
$success = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();

    $name      = trim($_POST['name']      ?? '');
    $email     = strtolower(trim($_POST['email'] ?? ''));
    $studentid = trim($_POST['studentid'] ?? '');
    $phone     = trim($_POST['phone']     ?? '');
    $password  = $_POST['password']       ?? '';
    $confirm   = $_POST['confirm']        ?? '';

    // Parse email components
    $emailParts  = explode('@', $email);
    $emailPrefix = $emailParts[0] ?? '';
    $emailDomain = $emailParts[1] ?? '';

    // Domain validation flags
    $allowedDomains = ['student.unimy.edu.my', 'unimy.edu.my'];
    $isStudentDomain = ($emailDomain === 'student.unimy.edu.my');
    $isStaffDomain   = ($emailDomain === 'unimy.edu.my');

    if (strlen($name) < 3) {
        $error = 'Full name must be at least 3 characters.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } elseif (!in_array($emailDomain, $allowedDomains, true)) {
        // Reject any domain that isn't @student.unimy.edu.my or @unimy.edu.my
        $error = 'Only official university emails (<strong>@student.unimy.edu.my</strong> or <strong>@unimy.edu.my</strong>) are allowed to register.';
    } elseif (!preg_match('/^\d{8}$/', $studentid)) {
        $error = 'Student ID must be exactly 8 digits (e.g. 20260001).';
    } elseif (strlen($password) < 8) {
        $error = 'Password must be at least 8 characters.';
    } elseif ($password !== $confirm) {
        $error = 'Passwords do not match.';
    } elseif ($isStudentDomain && $emailPrefix !== $studentid) {
        // Student ID mismatch check for student emails
        $error = 'Your Student ID does not match your email address. Your email should be <strong>' . e($studentid) . '@student.unimy.edu.my</strong>.';
    } else {
        // Check duplicates
        $chk = $conn->prepare("SELECT UserID FROM users WHERE Email=?");
        $chk->bind_param('s', $email); $chk->execute(); $chk->store_result();
        $emailExists = $chk->num_rows > 0; $chk->close();

        $chk2 = $conn->prepare("SELECT MemberID FROM members WHERE StudentID=?");
        $chk2->bind_param('s', $studentid); $chk2->execute(); $chk2->store_result();
        $sidExists = $chk2->num_rows > 0; $chk2->close();

        if ($emailExists) {
            $error = 'This email address is already registered.';
        } elseif ($sidExists) {
            $error = 'This Student ID is already registered.';
        } else {
            // Assign role and status based on domain
            $role   = $isStaffDomain ? 'staff' : 'student';
            $status = 'pending';
            
            $hash   = password_hash($password, PASSWORD_BCRYPT);
            $stmt   = $conn->prepare("INSERT INTO users (Name, Email, Password, Role, PhoneNumber, Status) VALUES (?,?,?,?,?,?)");
            $stmt->bind_param('ssssss', $name, $email, $hash, $role, $phone, $status);
            $stmt->execute();
            $userId = $conn->insert_id;
            $stmt->close();

            $stmt2 = $conn->prepare("INSERT INTO members (UserID, StudentID) VALUES (?,?)");
            $stmt2->bind_param('is', $userId, $studentid);
            $stmt2->execute();
            $stmt2->close();

            // Generate 6-digit OTP
            $otp       = str_pad(random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            $expiresAt = date('Y-m-d H:i:s', strtotime('+15 minutes'));

            // Delete any old OTPs for this user
            $del = $conn->prepare("DELETE FROM email_verifications WHERE UserID=?");
            $del->bind_param('i', $userId); $del->execute(); $del->close();

            // Store OTP
            $ins = $conn->prepare("INSERT INTO email_verifications (UserID, OTP, ExpiresAt) VALUES (?,?,?)");
            $ins->bind_param('iss', $userId, $otp, $expiresAt);
            $ins->execute(); $ins->close();

            // Send email
            $sent = sendOTPEmail($email, $name, $otp);

            if ($sent) {
                // Redirect to verify page
                header('Location: verify.php?uid=' . $userId);
                exit();
            } else {
                $error = 'Registration saved but we could not send the OTP email. Please check your SMTP settings in register.php.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>UNIMY Sports Club – Register</title>
    <style>
        *{margin:0;padding:0;box-sizing:border-box;}
        body{font-family:'Segoe UI',sans-serif;min-height:100vh;background:linear-gradient(135deg,#0f2640,#1a3a5c);display:flex;align-items:center;justify-content:center;padding:30px 16px;}
        .box{background:#fff;border-radius:14px;padding:40px;width:500px;max-width:100%;box-shadow:0 20px 60px rgba(0,0,0,.3);}
        h2{font-size:22px;font-weight:800;color:#1a3a5c;margin-bottom:4px;}
        .sub{font-size:13px;color:#718096;margin-bottom:20px;}
        .form-group{margin-bottom:14px;}
        label{display:block;font-size:12px;font-weight:700;color:#4a5568;margin-bottom:4px;text-transform:uppercase;letter-spacing:.4px;}
        input{width:100%;padding:10px 12px;border:1.5px solid #cbd5e0;border-radius:7px;font-size:14px;transition:border .2s;}
        input:focus{outline:none;border-color:#1a3a5c;}
        .row{display:grid;grid-template-columns:1fr 1fr;gap:12px;}
        .hint{font-size:11px;color:#a0aec0;margin-top:3px;}
        .btn{width:100%;padding:12px;background:#1a3a5c;color:#fff;border:none;border-radius:8px;font-size:15px;font-weight:700;cursor:pointer;margin-top:6px;}
        .btn:hover{background:#0f2640;}
        .alert-error{background:#fed7d7;color:#742a2a;border-left:4px solid #e53e3e;padding:12px 14px;border-radius:7px;margin-bottom:14px;font-size:13px;}
        .info-box{background:#ebf8ff;border-left:4px solid #3182ce;border-radius:8px;padding:12px 16px;margin-bottom:18px;font-size:13px;color:#2a4365;line-height:1.6;}
        .back{text-align:center;margin-top:18px;font-size:13px;color:#718096;}
        .back a{color:#1a3a5c;font-weight:700;text-decoration:none;}
        .success-box{text-align:center;padding:20px 0;}
        .success-box .icon{font-size:56px;margin-bottom:12px;}
        @media(max-width:480px){.row{grid-template-columns:1fr;}}
    </style>
</head>
<body>
<div class="box">
    <h2>⚽ New Member Registration</h2>
    <p class="sub">UNIMY Sports Club Management System</p>

    <?php if ($success): ?>
        <div class="success-box">
            <div class="icon">📋</div>
            <h3 style="color:#744210;font-size:20px;margin-bottom:8px;">Registration Submitted!</h3>
            <p style="color:#4a5568;font-size:14px;line-height:1.7;">
                Your account is <strong>pending admin approval</strong>.<br><br>
                Please check your email for the verification OTP.
            </p>
            <br><a href="index.php" style="color:#1a3a5c;font-weight:700;">← Back to Login</a>
        </div>
    <?php else: ?>
        <div class="info-box">
            ℹ️ Register using only university email address.
        </div>
        <?php if ($error): ?>
            <div class="alert-error"><?= $error ?></div>
        <?php endif; ?>
        <form method="POST" autocomplete="off">
            <?= csrfField() ?>
            <div class="form-group">
                <label>Full Name</label>
                <input type="text" name="name" placeholder="e.g. Darren Jason Watkins Jr."
                       value="<?= e($_POST['name'] ?? '') ?>" required>
            </div>
            <div class="row">
                <div class="form-group">
                    <label>Student ID</label>
                    <input type="text" name="studentid" placeholder="e.g. 20260001"
                           maxlength="8" value="<?= e($_POST['studentid'] ?? '') ?>" required>
                    <div class="hint">8 digits only</div>
                </div>
                <div class="form-group">
                    <label>Phone Number</label>
                    <input type="tel" name="phone" placeholder="e.g. 0123456789"
                           value="<?= e($_POST['phone'] ?? '') ?>">
                </div>
            </div>
            <div class="form-group">
                <label>Email Address</label>
                <input type="email" name="email" placeholder="20260001@student.unimy.edu.my"
                       value="<?= e($_POST['email'] ?? '') ?>" required>
            </div>
            <div class="row">
                <div class="form-group">
                    <label>Password</label>
                    <input type="password" name="password" placeholder="Min. 8 characters" required>
                </div>
                <div class="form-group">
                    <label>Confirm Password</label>
                    <input type="password" name="confirm" placeholder="Repeat password" required>
                </div>
            </div>
            <button type="submit" class="btn">Submit Registration</button>
        </form>
        <div class="back"><a href="index.php">← Back to Login</a></div>
    <?php endif; ?>
</div>
</body>
</html>