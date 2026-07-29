<?php
require_once 'config.php';
require_once 'header.php';

$uid  = $_SESSION['user_id'];
$role = $_SESSION['role'];
$msg  = '';

$stmt = $conn->prepare("SELECT Name, Email, Role, PhoneNumber FROM users WHERE UserID=?");
$stmt->bind_param('i', $uid); $stmt->execute();
$user = $stmt->get_result()->fetch_assoc(); $stmt->close();

// Fetch member + their clubs (comma-separated)
$stmt = $conn->prepare(
    "SELECT m.MemberID, m.StudentID, u.Status,
            GROUP_CONCAT(c.ClubName ORDER BY c.ClubName SEPARATOR ', ') AS Clubs
     FROM members m
     JOIN users u ON m.UserID=u.UserID
     LEFT JOIN member_clubs mc ON m.MemberID=mc.MemberID
     LEFT JOIN clubs c ON mc.ClubID=c.ClubID
     WHERE m.UserID=?
     GROUP BY m.MemberID"
);
$stmt->bind_param('i', $uid); $stmt->execute();
$member = $stmt->get_result()->fetch_assoc(); $stmt->close();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
    verifyCsrf();
    $name  = trim($_POST['name']  ?? '');
    $phone = trim($_POST['phone'] ?? '');
    if (strlen($name) < 3) {
        $msg = '<div class="alert alert-error">❌ Name must be at least 3 characters.</div>';
    } else {
        $stmt = $conn->prepare("UPDATE users SET Name=?, PhoneNumber=? WHERE UserID=?");
        $stmt->bind_param('ssi', $name, $phone, $uid); $stmt->execute(); $stmt->close();
        $_SESSION['name'] = $name;
        $user['Name'] = $name; $user['PhoneNumber'] = $phone;
        $msg = '<div class="alert alert-success">✅ Profile updated!</div>';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_password'])) {
    verifyCsrf();
    $current = $_POST['current_password'] ?? '';
    $new     = $_POST['new_password']     ?? '';
    $confirm = $_POST['confirm_password'] ?? '';
    $stmt = $conn->prepare("SELECT Password FROM users WHERE UserID=?");
    $stmt->bind_param('i', $uid); $stmt->execute();
    $stmt->bind_result($hashed); $stmt->fetch(); $stmt->close();

    if (!password_verify($current, $hashed))    $msg = '<div class="alert alert-error">❌ Current password incorrect.</div>';
    elseif (strlen($new) < 8)                   $msg = '<div class="alert alert-error">❌ New password must be at least 8 characters.</div>';
    elseif ($new !== $confirm)                  $msg = '<div class="alert alert-error">❌ Passwords do not match.</div>';
    elseif (password_verify($new, $hashed))     $msg = '<div class="alert alert-error">❌ New password cannot be same as current.</div>';
    else {
        $hash = password_hash($new, PASSWORD_BCRYPT);
        $stmt = $conn->prepare("UPDATE users SET Password=? WHERE UserID=?");
        $stmt->bind_param('si', $hash, $uid); $stmt->execute(); $stmt->close();
        $msg = '<div class="alert alert-success">✅ Password changed!</div>';
    }
}
?>

<div class="page-title">My Profile</div>
<?= $msg ?>

<div class="grid-2">
<div class="card">
    <h3 style="color:#1a3a5c;margin-bottom:16px;font-size:16px;">👤 Personal Information</h3>
    <form method="POST">
        <?= csrfField() ?>
        <div class="form-group"><label>Full Name</label>
            <input type="text" name="name" value="<?= e($user['Name']) ?>" required></div>
        <div class="form-group"><label>Email Address</label>
            <input type="email" value="<?= e($user['Email']) ?>" disabled style="background:#f7fafc;cursor:not-allowed;"></div>
        <div class="form-group"><label>Role</label>
            <input type="text" value="<?= ucfirst($user['Role']) ?>" disabled style="background:#f7fafc;cursor:not-allowed;"></div>
        <?php if ($member): ?>
        <div class="form-group"><label>Student ID</label>
            <input type="text" value="<?= e($member['StudentID']) ?>" disabled style="background:#f7fafc;cursor:not-allowed;"></div>
        <div class="form-group"><label>Phone Number</label>
            <input type="tel" name="phone" value="<?= e($user['PhoneNumber'] ?? '') ?>" placeholder="e.g. 0123456789"></div>
        <div class="form-group"><label>Clubs Joined</label>
            <input type="text" value="<?= e($member['Clubs'] ?? 'None — visit Clubs page to join') ?>" disabled style="background:#f7fafc;cursor:not-allowed;"></div>
        <!--
        <div class="form-group"><label>Membership Status</label>
            <?php $bc = match($member['Status']){'approved'=>'badge-success','pending'=>'badge-warning',default=>'badge-danger'}; ?>
            <span class="badge <?= $bc ?>" style="margin-top:6px;font-size:13px;"><?= ucfirst($member['Status']) ?></span>
        </div>
		-->
        <?php endif; ?>
        <button type="submit" name="update_profile" class="btn btn-primary">Save Changes</button>
    </form>
</div>

<div>
    <div class="card">
        <h3 style="color:#1a3a5c;margin-bottom:6px;font-size:16px;">🔒 Change Password</h3>
        <p style="color:#718096;font-size:13px;margin-bottom:18px;">Minimum 8 characters.</p>
        <form method="POST" autocomplete="off">
            <?= csrfField() ?>
            <div class="form-group"><label>Current Password</label>
                <input type="password" name="current_password" required></div>
            <div class="form-group"><label>New Password</label>
                <input type="password" name="new_password" placeholder="Min. 8 characters" required></div>
            <div class="form-group"><label>Confirm New Password</label>
                <input type="password" name="confirm_password" required></div>
            <button type="submit" name="change_password" class="btn btn-primary">Update Password</button>
        </form>
    </div>

    <?php if ($role === 'student' && $member): ?>
    <div class="card">
        <h3 style="color:#1a3a5c;margin-bottom:14px;font-size:16px;">📋 My Recent Attendance</h3>
        <?php
        $att = $conn->prepare("SELECT a.Status, e.EventName, e.EventDate FROM attendance a JOIN events e ON a.EventID=e.EventID WHERE a.MemberID=? ORDER BY e.EventDate DESC LIMIT 5");
        $att->bind_param('i', $member['MemberID']); $att->execute();
        $att_res = $att->get_result(); $att->close();
        ?>
        <?php if ($att_res->num_rows === 0): ?>
            <p style="color:#718096;font-size:13px;">No attendance records yet.</p>
        <?php else: ?>
        <div class="table-wrap"><table>
            <thead><tr><th>Event</th><th>Date</th><th>Status</th></tr></thead>
            <tbody>
            <?php while ($a = $att_res->fetch_assoc()): ?>
                <tr>
                    <td><?= e($a['EventName']) ?></td>
                    <td><?= date('d M Y', strtotime($a['EventDate'])) ?></td>
                    <td><?php $b = match($a['Status']){'present'=>'badge-success','late'=>'badge-warning',default=>'badge-danger'}; ?>
                        <span class="badge <?= $b ?>"><?= ucfirst($a['Status']) ?></span></td>
                </tr>
            <?php endwhile; ?>
            </tbody>
        </table></div>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</div>
</div>
</div></body></html>
