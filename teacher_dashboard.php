<?php
    $error = "";
    require_once("dbconnect.php");  
    class UserException extends Exception {};

    session_start();    
    
    // Kijelentkezés kezelése
    if ($_SERVER["REQUEST_METHOD"]=="GET" && isset($_GET["logout"])){   
        unset($_SESSION["user"]);   
        unset($_COOKIE["userId"]);  
        setcookie("userId","",time()-1);    
        header("location: login_student.php");
        exit();
    }
// Ellenőrzés: csak bejelentkezett tanár érheti el ezt az oldalt
if (!isset($_SESSION["user"]) || $_SESSION["user"]["role"] !== "teacher") {
    header("location: login.php");
    exit();
}

    $hdrUser = $_SESSION["user"] ?? null;
    $hdrName = $hdrUser["display_name"] ?? ($hdrUser["username"] ?? "Oktató");
?>

<!DOCTYPE html>
<html lang="hu">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Oktatói Vezérlőpult - Oktatási Portál</title>
    <link rel="stylesheet" href="css/style.css">

</head>
<body>
<header class="site-header">
    <a href="teacher_dashboard.php" class="brand">Oktatói Vezérlőpult</a>

    <nav class="header-actions" aria-label="Oktatói navigáció">
        <a href="courses.php" class="hdr-btn hdr-btn-ghost">Összes kurzus</a>
        <a href="manage_courses.php" class="hdr-btn hdr-btn-ghost">Saját hirdetéseim</a>
        <a href="teacher_enrollments.php" class="hdr-btn hdr-btn-ghost">Jelentkezők</a>
        <span class="user-badge">
            Üdvözöljük, <strong><?= htmlspecialchars($hdrName) ?></strong>!
        </span>
        <a href="login_teacher.php?logout=true" class="hdr-btn hdr-btn-primary">Kijelentkezés</a>
    </nav>
</header>

    <div class="main-container">
        <h1>Oktatói Adminisztráció</h1>
        <p class="subtitle">Itt kezelheti a kurzusait, hallgatóit és a tananyagokat.</p>

        <div class="dashboard-grid">
            <!-- 1. Kártya -->
            <div class="card">
                <h3>Kurzusok Kezelése</h3>
                <p>Hozzon létre új kurzusokat, szerkessze a meglévő tantárgyakat és segédanyagokat.</p>
                <a href="manage_courses.php" class="card-btn">Kurzusok megtekintése</a>
            </div>

            <!-- 2. Kártya -->
            <div class="card">
                <h3>Hallgatók Listája</h3>
                <p>Tekintse meg a kurzusaira jelentkezett diákokat és ellenőrizze a haladásukat.</p>
                <a href="teacher_enrollments.php" class="card-btn">Hallgatók listája</a>
            </div>

            <!-- 3. Kártya -->
            <div class="card">
                <h3>Feladatok & Értékelés</h3>
                <p>Adjon fel új házi feladatokat, projekteket és értékelje a beadott munkákat.</p>
                <a href="#" class="card-btn">Feladatok kezelése</a>
            </div>

        </div>
    </div>

    <footer>
        &copy; 2026 Minden jog fenntartva. | Oktatási Portál
    </footer>

</body>
</html>