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

// Ellenőrzés: csak bejelentkezett diák érheti el ezt az oldalt
if (!isset($_SESSION["user"]) || $_SESSION["user"]["role"] !== "student") {
    header("location: login.php");
    exit();
}
?>
<?php
    $hdrUser = $_SESSION["user"] ?? null;
    $hdrName = $hdrUser["display_name"] ?? ($hdrUser["username"] ?? "Hallgató");
?>
<!DOCTYPE html>
<html lang="hu">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hallgatói Vezérlőpult - Oktatási Portál</title>
    <link rel="stylesheet" href="css/style.css">

</head>
<body>

    <header class="site-header">
        <a href="student_dashboard.php" class="brand">Hallgatói Vezérlőpult</a>

        <nav class="header-actions" aria-label="Hallgatói navigáció">
            <a href="courses.php" class="hdr-btn hdr-btn-ghost">Összes kurzus</a>
            <a href="student_homework.php" class="hdr-btn hdr-btn-ghost">Feladatok</a>
            <span class="user-badge">
                Üdvözöljük, <strong><?= htmlspecialchars($hdrName) ?></strong>!
            </span>
            <a href="login_student.php?logout=true" class="hdr-btn hdr-btn-primary">Kijelentkezés</a>
        </nav>
    </header>

    <div class="main-container">
        <h1>Diák Főoldal</h1>
        <p class="subtitle">Tekintsd meg a feladataidat, kurzusaidat és a tananyagokat.</p>

        <div class="dashboard-grid">
            <!-- 1. Kártya -->
            <div class="card">
                <h3>Kurzusaim</h3>
                <p>Itt érheted el az általad felvett tantárgyakat és a kapcsolódó anyagokat.</p>
                <a href="courses.php" class="card-btn">Kurzusok megtekintése</a>
            </div>

            <!-- 2. Kártya -->
            <div class="card">
                <h3>Házi Feladatok</h3>
                <p>Ellenőrizd a határidőket, és add le az elkészült feladataidat.</p>
                <a href="student_homework.php"  class="card-btn">Feladatok listája</a>
            </div>

            <!-- 3. Kártya -->
            <div class="card">
                <h3>Eredmények & Jegyek</h3>
                <p>Kövesd nyomon a tanulmányi előmeneteledet és az érdemjegyeidet.</p>
                <a href="#" class="card-btn">Jegyek megtekintése</a>
            </div>
            
        </div>

    </div>

    <footer>
        &copy; 2026 Minden jog fenntartva. | Oktatási Portál
    </footer>

</body>
</html>