<?php
// help.php
// Handles user queries and feedback submission.

session_start();

ini_set('display_errors', 1);
error_reporting(E_ALL);
$host = "localhost";
$user = "root";
$pass = "root";
$db = "canteen";
$conn = new mysqli($host, $user, $pass, $db);

if ($conn->connect_error) {
    die('Database connection failed: ' . $conn->connect_error);
}

// Get user details from session for autofill
$user_name_session = $_SESSION['username'] ?? '';
$user_email_session = $_SESSION['email'] ?? '';

// Handle AJAX POST requests for feedback submission
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['action']) && $_POST['action'] === 'submit_query') {
    header('Content-Type: application/json');

    $response = ['success' => false, 'message' => ''];
    $user_name = $_POST['name'] ?? '';
    $user_email = $_POST['email'] ?? '';
    $message = $_POST['message'] ?? '';

    if (empty($user_name) || empty($user_email) || empty($message)) {
        echo json_encode(["success" => false, "message" => "All fields are required."]);
        exit();
    }
    if (!filter_var($user_email, FILTER_VALIDATE_EMAIL)) {
        echo json_encode(["success" => false, "message" => "Invalid email format."]);
        exit();
    }

    $stmt = $conn->prepare("INSERT INTO queries (user_name, user_email, message) VALUES (?, ?, ?)");
    if ($stmt) {
        $stmt->bind_param("sss", $user_name, $user_email, $message);
        if ($stmt->execute()) {
            echo json_encode(["success" => true, "message" => "Your query has been submitted successfully! We will get back to you soon."]);
        } else {
            echo json_encode(["success" => false, "message" => "Failed to submit query: " . $stmt->error]);
        }
        $stmt->close();
    } else {
        echo json_encode(["success" => false, "message" => "Database error: " . $conn->error]);
    }
    $conn->close();
    exit();
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Help</title>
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
            height: 100vh;
        }

        .div1 {
            width: 90%;
            max-width: 700px;
            background-color: #f8f8f8;
            padding: 40px;
            border-radius: 15px;
            box-shadow: 0 6px 20px rgba(0, 0, 0, 0.1);
            text-align: center;
            display: flex;
            flex-direction: column;
            gap: 20px;
        }

        h1 {
            color: #FF5722;
            font-size: 32px;
            margin-bottom: 20px;
            border-bottom: 3px solid #FF5722;
            display: inline-block;
            padding-bottom: 5px;
        }

        h2 {
            font-size: 1.2em;
            margin-top: 20px;
            color: #444;
        }

        .div2, .div3, .div4 {
            text-align: left;
            margin-top: 20px;
        }

        .div2 ul {
            list-style: none;
            padding: 0;
            margin-top: 10px;
        }

        .div2 li {
            font-size: 1em;
            color: #555;
            margin-bottom: 8px;
        }

        .div3 h1 {
            border-bottom: 2px solid #ddd;
            font-size: 1.5em;
            margin-top: 0;
            margin-bottom: 15px;
        }

        .div3 h2 {
            font-size: 1em;
            margin: 5px 0;
            color: #555;
        }

        .div3 span {
            color: #FF5722;
            font-weight: bold;
        }

        .div4 {
            margin-top: 30px;
            padding: 20px;
            border-radius: 10px;
            background-color: #e9e9e9;
        }

        .div4 h1 {
            font-size: 1.5em;
            margin-bottom: 15px;
        }

        #feedbackForm {
            display: flex;
            flex-direction: column;
            gap: 10px;
        }

        #feedbackForm input, #feedbackForm textarea {
            width: 100%;
            padding: 12px;
            border: 1px solid #ccc;
            border-radius: 5px;
            box-sizing: border-box;
            font-size: 1em;
        }

        #send {
            background-color: #4CAF50;
            color: white;
            border: none;
            padding: 12px;
            border-radius: 5px;
            cursor: pointer;
            font-size: 1em;
            transition: background-color 0.3s;
        }

        #send:hover {
            background-color: #45a049;
        }

        @media (max-width: 600px) {
            .div1 {
                padding: 20px;
            }
            h1 {
                font-size: 24px;
            }
            .div3 h1, .div4 h1 {
                font-size: 1.2em;
            }
        }
    </style>
</head>
<body>
    <div class="div1">
        <h1>Help</h1>
        <div class="div3">
            <h1 id="hosth1">Host Details</h1>
            <h2>Host Email: <a href="mailto:buurisairam7@gmail.com">buurisairam7@gmail.com</a></h2>
            <h2>Host Name:<span> B. Sairam</span></h2>
            <h2>Customer Care:<span> 630-57-726-16</span></h2>
        </div>
        <h2>If you have any queries, just send that Queries with help of text box:</h2>
        <div class="div4">
            <h1>Your Queries</h1>
            <form id="feedbackForm">
                <input type="text" id="name" name="name" placeholder="Your Name" value="<?php echo htmlspecialchars($user_name_session); ?>" readonly>
                <input type="email" id="email" name="email" placeholder="Your Email" value="<?php echo htmlspecialchars($user_email_session); ?>" readonly>
                <textarea id="message" name="message" placeholder="Send your issues" rows="4" required></textarea>
                <button type="submit" id="send">Submit</button>
            </form>
        </div>
    </div>
    
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const feedbackForm = document.getElementById('feedbackForm');

            if (feedbackForm) {
                feedbackForm.addEventListener('submit', async function(e) {
                    e.preventDefault();

                    const formData = new FormData(feedbackForm);
                    formData.append('action', 'submit_query');

                    try {
                        const response = await fetch('help.php', {
                            method: 'POST',
                            body: formData
                        });
                        const data = await response.json();

                        if (data.success) {
                            alert(data.message);
                            feedbackForm.reset();
                        } else {
                            alert(data.message);
                        }
                    } catch (error) {
                        console.error('Error submitting query:', error);
                        alert('An error occurred. Please try again later.');
                    }
                });
            }
        });
    </script>
</body>
</html>