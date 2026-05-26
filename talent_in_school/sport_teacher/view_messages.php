<?php
session_start();

// 🔐 SESSION TIMEOUT: 1 minute (60 seconds)
$session_timeout = 120; // seconds

// Check if session has expired due to inactivity
if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity'] > $session_timeout)) {
    // Session expired - destroy and redirect to login
    session_unset();
    session_destroy();
    header("Location: /talent_in_school/login/unified_login.php?role=sport_teacher&error=session_expired");
    exit;
}

// Update last activity timestamp
$_SESSION['last_activity'] = time();

include "../component/connect.php";

// ✅ Only Sport Teacher can access
//if (!isset($_SESSION['sport_teacher_logged_in']) || $_SESSION['sport_teacher_logged_in'] !== true) {
//    header("Location: ../login/unified_login.php?role=sport_teacher");
 //   exit;
//}


?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>talent</title>
    
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.1.1/css/all.min.css">
    <link rel="stylesheet" href="../css/admin.css">
    

</head>
<body>

    <?php include 'sport_teacher_header.php'; ?>

    
    <script>
        let menuBtn = document.getElementById("menu-btn");
        let sidebar = document.getElementById("sidebar");

        if (menuBtn && sidebar) {
            menuBtn.addEventListener("click", function() {
                sidebar.classList.toggle("active");
            });
        }
    </script>
</body>
</html>