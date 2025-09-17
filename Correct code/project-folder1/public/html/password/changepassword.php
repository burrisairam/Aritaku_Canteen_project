<?php
// changepassword.php
session_start();

// Display errors for debugging during development
ini_set('display_errors', 1);
error_reporting(E_ALL);

// Load PHPMailer classes
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require '../../PHPMailer/src/PHPMailer.php';
require '../../PHPMailer/src/SMTP.php';
require '../../PHPMailer/src/Exception.php';

// Correct Database connection details for your local setup
$host = "localhost";
$user = "root";
$pass = "root";
$db = "canteen";

$conn = new mysqli($host, $user, $pass, $db);

// Check for database connection errors
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

$message = "";
$message_type = "";

// Check if the user is authorized to change the password
$email = $_SESSION['otp_email'] ?? null;
if (!isset($_SESSION['authenticated_to_change_password']) || !$_SESSION['authenticated_to_change_password'] || !$email) {
    $_SESSION['message'] = "You must verify your email to change your password.";
    $_SESSION['message_type'] = 'error-message';
    header('Location: forgot_password.php');
    exit();
}

// Process the form submission
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $new_password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirmPassword'] ?? '';
    
    // Validate the new password
    if ($new_password !== $confirm_password) {
        $message = "Passwords do not match.";
        $message_type = 'error-message';
    } elseif (!preg_match('/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[!@#$%^&*?])[A-Za-z\d!@#$%^&*?]{8,}$/', $new_password)) {
        $message = "Password must be at least 8 characters, and include an uppercase letter, a lowercase letter, a number, and a special character.";
        $message_type = 'error-message';
    } else {
        // Hash the new password for security
        $hashedPassword = password_hash($new_password, PASSWORD_DEFAULT);

        // Update the password in the database
        $update_stmt = $conn->prepare("UPDATE users SET password = ? WHERE email = ?");
        if ($update_stmt) {
            $update_stmt->bind_param("ss", $hashedPassword, $email);
            if ($update_stmt->execute()) {
                
                // Send a password change confirmation email
                $mail_confirm = new PHPMailer(true);
                try {
                    $mail_confirm->isSMTP();
                    $mail_confirm->Host       = 'smtp.gmail.com';
                    $mail_confirm->SMTPAuth   = true;
                    $mail_confirm->Username   = 'aritakucanteen@gmail.com';
                    $mail_confirm->Password   = 'drvctiwjzglhpcrb';
                    $mail_confirm->SMTPSecure = 'tls';
                    $mail_confirm->Port       = 587;

                    $mail_confirm->setFrom('aritakucanteen@gmail.com', 'Canteen App');
                    $mail_confirm->addAddress($email);
                    $mail_confirm->Subject = 'Password Changed Successfully';
                    $mail_confirm->isHTML(true);
                    $mail_confirm->Body      = "
                        <h2>Password Updated!</h2>
                        <p>Hello,</p>
                        <p>Your password for the Canteen App has been updated successfully.</p>
                        <p>If you did not perform this action, please contact support immediately.</p>
                        <p>Thank you.</p>
                    ";
                    $mail_confirm->send();
                } catch (Exception $e) {
                    error_log("Confirmation email could not be sent. Mailer Error: {$mail_confirm->ErrorInfo}");
                }
                
                // Set success message and type
                $message = "Your password has been successfully updated. You will be redirected shortly.";
                $message_type = 'success-message';

                // Clear session variables related to the password reset
                unset($_SESSION['authenticated_to_change_password']);
                unset($_SESSION['otp_email']);
                unset($_SESSION['otp']);
                
            } else {
                $message = "Failed to update password. Please try again. Database error: " . $update_stmt->error;
                $message_type = 'error-message';
            }
            $update_stmt->close();
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Change Password</title>
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml;utf8,%3Csvg%20xmlns%3D%22http%3A%2F%2Fwww.w3.org%2F2000%2Fsvg%22%20viewBox%3D%220%200%2024%2024%22%3E%3Cpath%20fill%3D%22%23f1600a%22%20d%3D%22M16.84%2C11.63A3%2C3%2C0%2C0%2C0%2C19%2C10.75l2.83-2.83a1%2C1%2C0%2C0%2C0%2C0-1.41%2C1%2C1%2C0%2C0%2C0-1.42%2C0L17.55%2C9.33a1%2C1%2C0%2C0%2C1-1.42%2C0h0L19.67%2C5.8a1%2C1%2C0%2C1%2C0-1.42-1.42L14.72%2C7.92a1%2C1%2C0%2C0%2C1%2C0-1.41l2.83-2.83a1%2C1%2C0%2C1%2C0-1.42-1.42L13.3%2C5.09a3%2C3%2C0%2C0%2C0%2C0%2C4.24h0L12%2C10.62%2C3.73%2C2.32l-.1-.06a.71.71%2C0%2C0%2C0-.17-.11l-.18-.07L3.16%2C2H3.09l-.2%2C0a.57.57%2C0%2C0%2C0-.18%2C0%2C.7.7%2C0%2C0%2C0-.17.09l-.16.1-.07%2C0-.06.1a1%2C1%2C0%2C0%2C0-.11.17%2C1.07%2C1.07%2C0%2C0%2C0-.07.19s0%2C.07%2C0%2C.11a11%2C11%2C0%2C0%2C0%2C3.11%2C9.34l2.64%2C2.63-5.41%2C5.4a1%2C1%2C0%2C0%2C0%2C0%2C1.42%2C1%2C1%2C0%2C0%2C0%2C.71.29%2C1%2C1%2C0%2C0%2C0%2C.71-.29L9.9%2C15.57h0l2.83-2.83h0l2-2A3%2C3%2C0%2C0%2C0%2C16.84%2C11.63ZM9.19%2C13.45%2C6.56%2C10.81A9.06%2C9.06%2C0%2C0%2C1%2C4%2C5.4L10.61%2C12Zm6.24.57A1%2C1%2C0%2C0%2C0%2C14%2C15.44l6.3%2C6.3A1%2C1%2C0%2C0%2C0%2C21%2C22a1%2C1%2C0%2C0%2C0%2C.71-.29%2C1%2C1%2C0%2C0%2C0%2C0-1.42Z%22%20class%3D%22color000000%20svgShape%22%2F%3E%3C%2Fsvg%3E">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        body { background-color: rgba(255, 166, 0, 0.831); font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; color: #333; display: flex; justify-content: center; align-items: center; min-height: 100vh; margin: 0; }
        .container { background-color: #F8F8F8; padding: 40px; border-radius: 12px; box-shadow: 0 5px 15px rgba(0, 0, 0, 0.3); text-align: center; width: 90%; max-width: 450px; }
        h2 { color: #FF5722; margin-top: 0; margin-bottom: 25px; font-size: 28px; }
        p { font-size: 16px; color: #666; margin-bottom: 20px; }
        .message { margin-top: -10px; margin-bottom: 15px; font-weight: bold; }
        .success-message { color: #28a745; }
        .error-message { color: #dc3545; }
        form { display: flex; flex-direction: column; gap: 15px; }
        input[type="email"], input[type="text"], input[type="password"] { width: calc(100% - 30px); padding: 12px 15px; border: 1px solid #B0BEC5; border-radius: 8px; box-sizing: border-box; font-size: 16px; transition: border-color 0.3s ease, box-shadow 0.3s ease; }
        input:focus { border-color: #FF5722; box-shadow: 0 0 0 3px rgba(255, 87, 34, 0.2); outline: none; }
        button { background-color: #4CAF50; color: white; border: none; border-radius: 8px; padding: 12px 20px; font-size: 18px; cursor: pointer; width: 100%; transition: background-color 0.3s ease, transform 0.2s ease; }
        button:hover { background-color: #45a049; transform: translateY(-2px); }
        .password-container {
            position: relative;
        }
        .password-container input {
            width: 100%;
            padding-right: 40px; /* Make space for the icon */
        }
        .toggle-password {
            position: absolute;
            right: 15px;
            top: 50%;
            transform: translateY(-50%);
            cursor: pointer;
            color: #B0BEC5;
        }
    </style>
</head>
<body>
    <div class="container">
        <h2>Change Password</h2>
        <?php if (!empty($message)): ?>
            <p class="message <?= $message_type; ?>">
                <?= $message ?>
            </p>
        <?php endif; ?>
        <?php if ($email && empty($message_type) || $message_type === 'error-message'): ?>
            <p>New password for: <b><?= htmlspecialchars($email) ?></b></p>
            <form action="changepassword.php" method="POST">
                <div class="password-container">
                    <input type="password" name="password" id="newPassword" placeholder="New Password" required>
                    <i class="fa-solid fa-eye-slash toggle-password" data-target="newPassword"></i>
                </div>
                <div class="password-container">
                    <input type="password" name="confirmPassword" id="confirmPassword" placeholder="Confirm New Password" required>
                    <i class="fa-solid fa-eye-slash toggle-password" data-target="confirmPassword"></i>
                </div>
                <button type="submit">Update Password</button>
            </form>
        <?php endif; ?>
    </div>
    <script>
        // Set the path to your login page
        const redirectToLogin = '/project-folder1/public/html/selecters.php';

        document.addEventListener('DOMContentLoaded', function() {
            // Check for a success message and redirect after a delay
            const messageElement = document.querySelector('.success-message');
            if (messageElement) {
                setTimeout(() => {
                    window.location.href = redirectToLogin;
                }, 3000); 
            }

            // JavaScript for the show/hide password functionality
            document.querySelectorAll('.toggle-password').forEach(toggleIcon => {
                toggleIcon.addEventListener('click', function() {
                    const targetId = this.getAttribute('data-target');
                    const passwordInput = document.getElementById(targetId);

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
        });
    </script>
</body>
</html>