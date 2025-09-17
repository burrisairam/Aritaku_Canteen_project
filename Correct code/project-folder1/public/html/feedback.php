<?php
// feedback.php
// Handles feedback submission and displays all feedback.

session_start();

ini_set('display_errors', 1);
error_reporting(E_ALL);

// =======================================================
// DATABASE CONNECTION CONFIGURATION (CORRECTED)
// =======================================================
// =======================================================
// DATABASE CONNECTION CONFIGURATION (CORRECTED)
// =======================================================
$host = "localhost";
$user = "root";
$pass = "root";
$db = "canteen";
$conn = new mysqli($host, $user, $pass, $db);

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// =======================================================
// AJAX REQUEST HANDLING (for form submission)
// =======================================================
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['action']) && $_POST['action'] === 'submit_feedback') {
    header('Content-Type: application/json');

    $response = ['success' => false, 'message' => ''];
    $user_id = $_SESSION['user_id'] ?? null;
    $rating = filter_var($_POST['rating'] ?? 0, FILTER_VALIDATE_INT);
    $comment = filter_var($_POST['comment'] ?? '', FILTER_SANITIZE_STRING);

    if ($user_id === null) {
        $response['message'] = "You must be logged in to submit feedback.";
        echo json_encode($response);
        $conn->close();
        exit;
    }

    if ($rating < 1 || $rating > 5) {
        $response['message'] = "Please provide a valid rating between 1 and 5 stars.";
        echo json_encode($response);
        $conn->close();
        exit;
    }

    $stmt = $conn->prepare("INSERT INTO feedback (user_id, rating, comment) VALUES (?, ?, ?)");
    if ($stmt) {
        $stmt->bind_param("iis", $user_id, $rating, $comment);
        if ($stmt->execute()) {
            $response['success'] = true;
            $response['message'] = "Thank you for your feedback!";
        } else {
            $response['message'] = "Error submitting feedback: " . $stmt->error;
        }
        $stmt->close();
    } else {
        $response['message'] = "Database error: " . $conn->error;
    }

    echo json_encode($response);
    $conn->close();
    exit;
}

