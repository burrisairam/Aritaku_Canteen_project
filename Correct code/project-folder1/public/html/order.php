<?php
// order.php
// Displays details of a single item selected from selecters.php and allows ordering/adding to cart/liking.

session_start();

ini_set('display_errors', 1);
error_reporting(E_ALL);

// =======================================================
// DATABASE CONNECTION CONFIGURATION
// New (InfinityFree) credentials
$host = "localhost";
$user = "root";
$pass = "root";
$db = "canteen";
$conn = new mysqli($host, $user, $pass, $db);

if ($conn->connect_error) {
    error_log("Database connection failed in order.php: " . $conn->connect_error);
    die("Error: Could not connect to database for item details.");
}

// =======================================================
// AJAX REQUEST HANDLING (for LIKING only, now)
// =======================================================
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['action'])) {
    header('Content-Type: application/json');

    $action = $_POST['action'];

    $user_id = $_SESSION['user_id'] ?? null;
    $item_id = filter_var($_POST['item_id'] ?? '', FILTER_VALIDATE_INT);
    $success = false;
    $message = "Invalid action.";

    if ($user_id === null || $item_id === false || $item_id <= 0) {
        echo json_encode(["success" => false, "message" => "Please log in to like items."]);
        $conn->close();
        exit();
    }
    
    if ($action === 'like') {
        $stmt = $conn->prepare("INSERT INTO likes (item_id, user_id) VALUES (?, ?)");
        if ($stmt) {
            $stmt->bind_param("ii", $item_id, $user_id);
            if ($stmt->execute()) {
                $success = true;
                $message = "Item liked successfully.";
            } else {
                if ($conn->errno == 1062) {
                    $success = false;
                    $message = "You have already liked this item.";
                } else {
                    $message = "Failed to like item: " . $stmt->error;
                }
            }
            $stmt->close();
        }
    } else if ($action === 'unlike') {
        $stmt = $conn->prepare("DELETE FROM likes WHERE item_id = ? AND user_id = ?");
        if ($stmt) {
            $stmt->bind_param("ii", $item_id, $user_id);
            if ($stmt->execute()) {
                $success = true;
                $message = "Item unliked successfully.";
            } else {
                $message = "Failed to unlike item.";
            }
            $stmt->close();
        }
    }

    $like_count = 0;
    $user_has_liked = false;
    // Recalculate like count and user has liked status after the action
    $stmt = $conn->prepare("SELECT COUNT(*) AS total_likes FROM likes WHERE item_id = ?");
    if ($stmt) {
        $stmt->bind_param("i", $item_id);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($row = $result->fetch_assoc()) {
            $like_count = $row['total_likes'];
        }
        $stmt->close();
    }
    
    $stmt = $conn->prepare("SELECT COUNT(*) AS liked FROM likes WHERE item_id = ? AND user_id = ?");
    if ($stmt) {
        $stmt->bind_param("ii", $item_id, $user_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        $user_has_liked = ($row['liked'] > 0);
        $stmt->close();
    }
    
    echo json_encode([
        "success" => $success,
        "message" => $message,
        "total_likes" => $like_count,
        "user_has_liked" => $user_has_liked
    ]);

    $conn->close();
    exit();
}

// =======================================================
// GET REQUESTS (Page load)
// =======================================================
$is_logged_in = isset($_SESSION['user_id']) && !($_SESSION['isGuest'] ?? false);
$is_guest = $_SESSION['isGuest'] ?? false;
$user_id = $_SESSION['user_id'] ?? null;
$item_id_from_url = filter_var($_GET['itemId'] ?? '', FILTER_VALIDATE_INT);
$item_details = [];

if ($item_id_from_url !== false && $item_id_from_url > 0) {
    $stmt = $conn->prepare("SELECT id, name, price, delivery_time, image_url, like_count FROM items WHERE id = ?");
    if ($stmt) {
        $stmt->bind_param("i", $item_id_from_url);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result->num_rows > 0) {
            $item_details = $result->fetch_assoc();
        }
        $stmt->close();
    }
}
if (empty($item_details)) {
    header('Location: selecters.php');
    exit();
}

