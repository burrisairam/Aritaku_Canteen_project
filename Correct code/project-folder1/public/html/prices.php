<?php
// prices.php
// Dynamically generates the menu and prices list from the database.

session_start(); // Start session to potentially reuse DB connection details if stored or for consistency

// Enable error reporting for debugging (REMOVE OR DISABLE IN PRODUCTION)
ini_set('display_errors', 1);
error_reporting(E_ALL);

// =======================================================
// DATABASE CONNECTION CONFIGURATION
// =======================================================
// =======================================================
// DATABASE CONNECTION CONFIGURATION
// =======================================================
$host = "localhost";
$user = "root";
$pass = "root";
$db = "canteen";// Establish database connection
$conn = new mysqli($host, $user, $pass, $db);

// Check for connection errors
if ($conn->connect_error) {
    error_log("Database connection failed in prices.php: " . $conn->connect_error);
    die("<!DOCTYPE html><html lang='en'><head><meta charset='UTF-8'><meta name='viewport' content='width=device-width, initial-scale=1.0'><title>Service Unavailable</title><style>body{font-family: Arial, sans-serif; display: flex; justify-content: center; align-items: center; height: 100vh; margin: 0; background-color: #f0f0f0; color: #333;} .container{text-align: center; padding: 20px; border-radius: 8px; background-color: #fff; box-shadow: 0 2px 4px rgba(0,0,0,0.1);} h1{color: #dc3545;} p{font-size: 1.1em;}</style></head><body><div class='container'><h1>Service Temporarily Unavailable</h1><p>We are experiencing technical difficulties. Please check back soon.</p><p>Error: Database Connection Failed</p></div></body></html>");
}

// Fetch all items from the database
$sql = "SELECT name, price, category FROM items ORDER BY category, name";
$result = $conn->query($sql);

$menu_items = [];
if ($result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        $category = ucwords($row['category']); // Capitalize first letter of each word in category
        $menu_items[$category][] = $row;
    }
}

// Close database connection
$conn->close();

?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <link rel="stylesheet" href="../css/prices.css"> <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PRICES LIST</title>
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml;utf8,%3Csvg%20xmlns%3D%22http%3A%2F%2Fwww.w3.org%2F2000%2Fsvg%22%20viewBox%3D%220%200%2024%2024%22%3E%3Cpath%20fill%3D%22%23f1600a%22%20d%3D%22M16.84%2C11.63A3%2C3%2C0%2C0%2C0%2C19%2C10.75l2.83-2.83a1%2C1%2C0%2C0%2C0%2C0-1.41%2C1%2C1%2C0%2C0%2C0-1.42%2C0L17.55%2C9.33a1%2C1%2C0%2C0%2C1-1.42%2C0h0L19.67%2C5.8a1%2C1%2C0%2C1%2C0-1.42-1.42L14.72%2C7.92a1%2C1%2C0%2C0%2C1%2C0-1.41l2.83-2.83a1%2C1%2C0%2C1%2C0-1.42-1.42L13.3%2C5.09a3%2C3%2C0%2C0%2C0%2C0%2C4.24h0L12%2C10.62%2C3.73%2C2.32l-.1-.06a.71.71%2C0%2C0%2C0-.17-.11l-.18-.07L3.16%2C2H3.09l-.2%2C0a.57.57%2C0%2C0%2C0-.18%2C0%2C.7.7%2C0%2C0%2C0-.17.09l-.16.1-.07%2C0-.06.1a1%2C1%2C0%2C0%2C0-.11.17%2C1.07%2C1.07%2C0%2C0%2C0-.07.19s0%2C.07%2C0%2C.11a11%2C11%2C0%2C0%2C0%2C3.11%2C9.34l2.64%2C2.63-5.41%2C5.4a1%2C1%2C0%2C0%2C0%2C0%2C1.42%2C1%2C1%2C0%2C0%2C0%2C.71.29%2C1%2C1%2C0%2C0%2C0%2C.71-.29L9.9%2C15.57h0l2.83-2.83h0l2-2A3%2C3%2C0%2C0%2C0%2C16.84%2C11.63ZM9.19%2C13.45%2C6.56%2C10.81A9.06%2C9.06%2C0%2C0%2C1%2C4%2C5.4L10.61%2C12Zm6.24.57A1%2C1%2C0%2C0%2C0%2C14%2C15.44l6.3%2C6.3A1%2C1%2C0%2C0%2C0%2C21%2C22a1%2C1%2C0%2C0%2C0%2C.71-.29%2C1%2C1%2C0%2C0%2C0%2C0-1.42Z%22%20class%3D%22color000000%20svgShape%22%2F%3E%3C%2Fsvg%3E">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        /* prices.css - Professional Redesign */

/* --- General Body and Typography --- */
body {
    font-family: 'Montserrat', sans-serif; /* Modern, clean font */
    background-color: #f8f9fa; /* Very light grey background */
    color: #343a40; /* Dark grey for main text */
    margin: 0;
    line-height: 1.6;
    display: flex;
    justify-content: center;
    align-items: flex-start; /* Align content to the top */
    min-height: 100vh;
    padding: 30px 20px; /* Overall padding */
    box-sizing: border-box;
    overflow-x: hidden; /* Prevent horizontal scroll */
}

/* Import Google Fonts */
@import url('https://fonts.googleapis.com/css2?family=Montserrat:wght@400;600;700&family=Roboto:wght@400;500&display=swap');


/* --- Main Container Styling --- */
.div1 {
    width: 100%;
    max-width: 900px; /* Slightly wider for more content */
}

