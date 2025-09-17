<?php
// selecters.php
// Main canteen display page, handles all AJAX requests (auth, item management, cart add), and UI.

session_start(); // VERY IMPORTANT: Start the session at the top

// Enable error reporting for debugging (REMOVE OR DISABLE IN PRODUCTION)
ini_set('display_errors', 1);
error_reporting(E_ALL);

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

// Corrected file path to PHPMailer, assuming it's in a parent directory
require '../PHPMailer/src/PHPMailer.php';
require '../PHPMailer/src/SMTP.php';
require '../PHPMailer/src/Exception.php';

// =======================================================
// DATABASE CONNECTION CONFIGURATION
// =======================================================
// DATABASE CONNECTION CONFIGURATION
// =======================================================
$host = "localhost";
$user = "root";
$pass = "root";
$db = "canteen";
// Define specific usernames that, if signed up, will be designated as admins.
const INITIAL_ADMIN_USERNAMES = ['AdminSai', 'AdminRam', 'AdminSR'];

// Establish database connection
$conn = new mysqli($host, $user, $pass, $db);

// Check for connection errors
if ($conn->connect_error) {
    error_log("Database connection failed: " . $conn->connect_error);
    if (isset($_POST['action'])) {
        header('Content-Type: application/json');
        die(json_encode(["success" => false, "message" => "Server error: Could not connect to database. Please try again later."]));
    } else {
        die("<!DOCTYPE html><html lang='en'><head><meta charset='UTF-8'><meta name='viewport' content='width=device-width, initial-scale=1.0'><title>Service Unavailable</title><style>body{font-family: Arial, sans-serif; display: flex; justify-content: center; align-items: center; height: 100vh; margin: 0; background-color: #f0f0f0; color: #333;} .container{text-align: center; padding: 20px; border-radius: 8px; background-color: #fff; box-shadow: 0 2px 4px rgba(0,0,0,0.1);} h1{color: #dc3545;} p{font-size: 1.1em;}</style></head><body><div class='container'><h1>Service Temporarily Unavailable</h1><p>We are experiencing technical difficulties. Please check back soon.</p><p>Error: Database Connection Failed (Check database credentials and server status)</p></div></body></html>");
    }
}

// Function to determine if a username is one of the *designated initial* admins
function isDesignatedInitialAdmin($username) {
    return in_array($username, INITIAL_ADMIN_USERNAMES);
}

// Function to check if a user's ID exists in the 'admins' table
function isUserRecordedAsAdmin($conn, $userId) {
    $stmt = $conn->prepare("SELECT id FROM admins WHERE user_id = ?");
    if ($stmt === false) {
        error_log("isUserRecordedAsAdmin prepare failed: " . $conn->error);
        return false;
    }
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    $isRecorded = ($result->num_rows > 0);
    $stmt->close();
    return $isRecorded;
}

// Function to sync $_SESSION['cart'] from the database
function syncCartFromDatabase($conn, $user_id) {
    if ($user_id === null) {
        $_SESSION['cart'] = [];
        return;
    }

    $stmt = $conn->prepare("SELECT item_id, quantity FROM user_carts WHERE user_id = ?");
    if (!$stmt) {
        error_log("Failed to prepare syncCartFromDatabase in selecters.php: " . $conn->error);
        $_SESSION['cart'] = [];
        return;
    }
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $temp_cart = [];
    while ($row = $result->fetch_assoc()) {
        $temp_cart[$row['item_id']] = $row['quantity'];
    }
    $_SESSION['cart'] = $temp_cart;
    $stmt->close();
}

// Get current user_id from session for page load and initial cart sync
$current_user_id = $_SESSION['user_id'] ?? null;
$is_current_guest = $_SESSION['isGuest'] ?? false;

if ($is_current_guest && $current_user_id === null) {
    $_SESSION['user_id'] = 0; // Use 0 for guest user_id
    $current_user_id = 0;
}

if ($current_user_id !== null) {
    syncCartFromDatabase($conn, $current_user_id);
} else {
    $_SESSION['cart'] = [];
}

$is_admin_logged_in = isset($_SESSION['username']) && isDesignatedInitialAdmin($_SESSION['username']);

