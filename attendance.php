<?php
require_once 'config.php';
requireRole('admin', 'coach');
require_once 'header.php';

$msg = '';

// ── Record / update attendance
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['record_att'])) {
    verifyCsrf();
    $memberid = (int)($_POST['memberid'] ?? 0);
    $eventid  = (int)($_POST['eventid']  ?? 0);
    $status   = $_POST['att_status'] ?? '';
    $allowed  = ['present', 'absent', 'late'];

    if (!$memberid || !$eventid || !in_array($status, $allowed)) {
        $msg = '<div class="alert alert-error">Please fill in all fields correctly.</div>';
    } else {
        // UPSERT — update if exists, insert if not (using UNIQUE key on MemberID+EventID)
        $stmt = $conn->prepare(
            "INSERT INTO attendance (MemberID, EventID, Status) VALUES (?,?,?)
             ON DUPLICATE KEY UPDATE Status=VALUES(Status), RecordedAt=NOW()"
        );
        $stmt->bind_param('iis', $memberid, $eventid, $status);
        $stmt->execute();
        $stmt->close();
        $msg = '<div class="alert alert-success">✅ Attendance recorded.</div>';
    }
}

// ── Load dropdowns
$members_res = $conn->prepare(
    "SELECT m.MemberID, u.Name, m.StudentID,
            GROUP_CONCAT(c.ClubName ORDER BY c.ClubName SEPARATOR ', ') AS ClubName
     FROM members m
     JOIN users u ON m.UserID=u.UserID
     LEFT JOIN member_clubs mc ON m.MemberID=mc.MemberID
     LEFT JOIN clubs c ON mc.ClubID=c.ClubID
     WHERE u.Status='approved'
     GROUP BY m.MemberID
     ORDER BY u.Name"
);
$members_res->execute();
$members_list = $members_res->get_result();
$members_res->close();

$events_res = $conn->prepare("SELECT EventID, EventName, EventDate FROM events ORDER BY EventDate DESC");
$events_res->execute();
$events_list = $events_res->get_result();
$events_res->close();

// ── Filter: view attendance by event
$sel_event = (int)($_GET['event'] ?? 0);
$att_list  = null;
$sel_name  = '';

if ($sel_event) {
    $stmt = $conn->prepare(
        "SELECT a.Status, a.RecordedAt, u.Name, m.StudentID, u.Email
         FROM attendance a
         JOIN members m ON a.MemberID=m.MemberID
         JOIN users u ON m.UserID=u.UserID
         WHERE a.EventID=? ORDER BY u.Name"
    );
    $stmt->bind_param('i', $sel_event);
    $stmt->execute();
    $att_list = $stmt->get_result();
    $stmt->close();

    $sn = $conn->prepare("SELECT EventName FROM events WHERE EventID=?");
    $sn->bind_param('i', $sel_event);
    $sn->execute();
    $sn->bind_result($sel_name);
    $sn->fetch();
    $sn->close();
}
?>

<div class="page-title">Attendance</div>
<?= $msg ?>

<!-- Record Form -->
<div class="card">
    <h3 style="color:#1a3a5c;margin-bottom:14px;font-size:16px;">✏️ Record Attendance</h3>
    <form method="POST" style="display:grid;grid-template-columns:2fr 2fr 1fr auto;gap:12px;align-items:end;">
        <?= csrfField() ?>
        <div class="form-group" style="margin:0;">
            <label>Member *</label>
            <select name="memberid" required>
                <option value="">-- Select Member --</option>
                <?php $members_list->data_seek(0); while ($m = $members_list->fetch_assoc()): ?>
                    <option value="<?= $m['MemberID'] ?>">
                        <?= e($m['Name']) ?> (<?= e($m['StudentID']) ?>) — <?= e($m['ClubName'] ?? '') ?>
                    </option>
                <?php endwhile; ?>
            </select>
        </div>
        <div class="form-group" style="margin:0;">
            <label>Event *</label>
            <select name="eventid" required>
                <option value="">-- Select Event --</option>
                <?php $events_list->data_seek(0); while ($ev = $events_list->fetch_assoc()): ?>
                    <option value="<?= $ev['EventID'] ?>">
                        <?= e($ev['EventName']) ?> (<?= date('d M Y', strtotime($ev['EventDate'])) ?>)
                    </option>
                <?php endwhile; ?>
            </select>
        </div>
        <div class="form-group" style="margin:0;">
            <label>Status *</label>
            <select name="att_status" required>
                <option value="present">Present</option>
                <option value="late">Late</option>
                <option value="absent">Absent</option>
            </select>
        </div>
        <button type="submit" name="record_att" class="btn btn-primary" style="height:40px;margin-bottom:1px;">Record</button>
    </form>
</div>

<!-- View by Event -->
<div class="card">
    <h3 style="color:#1a3a5c;margin-bottom:14px;font-size:16px;">📋 View Attendance by Event</h3>
    <form method="GET" style="display:flex;gap:10px;align-items:end;margin-bottom:16px;">
        <div class="form-group" style="margin:0;flex:1;max-width:400px;">
            <label>Select Event</label>
            <select name="event">
                <option value="">-- Choose an event --</option>
                <?php $events_list->data_seek(0); while ($ev = $events_list->fetch_assoc()): ?>
                    <option value="<?= $ev['EventID'] ?>" <?= $sel_event==$ev['EventID'] ? 'selected':'' ?>>
                        <?= e($ev['EventName']) ?> — <?= date('d M Y', strtotime($ev['EventDate'])) ?>
                    </option>
                <?php endwhile; ?>
            </select>
        </div>
        <button type="submit" class="btn btn-primary" style="height:40px;margin-bottom:1px;">View</button>
    </form>

    <?php if ($att_list): ?>
        <p style="font-size:13px;color:#718096;margin-bottom:12px;">
            Showing attendance for: <strong><?= e($sel_name) ?></strong>
            (<?= $att_list->num_rows ?> record<?= $att_list->num_rows!==1?'s':'' ?>)
        </p>
        <div class="table-wrap"><table>
            <thead><tr><th>#</th><th>Name</th><th>Student ID</th><th>Email</th><th>Status</th><th>Recorded At</th></tr></thead>
            <tbody>
            <?php if ($att_list->num_rows === 0): ?>
                <tr><td colspan="6" style="text-align:center;color:#718096;padding:24px;">No attendance records for this event.</td></tr>
            <?php endif; ?>
            <?php $i=1; while ($a = $att_list->fetch_assoc()): ?>
                <tr>
                    <td><?= $i++ ?></td>
                    <td><?= e($a['Name']) ?></td>
                    <td><?= e($a['StudentID']) ?></td>
                    <td><?= e($a['Email']) ?></td>
                    <td>
                        <?php $bc = match($a['Status']){
                            'present'=>'badge-success','late'=>'badge-warning',default=>'badge-danger'
                        }; ?>
                        <span class="badge <?= $bc ?>"><?= ucfirst($a['Status']) ?></span>
                    </td>
                    <td><?= date('d M Y, h:i A', strtotime($a['RecordedAt'])) ?></td>
                </tr>
            <?php endwhile; ?>
            </tbody>
        </table></div>
    <?php endif; ?>
</div>

</div></body></html>