$has_liked = false;
if ($user_id !== null) {
    $stmt = $conn->prepare("SELECT COUNT(*) AS liked_count FROM likes WHERE item_id = ? AND user_id = ?");
    if ($stmt) {
        $stmt->bind_param("ii", $item_details['id'], $user_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        if ($row['liked_count'] > 0) {
            $has_liked = true;
        }
        $stmt->close();
    }
}

$conn->close();

$item_details_id_for_js = $item_details['id'] ?? 'null';
$original_price_for_js = $item_details['price'] ?? 0;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Order Item: <?php echo htmlspecialchars($item_details['name']); ?></title>
    <link rel="stylesheet" href="../css/order.css">
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml;utf8,%3Csvg%20xmlns%3D%22http%3A%2F%2Fwww.w3.org%2F2000%2Fsvg%22%20viewBox%3D%220%200%2024%2024%22%3E%3Cpath%20fill%3D%22%23f1600a%22%20d%3D%22M16.84%2C11.63A3%2C3%2C0%2C0%2C0%2C19%2C10.75l2.83-2.83a1%2C1%2C0%2C0%2C0%2C0-1.41%2C1%2C1%2C0%2C0%2C0-1.42%2C0L17.55%2C9.33a1%2C1%2C0%2C0%2C1-1.42%2C0h0L19.67%2C5.8a1%2C1%2C0%2C1%2C0-1.42-1.42L14.72%2C7.92a1%2C1%2C0%2C0%2C1%2C0-1.41l2.83-2.83a1%2C1%2C0%2C1%2C0-1.42-1.42L13.3%2C5.09a3%2C3%2C0%2C0%2C0%2C0%2C4.24h0L12%2C10.62%2C3.73%2C2.32l-.1-.06a.71.71%2C0%2C0%2C0-.17-.11l-.18-.07L3.16%2C2H3.09l-.2%2C0a.57.57%2C0%2C0%2C0-.18%2C0%2C.7.7%2C0%2C0%2C0-.17.09l-.16.1-.07%2C0-.06.1a1%2C1%2C0%2C0%2C0-.11.17%2C1.07%2C1.07%2C0%2C0%2C0-.07.19s0%2C.07%2C0%2C.11a11%2C11%2C0%2C0%2C0%2C3.11%2C9.34l2.64%2C2.63-5.41%2C5.4a1%2C1%2C0%2C0%2C0%2C0%2C1.42%2C1%2C1%2C0%2C0%2C0%2C.71.29%2C1%2C1%2C0%2C0%2C0%2C.71-.29L9.9%2C15.57h0l2.83-2.83h0l2-2A3%2C3%2C0%2C0%2C0%2C16.84%2C11.63ZM9.19%2C13.45%2C6.56%2C10.81A9.06%2C9.06%2C0%2C0%2C1%2C4%2C5.4L10.61%2C12Zm6.24.57A1%2C1%2C0%2C0%2C0%2C14%2C15.44l6.3%2C6.3A1%2C1%2C0%2C0%2C0%2C21%2C22a1%2C1%2C0%2C0%2C0%2C.71-.29%2C1%2C1%2C0%2C0%2C0%2C0-1.42Z%22%20class%3D%22color000000%20svgShape%22%2F%3E%3C%2Fsvg%3E">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    
    <style>
/* order.css - Corrected Quantity Selector styles */
body {
    font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
    background-color: rgba(255, 166, 0, 0.831);
    margin: 0;
    color: #333;
    line-height: 1.6;
    display: flex;
    flex-direction: column;
    align-items: center;
    min-height: 100vh;
    box-sizing: border-box;
    overflow-x: hidden; /* Prevents horizontal scroll on overflow */
}

.header {
    background-color: #212121;
    color: white;
    padding: 15px 10px;
    width: 100%;
    display: flex;
    justify-content: space-between;
    align-items: center;
    box-shadow: 0 2px 5px rgba(0,0,0,0.2);
    position: fixed;
    top: 0;
    left: 0;
    z-index: 100;
    flex-wrap: wrap; /* NEW: Allow elements to wrap on a new line */
}

.header h1 {
    margin: 0;
    font-size: 1.8em;
    color: white;
}
.header .i1 {
    margin-right:40px;
    font-size: 1.6em;
    color: white;
    font-weight: bold;
}

.header .i1 a {
    color: white;
    text-decoration: none;
    font-size: 1.1em;
    display: flex;
    align-items: center;
    transition: color 0.3s ease;
}

.header .i1 a:hover {
    color: #FF5722;
}

.header .i1 i {
    margin-right: 8px;
}

.div1 {
    flex-grow: 1;
    display: flex;
    justify-content: center;
    align-items: center;
    width: 100%;
    padding-top: 80px;
    padding-bottom: 20px;
    box-sizing: border-box;
}

.div2 {
    background-color: #FFFFFF;
    padding: 30px;
    border-radius: 15px;
    box-shadow: 0 6px 20px rgba(0, 0, 0, 0.15);
    width: 90%;
    max-width: 600px;
    text-align: center;
    position: relative;
    height: auto;
    animation: fadeIn 0.8s ease-out;
}

@keyframes fadeIn {
    from { opacity: 0; transform: translateY(20px); }
    to { opacity: 1; transform: translateY(0); }
}

.like-container {
    position: absolute;
    top: 15px;
    right: 15px;
    display: flex;
    align-items: center;
    gap: 5px;
}

.like-container .like-icon {
    font-size: 1.5em;
    color: #ccc;
    cursor: pointer;
    transition: color 0.2s ease, transform 0.2s ease;
}

.like-container .like-icon.liked {
    color: #e74c3c;
}

.like-container .like-icon:hover {
    transform: scale(1.1);
}

.like-count {
    font-size: 1em;
    font-weight: bold;
    color: #555;
}

.like-count.active {
    animation: pop 0.3s ease-in-out;
}

@keyframes pop {
    0% { transform: scale(1); }
    50% { transform: scale(1.2); }
    100% { transform: scale(1); }
}

.img1 {
    width: 100%;
    max-width: 350px;
    height: auto;
    border-radius: 10px;
    object-fit: cover;
    margin-bottom: 20px;
    border: 3px solid #FFC107;
    box-shadow: 0 4px 10px rgba(0,0,0,0.1);
}

.divi1 strong.item-name1 {
    font-size: 2.2em;
    color: #FF5722;
    display: block;
    margin-bottom: 15px;
    font-weight: 700;
}

.details1 {
    display: flex;
    justify-content: space-around;
    align-items: center;
    margin-bottom: 15px;
    flex-wrap: wrap;
}

.rating1 {
    color: #4CAF50;
    font-size: 1.2em;
    margin: 0;
    display: flex;
    align-items: center;
    gap: 5px;
}
.rating1 .stars {
    color: #FFC107;
}

.price1 {
    font-size: 1.8em;
    font-weight: bold;
    color: #333;
    margin: 0;
    display: flex;
    align-items: center;
    gap: 5px;
}
.price1 #price-value {
    color: #FF5722;
}

