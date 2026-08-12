<?php

define('DB_HOST', '');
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

// ── Insert Users (15 real-world style accounts)
$users = [
    // Staff / Management / Admins
    ['Admin',      'admin@unimy.edu.my', password_hash('Admin@123', PASSWORD_BCRYPT), 'admin', '0123456789', null],
    ['Coach A',    'coach1@unimy.edu.my', password_hash('Coach@123', PASSWORD_BCRYPT), 'coach', '0123456789', null],
    ['Coach B',    'coacb2@unimy.edu.my',password_hash('Coach@123', PASSWORD_BCRYPT), 'coach', '0123456789', null],
    ['Management', 'mgmt@unimy.edu.my', password_hash('Mgmt@123',  PASSWORD_BCRYPT), 'management', '0123456789', null],
    
    // Active Approved Students (UserID 5 to 13)
    ['student a', 'student1@student.unimy.edu.my', password_hash('Student@123', PASSWORD_BCRYPT), 'student', '0123456789', 'approved'],
    ['student b', 'student2@student.unimy.edu.my', password_hash('Student@123', PASSWORD_BCRYPT), 'student', '0123456789', 'approved'],
    ['student c', 'student3@student.unimy.edu.my', password_hash('Student@123', PASSWORD_BCRYPT), 'student', '0123456789', 'approved'],
    ['student d', 'student4@student.unimy.edu.my', password_hash('Student@123', PASSWORD_BCRYPT), 'student', '0123456789', 'approved'],
    ['student e', 'student5@student.unimy.edu.my', password_hash('Student@123', PASSWORD_BCRYPT), 'student', '0123456789', 'approved'],
    ['student f', 'student6@student.unimy.edu.my', password_hash('Student@123', PASSWORD_BCRYPT), 'student', '0123456789', 'approved'],
    ['student g', 'student7@student.unimy.edu.my', password_hash('Student@123', PASSWORD_BCRYPT), 'student', '0123456789', 'approved'],
    ['student h', 'student8@student.unimy.edu.my', password_hash('Student@123', PASSWORD_BCRYPT), 'student', '0123456789', 'approved'],
    ['student i', 'student9@student.unimy.edu.my', password_hash('Student@123', PASSWORD_BCRYPT), 'student', '0123456789', 'approved'],

    // Pending / Rejected Students (UserID 14 & 15)
    ['student j', 'student10@student.unimy.edu.my', password_hash('Student@123', PASSWORD_BCRYPT), 'student', '0123456789', 'pending'],
    ['student k', 'student11@student.unimy.edu.my', password_hash('Student@123', PASSWORD_BCRYPT), 'student', '0123456789', 'rejected'],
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

// ── Clubs (8 Diverse Sports Clubs)
$clubSql = "INSERT INTO clubs (ClubName, Description) VALUES
    ('Badminton Club',       'Competitive and recreational badminton training and varsity tournaments.'),
    ('Football Club',        'University varsity football team open to competitive play.'),
    ('Basketball Club',      '5v5 and 3v3 basketball leagues and regular court drills.'),
    ('Swimming Club',        'Freestyle, breaststroke, and relays coached by certified trainers.'),
    ('Table Tennis Club',    'Fast-paced indoor ping pong sessions and inter-faculty matches.'),
    ('E-Sports Club',        'Competitive gaming teams in Valorant, Mobile Legends, and FIFA.'),
    ('Volleyball Club',      'Court and beach volleyball teams open to all experience levels.'),
    ('Martial Arts Club',    'Taekwondo, Karate, and self-defense conditioning classes.')";
if (!$conn->query($clubSql)) $errors[] = "❌ Failed to insert clubs: " . $conn->error;

// ── Members (UserIDs 5 to 15 mapped to StudentIDs)
$members = [
    [5,  '20260001'],
    [6,  '20260002'],
    [7,  '20260003'],
    [8,  '20260004'],
    [9,  '20260005'],
    [10, '20260006'],
    [11, '20260007'],
    [12, '20260008'],
    [13, '20260009'],
    [14, '20260010'],
    [15, '20260011'],
];
foreach ($members as [$uid, $sid]) {
    $s = $conn->prepare("INSERT INTO members (UserID, StudentID) VALUES (?,?)");
    $s->bind_param('is', $uid, $sid);
    if (!$s->execute()) $errors[] = "❌ Failed to insert member <b>$sid</b>: " . $s->error;
    $s->close();
}

// ── Member Clubs (Cross-club memberships for active students)
// MemberIDs: 1=20260001, 2=20260002, 3=20260003, 4=20260004, 5=20260005, 6=20260006, 7=20260007, 8=20260008, 9=20260009
$mc = [
    [1, 1], [1, 2],         // 1: Badminton, Football
    [2, 1], [2, 5],         // 2: Badminton, Table Tennis
    [3, 3], [3, 6],         // 3: Basketball, E-Sports
    [4, 4],                 // 4: Swimming
    [5, 2], [5, 7],         // 5: Football, Volleyball
    [6, 1], [6, 3], [6, 6], // 6: Badminton, Basketball, E-Sports
    [7, 8],                 // 7: Martial Arts
    [8, 4], [8, 7],         // 8: Swimming, Volleyball
    [9, 6]                  // 9: E-Sports
];
foreach ($mc as [$mid, $cid]) {
    $s = $conn->prepare("INSERT INTO member_clubs (MemberID, ClubID) VALUES (?,?)");
    $s->bind_param('ii', $mid, $cid);
    if (!$s->execute()) $errors[] = "❌ Failed to insert member_clubs ($mid, $cid): " . $s->error;
    $s->close();
}

// ── Events (Past, Current, and Future Schedule)
$eventSql = "INSERT INTO events (EventName, EventDate, Venue, ClubID) VALUES
    ('Inter-Faculty Badminton 2026', '2026-07-20', 'Sports Hall A',     1),
    ('Football Friendly vs APU',     '2026-07-25', 'Main Stadium',     2),
    ('3v3 Basketball Showdown',      '2026-08-02', 'Indoor Court B',    3),
    ('Aquatic Relay Gala',          '2026-08-10', 'University Pool',   4),
    ('E-Sports MLBB Open Cup',       '2026-08-15', 'Student Center',    6),
    ('Ping Pong Singles League',     '2026-08-20', 'Sports Hall B',     5),
    ('Volleyball Mixed Doubles',     '2026-08-25', 'Outdoor Court 1',   7),
    ('Martial Arts Belt Grading',    '2026-09-01', 'Multi-purpose Gym', 8),
    ('Badminton Weekly Training',    '2026-09-05', 'Sports Hall A',     1),
    ('Varsity Football Trials',      '2026-09-12', 'Main Stadium',     2)";
if (!$conn->query($eventSql)) $errors[] = "❌ Failed to insert events: " . $conn->error;

// ── Event Registrations
$regSql = "INSERT INTO event_registrations (MemberID, EventID) VALUES 
    (1,1), (1,2), (1,9),
    (2,1), (2,6),
    (3,3), (3,5),
    (4,4),
    (5,2), (5,7), (5,10),
    (6,1), (6,3), (6,5),
    (7,8),
    (8,4), (8,7),
    (9,5)";
if (!$conn->query($regSql)) $errors[] = "❌ Failed to insert event registrations: " . $conn->error;

// ── Attendance Records (Past Events 1, 2, 3)
$attSql = "INSERT INTO attendance (MemberID, EventID, Status) VALUES
    (1,1,'present'), (2,1,'late'),    (6,1,'present'),
    (1,2,'present'), (5,2,'absent'),
    (3,3,'present'), (6,3,'late')";
if (!$conn->query($attSql)) $errors[] = "❌ Failed to insert attendance: " . $conn->error;

// ── Announcements (Club-Specific & General Announcements)
$anns = [
    ['Badminton Weekly Schedule',       'Practice sessions run every Mon & Wed 4PM-6PM at Hall A.',                       2, 1],
    ['Welcome to New Members!',         'All approved members please check your respective club tabs for updates.',        1, null],
    ['Football Jersey Collection',      'Collect team jerseys from Coach Alex before the match on 25th July.',             2, 2],
    ['E-Sports Tournament Guidelines',  'Brackets and Discord server links have been emailed to registered teams.',       3, 6],
    ['Pool Maintenance Notice',         'University Pool will be closed for cleaning on August 8th.',                      4, 4],
    ['Volleyball Court Booking',        'Outdoor Court 1 is reserved every Thursday evening for practice.',                2, 7],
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

// ── Result Page Output
echo '<!DOCTYPE html><html><head><meta charset="UTF-8"><title>Setup Complete</title>
<style>
body{font-family:sans-serif;max-width:800px;margin:40px auto;padding:20px;color:#2d3748;}
.ok{background:#c6f6d5;border-left:4px solid #38a169;padding:16px;border-radius:8px;margin:10px 0;}
.err{background:#fed7d7;border-left:4px solid #e53e3e;padding:16px;border-radius:8px;margin:10px 0;}
.warn{background:#fefcbf;border-left:4px solid #d69e2e;padding:16px;border-radius:8px;margin:10px 0;}
table{width:100%;border-collapse:collapse;font-size:13px;margin-top:14px;}
th{background:#1a3a5c;color:#fff;padding:8px 10px;text-align:left;}
td{padding:8px 10px;border-bottom:1px solid #e2e8f0;}
tr:nth-child(even){background:#f7fafc;}
a{color:#1a3a5c;font-weight:bold;text-decoration:none;}
a:hover{text-decoration:underline;}
</style></head><body>';

if (!empty($errors)) {
    echo '<h2>⚠️ Setup completed with errors</h2>';
    foreach ($errors as $e) echo '<div class="err">' . $e . '</div>';
} else {
    echo '<h2>✅ Production Test Data Setup Complete!</h2>
    <div class="ok">Database structure created with 15 users, 8 clubs, 10 events, registrations, attendance, and announcements.</div>
    <div class="warn">⚠️ <strong>DELETE setup.php from your server immediately!</strong></div>
    
    <h3 style="margin-top:20px;">Demo Accounts Overview</h3>
    <table>
    <tr><th>Email</th><th>Password</th><th>Role</th><th>Status / Details</th></tr>
    <tr><td>admin@unimy.edu.my</td><td>Admin@123</td><td>Admin</td><td>Active (Full Admin Access)</td></tr>
    <tr><td>coach1@unimy.edu.my</td><td>Coach@123</td><td>Coach</td><td>Active (Head Coach)</td></tr>
    <tr><td>coach2@unimy.edu.my</td><td>Coach@123</td><td>Coach</td><td>Active (Assistant Coach)</td></tr>
    <tr><td>mgmt@unimy.edu.my</td><td>Mgmt@123</td><td>Management</td><td>Active (Sports Committee)</td></tr>
    <tr><td>student1@student.unimy.edu.my</td><td>Student@123</td><td>Student</td><td>Approved (Badminton + Football)</td></tr>
    <tr><td>student3@student.unimy.edu.my</td><td>Student@123</td><td>Student</td><td>Approved (Basketball + E-Sports)</td></tr>
    <tr><td>student6@student.unimy.edu.my</td><td>Student@123</td><td>Student</td><td>Approved (Badminton + Basketball + E-Sports)</td></tr>
    <tr><td>student10@student.unimy.edu.my</td><td>Student@123</td><td>Student</td><td>Pending Approval (Cannot login yet)</td></tr>
    <tr><td>student11@student.unimy.edu.my</td><td>Student@123</td><td>Student</td><td>Rejected Account</td></tr>
    </table><br>
    <a href="index.php">→ Go to Login Screen</a>';
}
echo '</body></html>';
?>