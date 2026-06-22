<?php

session_start();

if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    header("Location: both.php");
    exit();
}
// ==========================================
// 1. SESSION MANAGEMENT & CONFIGURATION
// ==========================================
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$db_host = "localhost";
$db_user = "root";
$db_pass = "";
$db_name = "submeter";

$conn = new mysqli($db_host, $db_user, $db_pass);

if ($conn->connect_error) {
    die("Database connection failed: " . $conn->connect_error);
}

$conn->query("CREATE DATABASE IF NOT EXISTS `$db_name`");
$conn->select_db($db_name);

// Create users table with ALL required columns
$conn->query("CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    first_name VARCHAR(50) NOT NULL,
    last_name VARCHAR(50) NOT NULL,
    meter_id VARCHAR(50) UNIQUE,
    contact_number VARCHAR(20),
    email VARCHAR(100) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    role ENUM('admin', 'user') DEFAULT 'user'
)");

// Add missing columns to existing tables (safe to run repeatedly)
$conn->query("ALTER TABLE users MODIFY COLUMN last_name VARCHAR(50) NOT NULL DEFAULT ''");
$conn->query("ALTER TABLE users ADD COLUMN IF NOT EXISTS meter_id VARCHAR(50) UNIQUE");
$conn->query("ALTER TABLE users ADD COLUMN IF NOT EXISTS contact_number VARCHAR(20)");
$conn->query("ALTER TABLE users ADD COLUMN IF NOT EXISTS role ENUM('admin','user') DEFAULT 'user'");

// Create meters table
$conn->query("CREATE TABLE IF NOT EXISTS meters (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT,
    meter_id VARCHAR(50) NOT NULL UNIQUE,
    unit_number VARCHAR(20),
    status ENUM('active','suspended','maintenance') DEFAULT 'active',
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
)");

// Create readings table
$conn->query("CREATE TABLE IF NOT EXISTS readings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    meter_id INT,
    reading_value DECIMAL(10,2),
    captured_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (meter_id) REFERENCES meters(id) ON DELETE CASCADE
)");

$message = "";
$status = "";

if (isset($_SESSION['user_id'])) {
    $redirect_page = "dashboard";
} else {
    $redirect_page = "home";
}

// Helper: check if current logged-in user is admin
function isAdmin($conn) {
    if (!isset($_SESSION['user_id'])) return false;
    return isset($_SESSION['role']) && $_SESSION['role'] === 'admin';
}

// ==========================================
// 2. CONTROLLER: HANDLE REGISTRATION
// ==========================================
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['action_type']) && $_POST['action_type'] == 'register') {
    if (isset($_SESSION['user_id'])) {
        header("Location: " . strtok($_SERVER["REQUEST_URI"], '?'));
        exit();
    }

    $redirect_page = "register";

    $first_name     = trim($_POST['first_name']);
    $last_name      = trim($_POST['last_name']);
    $meter_id       = trim($_POST['meter_id']);
    $contact_number = trim($_POST['contact_number']);
    $email          = trim($_POST['email']);
    $password       = $_POST['password'];

    if (empty($first_name) || empty($last_name) || empty($meter_id) || empty($contact_number) || empty($email) || empty($password)) {
        $message = "All registration fields are required.";
        $status  = "error";
    } else {
        $check_stmt = $conn->prepare("SELECT id FROM users WHERE email = ? OR meter_id = ?");
        $check_stmt->bind_param("ss", $email, $meter_id);
        $check_stmt->execute();
        $check_stmt->store_result();

        if ($check_stmt->num_rows > 0) {
            $message = "Error: Email or Meter ID is already registered in the system.";
            $status  = "error";
        } else {
            $hashed_password = password_hash($password, PASSWORD_BCRYPT);
            // role is NOT inserted here — it defaults to 'user' automatically
            $ins_stmt = $conn->prepare("INSERT INTO users (first_name, last_name, meter_id, contact_number, email, password) VALUES (?, ?, ?, ?, ?, ?)");
            $ins_stmt->bind_param("ssssss", $first_name, $last_name, $meter_id, $contact_number, $email, $hashed_password);

            if ($ins_stmt->execute()) {
                $new_user_id = $ins_stmt->insert_id;
                $unit_number = "UNIT-" . strtoupper(substr($meter_id, -4));
                $meter_stmt  = $conn->prepare("INSERT INTO meters (user_id, meter_id, unit_number, status) VALUES (?, ?, ?, 'active')");
                $meter_stmt->bind_param("iss", $new_user_id, $meter_id, $unit_number);
                $meter_stmt->execute();
                $meter_stmt->close();

                $message       = "Registration successful! You can now log in.";
                $status        = "success";
                $redirect_page = "login";
            } else {
                $message = "Something went wrong during registration. Please try again.";
                $status  = "error";
            }
            $ins_stmt->close();
        }
        $check_stmt->close();
    }
}