.div2 {
    background-color: #ffffff; /* Pure white content background */
    padding: 40px 50px; /* Generous padding */
    border-radius: 12px; /* Smoother corners */
    box-shadow: 0 8px 30px rgba(0, 0, 0, 0.1); /* Softer, larger shadow for depth */
    margin-top: 20px; /* Space from top */
    border: 1px solid #e9ecef; /* Subtle light border */
}

/* --- Main Heading --- */
.h1 h1 {
    font-family: 'Montserrat', sans-serif;
    color: #e67e22; /* A modern, inviting orange */
    text-align: center;
    margin-bottom: 40px; /* More space below heading */
    font-size: 2.8em; /* Larger, more impactful */
    font-weight: 700; /* Bold font weight */
    letter-spacing: 0.05em; /* Slightly increased letter spacing */
    padding-bottom: 15px;
    position: relative; /* For pseudo-element underline */
    display: table; /* To make border-bottom fit content width */
    margin-left: auto;
    margin-right: auto;
}

.h1 h1::after { /* Stylish underline effect */
    content: '';
    position: absolute;
    bottom: 0;
    left: 50%;
    transform: translateX(-50%);
    width: 80px; /* Shorter, focused underline */
    height: 4px;
    background-color: #f39c12; /* A slightly different orange */
    border-radius: 2px;
}

.h1 h1 i {
    color: #28a745; /* Vibrant green for icons */
    margin: 0 15px; /* More space around icons */
    font-size: 0.9em; /* Slightly smaller icons relative to text */
}

/* --- Category Headings --- */
h2 {
    font-family: 'Roboto', sans-serif; /* A clear, readable font for categories */
    color: #495057; /* Darker grey for category headings */
    font-size: 1.8em; /* Good size for sub-headings */
    margin-top: 45px; /* Ample space above new categories */
    margin-bottom: 20px; /* Space below category heading */
    padding-bottom: 10px;
    border-bottom: 1px solid #dee2e6; /* Thin, subtle separator line */
    text-transform: uppercase;
    letter-spacing: 0.03em;
    font-weight: 600; /* Slightly bolder */
}

/* --- List Items --- */
ul {
    list-style: none;
    padding: 0;
    margin: 0;
}

ul li {
    font-family: 'Roboto', sans-serif;
    background-color: #fefefe; /* Near-white for list items */
    padding: 15px 25px; /* More padding for list items */
    margin-bottom: 10px; /* Space between list items */
    border: 1px solid #e0e0e0; /* Very light border */
    border-radius: 8px; /* Rounded corners for items */
    font-size: 1.1em;
    color: #444;
    display: flex;
    justify-content: space-between; /* Aligns name to left, price to right */
    align-items: center;
    box-shadow: 0 2px 8px rgba(0,0,0,0.05); /* Subtle shadow for lift */
    transition: all 0.3s ease; /* Smooth transition for hover */
}

ul li:hover {
    background-color: #f2f2f2; /* Slightly darker on hover */
    transform: translateY(-3px); /* Gentle lift effect */
    box-shadow: 0 4px 15px rgba(0,0,0,0.1); /* Enhanced shadow on hover */
    border-color: #e67e22; /* Orange border on hover */
}

ul li span.price {
    font-weight: 500; /* Medium bold for prices */
    color: #e67e22; /* Orange color for prices */
    font-size: 1.15em; /* Slightly larger price text */
}

/* --- Footer Slogan --- */
h3 {
    font-family: 'Montserrat', sans-serif;
    text-align: center;
    margin-top: 60px; /* More space above slogan */
    color: #6c757d; /* Muted grey for slogan */
    font-size: 1.3em;
    font-style: italic;
    padding-top: 20px; /* Padding above text */
    border-top: 1px dashed #ced4da; /* Dotted line separator */
}

/* --- Responsive Adjustments --- */
@media (max-width: 768px) {
    .div2 {
        padding: 30px;
    }
    .h1 h1 {
        font-size: 2.2em;
    }
    h2 {
        font-size: 1.5em;
    }
    ul li {
        font-size: 1em;
        padding: 12px 20px;
    }
    h3 {
        font-size: 1.1em;
    }
}

@media (max-width: 480px) {
    .div2 {
        padding: 20px;
    }
    .h1 h1 {
        font-size: 1.8em;
        margin-bottom: 30px;
    }
    .h1 h1 i {
        margin: 0 8px;
    }
    h2 {
        font-size: 1.3em;
        margin-top: 30px;
    }
    ul li {
        font-size: 0.95em;
        flex-direction: column; /* Stack name and price on very small screens */
        align-items: flex-start;
        padding: 10px 15px;
    }
    ul li span.price {
        align-self: flex-end; /* Push price to bottom right if stacked */
        margin-top: 5px; /* Space from name */
    }
    h3 {
        font-size: 1em;
        margin-top: 40px;
    }
}
</style>
</head>
<body>
<div class="div1">
    <div class="div2">
        <div class="h1">
            <h1><i class="fa-sharp fa-solid fa-face-smile-wink"></i>  MENU CARD  <i class="fa-sharp fa-solid fa-face-smile-wink"></i></h1>
        </div>

        <?php if (!empty($menu_items)): ?>
            <?php foreach ($menu_items as $category_name => $items): ?>
                <h2><?php echo htmlspecialchars($category_name); ?> Items</h2>
                <ul>
                    <?php foreach ($items as $item): ?>
                        <li><?php echo htmlspecialchars($item['name']); ?> - ₹<?php echo number_format($item['price'], 2); ?></li>
                    <?php endforeach; ?>
                </ul>
            <?php endforeach; ?>
        <?php else: ?>
            <p style="text-align: center; font-size: 1.2em; color: #666;">No menu items available at the moment. Please check back later!</p>
        <?php endif; ?>

        <h3>"Good Food Is The Foundation Of Genuine Happiness!"</h3>
    </div>
</div>
</body>
</html>

