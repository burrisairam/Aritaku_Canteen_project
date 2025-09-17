<?php
// send_otp.php
session_start();

ini_set('display_errors', 1);
error_reporting(E_ALL);

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

// Corrected file path to PHPMailer, assuming it's in a parent directory
require '../../PHPMailer/src/PHPMailer.php';
require '../../PHPMailer/src/SMTP.php';
require '../../PHPMailer/src/Exception.php';

// Database connection
$conn = new mysqli('localhost', 'root', 'root', 'canteen');
if ($conn->connect_error) {
    echo json_encode(["success" => false, "message" => "Database connection failed."]);
    exit();
}

header('Content-Type: application/json');

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $email = $_POST['email'] ?? '';

    // Check if email exists in the database
    $stmt = $conn->prepare("SELECT id FROM users WHERE email = ?");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 0) {
        echo json_encode(["success" => false, "message" => "Email not found."]);
        $stmt->close();
        $conn->close();
        exit();
    }
    $stmt->close();

    // Generate and store OTP in session
    $otp = rand(100000, 999999);
    $_SESSION['otp'] = $otp;
    $_SESSION['otp_email'] = $email;

    // Send OTP via PHPMailer using your provided credentials
    $mail = new PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host       = 'smtp.gmail.com';
        $mail->SMTPAuth   = true;
        $mail->Username   = 'aritakucanteen@gmail.com'; // Your Gmail
        $mail->Password   = 'drvctiwjzglhpcrb';       // Your App Password
        $mail->SMTPSecure = 'tls';
        $mail->Port       = 587;

        $mail->setFrom('aritakucanteen@gmail.com', 'Canteen Password Reset');
        $mail->addAddress($email);
        $mail->Subject = 'Password Reset OTP';
        $mail->Body    = "Your OTP for password reset is: <b>$otp</b>. This code will expire shortly.";
        $mail->isHTML(true);

        $mail->send();
        echo json_encode(["success" => true, "message" => "OTP sent to your email."]);
    } catch (Exception $e) {
        echo json_encode(["success" => false, "message" => "Message could not be sent. Mailer Error: {$mail->ErrorInfo}"]);
    }
    $conn->close();
}
?>