// ==========================================
// 3. CONTROLLER: HANDLE LOGIN
// ==========================================
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['action_type']) && $_POST['action_type'] == 'login') {
    if (isset($_SESSION['user_id'])) {
        header("Location: " . strtok($_SERVER["REQUEST_URI"], '?'));
        exit();
    }

    $redirect_page = "login";

    $email    = trim($_POST['email']);
    $password = $_POST['password'];

    if (empty($email) || empty($password)) {
        $message = "Please enter both your email and password.";
        $status  = "error";
    } else {
        $login_stmt = $conn->prepare("SELECT id, first_name, last_name, email, password, role FROM users WHERE email = ?");
        $login_stmt->bind_param("s", $email);
        $login_stmt->execute();
        $login_stmt->store_result();

        if ($login_stmt->num_rows > 0) {
            $login_stmt->bind_result($u_id, $f_name, $l_name, $u_email, $hashed_password, $role);
            $login_stmt->fetch();

   if (password_verify($password, $hashed_password)) {

    $_SESSION['user_id'] = $u_id;
    $_SESSION['first_name'] = $f_name;
    $_SESSION['last_name'] = $l_name;
    $_SESSION['email'] = $u_email;
    $_SESSION['role'] = $role;

    if ($role == 'admin') {
    header("Location: both.php#manage_users");
    exit();
    } elseif ($role == 'house_owner') {
        header("Location: dah.php");
        exit();
    } else {
        header("Location: user.php");
        exit();
    }
}
        } else {
            $message = "No account found matching that email address.";
            $status  = "error";
        }
        $login_stmt->close();
    }
}

// ==========================================
// 4. CONTROLLER: LOGOUT
// ==========================================
if (isset($_GET['action']) && $_GET['action'] == 'logout') {
    session_unset();
    session_destroy();
    header("Location: " . strtok($_SERVER["REQUEST_URI"], '?'));
    exit();
}

// ==========================================
// 5. CONTROLLER: UPDATE PROFILE SETTINGS
// ==========================================
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['action_type']) && $_POST['action_type'] == 'update_settings') {
    if (!isset($_SESSION['user_id'])) {
        header("Location: " . strtok($_SERVER["REQUEST_URI"], '?'));
        exit();
    }

    $redirect_page  = "settings";
    $user_id        = $_SESSION['user_id'];
    $first_name     = trim($_POST['first_name']);
    $last_name      = trim($_POST['last_name']);
    $contact_number = trim($_POST['contact_number']);
    $email          = trim($_POST['email']);

    if (empty($first_name) || empty($last_name) || empty($contact_number) || empty($email)) {
        $message = "All fields are required.";
        $status  = "error";
    } else {
        $check_stmt = $conn->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
        $check_stmt->bind_param("si", $email, $user_id);
        $check_stmt->execute();
        $check_stmt->store_result();

        if ($check_stmt->num_rows > 0) {
            $message = "Email already in use by another account.";
            $status  = "error";
        } else {
            $update_stmt = $conn->prepare("UPDATE users SET first_name = ?, last_name = ?, contact_number = ?, email = ? WHERE id = ?");
            $update_stmt->bind_param("ssssi", $first_name, $last_name, $contact_number, $email, $user_id);

            if ($update_stmt->execute()) {
                $_SESSION['first_name'] = $first_name;
                $_SESSION['last_name']  = $last_name;
                $_SESSION['email']      = $email;
                $message = "Profile updated successfully.";
                $status  = "success";
            } else {
                $message = "Failed to update profile.";
                $status  = "error";
            }
            $update_stmt->close();
        }
        $check_stmt->close();
    }
}

// ==========================================
// 6. CONTROLLER: UPDATE PASSWORD
// ==========================================
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['action_type']) && $_POST['action_type'] == 'update_password') {
    if (!isset($_SESSION['user_id'])) {
        header("Location: " . strtok($_SERVER["REQUEST_URI"], '?'));
        exit();
    }

    $redirect_page    = "settings";
    $user_id          = $_SESSION['user_id'];
    $current_password = $_POST['current_password'];
    $new_password     = $_POST['new_password'];
    $confirm_password = $_POST['confirm_password'];

    if (empty($current_password) || empty($new_password) || empty($confirm_password)) {
        $message = "All password fields are required.";
        $status  = "error";
    } elseif ($new_password !== $confirm_password) {
        $message = "New passwords do not match.";
        $status  = "error";
    } elseif (strlen($new_password) < 6) {
        $message = "Password must be at least 6 characters.";
        $status  = "error";
    } else {
        $pass_stmt = $conn->prepare("SELECT password FROM users WHERE id = ?");
        $pass_stmt->bind_param("i", $user_id);
        $pass_stmt->execute();
        $pass_stmt->bind_result($hashed_password);
        $pass_stmt->fetch();
        $pass_stmt->close();

        if (password_verify($current_password, $hashed_password)) {
            $new_hashed  = password_hash($new_password, PASSWORD_BCRYPT);
            $update_stmt = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
            $update_stmt->bind_param("si", $new_hashed, $user_id);

            if ($update_stmt->execute()) {
                $message = "Password updated successfully.";
                $status  = "success";
            } else {
                $message = "Failed to update password.";
                $status  = "error";
            }
            $update_stmt->close();
        } else {
            $message = "Current password is incorrect.";
            $status  = "error";
        }
    }
}

