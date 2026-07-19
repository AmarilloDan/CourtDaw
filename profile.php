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

$message = '';
$messageType = '';

$user = [];
if ($conn) {
    $stmt = $conn->prepare(
        'SELECT id, name, username, email, address, contact_number, profile_photo, created_at FROM users WHERE id = ? LIMIT 1'
    );

    if ($stmt !== false) {
        $stmt->bind_param('i', $user_id);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result) {
            $user = $result->fetch_assoc() ?: [];
        }
        $stmt->close();
    }
}

if (empty($user) && file_exists($usersFile)) {
    $users = load_users_file($usersFile);
    $fallback = find_user_by_id($users, $user_id);
    if ($fallback !== null) {
        $user = [
            'id' => $fallback['id'] ?? $user_id,
            'name' => $fallback['name'] ?? '',
            'username' => $fallback['username'] ?? '',
            'email' => $fallback['email'] ?? '',
            'address' => $fallback['address'] ?? '',
            'contact_number' => $fallback['contact_number'] ?? '',
            'profile_photo' => $fallback['profile_photo'] ?? '',
            'created_at' => $fallback['created_at'] ?? null,
        ];
    }
}

$profile_photo = 'images/logoo.png';
if (!empty($user['profile_photo']) && file_exists($user['profile_photo'])) {
    $profile_photo = $user['profile_photo'];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name'] ?? '');
    $username = trim($_POST['username'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $address = trim($_POST['address'] ?? '');
    $contact_number = trim($_POST['contact_number'] ?? '');
    $password = trim($_POST['password'] ?? '');
    $confirm_password = trim($_POST['confirm_password'] ?? '');

    if ($name === '' || $username === '' || $email === '') {
        $message = 'Please fill in your name, username, and email.';
        $messageType = 'error';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $message = 'Please enter a valid email address.';
        $messageType = 'error';
    } elseif ($password !== '' && $password !== $confirm_password) {
        $message = 'Passwords do not match.';
        $messageType = 'error';
    } else {
        $duplicateStmt = $conn->prepare('SELECT id FROM users WHERE (email = ? OR username = ?) AND id != ? LIMIT 1');
        if ($duplicateStmt === false) {
            $message = 'Unable to save your profile right now.';
            $messageType = 'error';
        } else {
            $duplicateStmt->bind_param('ssi', $email, $username, $user_id);
            $duplicateStmt->execute();
            $duplicateResult = $duplicateStmt->get_result();
            $duplicateRow = $duplicateResult ? $duplicateResult->fetch_assoc() : null;
            $duplicateStmt->close();

            if ($duplicateRow) {
                $message = 'That email or username is already in use.';
                $messageType = 'error';
            } else {
                $newPhotoPath = $user['profile_photo'] ?? '';
                if (!empty($_FILES['profile_photo']['name'])) {
                    $uploadDir = __DIR__ . '/uploads/profile_photos/';
                    if (!is_dir($uploadDir)) {
                        mkdir($uploadDir, 0777, true);
                    }

                    $filename = time() . '_' . preg_replace('/[^a-zA-Z0-9._-]/', '_', basename($_FILES['profile_photo']['name']));
                    $targetPath = $uploadDir . $filename;

                    if (move_uploaded_file($_FILES['profile_photo']['tmp_name'], $targetPath)) {
                        $newPhotoPath = 'uploads/profile_photos/' . $filename;
                    }
                }

                if ($password !== '') {
                    $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
                    $updateStmt = $conn->prepare('UPDATE users SET name = ?, username = ?, email = ?, address = ?, contact_number = ?, profile_photo = ?, password = ? WHERE id = ?');
                    $updateStmt->bind_param('sssssssi', $name, $username, $email, $address, $contact_number, $newPhotoPath, $hashedPassword, $user_id);
                } else {
                    $updateStmt = $conn->prepare('UPDATE users SET name = ?, username = ?, email = ?, address = ?, contact_number = ?, profile_photo = ? WHERE id = ?');
                    $updateStmt->bind_param('ssssssi', $name, $username, $email, $address, $contact_number, $newPhotoPath, $user_id);
                }

                if ($updateStmt && $updateStmt->execute()) {
                    $_SESSION['name'] = $name;
                    $_SESSION['user'] = $username;

                    $message = 'Your profile was updated successfully.';
                    $messageType = 'success';

                    $reloadStmt = $conn->prepare('SELECT id, name, username, email, address, contact_number, profile_photo, created_at FROM users WHERE id = ? LIMIT 1');
                    if ($reloadStmt !== false) {
                        $reloadStmt->bind_param('i', $user_id);
                        $reloadStmt->execute();
                        $reloadResult = $reloadStmt->get_result();
                        if ($reloadResult) {
                            $user = $reloadResult->fetch_assoc() ?: $user;
                        }
                        $reloadStmt->close();
                    }
                } else {
                    $message = 'Unable to save your profile right now.';
                    $messageType = 'error';
                }
            }
        }
    }
}

$profile_photo = 'images/logoo.png';
if (!empty($user['profile_photo']) && file_exists($user['profile_photo'])) {
    $profile_photo = $user['profile_photo'];
}

$display_name = $user['name'] ?? $user['username'] ?? current_user_name() ?: 'Court7 Member';
$display_username = $user['username'] ?? $_SESSION['user'] ?? 'guest';
$display_email = $user['email'] ?? 'Not provided';
$display_address = $user['address'] ?: 'Not provided';
$display_contact = $user['contact_number'] ?: 'Not provided';
$display_joined = isset($user['created_at']) && $user['created_at'] !== null
    ? date('F j, Y', strtotime($user['created_at']))
    : 'Unknown';
$role = current_user_role() ?: 'user';
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Profile | Court7</title>
    <link rel="stylesheet" href="css/style.css">
    <style>
        .profile-wall {
            min-height: 100vh;
            padding: 24px 16px 48px;
            background:
                radial-gradient(circle at top left, rgba(12, 99, 228, 0.16), transparent 32%),
                linear-gradient(135deg, #f5f9ff 0%, #ffffff 58%, #f8fbff 100%);
        }
        .profile-card {
            max-width: 1120px;
            margin: 0 auto;
            display: grid;
            grid-template-columns: 300px 1fr;
            gap: 24px;
            align-items: start;
        }
        .profile-sidebar,
        .profile-main {
            background: #fff;
            border-radius: 24px;
            box-shadow: 0 18px 55px rgba(15, 23, 42, 0.08);
            padding: 28px;
        }
        .profile-sidebar {
            position: sticky;
            top: 20px;
            align-self: start;
            border: 1px solid #dbeafe;
            background: linear-gradient(180deg, #ffffff 0%, #f8fbff 100%);
        }
        .profile-avatar {
            width: 100%;
            max-width: 220px;
            aspect-ratio: 1 / 1;
            border-radius: 28px;
            object-fit: cover;
            border: 4px solid #0c63e4;
            margin-bottom: 20px;
            box-shadow: 0 16px 35px rgba(12, 99, 228, 0.16);
        }
        .profile-name {
            margin: 0 0 8px;
            font-size: 1.95rem;
            line-height: 1.15;
            color: #0f172a;
        }
        .profile-role {
            display: inline-block;
            padding: 8px 12px;
            border-radius: 999px;
            background: #eaf3ff;
            color: #0c63e4;
            font-weight: 700;
            letter-spacing: 0.4px;
            margin-bottom: 14px;
        }
        .profile-intro {
            color: #475569;
            line-height: 1.75;
            margin-bottom: 0;
        }
        .profile-status {
            margin-top: 20px;
            display: grid;
            gap: 10px;
        }
        .status-chip {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            padding: 12px 14px;
            background: #f2f8ff;
            border-radius: 14px;
            color: #0c63e4;
            font-weight: 700;
            border: 1px solid rgba(12, 99, 228, 0.16);
        }
        .profile-main h2 {
            margin-top: 0;
            margin-bottom: 8px;
            font-size: 1.9rem;
            color: #0c63e4;
        }
        .section-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            margin-bottom: 14px;
        }
        .section-title {
            margin: 0;
            font-size: 1.1rem;
            color: #0f172a;
        }
        .section-subtitle {
            margin: 3px 0 0;
            color: #64748b;
            font-size: 0.95rem;
        }
        .section-card {
            background: linear-gradient(180deg, #f8fbff 0%, #ffffff 100%);
            border: 1px solid #e2ecff;
            border-radius: 20px;
            padding: 22px 24px;
            margin-bottom: 24px;
        }
        .section-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 18px;
        }
        .info-block {
            background: #fff;
            border-radius: 16px;
            padding: 16px 18px;
            border: 1px solid #e8f0ff;
            box-shadow: 0 8px 24px rgba(12, 99, 228, 0.04);
        }
        .info-label {
            display: block;
            color: #64748b;
            font-size: 0.95rem;
            margin-bottom: 6px;
        }
        .info-value {
            color: #0f172a;
            font-size: 1.05rem;
            font-weight: 700;
        }
        .profile-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            margin-top: 16px;
        }
        .profile-actions a,
        .profile-form button {
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 12px 20px;
            border-radius: 12px;
            font-weight: 700;
            min-width: 160px;
            transition: transform 0.18s ease, box-shadow 0.18s ease;
            border: none;
            cursor: pointer;
        }
        .btn-primary {
            background: linear-gradient(90deg, #0c63e4 0%, #1356c7 100%);
            color: #fff;
            box-shadow: 0 12px 24px rgba(12, 99, 228, 0.16);
        }
        .btn-secondary {
            background: #eef4ff;
            color: #0c63e4;
            border: 1px solid #dbeafe;
        }
        .profile-actions a:hover,
        .profile-form button:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 25px rgba(12, 99, 228, 0.12);
        }
        .profile-form input,
        .profile-form textarea {
            width: 100%;
            padding: 12px 14px;
            border-radius: 14px;
            border: 1px solid #cbd5e1;
            margin-top: 8px;
            background: #fff;
            color: #0f172a;
            box-shadow: inset 0 1px 2px rgba(15, 23, 42, 0.04);
        }
        .profile-form input:focus,
        .profile-form textarea:focus {
            outline: none;
            border-color: #0c63e4;
            box-shadow: 0 0 0 3px rgba(12, 99, 228, 0.12);
        }
        .profile-form .alert {
            padding: 14px 16px;
            border-radius: 14px;
            margin-bottom: 18px;
            font-weight: 700;
        }
        .profile-form .alert.success { background: #ecfdf5; color: #166534; }
        .profile-form .alert.error { background: #fef2f2; color: #991b1b; }
        .profile-summary {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 16px;
            margin-top: 18px;
        }
        .summary-item {
            background: linear-gradient(180deg, #ffffff 0%, #f8fbff 100%);
            border: 1px solid #e7f0ff;
            border-radius: 18px;
            padding: 18px 16px;
            text-align: center;
            box-shadow: 0 10px 24px rgba(12, 99, 228, 0.04);
        }
        .summary-value {
            font-size: 1.7rem;
            font-weight: 800;
            color: #0c63e4;
            margin-bottom: 8px;
        }
        .summary-label {
            color: #64748b;
            font-size: 0.95rem;
        }
        @media (max-width: 960px) {
            .profile-card { grid-template-columns: 1fr; }
            .section-grid { grid-template-columns: 1fr; }
            .profile-summary { grid-template-columns: 1fr; }
            .profile-sidebar { position: static; }
        }
    </style>
</head>
<body class="auth-page">
    <div class="profile-wall">
        <div class="profile-card">
            <aside class="profile-sidebar">
                <img src="<?php echo htmlspecialchars($profile_photo); ?>" alt="Profile photo" class="profile-avatar">
                <h1 class="profile-name"><?php echo htmlspecialchars($display_name); ?></h1>
                <div class="profile-role"><?php echo htmlspecialchars(strtoupper($role)); ?></div>
                <p class="profile-intro">Keep your account details safe and up to date. You can always return to your dashboard to manage court bookings.</p>
                <div class="profile-status">
                    <span class="status-chip">Joined <?php echo htmlspecialchars($display_joined); ?></span>
                    <span class="status-chip">Member ID: <?php echo htmlspecialchars((string)$user['id'] ?: $user_id); ?></span>
                </div>
                <div class="profile-actions">
                    <a href="logout.php" class="btn-secondary">Logout</a>
                </div>
            </aside>

            <section class="profile-main">
                <div class="section-head">
                    <div>
                        <h2>Profile Details</h2>
                        <p class="section-subtitle">Keep your account information clear, updated, and easy to manage.</p>
                    </div>
                </div>
                <div class="profile-summary">
                    <div class="summary-item">
                        <div class="summary-value"><?php echo htmlspecialchars($display_username); ?></div>
                        <div class="summary-label">Username</div>
                    </div>
                    <div class="summary-item">
                        <div class="summary-value"><?php echo htmlspecialchars($display_email); ?></div>
                        <div class="summary-label">Email Address</div>
                    </div>
                    <div class="summary-item">
                        <div class="summary-value"><?php echo htmlspecialchars($display_contact); ?></div>
                        <div class="summary-label">Contact Number</div>
                    </div>
                </div>

                <div class="section-card profile-form">
                    <div class="section-head">
                        <div>
                            <h3 class="section-title">Edit Personal Information</h3>
                            <p class="section-subtitle">Update your details and save them instantly.</p>
                        </div>
                    </div>
                    <?php if ($message !== ''): ?>
                        <div class="alert <?php echo $messageType === 'success' ? 'success' : 'error'; ?>">
                            <?php echo htmlspecialchars($message); ?>
                        </div>
                    <?php endif; ?>
                    <form method="POST" enctype="multipart/form-data">
                        <div class="section-grid">
                            <div class="info-block">
                                <label class="info-label" for="name">Full Name</label>
                                <input id="name" name="name" type="text" value="<?php echo htmlspecialchars($display_name); ?>" required>
                            </div>
                            <div class="info-block">
                                <label class="info-label" for="email">Email</label>
                                <input id="email" name="email" type="email" value="<?php echo htmlspecialchars($display_email); ?>" required>
                            </div>
                            <div class="info-block">
                                <label class="info-label" for="username">Username</label>
                                <input id="username" name="username" type="text" value="<?php echo htmlspecialchars($display_username); ?>" required>
                            </div>
                            <div class="info-block">
                                <label class="info-label" for="contact_number">Phone</label>
                                <input id="contact_number" name="contact_number" type="text" value="<?php echo htmlspecialchars($display_contact); ?>">
                            </div>
                            <div class="info-block">
                                <label class="info-label" for="address">Address</label>
                                <textarea id="address" name="address" rows="3"><?php echo htmlspecialchars($display_address); ?></textarea>
                            </div>
                            <div class="info-block">
                                <label class="info-label" for="profile_photo">Profile Photo</label>
                                <input id="profile_photo" name="profile_photo" type="file" accept="image/*">
                            </div>
                        </div>

                        <div class="section-grid" style="margin-top: 18px;">
                            <div class="info-block">
                                <label class="info-label" for="password">New Password</label>
                                <input id="password" name="password" type="password" placeholder="Leave blank to keep current password">
                            </div>
                            <div class="info-block">
                                <label class="info-label" for="confirm_password">Confirm New Password</label>
                                <input id="confirm_password" name="confirm_password" type="password" placeholder="Confirm new password">
                            </div>
                        </div>

                        <div class="profile-actions" style="justify-content:flex-start; margin-top: 20px;">
                            <button type="submit" class="btn-primary">Save Changes</button>
                            <a href="user_dashboard.php" class="btn-secondary">Cancel</a>
                        </div>
                    </form>
                </div>

                <div class="section-card">
                    <div class="section-head">
                        <div>
                            <h3 class="section-title">Quick Links</h3>
                            <p class="section-subtitle">Jump back to your booking tools whenever you need them.</p>
                        </div>
                    </div>
                    <div class="profile-actions" style="justify-content:flex-start;">
                        <a href="booking_calendar.php" class="btn-primary">Book a Court</a>
                        <a href="booking_history.php" class="btn-secondary">Booking History</a>
                        <a href="user_dashboard.php" class="btn-secondary">Back to Dashboard</a>
                    </div>
                </div>
            </section>
        </div>
    </div>
</body>
</html>