// =======================================================
// AJAX REQUEST HANDLING
// =======================================================
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['action'])) {
    header('Content-Type: application/json');

    $action = $_POST['action'];

    switch ($action) {
        case 'login':
            $uname = $_POST['uname'] ?? '';
            $psw = $_POST['psw'] ?? '';
            $stmt = $conn->prepare("SELECT id, username, email, password FROM users WHERE username=? OR email=?");
            if ($stmt === false) {
                echo json_encode(["success" => false, "message" => "Database error during login preparation."]);
                break;
            }
            $stmt->bind_param("ss", $uname, $uname);
            $stmt->execute();
            $result = $stmt->get_result();
            if ($result->num_rows > 0) {
                $row = $result->fetch_assoc();
                if (password_verify($psw, $row['password'])) {
                    $_SESSION['user_id'] = $row['id'];
                    $_SESSION['username'] = $row['username'];
                    $_SESSION['email'] = $row['email'];
                    $is_admin_for_display = isDesignatedInitialAdmin($row['username']);
                    $_SESSION['is_admin'] = $is_admin_for_display;
                    $_SESSION['isGuest'] = false;
                    syncCartFromDatabase($conn, $_SESSION['user_id']);
                    echo json_encode(["success" => true, "message" => "Login successful!", "username" => $row['username'], "email" => $row['email'], "is_admin" => $is_admin_for_display, "isGuest" => false]);
                } else {
                    echo json_encode(["success" => false, "message" => "Invalid username or password."]);
                }
            } else {
                echo json_encode(["success" => false, "message" => "User not found. Please sign up."]);
            }
            $stmt->close();
            break;

        case 'send_signup_otp':
            $email = filter_var($_POST['email'] ?? '', FILTER_SANITIZE_EMAIL);
            $username = filter_var($_POST['username'] ?? '', FILTER_SANITIZE_STRING);
            $phone = filter_var($_POST['phone'] ?? '', FILTER_SANITIZE_STRING);
            $password = $_POST['password'] ?? '';
            $confirmPassword = $_POST['confirmPassword'] ?? '';
            
            // Perform basic validation before sending OTP
            if ($password !== $confirmPassword) {
                echo json_encode(["success" => false, "message" => "Passwords do not match."]);
                exit();
            }
            if (!preg_match('/^[A-Z]/', $username)) {
                echo json_encode(["success" => false, "message" => "Username's first letter must be capital."]);
                exit();
            }
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                echo json_encode(["success" => false, "message" => "Invalid email format."]);
                exit();
            }
            if (!preg_match('/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[!@#$%^&*?])[A-Za-z\d!@#$%^&*?]{8,}$/', $password)) {
                echo json_encode(["success" => false, "message" => "Password must be at least 8 characters, include uppercase, lowercase, number, and a special character."]);
                exit();
            }

            // Check if username is already taken (email is intentionally not unique)
            $stmt_check_user = $conn->prepare("SELECT id FROM users WHERE username = ?");
            if ($stmt_check_user === false) {
                echo json_encode(["success" => false, "message" => "Database error during signup preparation (check username)."]);
                exit();
            }
            $stmt_check_user->bind_param("s", $username);
            $stmt_check_user->execute();
            $result_check_user = $stmt_check_user->get_result();
            if ($result_check_user->num_rows > 0) {
                echo json_encode(["success" => false, "message" => "Username is already taken. Please choose a different one."]);
                $stmt_check_user->close();
                exit();
            }
            $stmt_check_user->close();
            
            // Store signup data and generate OTP
            $otp = rand(100000, 999999);
            $_SESSION['otp'] = $otp;
            $_SESSION['otp_email'] = $email;
            $_SESSION['temp_signup_data'] = [
                'email' => $email,
                'username' => $username,
                'phone' => $phone,
                'password' => $password,
                'confirmPassword' => $confirmPassword
            ];

            // Send OTP via PHPMailer
            $mail = new PHPMailer(true);
            try {
                $mail->isSMTP();
                $mail->Host       = 'smtp.gmail.com';
                $mail->SMTPAuth   = true;
                $mail->Username   = 'aritakucanteen@gmail.com';
                $mail->Password   = 'drvctiwjzglhpcrb';
                $mail->SMTPSecure = 'tls';
                $mail->Port       = 587;
                $mail->setFrom('aritakucanteen@gmail.com', 'Canteen Account Verification');
                $mail->addAddress($email);
                $mail->Subject = 'Verify your account with this OTP';
                $mail->Body    = "Your OTP for account verification is: <b>$otp</b>. Please enter this code to complete your signup.";
                $mail->isHTML(true);

                $mail->send();
                echo json_encode(["success" => true, "message" => "OTP sent to your email. Please verify to complete signup."]);
            } catch (Exception $e) {
                echo json_encode(["success" => false, "message" => "Message could not be sent. Mailer Error: {$mail->ErrorInfo}"]);
            }
            
            break;

        case 'verify_signup_otp':
            $user_otp = $_POST['otp'] ?? '';
            $user_email = $_POST['email'] ?? '';
            
            // Check if OTP and email match
            if (isset($_SESSION['otp']) && $_SESSION['otp'] == $user_otp && $_SESSION['otp_email'] == $user_email) {
                
                // Get stored signup data
                $signupData = $_SESSION['temp_signup_data'] ?? null;
                
                if ($signupData === null) {
                    echo json_encode(["success" => false, "message" => "Signup data not found. Please try again."]);
                    break;
                }

                // Final database insertion
                $hashedPassword = password_hash($signupData['password'], PASSWORD_DEFAULT);
                $conn->begin_transaction();
                
                try {
                    $stmt = $conn->prepare("INSERT INTO users (email, username, phone, password) VALUES (?, ?, ?, ?)");
                    if ($stmt === false) {
                        throw new Exception("User registration prepare failed: " . $conn->error);
                    }
                    $stmt->bind_param("ssss", $signupData['email'], $signupData['username'], $signupData['phone'], $hashedPassword);
                    if (!$stmt->execute()) {
                        throw new Exception("User registration failed: " . $stmt->error);
                    }
                    $user_id = $stmt->insert_id;
                    $stmt->close();
                    
                    if (isDesignatedInitialAdmin($signupData['username'])) {
                        $stmt_admin = $conn->prepare("INSERT INTO admins (user_id, username, email, phone, password) VALUES (?, ?, ?, ?, ?)");
                        if ($stmt_admin === false) {
                            throw new Exception("Admin assignment prepare failed: " . $conn->error);
                        }
                        $stmt_admin->bind_param("issss", $user_id, $signupData['username'], $signupData['email'], $signupData['phone'], $hashedPassword);
                        if (!$stmt_admin->execute()) {
                             if ($conn->errno == 1062) {
                                 throw new Exception("Admin account '{$signupData['username']}' already exists (user_id already assigned admin role or duplicated username exists).");
                             } else {
                                 throw new Exception("Admin assignment failed: " . $stmt_admin->error);
                             }
                        }
                        $stmt_admin->close();
                    }
                    $conn->commit();
                    
                    // Clear temporary session data
                    unset($_SESSION['otp']);
                    unset($_SESSION['otp_email']);
                    unset($_SESSION['temp_signup_data']);

                    // =======================================================
                    // NEW FEATURE: Send account creation confirmation email
                    // =======================================================
                    try {
                        $mail = new PHPMailer(true);
                        $mail->isSMTP();
                        $mail->Host       = 'smtp.gmail.com';
                        $mail->SMTPAuth   = true;
                        $mail->Username   = 'aritakucanteen@gmail.com';
                        $mail->Password   = 'drvctiwjzglhpcrb';
                        $mail->SMTPSecure = 'tls';
                        $mail->Port       = 587;
                        $mail->setFrom('aritakucanteen@gmail.com', 'Aritaku Canteen');
                        $mail->addAddress($signupData['email']);
                        $mail->Subject = 'Welcome to Aritaku Canteen!';
                        $mail->Body    = "Dear {$signupData['username']},<br><br>Your account has been successfully created.<br>You can now log in and start ordering your favorite food.<br><br>Thank you for joining us!<br>The Aritaku Canteen Team";
                        $mail->isHTML(true);
                        $mail->send();
                    } catch (Exception $e) {
                        error_log("Confirmation email could not be sent. Mailer Error: {$mail->ErrorInfo}");
                    }
                    // =======================================================
                    
                    echo json_encode(["success" => true, "message" => "Account created successfully. You can now log in."]);

                } catch (Exception $e) {
                    $conn->rollback();
                    error_log("Signup transaction failed: " . $e->getMessage());
                    echo json_encode(["success" => false, "message" => "Registration failed: " . $e->getMessage()]);
                }
            } else {
                echo json_encode(["success" => false, "message" => "Invalid OTP. Please try again."]);
            }
            break;

        case 'add_item':
            if (!isset($_SESSION['username']) || !isDesignatedInitialAdmin($_SESSION['username'])) {
                echo json_encode(["success" => false, "message" => "Unauthorized: Only designated admins can add items."]);
                exit();
            }
            $name = filter_var($_POST['itemName'] ?? '', FILTER_SANITIZE_STRING);
            $price = filter_var($_POST['itemPrice'] ?? '', FILTER_VALIDATE_FLOAT);
            $time = filter_var($_POST['itemDeliveryTime'] ?? '', FILTER_VALIDATE_INT);
            $img = filter_var($_POST['itemImage'] ?? '', FILTER_SANITIZE_URL);
            $cat = filter_var($_POST['category'] ?? '', FILTER_SANITIZE_STRING);
            if (empty($name) || $price === false || $price < 0 || $time === false || $time < 0 || empty($img) || empty($cat) || strlen($name) > 255 || strlen($img) > 255 || strlen($cat) > 50) {
                echo json_encode(["success" => false, "message" => "All item fields are required and valid. Price must be a non-negative number, Time must be a non-negative integer. Check field lengths."]);
                exit();
            }
            $stmt_check_item = $conn->prepare("SELECT id FROM items WHERE name = ?");
            if ($stmt_check_item === false) {
                echo json_encode(["success" => false, "message" => "Database error during add item preparation (check item name)."]);
                exit();
            }
            $stmt_check_item->bind_param("s", $name);
            $stmt_check_item->execute();
            $result_check_item = $stmt_check_item->get_result();
            if ($result_check_item->num_rows > 0) {
                echo json_encode(["success" => false, "message" => "Item with this name already exists. Please choose a different one."]);
                $stmt_check_item->close();
                exit();
            }
            $stmt_check_item->close();
            $stmt = $conn->prepare("INSERT INTO items (name, price, delivery_time, image_url, category) VALUES (?, ?, ?, ?, ?)");
            if ($stmt === false) {
                echo json_encode(["success" => false, "message" => "Database error during add item preparation."]);
                break;
            }
            $stmt->bind_param("sdsss", $name, $price, $time, $img, $cat);
            if ($stmt->execute()) {
                echo json_encode(["success" => true, "message" => "Item added successfully!"]);
            } else {
                echo json_encode(["success" => false, "message" => "Failed to add item: " . $stmt->error]);
            }
            $stmt->close();
            break;

        case 'delete_item':
            if (!isset($_SESSION['username']) || !isDesignatedInitialAdmin($_SESSION['username'])) {
                echo json_encode(["success" => false, "message" => "Unauthorized: Only designated admins can delete items."]);
                exit();
            }
            $itemToDelete = filter_var($_POST['itemToDelete'] ?? '', FILTER_SANITIZE_STRING);
            if (empty($itemToDelete)) {
                echo json_encode(["success" => false, "message" => "Item name to delete is required."]);
                exit();
            }
            $item_id_to_delete = 0;
            $stmt_get_id = $conn->prepare("SELECT id FROM items WHERE name = ?");
            if ($stmt_get_id) {
                $stmt_get_id->bind_param("s", $itemToDelete);
                $stmt_get_id->execute();
                $res_id = $stmt_get_id->get_result()->fetch_assoc();
                if ($res_id) $item_id_to_delete = $res_id['id'];
                $stmt_get_id->close();
            }
            $stmt = $conn->prepare("DELETE FROM items WHERE name=?");
            if ($stmt === false) {
                echo json_encode(["success" => false, "message" => "Database error during delete item preparation."]);
                break;
            }
            $stmt->bind_param("s", $itemToDelete);
            if ($stmt->execute()) {
                if ($stmt->affected_rows > 0) {
                    if ($item_id_to_delete > 0) {
                        $stmt_delete_carts = $conn->prepare("DELETE FROM user_carts WHERE item_id = ?");
                        if ($stmt_delete_carts) {
                            $stmt_delete_carts->bind_param("i", $item_id_to_delete);
                            $stmt_delete_carts->execute();
                            $stmt_delete_carts->close();
                        }
                    }
                    echo json_encode(["success" => true, "message" => "Item deleted successfully!"]);
                } else {
                    echo json_encode(["success" => false, "message" => "Item not found."]);
                }
            } else {
                echo json_encode(["success" => false, "message" => "Failed to delete item: " . $stmt->error]);
            }
            $stmt->close();
            break;

        case 'fetch_items':
            $category = filter_var($_POST['category'] ?? 'all', FILTER_SANITIZE_STRING);
            $searchQuery = filter_var($_POST['searchQuery'] ?? '', FILTER_SANITIZE_STRING);
            $sql = "SELECT id, name, price, delivery_time, image_url, category, like_count FROM items WHERE 1=1";
            $params = [];
            $types = "";
            if ($category !== 'all' && !empty($category)) {
                $sql .= " AND category = ?";
                $params[] = $category;
                $types .= "s";
            }
            if (!empty($searchQuery)) {
                $sql .= " AND name LIKE ?";
                $params[] = '%' . $searchQuery . '%';
                $types .= "s";
            }
            $sql .= " ORDER BY name";
            $stmt = $conn->prepare($sql);
            if ($stmt === false) {
                echo json_encode(["success" => false, "message" => "Database error during fetch items preparation."]);
                break;
            }
            if (!empty($params)) {
                $stmt->bind_param($types, ...$params);
            }
            $stmt->execute();
            $result = $stmt->get_result();
            $items = [];
            while ($row = $result->fetch_assoc()) {
                $row['in_cart'] = isset($_SESSION['cart'][$row['id']]);
                $items[] = $row;
            }
            echo json_encode(["success" => true, "items" => $items]);
            $stmt->close();
            break;

        case 'check_login_status':
            echo json_encode([
                "isLoggedIn" => isset($_SESSION['username']),
                "username" => $_SESSION['username'] ?? null,
                "email" => $_SESSION['email'] ?? null,
                "is_admin" => isset($_SESSION['username']) ? isDesignatedInitialAdmin($_SESSION['username']) : false,
                "isGuest" => $_SESSION['isGuest'] ?? false
            ]);
            break;

        case 'logout':
            unset($_SESSION['cart']);
            session_unset();
            session_destroy();
            echo json_encode(["success" => true, "message" => "Logged out successfully."]);
            break;

        case 'guest_login':
            $_SESSION['user_id'] = 0;
            $_SESSION['username'] = "Guest";
            $_SESSION['email'] = "guest@example.com";
            $_SESSION['is_admin'] = false;
            $_SESSION['isGuest'] = true;

            syncCartFromDatabase($conn, $_SESSION['user_id']);

            echo json_encode(["success" => true, "message" => "Logged in as Guest!", "username" => "Guest", "email" => "guest@example.com", "is_admin" => false, "isGuest" => true]);
            break;

        default:
            echo json_encode(["success" => false, "message" => "Invalid action."]);
            break;
    }
    $conn->close();
    exit();
}

