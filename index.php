<?php
require_once 'config.php';

// Already logged in? Go to dashboard
if (isset($_SESSION['user_id'])) {
    header('Location: dashboard.php');
    exit();
}

$error = '';
$msg   = '';

// Timeout notice
if (isset($_GET['msg']) && $_GET['msg'] === 'timeout') {
    $msg = 'You were logged out due to inactivity. Please sign in again.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();

    $email = trim($_POST['email'] ?? '');
    $pass  = $_POST['password'] ?? '';

    // Basic input check
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($pass) < 1) {
        $error = 'Please enter a valid email and password.';
    } else {
        // --- Rate limiting ---
        $attempts = getLoginAttempts($conn, $email);
        if ($attempts >= MAX_LOGIN_ATTEMPTS) {
            $error = 'Too many failed login attempts. Please wait ' . LOCKOUT_MINUTES . ' minutes before trying again.';
        } else {
            // --- Fetch user ---
            $stmt = $conn->prepare("SELECT UserID, Name, Email, Password, Role FROM users WHERE Email = ?");
            $stmt->bind_param('s', $email);
            $stmt->execute();
            $user = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            // --- Verify password (bcrypt) ---
            if ($user && password_verify($pass, $user['Password'])) {
                // NULL status = admin/coach/management (always allowed)
                // 'approved' = student approved
                // 'pending' or 'rejected' = block login
                $blocked = ($user['Status'] === 'pending' || $user['Status'] === 'rejected');
                if ($blocked) {
                    if ($user['Status'] === 'rejected') {
                        $error = 'Your membership application has been rejected. Please contact the Club Administrator.';
                    } else {
                        $error = 'Your account is pending approval. Please wait for the administrator to approve your membership.';
                    }
                } else {
                    // --- All good: create session ---
                    clearLoginAttempts($conn, $email);
                    session_regenerate_id(true);  // Prevent session fixation

                    $_SESSION['user_id']      = $user['UserID'];
                    $_SESSION['name']         = $user['Name'];
                    $_SESSION['email']        = $user['Email'];
                    $_SESSION['role']         = $user['Role'];
                    $_SESSION['last_activity'] = time();

                    header('Location: dashboard.php');
                    exit();
                }
            } else {
                // Wrong credentials — record attempt
                recordLoginAttempt($conn, $email);
                $remaining = MAX_LOGIN_ATTEMPTS - ($attempts + 1);
                if ($remaining > 0) {
                    $error = 'Invalid email or password. ' . $remaining . ' attempt(s) remaining before lockout.';
                } else {
                    $error = 'Too many failed attempts. Please wait ' . LOCKOUT_MINUTES . ' minutes.';
                }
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
    <title>UNIMY Sports Club – Login</title>
    <link rel="icon" type="image/png" href="../assets/unimy_logo.png">
    <style>
        * { margin:0; padding:0; box-sizing:border-box; }
        body {
            font-family:'Segoe UI',sans-serif;
            min-height:100vh;
            background:linear-gradient(180deg,#0f2640 0%,#1a3a5c 50%,#0d4a8a 100%);
            display:flex; align-items:center; justify-content:center; padding:20px;
        }
        .wrapper {
            display:flex; width:880px; max-width:100%;
            border-radius:16px; overflow:hidden;
            box-shadow:0 24px 64px rgba(0,0,0,0.45);
        }
        .hero {
            flex:1; background:linear-gradient(270deg,#f6c90e,#e6a800);
            padding:50px 40px; display:flex; flex-direction:column; justify-content:center; color:#1a3a5c;
        }
        .hero h1 { font-size:28px; font-weight:800; line-height:1.25; margin-bottom:10px; }
        .hero p  { font-size:14px; opacity:.8; margin-bottom:28px; line-height:1.7; }
        .hero ul { list-style:none; }
        .hero li { padding:7px 0; font-size:14px; font-weight:600; display:flex; align-items:center; gap:8px; }
        .hero li::before { content:'✓'; font-weight:900; }

        .form-box {
            background:#fff; padding:48px 40px;
            width:360px; display:flex; flex-direction:column; justify-content:center;
        }
        .form-box h2 { font-size:22px; font-weight:800; color:#1a3a5c; margin-bottom:4px; }
        .form-box p  { font-size:13px; color:#718096; margin-bottom:26px; }
        .form-group { margin-bottom:16px; }
        .logo-img {height:100px;width:auto;object-fit:contain;}
        
        label { display:block; font-size:12px; font-weight:700; color:#4a5568; margin-bottom:5px; text-transform:uppercase; letter-spacing:.4px; }
        input[type=email], input[type=password] {
            width:100%; padding:11px 14px;
            border:1.5px solid #cbd5e0; border-radius:8px;
            font-size:14px; transition:border .2s;
        }
        input:focus { outline:none; border-color:#1a3a5c; }
        .btn-login {
            width:100%; padding:13px; background:#1a3a5c; color:#fff;
            border:none; border-radius:8px; font-size:15px; font-weight:700;
            cursor:pointer; margin-top:6px; transition:background .2s;
        }
        .btn-login:hover { background:#0f2640; }

        .alert { padding:11px 14px; border-radius:7px; font-size:13px; margin-bottom:16px; }
        .alert-error   { background:#fed7d7; color:#742a2a; border-left:4px solid #e53e3e; }
        .alert-info    { background:#bee3f8; color:#2a4365; border-left:4px solid #3182ce; }

        .divider { height:1px; background:#e2e8f0; margin:18px 0; }
        .reg-link { text-align:center; font-size:13px; color:#718096; }
        .reg-link a { color:#1a3a5c; font-weight:700; text-decoration:none; }

        .demo { margin-top:20px; background:#f7fafc; border-radius:8px; padding:14px; }
        .demo h4 { font-size:11px; color:#718096; font-weight:700; text-transform:uppercase; letter-spacing:.5px; margin-bottom:10px; }
        .demo-row { display:flex; justify-content:space-between; font-size:12px; padding:4px 0; border-bottom:1px solid #e2e8f0; }
        .demo-row:last-child { border-bottom:none; }
        .demo-row b { color:#1a3a5c; }
        .demo-row span { color:#718096; }

        @media(max-width:680px){ .hero{display:none;} .form-box{width:100%;} }
    </style>
</head>
<body>
<div class="wrapper">
    <div class="hero">
        <img src="../assets/unimy_logo.png" alt="unimy_logo.png" class="logo-img"><br>
        <h1>UNIMY Sports Club</h1>
        <p>A centralised platform for managing sports club memberships, events, attendance, and announcements at UNIMY.</p>
        <p>*Mini project for System Analysis and Design.</p>
        <div class="demo">
            <h4>Demo Accounts</h4>
            <div class="demo-row"><b>admin@unimy.edu.my</b><span>Admin@123</span></div>
            <div class="demo-row"><b>student1@unimy.edu.my</b><span>Student@123</span></div>
            <div class="demo-row"><b>student2@unimy.edu.my</b><span>Student@123</span></div>
            <div class="demo-row"><b>student3@unimy.edu.my</b><span>Student@123</span></div>
            <div class="demo-row"><b>student4@unimy.edu.my</b><span>Student@123</span></div>
            <div class="demo-row"><b>coach@unimy.edu.my</b><span>Coach@123</span></div>
            <div class="demo-row"><b>management@unimy.edu.my</b><span>Mgmt@123</span></div>
        </div>
    </div>
    <div class="form-box">
        <h2>Welcome Back</h2>
        <p>Sign in to your account</p>

        <?php if ($msg): ?>
            <div class="alert alert-info"><?= e($msg) ?></div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="alert alert-error"><?= e($error) ?></div>
        <?php endif; ?>

        <form method="POST" autocomplete="off">
            <?= csrfField() ?>
            <div class="form-group">
                <label>Email Address</label>
                <input type="email" name="email" placeholder="yourname@unimy.edu.my" required
                       value="<?= isset($_POST['email']) ? e($_POST['email']) : '' ?>">
            </div>
            <div class="form-group">
                <label>Password</label>
                <input type="password" name="password" placeholder="Enter password" required>
            </div>
            <button type="submit" class="btn-login">Sign In →</button>
        </form>

        <div class="divider"></div>
        <div class="reg-link">New student? <a href="register.php">Register here</a></div>
    </div>
</div>
</body>
</html>