// ==========================================
// 7. CONTROLLER: ADMIN — MANAGE USERS
// ==========================================
if (isset($_SESSION['user_id']) && isAdmin($conn)) {
    // Delete user
    if (isset($_GET['delete_user']) && is_numeric($_GET['delete_user'])) {
        $delete_id = intval($_GET['delete_user']);
        if ($delete_id != $_SESSION['user_id']) {
            $del_stmt = $conn->prepare("DELETE FROM users WHERE id = ?");
            $del_stmt->bind_param("i", $delete_id);
            $message = $del_stmt->execute() ? "User deleted successfully." : "Failed to delete user.";
            $status  = $del_stmt->execute() ? "success" : "error";
            $del_stmt->close();
        } else {
            $message = "You cannot delete your own account.";
            $status  = "error";
        }
        $redirect_page = "manage_users";
    }

    // Toggle user role between admin and user
    if (isset($_GET['toggle_role']) && is_numeric($_GET['toggle_role'])) {
        $toggle_id = intval($_GET['toggle_role']);
        if ($toggle_id != $_SESSION['user_id']) {
            $role_stmt = $conn->prepare("SELECT role FROM users WHERE id = ?");
            $role_stmt->bind_param("i", $toggle_id);
            $role_stmt->execute();
            $role_stmt->bind_result($current_role);
            $role_stmt->fetch();
            $role_stmt->close();

            $new_role    = ($current_role == 'admin') ? 'user' : 'admin';
            $update_stmt = $conn->prepare("UPDATE users SET role = ? WHERE id = ?");
            $update_stmt->bind_param("si", $new_role, $toggle_id);
            $message = $update_stmt->execute() ? "User role updated to $new_role." : "Failed to update user role.";
            $status  = $update_stmt->execute() ? "success" : "error";
            $update_stmt->close();
        } else {
            $message = "You cannot change your own role.";
            $status  = "error";
        }
        $redirect_page = "manage_users";
    }

    // Add manual meter reading
    if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['action_type']) && $_POST['action_type'] == 'add_reading') {
        $meter_select  = $_POST['meter_id'];
        $reading_value = $_POST['reading_value'];

        if (!empty($meter_select) && is_numeric($reading_value)) {
            $meter_stmt = $conn->prepare("SELECT id FROM meters WHERE meter_id = ?");
            $meter_stmt->bind_param("s", $meter_select);
            $meter_stmt->execute();
            $meter_stmt->bind_result($meter_internal_id);
            $meter_stmt->fetch();
            $meter_stmt->close();

            if ($meter_internal_id) {
                $read_stmt = $conn->prepare("INSERT INTO readings (meter_id, reading_value) VALUES (?, ?)");
                $read_stmt->bind_param("id", $meter_internal_id, $reading_value);
                $message = $read_stmt->execute() ? "Reading added successfully." : "Failed to add reading.";
                $status  = $read_stmt->execute() ? "success" : "error";
                $read_stmt->close();
            } else {
                $message = "Meter not found.";
                $status  = "error";
            }
        } else {
            $message = "Invalid reading data.";
            $status  = "error";
        }
        $redirect_page = "manage_users";
    }
}

// Fetch admin data
$all_users      = [];
$meters_list    = [];
$recent_readings = [];