.delivery-time1 {
    font-size: 1em;
    color: #666;
    display: block;
    margin-top: 20px;
}

/* --- REVISED Quantity Selector Styles --- */
.quantity-selector {
    display: flex;
    justify-content: center;
    align-items: center;
    width: fit-content;
    margin: 20px auto;
    background-color: #f0f0f0;
    border-radius: 20px;
    overflow: hidden;
    border: 1px solid #ddd;
    box-shadow: inset 0 1px 3px rgba(0,0,0,0.1);
}

.quantity-selector i {
    font-size: 1em;
    padding: 8px 12px;
    cursor: pointer;
    color: #FF5722;
    transition: background-color 0.2s ease, color 0.2s ease;
}

.quantity-selector i:hover {
    background-color: #e0e0e0;
    color: #e64a19;
}

.quantity-selector input {
    width: 40px;
    padding: 8px 0;
    text-align: center;
    font-size: 1.1em;
    border: none;
    background-color: transparent;
    outline: none;
    color: #333;
    -moz-appearance: textfield;
}

.quantity-selector input::-webkit-outer-spin-button,
.quantity-selector input::-webkit-inner-spin-button {
    -webkit-appearance: none;
    margin: 0;
}
/* --- END OF REVISED QUANTITY SELECTOR STYLES --- */

