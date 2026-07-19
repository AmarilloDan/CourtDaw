<?php
require_once __DIR__ . '/includes/init.php';
require_login();

$conn = db();
$user_id = current_user_id();
$usersFile = __DIR__ . '/uploads/users.json';

function load_users_file(string $path): array {
    $data = @file_get_contents($path);
    if ($data === false || trim($data) === '') {
        return [];
    }
    $decoded = json_decode($data, true);
    return is_array($decoded) ? $decoded : [];
}

function find_user_by_id(array $users, int $id): ?array {
    foreach ($users as $entry) {
        if (isset($entry['id']) && ((int)$entry['id']) === $id) {
            return $entry;
        }
    }
    return null;
}

$user = [];
if ($conn) {
    $stmt = $conn->prepare('SELECT id, name, username, email, contact_number, profile_photo, created_at FROM users WHERE id = ? LIMIT 1');
    if ($stmt !== false) {
        $stmt->bind_param('i', $user_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $user = $result ? $result->fetch_assoc() ?: [] : [];
        $stmt->close();
    }
}

if (empty($user) && file_exists($usersFile)) {
    $fallbackUsers = load_users_file($usersFile);
    $fallbackUser = find_user_by_id($fallbackUsers, $user_id);
    if ($fallbackUser !== null) {
        $user = [
            'id' => $fallbackUser['id'] ?? $user_id,
            'name' => $fallbackUser['name'] ?? '',
            'username' => $fallbackUser['username'] ?? '',
            'email' => $fallbackUser['email'] ?? '',
            'address' => $fallbackUser['address'] ?? '',
            'contact_number' => $fallbackUser['contact_number'] ?? '',
            'profile_photo' => $fallbackUser['profile_photo'] ?? '',
            'created_at' => $fallbackUser['created_at'] ?? null,
        ];
    }
}

$display_name = $user['name'] ?? $user['username'] ?? current_user_name() ?: 'Court7 Member';
$display_username = $user['username'] ?? $_SESSION['user'] ?? 'guest';
$profile_photo = 'images/logoo.png';
if (!empty($user['profile_photo']) && file_exists($user['profile_photo'])) {
    $profile_photo = $user['profile_photo'];
}

$reservationColumns = [];
if ($conn) {
    $columnsResult = mysqli_query($conn, 'SHOW COLUMNS FROM reservations');
    if ($columnsResult) {
        while ($column = mysqli_fetch_assoc($columnsResult)) {
            $reservationColumns[] = $column['Field'];
        }
    }
}

$dateColumn = in_array('reservation_date', $reservationColumns, true)
    ? 'reservation_date'
    : (in_array('date', $reservationColumns, true) ? 'date' : null);
$timeSlotColumn = in_array('time_slot', $reservationColumns, true) ? 'time_slot' : null;
$startTimeColumn = in_array('start_time', $reservationColumns, true) ? 'start_time' : null;
$endTimeColumn = in_array('end_time', $reservationColumns, true) ? 'end_time' : null;
$courtColumn = in_array('court_id', $reservationColumns, true) ? 'court_id' : (in_array('court', $reservationColumns, true) ? 'court' : null);
$userIdColumn = in_array('user_id', $reservationColumns, true) ? 'user_id' : null;
$customerNameColumn = in_array('customer_name', $reservationColumns, true) ? 'customer_name' : null;
$statusColumn = in_array('status', $reservationColumns, true) ? 'status' : null;

$courtNames = [];
if ($conn) {
    $courtStmt = $conn->prepare('SELECT id, name FROM courts ORDER BY name ASC');
    if ($courtStmt !== false) {
        $courtStmt->execute();
        $courtResult = $courtStmt->get_result();
        if ($courtResult) {
            while ($court = $courtResult->fetch_assoc()) {
                $courtNames[$court['id']] = $court['name'];
            }
        }
        $courtStmt->close();
    }
}

$bookings = [];
if ($conn && $dateColumn !== null && $courtColumn !== null) {
    $filter = $userIdColumn !== null
        ? "r.$userIdColumn = $user_id"
        : ($customerNameColumn !== null ? "r.$customerNameColumn = '" . mysqli_real_escape_string($conn, $display_name) . "'" : '1=0');

    $timeSql = $timeSlotColumn !== null
        ? "r.$timeSlotColumn AS time_slot"
        : ($startTimeColumn !== null && $endTimeColumn !== null ? "CONCAT(r.$startTimeColumn, ' - ', r.$endTimeColumn) AS time_slot" : "'' AS time_slot");

    $statusSql = $statusColumn !== null ? "r.$statusColumn AS status" : "'confirmed' AS status";

    $sql = "SELECT r.$dateColumn AS reservation_date, $timeSql, r.$courtColumn AS court_id, $statusSql, r.id AS reservation_id FROM reservations r WHERE $filter ORDER BY r.$dateColumn DESC";
    $result = mysqli_query($conn, $sql);
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $bookings[] = $row;
        }
    }
}

