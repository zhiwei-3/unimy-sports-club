<?php
require_once 'config.php';
require_once 'header.php';

$role = $_SESSION['role'];

if ($role !== 'student') {
    $stmt = $conn->prepare("SELECT COUNT(*) FROM users WHERE Status='approved'");
    $stmt->execute(); $stmt->bind_result($total_members); $stmt->fetch(); $stmt->close();
    $stmt = $conn->prepare("SELECT COUNT(*) FROM users WHERE Status='pending'");
    $stmt->execute(); $stmt->bind_result($pending_count); $stmt->fetch(); $stmt->close();
    $stmt = $conn->prepare("SELECT COUNT(*) FROM events WHERE EventDate >= CURDATE()");
    $stmt->execute(); $stmt->bind_result($upcoming_events); $stmt->fetch(); $stmt->close();
    $stmt = $conn->prepare("SELECT COUNT(*) FROM clubs");
    $stmt->execute(); $stmt->bind_result($total_clubs); $stmt->fetch(); $stmt->close();
}

if ($role === 'student') {
    $uid = $_SESSION['user_id'];
    $stmt = $conn->prepare(
        "SELECT m.MemberID, u.Status,
                GROUP_CONCAT(c.ClubName ORDER BY c.ClubName SEPARATOR ', ') AS Clubs
         FROM members m
         JOIN users u ON m.UserID=u.UserID
         LEFT JOIN member_clubs mc ON m.MemberID=mc.MemberID
         LEFT JOIN clubs c ON mc.ClubID=c.ClubID
         WHERE m.UserID=? GROUP BY m.MemberID"
    );
    $stmt->bind_param('i', $uid); $stmt->execute();
    $my_member = $stmt->get_result()->fetch_assoc(); $stmt->close();

    if ($my_member) {
        $mid = $my_member['MemberID'];
        $stmt = $conn->prepare("SELECT COUNT(*) FROM attendance WHERE MemberID=? AND Status='present'");
        $stmt->bind_param('i', $mid); $stmt->execute(); $stmt->bind_result($my_present); $stmt->fetch(); $stmt->close();
        $stmt = $conn->prepare("SELECT COUNT(*) FROM event_registrations WHERE MemberID=?");
        $stmt->bind_param('i', $mid); $stmt->execute(); $stmt->bind_result($my_events); $stmt->fetch(); $stmt->close();
    }
}
?>

<div class="page-title">Dashboard</div>

<?php if ($role === 'student'): ?>
<div class="card" style="background:linear-gradient(135deg,#1a3a5c,#0d4a8a);color:#fff;margin-bottom:20px;">
    <div style="font-size:18px;font-weight:800;margin-bottom:4px;">Welcome back, <?= e($_SESSION['name']) ?>! 👋</div>
    <div style="font-size:13px;opacity:.8;">
        Clubs: <strong><?= e($my_member['Clubs'] ?? 'Not joined any club') ?></strong>
        <!-- &bull; Status: <strong><?= ucfirst($my_member['Status'] ?? 'N/A') ?></strong> -->
    </div>
</div>
<?php if (isset($my_member)): ?>
<div class="stats-grid">
    <div class="stat-card green"><div class="stat-num"><?= $my_present ?? 0 ?></div><div class="stat-lbl">Events Attended</div></div>
    <div class="stat-card yellow"><div class="stat-num"><?= $my_events ?? 0 ?></div><div class="stat-lbl">Events Registered</div></div>
</div>
<?php endif; ?>

<?php else: ?>
<div class="stats-grid">
    <div class="stat-card"><div class="stat-num"><?= $total_members ?></div><div class="stat-lbl">Approved Members</div></div>
    <div class="stat-card yellow"><div class="stat-num"><?= $pending_count ?></div><div class="stat-lbl">Pending Approvals</div></div>
    <div class="stat-card green"><div class="stat-num"><?= $upcoming_events ?></div><div class="stat-lbl">Upcoming Events</div></div>
    <div class="stat-card red"><div class="stat-num"><?= $total_clubs ?></div><div class="stat-lbl">Active Clubs</div></div>
</div>
<?php endif; ?>

