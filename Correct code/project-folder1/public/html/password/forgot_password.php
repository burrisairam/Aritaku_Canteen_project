<?php
// forgot_password.php - Corrected, all-in-one file
session_start();

ini_set('display_errors', 1);
error_reporting(E_ALL);

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

// Corrected file path to PHPMailer, assuming it's in a parent directory
require '../../PHPMailer/src/PHPMailer.php';
require '../../PHPMailer/src/SMTP.php';
require '../../PHPMailer/src/Exception.php';
$host = "localhost";
$user = "root";
$pass = "root";
$db = "canteen";
// Database connection
$conn = new mysqli('localhost', 'root', 'root', 'canteen');
if ($conn->connect_error) {
    echo json_encode(["success" => false, "message" => "Database connection failed."]);
    exit();
}

// Handle AJAX requests from the JavaScript
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    header('Content-Type: application/json');
    $action = $_POST['action'] ?? '';

    if ($action === 'send_otp') {
        $username = $_POST['username'] ?? '';
        $email_submitted = $_POST['email'] ?? '';

        // 1. Check if the username exists
        $stmt_user = $conn->prepare("SELECT email FROM users WHERE username = ?");
        $stmt_user->bind_param("s", $username);
        $stmt_user->execute();
        $result_user = $stmt_user->get_result();
        $user_data = $result_user->fetch_assoc();
        $stmt_user->close();

        if ($result_user->num_rows === 0) {
            echo json_encode(["success" => false, "message" => "Username not found."]);
            $conn->close();
            exit();
        }

        $email_on_file = $user_data['email'];

        // 2. Check if the submitted email matches the email on file for that username
        if ($email_submitted !== $email_on_file) {
            echo json_encode(["success" => false, "message" => "The email you entered does not match the one on file for this username."]);
            $conn->close();
            exit();
        }

        // 3. Generate and send OTP to the email on file
        $otp = rand(100000, 999999);
        $_SESSION['otp'] = $otp;
        $_SESSION['otp_email'] = $email_on_file;

        $mail = new PHPMailer(true);
        try {
            $mail->isSMTP();
            $mail->Host       = 'smtp.gmail.com';
            $mail->SMTPAuth   = true;
            $mail->Username   = 'aritakucanteen@gmail.com'; 
            $mail->Password   = 'drvctiwjzglhpcrb';      
            $mail->SMTPSecure = 'tls';
            $mail->Port       = 587;

            $mail->setFrom('aritakucanteen@gmail.com', 'Canteen Password Reset');
            $mail->addAddress($email_on_file); // Use the email from the database
            $mail->Subject = 'Password Reset OTP';
            $mail->Body    = "Your OTP for password reset is: <b>$otp</b>. This code will expire shortly.";
            $mail->isHTML(true);

            $mail->send();
            echo json_encode(["success" => true, "message" => "OTP sent to your email."]);
        } catch (Exception $e) {
            echo json_encode(["success" => false, "message" => "Message could not be sent. Mailer Error: {$mail->ErrorInfo}"]);
        }
    } else if ($action === 'verify_otp') {
        $user_otp = $_POST['otp'] ?? '';
        $email = $_POST['email'] ?? '';

        if (isset($_SESSION['otp']) && $_SESSION['otp'] == $user_otp && $_SESSION['otp_email'] == $email) {
            $_SESSION['authenticated_to_change_password'] = true;
            echo json_encode(["success" => true, "message" => "OTP verified successfully! You can now change your password."]);
        } else {
            echo json_encode(["success" => false, "message" => "Invalid OTP or email."]);
        }
    }
    $conn->close();
    exit();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Forgot Password</title>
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
        input[type="email"], input[type="text"] { width: calc(100% - 30px); padding: 12px 15px; border: 1px solid #B0BEC5; border-radius: 8px; box-sizing: border-box; font-size: 16px; transition: border-color 0.3s ease, box-shadow 0.3s ease; }
        input:focus { border-color: #FF5722; box-shadow: 0 0 0 3px rgba(255, 87, 34, 0.2); outline: none; }
        button { background-color: #4CAF50; color: white; border: none; border-radius: 8px; padding: 12px 20px; font-size: 18px; cursor: pointer; width: 100%; transition: background-color 0.3s ease, transform 0.2s ease; }
        button:hover { background-color: #45a049; transform: translateY(-2px); }
        .back-link { display: inline-block; margin-top: 20px; color: #FF5722; text-decoration: none; font-size: 16px; transition: color 0.3s ease; }
        .back-link:hover { color: #E64A19; text-decoration: underline; }
        #resend-otp-btn {
            background-color: #ff9800;
            color: #fff;
            padding: 10px 15px;
            font-size: 1em;
            width: auto;
            align-self: center;
        }
    </style>
</head>
<body>
    <div class="container">
        <h2>Forgot Password</h2>
        <p>Enter your username and email to receive a password reset OTP.</p>

        <div id="message-container"></div>
        
        <div id="email-form-container" style="display: block;">
            <form id="emailForm">
                <input type="hidden" name="action" value="send_otp">
                <input type="text" name="username" id="usernameInput" placeholder="Enter your username" required>
                <input type="email" name="email" id="emailInput" placeholder="Enter your email" required>
                <button type="submit" id="send-otp-btn">Send OTP</button>
            </form>
        </div>

        <div id="otp-form-container" style="display: none;">
            <p>An OTP has been sent to your registered email. Enter it below to proceed.</p>
            <form id="otpForm">
                <input type="hidden" name="action" value="verify_otp">
                <input type="hidden" name="email" id="otpEmailInput">
                <input type="text" name="otp" id="otpInput" placeholder="Enter the 6-digit OTP" required>
                <button type="submit" id="verify-otp-btn">Verify OTP</button>
            </form>
            <button id="resend-otp-btn" style="margin-top: 10px;">Resend OTP</button>
        </div>

        <a href="../selecters.php" class="back-link">
            <i class="fa-solid fa-arrow-left"></i> Back to Login
        </a>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const emailFormContainer = document.getElementById('email-form-container');
            const otpFormContainer = document.getElementById('otp-form-container');
            const emailForm = document.getElementById('emailForm');
            const otpForm = document.getElementById('otpForm');
            const usernameInput = document.getElementById('usernameInput');
            const emailInput = document.getElementById('emailInput');
            const otpEmailInput = document.getElementById('otpEmailInput');
            const sendOtpBtn = document.getElementById('send-otp-btn');
            const verifyOtpBtn = document.getElementById('verify-otp-btn');
            const resendOtpBtn = document.getElementById('resend-otp-btn');
            const messageContainer = document.getElementById('message-container');

            function showMessage(message, type) {
                messageContainer.innerHTML = `<p class="message ${type}">${message}</p>`;
            }

            // Handles the initial OTP send and the resend request
            function handleSendOtp(username, email) {
                sendOtpBtn.disabled = true;
                sendOtpBtn.textContent = 'Sending...';

                const formData = new FormData();
                formData.append('username', username);
                formData.append('email', email);
                formData.append('action', 'send_otp');

                fetch('forgot_password.php', {
                    method: 'POST',
                    body: formData
                })
                .then(response => {
                    const contentType = response.headers.get("content-type");
                    if (contentType && contentType.indexOf("application/json") !== -1) {
                        return response.json();
                    } else {
                        throw new Error('Server did not return a valid JSON response.');
                    }
                })
                .then(data => {
                    sendOtpBtn.disabled = false;
                    sendOtpBtn.textContent = 'Send OTP';

                    showMessage(data.message, data.success ? 'success-message' : 'error-message');
                    if (data.success) {
                        emailFormContainer.style.display = 'none';
                        otpFormContainer.style.display = 'block';
                        otpEmailInput.value = email;
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    showMessage('An error occurred. Please try again.', 'error-message');
                    sendOtpBtn.disabled = false;
                    sendOtpBtn.textContent = 'Send OTP';
                });
            }

            // Handle email form submission
            emailForm.addEventListener('submit', function(e) {
                e.preventDefault();
                handleSendOtp(usernameInput.value, emailInput.value);
            });
            
            // Handle resend OTP button click
            resendOtpBtn.addEventListener('click', function(e) {
                e.preventDefault();
                handleSendOtp(usernameInput.value, otpEmailInput.value);
            });

            // Handle OTP form submission
            otpForm.addEventListener('submit', function(e) {
                e.preventDefault();
                verifyOtpBtn.disabled = true;
                verifyOtpBtn.textContent = 'Verifying...';

                const formData = new FormData(otpForm);

                fetch('forgot_password.php', {
                    method: 'POST',
                    body: formData
                })
                .then(response => {
                    const contentType = response.headers.get("content-type");
                    if (contentType && contentType.indexOf("application/json") !== -1) {
                        return response.json();
                    } else {
                        throw new Error('Server did not return a valid JSON response.');
                    }
                })
                .then(data => {
                    verifyOtpBtn.disabled = false;
                    verifyOtpBtn.textContent = 'Verify OTP';
                    
                    showMessage(data.message, data.success ? 'success-message' : 'error-message');
                    if (data.success) {
                        window.location.href = 'changepassword.php';
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    showMessage('An error occurred. Please try again.', 'error-message');
                    verifyOtpBtn.disabled = false;
                    verifyOtpBtn.textContent = 'Verify OTP';
                });
            });
        });
    </script>
</body>
</html>