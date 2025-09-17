<?php
// cart.php
// Handles shopping cart logic: adding items, displaying cart, etc.

session_start(); // VERY IMPORTANT: Start the session at the top

// Enable error reporting for debugging (REMOVE OR DISABLE IN PRODUCTION)
ini_set('display_errors', 1);
error_reporting(E_ALL);

// Database connection (You might want to put this in a separate config.php and include it)
// New (InfinityFree) credentials
$host = "localhost";
$user = "root";
$pass = "root";
$db = "canteen";
$conn = new mysqli($host, $user, $pass, $db);

if ($conn->connect_error) {
    error_log("Database connection failed in cart.php: " . $conn->connect_error);
    if (isset($_POST['action']) || isset($_POST['add_to_cart'])) {
        header('Content-Type: application/json');
        die(json_encode(["success" => false, "message" => "Server error: Could not connect to database for cart operations."]));
    }
    die("Error: Could not connect to database.");
}

// Ensure a user is identified (logged in or guest) for cart operations
$user_id = $_SESSION['user_id'] ?? null;
$is_guest = $_SESSION['isGuest'] ?? false;

// Redirect to login if not logged in and not a guest (e.g., direct access to cart.php)
// If guest, and no user_id is set yet (should be set to 0 by selecters.php or login.php)
if ($user_id === null && !$is_guest) {
    header('Location: selecters.php'); // Redirect to main page for login
    exit();
}
// If it's a guest, and user_id is not 0 (should be set by login/selecters on guest login)
if ($is_guest && $user_id === null) {
    $_SESSION['user_id'] = 0; // Assign guest ID (make sure ID 0 exists in users table)
    $user_id = 0;
}


