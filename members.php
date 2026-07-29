<?php
require_once 'config.php';
requireRole('admin', 'coach');
require_once 'header.php';

$msg = '';

if (isset($_GET['approve']) && $_SESSION['role'] === 'admin') {
    $id = (int)$_GET['approve'];
    $s = $conn->prepare("SELECT UserID FROM members WHERE MemberID=?");
    $s->bind_param('i', $id); $s->execute(); $s->bind_result($uid); $s->fetch(); $s->close();
    if ($uid) {
        $s1 = $conn->prepare("UPDATE users SET Status='approved' WHERE UserID=?");
        $s1->bind_param('i', $uid); $s1->execute(); $s1->close();
        $msg = '<div class="alert alert-success">✅ Member approved. They can now log in.</div>';
    }
}

if (isset($_GET['reject']) && $_SESSION['role'] === 'admin') {
    $id = (int)$_GET['reject'];
    $s = $conn->prepare("SELECT UserID FROM members WHERE MemberID=?");
    $s->bind_param('i', $id); $s->execute(); $s->bind_result($uid); $s->fetch(); $s->close();
    if ($uid) {
        $s1 = $conn->prepare("UPDATE users SET Status='rejected' WHERE UserID=?");
        $s1->bind_param('i', $uid); $s1->execute(); $s1->close();
        $msg = '<div class="alert alert-error">❌ Member rejected.</div>';
    }
}

if (isset($_GET['delete']) && $_SESSION['role'] === 'admin') {
    $id = (int)$_GET['delete'];
    $stmt = $conn->prepare("SELECT UserID FROM members WHERE MemberID=?");
    $stmt->bind_param('i', $id); $stmt->execute();
    $stmt->bind_result($uid); $stmt->fetch(); $stmt->close();
    if ($uid && $uid === (int)$_SESSION['user_id']) {
        $msg = '<div class="alert alert-error">❌ You cannot delete your own account.</div>';
    } elseif ($uid) {
        $s = $conn->prepare("DELETE FROM users WHERE UserID=?");
        $s->bind_param('i', $uid); $s->execute(); $s->close();
        $msg = '<div class="alert alert-success">🗑️ User deleted.</div>';
    }
}

$filter  = $_GET['status'] ?? 'all';
if (!in_array($filter, ['all','approved','pending','rejected'])) $filter = 'all';

// Clubs shown as comma-separated list from member_clubs
if ($filter === 'all') {
    $stmt = $conn->prepare(
        "SELECT m.MemberID, m.StudentID, u.Name, u.Email, u.PhoneNumber, u.Status, u.CreatedAt,
                GROUP_CONCAT(c.ClubName ORDER BY c.ClubName SEPARATOR ', ') AS Clubs
         FROM members m
         JOIN users u ON m.UserID=u.UserID
         LEFT JOIN member_clubs mc ON m.MemberID=mc.MemberID
         LEFT JOIN clubs c ON mc.ClubID=c.ClubID
         GROUP BY m.MemberID
         ORDER BY FIELD(u.Status,'pending','approved','rejected'), u.CreatedAt ASC"
    );
} else {
    $stmt = $conn->prepare(
        "SELECT m.MemberID, m.StudentID, u.Name, u.Email, u.PhoneNumber, u.Status, u.CreatedAt,
                GROUP_CONCAT(c.ClubName ORDER BY c.ClubName SEPARATOR ', ') AS Clubs
         FROM members m
         JOIN users u ON m.UserID=u.UserID
         LEFT JOIN member_clubs mc ON m.MemberID=mc.MemberID
         LEFT JOIN clubs c ON mc.ClubID=c.ClubID
         WHERE u.Status=?
         GROUP BY m.MemberID
         ORDER BY u.CreatedAt ASC"
    );
    $stmt->bind_param('s', $filter);
}
$stmt->execute();
$members = $stmt->get_result();
$stmt->close();
?>

<div class="page-title">Members</div>
<?= $msg ?>

<div class="card">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:16px;flex-wrap:wrap;gap:10px;">
        <div style="display:flex;gap:6px;flex-wrap:wrap;">
            <a href="members.php?status=all"     class="btn btn-primary btn-sm">All</a>
            <a href="members.php?status=pending"  class="btn btn-warning btn-sm">Pending</a>
            <a href="members.php?status=approved" class="btn btn-success btn-sm">Approved</a>
            <a href="members.php?status=rejected" class="btn btn-danger  btn-sm">Rejected</a>
        </div>
        <span style="font-size:13px;color:#718096;"><?= $members->num_rows ?> record(s)</span>
    </div>
    <div class="table-wrap">
    <table>
        <thead>
            <tr>
                <th>#</th><th>Name / Email</th><th>Student ID</th><th>Phone</th>
                <th>Clubs</th><th>Registered</th><th>Status</th>
                <?php if ($_SESSION['role'] === 'admin'): ?><th>Action</th><?php endif; ?>
            </tr>
        </thead>
        <tbody>
        <?php if ($members->num_rows === 0): ?>
            <tr><td colspan="8" style="text-align:center;color:#718096;padding:28px;">No records found.</td></tr>
        <?php endif; ?>
        <?php $i=1; while ($m = $members->fetch_assoc()): ?>
            <tr>
                <td><?= $i++ ?></td>
                <td><strong><?= e($m['Name']) ?></strong><br><small style="color:#718096;"><?= e($m['Email']) ?></small></td>
                <td><?= e($m['StudentID']) ?></td>
                <td><?= e($m['PhoneNumber'] ?? '—') ?></td>
                <td><?= e($m['Clubs'] ?? '—') ?></td>
                <td><?= date('d M Y', strtotime($m['CreatedAt'])) ?></td>
                <td>
                    <?php $bc = match($m['Status']){'approved'=>'badge-success','pending'=>'badge-warning',default=>'badge-danger'}; ?>
                    <span class="badge <?= $bc ?>"><?= ucfirst($m['Status']) ?></span>
                </td>
                <?php if ($_SESSION['role'] === 'admin'): ?>
                <td style="white-space:nowrap;">
                    <?php if ($m['Status'] === 'pending'): ?>
                        <a href="members.php?approve=<?= $m['MemberID'] ?>&status=<?= $filter ?>" class="btn btn-success btn-sm">✓ Approve</a>
                        <a href="members.php?reject=<?= $m['MemberID'] ?>&status=<?= $filter ?>"  class="btn btn-danger btn-sm">✗ Reject</a>
                    <?php elseif ($m['Status'] === 'approved'): ?>
                        <a href="members.php?reject=<?= $m['MemberID'] ?>&status=<?= $filter ?>"
                           onclick="return confirm('Block this member?')" class="btn btn-danger btn-sm">Block</a>
                    <?php else: ?>
                        <a href="members.php?approve=<?= $m['MemberID'] ?>&status=<?= $filter ?>" class="btn btn-success btn-sm">Re-approve</a>
                    <?php endif; ?>
                    <a href="members.php?delete=<?= $m['MemberID'] ?>&status=<?= $filter ?>"
                       onclick="return confirm('Permanently delete this user?')"
                       class="btn btn-danger btn-sm">🗑 Delete</a>
                </td>
                <?php endif; ?>
            </tr>
        <?php endwhile; ?>
        </tbody>
    </table>
    </div>
</div>
</div></body></html>
