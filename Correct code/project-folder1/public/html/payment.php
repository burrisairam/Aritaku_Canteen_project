<?php
// payment.php
// Final version with all corrections and user-requested changes.

session_start();

ini_set('display_errors', 1);
error_reporting(E_ALL);

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require '../PHPMailer/src/PHPMailer.php';
require '../PHPMailer/src/SMTP.php';
require '../PHPMailer/src/Exception.php';

// =======================================================
// DATABASE CONNECTION CONFIGURATION
// =======================================================
// =======================================================
// DATABASE CONNECTION CONFIGURATION
// =======================================================
$host = "localhost";
$user = "root";
$pass = "root";
$db = "canteen";
$conn = new mysqli($host, $user, $pass, $db);

if ($conn->connect_error) {
    header('Content-Type: application/json');
    echo json_encode(["success" => false, "message" => "Database connection failed: " . $conn->connect_error]);
    exit();
}

// Function to generate a simple captcha
function generateCaptcha() {
    $captcha_num = rand(1000, 9999);
    $_SESSION['captcha'] = $captcha_num;
    return $captcha_num;
}

// =======================================================
// FIX: Define $action at the top with a default value.
// =======================================================
$action = $_POST['action'] ?? $_GET['action'] ?? null;

// =======================================================
// AJAX REQUEST HANDLING (Form submission)
// =======================================================
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['action'])) {
    header('Content-Type: application/json');

    $action = $_POST['action'];
    $response = [];

    // Common validation for all actions
    $user_id = $_SESSION['user_id'] ?? null;
    $captcha_input = $_POST['captcha_input'] ?? '';

    if ($user_id === null || $user_id === 0) {
        $response['success'] = false;
        $response['message'] = "You must be logged in to place an order.";
        echo json_encode($response);
        $conn->close();
        exit;
    }

    // Handle single-item or cart order distinction
    $is_single_item_order = isset($_POST['is_single_item_order']) && $_POST['is_single_item_order'] == '1';
    
    // Validate captcha before sending OTP
    if ($action === 'send_otp' || $action === 'verify_otp' || $action === 'verify_payment') {
        if (!isset($_SESSION['captcha']) || $captcha_input != $_SESSION['captcha']) {
            $response['success'] = false;
            $response['message'] = "Incorrect captcha. Please try again.";
            echo json_encode($response);
            $conn->close();
            exit;
        }
    }
    
    // Handle OTP sending for both order types
    if ($action === 'send_otp') {
        $stmt_email = $conn->prepare("SELECT email FROM users WHERE id = ?");
        $stmt_email->bind_param("i", $user_id);
        $stmt_email->execute();
        $result_email = $stmt_email->get_result();
        $user_email_data = $result_email->fetch_assoc();
        $user_email = $user_email_data['email'] ?? null;
        $stmt_email->close();

        if (!$user_email) {
            echo json_encode(["success" => false, "message" => "User email not found. Please log in again."]);
            $conn->close();
            exit;
        }

        $otp = rand(100000, 999999);
        $_SESSION['otp'] = $otp;
        $_SESSION['otp_email'] = $user_email;

        $mail = new PHPMailer(true);
        try {
            $mail->isSMTP();
            $mail->Host       = 'smtp.gmail.com';
            $mail->SMTPAuth   = true;
            $mail->Username   = 'aritakucanteen@gmail.com';
            $mail->Password   = 'drvctiwjzglhpcrb';
            $mail->SMTPSecure = 'tls';
            $mail->Port       = 587;

            $mail->setFrom('aritakucanteen@gmail.com', 'Canteen Order System');
            $mail->addAddress($user_email);
            $mail->Subject = 'Your Order Verification OTP';
            $mail->Body    = "Your OTP for order verification is: <b>$otp</b>. Please enter this code to complete your order.";

            $mail->send();
            echo json_encode(["success" => true, "message" => "OTP sent to your registered email address.", "next_step" => "verify_otp"]);
        } catch (Exception $e) {
            echo json_encode(["success" => false, "message" => "Message could not be sent. Mailer Error: {$mail->ErrorInfo}"]);
        }
        $conn->close();
        exit;
    }
    
    // Handle OTP verification for both order types
    else if ($action === 'verify_otp') {
        $user_otp = $_POST['user_otp'] ?? '';
        
        if (!isset($_SESSION['otp']) || $_SESSION['otp'] != $user_otp) {
            echo json_encode(["success" => false, "message" => "Invalid OTP. Please try again."]);
            $conn->close();
            exit;
        }
        
        // Order details from form submission
        $location = $_POST['location'] ?? 'Unknown Location';
        $particular_location = $_POST['particular_location'] ?? '';
        $delivery_date = $_POST['delivery_date'] ?? date('Y-m-d');
        $delivery_time = $_POST['delivery_time'] ?? date('H:i:s');
        $user_phone = $_POST['user_phone'] ?? null;
        $user_name = $_SESSION['username'] ?? 'Guest';
        $payment_mode = $_POST['payment_mode'] ?? 'COD';
        $payment_status = ($payment_mode === 'Online Payment') ? 'Paid' : 'Cash on Delivery';
        
        $total_price_from_db = 0;
        $order_item_details_string = '';
        $cart_items_to_order = [];
        $total_quantity = 0;

        if ($is_single_item_order) {
            // Logic for single-item order
            $item_id = filter_var($_POST['item_id'] ?? null, FILTER_VALIDATE_INT);
            $item_name = filter_var($_POST['item_name'] ?? 'Selected Item', FILTER_SANITIZE_STRING);
            $item_price = filter_var($_POST['item_price'] ?? 0.00, FILTER_VALIDATE_FLOAT);
            $quantity = filter_var($_POST['quantity'] ?? 1, FILTER_VALIDATE_INT);
            $subtotal = $item_price * $quantity;
            
            $total_price_from_db = $subtotal;
            $order_item_details_string .= "Item: " . $item_name . " (Qty: " . $quantity . ", Subtotal: ₹" . number_format($subtotal, 2) . ") ";
            $cart_items_to_order[] = ['item_name' => $item_name, 'quantity' => $quantity];
            $total_quantity = $quantity;

        } else {
            // Logic for all-items-in-cart order
            $stmt_cart = $conn->prepare("SELECT uc.item_id, uc.quantity, i.name, i.price FROM user_carts uc JOIN items i ON uc.item_id = i.id WHERE uc.user_id = ?");
            if ($stmt_cart === false) {
                echo json_encode(["success" => false, "message" => "Database error preparing cart query: " . $conn->error]);
                $conn->close();
                exit;
            }
            $stmt_cart->bind_param("i", $user_id);
            $stmt_cart->execute();
            $result_cart = $stmt_cart->get_result();
            
            if ($result_cart->num_rows === 0) {
                echo json_encode(["success" => false, "message" => "Your cart is empty. Nothing to order."]);
                $stmt_cart->close();
                $conn->close();
                exit;
            }
            
            while ($cart_item = $result_cart->fetch_assoc()) {
                $subtotal = $cart_item['price'] * $cart_item['quantity'];
                $total_price_from_db += $subtotal;
                $order_item_details_string .= "Item: " . $cart_item['name'] . " (Qty: " . $cart_item['quantity'] . ", Subtotal: ₹" . number_format($subtotal, 2) . ") ";
                $cart_items_to_order[] = ['item_name' => $cart_item['name'], 'quantity' => $cart_item['quantity']];
                $total_quantity += $cart_item['quantity'];
            }
            $stmt_cart->close();
        }
        
        $extra_charge = 2.00;
        $final_price = $total_price_from_db + $extra_charge;
        
        $order_item_id_placeholder = 1; // Assuming item with id=1 exists as a placeholder.
        
        $stmt = $conn->prepare("INSERT INTO delivery_items (user_id, item_id, item_name, user_name, user_phone, quantity, total_price, payment_mode, delivery_location, particular_location, delivery_date, delivery_time, payment_status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        if ($stmt) {
            $stmt->bind_param("iissisdssssss", $user_id, $order_item_id_placeholder, $order_item_details_string, $user_name, $user_phone, $total_quantity, $final_price, $payment_mode, $location, $particular_location, $delivery_date, $delivery_time, $payment_status);
        } else {
            echo json_encode(["success" => false, "message" => "Database error: " . $conn->error]);
            $conn->close();
            exit;
        }

        if ($stmt->execute()) {
            $user_email = $_SESSION['otp_email'];
            $mail_confirm = new PHPMailer(true);
            try {
                $mail_confirm->isSMTP();
                $mail_confirm->Host       = 'smtp.gmail.com';
                $mail_confirm->SMTPAuth   = true;
                $mail_confirm->Username   = 'aritakucanteen@gmail.com';
                $mail_confirm->Password   = 'drvctiwjzglhpcrb';
                $mail_confirm->SMTPSecure = 'tls';
                $mail_confirm->Port       = 587;
                $mail_confirm->setFrom('aritakucanteen@gmail.com', 'Canteen Order Confirmed');
                $mail_confirm->addAddress($user_email);
                $mail_confirm->Subject = 'Your Canteen Order Confirmation';
                $mail_confirm->isHTML(true);

                $order_details_html = "<ul>";
                foreach ($cart_items_to_order as $item) {
                    $order_details_html .= "<li><b>Item Name:</b> " . htmlspecialchars($item['item_name']) . " (Qty: " . htmlspecialchars($item['quantity']) . ")</li>";
                }
                $order_details_html .= "</ul>";

                $mail_confirm->Body    = "
                    <h2>Order Confirmed!</h2>
                    <p>Hello $user_name,</p>
                    <p>Your order has been placed successfully.</p>
                    <hr>
                    <h3>Order Details:</h3>
                    $order_details_html
                    <ul>
                        <li><b>Total Price:</b> ₹" . number_format($final_price, 2) . "</li>
                        <li><b>Payment Mode:</b> " . htmlspecialchars($payment_mode) . "</li>
                        <li><b>Delivery Address:</b> " . htmlspecialchars($location) . ", " . htmlspecialchars($particular_location) . "</li>
                        <li><b>Delivery Date & Time:</b> " . htmlspecialchars($delivery_date) . " at " . htmlspecialchars($delivery_time) . "</li>
                    </ul>
                    <p>Thank you for your order!</p>
                ";
                $mail_confirm->send();
            } catch (Exception $e) {
                error_log("Confirmation email could not be sent. Mailer Error: {$mail_confirm->ErrorInfo}");
            }
            
            $response['success'] = true;
            $response['message'] = "Order placed successfully! OTP verified.";
            
            unset($_SESSION['otp']);
            unset($_SESSION['otp_email']);

            if (!$is_single_item_order) {
                $stmt_clear_cart = $conn->prepare("DELETE FROM user_carts WHERE user_id = ?");
                if ($stmt_clear_cart) {
                    $stmt_clear_cart->bind_param("i", $user_id);
                    $stmt_clear_cart->execute();
                    $stmt_clear_cart->close();
                }
            }

            $full_address = ($particular_location) ? $location . ' (' . $particular_location . ')' : $location;
            $stmt_update_user_address = $conn->prepare("UPDATE users SET last_delivery_address = ?, phone = ? WHERE id = ?");
            if ($stmt_update_user_address) {
                $stmt_update_user_address->bind_param("ssi", $full_address, $user_phone, $user_id);
                $stmt_update_user_address->execute();
                $stmt_update_user_address->close();
            }
        } else {
            $response['success'] = false;
            $response['message'] = "Error placing order after verification: " . $stmt->error;
        }
        $stmt->close();
    } 
    // Handle payment verification for both order types
    else if ($action === 'verify_payment') {
        $transaction_id = trim($_POST['transaction_id'] ?? '');

        if (empty($transaction_id)) {
            $response['success'] = false;
            $response['message'] = "Please enter a transaction ID to verify your payment.";
            echo json_encode($response);
            $conn->close();
            exit;
        }
        
        $payment_status = 'Paid';
        $location = $_POST['location'] ?? 'Unknown Location';
        $particular_location = $_POST['particular_location'] ?? '';
        $delivery_date = $_POST['delivery_date'] ?? date('Y-m-d');
        $delivery_time = $_POST['delivery_time'] ?? date('H:i:s');
        $user_phone = $_POST['user_phone'] ?? null;
        $user_name = $_SESSION['username'] ?? 'Guest';
        $payment_mode = 'Online Payment';
        
        $total_price_from_db = 0;
        $order_item_details_string = '';
        $total_quantity = 0;
        $order_item_id_placeholder = 1;
        $cart_items_to_order = [];

        if ($is_single_item_order) {
            // Logic for single-item order
            $item_id = filter_var($_POST['item_id'] ?? null, FILTER_VALIDATE_INT);
            $item_name = filter_var($_POST['item_name'] ?? 'Selected Item', FILTER_SANITIZE_STRING);
            $item_price = filter_var($_POST['item_price'] ?? 0.00, FILTER_VALIDATE_FLOAT);
            $quantity = filter_var($_POST['quantity'] ?? 1, FILTER_VALIDATE_INT);
            $subtotal = $item_price * $quantity;
            
            $total_price_from_db = $subtotal;
            $order_item_details_string .= "Item: " . $item_name . " (Qty: " . $quantity . ", Subtotal: ₹" . number_format($subtotal, 2) . ") ";
            $cart_items_to_order[] = ['item_name' => $item_name, 'quantity' => $quantity];
            $total_quantity = $quantity;

        } else {
            // Logic for all-items-in-cart order
            $stmt_cart = $conn->prepare("SELECT uc.item_id, uc.quantity, i.name, i.price FROM user_carts uc JOIN items i ON uc.item_id = i.id WHERE uc.user_id = ?");
            if ($stmt_cart === false) {
                echo json_encode(["success" => false, "message" => "Database error preparing cart query: " . $conn->error]);
                $conn->close();
                exit;
            }
            $stmt_cart->bind_param("i", $user_id);
            $stmt_cart->execute();
            $result_cart = $stmt_cart->get_result();

            if ($result_cart->num_rows === 0) {
                echo json_encode(["success" => false, "message" => "Your cart is empty. Nothing to order."]);
                $stmt_cart->close();
                $conn->close();
                exit;
            }

            while ($cart_item = $result_cart->fetch_assoc()) {
                $subtotal = $cart_item['price'] * $cart_item['quantity'];
                $total_price_from_db += $subtotal;
                $order_item_details_string .= "Item: " . $cart_item['name'] . " (Qty: " . $cart_item['quantity'] . ", Subtotal: ₹" . number_format($subtotal, 2) . ") ";
                $cart_items_to_order[] = ['item_name' => $cart_item['name'], 'quantity' => $cart_item['quantity']];
                $total_quantity += $cart_item['quantity'];
            }
            $stmt_cart->close();
        }
        
        $extra_charge = 2.00;
        $final_price = $total_price_from_db + $extra_charge;
        
        $stmt = $conn->prepare("INSERT INTO delivery_items (user_id, item_id, item_name, user_name, user_phone, quantity, total_price, payment_mode, delivery_location, particular_location, delivery_date, delivery_time, payment_status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        if (!$stmt) {
            echo json_encode(["success" => false, "message" => "Database error preparing order insert: " . $conn->error]);
            $conn->close();
            exit;
        }
        $stmt->bind_param("iissisdssssss", $user_id, $order_item_id_placeholder, $order_item_details_string, $user_name, $user_phone, $total_quantity, $final_price, $payment_mode, $location, $particular_location, $delivery_date, $delivery_time, $payment_status);

        if ($stmt->execute()) {
            $response['success'] = true;
            $response['message'] = "Payment verified and order placed successfully!";

            if (!$is_single_item_order) {
                $stmt_clear_cart = $conn->prepare("DELETE FROM user_carts WHERE user_id = ?");
                if ($stmt_clear_cart) {
                    $stmt_clear_cart->bind_param("i", $user_id);
                    $stmt_clear_cart->execute();
                    $stmt_clear_cart->close();
                }
            }

            $full_address = ($particular_location) ? $location . ' (' . $particular_location . ')' : $location;
            $stmt_update_user_address = $conn->prepare("UPDATE users SET last_delivery_address = ?, phone = ? WHERE id = ?");
            if ($stmt_update_user_address) {
                $stmt_update_user_address->bind_param("ssi", $full_address, $user_phone, $user_id);
                $stmt_update_user_address->execute();
                $stmt_update_user_address->close();
            }
        } else {
            $response['success'] = false;
            $response['message'] = "Error placing order after verification: " . $stmt->error;
        }
        $stmt->close();
    } else {
        $response['success'] = false;
        $response['message'] = "Invalid action.";
    }

    echo json_encode($response);
    $conn->close();
    exit;
}
else if ($_SERVER["REQUEST_METHOD"] == "GET" && isset($_GET['action']) && $_GET['action'] === 'refresh_captcha') {
    header('Content-Type: application/json');
    $captcha_number = generateCaptcha();
    echo json_encode(["captcha" => $captcha_number]);
    $conn->close();
    exit;
}

