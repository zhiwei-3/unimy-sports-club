<?php
require_once 'config.php';
require_once 'header.php';

$uid = $_SESSION['user_id'];
$member = $conn->query("SELECT * FROM members WHERE UserID=$uid")->fetch_assoc();
?>

<div class="page-title">My Attendance Record</div>

<?php if (!$member): ?>
    <div class="card"><div class="alert alert-error">No membership record found.</div></div>
<?php else:
    $mid = $member['MemberID'];
    $att = $conn->query("SELECT a.*, e.EventName, e.EventDate, e.Venue FROM attendance a JOIN events e ON a.EventID=e.EventID WHERE a.MemberID=$mid ORDER BY e.EventDate DESC");
    $present = $conn->query("SELECT COUNT(*) as c FROM attendance WHERE MemberID=$mid AND Status='present'")->fetch_assoc()['c'];
    $late    = $conn->query("SELECT COUNT(*) as c FROM attendance WHERE MemberID=$mid AND Status='late'")->fetch_assoc()['c'];
    $absent  = $conn->query("SELECT COUNT(*) as c FROM attendance WHERE MemberID=$mid AND Status='absent'")->fetch_assoc()['c'];
?>
<div class="stats-grid">
    <div class="stat-card green"><div class="stat-number"><?= $present ?></div><div class="stat-label">Present</div></div>
    <div class="stat-card yellow"><div class="stat-number"><?= $late ?></div><div class="stat-label">Late</div></div>
    <div class="stat-card red"><div class="stat-number"><?= $absent ?></div><div class="stat-label">Absent</div></div>
</div>

<div class="card">
    <h3 style="color:#1a3a5c;margin-bottom:14px;">📋 Attendance History</h3>
    <?php if ($att->num_rows === 0): ?>
        <p style="color:#718096;">No attendance records yet.</p>
    <?php else: ?>
    <table>
        <thead><tr><th>#</th><th>Event</th><th>Date</th><th>Venue</th><th>Status</th></tr></thead>
        <tbody>
        <?php $i=1; while ($a = $att->fetch_assoc()): ?>
            <tr>
                <td><?= $i++ ?></td>
                <td><?= htmlspecialchars($a['EventName']) ?></td>
                <td><?= date('d M Y', strtotime($a['EventDate'])) ?></td>
                <td><?= htmlspecialchars($a['Venue'] ?? '-') ?></td>
                <td>
                    <?php $b = $a['Status']==='present'?'badge-success':($a['Status']==='late'?'badge-warning':'badge-danger'); ?>
                    <span class="badge <?= $b ?>"><?= ucfirst($a['Status']) ?></span>
                </td>
            </tr>
        <?php endwhile; ?>
        </tbody>
    </table>
    <?php endif; ?>
</div>
<?php endif; ?>

</div></body></html>