.buttons {
    display: flex;
    flex-direction: column;
    gap: 15px;
    margin-top: 30px;
}

.buttons button {
    padding: 15px 30px;
    border: none;
    border-radius: 30px;
    font-size: 1.2em;
    font-weight: bold;
    cursor: pointer;
    transition: all 0.3s ease;
    box-shadow: 0 4px 10px rgba(0,0,0,0.1);
}

.buttons .ordered {
    background-color: #4CAF50;
    color: white;
}
.buttons .ordered:hover {
    background-color: #45a049;
    transform: translateY(-2px);
    box-shadow: 0 6px 12px rgba(0,0,0,0.2);
}
.buttons .ordered:disabled {
    background-color: #f0ad4e !important;
    cursor: not-allowed;
    box-shadow: none;
}

.buttons .addtocart {
    background-color: #03A9F4;
    color: white;
}
.buttons .addtocart:hover {
    background-color: #0288D1;
    transform: translateY(-2px);
    box-shadow: 0 6px 12px rgba(0,0,0,0.2);
}
.buttons .addtocart:disabled {
    background-color: #6c757d !important;
    cursor: not-allowed;
    box-shadow: none;
}

.notification {
    display: none;
    position: fixed;
    top: 80px;
    left: 50%;
    transform: translateX(-50%);
    background: #28a745;
    color: white;
    padding: 15px 25px;
    border-radius: 8px;
    box-shadow: 0 4px 15px rgba(0, 0, 0, 0.2);
    z-index: 99999;
    font-size: 1.1em;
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

/* =======================================================
    CORRECTED AND EXPANDED MEDIA QUERIES FOR RESPONSIVENESS
    ======================================================= */
/* For medium-sized tablets (e.g., iPad Pro portrait) and desktops */
@media (max-width: 1024px) {
    .div2 {
        max-width: 500px;
    }
}

/* For small tablets and larger phones */
@media (max-width: 768px) {
    .header {
        flex-direction: column;
        align-items: center;
        padding: 15px 20px;
    }
    .header h1 {
        font-size: 1.6em;
        margin-bottom: 10px;
    }
    .header .i1 a {
        font-size: 1em;
    }
    .header .i1 {
        margin-top: 10px;
    }
    .div1 {
        padding-top: 100px; /* Adjust for larger header */
    }
    .div2 {
        padding: 25px;
        width: 95%;
        max-width: none;
    }
    .divi1 strong.item-name1 {
        font-size: 1.8em;
    }
    .details1 {
        flex-direction: column;
        align-items: center;
    }
    .price1, .rating1 {
        margin: 5px 0;
    }
    .quantity-selector {
        width: fit-content;
        margin: 15px auto;
    }
    .buttons {
        flex-direction: row; /* Display buttons side-by-side */
        gap: 10px;
    }
    .buttons button {
        flex: 1; /* Make buttons take up equal space */
        padding: 12px 15px;
        font-size: 1em;
    }
}

/* For mobile devices (e.g., iPhone) */
@media (max-width: 480px) {
    .header {
        flex-direction: column;
        align-items: center;
        padding: 10px 15px;
    }
    .header h1 {
        font-size: 1.4em;
        margin-bottom: 5px;
    }
    .div1 {
        padding-top: 85px; /* Adjust for smaller header */
    }
    .div2 {
        padding: 15px;
        width: 95%;
    }
    .divi1 strong.item-name1 {
        font-size: 1.5em;
    }
    .img1 {
        max-width: 250px;
    }
    .price1 {
        font-size: 1.5em;
    }
    .rating1 {
        font-size: 1em;
    }
    .delivery-time1 {
        font-size: 0.9em;
    }
    .buttons {
        flex-direction: column; /* Stack buttons vertically again for very small screens */
        gap: 10px;
    }
    .buttons button {
        width: 100%;
        font-size: 1em;
    }
}
    </style>
</head>
<body>
    <div class="header">
        <h1>Order Items</h1>
        <label class="i1"><a href="cart.php"><i class="fa-sharp fa-solid fa-cart-shopping"></i> CART</a></label>
    </div>
    
    <div class="div1">
        <div class="div2">
            <div class="like-container">
                <i class="fa-solid fa-heart like-icon <?php echo $has_liked ? 'liked' : ''; ?>" data-item-id="<?php echo htmlspecialchars($item_details['id']); ?>"></i>
                <span class="like-count"><?php echo htmlspecialchars($item_details['like_count'] ?? 0); ?></span>
            </div>
            
            <img class="img1" src="<?php echo htmlspecialchars($item_details['image_url']); ?>" alt="<?php echo htmlspecialchars($item_details['name']); ?>"><br><br>
            
            <div class="divi1">
                <strong class="item-name1" data-item-id="<?php echo htmlspecialchars($item_details['id']); ?>"><?php echo htmlspecialchars($item_details['name']); ?></strong><br>
                <div class="details1">
                    <span class="rating1">Rating: <span class="stars">★★★★☆</span></span>
                    <span class="price1">Price: ₹<span id="price-value"><?php echo number_format($item_details['price'], 2); ?></span></span>
                </div>
                <div class="quantity-selector">
                    <i class="fa-sharp fa-solid fa-minus" id="minus-btn"></i>
                    <input type="number" id="quantity" value="1" min="1" readonly>
                    <i class="fa-sharp fa-solid fa-plus" id="plus-btn"></i>
                </div>
                
                <span class="delivery-time1">Estimated Delivery: <?php echo htmlspecialchars($item_details['delivery_time']); ?> mins</span>
            </div>
            <div class="buttons">
                <button class="ordered" id="orderNowBtn">Order Now</button>
                <button class="addtocart" id="addToCartBtn">Add to Cart</button>
            </div>
        </div>
    </div>

    <div id="notification" class="notification">
        <p>Item added to cart!</p>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const itemNameElement = document.querySelector('.item-name1');
            const itemPriceElement = document.getElementById('price-value');
            const quantityInput = document.getElementById('quantity');
            const plusBtn = document.getElementById('plus-btn');
            const minusBtn = document.getElementById('minus-btn');
            const orderNowBtn = document.getElementById('orderNowBtn');
            const addToCartBtn = document.getElementById('addToCartBtn');
            const notification = document.getElementById('notification');
            const likeIcon = document.querySelector('.like-icon');
            const likeCountSpan = document.querySelector('.like-count');

            const itemId = itemNameElement.dataset.itemId;
            const itemName = itemNameElement.textContent;
            const itemPrice = parseFloat('<?php echo $original_price_for_js; ?>');
            const itemImage = document.querySelector('.img1').src;

            const isLoggedIn = <?php echo json_encode($is_logged_in); ?>;
            const isGuest = <?php echo json_encode($is_guest); ?>;

            // Function to update the displayed price
            function updatePrice() {
                const currentQuantity = parseInt(quantityInput.value);
                const newPrice = itemPrice * currentQuantity;
                itemPriceElement.textContent = newPrice.toFixed(2);
            }

            // Event listeners for quantity buttons
            plusBtn.addEventListener('click', () => {
                let currentQuantity = parseInt(quantityInput.value);
                quantityInput.value = currentQuantity + 1;
                updatePrice();
            });

            minusBtn.addEventListener('click', () => {
                let currentQuantity = parseInt(quantityInput.value);
                if (currentQuantity > 1) {
                    quantityInput.value = currentQuantity - 1;
                    updatePrice();
                }
            });

            async function checkAddToCartButtonState() {
                if (!isLoggedIn && !isGuest) {
                    addToCartBtn.textContent = "Log In to Add";
                    addToCartBtn.disabled = true;
                    addToCartBtn.style.backgroundColor = '#f0ad4e';
                    orderNowBtn.disabled = true;
                    orderNowBtn.textContent = "Log In to Order";
                    orderNowBtn.style.backgroundColor = '#f0ad4e';
                } else if (itemId && itemId !== 'null') {
                    const formData = new URLSearchParams();
                    formData.append('action', 'check_item_in_cart');
                    formData.append('product_id', itemId);

                    try {
                        const response = await fetch('cart.php', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                            body: formData
                        });
                        const data = await response.json();
                        if (data.success && data.in_cart) {
                            addToCartBtn.textContent = "In Cart";
                            addToCartBtn.disabled = true;
                            addToCartBtn.style.backgroundColor = '#6c757d';
                        }
                    } catch (error) {
                        console.error('Error checking item in cart:', error);
                        showNotification('Error checking cart status.', false);
                    }
                }
            }
            checkAddToCartButtonState();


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

            addToCartBtn.addEventListener('click', async function() {
                if (addToCartBtn.disabled) {
                    return;
                }
                if (!itemId || itemId === 'null') {
                    showNotification("Cannot add to cart: Item ID is missing or invalid.", false);
                    console.error("Attempted to add to cart with invalid itemId:", itemId);
                    return;
                }
                const quantity = parseInt(quantityInput.value);
                const formData = new URLSearchParams();
                formData.append('add_to_cart', '1');
                formData.append('product_id', itemId);
                formData.append('quantity', quantity);
                try {
                    const response = await fetch('cart.php', {
                        method: 'POST',
                        body: formData
                    });
                    const data = await response.json();
                    if (data.success) {
                        showNotification(data.message, true);
                        addToCartBtn.textContent = "In Cart";
                        addToCartBtn.disabled = true;
                        addToCartBtn.style.backgroundColor = '#6c757d';
                    } else {
                        showNotification('Failed to add to cart: ' + data.message, false);
                    }
                } catch (error) {
                    console.error('Error adding to cart:', error);
                    showNotification('An error occurred while adding to cart.', false);
                }
            });

            orderNowBtn.addEventListener('click', function() {
                if (orderNowBtn.disabled) {
                    return;
                }
                if (!itemId || itemId === 'null') {
                    showNotification("Cannot order: Item ID is missing or invalid.", false);
                    console.error("Attempted to order with invalid itemId:", itemId);
                    return;
                }
                const quantity = parseInt(quantityInput.value);
                const total_price = parseFloat(itemPriceElement.textContent);
                const paymentUrl = `payment.php?itemId=${itemId}&itemName=${encodeURIComponent(itemName)}&itemPrice=${encodeURIComponent(itemPrice)}&itemImage=${encodeURIComponent(itemImage)}&quantity=${quantity}&totalPrice=${total_price}`;
                window.location.href = paymentUrl;
            });
            
            likeIcon.addEventListener('click', async function() {
                if (!isLoggedIn) {
                    showNotification('Please log in to like items.', false);
                    return;
                }
                if (!itemId || itemId === 'null') {
                     showNotification('Cannot like item: Item ID is missing.', false);
                     return;
                }

                const currentAction = likeIcon.classList.contains('liked') ? 'unlike' : 'like';
                const formData = new URLSearchParams();
                formData.append('item_id', itemId);
                formData.append('action', currentAction);

                try {
                    const response = await fetch('order.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                        body: formData
                    });
                    const data = await response.json();

                    if (data.success) {
                        likeCountSpan.textContent = data.total_likes;
                        likeCountSpan.classList.add('active');
                        setTimeout(() => likeCountSpan.classList.remove('active'), 300);

                        if (data.user_has_liked) {
                            likeIcon.classList.add('liked');
                        } else {
                            likeIcon.classList.remove('liked');
                        }
                    } else {
                        showNotification('Failed to update like status: ' + data.message, false);
                    }
                } catch (error) {
                    console.error('Error updating like status:', error);
                    showNotification('An error occurred while liking the item.', false);
                }
            });
        });
    </script>
</body>
</html>