// =======================================================
// HTML DISPLAY SECTION (for initial page load)
// =======================================================
$is_single_item_order = ($_SERVER["REQUEST_METHOD"] == "GET" && isset($_GET['itemId']));
$is_cart_order = !isset($_GET['itemId']);

$items_to_display = [];
$total_price_for_display = 0;
$user_id = $_SESSION['user_id'] ?? null;
$item_id = null;
$item_name = '';
$item_price = 0;
$quantity = 0;

if ($user_id) {
    if ($is_single_item_order) {
        // Fetch single item from URL parameters
        $item_id = filter_var($_GET['itemId'] ?? null, FILTER_VALIDATE_INT);
        $quantity = filter_var($_GET['quantity'] ?? 1, FILTER_VALIDATE_INT);
        
        $stmt = $conn->prepare("SELECT id, name, price, image_url FROM items WHERE id = ?");
        $stmt->bind_param("i", $item_id);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($item = $result->fetch_assoc()) {
            $item_name = $item['name'];
            $item_price = $item['price'];
            $subtotal = $item_price * $quantity;
            $total_price_for_display = $subtotal;
            $items_to_display[] = [
                'id' => $item_id,
                'name' => $item_name,
                'price' => $item_price,
                'image_url' => $item['image_url'],
                'quantity' => $quantity,
                'subtotal' => $subtotal
            ];
        }
        $stmt->close();
    } else {
        // Fetch all items from the user's cart for display
        $stmt_cart = $conn->prepare("SELECT uc.item_id, uc.quantity, i.name, i.price, i.image_url FROM user_carts uc JOIN items i ON uc.item_id = i.id WHERE uc.user_id = ?");
        if ($stmt_cart) {
            $stmt_cart->bind_param("i", $user_id);
            $stmt_cart->execute();
            $result = $stmt_cart->get_result();
            while ($item = $result->fetch_assoc()) {
                $subtotal = $item['price'] * $item['quantity'];
                $total_price_for_display += $subtotal;
                $items_to_display[] = [
                    'id' => $item['item_id'],
                    'name' => $item['name'],
                    'price' => $item['price'],
                    'image_url' => $item['image_url'],
                    'quantity' => $item['quantity'],
                    'subtotal' => $subtotal
                ];
            }
            $stmt_cart->close();
        }
    }
}

