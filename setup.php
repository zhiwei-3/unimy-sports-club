<?php

define('DB_HOST', 'sql113.infinityfree.com');
define('DB_USER', '');
define('DB_PASS', '');
define('DB_NAME', '');

// Connect DIRECTLY to the existing database (no CREATE DATABASE)
$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
if ($conn->connect_error) {
    die('<div style="font-family:sans-serif;padding:40px;">
        <h2 style="color:red;">❌ Connection Failed</h2>
        <p><strong>Error:</strong> ' . $conn->connect_error . '</p>
        <p>Make sure the database <strong>' . DB_NAME . '</strong> exists in your InfinityFree cPanel under MySQL Databases.</p>
    </div>');
}
$conn->set_charset('utf8mb4');

$errors = [];

// ── Drop existing tables
$conn->query("SET FOREIGN_KEY_CHECKS=0");
foreach (['attendance','event_registrations','events','announcements','member_clubs','members','email_verifications','login_attempts','users','clubs'] as $t) {
    $conn->query("DROP TABLE IF EXISTS `$t`");
}
$conn->query("SET FOREIGN_KEY_CHECKS=1");

// ── Create tables
$tables = [

'users' => "CREATE TABLE users (
    UserID      INT AUTO_INCREMENT PRIMARY KEY,
    Name        VARCHAR(100) NOT NULL,
    Email       VARCHAR(100) UNIQUE NOT NULL,
    Password    VARCHAR(255) NOT NULL,
    Role        ENUM('student','admin','coach','management') DEFAULT 'student',
    PhoneNumber VARCHAR(20) DEFAULT NULL,
    Status      ENUM('pending','approved','rejected') DEFAULT NULL COMMENT 'NULL for admin/coach/management',
    CreatedAt   DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB",

'login_attempts' => "CREATE TABLE login_attempts (
    AttemptID    INT AUTO_INCREMENT PRIMARY KEY,
    email        VARCHAR(100) NOT NULL,
    ip_address   VARCHAR(45),
    attempted_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_email_time (email, attempted_at)
) ENGINE=InnoDB",

'email_verifications' => "CREATE TABLE email_verifications (
    VerifyID  INT AUTO_INCREMENT PRIMARY KEY,
    UserID    INT NOT NULL,
    OTP       VARCHAR(6) NOT NULL,
    ExpiresAt DATETIME NOT NULL,
    CreatedAt DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (UserID) REFERENCES users(UserID) ON DELETE CASCADE
) ENGINE=InnoDB",

'clubs' => "CREATE TABLE clubs (
    ClubID      INT AUTO_INCREMENT PRIMARY KEY,
    ClubName    VARCHAR(100) NOT NULL,
    Description TEXT,
    CreatedAt   DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB",

'members' => "CREATE TABLE members (
    MemberID  INT AUTO_INCREMENT PRIMARY KEY,
    UserID    INT NOT NULL UNIQUE,
    StudentID VARCHAR(20) UNIQUE NOT NULL,
    FOREIGN KEY (UserID) REFERENCES users(UserID) ON DELETE CASCADE
) ENGINE=InnoDB",

'member_clubs' => "CREATE TABLE member_clubs (
    MemberID INT NOT NULL,
    ClubID   INT NOT NULL,
    JoinedAt DATETIME DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (MemberID, ClubID),
    FOREIGN KEY (MemberID) REFERENCES members(MemberID) ON DELETE CASCADE,
    FOREIGN KEY (ClubID)   REFERENCES clubs(ClubID)     ON DELETE CASCADE
) ENGINE=InnoDB",

'events' => "CREATE TABLE events (
    EventID   INT AUTO_INCREMENT PRIMARY KEY,
    EventName VARCHAR(150) NOT NULL,
    EventDate DATE NOT NULL,
    Venue     VARCHAR(150),
    ClubID    INT,
    CreatedAt DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (ClubID) REFERENCES clubs(ClubID) ON DELETE SET NULL
) ENGINE=InnoDB",

'event_registrations' => "CREATE TABLE event_registrations (
    RegID        INT AUTO_INCREMENT PRIMARY KEY,
    MemberID     INT NOT NULL,
    EventID      INT NOT NULL,
    RegisteredAt DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_member_event (MemberID, EventID),
    FOREIGN KEY (MemberID) REFERENCES members(MemberID) ON DELETE CASCADE,
    FOREIGN KEY (EventID)  REFERENCES events(EventID)   ON DELETE CASCADE
) ENGINE=InnoDB",

'attendance' => "CREATE TABLE attendance (
    AttendanceID INT AUTO_INCREMENT PRIMARY KEY,
    MemberID     INT NOT NULL,
    EventID      INT NOT NULL,
    Status       ENUM('present','absent','late') DEFAULT 'present',
    RecordedAt   DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_att (MemberID, EventID),
    FOREIGN KEY (MemberID) REFERENCES members(MemberID) ON DELETE CASCADE,
    FOREIGN KEY (EventID)  REFERENCES events(EventID)   ON DELETE CASCADE
) ENGINE=InnoDB",