if (isset($_SESSION['user_id']) && isAdmin($conn)) {
    $users_result = $conn->query("SELECT id, first_name, last_name, email, contact_number, meter_id, role, created_at FROM users ORDER BY created_at DESC");
    if ($users_result) $all_users = $users_result->fetch_all(MYSQLI_ASSOC);

    $meters_res = $conn->query("SELECT meter_id FROM meters");
    if ($meters_res) $meters_list = $meters_res->fetch_all(MYSQLI_ASSOC);

    $readings_res = $conn->query("SELECT r.reading_value, r.captured_at, m.meter_id, u.first_name, u.last_name
                                   FROM readings r
                                   JOIN meters m ON r.meter_id = m.id
                                   JOIN users u ON m.user_id = u.id
                                   ORDER BY r.captured_at DESC LIMIT 10");
    if ($readings_res) $recent_readings = $readings_res->fetch_all(MYSQLI_ASSOC);
}

// Fetch logged-in user's own readings
$user_readings = [];
if (isset($_SESSION['user_id'])) {
    $read_stmt = $conn->prepare("SELECT r.reading_value, r.captured_at, m.meter_id
                                  FROM readings r
                                  JOIN meters m ON r.meter_id = m.id
                                  WHERE m.user_id = ?
                                  ORDER BY r.captured_at DESC LIMIT 5");
    $read_stmt->bind_param("i", $_SESSION['user_id']);
    $read_stmt->execute();
    $read_result = $read_stmt->get_result();
    if ($read_result) $user_readings = $read_result->fetch_all(MYSQLI_ASSOC);
    $read_stmt->close();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Smart Water Sub-metering System</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }

        :root {
            --primary-blue: #004a99;
            --accent-yellow: #ffcc00;
            --accent-green: #28a745;
            --dark-bg: #1a1a1a;
            --light-bg: #f4f7f6;
            --border-color: #dee2e6;
            --input-bg: #edf2f7;
            --hover-blue: #083a70;
            --text-muted: #666;
            --danger: #dc3545;
            --warning: #ffc107;
            --info: #17a2b8;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background-color: var(--light-bg);
            color: #333;
            line-height: 1.6;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }

        h1, h2, h3, h4 { font-weight: 600; line-height: 1.3; }
        a { text-decoration: none; color: var(--primary-blue); }

        .container { max-width: 1400px; margin: 0 auto; padding: 0 20px; }

        .main-header {
            background: linear-gradient(135deg,
                var(--accent-green) 0%, var(--accent-green) 30%,
                var(--accent-yellow) 30%, var(--accent-yellow) 35%,
                var(--dark-bg) 35%, var(--dark-bg) 65%,
                var(--accent-yellow) 65%, var(--accent-yellow) 70%,
                #00a3e0 70%);
            color: white;
            text-align: center;
            padding: 30px 20px;
        }

        .main-header h1 { font-size: 1.8rem; letter-spacing: 2px; margin-bottom: 8px; }
        .main-header p { font-size: 0.9rem; opacity: 0.9; }

        .nav-bar {
            background: white;
            padding: 12px 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
            border-bottom: 1px solid var(--border-color);
            position: sticky;
            top: 0;
            z-index: 100;
        }

        .nav-links { display: flex; gap: 10px; flex-wrap: wrap; }

        .nav-btn {
            text-decoration: none;
            color: #444;
            font-size: 0.8rem;
            font-weight: 700;
            padding: 8px 18px;
            border-radius: 4px;
            background-color: #f8f9fa;
            border: 1px solid #ddd;
            text-transform: uppercase;
            transition: all 0.3s ease;
            cursor: pointer;
            display: inline-block;
        }

        .nav-btn:hover, .nav-btn.active {
            background-color: var(--primary-blue);
            color: white;
            border-color: var(--primary-blue);
        }

        .nav-btn-danger { background: var(--danger); color: white; border: none; }
        .nav-btn-danger:hover { background: #c82333 !important; color: white; }

        .alert { padding: 15px 20px; text-align: center; font-weight: 500; border-radius: 0; }
        .alert-success { background-color: #d4edda; color: #155724; border-bottom: 2px solid #c3e6cb; }
        .alert-error   { background-color: #f8d7da; color: #721c24; border-bottom: 2px solid #f5c6cb; }

        .page-section { display: none; flex: 1; }
        .page-section.active { display: block; }

        .hero { background: linear-gradient(rgba(255,255,255,0.85), rgba(255,255,255,0.85)); padding: 80px 20px; text-align: center; }
        .hero h2 { font-size: 2.2rem; color: var(--primary-blue); margin-bottom: 20px; }
        .hero p { max-width: 700px; margin: 0 auto 30px; color: #555; }

        .features-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 25px; padding: 50px 20px; background: var(--light-bg); }
        .feature-card { background: white; padding: 30px; border-radius: 8px; text-align: center; border-bottom: 3px solid var(--primary-blue); box-shadow: 0 4px 6px rgba(0,0,0,0.05); }
        .feature-card h3 { margin: 15px 0 10px; color: var(--primary-blue); }

        .two-column { display: grid; grid-template-columns: 1fr 1fr; min-height: calc(100vh - 180px); background: white; }

        .info-panel { background: linear-gradient(135deg, #083a70 0%, #002244 100%); color: white; padding: 60px; display: flex; flex-direction: column; justify-content: center; }
        .info-panel h2 { font-size: 2rem; margin-bottom: 20px; color: var(--accent-yellow); }
        .info-card { background: rgba(255,255,255,0.08); border-left: 4px solid var(--accent-green); padding: 20px; margin: 15px 0; }
        .info-card h4 { margin-bottom: 8px; }
        .info-card p { color: #ccc; font-size: 0.9rem; }

        .form-panel { padding: 60px; display: flex; flex-direction: column; justify-content: center; background: white; }
        .form-wrapper { max-width: 460px; width: 100%; margin: 0 auto; }
        .form-wrapper h3 { font-size: 1.8rem; color: var(--primary-blue); margin-bottom: 8px; }
        .form-subtitle { color: var(--text-muted); margin-bottom: 30px; font-size: 0.95rem; }

        .form-group { margin-bottom: 20px; }
        .form-group label { display: block; font-size: 0.8rem; font-weight: 700; margin-bottom: 6px; color: #4a5568; text-transform: uppercase; letter-spacing: 0.5px; }

        .form-control { width: 100%; padding: 12px 15px; border: 1px solid var(--border-color); border-radius: 6px; background: var(--input-bg); font-size: 0.95rem; transition: all 0.3s ease; }
        .form-control:focus { outline: none; border-color: var(--primary-blue); background: white; box-shadow: 0 0 0 3px rgba(0,74,153,0.1); }

        .form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 15px; }

        .btn { display: inline-block; padding: 12px 24px; border: none; border-radius: 6px; font-weight: 600; font-size: 0.9rem; cursor: pointer; transition: all 0.2s ease; text-align: center; }
        .btn-primary { background: var(--primary-blue); color: white; width: 100%; }
        .btn-primary:hover { background: var(--hover-blue); }
        .btn-danger { background: var(--danger); color: white; }
        .btn-danger:hover { background: #c82333; }
        .btn-sm { padding: 6px 12px; font-size: 0.8rem; }

        .dashboard-container { padding: 40px 20px; max-width: 1400px; margin: 0 auto; }
        .dashboard-header { background: white; padding: 25px 35px; border-radius: 8px; box-shadow: 0 2px 4px rgba(0,0,0,0.05); margin-bottom: 30px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 15px; border-left: 5px solid var(--primary-blue); }
        .dashboard-header h2 { color: var(--primary-blue); font-size: 1.6rem; }
        .status-badge { background: #e6f4ea; color: var(--accent-green); padding: 6px 14px; border-radius: 20px; font-weight: bold; font-size: 0.85rem; }

        .dashboard-grid { display: grid; grid-template-columns: 1fr 2fr; gap: 25px; }
        .profile-card { background: white; padding: 30px; border-radius: 8px; box-shadow: 0 2px 4px rgba(0,0,0,0.05); }
        .profile-card h3 { margin-top: 0; padding-bottom: 10px; border-bottom: 2px solid var(--light-bg); color: #333; }
        .profile-row { margin: 15px 0; }
        .profile-row strong { display: block; font-size: 0.75rem; text-transform: uppercase; color: #888; margin-bottom: 4px; }

        .analytics-card { background: white; padding: 30px; border-radius: 8px; box-shadow: 0 2px 4px rgba(0,0,0,0.05); }
        .analytics-card h3 { margin-top: 0; color: var(--primary-blue); }

        .readings-table { width: 100%; border-collapse: collapse; margin-top: 20px; }
        .readings-table th, .readings-table td { padding: 12px; text-align: left; border-bottom: 1px solid var(--border-color); }
        .readings-table th { background: var(--light-bg); font-weight: 600; }

        .empty-state { background: var(--light-bg); border-radius: 6px; padding: 40px; text-align: center; border: 1px dashed var(--border-color); color: #718096; margin-top: 20px; }

        .data-table { width: 100%; border-collapse: collapse; background: white; border-radius: 8px; overflow: hidden; box-shadow: 0 2px 4px rgba(0,0,0,0.05); }
        .data-table th, .data-table td { padding: 12px 15px; text-align: left; border-bottom: 1px solid var(--border-color); }
        .data-table th { background: var(--light-bg); font-weight: 600; }
        .data-table tr:hover { background: #f8f9fa; }

        .badge { display: inline-block; padding: 4px 10px; border-radius: 20px; font-size: 0.75rem; font-weight: 600; }
        .badge-admin { background: var(--primary-blue); color: white; }
        .badge-user  { background: #6c757d; color: white; }

        .action-links { display: flex; gap: 10px; }

        .contact-card { background: white; max-width: 600px; margin: 60px auto; padding: 40px; border-radius: 8px; box-shadow: 0 4px 15px rgba(0,0,0,0.05); border-top: 4px solid var(--primary-blue); }
        .contact-card hr { margin: 20px 0; border: 0; border-top: 1px solid var(--border-color); }

        .main-footer { background: #222; color: #999; padding: 40px 20px; text-align: center; font-size: 0.85rem; margin-top: auto; }
        .footer-link { color: white; text-decoration: none; font-weight: bold; display: inline-block; margin-top: 10px; }

        @media (max-width: 900px) {
            .two-column, .dashboard-grid { grid-template-columns: 1fr; }
            .info-panel { display: none; }
            .form-panel { padding: 40px 20px; }
        }
        @media (max-width: 600px) {
            .nav-bar { flex-direction: column; }
            .form-row { grid-template-columns: 1fr; gap: 0; }
            .dashboard-header { flex-direction: column; text-align: center; }
            .data-table { display: block; overflow-x: auto; }
        }
    </style>
</head>
<body>
    <header class="main-header">
        <h1>Smart Water Sub-metering System</h1>
        <p>Billing accordingly • Sustainable Resource Management</p>
    </header>

    <nav class="nav-bar">
        <div class="nav-links">
            <button class="nav-btn" onclick="showPage('home')">Home</button>
            <button class="nav-btn" onclick="showPage('contact')">Contact</button>
            <?php if (isset($_SESSION['user_id'])): ?>
                <button class="nav-btn" onclick="showPage('dashboard')">Dashboard</button>
                <button class="nav-btn" onclick="showPage('settings')">Settings</button>
                <?php if (isAdmin($conn)): ?>
                    <button class="nav-btn" onclick="showPage('manage_users')">Manage Users</button>
                <?php endif; ?>
            <?php endif; ?>
        </div>
        <div class="nav-links">
            <?php if (isset($_SESSION['user_id'])): ?>
                <a href="?action=logout" class="nav-btn nav-btn-danger">Logout</a>
            <?php else: ?>
                <button class="nav-btn" onclick="showPage('login')">Login</button>
                <button class="nav-btn" style="background: var(--primary-blue); color: white; border: none;" onclick="showPage('register')">Register</button>
            <?php endif; ?>
        </div>
    </nav>

    <?php if (!empty($message)): ?>
        <div class="alert alert-<?php echo $status; ?>">
            <?php echo htmlspecialchars($message); ?>
        </div>
    <?php endif; ?>

    <!-- HOME PAGE -->
    <section id="home" class="page-section">
        <div class="hero">
            <div class="container">
                <h2>Digital Precision in Water Management</h2>
                <p>Transition from manual estimates to digital accuracy. Our solution provides transparent, real-time data for modern property owners.</p>
                <?php if (isset($_SESSION['user_id'])): ?>
                    <button class="btn btn-primary" style="width: auto; padding: 12px 30px;" onclick="showPage('dashboard')">Go to Dashboard</button>
                <?php else: ?>
                    <button class="btn btn-primary" style="width: auto; padding: 12px 30px;" onclick="showPage('login')">Get Started</button>
                <?php endif; ?>
            </div>
        </div>
        <div class="features-grid container">
            <div class="feature-card">
                <h3>Live Analytics</h3>
                <p>Gain total transparency over consumption. Track peak hours and monitor flow with precision.</p>
            </div>
            <div class="feature-card">
                <h3>Automated Billing</h3>
                <p>Remove manual calculation errors. System generates invoices based on exact TZS per cubic meter.</p>
            </div>
            <div class="feature-card">
                <h3>Leak Detection</h3>
                <p>System alerts pinpoint continuous flow anomalies immediately to reduce volumetric water loss.</p>
            </div>
        </div>
    </section>

    <!-- CONTACT PAGE -->
    <section id="contact" class="page-section">
        <div class="contact-card">
            <h3 style="color: var(--primary-blue); margin-top:0;">Connect With Our Office</h3>
            <p>Have questions about setting up physical sub-meters at your multi-tenant residential or commercial property site?</p>
            <hr>
            <p><strong>Headquarters Office:</strong> Dar es Salaam, Tanzania</p>
            <p><strong>Mobile Direct line:</strong> +255 755 143803</p>
            <p><strong>Hours:</strong> Monday – Friday (8:00 AM – 5:00 PM EAT)</p>
            <p><strong>Email:</strong> support@smartwater.co.tz</p>
        </div>
    </section>

    <!-- LOGIN PAGE -->
    <?php if (!isset($_SESSION['user_id'])): ?>
    <section id="login" class="page-section">
        <div class="two-column">
            <div class="info-panel">
                <h2>Real-Time Infrastructure Monitoring</h2>
                <p>Log in to access your properties' dedicated sub-meter array dashboard.</p>
                <div class="info-card">
                    <h4>Automated TZS Calculation</h4>
                    <p>Invoices update against baseline localized tariff records instantly with zero manual oversight.</p>
                </div>
                <div class="info-card">
                    <h4>Leak Detection Isolation</h4>
                    <p>System alerts pinpoint continuous flow anomalies immediately to reduce volumetric water loss.</p>
                </div>
            </div>
            <div class="form-panel">
                <div class="form-wrapper">
                    <h3>Welcome Back</h3>
                    <p class="form-subtitle">Please fill in your credentials to access your tracking panel.</p>
                    <form action="" method="POST">
                        <input type="hidden" name="action_type" value="login">
                        <div class="form-group">
                            <label>Email Address</label>
                            <input type="email" name="email" class="form-control" placeholder="your@email.com" required>
                        </div>
                        <div class="form-group">
                            <label>Password</label>
                            <input type="password" name="password" class="form-control" placeholder="Enter password" required>
                        </div>
                        <button type="submit" class="btn btn-primary">Login</button>
                    </form>
                    <p class="form-subtitle" style="margin-top: 20px; text-align: center;">New to the network? <a href="#" onclick="showPage('register')">Register Now</a></p>
                </div>
            </div>
        </div>
    </section>
    <?php endif; ?>

    <!-- REGISTER PAGE -->
    <?php if (!isset($_SESSION['user_id'])): ?>
    <section id="register" class="page-section">
        <div class="two-column">
            <div class="info-panel">
                <h2>Join the Smart Utility Framework</h2>
                <p>Register your assigned physical sub-meter profile here to start tracking precise usage statistics.</p>
                <div class="info-card">
                    <h4>Direct Tenant Allocation</h4>
                    <p>Link unique Meter IDs directly to target units for clear billing transparency.</p>
                </div>
                <div class="info-card">
                    <h4>SMS Alert Integration</h4>
                    <p>Receive billing notifications and continuous usage warnings on your phone.</p>
                </div>
            </div>
            <div class="form-panel">
                <div class="form-wrapper">
                    <h3>Account Registration</h3>
                    <p class="form-subtitle">Link your consumer node to our centralized monitoring system.</p>
                    <form action="" method="POST">
                        <input type="hidden" name="action_type" value="register">
                        <div class="form-row">
                            <div class="form-group">
                                <label>First Name</label>
                                <input type="text" name="first_name" class="form-control" placeholder="First Name" required>
                            </div>
                            <div class="form-group">
                                <label>Last Name</label>
                                <input type="text" name="last_name" class="form-control" placeholder="Last Name" required>
                            </div>
                        </div>
                        <div class="form-group">
                            <label>Meter ID</label>
                            <input type="text" name="meter_id" class="form-control" placeholder="e.g., SM-12345" required>
                        </div>
                        <div class="form-group">
                            <label>Contact Number</label>
                            <input type="tel" name="contact_number" class="form-control" placeholder="+255XXXXXXXXX" required>
                        </div>
                        <div class="form-group">
                            <label>Email Address</label>
                            <input type="email" name="email" class="form-control" placeholder="your@email.com" required>
                        </div>
                        <div class="form-group">
                            <label>Password</label>
                            <input type="password" name="password" class="form-control" placeholder="Min. 6 characters" required>
                        </div>
                        <button type="submit" class="btn btn-primary">Create Account</button>
                    </form>
                    <p class="form-subtitle" style="margin-top: 20px; text-align: center;">Already have an account? <a href="#" onclick="showPage('login')">Return to Login</a></p>
                </div>
            </div>
        </div>
    </section>
    <?php endif; ?>

    <!-- DASHBOARD PAGE -->
    <?php if (isset($_SESSION['user_id'])): ?>
    <section id="dashboard" class="page-section">
        <div class="dashboard-container">
            <div class="dashboard-header">
                <div>
                    <h2>Consumer Management Dashboard</h2>
                    <span style="color: #666; font-size: 0.9rem;">
                        Logged in as: <strong><?php echo htmlspecialchars($_SESSION['first_name'] . ' ' . $_SESSION['last_name']); ?></strong>
                        &nbsp;|&nbsp;
                        Role: <strong><?php echo ucfirst($_SESSION['role'] ?? 'user'); ?></strong>
                    </span>
                </div>
                <div class="status-badge">Connected to Hardware</div>
            </div>

            <?php if (isAdmin($conn)): ?>
                <!-- Admin quick links -->
                <div style="background:#e8f4fd; border:1px solid #bee5eb; padding:15px 20px; border-radius:6px; margin-bottom:25px;">
                    <strong style="color:var(--primary-blue);">Admin Access:</strong>
                    You are logged in as Administrator.
                    <a href="#" onclick="showPage('manage_users')" style="margin-left:10px; font-weight:700;">→ Manage Users &amp; Readings</a>
                </div>
            <?php endif; ?>

            <div class="dashboard-grid">
                <div class="profile-card">
                    <h3>Profile Information</h3>
                    <div class="profile-row">
                        <strong>Full Name</strong>
                        <?php echo htmlspecialchars($_SESSION['first_name'] . ' ' . $_SESSION['last_name']); ?>
                    </div>
                    <div class="profile-row">
                        <strong>Email Address</strong>
                        <?php echo htmlspecialchars($_SESSION['email']); ?>
                    </div>
                    <div class="profile-row">
                        <strong>Account Type</strong>
                        <?php echo ($_SESSION['role'] ?? 'user') == 'admin' ? 'Administrator' : 'Standard User'; ?>
                    </div>
                </div>
                <div class="analytics-card">
                    <h3>Recent Consumption Readings</h3>
                    <?php if (!empty($user_readings)): ?>
                        <table class="readings-table">
                            <thead>
                                <tr>
                                    <th>Meter ID</th>
                                    <th>Reading (m³)</th>
                                    <th>Timestamp</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($user_readings as $reading): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($reading['meter_id']); ?></td>
                                    <td><?php echo number_format($reading['reading_value'], 2); ?></td>
                                    <td><?php echo date('d/m/Y H:i', strtotime($reading['captured_at'])); ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php else: ?>
                        <div class="empty-state">
                            <p>No readings available yet. Data will appear once IoT telemetry is received.</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </section>
    <?php endif; ?>

    <!-- SETTINGS PAGE -->
    <?php if (isset($_SESSION['user_id'])): ?>
    <section id="settings" class="page-section">
        <div class="dashboard-container">
            <div class="dashboard-header">
                <h2>Account Settings</h2>
            </div>
            <div class="dashboard-grid">
                <div class="profile-card">
                    <h3>Update Profile Information</h3>
                    <form action="" method="POST">
                        <input type="hidden" name="action_type" value="update_settings">
                        <div class="form-row">
                            <div class="form-group">
                                <label>First Name</label>
                                <input type="text" name="first_name" class="form-control" value="<?php echo htmlspecialchars($_SESSION['first_name']); ?>" required>
                            </div>
                            <div class="form-group">
                                <label>Last Name</label>
                                <input type="text" name="last_name" class="form-control" value="<?php echo htmlspecialchars($_SESSION['last_name']); ?>" required>
                            </div>
                        </div>
                        <div class="form-group">
                            <label>Contact Number</label>
                            <?php
                            $contact = '';
                            $contact_stmt = $conn->prepare("SELECT contact_number FROM users WHERE id = ?");
                            $contact_stmt->bind_param("i", $_SESSION['user_id']);
                            $contact_stmt->execute();
                            $contact_stmt->bind_result($contact);
                            $contact_stmt->fetch();
                            $contact_stmt->close();
                            ?>
                            <input type="tel" name="contact_number" class="form-control" value="<?php echo htmlspecialchars($contact ?? ''); ?>" required>
                        </div>
                        <div class="form-group">
                            <label>Email Address</label>
                            <input type="email" name="email" class="form-control" value="<?php echo htmlspecialchars($_SESSION['email']); ?>" required>
                        </div>
                        <button type="submit" class="btn btn-primary">Update Profile</button>
                    </form>
                </div>
                <div class="analytics-card">
                    <h3>Change Password</h3>
                    <form action="" method="POST">
                        <input type="hidden" name="action_type" value="update_password">
                        <div class="form-group">
                            <label>Current Password</label>
                            <input type="password" name="current_password" class="form-control" required>
                        </div>
                        <div class="form-group">
                            <label>New Password</label>
                            <input type="password" name="new_password" class="form-control" required>
                        </div>
                        <div class="form-group">
                            <label>Confirm New Password</label>
                            <input type="password" name="confirm_password" class="form-control" required>
                        </div>
                        <button type="submit" class="btn btn-primary">Update Password</button>
                    </form>
                </div>
            </div>
        </div>
    </section>
    <?php endif; ?>

    <!-- MANAGE USERS PAGE (Admin only) -->
    <?php if (isset($_SESSION['user_id']) && isAdmin($conn)): ?>
    <section id="manage_users" class="page-section">
        <div class="dashboard-container">
            <div class="dashboard-header">
                <h2>Manage Users</h2>
                <span class="status-badge">Administrator Access</span>
            </div>

            <div class="dashboard-grid" style="grid-template-columns: 1fr;">
                <div class="profile-card">
                    <h3>All Registered Users</h3>
                    <?php if (!empty($all_users)): ?>
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Name</th>
                                    <th>Email</th>
                                    <th>Meter ID</th>
                                    <th>Role</th>
                                    <th>Registered</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($all_users as $user): ?>
                                <tr>
                                    <td><?php echo $user['id']; ?></td>
                                    <td><?php echo htmlspecialchars($user['first_name'] . ' ' . $user['last_name']); ?></td>
                                    <td><?php echo htmlspecialchars($user['email']); ?></td>
                                    <td><?php echo htmlspecialchars($user['meter_id'] ?? '—'); ?></td>
                                    <td>
                                        <span class="badge <?php echo ($user['role'] ?? 'user') == 'admin' ? 'badge-admin' : 'badge-user'; ?>">
                                            <?php echo ucfirst($user['role'] ?? 'user'); ?>
                                        </span>
                                    </td>
                                    <td><?php echo date('d/m/Y', strtotime($user['created_at'])); ?></td>
                                    <td class="action-links">
                                        <?php if ($user['id'] != $_SESSION['user_id']): ?>
                                            <a href="?toggle_role=<?php echo $user['id']; ?>" class="btn btn-sm btn-primary" style="background: var(--info);">Toggle Role</a>
                                            <a href="?delete_user=<?php echo $user['id']; ?>" class="btn btn-sm btn-danger" onclick="return confirm('Are you sure you want to delete this user?')">Delete</a>
                                        <?php else: ?>
                                            <span style="color: #888;">Current User</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php else: ?>
                        <div class="empty-state">No users found.</div>
                    <?php endif; ?>
                </div>

                <div class="analytics-card">
                    <h3>Add Manual Reading (IoT Simulation)</h3>
                    <form action="" method="POST">
                        <input type="hidden" name="action_type" value="add_reading">
                        <div class="form-row">
                            <div class="form-group">
                                <label>Select Meter</label>
                                <select name="meter_id" class="form-control" required>
                                    <option value="">Choose a meter...</option>
                                    <?php foreach ($meters_list as $meter): ?>
                                        <option value="<?php echo htmlspecialchars($meter['meter_id']); ?>">
                                            <?php echo htmlspecialchars($meter['meter_id']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-group">
                                <label>Reading Value (m³)</label>
                                <input type="number" step="0.01" name="reading_value" class="form-control" placeholder="0.00" required>
                            </div>
                        </div>
                        <button type="submit" class="btn btn-primary">Submit Reading</button>
                    </form>
                </div>

                <div class="profile-card">
                    <h3>Recent System Readings</h3>
                    <?php if (!empty($recent_readings)): ?>
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Meter ID</th>
                                    <th>User</th>
                                    <th>Reading (m³)</th>
                                    <th>Timestamp</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($recent_readings as $reading): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($reading['meter_id']); ?></td>
                                    <td><?php echo htmlspecialchars($reading['first_name'] . ' ' . $reading['last_name']); ?></td>
                                    <td><?php echo number_format($reading['reading_value'], 2); ?></td>
                                    <td><?php echo date('d/m/Y H:i', strtotime($reading['captured_at'])); ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php else: ?>
                        <div class="empty-state">No readings recorded yet.</div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </section>
    <?php endif; ?>

    <footer class="main-footer">
        <p>&copy; <?php echo date('Y'); ?> Smart Water Sub-metering System. All Rights Reserved.</p>
        <a href="#" class="footer-link" onclick="showPage('contact')">Need Technical Support? Contact Us</a>
    </footer>

    <script>
        function showPage(pageId) {
            document.querySelectorAll('.page-section').forEach(s => s.classList.remove('active'));
            document.querySelectorAll('.nav-btn').forEach(b => b.classList.remove('active'));
            const target = document.getElementById(pageId);
            if (target) target.classList.add('active');
            window.location.hash = pageId;
        }

        document.addEventListener('DOMContentLoaded', function() {
            let initialPage = "<?php echo $redirect_page; ?>";
            if (window.location.hash) {
                const hashPage = window.location.hash.substring(1);
                if (document.getElementById(hashPage)) initialPage = hashPage;
            }
            showPage(initialPage);
        });

        window.addEventListener('hashchange', function() {
            const page = window.location.hash.substring(1);
            if (page && document.getElementById(page)) showPage(page);
        });
    </script>
</body>
</html>