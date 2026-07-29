<?php
require_once 'config.php';
require_once 'header.php';

$role = $_SESSION['role'];
$msg  = '';

// ── Admin: Post announcement
if ($role === 'admin' && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['post_ann'])) {
    verifyCsrf();
    $title  = trim($_POST['title']       ?? '');
    $desc   = trim($_POST['description'] ?? '');
    $clubid = (int)($_POST['clubid']     ?? 0);
    $by     = $_SESSION['user_id'];

    if (!$title || !$desc) {
        $msg = '<div class="alert alert-error">Title and description are required.</div>';
    } else {
        $cidVal = $clubid > 0 ? $clubid : null;
        $stmt   = $conn->prepare("INSERT INTO announcements (Title, Description, PostedBy, ClubID) VALUES (?,?,?,?)");
        $stmt->bind_param('ssii', $title, $desc, $by, $cidVal);
        $stmt->execute();
        $stmt->close();
        $msg = '<div class="alert alert-success">✅ Announcement posted!</div>';
    }
}

// ── Admin: Delete
if ($role === 'admin' && isset($_GET['delete'])) {
    $id   = (int)$_GET['delete'];
    $stmt = $conn->prepare("DELETE FROM announcements WHERE AnnouncementID=?");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $stmt->close();
    $msg = '<div class="alert alert-success">Announcement deleted.</div>';
}

// ── Clubs for dropdown
$clubs_res = $conn->query("SELECT ClubID, ClubName FROM clubs ORDER BY ClubName");

// ── Fetch announcements
$stmt = $conn->prepare(
    "SELECT a.AnnouncementID, a.Title, a.Description, a.DatePosted, c.ClubName, u.Name AS PostedBy
     FROM announcements a
     LEFT JOIN clubs c ON a.ClubID=c.ClubID
     LEFT JOIN users u ON a.PostedBy=u.UserID
     ORDER BY a.DatePosted DESC"
);
$stmt->execute();
$anns = $stmt->get_result();
$stmt->close();
?>

<div class="page-title">Announcements</div>
<?= $msg ?>

<?php if ($role === 'admin'): ?>
<div class="card">
    <h3 style="color:#1a3a5c;margin-bottom:14px;font-size:16px;">📢 Post New Announcement</h3>
    <form method="POST">
        <?= csrfField() ?>
        <div class="form-group">
            <label>Title *</label>
            <input type="text" name="title" placeholder="Announcement title" required maxlength="200">
        </div>
        <div class="form-group">
            <label>Description *</label>
            <textarea name="description" rows="4" required
                style="width:100%;padding:10px 12px;border:1.5px solid #cbd5e0;border-radius:6px;font-size:14px;resize:vertical;"
                placeholder="Write your announcement here..."></textarea>
        </div>
        <div class="form-group" style="max-width:300px;">
            <label>Club (optional)</label>
            <select name="clubid">
                <option value="0">— General (All Clubs) —</option>
                <?php while ($c = $clubs_res->fetch_assoc()): ?>
                    <option value="<?= $c['ClubID'] ?>"><?= e($c['ClubName']) ?></option>
                <?php endwhile; ?>
            </select>
        </div>
        <button type="submit" name="post_ann" class="btn btn-primary">Post Announcement</button>
    </form>
</div>
<?php endif; ?>

<div class="card">
    <h3 style="color:#1a3a5c;margin-bottom:16px;font-size:16px;">📋 All Announcements</h3>
    <?php if ($anns->num_rows === 0): ?>
        <p style="color:#718096;font-size:14px;">No announcements have been posted yet.</p>
    <?php endif; ?>
    <?php while ($a = $anns->fetch_assoc()): ?>
        <div style="border:1px solid #e2e8f0;border-radius:10px;padding:18px;margin-bottom:14px;">
            <div style="display:flex;justify-content:space-between;align-items:start;gap:12px;">
                <div>
                    <div style="font-size:16px;font-weight:700;color:#1a3a5c;"><?= e($a['Title']) ?></div>
                    <div style="font-size:11px;color:#718096;margin-top:3px;">
                        📌 <?= e($a['ClubName'] ?? 'General') ?>
                        &bull; 👤 <?= e($a['PostedBy'] ?? 'Admin') ?>
                        &bull; 🕐 <?= date('d M Y, h:i A', strtotime($a['DatePosted'])) ?>
                    </div>
                </div>
                <?php if ($role === 'admin'): ?>
                    <a href="announcements.php?delete=<?= $a['AnnouncementID'] ?>"
                       onclick="return confirm('Delete this announcement?')"
                       class="btn btn-danger btn-sm" style="white-space:nowrap;">Delete</a>
                <?php endif; ?>
            </div>
            <p style="font-size:14px;color:#4a5568;margin-top:12px;line-height:1.7;">
                <?= nl2br(e($a['Description'])) ?>
            </p>
        </div>
    <?php endwhile; ?>
</div>

</div></body></html>