'announcements' => "CREATE TABLE announcements (
    AnnouncementID INT AUTO_INCREMENT PRIMARY KEY,
    Title          VARCHAR(200) NOT NULL,
    Description    TEXT NOT NULL,
    PostedBy       INT,
    ClubID         INT,
    DatePosted     DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (PostedBy) REFERENCES users(UserID) ON DELETE SET NULL,
    FOREIGN KEY (ClubID)   REFERENCES clubs(ClubID) ON DELETE SET NULL
) ENGINE=InnoDB",

];

foreach ($tables as $name => $sql) {
    if (!$conn->query($sql)) {
        $errors[] = "❌ Failed to create table <b>$name</b>: " . $conn->error;
    }
}

if (!empty($errors)) {
    echo '<div style="font-family:sans-serif;padding:40px;"><h2 style="color:red;">Table Creation Errors</h2><ul>';
    foreach ($errors as $e) echo "<li>$e</li>";
    echo '</ul></div>'; exit();
}

// ── Insert users one by one
$users = [
    ['Admin',      'admin@unimy.edu.my',      password_hash('Admin@123',   PASSWORD_BCRYPT), 'admin',      null,         null],
    ['Student1',   'student1@unimy.edu.my',   password_hash('Student@123', PASSWORD_BCRYPT), 'student',    '0123456789', 'approved'],
    ['Student2',   'student2@unimy.edu.my',   password_hash('Student@123', PASSWORD_BCRYPT), 'student',    '0123456789', 'approved'],
    ['Student3',   'student3@unimy.edu.my',   password_hash('Student@123', PASSWORD_BCRYPT), 'student',    '0123456789', 'pending'],
    ['Student4',   'student4@unimy.edu.my',   password_hash('Student@123', PASSWORD_BCRYPT), 'student',    '0123456789', 'approved'],
    ['Coach',      'coach@unimy.edu.my',       password_hash('Coach@123',   PASSWORD_BCRYPT), 'coach',      null,         null],
    ['Management', 'management@unimy.edu.my',  password_hash('Mgmt@123',    PASSWORD_BCRYPT), 'management', null,         null],
];

foreach ($users as [$name, $email, $pass, $role, $phone, $status]) {
    if ($status === null) {
        $s = $conn->prepare("INSERT INTO users (Name,Email,Password,Role,PhoneNumber) VALUES (?,?,?,?,?)");
        $s->bind_param('sssss', $name, $email, $pass, $role, $phone);
    } else {
        $s = $conn->prepare("INSERT INTO users (Name,Email,Password,Role,PhoneNumber,Status) VALUES (?,?,?,?,?,?)");
        $s->bind_param('ssssss', $name, $email, $pass, $role, $phone, $status);
    }
    if (!$s->execute()) $errors[] = "❌ Failed to insert user <b>$email</b>: " . $s->error;
    $s->close();
}

// ── Clubs
$clubSql = "INSERT INTO clubs (ClubName, Description) VALUES
    ('Badminton Club',  'Competitive and recreational badminton for all skill levels.'),
    ('Football Club',   'University football team open to all UNIMY students.'),
    ('Basketball Club', 'Train and compete in inter-university basketball tournaments.'),
    ('Swimming Club',   'Learn and improve swimming skills with certified coaches.')";
if (!$conn->query($clubSql)) $errors[] = "❌ Failed to insert clubs: " . $conn->error;

// ── Members (UserID: 2=Student1, 3=Student2, 4=Student3, 5=Student4)
$members = [
    [2, '20260001'],
    [3, '20260002'],
    [4, '20260003'],
    [5, '20260004'],
];
foreach ($members as [$uid, $sid]) {
    $s = $conn->prepare("INSERT INTO members (UserID, StudentID) VALUES (?,?)");
    $s->bind_param('is', $uid, $sid);
    if (!$s->execute()) $errors[] = "❌ Failed to insert member <b>$sid</b>: " . $s->error;
    $s->close();
}

// ── member_clubs (MemberID: 1=Student1, 2=Student2, 3=Student3, 4=Student4)
// Student1 joins Badminton(1) + Football(2)
// Student2 joins Badminton(1)
// Student3 is pending — no clubs
// Student4 joins Basketball(3)
$mc = [[1,1],[1,2],[2,1],[4,3]];
foreach ($mc as [$mid, $cid]) {
    $s = $conn->prepare("INSERT INTO member_clubs (MemberID, ClubID) VALUES (?,?)");
    $s->bind_param('ii', $mid, $cid);
    if (!$s->execute()) $errors[] = "❌ Failed to insert member_clubs ($mid, $cid): " . $s->error;
    $s->close();
}

