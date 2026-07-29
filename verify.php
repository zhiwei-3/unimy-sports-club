<?php
require_once 'config.php';

if (isset($_SESSION['user_id'])) {
    header('Location: dashboard.php');
    exit();
}

$msg     = '';
$error   = '';
$success = false;
$uid     = (int)($_GET['uid'] ?? 0);

if (!$uid) {
    header('Location: index.php');
    exit();
}

// Get user info
$stmt = $conn->prepare("SELECT Name, Email, Status FROM users WHERE UserID=? AND Role='student'");
$stmt->bind_param('i', $uid); $stmt->execute();
$user = $stmt->get_result()->fetch_assoc(); $stmt->close();

if (!$user || $user['Status'] === 'approved') {
    header('Location: index.php');
    exit();
}

// ── Resend OTP
if (isset($_GET['resend'])) {
    $otp       = str_pad(random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $expiresAt = date('Y-m-d H:i:s', strtotime('+15 minutes'));

    $del = $conn->prepare("DELETE FROM email_verifications WHERE UserID=?");
    $del->bind_param('i', $uid); $del->execute(); $del->close();

    $ins = $conn->prepare("INSERT INTO email_verifications (UserID, OTP, ExpiresAt) VALUES (?,?,?)");
    $ins->bind_param('iss', $uid, $otp, $expiresAt); $ins->execute(); $ins->close();

    // Send new OTP email
    $to = $user['Email']; $name = $user['Name'];
    $subject = 'UNIMY Sports Club — New OTP';
    $body = "Dear $name,\r\n\r\nYour new OTP is: $otp\r\n\r\nValid for 15 minutes.\r\n\r\nUNIMY Sports Club";
    $headers = "From: UNIMY Sports Club <noreply@unimy.edu.my>\r\nContent-Type: text/plain";
    @mail($to, $subject, $body, $headers);
    $msg = '<div class="alert-info">📧 A new OTP has been sent to ' . htmlspecialchars($to) . '</div>';
}

// ── Verify OTP
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $enteredOtp = trim($_POST['otp'] ?? '');

    if (!preg_match('/^\d{6}$/', $enteredOtp)) {
        $error = 'Please enter a valid 6-digit OTP.';
    } else {
        $stmt = $conn->prepare(
            "SELECT VerifyID FROM email_verifications
             WHERE UserID=? AND OTP=? AND ExpiresAt > NOW()"
        );
        $stmt->bind_param('is', $uid, $enteredOtp); $stmt->execute();
        $stmt->store_result();

        if ($stmt->num_rows > 0) {
            $stmt->close();

            // Approve the user
            $upd = $conn->prepare("UPDATE users SET Status='approved' WHERE UserID=?");
            $upd->bind_param('i', $uid); $upd->execute(); $upd->close();

            // Delete used OTP
            $del = $conn->prepare("DELETE FROM email_verifications WHERE UserID=?");
            $del->bind_param('i', $uid); $del->execute(); $del->close();

            $success = true;
        } else {
            $stmt->close();
            $error = 'Invalid or expired OTP. Please try again or request a new one.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>UNIMY Sports Club – Verify Email</title>
    <style>
        *{margin:0;padding:0;box-sizing:border-box;}
        body{font-family:'Segoe UI',sans-serif;min-height:100vh;background:linear-gradient(135deg,#0f2640,#1a3a5c);display:flex;align-items:center;justify-content:center;padding:20px;}
        .box{background:#fff;border-radius:14px;padding:40px;width:440px;max-width:100%;box-shadow:0 20px 60px rgba(0,0,0,.3);text-align:center;}
        .icon{font-size:56px;margin-bottom:16px;}
        h2{font-size:22px;font-weight:800;color:#1a3a5c;margin-bottom:8px;}
        .sub{font-size:13px;color:#718096;margin-bottom:24px;line-height:1.6;}
        .email-badge{background:#ebf8ff;color:#2a4365;border-radius:8px;padding:8px 16px;font-size:14px;font-weight:600;display:inline-block;margin-bottom:24px;}
        .otp-input{
            width:100%;padding:16px;font-size:28px;font-weight:800;text-align:center;
            border:2px solid #cbd5e0;border-radius:10px;letter-spacing:12px;
            color:#1a3a5c;transition:border .2s;
        }
        .otp-input:focus{outline:none;border-color:#1a3a5c;}
        .btn{width:100%;padding:13px;background:#1a3a5c;color:#fff;border:none;border-radius:8px;font-size:15px;font-weight:700;cursor:pointer;margin-top:14px;}
        .btn:hover{background:#0f2640;}
        .alert-error{background:#fed7d7;color:#742a2a;border-left:4px solid #e53e3e;padding:10px 14px;border-radius:7px;font-size:13px;margin-bottom:14px;text-align:left;}
        .alert-info{background:#bee3f8;color:#2a4365;border-left:4px solid #3182ce;padding:10px 14px;border-radius:7px;font-size:13px;margin-bottom:14px;text-align:left;}
        .resend{margin-top:16px;font-size:13px;color:#718096;}
        .resend a{color:#1a3a5c;font-weight:700;text-decoration:none;}
        .success-icon{font-size:64px;margin-bottom:16px;}
        .timer{font-size:12px;color:#a0aec0;margin-top:8px;}
    </style>
</head>
<body>
<div class="box">
    <?php if ($success): ?>
        <div class="success-icon">✅</div>
        <h2 style="color:#276749;">Email Verified!</h2>
        <p style="color:#4a5568;font-size:14px;margin:12px 0 24px;line-height:1.7;">
            Your account has been <strong>approved</strong>.<br>
            You can now log in and join your clubs!
        </p>
        <a href="index.php" style="display:block;padding:13px;background:#38a169;color:#fff;border-radius:8px;font-size:15px;font-weight:700;text-decoration:none;">
            → Go to Login
        </a>
    <?php else: ?>
        <div class="icon">📧</div>
        <h2>Verify Your Email</h2>
        <p class="sub">We sent a 6-digit OTP to your email address.</p>
        <div class="email-badge"><?= e($user['Email']) ?></div>

        <?php if ($msg): ?><div class="alert-info"><?= $msg ?></div><?php endif; ?>
        <?php if ($error): ?><div class="alert-error"><?= e($error) ?></div><?php endif; ?>

        <form method="POST">
            <?= csrfField() ?>
            <input type="text" name="otp" class="otp-input"
                   placeholder="000000" maxlength="6"
                   pattern="\d{6}" inputmode="numeric" autocomplete="one-time-code" required>
            <div class="timer">⏱ OTP expires in 15 minutes</div>
            <button type="submit" class="btn">Verify OTP</button>
        </form>

        <div class="resend">
            Didn't receive the email?
            <a href="verify.php?uid=<?= $uid ?>&resend=1">Resend OTP</a>
        </div>
        <div style="margin-top:14px;font-size:12px;color:#a0aec0;">
            <a href="index.php" style="color:#718096;">← Back to Login</a>
        </div>
    <?php endif; ?>
</div>
</body>
</html>