$extra_charge = 2.00;
$final_price = $total_price_for_display + $extra_charge;

$last_address = '';
$user_phone_db = '';
$last_particular_location = '';

if ($user_id !== null && $user_id > 0) {
    $stmt = $conn->prepare("SELECT last_delivery_address, phone, email FROM users WHERE id = ?");
    if ($stmt) {
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($row = $result->fetch_assoc()) {
            $full_address_db = $row['last_delivery_address'] ?? '';
            $address_parts = explode('(', $full_address_db, 2);
            $last_address = trim($address_parts[0]);
            $last_particular_location = isset($address_parts[1]) ? trim(str_replace(')', '', $address_parts[1])) : '';
            $user_phone_db = $row['phone'] ?? '';
        }
        $stmt->close();
    }
}

$captcha_number = generateCaptcha();
$conn->close();
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PLACE ORDER</title>
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml;utf8,%3Csvg%20xmlns%3D%22http%3A%2F%2Fwww.w3.org%2F2000%2Fsvg%22%20viewBox%3D%220%200%2024%2024%22%3E%3Cpath%20fill%3D%22%23f1600a%22%20d%3D%22M16.84%2C11.63A3%2C3%2C0%2C0%2C0%2C19%2C10.75l2.83-2.83a1%2C1%2C0%2C0%2C0%2C0-1.41%2C1%2C1%2C0%2C0%2C0-1.42%2C0L17.55%2C9.33a1%2C1%2C0%2C0%2C1-1.42%2C0h0L19.67%2C5.8a1%2C1%2C0%2C1%2C0-1.42-1.42L14.72%2C7.92a1%2C1%2C0%2C0%2C1%2C0-1.41l2.83-2.83a1%2C1%2C0%2C1%2C0-1.42-1.42L13.3%2C5.09a3%2C3%2C0%2C0%2C0%2C0%2C4.24h0L12%2C10.62%2C3.73%2C2.32l-.1-.06a.71.71%2C0%2C0%2C0-.17-.11l-.18-.07L3.16%2C2H3.09l-.2%2C0a.57.57%2C0%2C0%2C0-.18%2C0%2C.7.7%2C0%2C0%2C0-.17.09l-.16.1-.07%2C0-.06.1a1%2C1%2C0%2C0%2C0-.11.17%2C1.07%2C1.07%2C0%2C0%2C0-.07.19s0%2C.07%2C0%2C.11a11%2C11%2C0%2C0%2C0%2C3.11%2C9.34l2.64%2C2.63-5.41%2C5.4a1%2C1%2C0%2C0%2C0%2C0%2C1.42%2C1%2C1%2C0%2C0%2C0%2C.71.29%2C1%2C1%2C0%2C0%2C0%2C.71-.29L9.9%2C15.57h0l2.83-2.83h0l2-2A3%2C3%2C0%2C0%2C0%2C16.84%2C11.63ZM9.19%2C13.45%2C6.56%2C10.81A9.06%2C9.06%2C0%2C0%2C1%2C4%2C5.4L10.61%2C12Zm6.24.57A1%2C1%2C0%2C0%2C0%2C14%2C15.44l6.3%2C6.3A1%2C1%2C0%2C0%2C0%2C21%2C22a1%2C1%2C0%2C0%2C0%2C.71-.29%2C1%2C1%2C0%2C0%2C0%2C0-1.42Z%22%20class%3D%22color000000%20svgShape%22%2F%3E%3C%2Fsvg%3E">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background-color: rgba(255, 166, 0, 0.831);
            margin: 0;
            color: #333;
            line-height: 1.6;
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
            box-sizing: border-box;
            padding: 20px;
        }

        .container {
            width: 90%;
            max-width: 600px;
            background-color: #fff;
            padding: 30px;
            border-radius: 12px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
            text-align: center;
        }
        
        .header-image {
            max-width: 100%;
            height: auto;
            margin-bottom: 20px;
        }

        .logo {
            width: 100px;
            height: auto;
            margin-bottom: 20px;
            border: 2px solid #ddd;
            border-radius: 8px;
        }
        
        h2 {
            font-size: 1.5em;
            margin-top: 30px;
            color: #333;
            border-bottom: 1px solid #ddd;
            padding-bottom: 10px;
        }

        .payment-btn {
            background-color: #f0f0f0;
            color: #333;
            border: 1px solid #ddd;
            padding: 12px 25px;
            font-size: 1.1em;
            border-radius: 25px;
            cursor: pointer;
            transition: all 0.3s ease;
            margin: 10px 5px;
            min-width: 150px;
        }
        .payment-btn:hover {
            background-color: #e0e0e0;
        }
        .payment-btn.selected {
            background-color: #4CAF50;
            color: white;
            border-color: #4CAF50;
        }

        .payment-card {
            background-color: #f8f9fa;
            border-radius: 8px;
            margin-top: 20px;
            text-align: left;
            overflow: hidden;
            border: 1px solid #e9ecef;
        }
        .collapsible {
            background-color: #fefefe;
            color: #333;
            cursor: pointer;
            padding: 18px;
            width: 100%;
            border: none;
            text-align: left;
            outline: none;
            font-size: 1.2em;
            transition: background-color 0.2s ease;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .collapsible:hover {
            background-color: #f0f0f0;
        }
        .collapsible.active i {
            transform: rotate(180deg);
        }
        .content {
            padding: 0 18px;
            max-height: 0;
            overflow: hidden;
            transition: max-height 0.3s ease-in-out;
            text-align: center;
        }
        .scanner {
            width: 150px;
            height: auto;
            margin: 10px auto;
            display: block;
        }
        .upi-details {
            font-size: 1.1em;
            color: #555;
            margin-top: 10px;
        }
        .total-amount {
            font-size: 1.5em;
            font-weight: bold;
            color: #FF5722;
            margin: 10px 0;
        }
        .pay-with-phonepe-btn {
            background-color: #673AB7;
            color: white;
            border: none;
            padding: 12px 25px;
            font-size: 1.1em;
            border-radius: 25px;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-block;
            margin-top: 15px;
        }
        .pay-with-phonepe-btn:hover {
            background-color: #512DA8;
            transform: translateY(-2px);
            box-shadow: 0 2px 5px rgba(0,0,0,0.2);
        }

        #location, #particular-location, #user-phone, #captcha-input, #otp-input {
            width: 100%;
            padding: 10px;
            border-radius: 5px;
            border: 1px solid #ccc;
            box-sizing: border-box;
            margin-top: 10px;
            font-size: 1em;
        }
        
        .order-summary {
            text-align: left;
            padding: 10px 0;
        }
        .order-summary strong {
            color: #FF5722;
        }
        .delivery-charge-info {
            font-style: italic;
            color: #888;
            font-size: 0.9em;
            margin-top: 5px;
        }
        
        #b1 {
            background-color: #FF5722;
            border: none;
            padding: 10px 20px;
            border-radius: 25px;
            cursor: pointer;
            transition: all 0.3s ease;
            margin-top: 20px;
            font-size: 1.2em;
            color: white;
            font-weight: bold;
        }
        #b1:hover {
            background-color: #E64A19;
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(0,0,0,0.2);
        }

        footer {
            margin-top: 30px;
            text-align: center;
            font-size: 0.9em;
            color: #666;
        }
        
        .popup-overlay {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0,0,0,0.5);
            justify-content: center;
            align-items: center;
            z-index: 200;
        }
        .popup-content {
            background-color: white;
            padding: 40px;
            border-radius: 12px;
            text-align: center;
            box-shadow: 0 8px 30px rgba(0,0,0,0.3);
            max-width: 400px;
            animation: popIn 0.3s ease-out;
        }
        .popup-content.verification-form {
            padding: 20px;
        }
        .popup-content.verification-form input {
            width: 100%;
            padding: 10px;
            margin: 10px 0;
            border: 1px solid #ccc;
            border-radius: 5px;
            box-sizing: border-box;
        }
        .popup-content.verification-form button {
            width: 100%;
        }

        @keyframes popIn {
            from { opacity: 0; transform: scale(0.8); }
            to { opacity: 1; transform: scale(1); }
        }
        .popup-content h2 {
            color: #4CAF50;
            margin-bottom: 20px;
            border-bottom: none;
        }
        #b2, .verify-btn {
            background-color: #03A9F4;
            color: white;
            border: none;
            padding: 10px 20px;
            border-radius: 20px;
            cursor: pointer;
        }
        #b2:hover, .verify-btn:hover {
            background-color: #0288D1;
        }

        .delivery-inputs {
            display: flex;
            gap: 10px;
            margin-top: 10px;
            width: 100%;
            justify-content: center;
        }
        .delivery-inputs input {
            width: 48%;
            padding: 10px;
            border-radius: 5px;
            border: 1px solid #ccc;
            box-sizing: border-box;
            font-size: 1em;
        }
        
        .captcha-container {
            margin-top: 20px;
            text-align: center;
        }

        .captcha-display {
            display: inline-block;
            background-color: #f0f0f0;
            padding: 5px 15px;
            border-radius: 5px;
            border: 1px solid #ddd;
            font-size: 1.2em;
            font-weight: bold;
            letter-spacing: 2px;
            color: #555;
            vertical-align: middle;
            user-select: none;
        }
        
        @media (max-width: 600px) {
            .delivery-inputs {
                flex-direction: column;
                gap: 5px;
            }
            .delivery-inputs input {
                width: 100%;
            }
            .pay-with-phonepe-btn {
                display: block;
                width: 100%;
            }
        }
    </style>