$pastBookings = [];
$upcomingBookings = [];
$today = date('Y-m-d');
foreach ($bookings as $booking) {
    $bookingDate = $booking['reservation_date'] ?? $today;
    if ($bookingDate < $today) {
        $pastBookings[] = $booking;
    } else {
        $upcomingBookings[] = $booking;
    }
}

$totalBookings = count($bookings);
$totalUpcoming = count($upcomingBookings);
$totalPast = count($pastBookings);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Booking History | Court7</title>
    <link rel="stylesheet" href="css/style.css">
    <style>
        .history-shell {
            padding: 24px 18px 40px;
            background: #f8fbff;
            min-height: 100vh;
        }
        .history-card {
            max-width: 1140px;
            margin: 0 auto;
        }
        .history-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 14px;
            margin-bottom: 20px;
        }
        .history-title { margin: 0; font-size: 2rem; color: #0c63e4; font-weight: 800; }
        .history-subtitle { margin: 8px 0 0; color: #475569; }
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 16px;
            margin-bottom: 28px;
        }
        .stat-card {
            background: #fff;
            border-radius: 18px;
            padding: 22px;
            border: 1px solid #e2e8f0;
            box-shadow: 0 10px 28px rgba(12, 99, 228, 0.05);
            text-align: center;
        }
        .stat-value { font-size: 2rem; font-weight: 800; color: #0c63e4; margin-bottom: 8px; }
        .stat-label { color: #64748b; font-size: 0.96rem; }
        .corner-link { text-decoration: none; color: #0c63e4; font-weight: 700; }
        .history-section {
            background: #fff;
            border-radius: 24px;
            padding: 26px;
            box-shadow: 0 16px 40px rgba(15, 23, 42, 0.08);
            margin-bottom: 24px;
        }
        .section-title { font-size: 1.25rem; color: #0c63e4; margin-bottom: 18px; }
        .reservation-table {
            width: 100%;
            border-collapse: collapse;
        }
        .reservation-table th,
        .reservation-table td {
            padding: 14px 16px;
            border: 1px solid #e2e8f0;
            text-align: left;
            color: #334155;
        }
        .reservation-table th { background: #eef2ff; color: #0c63e4; font-weight: 700; }
        .reservation-table tbody tr:hover { background: #f8fafc; }
        .booking-status { padding: 8px 12px; border-radius: 999px; display: inline-block; font-size: 0.88rem; font-weight: 700; }
        .status-confirmed { background: #d1fae5; color: #166534; }
        .status-pending { background: #fef3c7; color: #92400e; }
        .status-cancelled { background: #fee2e2; color: #991b1b; }
        .summary-panel {
            display: grid;
            gap: 14px;
            margin-top: 22px;
        }
        .summary-block {
            background: #f8fafc;
            border-radius: 18px;
            padding: 18px 20px;
            border: 1px solid #e2e8f0;
        }
        .summary-label { color: #64748b; display: block; margin-bottom: 6px; }
        .summary-value { font-size: 1.05rem; font-weight: 700; color: #0f172a; }
        .button-secondary {
            background: #eef2ff;
            color: #0c63e4;
            border: none;
            padding: 12px 18px;
            border-radius: 14px;
            font-weight: 700;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
        }
        @media (max-width: 960px) {
            .stats-grid { grid-template-columns: 1fr 1fr; }
        }
        @media (max-width: 680px) {
            .stats-grid { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
    <div class="history-shell">
        <div class="history-card">
            <div class="history-header">
                <div>
                    <h1 class="history-title">Booking History</h1>
                    <p class="history-subtitle">Review your court reservations, including upcoming slots and past bookings.</p>
                </div>
                <a href="user_dashboard.php" class="button-secondary">Back to Dashboard</a>
            </div>

            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-value"><?php echo htmlspecialchars((string)$totalBookings); ?></div>
                    <div class="stat-label">Total Bookings</div>
                </div>
                <div class="stat-card">
                    <div class="stat-value"><?php echo htmlspecialchars((string)$totalUpcoming); ?></div>
                    <div class="stat-label">Upcoming Reservations</div>
                </div>
                <div class="stat-card">
                    <div class="stat-value"><?php echo htmlspecialchars((string)$totalPast); ?></div>
                    <div class="stat-label">Past Reservations</div>
                </div>
                <div class="stat-card">
                    <div class="stat-value"><?php echo htmlspecialchars($display_name); ?></div>
                    <div class="stat-label">User</div>
                </div>
            </div>

            <div class="history-section">
                <div class="section-title">Upcoming Reservations</div>
                <?php if (empty($upcomingBookings)): ?>
                    <p style="color:#64748b; margin:0;">No upcoming reservations found. Use the calendar to book a court.</p>
                <?php else: ?>
                    <table class="reservation-table">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Time</th>
                                <th>Court</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($upcomingBookings as $booking): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars(date('M j, Y', strtotime($booking['reservation_date']))); ?></td>
                                    <td><?php echo htmlspecialchars($booking['time_slot']); ?></td>
                                    <td><?php echo htmlspecialchars($courtNames[$booking['court_id']] ?? 'Court ' . htmlspecialchars((string)$booking['court_id'])); ?></td>
                                    <td>
                                        <?php $status = strtolower(trim($booking['status'] ?? 'confirmed')); ?>
                                        <span class="booking-status status-<?php echo htmlspecialchars($status); ?>"><?php echo htmlspecialchars(ucfirst($status)); ?></span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>

            <div class="history-section">
                <div class="section-title">Past Reservations</div>
                <?php if (empty($pastBookings)): ?>
                    <p style="color:#64748b; margin:0;">No past bookings yet. Start booking to see your history here.</p>
                <?php else: ?>
                    <table class="reservation-table">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Time</th>
                                <th>Court</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($pastBookings as $booking): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars(date('M j, Y', strtotime($booking['reservation_date']))); ?></td>
                                    <td><?php echo htmlspecialchars($booking['time_slot']); ?></td>
                                    <td><?php echo htmlspecialchars($courtNames[$booking['court_id']] ?? 'Court ' . htmlspecialchars((string)$booking['court_id'])); ?></td>
                                    <td>
                                        <?php $status = strtolower(trim($booking['status'] ?? 'confirmed')); ?>
                                        <span class="booking-status status-<?php echo htmlspecialchars($status); ?>"><?php echo htmlspecialchars(ucfirst($status)); ?></span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>

            <div class="summary-panel">
                <div class="summary-block">
                    <span class="summary-label">Need a new reservation?</span>
                    <a href="booking_calendar.php" class="corner-link">Go to Booking Calendar</a>
                </div>
                <div class="summary-block">
                    <span class="summary-label">Want to update your profile?</span>
                    <a href="profile.php" class="corner-link">Open Profile</a>
                </div>
            </div>
        </div>
    </div>
</body>
</html>
