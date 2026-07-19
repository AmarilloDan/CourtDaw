<?php
require_once 'db_connect.php';

session_start();

$message = '';
$messageType = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['full_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $username = trim($_POST['username'] ?? '');
    $password = trim($_POST['password'] ?? '');
    $confirmPassword = trim($_POST['confirm_password'] ?? '');

    if ($name === '' || $email === '' || $username === '' || $password === '' || $confirmPassword === '') {
        $message = 'Please fill in all registration fields.';
        $messageType = 'error';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $message = 'Please enter a valid email address.';
        $messageType = 'error';
    } elseif ($password !== $confirmPassword) {
        $message = 'Passwords do not match.';
        $messageType = 'error';
    } else {
        if (!$conn) {
            $message = 'Database connection is not available right now.';
            $messageType = 'error';
        } else {
            $checkStmt = $conn->prepare('SELECT id FROM users WHERE email = ? OR username = ? LIMIT 1');
            if ($checkStmt === false) {
                $message = 'Unable to process registration right now.';
                $messageType = 'error';
            } else {
                $checkStmt->bind_param('ss', $email, $username);
                $checkStmt->execute();
                $checkStmt->store_result();

                if ($checkStmt->num_rows > 0) {
                    $message = 'That email or username is already registered.';
                    $messageType = 'error';
                } else {
                    $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
                    $insertStmt = $conn->prepare('INSERT INTO users (name, email, username, password) VALUES (?, ?, ?, ?)');
                    if ($insertStmt === false) {
                        $message = 'Unable to create your account right now.';
                        $messageType = 'error';
                    } else {
                        $insertStmt->bind_param('ssss', $name, $email, $username, $hashedPassword);
                        if ($insertStmt->execute()) {
                            session_regenerate_id(true);
                            $_SESSION['user'] = $username;
                            $_SESSION['user_id'] = $insertStmt->insert_id;
                            $_SESSION['id'] = $insertStmt->insert_id;
                            $_SESSION['name'] = $name;
                            $_SESSION['role'] = 'user';

                            header('Location: login.php?registered=1');
                            exit();
                        } else {
                            $message = 'Registration failed. Please try again.';
                            $messageType = 'error';
                        }
                        $insertStmt->close();
                    }
                }

                $checkStmt->close();
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create Account | Court7</title>
    <style>
        * { box-sizing: border-box; font-family: Arial, sans-serif; }
        body {
            margin: 0;
            background: #0f172a;
            color: #111;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        .card {
            width: 100%;
            max-width: 420px;
            background: #fff;
            padding: 30px;
            border-radius: 12px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.2);
        }
        h2 { margin-top: 0; text-align: center; }
        .subtitle { text-align: center; color: #666; margin-bottom: 20px; }
        .message {
            padding: 10px 12px;
            border-radius: 8px;
            margin-bottom: 15px;
            text-align: center;
            font-size: 14px;
        }
        .message.error { background: #ffe5e5; color: #d8000c; }
        .message.success { background: #e7f7ed; color: #1f8f4f; }
        .form-group { margin-bottom: 14px; }
        label { display: block; margin-bottom: 6px; font-weight: bold; font-size: 14px; }
        input {
            width: 100%;
            padding: 12px;
            border: 1px solid #ccc;
            border-radius: 8px;
            font-size: 15px;
        }
        button {
            width: 100%;
            background: #2563eb;
            color: #fff;
            border: none;
            padding: 12px;
            border-radius: 8px;
            cursor: pointer;
            font-size: 15px;
            font-weight: bold;
            margin-top: 8px;
        }
        .link-row { text-align: center; margin-top: 14px; font-size: 14px; }
        .link-row a { color: #2563eb; text-decoration: none; }
    </style>
</head>
<body>
    <div class="card">
        <h2>Create an Account</h2>
        <p class="subtitle">Register to book courts and manage your account.</p>

        <?php if ($message !== ''): ?>
            <div class="message <?= htmlspecialchars($messageType) ?>"><?= htmlspecialchars($message) ?></div>
        <?php endif; ?>

        <form method="POST" action="register.php">
            <div class="form-group">
                <label for="full_name">Full Name</label>
                <input type="text" id="full_name" name="full_name" required>
            </div>
            <div class="form-group">
                <label for="email">Email</label>
                <input type="email" id="email" name="email" required>
            </div>
            <div class="form-group">
                <label for="username">Username</label>
                <input type="text" id="username" name="username" required>
            </div>
            <div class="form-group">
                <label for="password">Password</label>
                <input type="password" id="password" name="password" required>
            </div>
            <div class="form-group">
                <label for="confirm_password">Confirm Password</label>
                <input type="password" id="confirm_password" name="confirm_password" required>
            </div>
            <button type="submit">Register</button>
        </form>

        <div class="link-row">
            Already have an account? <a href="login.php">Sign In</a>
        </div>
    </div>
</body>
</html>