</head>
<body>
    <div class="div1">
        <div class="container">
            <img id="header-img" src="https://tse2.mm.bing.net/th/id/OIP.BYF23uxgYmjhH5mmFtY8OwHaEK?pid=Api&P=0&h=180" alt="Payments Header" class="header-image">
            
            <h2>Order Summary</h2>
            <div class="order-summary">
                <?php if (empty($items_to_display)): ?>
                    <p>Your cart is empty. Please go back and add items.</p>
                <?php else: ?>
                    <ul style="list-style-type: none; padding: 0;">
                        <?php foreach ($items_to_display as $item): ?>
                            <li>
                                <strong><?php echo htmlspecialchars($item['name']); ?></strong> - Qty: <?php echo htmlspecialchars($item['quantity']); ?> 
                                (₹<?php echo number_format($item['price'], 2); ?> each)
                                <strong>Subtotal:</strong> ₹<?php echo number_format($item['subtotal'], 2); ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                    <hr>
                    <p>Subtotal: ₹<?php echo number_format($total_price_for_display, 2); ?></p>
                    <p class="delivery-charge-info">+ ₹<?php echo number_format($extra_charge, 2); ?> for delivery charge.</p>
                    <p><strong>Total to Pay:</strong> ₹<strong class="total-price-display"><?php echo number_format($final_price, 2); ?></strong></p>
                <?php endif; ?>
            </div>

            <h2>Mode of Payment:</h2>
            <button class="payment-btn selected" id="codBtn">Cash On Delivery (COD)</button>
            <button class="payment-btn" id="onlinePayBtn">Online Payment</button>

            <div class="payment-card" id="online-payment-card">
                <button class="collapsible">PhonePe Scanner <i class="fas fa-chevron-down"></i></button>
                <div class="content">
                    <h1>PhonePe is currently unavailable. Please choose Cash on Delivery</h1>
                    <img src="(../img/phonepey.jpg)" alt="PhonePe Scanner" class="scanner">
                    <p class="total-amount">Final Amount: ₹<?php echo number_format($final_price, 2); ?></p>
                    <a id="phonepe-deep-link" href="upi://pay?pa=burrisairam7@ybl&pn=SAIRAM&am=<?php echo sprintf('%.2f', $final_price); ?>&cu=INR" class="pay-with-phonepe-btn">Pay with PhonePe</a>
                    <p class="upi-details">UPI ID: burrisairam7@ybl</p>
                </div>
            </div>

            <form id="orderForm">
                <?php if ($is_single_item_order): ?>
                    <input type="hidden" name="is_single_item_order" value="1">
                    <input type="hidden" name="item_id" value="<?php echo htmlspecialchars($item_id); ?>">
                    <input type="hidden" name="item_name" value="<?php echo htmlspecialchars($item_name); ?>">
                    <input type="hidden" name="item_price" value="<?php echo htmlspecialchars($item_price); ?>">
                    <input type="hidden" name="quantity" value="<?php echo htmlspecialchars($quantity); ?>">
                <?php endif; ?>
                <input type="hidden" id="paymentModeInput" name="payment_mode" value="COD">

                <h2>Delivery Address:</h2>
                <input type="text" id="location" name="location" placeholder="Country, State, District, Mandal, Pincode" value="<?php echo htmlspecialchars($last_address); ?>" required>
                <input type="text" id="particular-location" name="particular_location" placeholder="Town, Center, Door Number" class="text-input" value="<?php echo htmlspecialchars($last_particular_location); ?>" required>
                
                <h2>Contact Number:</h2>
                <input type="tel" id="user-phone" name="user_phone" placeholder="Enter your phone number" value="<?php echo htmlspecialchars($user_phone_db); ?>" required>

                <h2>Delivery Date & Time:</h2>
                <div class="delivery-inputs">
                    <input type="date" id="delivery-date" name="delivery_date" required>
                    <input type="time" id="delivery-time" name="delivery_time" required>
                </div>
                <br>
                
                <div class="captcha-container" id="captcha-container">
                    <label for="captcha-input">Enter the number shown below:</label>
                    <div id="captcha-display" class="captcha-display"><?php echo htmlspecialchars($captcha_number); ?></div>
                    <button id="refresh-captcha" type="button" style="margin-left: 10px;">Refresh</button><br>
                    <input type="text" id="captcha-input" name="captcha_input" placeholder="Enter captcha" required />
                </div>
                
                <button id="b1" type="submit">Place Order</button>
            </form>
        </div>
        <footer>
            <p>Contact us: support@canteenapp.com | © 2024 Canteen App</p>
        </footer>
    </div>
    
    <div class="popup-overlay" id="otp-verification-overlay">
        <div class="popup-content verification-form">
            <h2>Verify Your Order</h2>
            <p>An OTP has been sent to your registered email address. Please enter it below.</p>
            <input type="text" id="otp-input" placeholder="Enter OTP" required>
            <button class="verify-btn" id="verify-otp-btn">Verify OTP</button>
        </div>
    </div>
    
    <div class="popup-overlay" id="popup-overlay">
        <div class="popup-content" id="popup-content">
            <h2 id="popup-title"></h2>
            <p id="popup-message"></p>
            <button id="b2" onclick="closePopup()">Close</button>
        </div>
    </div>

    <div class="popup-overlay" id="verification-overlay">
        <div class="popup-content verification-form">
            <h2>Payment Verification</h2>
            <p>Please complete your payment on PhonePe for <strong class="total-price-display">₹<?php echo number_format($final_price, 2); ?></strong>.</p>
            <p>Then enter the transaction ID below to verify your order.</p>
            <input type="text" id="transaction-id-input" placeholder="Enter PhonePe Transaction ID" required>
            <button class="verify-btn" id="verify-payment-btn">Verify Payment</button>
        </div>
    </div>
    
    <script>
