<?php
// verify_otp.php
session_start();

ini_set('display_errors', 1);
error_reporting(E_ALL);

header('Content-Type: application/json');

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $user_otp = $_POST['otp'] ?? '';
    $email = $_POST['email'] ?? '';

    // Check if the submitted OTP and email match the session
    if (isset($_SESSION['otp']) && $_SESSION['otp'] == $user_otp && $_SESSION['otp_email'] == $email) {
        // OTP is correct. Set a session variable to allow password change
        $_SESSION['authenticated_to_change_password'] = true;
        
        // The OTP is no longer needed, clear it for security
        unset($_SESSION['otp']);
        
        echo json_encode(["success" => true, "message" => "OTP verified successfully! You can now change your password."]);
    } else {
        echo json_encode(["success" => false, "message" => "Invalid OTP or email."]);
    }
}
?>