$is_admin_logged_in = isset($_SESSION['username']) && isDesignatedInitialAdmin($_SESSION['username']);
$current_user_id = $_SESSION['user_id'] ?? null;
$is_current_guest = $_SESSION['isGuest'] ?? false;

if ($is_current_guest && $current_user_id === null) {
    $_SESSION['user_id'] = 0;
    $current_user_id = 0;
}
if ($current_user_id !== null) {
    syncCartFromDatabase($conn, $current_user_id);
} else {
    $_SESSION['cart'] = [];
}
if ($conn && $conn->ping()) {
    $conn->close();
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Aritaku Canteen</title>
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml;utf8,%3Csvg%20xmlns%3D%22http%3A%2F%2Fwww.w3.org%2F2000%2Fsvg%22%20viewBox%3D%220%200%2024%2024%22%3E%3Cpath%20fill%3D%22%23f1600a%22%20d%3D%22M16.84%2C11.63A3%2C3%2C0%2C0%2C0%2C19%2C10.75l2.83-2.83a1%2C1%2C0%2C0%2C0%2C0-1.41%2C1%2C1%2C0%2C0%2C0-1.42%2C0L17.55%2C9.33a1%2C1%2C0%2C0%2C1-1.42%2C0h0L19.67%2C5.8a1%2C1%2C0%2C1%2C0-1.42-1.42L14.72%2C7.92a1%2C1%2C0%2C0%2C1%2C0-1.41l2.83-2.83a1%2C1%2C0%2C1%2C0-1.42-1.42L13.3%2C5.09a3%2C3%2C0%2C0%2C0%2C0%2C4.24h0L12%2C10.62%2C3.73%2C2.32l-.1-.06a.71.71%2C0%2C0%2C0-.17-.11l-.18-.07L3.16%2C2H3.09l-.2%2C0a.57.57%2C0%2C0%2C0-.18%2C0%2C.7.7%2C0%2C0%2C0-.17.09l-.16.1-.07%2C0-.06.1a1%2C1%2C0%2C0%2C0-.11.17%2C1.07%2C1.07%2C0%2C0%2C0-.07.19s0%2C.07%2C0%2C.11a11%2C11%2C0%2C0%2C0%2C3.11%2C9.34l2.64%2C2.63-5.41%2C5.4a1%2C1%2C0%2C0%2C0%2C0%2C1.42%2C1%2C1%2C0%2C0%2C0%2C.71.29%2C1%2C1%2C0%2C0%2C0%2C.71-.29L9.9%2C15.57h0l2.83-2.83h0l2-2A3%2C3%2C0%2C0%2C0%2C16.84%2C11.63ZM9.19%2C13.45%2C6.56%2C10.81A9.06%2C9.06%2C0%2C0%2C1%2C4%2C5.4L10.61%2C12Zm6.24.57A1%2C1%2C0%2C0%2C0%2C14%2C15.44l6.3%2C6.3A1%2C1%2C0%2C0%2C0%2C21%2C22a1%2C1%2C0%2C0%2C0%2C.71-.29%2C1%2C1%2C0%2C0%2C0%2C0-1.42Z%22%20class%3D%22color000000%20svgShape%22%2F%3E%3C%2Fsvg%3E">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    
    <style>
        body {
            background-color: rgba(255, 166, 0, 0.831);
            margin: 0;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            color: #333;
            line-height: 1.6;
            overflow-x: hidden;
        }

        .header {
            display: flex;
            align-items: center;
            padding: 10px 30px;
            background-color: #212121;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            z-index: 100;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.2);
            justify-content: space-between;
            transition: transform 0.3s ease-in-out;
            box-sizing: border-box;
        }

        .header.hide {
            transform: translateY(-100%);
        }
        
        .header.mobile-menu-open {
            /* This class will be added/removed by JS on mobile */
            transform: translateY(0);
        }

        .logo-container {
            display: flex;
            align-items: center;
        }

        #swiggyimg {
            width: 50px;
            height: 50px;
            border-radius: 50%;
            margin-right: 15px;
            object-fit: cover;
        }

        #h1title {
            font-style: normal;
            font-size: 24px;
            color: #FFFFFF;
            margin: 0;
            white-space: nowrap;
        }

        #h1title span {
            color: #FF5722;
        }

        /* Menu toggle button and its container */
        .menu-toggle-container {
            display: none; /* Hidden by default on desktop */
            position: fixed;
            top: 15px;
            right: 15px;
            z-index: 1001; /* Above the header */
            background-color: #212121;
            padding: 5px 10px;
            border-radius: 8px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.2);
            transition: opacity 0.3s ease-in-out;
            border: 1px solid #FF5722;
        }
        
        .menu-toggle {
            background: none;
            color: #FF5722;
            border: none;
            font-size: 24px;
            cursor: pointer;
            padding: 0;
        }
        
        .menu-toggle:hover {
            color: #fff;
        }
        
        /* The main navigation section */
        .nav-container {
            display: flex;
            flex-grow: 1;
            align-items: center;
            justify-content: flex-end;
        }

        .header ul {
            display: flex;
            align-items: center;
            list-style: none;
            margin: 0;
            padding: 0;
            flex-grow: 1;
            justify-content: flex-start;
            margin-left: 20px;
        }

        .header ul li {
            margin: 0 12px;
            background-color: #FFFFFF;
            border-radius: 25px;
            padding: 8px 15px;
            font-size: 16px;
            transition: all 0.3s ease;
            box-shadow: 0 2px 5px rgba(0, 0, 0, 0.1);
        }

        .header ul li:hover {
            background-color: #FF5722;
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.2);
            border: none;
        }

        .header ul li a {
            font-weight: bold;
            text-decoration: none;
            color: #333;
        }

        .header ul li a:hover {
            color: #FFFFFF;
            text-shadow: none;
        }

        .header ul li i {
            margin-right: 8px;
            color: #FF5722;
            transition: color 0.3s ease;
        }

        .header ul li:hover i {
            color: #FFFFFF;
        }

        .search-bar {
            display: flex;
            align-items: center;
            margin-left: auto;
            padding-right: 20px;
        }

        .search-bar input {
            padding: 10px 20px;
            font-size: 15px;
            border-radius: 25px;
            border: 1px solid #ddd;
            outline: none;
            width: 200px;
            box-shadow: inset 0 1px 3px rgba(0, 0, 0, 0.1);
            transition: border-color 0.3s ease, box-shadow 0.3s ease;
        }

        .search-bar input:focus {
            border-color: #FF5722;
            box-shadow: 0 0 8px rgba(255, 87, 34, 0.3);
        }

        .login-button {
            font-size: 17px;
            background-color: #4CAF50;
            border-radius: 25px;
            padding: 10px 20px;
            color: white;
            border: none;
            cursor: pointer;
            display: flex;
            align-items: center;
            margin-left: 20px;
            transition: all 0.3s ease;
            white-space: nowrap;
        }

        .login-button i {
            color: white;
            margin-right: 8px;
        }

        .login-button:hover {
            background-color: #45a049;
            box-shadow: 0 4px 10px rgba(0, 0, 0, 0.2);
            transform: translateY(-1px);
        }

        .profile-button-container {
            position: relative;
            margin-left: 20px;
            display: flex;
            align-items: center;
            height: 45px;
        }

        /* --- UPDATED PROFILE BUTTON SIZE START --- */
        .profile-button {
            width: 50px; /* Increased size */
            height: 50px; /* Increased size */
            border-radius: 50%;
            background: linear-gradient(45deg, #FF5722, #FFC107, #4CAF50, #03A9F4);
            display: flex;
            justify-content: center;
            align-items: center;
            color: white;
            font-weight: bold;
            font-size: 28px; /* Increased font size */
            cursor: pointer;
            border: 2px solid #FFF;
            box-shadow: 0 2px 5px rgba(0, 0, 0, 0.2);
            transition: all 0.2s ease;
            position: relative;
            text-decoration: none;
        }
        /* --- UPDATED PROFILE BUTTON SIZE END --- */
        
        .profile-button .tooltip-text {
            visibility: hidden;
            min-width: 180px;
            width: max-content;
            max-width: 300px;
            text-align: left;
            background-color: #333;
            color: #fff;
            border-radius: 6px;
            padding: 10px;
            position: absolute;
            z-index: 1;
            top: 125%;
            left: 50%;
            transform: translateX(-50%);
            opacity: 0;
            transition: opacity 0.3s, visibility 0.3s;
            white-space: normal;
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.3);
        }

        /* --- UPDATED TOOLTIP TEXT FONT SIZE START --- */
        .profile-button .tooltip-text p {
            margin: 0;
            padding: 2px 0;
            font-size: 0.6em;
            text-align:center;
        }

        .profile-button .tooltip-text strong {
            display: block;
            font-size: 0.9em;
            margin-bottom: 5px;
        }
        /* --- UPDATED TOOLTIP TEXT FONT SIZE END --- */

        .tooltip-logout-btn {
            background-color: #dc3545;
            color: white;
            border: none;
            padding: 6px 10px;
            border-radius: 20px;
            cursor: pointer;
            margin-top: 10px;
            width: 100%;
            font-size: 0.7em;
            transition: background-color 0.2s ease;
        }

        .tooltip-logout-btn:hover {
            background-color: #c82333;
        }

        .profile-button:hover .tooltip-text {
            visibility: visible;
            opacity: 1;
        }

        .password-container {
            position: relative;
            width: 100%;
            margin: 10px 0;
            display: inline-block;
        }

        .password-container input[type="password"],
        .password-container input[type="text"] {
            padding-right: 40px;
            width: calc(100% - 30px);
        }

        .password-container .toggle-password {
            position: absolute;
            right: 10px;
            top: 50%;
            transform: translateY(-50%);
            cursor: pointer;
            color: #757575;
            font-size: 18px;
            margin-right: 20px;
            transition: color 0.2s ease;
        }

        .password-container .toggle-password:hover {
            color: #333;
        }


        .help {
            color: #FFFFFF;
            text-decoration: none;
            margin-left: 30px;
            margin-right: 5px;
            display: flex;
            align-items: center;
            font-size: 18px;
            transition: color 0.3s ease;
        }

        .help:hover {
            color: #FF5722;
        }

        .marquee-container {
            margin-top: 100px;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 10px 0;
            border-radius: 0px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
            width: 100%;
            margin-bottom: 20px;
        }

        marquee {
            font-size: 15px;
            color: #f84109ff;
            font-weight: bold;
        }

        .topimg {
            width: 70%;
            height: 450px;
            display: flex;
            margin-left: auto;
            margin-right: auto;
            align-content: center;
            align-items: center;
            justify-content: center;
            gap: 10px;
            margin-bottom: -90px;
            margin-top: -90px;
        }

        #img11{
            width: 10%;
            height: 60%;
            filter:contrast(100%);
            object-fit: cover;
            border-radius: 24px;
            transition: all ease-in-out 0.5s;
        }
        #img11.hover-effect {
            width: 70%;
            height: 60%;
            object-fit: cover;
            border: 2px solid rgb(133, 128, 128);
            transition: all ease-in-out 0.5s;
        }

        #list, #h1sug {
            color: #FF5722;
            font-size: 32px;
            margin-left: 40px;
            margin-top: 40px;
            border-bottom: 3px solid #FF5722;
            display: inline-block;
            padding-bottom: 5px;
            text-transform: uppercase;
            letter-spacing: 1px;
        }

        .items-container {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 25px;
            background-color: #FFFFFF;
            margin: 20px 40px;
            padding: 30px;
            border-radius: 15px;
            box-shadow: 0 6px 20px rgba(0, 0, 0, 0.1);
        }

        .items-container a {
            text-align: center;
            text-decoration: none;
            color: #333;
            font-size: 20px;
            background-color: #F8F8F8;
            padding: 20px;
            border-radius: 10px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);
            transition: all 0.3s ease;
        }

        .items-container a:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 16px rgba(0, 0, 0, 0.15);
            color: #FF5722;
        }

        .items-container img {
            width: 180px;
            height: 180px;
            border-radius: 50%;
            object-fit: cover;
            margin-bottom: 15px;
            border: 3px solid #FF5722;
            transition: transform 0.3s ease;
        }

        .items-container a:hover img {
            transform: scale(1.05);
        }

        .items-container p {
            font-weight: bold;
            font-size: 1.1em;
            margin-top: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .items-container p i {
            margin-left: 10px;
            color: #FF5722;
        }

        .items-containers1 {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
            gap: 25px;
            margin: 20px 40px;
            background-color: #FFFFFF;
            padding: 30px;
            border-radius: 15px;
            box-shadow: 0 6px 20px rgba(0, 0, 0, 0.1);
        }

        .items-containers1 .suggest {
            position: relative;
        }

        .items-containers1 .suggest .add-to-cart-btn.disabled-cart-btn {
            background-color: #6c757d !important;
            cursor: not-allowed;
        }

        .add-to-cart-btn.disabled-not-logged-in {
            background-color: #f0ad4e !important;
            cursor: not-allowed;
        }

        .items-containers1 .suggest:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 16px rgba(0, 0, 0, 0.15);
        }

        .items-containers1 .suggest a {
            text-decoration: none;
            color: #333;
            display: flex;
            flex-direction: column;
            align-items: center;
            width: 100%;
        }

        .items-containers1 .suggest img {
            width: 100%;
            max-width: 250px;
            height: 180px;
            border-radius: 8px;
            object-fit: cover;
            margin-bottom: 15px;
            filter: none;
            transition: transform 0.3s ease;
        }

        .items-containers1 .suggest:hover img {
            transform: scale(1.03);
            filter: none;
        }

        .items-containers1 .divi {
            width: 100%;
            padding: 0 10px;
            box-sizing: border-box;
            margin-left: 0;
        }

        .items-containers1 .divi strong {
            font-size: 1.2em;
            color: #FF5722;
            margin-bottom: 5px;
            display: block;
        }

        .items-containers1 .details {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-top: 8px;
            margin-bottom: 5px;
            width: 100%;
        }

        .items-containers1 .rating {
            color: #4CAF50;
            font-size: 0.95em;
            display: flex;
            align-items: center;
            margin-right: 0;
        }

        .items-containers1 .rating i {
            color: #FFC107;
            margin-right: 5px;
        }

        .items-containers1 .price {
            font-weight: bold;
            color: #FF5722;
            font-size: 1.1em;
        }

        .items-containers1 .delivery-time {
            font-size: 0.9em;
            color: #616161;
            margin-top: 5px;
            display: block;
        }

        .items-containers1 .category {
            font-size: 0.75em;
            color: #757575;
            margin-top: 5px;
            display: block;
        }

        .add-item-form {
            background: linear-gradient(135deg, #1565C0, #42A5F5);
            border: 5px solid #212121;
            border-radius: 15px;
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.3);
            padding: 30px;
            width: 450px;
            max-width: 90%;
            margin: 50px auto;
            display: flex;
            flex-direction: column;
            gap: 15px;
        }

        .add-item-form h2 {
            color: #FFFFFF;
            font-size: 30px;
            margin-bottom: 20px;
            text-align: center;
            text-shadow: 1px 1px 3px rgba(0, 0, 0, 0.3);
        }

        .add-item-form input[type="text"],
        .add-item-form select {
            width: 100%;
            padding: 12px 15px;
            border: 1px solid #B0BEC5;
            border-radius: 8px;
            font-size: 16px;
            background-color: #ECEFF1;
            color: #263238;
            box-sizing: border-box;
            transition: all 0.3s ease;
        }

        .add-item-form input[type="text"]:focus,
        .add-item-form select:focus {
            border-color: #FF5722;
            box-shadow: 0 0 0 3px rgba(255, 87, 34, 0.2);
            background-color: #FFFFFF;
            outline: none;
        }

        .add-item-form button {
            background-color: #FF5722;
            color: white;
            border: none;
            border-radius: 8px;
            padding: 12px 20px;
            font-size: 18px;
            cursor: pointer;
            width: 100%;
            transition: background-color 0.3s ease, transform 0.2s ease;
        }

        .add-item-form button:hover {
            background-color: #E64A19;
            transform: translateY(-2px);
            box-shadow: 0 4px 10px rgba(0, 0, 0, 0.2);
        }

        .delete-item-form {
            border: 1px solid #D32F2F;
            background-color: #FFEBEE;
            border-radius: 10px;
            padding: 20px;
            margin-top: 20px;
            display: flex;
            flex-direction: column;
            gap: 10px;
        }

        .delete-item-form h3 {
            color: #D32F2F;
            font-size: 18px;
            margin-bottom: 15px;
        }

        .delete-item-form input[type="text"] {
            width: 100%;
            padding: 10px 15px;
            border: 1px solid #EF9A9A;
            border-radius: 8px;
            font-size: 16px;
            box-sizing: border-box;
            background-color: #fff;
            color: #333;
        }

        .delete-item-form button {
            background-color: #D32F2F;
            color: white;
            border: none;
            border-radius: 8px;
            padding: 10px 15px;
            font-size: 16px;
            cursor: pointer;
            transition: background-color 0.3s ease, transform 0.2s ease;
            width: 100%;
        }

        .delete-item-form button:hover {
            background-color: #C62828;
            transform: translateY(-2px);
        }

        .modal {
            display: none;
            position: fixed;
            z-index: 10000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            overflow: auto;
            background-color: rgba(0, 0, 0, 0.7);
            padding-top: 60px;
        }

        .modal-content {
            background-color: #F8F8F8;
            margin: 5% auto;
            padding: 30px;
            border: 1px solid #888;
            width: 90%;
            max-width: 450px;
            border-radius: 12px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.3);
            text-align: center;
            position: relative;
        }

        .modal-content h2 {
            color: #FF5722;
            margin-top: 0;
            margin-bottom: 25px;
            font-size: 28px;
        }

        .modal input[type="text"],
        .modal input[type="password"],
        .modal input[type="email"],
        .modal input[type="tel"] {
            width: calc(100% - 30px);
            padding: 12px 15px;
            margin: 10px 0;
            border: 1px solid #B0BEC5;
            border-radius: 8px;
            box-sizing: border-box;
            font-size: 16px;
            transition: border-color 0.3s ease, box-shadow 0.3s ease;
        }

        .modal input:focus {
            border-color: #FF5722;
            box-shadow: 0 0 0 3px rgba(255, 87, 34, 0.2);
            outline: none;
        }

        .modal button {
            background-color: #4CAF50;
            color: white;
            border: none;
            border-radius: 8px;
            padding: 12px 20px;
            font-size: 18px;
            cursor: pointer;
            width: 100%;
            transition: background-color 0.3s ease, transform 0.2s ease;
        }

        .modal button:hover {
            background-color: #45a049;
            transform: translateY(-2px);
        }

        .modal #goToSignIn,
        .modal #signUpGuest {
            background-color: #03A9F4;
            margin-top: 10px;
        }

        .modal #goToSignIn:hover,
        .modal #signUpGuest:hover {
            background-color: #0288D1;
        }
        
        .notification {
            display: none;
            position: fixed;
            top: 100px;
            left: 50%;
            transform: translateX(-50%);
            background: #28a745;
            color: white;
            padding: 18px 30px;
            border-radius: 10px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.2);
            z-index: 99999;
            font-size: 20px;
            text-align: center;
            opacity: 0;
            animation: fadeInOut 3.5s forwards;
        }

        @keyframes fadeInOut {
            0% { opacity: 0; transform: translateX(-50%) translateY(-20px); }
            10% { opacity: 1; transform: translateX(-50%) translateY(0); }
            90% { opacity: 1; transform: translateX(-50%) translateY(0); }
            100% { opacity: 0; transform: translateX(-50%) translateY(-20px); }
        }

        /* Responsive Styles for mobile */
        @media (max-width: 992px) {
            .header {
                flex-wrap: wrap;
                justify-content: space-between;
                padding: 10px 20px;
            }

            .logo-container {
                flex-grow: 1;
            }

            .nav-container {
                display: none; /* Hide the menu by default on mobile */
                flex-direction: column;
                position: absolute;
                top: 100%;
                left: 0;
                width: 100%;
                background-color: #212121;
                box-shadow: 0 4px 12px rgba(0, 0, 0, 0.2);
                padding: 10px 20px;
            }

            .header.mobile-menu-open .nav-container {
                display: flex; /* Show the menu when the class is active */
            }

            .header ul {
                flex-direction: column;
                align-items: stretch;
                width: 100%;
                margin: 0;
                padding: 0; /* Remove default list padding */
            }

            .header ul li {
                margin: 5px 0;
                list-style-type: none; /* Remove bullet points */
                background-color: transparent; /* Changed to transparent, let the anchor tag handle the background */
            }
            
            /* --- CORRECTED MOBILE MENU BUTTON STYLES START --- */
            .header ul li a {
                display: flex; /* Use flexbox for alignment */
                align-items: center; /* Vertically center content */
                justify-content: center; /* Horizontally center content */
                width: 90%;
                margin: auto; /* Center the button in the list item */
                padding: 12px 15px;
                background-color: #FFFFFF;
                border-radius: 25px;
                font-weight: bold;
                text-decoration: none;
                color: #333;
                box-shadow: 0 2px 5px rgba(0, 0, 0, 0.1);
            }
            
            .header ul li a i {
                margin-right: 8px; /* Small margin to separate icon and text */
                color: #FF5722;
            }
            
            .header ul li a:hover {
                background-color: #FF5722;
                color: #FFFFFF;
            }
            .header ul li a:hover i {
                color: #FFFFFF;
            }
            /* --- CORRECTED MOBILE MENU BUTTON STYLES END --- */

            .search-bar, .profile-button-container, .help {
                width: 100%;
                margin: 10px 0;
                justify-content: center;
            }

            .menu-toggle-container {
                display: block; /* Show the toggle button on mobile */
            }
        }
    </style>