document.addEventListener('DOMContentLoaded', function() {
    const codBtn = document.getElementById('codBtn');
    const onlinePayBtn = document.getElementById('onlinePayBtn');
    const onlinePaymentCard = document.getElementById('online-payment-card');
    const collapsibleBtn = document.querySelector('.collapsible');
    const collapsibleContent = document.querySelector('.content');
    const orderForm = document.getElementById('orderForm');
    const paymentModeInput = document.getElementById('paymentModeInput');
    const popupOverlay = document.getElementById('popup-overlay');
    const popupContent = document.getElementById('popup-content');
    const popupTitle = document.getElementById('popup-title');
    const popupMessage = document.getElementById('popup-message');
    const captchaDisplay = document.getElementById('captcha-display');
    const captchaInput = document.getElementById('captcha-input');
    const refreshCaptchaBtn = document.getElementById('refresh-captcha');
    const locationInput = document.getElementById('location');
    const particularLocationInput = document.getElementById('particular-location');
    const deliveryDateInput = document.getElementById('delivery-date');
    const deliveryTimeInput = document.getElementById('delivery-time');
    const verificationOverlay = document.getElementById('verification-overlay');
    const transactionIdInput = document.getElementById('transaction-id-input');
    const verifyPaymentBtn = document.getElementById('verify-payment-btn');
    const otpVerificationOverlay = document.getElementById('otp-verification-overlay');
    const otpInput = document.getElementById('otp-input');
    const verifyOtpBtn = document.getElementById('verify-otp-btn');
    const placeOrderBtn = document.getElementById('b1');

    let selectedPaymentMode = 'COD';
    
    const isSingleItemOrder = document.querySelector('input[name="is_single_item_order"]') !== null;
    if (isSingleItemOrder && orderForm.is_cart_order) {
        orderForm.is_cart_order.remove();
    }

    const today = new Date();
    const year = today.getFullYear();
    const month = (today.getMonth() + 1).toString().padStart(2, '0');
    const day = today.getDate().toString().padStart(2, '0');
    deliveryDateInput.setAttribute('min', `${year}-${month}-${day}`);
    deliveryDateInput.value = `${year}-${month}-${day}`;
    deliveryTimeInput.value = '13:00';

    codBtn.classList.add('selected');
    paymentModeInput.value = selectedPaymentMode;
    onlinePaymentCard.style.display = 'none'; // Ensure it's hidden on load

    codBtn.addEventListener('click', () => {
        codBtn.classList.add('selected');
        onlinePayBtn.classList.remove('selected');
        selectedPaymentMode = 'COD';
        paymentModeInput.value = selectedPaymentMode;
        onlinePaymentCard.style.display = 'none';
        collapsibleBtn.classList.remove('active');
        collapsibleContent.style.maxHeight = '0px';
    });

    onlinePayBtn.addEventListener('click', () => {
        onlinePayBtn.classList.add('selected');
        codBtn.classList.remove('selected');
        selectedPaymentMode = 'Online Payment';
        paymentModeInput.value = selectedPaymentMode;
        onlinePaymentCard.style.display = 'block';
    });
    
    collapsibleBtn.addEventListener('click', () => {
        collapsibleBtn.classList.toggle('active');
        if (collapsibleBtn.classList.contains('active')) {
            collapsibleContent.style.maxHeight = collapsibleContent.scrollHeight + "px";
        } else {
            collapsibleContent.style.maxHeight = "0px";
        }
    });

    function showPopup(title, message, isSuccess) {
        popupTitle.textContent = title;
        popupMessage.textContent = message;
        popupTitle.style.color = isSuccess ? '#4CAF50' : '#dc3545';
        popupOverlay.style.display = 'flex';
        document.getElementById('b2').style.display = 'inline-block';
    }
    
    function showLoadingPopup() {
        popupTitle.textContent = "Wait...";
        popupMessage.textContent = "OTP is on process.";
        popupTitle.style.color = '#FF5722';
        popupOverlay.style.display = 'flex';
        document.getElementById('b2').style.display = 'none';
    }

    function resetButtonState() {
        placeOrderBtn.disabled = false;
        placeOrderBtn.textContent = 'Place Order';
        popupOverlay.style.display = 'none';
    }

    window.closePopup = function() {
        popupOverlay.style.display = 'none';
        if (popupTitle.textContent === 'Success!') {
            window.location.href = 'selecters.php';
        }
    }
    
    refreshCaptchaBtn.addEventListener('click', async () => {
        try {
            const response = await fetch('payment.php?action=refresh_captcha');
            if (!response.ok) {
                throw new Error('Network response was not ok.');
            }
            const data = await response.json();
            captchaDisplay.textContent = data.captcha;
            captchaInput.value = '';
        } catch (error) {
            console.error('Error refreshing captcha:', error);
            showPopup('Error!', 'Failed to refresh captcha. Please reload the page.', false);
        }
    });

    orderForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        
        placeOrderBtn.disabled = true;
        placeOrderBtn.textContent = 'Wait... Sending OTP';
        showLoadingPopup();
        
        const formData = new FormData(orderForm);
        formData.append('action', 'send_otp');
        
        try {
            const response = await fetch('payment.php', {
                method: 'POST',
                body: formData
            });

            const data = await response.json();
            resetButtonState();

            if (data.success) {
                otpVerificationOverlay.style.display = 'flex';
            } else {
                showPopup('Error!', data.message, false);
                if (data.message.includes('captcha')) {
                    const captchaResponse = await fetch('payment.php?action=refresh_captcha');
                    if (captchaResponse.ok) {
                        const newCaptchaData = await captchaResponse.json();
                        captchaDisplay.textContent = newCaptchaData.captcha;
                    }
                    captchaInput.value = '';
                }
            }
        } catch (error) {
            console.error('Error submitting order:', error);
            showPopup('Error!', 'An error occurred while placing the order.', false);
            resetButtonState();
        }
    });

    verifyOtpBtn.addEventListener('click', async () => {
        const otp = otpInput.value;
        if (!otp) {
            alert('Please enter the OTP.');
            return;
        }
        
        verifyOtpBtn.disabled = true;
        verifyOtpBtn.textContent = 'Verifying...';

        const formData = new FormData(orderForm);
        formData.append('action', 'verify_otp');
        formData.append('user_otp', otp);

        try {
            const response = await fetch('payment.php', {
                method: 'POST',
                body: formData
            });

            if (!response.ok) {
                throw new Error(`HTTP error! status: ${response.status}`);
            }
            const data = await response.json();
            
            otpVerificationOverlay.style.display = 'none';
            verifyOtpBtn.disabled = false;
            verifyOtpBtn.textContent = 'Verify OTP';

            if (data.success) {
                showPopup('Success!', data.message, true);
                setTimeout(() => window.location.href = 'selecters.php', 2000);
            } else {
                showPopup('Error!', data.message, false);
            }
        } catch (error) {
            console.error('Error verifying OTP:', error);
            otpVerificationOverlay.style.display = 'none';
            showPopup('Error!', 'An error occurred while verifying your OTP.', false);
            verifyOtpBtn.disabled = false;
            verifyOtpBtn.textContent = 'Verify OTP';
        }
    });

    verifyPaymentBtn.addEventListener('click', async () => {
        const transactionId = transactionIdInput.value.trim();
        if (!transactionId) {
            alert('Please enter a transaction ID.');
            return;
        }

        verifyPaymentBtn.disabled = true;
        verifyPaymentBtn.textContent = 'Verifying...';

        const formData = new FormData(orderForm);
        formData.append('action', 'verify_payment');
        formData.append('transaction_id', transactionId);

        try {
            const response = await fetch('payment.php', {
                method: 'POST',
                body: formData
            });

            if (!response.ok) {
                throw new Error(`HTTP error! status: ${response.status}`);
            }
            const data = await response.json();

            verificationOverlay.style.display = 'none';
            verifyPaymentBtn.disabled = false;
            verifyPaymentBtn.textContent = 'Verify Payment';

            if (data.success) {
                showPopup('Success!', data.message, true);
                setTimeout(() => window.location.href = 'selecters.php', 2000);
            } else {
                showPopup('Error!', data.message, false);
            }
        } catch (error) {
            console.error('Error verifying payment:', error);
            verificationOverlay.style.display = 'none';
            showPopup('Error!', 'An error occurred during payment verification.', false);
            verifyPaymentBtn.disabled = false;
            verifyPaymentBtn.textContent = 'Verify Payment';
        }
    });
});
</script>
</body>
</html> 