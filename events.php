<?php
require_once 'config.php';
require_once 'header.php';

$role = $_SESSION['role'];
$msg  = '';

// ── Admin: Create event
if ($role === 'admin' && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_event'])) {
    verifyCsrf();
    $name   = trim($_POST['event_name'] ?? '');
    $date   = $_POST['event_date'] ?? '';
    $venue  = trim($_POST['venue'] ?? '');
    $clubid = (int)($_POST['clubid'] ?? 0);

    if (!$name || !$date || !$clubid) {
        $msg = '<div class="alert alert-error">Please fill in all required fields.</div>';
    } elseif (strtotime($date) < strtotime('today')) {
        $msg = '<div class="alert alert-error">Event date cannot be in the past.</div>';
    } else {
        $stmt = $conn->prepare("INSERT INTO events (EventName, EventDate, Venue, ClubID) VALUES (?,?,?,?)");
        $stmt->bind_param('sssi', $name, $date, $venue, $clubid);
        $stmt->execute();
        $stmt->close();
        $msg = '<div class="alert alert-success">✅ Event created successfully!</div>';
    }
}

// ── Admin: Delete event
if ($role === 'admin' && isset($_GET['delete'])) {
    $id = (int)$_GET['delete'];
    $stmt = $conn->prepare("DELETE FROM events WHERE EventID=?");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $stmt->close();
    $msg = '<div class="alert alert-success">Event deleted.</div>';
}

// ── Student: Register for event
if ($role === 'student' && isset($_GET['register'])) {
    $eventId = (int)$_GET['register'];
    $uid     = $_SESSION['user_id'];

    // Must be an approved member
    $stmt = $conn->prepare("SELECT m.MemberID FROM members m JOIN users u ON m.UserID=u.UserID WHERE m.UserID=? AND u.Status='approved'");
    $stmt->bind_param('i', $uid);
    $stmt->execute();
    $member = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$member) {
        $msg = '<div class="alert alert-error">Only approved members can register for events.</div>';
    } else {
        $mid = $member['MemberID'];
        // Check duplicate
        $chk = $conn->prepare("SELECT RegID FROM event_registrations WHERE MemberID=? AND EventID=?");
        $chk->bind_param('ii', $mid, $eventId);
        $chk->execute();
        $chk->store_result();
        if ($chk->num_rows > 0) {
            $msg = '<div class="alert alert-info">You are already registered for this event.</div>';
        } else {
            $ins = $conn->prepare("INSERT INTO event_registrations (MemberID, EventID) VALUES (?,?)");
            $ins->bind_param('ii', $mid, $eventId);
            $ins->execute();
            $ins->close();
            $msg = '<div class="alert alert-success">✅ Registered for event successfully!</div>';
        }
        $chk->close();
    }
}

// ── Load clubs for form
$clubs_res = $conn->query("SELECT ClubID, ClubName FROM clubs ORDER BY ClubName");

// ── Load all events
$stmt = $conn->prepare(
    "SELECT e.EventID, e.EventName, e.EventDate, e.Venue, c.ClubName
     FROM events e LEFT JOIN clubs c ON e.ClubID=c.ClubID
     ORDER BY e.EventDate DESC"
);
$stmt->execute();
$events = $stmt->get_result();
$stmt->close();

// For student: which events are they registered for?
$myRegs = [];
if ($role === 'student') {
    $uid = $_SESSION['user_id'];
    $stmt = $conn->prepare(
        "SELECT er.EventID FROM event_registrations er
         JOIN members m ON er.MemberID=m.MemberID
         WHERE m.UserID=?"
    );
    $stmt->bind_param('i', $uid);
    $stmt->execute();
    $res = $stmt->get_result();
    $stmt->close();
    while ($r = $res->fetch_assoc()) {
        $myRegs[] = $r['EventID'];
    }
}
?>

<div class="page-title">Events</div>
<?= $msg ?>

<?php if ($role === 'admin'): ?>
<div class="card">
    <h3 style="color:#1a3a5c;margin-bottom:14px;font-size:16px;">➕ Create New Event</h3>
    <form method="POST" style="display:grid;grid-template-columns:2fr 1fr 1fr 1fr auto;gap:12px;align-items:end;">
        <?= csrfField() ?>
        <div class="form-group" style="margin:0;">
            <label>Event Name *</label>
            <input type="text" name="event_name" placeholder="e.g. Inter-Faculty Badminton 2026" required>
        </div>
        <div class="form-group" style="margin:0;">
            <label>Date *</label>
            <input type="date" name="event_date" min="<?= date('Y-m-d') ?>" required>
        </div>
        <div class="form-group" style="margin:0;">
            <label>Venue</label>
            <input type="text" name="venue" placeholder="e.g. Sports Hall A">
        </div>
        <div class="form-group" style="margin:0;">
            <label>Club *</label>
            <select name="clubid" required>
                <option value="">-- Select --</option>
                <?php while ($c = $clubs_res->fetch_assoc()): ?>
                    <option value="<?= $c['ClubID'] ?>"><?= e($c['ClubName']) ?></option>
                <?php endwhile; ?>
            </select>
        </div>
        <button type="submit" name="create_event" class="btn btn-primary" style="height:40px;margin-bottom:1px;">Create</button>
    </form>
</div>
<?php endif; ?>

<div class="card">
    <h3 style="color:#1a3a5c;margin-bottom:16px;font-size:16px;">📅 All Events</h3>
    <div style="overflow-x:auto;">
    <div class="table-wrap"><table>
        <thead>
            <tr>
                <th>#</th>
                <th>Event Name</th>
                <th>Date</th>
                <th>Venue</th>
                <th>Club</th>
                <th>Status</th>
                <th>Action</th>
            </tr>
        </thead>
        <tbody>
        <?php $i=1; while ($ev = $events->fetch_assoc()): ?>
            <?php $past = strtotime($ev['EventDate']) < strtotime('today'); ?>
            <tr>
                <td><?= $i++ ?></td>
                <td><strong><?= e($ev['EventName']) ?></strong></td>
                <td><?= date('d M Y', strtotime($ev['EventDate'])) ?></td>
                <td><?= e($ev['Venue'] ?? '—') ?></td>
                <td><?= e($ev['ClubName'] ?? '—') ?></td>
                <td>
                    <span class="badge <?= $past ? 'badge-danger' : 'badge-success' ?>">
                        <?= $past ? 'Completed' : 'Upcoming' ?>
                    </span>
                </td>
                <td>
                    <?php if ($role === 'student' && !$past): ?>
                        <?php if (in_array($ev['EventID'], $myRegs)): ?>
                            <span class="badge badge-success">✓ Registered</span>
                        <?php else: ?>
                            <a href="events.php?register=<?= $ev['EventID'] ?>" class="btn btn-warning btn-sm">Register</a>
                        <?php endif; ?>
                    <?php elseif ($role === 'admin'): ?>
                        <a href="events.php?delete=<?= $ev['EventID'] ?>"
                           onclick="return confirm('Delete this event?')"
                           class="btn btn-danger btn-sm">Delete</a>
                    <?php else: ?>
                        <span style="color:#a0aec0;font-size:12px;">—</span>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endwhile; ?>
        </tbody>
    </table></div>
    </div>
</div>

</div></body></html>