// =======================================================
// GET REQUESTS (Page load) - Fetching all feedback
// =======================================================
$all_feedback = [];
$sql = "SELECT u.username, f.rating, f.comment, f.created_at FROM feedback f JOIN users u ON f.user_id = u.id ORDER BY f.created_at DESC";
$result = $conn->query($sql);
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $all_feedback[] = $row;
    }
}
$conn->close();
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <link rel="stylesheet" href="../css/prices.css">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Feedback</title>
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml;utf8,%3Csvg%20xmlns%3D%22http%3A%2F%2Fwww.w3.org%2F2000%2Fsvg%22%20viewBox%3D%220%200%2024%2024%22%3E%3Cpath%20fill%3D%22%23f1600a%22%20d%3D%22M16.84%2C11.63A3%2C3%2C0%2C0%2C0%2C19%2C10.75l2.83-2.83a1%2C1%2C0%2C0%2C0%2C0-1.41%2C1%2C1%2C0%2C0%2C0-1.42%2C0L17.55%2C9.33a1%2C1%2C0%2C0%2C1-1.42%2C0h0L19.67%2C5.8a1%2C1%2C0%2C1%2C0-1.42-1.42L14.72%2C7.92a1%2C1%2C0%2C0%2C1%2C0-1.41l2.83-2.83a1%2C1%2C0%2C1%2C0-1.42-1.42L13.3%2C5.09a3%2C3%2C0%2C0%2C0%2C0%2C4.24h0L12%2C10.62%2C3.73%2C2.32l-.1-.06a.71.71%2C0%2C0%2C0-.17-.11l-.18-.07L3.16%2C2H3.09l-.2%2C0a.57.57%2C0%2C0%2C0-.18%2C0%2C.7.7%2C0%2C0%2C0-.17.09l-.16.1-.07%2C0-.06.1a1%2C1%2C0%2C0%2C0-.11.17%2C1.07%2C1.07%2C0%2C0%2C0-.07.19s0%2C.07%2C0%2C.11a11%2C11%2C0%2C0%2C0%2C3.11%2C9.34l2.64%2C2.63-5.41%2C5.4a1%2C1%2C0%2C0%2C0%2C0%2C1.42%2C1%2C1%2C0%2C0%2C0%2C.71.29%2C1%2C1%2C0%2C0%2C0%2C.71-.29L9.9%2C15.57h0l2.83-2.83h0l2-2A3%2C3%2C0%2C0%2C0%2C16.84%2C11.63ZM9.19%2C13.45%2C6.56%2C10.81A9.06%2C9.06%2C0%2C0%2C1%2C4%2C5.4L10.61%2C12Zm6.24.57A1%2C1%2C0%2C0%2C0%2C14%2C15.44l6.3%2C6.3A1%2C1%2C0%2C0%2C0%2C21%2C22a1%2C1%2C0%2C0%2C0%2C.71-.29%2C1%2C1%2C0%2C0%2C0%2C0-1.42Z%22%20class%3D%22color000000%20svgShape%22%2F%3E%3C%2Fsvg%3E">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        /* CSS from your screenshot and additional fixes */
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
            padding-top: 20px;
        }
        .feedback-container {
            width: 90%;
            max-width: 600px;
            background-color: #fff;
            padding: 30px;
            border-radius: 12px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
            margin-bottom: 20px;
        }
        .feedback-header {
            text-align: center;
            font-size: 2em;
            color: #FF5722;
            margin-bottom: 20px;
        }
        .feedback-form {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 15px;
        }
        .feedback-form textarea {
            width: 100%;
            height: 100px;
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 8px;
            font-size: 1em;
            box-sizing: border-box;
        }
        .stars {
            display: flex;
            gap: 5px;
            font-size: 1.5em;
            color: #ccc;
            cursor: pointer;
        }
        .stars .star-icon.active {
            color: #FFC107;
        }
        .submit-btn {
            background-color: #4CAF50;
            color: white;
            border: none;
            padding: 12px 25px;
            font-size: 1.1em;
            border-radius: 25px;
            cursor: pointer;
            transition: all 0.3s ease;
        }
        .submit-btn:hover {
            background-color: #45a049;
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(0,0,0,0.2);
        }
        .all-feedback-header {
            text-align: center;
            font-size: 1.8em;
            color: #333;
            margin-top: 30px;
            margin-bottom: 20px;
        }
        .feedback-card {
            background-color: #f8f9fa;
            padding: 20px;
            border-radius: 10px;
            margin-bottom: 15px;
            border-left: 5px solid #03A9F4;
            box-shadow: 0 2px 8px rgba(0,0,0,0.05);
        }
        .feedback-user {
            font-weight: bold;
            color: #FF5722;
        }
        .feedback-date {
            font-size: 0.9em;
            color: #888;
            margin-left: 10px;
        }
        .feedback-comment {
            margin-top: 10px;
        }
        .feedback-stars {
            color: #FFC107;
        }
        .notification {
            display: none;
            position: fixed;
            top: 50px;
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
    </style>
</head>
<body>
    <div class="feedback-container">
        <h1 class="feedback-header">Feedback Form</h1>
        <form id="feedbackForm" class="feedback-form">
            <textarea id="feedbackComment" placeholder="Send your Feedback" required></textarea>
            <div id="star-rating" class="stars">
                <i class="far fa-star star-icon" data-rating="1"></i>
                <i class="far fa-star star-icon" data-rating="2"></i>
                <i class="far fa-star star-icon" data-rating="3"></i>
                <i class="far fa-star star-icon" data-rating="4"></i>
                <i class="far fa-star star-icon" data-rating="5"></i>
            </div>
            <input type="hidden" id="ratingInput" name="rating">
            <button type="submit" class="submit-btn">Submit Feedback</button>
        </form>
    </div>

    <div class="feedback-container">
        <h2 class="all-feedback-header">All Feedback</h2>
        <div id="allFeedbackList">
            <?php foreach ($all_feedback as $feedback): ?>
                <div class="feedback-card">
                    <p>
                        <span class="feedback-user"><?php echo htmlspecialchars($feedback['username']); ?></span>
                        <span class="feedback-date">(<?php echo htmlspecialchars($feedback['created_at']); ?>)</span>
                    </p>
                    <p class="feedback-comment"><?php echo htmlspecialchars($feedback['comment']); ?></p>
                    <p class="feedback-stars">
                        <?php for ($i = 0; $i < $feedback['rating']; $i++): ?>
                            <i class="fas fa-star"></i>
                        <?php endfor; ?>
                    </p>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
    
    <div id="notification" class="notification">
        <p>Feedback submitted successfully!</p>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const feedbackForm = document.getElementById('feedbackForm');
            const starIcons = document.querySelectorAll('.star-icon');
            const ratingInput = document.getElementById('ratingInput');
            const feedbackComment = document.getElementById('feedbackComment');
            const notification = document.getElementById('notification');
            const allFeedbackList = document.getElementById('allFeedbackList');

            // --- Star Rating Functionality ---
            starIcons.forEach(star => {
                star.addEventListener('click', () => {
                    const rating = star.dataset.rating;
                    ratingInput.value = rating;
                    
                    starIcons.forEach(s => s.classList.remove('active', 'fas'));
                    starIcons.forEach(s => s.classList.add('far'));

                    for (let i = 0; i < rating; i++) {
                        starIcons[i].classList.remove('far');
                        starIcons[i].classList.add('active', 'fas');
                    }
                });
            });

            // --- Form Submission Handler ---
            feedbackForm.addEventListener('submit', async (e) => {
                e.preventDefault();

                const formData = new FormData(feedbackForm);
                formData.append('action', 'submit_feedback');
                formData.append('comment', feedbackComment.value);

                try {
                    const response = await fetch('feedback.php', {
                        method: 'POST',
                        body: formData
                    });
                    const data = await response.json();

                    if (data.success) {
                        showNotification(data.message, true);
                        feedbackForm.reset();
                        ratingInput.value = '';
                        starIcons.forEach(s => s.classList.remove('active', 'fas'));
                        starIcons.forEach(s => s.classList.add('far'));
                        // Refresh the feedback list
                        setTimeout(() => location.reload(), 1500);

                    } else {
                        showNotification(data.message, false);
                    }

                } catch (error) {
                    console.error('Error submitting feedback:', error);
                    showNotification('An error occurred while submitting feedback.', false);
                }
            });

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
        });
    </script>
</body>
</html>