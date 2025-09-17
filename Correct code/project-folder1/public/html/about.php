<?php
// about.php
// Displays an "about" page with details about the canteen.

session_start();

$hotelName = "SR HOTELS!";
$welcomeText = "Our journey together begins with a warm welcome at our front desk, where our friendly staff will assist you with a smooth check-in process. You'll feel right in our beautifully designed lobby, adorned with local artwork that reflects the rich culture of Guntur.";
$accommodationsText = "Our well-appointed rooms and suites are designed for your comfort and relaxation. With modern amenities, plush bedding, and stunning views of the city, you can unwind after a day of exploration or business meetings. Each room features high-speed Wi-Fi, flat-screen TVs, and room service, ensuring a convenient and enjoyable stay.";
$openingTime = "07:00AM";
$closingTime = "10:00PM";
$itemsList = ["Bakery Items", "Veg Food Items", "Non Veg Food Items", "Juice Items"];
$experience = "10 years of experience with good rating.";
$dineInTime = "10-30 minutes after the order is placed, depending on the complexity of the meal and current kitchen load.";
$roomServiceTime = "15-30 minutes. This can vary based on the distance from the kitchen to the guest room and the time of day.";
$takeoutTime = "10-25 minutes. This typically includes preparation and packaging time.";
$deliveryAppTime = "30-60 minutes. This depends on factors such as distance, traffic, and restaurant load.";
$expressDelivery = "Available for certain items or during peak hours, offering faster delivery times (e.g., 20-30 minutes for select items).";
$pricesText = "At SR HOTELS, we believe in providing exceptional value for your stay. Our competitive pricing is designed to accommodate a range of budgets while ensuring that you enjoy the highest quality of service and comfort. From our well-appointed accommodations and diverse dining options to our wellness services and event facilities, every aspect of your experience is thoughtfully crafted to meet your needs.";
$closingSlogan = "Every Order Tells a Story—let Us Make Yours Memorable";
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>About</title>
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml;utf8,%3Csvg%20xmlns%3D%22http%3A%2F%2Fwww.w3.org%2F2000%2Fsvg%22%20viewBox%3D%220%200%2024%2024%22%3E%3Cpath%20fill%3D%22%23f1600a%22%20d%3D%22M16.84%2C11.63A3%2C3%2C0%2C0%2C0%2C19%2C10.75l2.83-2.83a1%2C1%2C0%2C0%2C0%2C0-1.41%2C1%2C1%2C0%2C0%2C0-1.42%2C0L17.55%2C9.33a1%2C1%2C0%2C0%2C1-1.42%2C0h0L19.67%2C5.8a1%2C1%2C0%2C1%2C0-1.42-1.42L14.72%2C7.92a1%2C1%2C0%2C0%2C1%2C0-1.41l2.83-2.83a1%2C1%2C0%2C1%2C0-1.42-1.42L13.3%2C5.09a3%2C3%2C0%2C0%2C0%2C0%2C4.24h0L12%2C10.62%2C3.73%2C2.32l-.1-.06a.71.71%2C0%2C0%2C0-.17-.11l-.18-.07L3.16%2C2H3.09l-.2%2C0a.57.57%2C0%2C0%2C0-.18%2C0%2C.7.7%2C0%2C0%2C0-.17.09l-.16.1-.07%2C0-.06.1a1%2C1%2C0%2C0%2C0-.11.17%2C1.07%2C1.07%2C0%2C0%2C0-.07.19s0%2C.07%2C0%2C.11a11%2C11%2C0%2C0%2C0%2C3.11%2C9.34l2.64%2C2.63-5.41%2C5.4a1%2C1%2C0%2C0%2C0%2C0%2C1.42%2C1%2C1%2C0%2C0%2C0%2C.71.29%2C1%2C1%2C0%2C0%2C0%2C.71-.29L9.9%2C15.57h0l2.83-2.83h0l2-2A3%2C3%2C0%2C0%2C0%2C16.84%2C11.63ZM9.19%2C13.45%2C6.56%2C10.81A9.06%2C9.06%2C0%2C0%2C1%2C4%2C5.4L10.61%2C12Zm6.24.57A1%2C1%2C0%2C0%2C0%2C14%2C15.44l6.3%2C6.3A1%2C1%2C0%2C0%2C0%2C21%2C22a1%2C1%2C0%2C0%2C0%2C.71-.29%2C1%2C1%2C0%2C0%2C0%2C0-1.42Z%22%20class%3D%22color000000%20svgShape%22%2F%3E%3C%2Fsvg%3E">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(to bottom, #1a2980, #26d0ce);
            color: #333;
            line-height: 1.6;
            margin: 0;
            padding: 20px;
            box-sizing: border-box;
            min-height: 100vh;
        }

        .about-container {
            width: 90%;
            max-width: 800px;
            margin: 40px auto;
            background-color: #f8f8f8;
            padding: 30px;
            border-radius: 15px;
            box-shadow: 0 6px 20px rgba(0, 0, 0, 0.1);
        }

        h1, h1 {
            text-align: center;
            color: #FF5722;
            border-bottom: 3px solid #FF5722;
            padding-bottom: 10px;
            margin-bottom: 25px;
            display: inline-block;
            width: fit-content;
            margin-left: auto;
            margin-right: auto;
        }

        h1 {
            font-size: 32px;
            margin-top: 0;
        }

        h1 {
            font-size: 24px;
        }
        
        .content-section {
            margin-bottom: 25px;
            text-align: left;
        }

        .content-section p, .content-section li {
            font-size: 1em;
            color: #555;
            margin-bottom: 10px;
        }

        .content-section ul {
            list-style: none;
            padding-left: 0;
        }
        
        .content-section ul li {
            margin-bottom: 8px;
        }
        
        .content-section.how-to-order-list h1 {
            text-align: left;
            margin-left: 0;
            margin-right: 0;
            display: block;
        }
        
        .content-section.how-to-order-list ul {
            list-style: disc;
            padding-left: 40px;
        }
        
        .delivery-details h1 {
            font-size: 1.2em;
            color: #333;
            margin-top: 15px;
        }

        .delivery-details p {
            margin-left: 20px;
            font-style: italic;
        }
        
        .slogan {
            font-size: 1.5em;
            font-weight: bold;
            color: #FF5722;
            text-align: center;
            margin-top: 40px;
        }

        .slogan i {
            margin: 0 10px;
            color: #FFC107;
        }

        @media (max-width: 600px) {
            .about-container {
                padding: 20px;
            }
            h1 {
                font-size: 28px;
            }
            h1 {
                font-size: 20px;
            }
            .slogan {
                font-size: 1.5em;
            }
        }
    </style>
