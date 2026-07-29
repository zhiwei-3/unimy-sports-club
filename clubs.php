<?php
require_once 'config.php';
require_once 'header.php';

$role = $_SESSION['role'];
$uid  = $_SESSION['user_id'];
$msg  = '';

// ── Student: join a club
if ($role === 'student' && isset($_GET['join'])) {
    $clubId = (int)$_GET['join'];

    $stmt = $conn->prepare("SELECT m.MemberID, u.Status FROM members m JOIN users u ON m.UserID=u.UserID WHERE m.UserID=?");
    $stmt->bind_param('i', $uid); $stmt->execute();
    $me = $stmt->get_result()->fetch_assoc(); $stmt->close();

    if (!$me) {
        $msg = '<div class="alert alert-error">❌ No membership record found.</div>';
    } elseif ($me['Status'] !== 'approved') {
        $msg = '<div class="alert alert-error">❌ Only approved members can join a club.</div>';
    } else {
        $mid = $me['MemberID'];
        // Check if already in this club
        $chk = $conn->prepare("SELECT 1 FROM member_clubs WHERE MemberID=? AND ClubID=?");
        $chk->bind_param('ii', $mid, $clubId); $chk->execute(); $chk->store_result();
        if ($chk->num_rows > 0) {
            $msg = '<div class="alert alert-info">ℹ️ You are already a member of this club.</div>';
        } else {
            $ins = $conn->prepare("INSERT INTO member_clubs (MemberID, ClubID) VALUES (?,?)");
            $ins->bind_param('ii', $mid, $clubId); $ins->execute(); $ins->close();
            $msg = '<div class="alert alert-success">✅ You have successfully joined the club!</div>';
        }
        $chk->close();
    }
}

// ── Student: leave a club
if ($role === 'student' && isset($_GET['leave'])) {
    $clubId = (int)$_GET['leave'];
    $stmt = $conn->prepare("SELECT MemberID FROM members WHERE UserID=?");
    $stmt->bind_param('i', $uid); $stmt->execute();
    $stmt->bind_result($mid); $stmt->fetch(); $stmt->close();
    if ($mid) {
        $del = $conn->prepare("DELETE FROM member_clubs WHERE MemberID=? AND ClubID=?");
        $del->bind_param('ii', $mid, $clubId); $del->execute(); $del->close();
        $msg = '<div class="alert alert-success">✅ You have left the club.</div>';
    }
}

// ── Admin: add club
if ($role === 'admin' && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_club'])) {
    verifyCsrf();
    $name = trim($_POST['club_name'] ?? '');
    $desc = trim($_POST['description'] ?? '');
    if (strlen($name) < 3) {
        $msg = '<div class="alert alert-error">Club name must be at least 3 characters.</div>';
    } else {
        $chk = $conn->prepare("SELECT ClubID FROM clubs WHERE ClubName=?");
        $chk->bind_param('s', $name); $chk->execute(); $chk->store_result();
        if ($chk->num_rows > 0) {
            $msg = '<div class="alert alert-error">A club with this name already exists.</div>';
        } else {
            $stmt = $conn->prepare("INSERT INTO clubs (ClubName, Description) VALUES (?,?)");
            $stmt->bind_param('ss', $name, $desc); $stmt->execute(); $stmt->close();
            $msg = '<div class="alert alert-success">✅ Club added!</div>';
        }
        $chk->close();
    }
}

// ── Admin: edit club
if ($role === 'admin' && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_club'])) {
    verifyCsrf();
    $id = (int)$_POST['club_id']; $name = trim($_POST['club_name'] ?? ''); $desc = trim($_POST['description'] ?? '');
    if ($id && strlen($name) >= 3) {
        $stmt = $conn->prepare("UPDATE clubs SET ClubName=?, Description=? WHERE ClubID=?");
        $stmt->bind_param('ssi', $name, $desc, $id); $stmt->execute(); $stmt->close();
        $msg = '<div class="alert alert-success">✅ Club updated.</div>';
    }
}

// ── Admin: delete club
if ($role === 'admin' && isset($_GET['delete'])) {
    $id = (int)$_GET['delete'];
    $chk = $conn->prepare("SELECT COUNT(*) FROM member_clubs WHERE ClubID=?");
    $chk->bind_param('i', $id); $chk->execute(); $chk->bind_result($cnt); $chk->fetch(); $chk->close();
    if ($cnt > 0) {
        $msg = '<div class="alert alert-error">Cannot delete — '.$cnt.' member(s) in this club. Remove them first.</div>';
    } else {
        $stmt = $conn->prepare("DELETE FROM clubs WHERE ClubID=?");
        $stmt->bind_param('i', $id); $stmt->execute(); $stmt->close();
        $msg = '<div class="alert alert-success">Club deleted.</div>';
    }
}

// ── Edit mode
$editClub = null;
if ($role === 'admin' && isset($_GET['edit'])) {
    $id = (int)$_GET['edit'];
    $stmt = $conn->prepare("SELECT * FROM clubs WHERE ClubID=?");
    $stmt->bind_param('i', $id); $stmt->execute();
    $editClub = $stmt->get_result()->fetch_assoc(); $stmt->close();
}

