<?php
require_once 'config.php';
requireRole('admin', 'management');
require_once 'header.php';

$total_members = $conn->query("SELECT COUNT(*) as c FROM users WHERE Status='approved' AND Role='student'")->fetch_assoc()['c'];
$total_events  = $conn->query("SELECT COUNT(*) as c FROM events")->fetch_assoc()['c'];
$total_clubs   = $conn->query("SELECT COUNT(*) as c FROM clubs")->fetch_assoc()['c'];
$total_present = $conn->query("SELECT COUNT(*) as c FROM attendance WHERE Status='present'")->fetch_assoc()['c'];
$total_absent  = $conn->query("SELECT COUNT(*) as c FROM attendance WHERE Status='absent'")->fetch_assoc()['c'];
$total_late    = $conn->query("SELECT COUNT(*) as c FROM attendance WHERE Status='late'")->fetch_assoc()['c'];

// Members per club — now uses member_clubs junction table
$members_per_club = $conn->query(
    "SELECT c.ClubName, COUNT(mc.MemberID) as total
     FROM clubs c
     LEFT JOIN member_clubs mc ON c.ClubID=mc.ClubID
     LEFT JOIN users u ON mc.MemberID=(SELECT MemberID FROM members WHERE UserID=u.UserID LIMIT 1) AND u.Status='approved'
     GROUP BY c.ClubID ORDER BY total DESC"
);

// Simpler accurate version
$members_per_club = $conn->query(
    "SELECT c.ClubName,
            COUNT(DISTINCT mc.MemberID) as total
     FROM clubs c
     LEFT JOIN member_clubs mc ON c.ClubID=mc.ClubID
     LEFT JOIN members m ON mc.MemberID=m.MemberID
     LEFT JOIN users u ON m.UserID=u.UserID AND u.Status='approved'
     GROUP BY c.ClubID ORDER BY total DESC"
);

$att_per_event = $conn->query(
    "SELECT e.EventName, e.EventDate,
     SUM(a.Status='present') as present,
     SUM(a.Status='absent') as absent,
     SUM(a.Status='late') as late,
     COUNT(a.AttendanceID) as total
     FROM events e LEFT JOIN attendance a ON e.EventID=a.EventID
     GROUP BY e.EventID ORDER BY e.EventDate DESC LIMIT 10"
);

// Top members — clubs shown as comma-separated
$top_members = $conn->query(
    "SELECT u.Name, m.StudentID,
            GROUP_CONCAT(DISTINCT c.ClubName ORDER BY c.ClubName SEPARATOR ', ') AS Clubs,
            COUNT(a.AttendanceID) as count
     FROM members m
     JOIN users u ON m.UserID=u.UserID
     LEFT JOIN member_clubs mc ON m.MemberID=mc.MemberID
     LEFT JOIN clubs c ON mc.ClubID=c.ClubID
     LEFT JOIN attendance a ON m.MemberID=a.MemberID AND a.Status='present'
     WHERE u.Status='approved'
     GROUP BY m.MemberID ORDER BY count DESC LIMIT 10"
);
?>

<div class="page-title">Reports & Statistics</div>

<div class="stats-grid">
    <div class="stat-card"><div class="stat-num"><?= $total_members ?></div><div class="stat-lbl">Total Approved Members</div></div>
    <div class="stat-card green"><div class="stat-num"><?= $total_events ?></div><div class="stat-lbl">Total Events</div></div>
    <div class="stat-card yellow"><div class="stat-num"><?= $total_clubs ?></div><div class="stat-lbl">Active Clubs</div></div>
    <div class="stat-card red"><div class="stat-num"><?= $total_present ?></div><div class="stat-lbl">Total Present</div></div>
</div>

<div class="grid-2">
<div class="card">
    <h3 style="color:#1a3a5c;margin-bottom:14px;">👥 Members per Club</h3>
    <div class="table-wrap"><table>
        <thead><tr><th>Club</th><th>Members</th><th>Visual</th></tr></thead>
        <tbody>
        <?php while ($row = $members_per_club->fetch_assoc()): ?>
            <tr>
                <td><?= e($row['ClubName']) ?></td>
                <td><?= $row['total'] ?></td>
                <td>
                    <div style="background:#e2e8f0;border-radius:4px;height:12px;width:100%;max-width:120px;">
                        <div style="background:#1a3a5c;border-radius:4px;height:12px;width:<?= min(100, $row['total'] * 20) ?>%;"></div>
                    </div>
                </td>
            </tr>
        <?php endwhile; ?>
        </tbody>
    </table></div>
</div>

<div class="card">
    <h3 style="color:#1a3a5c;margin-bottom:14px;">📊 Attendance Summary</h3>
    <div style="display:flex;gap:16px;">
        <div style="flex:1;background:#c6f6d5;border-radius:8px;padding:16px;text-align:center;">
            <div style="font-size:24px;font-weight:800;color:#276749;"><?= $total_present ?></div>
            <div style="font-size:12px;color:#276749;font-weight:600;">Present</div>
        </div>
        <div style="flex:1;background:#fefcbf;border-radius:8px;padding:16px;text-align:center;">
            <div style="font-size:24px;font-weight:800;color:#744210;"><?= $total_late ?></div>
            <div style="font-size:12px;color:#744210;font-weight:600;">Late</div>
        </div>
        <div style="flex:1;background:#fed7d7;border-radius:8px;padding:16px;text-align:center;">
            <div style="font-size:24px;font-weight:800;color:#742a2a;"><?= $total_absent ?></div>
            <div style="font-size:12px;color:#742a2a;font-weight:600;">Absent</div>
        </div>
    </div>
</div>
</div>

<div class="card">
    <h3 style="color:#1a3a5c;margin-bottom:14px;">📅 Attendance per Event</h3>
    <div class="table-wrap"><table>
        <thead><tr><th>Event</th><th>Date</th><th>Present</th><th>Late</th><th>Absent</th><th>Total</th></tr></thead>
        <tbody>
        <?php while ($row = $att_per_event->fetch_assoc()): ?>
            <tr>
                <td><?= e($row['EventName']) ?></td>
                <td><?= date('d M Y', strtotime($row['EventDate'])) ?></td>
                <td><span class="badge badge-success"><?= $row['present'] ?></span></td>
                <td><span class="badge badge-warning"><?= $row['late'] ?></span></td>
                <td><span class="badge badge-danger"><?= $row['absent'] ?></span></td>
                <td><strong><?= $row['total'] ?></strong></td>
            </tr>
        <?php endwhile; ?>
        </tbody>
    </table></div>
</div>

<div class="card">
    <h3 style="color:#1a3a5c;margin-bottom:14px;">🏆 Most Active Members</h3>
    <div class="table-wrap"><table>
        <thead><tr><th>Rank</th><th>Name</th><th>Student ID</th><th>Clubs</th><th>Events Attended</th></tr></thead>
        <tbody>
        <?php $rank=1; while ($row = $top_members->fetch_assoc()): ?>
            <tr>
                <td><?php if($rank===1) echo '🥇'; elseif($rank===2) echo '🥈'; elseif($rank===3) echo '🥉'; else echo "#$rank"; ?></td>
                <td><?= e($row['Name']) ?></td>
                <td><?= e($row['StudentID']) ?></td>
                <td><?= e($row['Clubs'] ?? '—') ?></td>
                <td><span class="badge badge-success"><?= $row['count'] ?></span></td>
            </tr>
        <?php $rank++; endwhile; ?>
        </tbody>
    </table></div>
</div>

</div></body></html>