</head>
<body>

<div class="about-container">
    <h1 style="text-align:center;">ABOUT '<?php echo htmlspecialchars($hotelName); ?>'</h1>

    <div class="content-section">
        <h1>Warm Welcome:</h1>
        <p><?php echo htmlspecialchars($welcomeText); ?></p>
    </div>

    <div class="content-section">
        <h1>Comfortable Accommodations:</h1>
        <p><?php echo htmlspecialchars($accommodationsText); ?></p>
    </div>

    <div class="content-section">
        <h1>Timings:</h1>
        <ul>
            <li>Opening Time: <?php echo htmlspecialchars($openingTime); ?></li>
            <li>Closing Time: <?php echo htmlspecialchars($closingTime); ?></li>
        </ul>
    </div>

    <div class="content-section">
        <h1>Items List:</h1>
        <ul>
            <?php foreach ($itemsList as $item) : ?>
                <li><?php echo htmlspecialchars($item); ?></li>
            <?php endforeach; ?>
        </ul>
    </div>

    <div class="content-section">
        <h1>Experience:</h1>
        <p><?php echo htmlspecialchars($experience); ?></p>
    </div>

    <div class="content-section delivery-details">
        <h1>Delivery Speed:</h1>
        <ul>
            <li>
                <h1>Dine-In Orders:</h1>
                <p>Average Delivery Time: <?php echo htmlspecialchars($dineInTime); ?></p>
            </li>
            <li>
                <h1>Room Service:</h1>
                <p>Average Delivery Time: <?php echo htmlspecialchars($roomServiceTime); ?></p>
            </li>
            <li>
                <h1>Takeout Orders:</h1>
                <p>Average Delivery Time: <?php echo htmlspecialchars($takeoutTime); ?></p>
            </li>
            <li>
                <h1>Delivery Orders (via food delivery apps):</h1>
                <p>Average Delivery Time: <?php echo htmlspecialchars($deliveryAppTime); ?></p>
            </li>
            <li>
                <h1>Express Delivery Options:</h1>
                <p>Average Delivery Time: <?php echo htmlspecialchars($expressDelivery); ?></p>
            </li>
        </ul>
    </div>

    <div class="content-section">
        <h1>Prices:</h1>
        <p><?php echo htmlspecialchars($pricesText); ?></p>
    </div>
    
    <div class="content-section how-to-order-list">
        <h1>How to Order and Pay</h1>
        <p>This is a step-by-step guide on how to place an order and use the payment process in the app.</p>
        
        <h1>1. Browse the Menu</h1>
        <p>On the main menu page, select the food category you want to explore or use the search bar to find a specific item.</p>

        <h1>2. Select Items</h1>
        <p>Click on a food item to view its details. You can adjust the quantity of the item and either click:</p>
        <ul>
            <li><strong>"Add to Cart"</strong>: To continue shopping and add more items to your order.</li>
            <li><strong>"Order Now"</strong>: To go directly to the checkout page with that single item.</li>
        </ul>

        <h1>3. Go to Your Cart</h1>
        <p>After adding all your items, click the <strong>"CART"</strong> button in the header. Your cart page will show a summary of all your selected food, where you can make final adjustments.</p>

        <h1>4. Checkout and Delivery Details</h1>
        <p>Click the <strong>"Place Order"</strong> button from your cart. You will be taken to a page where you must provide your delivery address and contact number. Our system will try to autofill your last saved address to make this step faster.</p>

        <h1>5. Choose a Payment Method</h1>
        <p>After filling in your delivery details and a captcha, you will choose a payment method:</p>
        <ul>
            <li><strong>Cash on Delivery (COD)</strong>: The most straightforward option. Simply confirm your order, and you will pay with cash when your food is delivered.</li>
            <li><strong>Online Payment</strong>: The online payment feature, including PhonePe, is currently <strong>coming soon</strong>. This option will be available in a future update to provide a more convenient payment experience.</li>
        </ul>

        <h1>6. Confirmation</h1>
        <p>After selecting your payment method and completing the necessary steps, a confirmation message will be displayed, and your order will be successfully placed.</p>
    </div>

    <h1 class="slogan">
        <i class="fa-sharp fa-solid fa-face-smile"></i>
        <?php echo htmlspecialchars($closingSlogan); ?>
        <i class="fa-sharp fa-solid fa-face-smile"></i>
    </h1>
</div>

</body>
</html>