// ── Get student's joined clubs
$myClubIds = [];
$myStatus  = null;
$myMid     = null;
if ($role === 'student') {
    $stmt = $conn->prepare("SELECT m.MemberID, u.Status FROM members m JOIN users u ON m.UserID=u.UserID WHERE m.UserID=?");
    $stmt->bind_param('i', $uid); $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc(); $stmt->close();
    $myStatus = $row['Status'] ?? null;
    $myMid    = $row['MemberID'] ?? null;
    if ($myMid) {
        $stmt = $conn->prepare("SELECT ClubID FROM member_clubs WHERE MemberID=?");
        $stmt->bind_param('i', $myMid); $stmt->execute();
        $res = $stmt->get_result(); $stmt->close();
        while ($r = $res->fetch_assoc()) $myClubIds[] = $r['ClubID'];
    }
}

// ── All clubs with member count
$stmt = $conn->prepare(
    "SELECT c.ClubID, c.ClubName, c.Description, c.CreatedAt, COUNT(mc.MemberID) AS member_count
     FROM clubs c LEFT JOIN member_clubs mc ON c.ClubID=mc.ClubID
     GROUP BY c.ClubID ORDER BY c.ClubName"
);
$stmt->execute(); $clubs = $stmt->get_result(); $stmt->close();
?>

<div class="page-title">Clubs</div>
<?= $msg ?>

<?php if ($role === 'admin'): ?>
<div class="card">
    <?php if ($editClub): ?>
        <h3 style="color:#1a3a5c;margin-bottom:14px;font-size:16px;">✏️ Edit Club</h3>
        <form method="POST" style="display:grid;grid-template-columns:1fr 2fr auto;gap:12px;align-items:end;">
            <?= csrfField() ?>
            <input type="hidden" name="club_id" value="<?= $editClub['ClubID'] ?>">
            <div class="form-group" style="margin:0;"><label>Club Name *</label>
                <input type="text" name="club_name" value="<?= e($editClub['ClubName']) ?>" required></div>
            <div class="form-group" style="margin:0;"><label>Description</label>
                <input type="text" name="description" value="<?= e($editClub['Description'] ?? '') ?>"></div>
            <div style="display:flex;gap:8px;margin-bottom:1px;">
                <button type="submit" name="edit_club" class="btn btn-success" style="height:40px;">Save</button>
                <a href="clubs.php" class="btn btn-warning" style="height:40px;line-height:22px;">Cancel</a>
            </div>
        </form>
    <?php else: ?>
        <h3 style="color:#1a3a5c;margin-bottom:14px;font-size:16px;">➕ Add New Club</h3>
        <form method="POST" style="display:grid;grid-template-columns:1fr 2fr auto;gap:12px;align-items:end;">
            <?= csrfField() ?>
            <div class="form-group" style="margin:0;"><label>Club Name *</label>
                <input type="text" name="club_name" placeholder="e.g. Tennis Club" required></div>
            <div class="form-group" style="margin:0;"><label>Description</label>
                <input type="text" name="description" placeholder="Brief description"></div>
            <button type="submit" name="add_club" class="btn btn-primary" style="height:40px;margin-bottom:1px;">Add Club</button>
        </form>
    <?php endif; ?>
</div>
<?php endif; ?>

<?php if ($role === 'student' && $myStatus === 'approved' && empty($myClubIds)): ?>
<div class="alert alert-info">ℹ️ You are currently not in any clubs. Click <strong>Join</strong> to select your clubs. You can join more than one.</div>
<?php endif; ?>

<div class="card">
    <h3 style="color:#1a3a5c;margin-bottom:16px;font-size:16px;">🏅 All Sports Clubs</h3>
    <div class="table-wrap">
    <table>
        <thead><tr><th>#</th><th>Club Name</th><th>Description</th><th>Members</th><th>Since</th><th>Action</th></tr></thead>
        <tbody>
        <?php $i=1; while ($c = $clubs->fetch_assoc()): ?>
            <tr>
                <td><?= $i++ ?></td>
                <td><strong><?= e($c['ClubName']) ?></strong></td>
                <td style="color:#4a5568;"><?= e($c['Description'] ?? '—') ?></td>
                <td><span class="badge badge-info"><?= $c['member_count'] ?> member<?= $c['member_count']!=1?'s':'' ?></span></td>
                <td><?= date('d M Y', strtotime($c['CreatedAt'])) ?></td>
                <td style="white-space:nowrap;">
                    <?php if ($role === 'student' && $myStatus === 'approved'): ?>
                        <?php if (in_array($c['ClubID'], $myClubIds)): ?>
                            <span class="badge badge-success">✓ Joined</span>
                            <a href="clubs.php?leave=<?= $c['ClubID'] ?>"
                               onclick="return confirm('Leave <?= e($c['ClubName']) ?>?')"
                               class="btn btn-danger btn-sm">Leave</a>
                        <?php else: ?>
                            <a href="clubs.php?join=<?= $c['ClubID'] ?>"
                               onclick="return confirm('Join <?= e($c['ClubName']) ?>?')"
                               class="btn btn-warning btn-sm">Join</a>
                        <?php endif; ?>
                    <?php elseif ($role === 'student'): ?>
                        <span style="color:#a0aec0;font-size:12px;">Pending approval</span>
                    <?php elseif ($role === 'admin'): ?>
                        <a href="clubs.php?edit=<?= $c['ClubID'] ?>" class="btn btn-warning btn-sm">Edit</a>
                        <a href="clubs.php?delete=<?= $c['ClubID'] ?>"
                           onclick="return confirm('Delete this club?')"
                           class="btn btn-danger btn-sm">Delete</a>
                    <?php else: ?>
                        <span style="color:#a0aec0;font-size:12px;">—</span>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endwhile; ?>
        </tbody>
    </table>
    </div>
</div>

</div></body></html>