<div class="grid-2">
<div class="card">
    <h3 style="color:#1a3a5c;margin-bottom:14px;font-size:16px;">📅 Upcoming Events</h3>
    <?php
    $stmt = $conn->prepare("SELECT e.EventName, e.EventDate, e.Venue, c.ClubName FROM events e LEFT JOIN clubs c ON e.ClubID=c.ClubID WHERE e.EventDate >= CURDATE() ORDER BY e.EventDate ASC LIMIT 5");
    $stmt->execute(); $events = $stmt->get_result(); $stmt->close();
    ?>
    <?php if ($events->num_rows === 0): ?>
        <p style="color:#718096;font-size:14px;">No upcoming events.</p>
    <?php else: ?>
        <table><thead><tr><th>Event</th><th>Date</th><th>Venue</th></tr></thead><tbody>
        <?php while ($ev = $events->fetch_assoc()): ?>
            <tr><td><?= e($ev['EventName']) ?></td><td><?= date('d M Y', strtotime($ev['EventDate'])) ?></td><td><?= e($ev['Venue'] ?? '—') ?></td></tr>
        <?php endwhile; ?>
        </tbody></table>
    <?php endif; ?>
</div>

<div class="card">
    <h3 style="color:#1a3a5c;margin-bottom:14px;font-size:16px;">📢 Announcements</h3>
    <?php
    $stmt = $conn->prepare("SELECT a.Title, a.Description, a.DatePosted, c.ClubName FROM announcements a LEFT JOIN clubs c ON a.ClubID=c.ClubID ORDER BY a.DatePosted DESC LIMIT 4");
    $stmt->execute(); $anns = $stmt->get_result(); $stmt->close();
    ?>
    <?php if ($anns->num_rows === 0): ?>
        <p style="color:#718096;font-size:14px;">No announcements yet.</p>
    <?php else: ?>
        <?php while ($a = $anns->fetch_assoc()): ?>
        <div style="padding:10px 0;border-bottom:1px solid #e2e8f0;">
            <div style="font-weight:700;font-size:14px;color:#1a3a5c;"><?= e($a['Title']) ?></div>
            <div style="font-size:11px;color:#718096;margin-top:2px;"><?= e($a['ClubName'] ?? 'General') ?> &bull; <?= date('d M Y', strtotime($a['DatePosted'])) ?></div>
            <div style="font-size:13px;color:#4a5568;margin-top:5px;line-height:1.5;"><?= e(mb_substr($a['Description'], 0, 110)) ?>…</div>
        </div>
        <?php endwhile; ?>
    <?php endif; ?>
</div>
</div>

<?php if ($_SESSION['role'] === 'admin' && $pending_count > 0): ?>
<div class="card">
    <h3 style="color:#1a3a5c;margin-bottom:14px;font-size:16px;">⏳ Pending Member Approvals
        <span class="badge badge-warning" style="margin-left:8px;"><?= $pending_count ?></span>
    </h3>
    <?php
    $stmt = $conn->prepare(
        "SELECT m.MemberID, m.StudentID, u.Name, u.Email, u.CreatedAt
         FROM members m JOIN users u ON m.UserID=u.UserID
         WHERE u.Status='pending' ORDER BY u.CreatedAt ASC"
    );
    $stmt->execute(); $pending = $stmt->get_result(); $stmt->close();
    ?>
    <table><thead><tr><th>Name</th><th>Student ID</th><th>Registered</th><th>Action</th></tr></thead><tbody>
    <?php while ($p = $pending->fetch_assoc()): ?>
        <tr>
            <td><strong><?= e($p['Name']) ?></strong><br><small style="color:#718096;"><?= e($p['Email']) ?></small></td>
            <td><?= e($p['StudentID']) ?></td>
            <td><?= date('d M Y', strtotime($p['CreatedAt'])) ?></td>
            <td>
                <a href="members.php?approve=<?= $p['MemberID'] ?>" class="btn btn-success btn-sm">✓ Approve</a>
                <a href="members.php?reject=<?= $p['MemberID'] ?>"  class="btn btn-danger btn-sm">✗ Reject</a>
            </td>
        </tr>
    <?php endwhile; ?>
    </tbody></table>
</div>
<?php endif; ?>

</div></body></html>