// Function to sync $_SESSION['cart'] from the database for the current user
function syncCartFromDatabase($conn, $user_id) {
    if ($user_id === null) {
        $_SESSION['cart'] = [];
        return;
    }

    $stmt = $conn->prepare("SELECT item_id, quantity FROM user_carts WHERE user_id = ?");
    if (!$stmt) {
        error_log("Failed to prepare syncCartFromDatabase in cart.php: " . $conn->error);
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

// Ensure session cart is loaded from database for display or if user just logged in/became guest
// This runs on GET requests to cart.php or after any modification action is processed below.
if ($_SERVER["REQUEST_METHOD"] === "GET") {
    syncCartFromDatabase($conn, $user_id);
}


// =======================================================
// Handle ALL AJAX POST Requests
// =======================================================
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    header('Content-Type: application/json');

    $action = $_POST['action'] ?? null;

    // Determine action. 'add_to_cart' comes directly, others via 'action' parameter.
    if (isset($_POST['add_to_cart'])) {
        $action = 'add_to_cart';
    }

    if ($user_id === null) { // Ensure user is identified for DB operations
        echo json_encode(["success" => false, "message" => "User not identified for cart operations. Please log in."]);
        $conn->close();
        exit();
    }

    switch ($action) {
        case 'add_to_cart':
            $product_id = filter_var($_POST['product_id'] ?? '', FILTER_VALIDATE_INT);
            $quantity = filter_var($_POST['quantity'] ?? 1, FILTER_VALIDATE_INT);

            if ($product_id === false || $product_id <= 0 || $quantity === false || $quantity <= 0) {
                echo json_encode(["success" => false, "message" => "Invalid product ID or quantity."]);
                break;
            }

            // Check if product exists in 'items' table
            $stmt = $conn->prepare("SELECT id FROM items WHERE id = ?");
            if (!$stmt) {
                echo json_encode(["success" => false, "message" => "Database error preparing product check."]);
                break;
            }
            $stmt->bind_param("i", $product_id);
            $stmt->execute();
            $result = $stmt->get_result();
            if ($result->num_rows === 0) {
                echo json_encode(["success" => false, "message" => "Product not found."]);
                $stmt->close();
                break;
            }
            $stmt->close();

            // Insert or update in user_carts table
            // ON DUPLICATE KEY UPDATE will handle existing items: it will add the new quantity to the existing one.
            $stmt = $conn->prepare("INSERT INTO user_carts (user_id, item_id, quantity) VALUES (?, ?, ?)
                                     ON DUPLICATE KEY UPDATE quantity = quantity + VALUES(quantity)");
            if (!$stmt) {
                echo json_encode(["success" => false, "message" => "Database error preparing add to cart: " . $conn->error]);
                break;
            }
            $stmt->bind_param("iii", $user_id, $product_id, $quantity);
            if ($stmt->execute()) {
                syncCartFromDatabase($conn, $user_id); // Re-sync session cart after DB update
                echo json_encode(["success" => true, "message" => "Item added to cart successfully!", "cart_items_count" => array_sum($_SESSION['cart'])]);
            } else {
                echo json_encode(["success" => false, "message" => "Failed to add item to database cart: " . $stmt->error]);
            }
            $stmt->close();
            break;

        case 'update_cart_quantity':
            $product_id = filter_var($_POST['product_id'] ?? '', FILTER_VALIDATE_INT);
            $update_type = $_POST['update_type'] ?? ''; // 'increment' or 'decrement' (matches JS)

            if ($product_id === false || $product_id <= 0 || !in_array($update_type, ['increment', 'decrement'])) {
                echo json_encode(["success" => false, "message" => "Invalid product ID or update type."]);
                break;
            }

            // Get current quantity from DB
            $current_quantity = 0;
            $stmt_get_qty = $conn->prepare("SELECT quantity FROM user_carts WHERE user_id = ? AND item_id = ?");
            if ($stmt_get_qty) {
                $stmt_get_qty->bind_param("ii", $user_id, $product_id);
                $stmt_get_qty->execute();
                $result_qty = $stmt_get_qty->get_result();
                if ($row_qty = $result_qty->fetch_assoc()) {
                    $current_quantity = $row_qty['quantity'];
                }
                $stmt_get_qty->close();
            }

            $new_quantity = $current_quantity;
            if ($update_type === 'increment') {
                $new_quantity++;
            } elseif ($update_type === 'decrement') {
                $new_quantity--;
            }

            if ($new_quantity <= 0) {
                // Remove item if quantity becomes 0 or less
                $stmt = $conn->prepare("DELETE FROM user_carts WHERE user_id = ? AND item_id = ?");
                if (!$stmt) {
                    echo json_encode(["success" => false, "message" => "Database error preparing remove item: " . $conn->error]);
                    break;
                }
                $stmt->bind_param("ii", $user_id, $product_id);
                if ($stmt->execute()) {
                    syncCartFromDatabase($conn, $user_id); // Re-sync session cart
                    echo json_encode(["success" => true, "message" => "Item removed from cart."]);
                } else {
                    echo json_encode(["success" => false, "message" => "Failed to remove item from database cart: " . $stmt->error]);
                }
                $stmt->close();
            } else {
                // Update quantity in database
                $stmt = $conn->prepare("UPDATE user_carts SET quantity = ? WHERE user_id = ? AND item_id = ?");
                if (!$stmt) {
                    echo json_encode(["success" => false, "message" => "Database error preparing update quantity: " . $conn->error]);
                    break;
                }
                $stmt->bind_param("iii", $new_quantity, $user_id, $product_id);
                if ($stmt->execute()) {
                    syncCartFromDatabase($conn, $user_id); // Re-sync session cart
                    echo json_encode(["success" => true, "message" => "Cart quantity updated to " . $new_quantity . "."]);
                } else {
                    echo json_encode(["success" => false, "message" => "Failed to update quantity in database cart: " . $stmt->error]);
                }
                $stmt->close();
            }
            break;

        case 'remove_from_cart':
            $product_id = filter_var($_POST['product_id'] ?? '', FILTER_VALIDATE_INT);
            if ($product_id === false || $product_id <= 0) {
                echo json_encode(["success" => false, "message" => "Invalid product ID."]);
                break;
            }

            $stmt = $conn->prepare("DELETE FROM user_carts WHERE user_id = ? AND item_id = ?");
            if (!$stmt) {
                echo json_encode(["success" => false, "message" => "Database error preparing remove item: " . $conn->error]);
                break;
            }
            $stmt->bind_param("ii", $user_id, $product_id);
            if ($stmt->execute()) {
                syncCartFromDatabase($conn, $user_id); // Re-sync session cart
                echo json_encode(["success" => true, "message" => "Item removed from cart."]);
            } else {
                echo json_encode(["success" => false, "message" => "Failed to remove item from database cart: " . $stmt->error]);
            }
            $stmt->close();
            break;

        default:
            echo json_encode(["success" => false, "message" => "Invalid cart action specified."]);
            break;
    }
    $conn->close();
    exit();
}

// Cart details for HTML display (This part runs for GET requests or if no specific POST action was handled)
$cart_items_details = [];
$total_price = 0;

if (!empty($_SESSION['cart'])) {
    $product_ids = array_keys($_SESSION['cart']);
    if (!empty($product_ids)) {
        $placeholders = implode(',', array_fill(0, count($product_ids), '?'));
        $types = str_repeat('i', count($product_ids));

        $stmt = $conn->prepare("SELECT id, name, price, image_url FROM items WHERE id IN ($placeholders)");
        if ($stmt) {
            $stmt->bind_param($types, ...$product_ids);
            $stmt->execute();
            $result = $stmt->get_result();

            while ($item = $result->fetch_assoc()) {
                $item_id = $item['id'];
                if (isset($_SESSION['cart'][$item_id])) {
                    $quantity = $_SESSION['cart'][$item_id];
                    $subtotal = $item['price'] * $quantity;
                    $total_price += $subtotal;

                    $cart_items_details[] = [
                        'id' => $item['id'],
                        'name' => $item['name'],
                        'price' => $item['price'],
                        'image_url' => $item['image_url'],
                        'quantity' => $quantity,
                        'subtotal' => $subtotal
                    ];
                }
            }
            $stmt->close();
        } else {
            error_log("Cart item details query preparation failed: " . $conn->error);
        }
    }
}

// Close connection only if it hasn't been closed by an AJAX request
if ($conn && $conn->ping()) {
    $conn->close();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Your Shopping Cart</title>
    <link rel="icon" type="image/svg+xml" href=" data:image/svg+xml;utf8,%3Csvg%20xmlns%3D%22http%3A%2F%2Fwww.w3.org%2F2000%2Fsvg%22%20viewBox%3D%220%200%2024%2024%22%3E%3Cpath%20fill%3D%22%23f1600a%22%20d%3D%22M16.84%2C11.63A3%2C3%2C0%2C0%2C0%2C19%2C10.75l2.83-2.83a1%2C1%2C0%2C0%2C0%2C0-1.41%2C1%2C1%2C0%2C0%2C0-1.42%2C0L17.55%2C9.33a1%2C1%2C0%2C0%2C1-1.42%2C0h0L19.67%2C5.8a1%2C1%2C0%2C1%2C0-1.42-1.42L14.72%2C7.92a1%2C1%2C0%2C0%2C1%2C0-1.41l2.83-2.83a1%2C1%2C0%2C1%2C0-1.42-1.42L13.3%2C5.09a3%2C3%2C0%2C0%2C0%2C0%2C4.24h0L12%2C10.62%2C3.73%2C2.32l-.1-.06a.71.71%2C0%2C0%2C0-.17-.11l-.18-.07L3.16%2C2H3.09l-.2%2C0a.57.57%2C0%2C0%2C0-.18%2C0%2C.7.7%2C0%2C0%2C0-.17.09l-.16.1-.07%2C0-.06.1a1%2C1%2C0%2C0%2C0-.11.17%2C1.07%2C1.07%2C0%2C0%2C0-.07.19s0%2C.07%2C0%2C.11a11%2C11%2C0%2C0%2C0%2C3.11%2C9.34l2.64%2C2.63-5.41%2C5.4a1%2C1%2C0%2C0%2C0%2C0%2C1.42%2C1%2C1%2C0%2C0%2C0%2C.71.29%2C1%2C1%2C0%2C0%2C0%2C.71-.29L9.9%2C15.57h0l2.83-2.83h0l2-2A3%2C3%2C0%2C0%2C0%2C16.84%2C11.63ZM9.19%2C13.45%2C6.56%2C10.81A9.06%2C9.06%2C0%2C0%2C1%2C4%2C5.4L10.61%2C12Zm6.24.57A1%2C1%2C0%2C0%2C0%2C14%2C15.44l6.3%2C6.3A1%2C1%2C0%2C0%2C0%2C21%2C22a1%2C1%2C0%2C0%2C0%2C.71-.29%2C1%2C1%2C0%2C0%2C0%2C0-1.42Z%22%20class%3D%22color000000%20svgShape%22%2F%3E%3C%2Fsvg%3E">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background-color: rgba(255, 166, 0, 0.831);
            margin: 0;
            color: #333;
            line-height: 1.6;
            display: flex;
            flex-direction: column;
            align-items: center;
            padding: 20px;
            min-height: 100vh;
            box-sizing: border-box;
        }

        .cart-container {
            background-color: #FFFFFF;
            padding: 30px;
            border-radius: 15px;
            box-shadow: 0 6px 20px rgba(0, 0, 0, 0.1);
            width: 100%;
            max-width: 800px;
            margin-top: 50px;
        }

        h1 {
            color: #FF5722;
            text-align: center;
            margin-bottom: 30px;
            font-size: 32px;
            border-bottom: 3px solid #FF5722;
            padding-bottom: 10px;
            display: inline-block;
            width: fit-content;
            margin-left: auto;
            margin-right: auto;
        }

        .empty-cart-message {
            text-align: center;
            padding: 40px 20px;
            font-size: 1.2em;
            color: #666;
        }

        .continue-shopping-btn, .checkout-btn {
            display: block;
            width: fit-content;
            margin: 20px auto;
            padding: 12px 25px;
            font-size: 1.1em;
            border-radius: 25px;
            text-decoration: none;
            text-align: center;
            transition: all 0.3s ease;
            cursor: pointer;
            border: none;
        }

        .continue-shopping-btn {
            background-color: #03A9F4;
            color: white;
        }

        .continue-shopping-btn:hover {
            background-color: #0288D1;
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.2);
        }
        
        .checkout-btn {
            background-color: #4CAF50;
            color: white;
            margin-top: 30px;
        }

        .checkout-btn:hover {
            background-color: #45a049;
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.2);
        }

        .cart-item {
            display: flex;
            align-items: center;
            margin-bottom: 20px;
            padding: 15px;
            border: 1px solid #eee;
            border-radius: 10px;
            background-color: #f9f9f9;
            box-shadow: 0 2px 5px rgba(0,0,0,0.05);
        }

        .cart-item img {
            width: 80px;
            height: 80px;
            object-fit: cover;
            border-radius: 8px;
            margin-right: 20px;
        }

        .item-details {
            flex-grow: 1;
        }

        .item-details h3 {
            margin: 0 0 5px 0;
            color: #FF5722;
            font-size: 1.2em;
        }

        .item-details p {
            margin: 0;
            color: #666;
        }

        .item-actions {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .item-actions button {
            background-color: #dc3545;
            color: white;
            border: none;
            border-radius: 5px;
            padding: 8px 12px;
            cursor: pointer;
            transition: background-color 0.2s ease;
        }

        .item-actions button:hover {
            background-color: #c82333;
        }

        .item-quantity {
            display: flex;
            align-items: center;
            border: 1px solid #ddd;
            border-radius: 5px;
            overflow: hidden;
        }

        .item-quantity button {
            background-color: #f0f0f0;
            color: #333;
            border: none;
            padding: 5px 10px;
            cursor: pointer;
            font-size: 1em;
            transition: background-color 0.2s ease;
        }

        .item-quantity button:hover {
            background-color: #e0e0e0;
        }

        .item-quantity span {
            padding: 5px 10px;
            min-width: 25px;
            text-align: center;
            border-left: 1px solid #ddd;
            border-right: 1px solid #ddd;
        }

        .cart-summary {
            border-top: 2px solid #eee;
            padding-top: 20px;
            margin-top: 30px;
            text-align: right;
            font-size: 1.3em;
            font-weight: bold;
            color: #333;
        }

        .cart-summary span {
            color: #FF5722;
            font-size: 1.1em;
        }
    </style>
</head>
<body>
    <div class="cart-container">
        <h1>Your Shopping Cart</h1>

        <?php if (empty($cart_items_details)): ?>
            <div class="empty-cart-message">
                <p>Your cart is empty. Start adding some delicious food!</p>
                <a href="selecters.php" class="continue-shopping-btn">Continue Shopping</a>
            </div>
        <?php else: ?>
            <div id="cartItemsList">
                <?php foreach ($cart_items_details as $item): ?>
                    <div class="cart-item">
                        <img src="<?php echo htmlspecialchars($item['image_url']); ?>" alt="<?php echo htmlspecialchars($item['name']); ?>">
                        <div class="item-details">
                            <h3><?php echo htmlspecialchars($item['name']); ?></h3>
                            <p>Price: ₹<?php echo number_format($item['price'], 2); ?></p>
                            <p>Subtotal: ₹<?php echo number_format($item['subtotal'], 2); ?></p>
                        </div>
                        <div class="item-actions">
                            <div class="item-quantity">
                                <button class="decrement-quantity" data-product-id="<?php echo $item['id']; ?>">-</button>
                                <span><?php echo $item['quantity']; ?></span>
                                <button class="increment-quantity" data-product-id="<?php echo $item['id']; ?>">+</button>
                            </div>
                            <button class="remove-item-btn" data-product-id="<?php echo $item['id']; ?>">Remove</button>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="cart-summary">
                Total: <span>₹<?php echo number_format($total_price, 2); ?></span>
            </div>

            <a href="payment.php" class="checkout-btn">Place Order</a>
            <a href="selecters.php" class="continue-shopping-btn">Continue Shopping</a>
        <?php endif; ?>
    </div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    console.log("[DEBUG] cart.php DOMContentLoaded fired.");

    async function sendAjaxRequest(action, data) {
        const formData = new URLSearchParams();
        for (const key in data) {
            formData.append(key, data[key]);
        }
        formData.append('action', action);

        try {
            const response = await fetch('cart.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: formData
            });
            return await response.json();
        } catch (error) {
            console.error(`Error during ${action} AJAX call:`, error);
            alert('An error occurred. Please try again.');
            return { success: false, message: 'Network error.' };
        }
    }

    document.querySelectorAll('.increment-quantity').forEach(button => {
        button.addEventListener('click', async function() {
            const productId = this.dataset.productId;
            const result = await sendAjaxRequest('update_cart_quantity', { product_id: productId, update_type: 'increment' });
            if (result.success) {
                location.reload();
            } else {
                alert(result.message);
            }
        });
    });

    document.querySelectorAll('.decrement-quantity').forEach(button => {
        button.addEventListener('click', async function() {
            const productId = this.dataset.productId;
            
            const result = await sendAjaxRequest('update_cart_quantity', { product_id: productId, update_type: 'decrement' });
            if (result.success) {
                location.reload();
            } else {
                if (result.message !== "Item removed from cart.") {
                    alert(result.message);
                }
            }
        });
    });

    document.querySelectorAll('.remove-item-btn').forEach(button => {
        button.addEventListener('click', async function() {
            const productId = this.dataset.productId;
            if (confirm('Are you sure you want to remove this item from your cart?')) {
                const result = await sendAjaxRequest('remove_from_cart', { product_id: productId });
                if (result.success) {
                    location.reload();
                } else {
                    alert(result.message);
                }
            }
        });
    });
    
    // Corrected logic for the "Place Order" button
    document.querySelector('.checkout-btn').addEventListener('click', function(e) {
        // We do not prevent the default behavior here, we let the link navigate
        // The payment.php file is now designed to handle this direct navigation and fetch cart data from the database.
    });
});
</script>
</body>
</html>