</head>
<body>
    <header class="header">
        <div class="logo-container">
            <a href="selecters.php"><img id="swiggyimg" src="data:image/svg+xml;utf8,%3Csvg%20xmlns%3D%22http%3A%2F%2Fwww.w3.org%2F2000%2Fsvg%22%20viewBox%3D%220%200%2024%2024%22%3E%3Cpath%20fill%3D%22%23f1600a%22%20d%3D%22M16.84%2C11.63A3%2C3%2C0%2C0%2C0%2C19%2C10.75l2.83-2.83a1%2C1%2C0%2C0%2C0%2C0-1.41%2C1%2C1%2C0%2C0%2C0-1.42%2C0L17.55%2C9.33a1%2C1%2C0%2C0%2C1-1.42%2C0h0L19.67%2C5.8a1%2C1%2C0%2C1%2C0-1.42-1.42L14.72%2C7.92a1%2C1%2C0%2C0%2C1%2C0-1.41l2.83-2.83a1%2C1%2C0%2C1%2C0-1.42-1.42L13.3%2C5.09a3%2C3%2C0%2C0%2C0%2C0%2C4.24h0L12%2C10.62%2C3.73%2C2.32l-.1-.06a.71.71%2C0%2C0%2C0-.17-.11l-.18-.07L3.16%2C2H3.09l-.2%2C0a.57.57%2C0%2C0%2C0-.18%2C0%2C.7.7%2C0%2C0%2C0-.17.09l-.16.1-.07%2C0-.06.1a1%2C1%2C0%2C0%2C0-.11.17%2C1.07%2C1.07%2C0%2C0%2C0-.07.19s0%2C.07%2C0%2C.11a11%2C11%2C0%2C0%2C0%2C3.11%2C9.34l2.64%2C2.63-5.41%2C5.4a1%2C1%2C0%2C0%2C0%2C0%2C1.42%2C1%2C1%2C0%2C0%2C0%2C.71.29%2C1%2C1%2C0%2C0%2C0%2C.71-.29L9.9%2C15.57h0l2.83-2.83h0l2-2A3%2C3%2C0%2C0%2C0%2C16.84%2C11.63ZM9.19%2C13.45%2C6.56%2C10.81A9.06%2C9.06%2C0%2C0%2C1%2C4%2C5.4L10.61%2C12Zm6.24.57A1%2C1%2C0%2C0%2C0%2C14%2C15.44l6.3%2C6.3A1%2C1%2C0%2C0%2C0%2C21%2C22a1%2C1%2C0%2C0%2C0%2C.71-.29%2C1%2C1%2C0%2C0%2C0%2C0-1.42Z%22%20class%3D%22color000000%20svgShape%22%2F%3E%3C%2Fsvg%3E"></a>
            <h1 id="h1title">Aritaku<br><span> CANTEEN</span></h1>
        </div>
        
        <div class="nav-container">
            <ul id="main-nav-ul">
                <li><a href="prices.php"><i class="fa-sharp fa-solid fa-money-check-dollar"></i>PRICE</a></li>
                <li><a href="feedback.php"><i class="fa-sharp fa-solid fa-star"></i>FEEDBACK</a></li>
                <li><a href="about.php"><i class="fa-solid fa-circle-info"></i>ABOUT</a></li>
                <li><a href="cart.php"><i class="fa-sharp fa-solid fa-cart-shopping"></i>CART</a></li>
            </ul>
            <div class="search-bar">
                <input type="text" id="text" placeholder="Search items">
            </div>
            <div id="dynamicLoginButtonContainer" class="profile-button-container">
                <button id="loginBtn" class="login-button"><i class="fa-sharp fa-solid fa-user"></i>Log In</button>
            </div>
            <a class="help" href="help.php">Help<i id="i1" class="fa-solid fa-question"></i></a>
        </div>
    </header>

    <div class="menu-toggle-container">
        <button id="menu-toggle" class="menu-toggle">
            <i class="fas fa-bars"></i>
        </button>
    </div>

    <div class="marquee-container">
        <marquee width="90%" direction="left" height="20px">
            🍔 Welcome to <span>Aritaku Canteen!</span> Your favorite meals are just a click away! 🚀 Enjoy delicious food delivered to you in minutes!
        </marquee>
    </div>

    <div id="loginModal" class="modal">
        <div class="modal-content">
            <h2>Login Form</h2>
            <form id="loginForm">
                <input type="text" placeholder="Enter Username or Email" name="uname" required>
                <div class="password-container">
                    <input type="password" placeholder="Enter Password" name="psw" required>
                    <i class="toggle-password fa-solid fa-eye-slash"></i>
                </div>
                <a class="for-get" href="password/forgot_password.php">Forgot password?</a>
                <button type="submit">Login</button>
                <button type="button" id="goToSignIn">Create Account</button>
                <button type="button" id="signUpGuest">Continue with Guest</button>
            </form>
        </div>
    </div>

    <div id="signInModal" class="modal">
        <div class="modal-content">
            <h2>Sign Up Form</h2>
            <form id="signInForm">
                <input type="email" placeholder="Email" name="email" required>
                <input type="text" placeholder="Username (First letter must be Capital)" name="username" required>
                <input type="tel" placeholder="Phone Number" name="phone" required>
                <div class="password-container">
                    <input type="password" placeholder="Create Password (Min 8 chars, incl. A-Z, a-z, 0-9, !@#$%^&*?)" name="password" required>
                    <i class="toggle-password fa-solid fa-eye-slash"></i>
                </div>
                <div class="password-container">
                    <input type="password" placeholder="Confirm Password" name="confirmPassword" required>
                    <i class="toggle-password fa-solid fa-eye-slash"></i>
                </div>
                <button type="submit">Sign Up</button>
            </form>
        </div>
    </div>
    
    <div id="otpVerificationModal" class="modal">
        <div class="modal-content">
            <h2>Verify Your Account</h2>
            <p>An OTP has been sent to your email. Enter it below to complete signup.</p>
            <form id="otpVerificationForm">
                <input type="hidden" name="email" id="otpSignupEmailInput">
                <input type="text" name="otp" id="signupOtpInput" placeholder="Enter the 6-digit OTP" required>
                <button type="submit">Verify OTP</button>
            </form>
            <button id="resendSignupOtpBtn" style="margin-top: 10px;">Resend OTP</button>
        </div>
    </div>

    <div id="notification" class="notification">
        <p>You are successfully logged in!</p>
    </div>

    <div class="topimg">
        <img id="img11" src="https://tse1.mm.bing.net/th?id=OIP.a_2KQxjytt3-LGh5KcQwbgHaDq&pid=Api&P=0&h=180" alt="Food Image 1">
        <img id="img11" src="https://tse1.mm.bing.net/th?id=OIP.vy6EgOSG4cGaAKCNZCwcyAHaEc&pid=Api&P=0&h=180" alt="Food Image 2">
        <img id="img11" src="https://tse2.mm.bing.net/th?id=OIP.sLN12lPogfD9_QuYwmCV5AHaEm&pid=Api&P=0&h=180" alt="Food Image 3">
        <img id="img11" src="https://tse1.mm.bing.net/th?id=OIP.LJSWuEOsUS99hRudvhKA9QHaEU&pid=Api&P=0&h=180" alt="Food Image 4">
        <img id="img11" src="https://tse1.mm.bing.net/th?id=OIP.CA-63Nz_LsD_qVHw7VHCMwHaE7&pid=Api&P=0&h=180" alt="Food Image 5">
        <img id="img11" src="https://tse2.mm.bing.net/th?id=OIP.AQKJOhCV1mZx84niHI_SnwHaD4&pid=Api&P=0&h=180" alt="Food Image 6">
        <img id="img11" src="https://tse2.mm.bing.net/th?id=OIP.HozTQyBJ2_QL2lP0LCC1TwHaEF&pid=Api&P=0&h=180" alt="Food Image 7">
        <img id="img11" src="https://tse4.mm.bing.net/th?id=OIP.k2BBiVH5EIUJgZIWVlPC8wHaE8&pid=Api&P=0&h=180" alt="Food Image 8">
    </div>

    <h1 id="list">Categories:</h1>
    <div class="items-container">
        <a href="javascript:void(0);" data-category="bakery">
            <img src="https://tse1.mm.bing.net/th?id=OIP.MBum2nlNKS6QUfmEAm9tXgHaE7&pid=Api&P=0&h=180" alt="BAKERY-ITEMS">
            <p>BAKERY-ITEMS <i class="fa-sharp fa-solid fa-cake-candles"></i></p>
        </a>
        <a href="javascript:void(0);" data-category="veg">
            <img src="https://tse1.mm.bing.net/th?id=OIP.aE3mmRnS1fF1W3nbpLNABwHaHa&pid=Api&rs=1&c=1&qlt=95&w=105&h=105" alt="VEG-FOODS">
            <p>VEG-ITEMS <i class="fa-sharp fa-solid fa-leaf"></i></p>
        </a>
        <a href="javascript:void(0);" data-category="nonveg">
            <img src="https://tse1.mm.bing.net/th?id=OIP.kWTjKTUdRR2kzPfc3aDl5QHaGf&pid=Api&P=0&h=180" alt="NON-VEG-FOODS">
            <p>NON-VEG-ITEMS <i class="fa-sharp fa-solid fa-drumstick-bite"></i></p>
        </a>
        <a href="javascript:void(0);" data-category="juice">
            <img src="https://tse1.mm.bing.net/th?id=OIP.kXGo8Cmpo_uDYFu4lUZcTgHaE8&pid=Api&rs=1&c=1&qlt=95&w=177&h=118" alt="JUICE-ITEMS">
            <p>JUICE-ITEMS <i class="fa-sharp fa-solid fa-wine-glass"></i></p>
        </a>
    </div>

    <h1 id="h1sug">Suggestions:</h1>
    <div id="suggestionsContainer" class="items-containers1"></div>

    <?php if ($is_admin_logged_in): ?>
    <div class="add-item-form" id="adminManagementBox">
        <h2>Manage Canteen Items (Admin)</h2>
        <input type="text" id="itemName" placeholder="Item Name" required>
        <input type="text" id="itemPrice" placeholder="Item Price (₹)" required>
        <input type="text" id="itemDeliveryTime" placeholder="Delivery Time (mins)" required>
        <input type="text" id="itemImage" placeholder="Image URL" required>
        <select id="select1">
            <option value="">Select Category</option>
            <option value="bakery">Bakery</option>
            <option value="veg">Veg Food</option>
            <option value="nonveg">Non-Veg Food</option>
            <option value="juice">Juice</option>
        </select>
        <button id="addItemBtn">Add Item</button>
        <div class="delete-item-form">
            <h3>Delete Item</h3>
            <input type="text" id="itemToDelete" placeholder="Enter Item Name to Delete" required>
            <button id="deleteItemBtn">Delete Item</button>
        </div>
    </div>
    <?php endif; ?>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const loginModal = document.getElementById("loginModal");
    const signInModal = document.getElementById("signInModal");
    const otpVerificationModal = document.getElementById("otpVerificationModal");
    const dynamicLoginButtonContainer = document.getElementById("dynamicLoginButtonContainer");
    const loginForm = document.getElementById("loginForm");
    const signInForm = document.getElementById("signInForm");
    const otpVerificationForm = document.getElementById("otpVerificationForm");
    const notification = document.getElementById("notification");
    const searchInput = document.getElementById("text");
    const images = document.querySelectorAll('.topimg img');
    const itemsContainer = document.getElementById('suggestionsContainer');
    const adminManagementBox = document.getElementById('adminManagementBox');
    const categoryLinks = document.querySelectorAll('.items-container a');
    const goToSignInBtn = document.getElementById("goToSignIn");
    const signUpGuestBtn = document.getElementById("signUpGuest");
    const h1Suggestions = document.getElementById('h1sug');
    const resendSignupOtpBtn = document.getElementById('resendSignupOtpBtn');
    
    const menuToggle = document.getElementById('menu-toggle');
    const header = document.querySelector('.header');
    const navContainer = document.querySelector('.nav-container');

    let currentIndex = 0;
    let isLoggedIn = false;
    let isAdmin = false;
    let currentUsername = null;
    let currentUserEmail = null;
    let isGuest = false;
    let userCartItems = new Set();
    let tempSignupData = {};

    function autoHover() {
        images.forEach((img) => img.classList.remove('hover-effect'));
        images[currentIndex].classList.add('hover-effect');
        currentIndex = (currentIndex + 1) % images.length;
    }
    setInterval(autoHover, 2000);

    window.addEventListener('click', function(event) {
        if (event.target === loginModal) {
            loginModal.style.display = "none";
        }
        if (event.target === signInModal) {
            signInModal.style.display = "none";
        }
        if (event.target === otpVerificationModal) {
            otpVerificationModal.style.display = "none";
        }
    });

    function showNotification(message, isSuccess = true) {
        notification.textContent = message;
        notification.style.backgroundColor = isSuccess ? '#28a745' : '#dc3545';
        notification.style.display = 'block';
        notification.style.opacity = 0;
        void notification.offsetWidth;
        notification.style.animation = 'fadeInOut 3.5s forwards';

        setTimeout(() => {
            notification.style.display = 'none';
        }, 3500);
    }

    document.querySelectorAll('.toggle-password').forEach(icon => {
        icon.addEventListener('click', function() {
            const passwordInput = this.previousElementSibling;
            if (passwordInput.type === 'password') {
                passwordInput.type = 'text';
                this.classList.remove('fa-eye-slash');
                this.classList.add('fa-eye');
            } else {
                passwordInput.type = 'password';
                this.classList.remove('fa-eye');
                this.classList.add('fa-eye-slash');
            }
        });
    });

    function updateLoginButton(loggedIn, username = null, email = null, isAdminStatus, isGuestStatus) {
        dynamicLoginButtonContainer.innerHTML = '';

        if (loggedIn && username) {
            currentUsername = username;
            currentUserEmail = email;
            isAdmin = isAdminStatus;
            isGuest = isGuestStatus;
            const userInitial = username.charAt(0).toUpperCase();

            const profileBtn = document.createElement('div');
            profileBtn.id = 'profileBtn';
            profileBtn.className = 'profile-button';
            profileBtn.innerHTML = `
                ${userInitial}
                <div class="tooltip-text">
                    <p><strong>${escapeHtml(username)}</strong></p>
                    <p>${escapeHtml(email)}</p>
                    <button class="tooltip-logout-btn">Logout</button>
                </div>
            `;
            
            dynamicLoginButtonContainer.appendChild(profileBtn);
            profileBtn.querySelector('.tooltip-logout-btn').addEventListener('click', handleLogout);

        } else {
            currentUsername = null;
            currentUserEmail = null;
            isLoggedIn = false;
            isAdmin = false;
            isGuest = false;
            const originalLoginBtn = document.createElement('button');
            originalLoginBtn.id = 'loginBtn';
            originalLoginBtn.className = 'login-button';
            originalLoginBtn.innerHTML = '<i class="fa-sharp fa-solid fa-user"></i>Log In';
            dynamicLoginButtonContainer.appendChild(originalLoginBtn);
            originalLoginBtn.addEventListener('click', () => {
                loginModal.style.display = "block";
            });
        }
    }

    async function handleLogout() {
        const confirmLogout = confirm(`Are you sure you want to log out, ${currentUsername || 'Guest'}?`);
        if (confirmLogout) {
            try {
                const formData = new URLSearchParams();
                formData.append('action', 'logout');

                const response = await fetch('selecters.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: formData
                });
                const data = await response.json();
                if (data.success) {
                    showNotification(data.message, true);
                    userCartItems.clear();
                    setTimeout(() => location.reload(), 1500);
                } else {
                    showNotification("Logout failed: " + data.message, false);
                }
            } catch (error) {
                console.error('Error during logout:', error);
                showNotification("An error occurred during logout. Please try again.", false);
            }
        }
    }

    async function checkLoginStatus() {
        try {
            console.log("[DEBUG] checkLoginStatus: Sending request to server...");
            const formData = new URLSearchParams();
            formData.append('action', 'check_login_status');

            const response = await fetch('selecters.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: formData
            });
            const data = await response.json();
            console.log("[DEBUG] checkLoginStatus: Server response:", data);
            
            isLoggedIn = data.isLoggedIn;
            isAdmin = data.is_admin;
            isGuest = data.isGuest;
            currentUsername = data.username;
            currentUserEmail = data.email;

            updateLoginButton(isLoggedIn, currentUsername, currentUserEmail, isAdmin, isGuest);
            
            if (adminManagementBox) {
                adminManagementBox.style.display = isAdmin ? 'flex' : 'none';
            }
            fetchItems();
        } catch (error) {
            console.error('Error checking login status (network or JSON parse error):', error);
            isLoggedIn = false;
            isAdmin = false;
            isGuest = false;
            currentUsername = null;
            currentUserEmail = null;
            updateLoginButton(isLoggedIn, currentUsername, currentUserEmail, isAdmin, isGuest);
            if (adminManagementBox) {
                adminManagementBox.style.display = 'none';
            }
            fetchItems();
        }
    }

    checkLoginStatus();

    dynamicLoginButtonContainer.addEventListener('click', (event) => {
        if (event.target && event.target.id === 'loginBtn') {
            loginModal.style.display = "block";
        }
    });

    signUpGuestBtn.addEventListener('click', async function() {
        try {
            const formData = new URLSearchParams();
            formData.append('action', 'guest_login');

            const response = await fetch('selecters.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: formData
            });
            const data = await response.json();

            if (data.success) {
                showNotification(data.message, true);
                loginModal.style.display = "none";
                signInModal.style.display = "none";
                isLoggedIn = true;
                isAdmin = false;
                isGuest = true;
                currentUsername = data.username;
                currentUserEmail = data.email;
                userCartItems.clear();
                updateLoginButton(isLoggedIn, currentUsername, currentUserEmail, isAdmin, isGuest);
                if (adminManagementBox) { adminManagementBox.style.display = 'none'; }
                fetchItems();
            } else {
                showNotification(data.message, false);
            }
        } catch (error) {
            console.error('Error during guest login:', error);
            showNotification("An error occurred during guest login. Please try again.", false);
        }
    });


    loginForm.addEventListener("submit", async (event) => {
        event.preventDefault();
        const username = loginForm.uname.value.trim();
        const password = loginForm.psw.value.trim();

        console.log("[DEBUG] Login attempt with:", { username, password });

        const formData = new URLSearchParams();
        formData.append('action', 'login');
        formData.append('uname', username);
        formData.append('psw', password);

        try {
            const response = await fetch('selecters.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: formData
            });
            const data = await response.json();
            console.log("[DEBUG] Login response data:", data);

            if (data.success) {
                showNotification(data.message, true);
                loginModal.style.display = "none";
                isLoggedIn = true;
                isAdmin = data.is_admin;
                isGuest = data.isGuest;
                currentUsername = data.username;
                currentUserEmail = data.email;
                userCartItems.clear();
                updateLoginButton(isLoggedIn, currentUsername, currentUserEmail, isAdmin, isGuest);
                fetchItems();
            } else {
                showNotification(data.message, false);
            }
        } catch (error) {
            console.error('Error during login:', error);
            showNotification("An error occurred during login. Please try again.", false);
            if (error instanceof SyntaxError) {
                console.error("JSON parsing error. Server likely sent non-JSON. Check Network tab for raw server response.");
            }
        }
    });

    goToSignInBtn.addEventListener("click", () => {
        loginModal.style.display = "none";
        signInModal.style.display = "block";
        signInForm.reset();
    });

    signInForm.addEventListener("submit", async (event) => {
        event.preventDefault();
        
        const signUpButton = signInForm.querySelector('button[type="submit"]');

        const email = signInForm.email.value.trim();
        const username = signInForm.username.value.trim();
        const password = signInForm.password.value;
        const phone = signInForm.phone.value.trim();
        const confirmPassword = signInForm.confirmPassword.value;

        if (password !== confirmPassword) {
            showNotification("Passwords do not match. Please re-enter.", false);
            return;
        }
        const emailPattern = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
        if (!emailPattern.test(email)) {
            showNotification("Please enter a valid email address (e.g., user@example.com).", false);
            return;
        }
        if (!/^[A-Z]/.test(username)) {
            showNotification("Username's first letter must be capital. Please correct.", false);
            return;
        }
        const passwordPattern = /^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[!@#$%^&*?])[A-Za-z\d!@#$%^&*?]{8,}$/;
        if (!passwordPattern.test(password)) {
            showNotification("Password must be at least 8 characters, include uppercase, lowercase, number, and one of these special characters: !@#$%^&*?.", false);
            return;
        }

        signUpButton.textContent = 'Please wait...';
        signUpButton.disabled = true;

        tempSignupData = {
            email: email,
            username: username,
            phone: phone,
            password: password,
            confirmPassword: confirmPassword
        };
        
        const formData = new URLSearchParams();
        formData.append('action', 'send_signup_otp');
        formData.append('email', email);
        formData.append('username', username);
        formData.append('phone', phone);
        formData.append('password', password);
        formData.append('confirmPassword', confirmPassword);

        try {
            const response = await fetch('selecters.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: formData
            });
            const data = await response.json();

            signUpButton.textContent = 'Sign Up';
            signUpButton.disabled = false;

            if (data.success) {
                showNotification(data.message, true);
                signInModal.style.display = "none";
                otpVerificationModal.style.display = "block";
                document.getElementById('otpSignupEmailInput').value = tempSignupData.email;
            } else {
                showNotification(data.message, false);
            }
        } catch (error) {
            console.error('Error during signup OTP send:', error);
            showNotification("A network error occurred. Please try again.", false);

            signUpButton.textContent = 'Sign Up';
            signUpButton.disabled = false;
        }
    });

    resendSignupOtpBtn.addEventListener('click', async (event) => {
        event.preventDefault();

        const resendButton = event.target;
        if (tempSignupData.email) {
            resendButton.textContent = 'Sending...';
            resendButton.disabled = true;

            const formData = new URLSearchParams();
            formData.append('action', 'send_signup_otp');
            formData.append('email', tempSignupData.email);
            formData.append('username', tempSignupData.username);
            formData.append('phone', tempSignupData.phone);
            formData.append('password', tempSignupData.password);
            formData.append('confirmPassword', tempSignupData.confirmPassword);

            try {
                const response = await fetch('selecters.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: formData
                });
                const data = await response.json();

                resendButton.textContent = 'Resend OTP';
                resendButton.disabled = false;

                showNotification(data.message, data.success);
            } catch (error) {
                console.error('Error during OTP resend:', error);
                showNotification("A network error occurred. Please try again.", false);

                resendButton.textContent = 'Resend OTP';
                resendButton.disabled = false;
            }
        } else {
            showNotification("No signup data found. Please start over.", false);
        }
    });

    /* Updated JavaScript block for OTP verification */
    otpVerificationForm.addEventListener('submit', async (event) => {
        event.preventDefault();

        const verifyOtpBtn = otpVerificationForm.querySelector('button[type="submit"]');

        const otp = document.getElementById('signupOtpInput').value.trim();
        const email = document.getElementById('otpSignupEmailInput').value;

        // Set button to a loading state to provide user feedback
        verifyOtpBtn.textContent = 'Please wait....';
        verifyOtpBtn.disabled = true;

        const formData = new URLSearchParams();
        formData.append('action', 'verify_signup_otp');
        formData.append('otp', otp);
        formData.append('email', email);
        
        try {
            const response = await fetch('selecters.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: formData
            });
            const data = await response.json();
            
            // Reset button state regardless of success or failure
            verifyOtpBtn.textContent = 'Verify OTP';
            verifyOtpBtn.disabled = false;
            
            showNotification(data.message, data.success);
            if (data.success) {
                otpVerificationModal.style.display = 'none';
                loginModal.style.display = 'block';
                signInForm.reset();
            } else {
                otpVerificationForm.reset();
            }
        } catch (error) {
            console.error('Error during OTP verification:', error);
            showNotification("A network error occurred. Please try again.", false);
            
            // Ensure button is reset on network error too
            verifyOtpBtn.textContent = 'Verify OTP';
            verifyOtpBtn.disabled = false;
        }
    });

    searchInput.addEventListener('keyup', function() {
        const query = this.value.trim();
        categoryLinks.forEach(l => l.classList.remove('active'));
        fetchItems('all', query);
    });

    categoryLinks.forEach(link => {
        link.addEventListener('click', function(event) {
            event.preventDefault();
            const category = this.dataset.category;
            
            categoryLinks.forEach(l => l.classList.remove('active'));
            this.classList.add('active');

            searchInput.value = '';
            fetchItems(category, '');

            const suggestionsSection = document.getElementById('h1sug');
            if (suggestionsSection) {
                suggestionsSection.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
            h1Suggestions.textContent = `${category.toUpperCase()} Items List:`;
        });
    });

    async function fetchItems(category = 'all', searchQuery = '') {
        const formData = new URLSearchParams();
        formData.append('action', 'fetch_items');
        formData.append('category', category);
        formData.append('searchQuery', searchQuery);

        try {
            const response = await fetch('selecters.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: formData
            });
            const data = await response.json();
            if (data.success) {
                itemsContainer.innerHTML = "";
                userCartItems.clear();
                data.items.forEach(item => {
                    if (item.in_cart) {
                        userCartItems.add(item.id);
                    }
                    addItemToContainer(item);
                });

                if (data.items.length === 0) {
                    itemsContainer.innerHTML = "<p style='font-size: 30px; text-align: center; width: 100%;'>No items found in this category or matching your search.</p>";
                }
            } else {
                console.error("Failed to fetch items:", data.message);
                itemsContainer.innerHTML = `<p style='text-align: center; width: 100%; color: red;'>Error loading items: ${data.message}</p>`;
            }
        } catch (error) {
            console.error('Error fetching items:', error);
            itemsContainer.innerHTML = `<p style='text-align: center; width: 100%; color: red;'>An error occurred while fetching items.</p>`;
        }
    }

    function addItemToContainer(item) {
        const newItem = document.createElement("div");
        newItem.classList.add("suggest");
        newItem.dataset.itemId = item.id;
        
        let buttonText = "Add to Cart";
        let buttonClass = "add-to-cart-btn";
        let buttonDisabled = false;

        if (userCartItems.has(item.id)) {
            buttonText = "In Cart";
            buttonClass += " disabled-cart-btn";
            buttonDisabled = true;
        }
        if (!isLoggedIn && !isGuest) {
             buttonText = "Log In to Add";
             buttonClass += " disabled-not-logged-in";
             buttonDisabled = true;
        }

        newItem.innerHTML = `
            <a href="order.php?itemId=${item.id}">
                <img id="addimg" src="${item.image_url}" alt="${escapeHtml(item.name)}">
                <div class="divi">
                    <strong>${escapeHtml(item.name)}</strong><br>
                    <div class="details">
                        <span class="rating">
                            <i class="fa-sharp fa-solid fa-star-half-stroke"></i> 4.5
                        </span>
                        <span class="price">Price: ₹${parseFloat(item.price).toFixed(2)}</span>
                    </div>
                    <span class="delivery-time">Delivery: ${item.delivery_time} mins</span>
                    <span class="category" style="font-size: 0.8em; color: gray;">Category: ${escapeHtml(item.category)}</span>

                </div>
            </a>
            <button class="${buttonClass}" data-product-id="${item.id}" ${buttonDisabled ? 'disabled' : ''} style="margin-top: 10px; background-color: ${buttonDisabled ? '#6c757d' : '#28a745'};">
                ${buttonText}
            </button>
        `;
        itemsContainer.appendChild(newItem);
    }

    const addItemBtn = document.getElementById('addItemBtn');
    if (addItemBtn) {
        addItemBtn.addEventListener('click', addItem);
    }
    
    async function addItem() {
        if (!isAdmin) {
            showNotification("You must be logged in as a designated admin to add items.", false);
            return;
        }

        const itemName = document.getElementById("itemName").value.trim();
        const itemPrice = document.getElementById("itemPrice").value.trim();
        const itemDeliveryTime = document.getElementById("itemDeliveryTime").value.trim();
        const itemImage = document.getElementById("itemImage").value.trim();
        const category = document.getElementById("select1").value.trim();

        if (!itemName || !itemPrice || !itemDeliveryTime || !itemImage || !category) {
            showNotification("Please fill in all fields to add an item.", false);
            return;
        }
        if (isNaN(parseFloat(itemPrice)) || parseFloat(itemPrice) < 0) {
            showNotification("Item Price must be a valid non-negative number.", false);
            return;
        }
        if (!Number.isInteger(parseInt(itemDeliveryTime)) || parseInt(itemDeliveryTime) < 0) {
            showNotification("Delivery Time must be a valid non-negative integer.", false);
            return;
        }


        const formData = new URLSearchParams();
        formData.append('action', 'add_item');
        formData.append('itemName', itemName);
        formData.append('itemPrice', itemPrice);
        formData.append('itemDeliveryTime', itemDeliveryTime);
        formData.append('itemImage', itemImage);
        formData.append('category', category);

        try {
            const response = await fetch('selecters.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: formData
            });
            const data = await response.json();
            if (data.success) {
                showNotification(data.message, true);
                fetchItems();
                document.getElementById("itemName").value = "";
                document.getElementById("itemPrice").value = "";
                document.getElementById("itemDeliveryTime").value = "";
                document.getElementById("itemImage").value = "";
                document.getElementById("select1").value = "";
            } else {
                showNotification("Failed to add item: " + data.message, false);
            }
        } catch (error) {
            console.error('Error adding item:', error);
            showNotification("An error occurred while adding the item.", false);
        }
    }

    const deleteItemBtn = document.getElementById('deleteItemBtn');
    if (deleteItemBtn) {
        deleteItemBtn.addEventListener('click', deleteItem);
    }

    async function deleteItem() {
        if (!isAdmin) {
            showNotification("You must be logged in as a designated admin to delete items.", false);
            return;
        }

        const itemToDelete = document.getElementById("itemToDelete").value.trim();

        if (!itemToDelete) {
            showNotification("Please enter the name of the item to delete.", false);
            return;
        }

        const confirmDelete = confirm(`Are you sure you want to delete the item "${itemToDelete}"?`);

        if (confirmDelete) {
            const formData = new URLSearchParams();
            formData.append('action', 'delete_item');
            formData.append('itemToDelete', itemToDelete);

            try {
                const response = await fetch('selecters.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: formData
                });
                const data = await response.json();
                if (data.success) {
                    showNotification(data.message, true);
                    fetchItems();
                } else {
                    showNotification("Failed to delete item: " + data.message, false);
                }
            } catch (error) {
                console.error('Error deleting item:', error);
                showNotification("An error occurred while deleting the item.", false);
            }
        } else {
            showNotification('Deletion canceled.', false);
        }
        document.getElementById("itemToDelete").value = "";
    }

    itemsContainer.addEventListener('click', async function(event) {
        if (event.target.classList.contains('add-to-cart-btn') && !event.target.disabled) {
            const productId = event.target.dataset.productId;
            if (!productId) {
                console.error("Product ID not found for 'Add to Cart' button.");
                showNotification("Could not add item to cart. Product ID is missing.", false);
                return;
            }

            if (!isLoggedIn && !isGuest) {
                showNotification("Please log in or continue as guest to add items to cart.", false);
                loginModal.style.display = "block";
                return;
            }

            try {
                const formData = new URLSearchParams();
                formData.append('add_to_cart', '1');
                formData.append('product_id', productId);
                formData.append('quantity', '1');

                const response = await fetch('cart.php', {
                    method: 'POST',
                    body: formData
                });

                const data = await response.json();
                if (data.success) {
                    showNotification('Item added to cart!', true);
                    const addedButton = event.target;
                    addedButton.textContent = "In Cart";
                    addedButton.disabled = true;
                    addedButton.classList.add('disabled-cart-btn');
                    addedButton.style.backgroundColor = '#6c757d';
                    userCartItems.add(parseInt(productId));
                } else {
                    showNotification('Failed to add item to cart: ' + data.message, false);
                }

            } catch (error) {
                console.error('Error adding to cart:', error);
                showNotification('An error occurred while adding to cart.', false);
            }
        }
    });

    function escapeHtml(str) {
        var div = document.createElement('div');
        div.appendChild(document.createTextNode(str));
        return div.innerHTML;
    }
    
    let lastScrollY = window.scrollY;
    
    window.addEventListener('scroll', () => {
        if (window.innerWidth <= 992) {
            if (window.scrollY > lastScrollY && window.scrollY > 50) {
                header.classList.add('hide');
                navContainer.style.display = 'none';
                menuToggle.innerHTML = '<i class="fas fa-bars"></i>';
                menuToggleContainer.style.display = 'block';
            } else if (window.scrollY < lastScrollY || window.scrollY < 50) {
                header.classList.remove('hide');
                menuToggleContainer.style.display = 'none';
            }
        }
        lastScrollY = window.scrollY;
    });

    menuToggle.addEventListener('click', () => {
        if (navContainer.style.display === 'flex') {
            navContainer.style.display = 'none';
            menuToggle.innerHTML = '<i class="fas fa-bars"></i>';
            header.classList.remove('mobile-menu-open');
            if (window.scrollY < 50) {
                 menuToggleContainer.style.display = 'none';
            }
        } else {
            navContainer.style.display = 'flex';
            menuToggle.innerHTML = '<i class="fas fa-times"></i>';
            header.classList.add('mobile-menu-open');
            menuToggleContainer.style.display = 'block';
        }
    });

    function handleResize() {
        if (window.innerWidth > 992) {
            navContainer.style.display = 'flex';
            menuToggleContainer.style.display = 'none';
            header.classList.remove('hide');
            header.classList.remove('mobile-menu-open');
        } else {
             navContainer.style.display = 'none';
             if (window.scrollY > 50) {
                 menuToggleContainer.style.display = 'block';
             } else {
                 menuToggleContainer.style.display = 'none';
             }
        }
    }
    window.addEventListener('resize', handleResize);
    handleResize();
});
</script>
</body>
</html>