// ── Events
$eventSql = "INSERT INTO events (EventName, EventDate, Venue, ClubID) VALUES
    ('Inter-Faculty Badminton 2026', '2026-07-20', 'Sports Hall A',   1),
    ('Football Friendly Match',      '2026-07-25', 'Main Field',      2),
    ('Basketball Tournament',        '2026-08-02', 'Indoor Court B',  3),
    ('Swimming Gala 2026',           '2026-08-10', 'University Pool', 4)";
if (!$conn->query($eventSql)) $errors[] = "❌ Failed to insert events: " . $conn->error;

// ── Event Registrations
$regSql = "INSERT INTO event_registrations (MemberID, EventID) VALUES (1,1),(2,1),(4,3)";
if (!$conn->query($regSql)) $errors[] = "❌ Failed to insert event registrations: " . $conn->error;

// ── Attendance
$attSql = "INSERT INTO attendance (MemberID, EventID, Status) VALUES
    (1,1,'present'),(2,1,'late'),(4,3,'present')";
if (!$conn->query($attSql)) $errors[] = "❌ Failed to insert attendance: " . $conn->error;

// ── Announcements
$anns = [
    ['Badminton Practice Schedule',  "Practice every Monday & Wednesday, 4PM-6PM at Sports Hall A.",                  1, 1],
    ['New Members Welcome!',         "Welcome all new members! Select your clubs from the Clubs page after approval.", 1, null],
    ['Equipment Request Deadline',   "Submit equipment loan forms to Club Admin before Friday 18 July 2026.",          1, 1],
    ['Swimming Tryouts',             "Tryouts for inter-university swimming on 12 July 2026 at University Pool.",      1, 4],
    ['Basketball Training Update',   "New schedule: Tuesday & Thursday, 5PM-7PM at Indoor Court B.",                  1, 3],
];
foreach ($anns as [$title, $desc, $by, $cid]) {
    if ($cid === null) {
        $s = $conn->prepare("INSERT INTO announcements (Title,Description,PostedBy) VALUES (?,?,?)");
        $s->bind_param('ssi', $title, $desc, $by);
    } else {
        $s = $conn->prepare("INSERT INTO announcements (Title,Description,PostedBy,ClubID) VALUES (?,?,?,?)");
        $s->bind_param('ssii', $title, $desc, $by, $cid);
    }
    if (!$s->execute()) $errors[] = "❌ Failed to insert announcement <b>$title</b>: " . $s->error;
    $s->close();
}

// ── Result
echo '<!DOCTYPE html><html><head><meta charset="UTF-8"><title>Setup</title>
<style>
body{font-family:sans-serif;max-width:640px;margin:60px auto;padding:20px;}
.ok{background:#c6f6d5;border-left:4px solid #38a169;padding:16px;border-radius:8px;margin:10px 0;}
.err{background:#fed7d7;border-left:4px solid #e53e3e;padding:16px;border-radius:8px;margin:10px 0;}
.warn{background:#fefcbf;border-left:4px solid #d69e2e;padding:16px;border-radius:8px;margin:10px 0;}
table{width:100%;border-collapse:collapse;font-size:14px;margin-top:14px;}
th{background:#1a3a5c;color:#fff;padding:8px 12px;text-align:left;}
td{padding:8px 12px;border-bottom:1px solid #e2e8f0;}
a{color:#1a3a5c;font-weight:bold;}
</style></head><body>';

if (!empty($errors)) {
    echo '<h2>⚠️ Setup completed with errors</h2>';
    foreach ($errors as $e) echo '<div class="err">' . $e . '</div>';
} else {
    echo '<h2>✅ Setup Complete!</h2>
    <div class="ok">All tables created and sample data inserted successfully.</div>
    <div class="warn">⚠️ <strong>DELETE setup.php from your server immediately!</strong></div>
    <h3 style="margin-top:20px;">Demo Accounts</h3>
    <table>
    <tr><th>Email</th><th>Password</th><th>Role</th><th>Status</th></tr>
    <tr><td>admin@unimy.edu.my</td><td>Admin@123</td><td>Admin</td><td>Active</td></tr>
    <tr><td>student1@unimy.edu.my</td><td>Student@123</td><td>Student</td><td>Approved – Badminton + Football</td></tr>
    <tr><td>student2@unimy.edu.my</td><td>Student@123</td><td>Student</td><td>Approved – Badminton</td></tr>
    <tr><td>student3@unimy.edu.my</td><td>Student@123</td><td>Student</td><td>Pending (cannot login)</td></tr>
    <tr><td>student4@unimy.edu.my</td><td>Student@123</td><td>Student</td><td>Approved – Basketball</td></tr>
    <tr><td>coach@unimy.edu.my</td><td>Coach@123</td><td>Coach</td><td>Active</td></tr>
    <tr><td>management@unimy.edu.my</td><td>Mgmt@123</td><td>Management</td><td>Active</td></tr>
    </table><br>
    <a href="index.php">→ Go to Login</a>';
}
echo '</body></html>';
?>