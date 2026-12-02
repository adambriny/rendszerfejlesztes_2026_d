<?php
    session_start();
    require_once("dbconnect.php");

    $dashboardUrl = "index.php";
    $profileLabel = "Főoldal / Belépés";
    $loggedInUserId = null;
    $loggedInRole = "";

    if (!empty($_SESSION["user"])) {
        $loggedInUserId = (int)($_SESSION["user"]["id"] ?? 0);
        $loggedInRole = $_SESSION["user"]["role"] ?? "";
        if ($loggedInRole === "teacher") {
            $dashboardUrl = "teacher_dashboard.php";
            $profileLabel = "Oktatói profil";
        } elseif ($loggedInRole === "student") {
            $dashboardUrl = "student_dashboard.php";
            $profileLabel = "Hallgatói profil";
        }
    }

    $courseId = isset($_GET["id"]) && ctype_digit((string)$_GET["id"]) ? (int)$_GET["id"] : 0;
    $editMode = isset($_GET["edit"]) && $_GET["edit"] === "1";

    $course = null;
    $errorMsg = "";
    $successMsg = "";
    $isEnrolled = false;

    if ($courseId <= 0) {
        $errorMsg = "Érvénytelen kurzus azonosító.";
    } elseif (!empty($dbConn)) {
        try {
            $stmt = $dbConn->prepare("SELECT c.*, u.email AS teacher_email, u.username AS teacher_username
                                      FROM courses c
                                      LEFT JOIN users u ON c.teacher_id = u.id
                                      WHERE c.id = :id");
            $stmt->bindValue(":id", $courseId, PDO::PARAM_INT);
            $stmt->execute();
            $course = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$course) {
                $errorMsg = "A keresett kurzus nem található vagy törölve lett.";
            } else {
                $isOwner = ($loggedInRole === "teacher" && $loggedInUserId > 0 && (int)$course["teacher_id"] === $loggedInUserId);

                if (!$isOwner) {
                    $editMode = false;
                }

                // FELJELENTKEZÉS KURZUSRA (hallgató)
                if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["enroll_course"])) {
                    if ($loggedInRole === "student" && $loggedInUserId > 0) {
                        $insEnroll = $dbConn->prepare(
                            "INSERT IGNORE INTO course_enrollments (course_id, student_id)
                             VALUES (:cid, :sid)"
                        );
                        $insEnroll->bindValue(":cid", $courseId, PDO::PARAM_INT);
                        $insEnroll->bindValue(":sid", $loggedInUserId, PDO::PARAM_INT);
                        $insEnroll->execute();
                        $successMsg = "Sikeresen feljelentkeztél erre a kurzusra!";
                    } else {
                        header("Location: login_student.php");
                        exit();
                    }
                }

                // GYORS GOMB: E-MAIL ELREJTÉSE / MEGJELENÍTÉSE (csak tulajdonos)
                if ($isOwner && $_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["toggle_email"])) {
                    $newHide = !empty($course["hide_email"]) ? 0 : 1;
                    $togStmt = $dbConn->prepare("UPDATE courses SET hide_email = :hide_email WHERE id = :id AND teacher_id = :tid");
                    $togStmt->bindValue(":hide_email", $newHide, PDO::PARAM_INT);
                    $togStmt->bindValue(":id", $courseId, PDO::PARAM_INT);
                    $togStmt->bindValue(":tid", $loggedInUserId, PDO::PARAM_INT);
                    $togStmt->execute();

                    $stmt->execute();
                    $course = $stmt->fetch(PDO::FETCH_ASSOC);
                    $successMsg = $newHide === 1
                        ? "Az e-mail be lett állítva: Email nem elérhető."
                        : "Az e-mail cím ismét elérhető a profilon.";
                }

                // TÖRLÉS KEZELÉSE (csak tulajdonos)
                if ($isOwner && $_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["delete_course"])) {
                    $delStmt = $dbConn->prepare("DELETE FROM courses WHERE id = :id AND teacher_id = :tid");
                    $delStmt->bindValue(":id", $courseId, PDO::PARAM_INT);
                    $delStmt->bindValue(":tid", $loggedInUserId, PDO::PARAM_INT);
                    $delStmt->execute();
                    header("Location: manage_courses.php");
                    exit();
                }

                // MENTÉS / SZERKESZTÉS KEZELÉSE (csak tulajdonos)
                if ($isOwner && $_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["save_course"])) {
                    $title = trim($_POST["title"] ?? "");
                    $subject = trim($_POST["subject"] ?? "");
                    $mode = $_POST["mode"] ?? "online";
                    $priceHuf = trim($_POST["price_huf"] ?? "0");
                    $hideEmail = isset($_POST["hide_email"]) ? 1 : 0;
                    $imageUrlInput = trim($_POST["image_url"] ?? "");
                    $shortDesc = trim($_POST["short_description"] ?? "");
                    $fullDetails = trim($_POST["full_details"] ?? "");

                    if ($title === "" || $subject === "" || $shortDesc === "" || $fullDetails === "") {
                        $errorMsg = "A cím, tantárgy, rövid leírás és részletes leírás megadása kötelező!";
                        $editMode = true;
                    } elseif (!in_array($mode, ["online", "szemelyes", "mindketto"], true)) {
                        $errorMsg = "Érvénytelen oktatási forma.";
                        $editMode = true;
                    } elseif (!ctype_digit($priceHuf)) {
                        $errorMsg = "Az óradíj csak pozitív egész szám lehet.";
                        $editMode = true;
                    } else {
                        $finalImageUrl = $imageUrlInput !== "" ? $imageUrlInput : $course["image_url"];

                        if (isset($_FILES["image_file"]) && $_FILES["image_file"]["error"] === UPLOAD_ERR_OK) {
                            $allowedExt = ["jpg", "jpeg", "png", "webp", "gif"];
                            $ext = strtolower(pathinfo($_FILES["image_file"]["name"], PATHINFO_EXTENSION));

                            if (!in_array($ext, $allowedExt, true)) {
                                $errorMsg = "Csak JPG, PNG, WEBP vagy GIF kép tölthető fel.";
                                $editMode = true;
                            } else {
                                $uploadDir = __DIR__ . "/uploads";
                                if (!is_dir($uploadDir)) {
                                    mkdir($uploadDir, 0755, true);
                                }
                                $newFileName = "course_" . $loggedInUserId . "_" . time() . "_" . bin2hex(random_bytes(4)) . "." . $ext;
                                $targetPath = $uploadDir . "/" . $newFileName;

                                if (move_uploaded_file($_FILES["image_file"]["tmp_name"], $targetPath)) {
                                    $finalImageUrl = "uploads/" . $newFileName;
                                } else {
                                    $errorMsg = "Nem sikerült elmenteni a feltöltött képet.";
                                    $editMode = true;
                                }
                            }
                        }

                        if ($errorMsg === "") {
                            $upd = $dbConn->prepare(
                                "UPDATE courses
                                 SET title = :title,
                                     subject = :subject,
                                     mode = :mode,
                                     price_huf = :price_huf,
                                     hide_email = :hide_email,
                                     image_url = :image_url,
                                     short_description = :short_description,
                                     full_details = :full_details
                                 WHERE id = :id AND teacher_id = :tid"
                            );
                            $upd->bindValue(":title", $title, PDO::PARAM_STR);
                            $upd->bindValue(":subject", $subject, PDO::PARAM_STR);
                            $upd->bindValue(":mode", $mode, PDO::PARAM_STR);
                            $upd->bindValue(":price_huf", (int)$priceHuf, PDO::PARAM_INT);
                            $upd->bindValue(":hide_email", $hideEmail, PDO::PARAM_INT);
                            $upd->bindValue(":image_url", $finalImageUrl, PDO::PARAM_STR);
                            $upd->bindValue(":short_description", $shortDesc, PDO::PARAM_STR);
                            $upd->bindValue(":full_details", $fullDetails, PDO::PARAM_STR);
                            $upd->bindValue(":id", $courseId, PDO::PARAM_INT);
                            $upd->bindValue(":tid", $loggedInUserId, PDO::PARAM_INT);
                            $upd->execute();

                            $stmt->execute();
                            $course = $stmt->fetch(PDO::FETCH_ASSOC);
                            $successMsg = "A kurzus adatai sikeresen frissítve lettek!";
                            $editMode = false;
                        }
                    }
                }

                if ($loggedInRole === "student" && $loggedInUserId > 0) {
                    $chk = $dbConn->prepare("SELECT 1 FROM course_enrollments WHERE course_id = :cid AND student_id = :sid LIMIT 1");
                    $chk->bindValue(":cid", $courseId, PDO::PARAM_INT);
                    $chk->bindValue(":sid", $loggedInUserId, PDO::PARAM_INT);
                    $chk->execute();
                    $isEnrolled = (bool)$chk->fetchColumn();
                }
            }
        } catch (PDOException $e) {
            $errorMsg = "Adatbázis hiba: " . htmlspecialchars($e->getMessage());
        }
    } else {
        $errorMsg = "Az adatbázis-kapcsolat nem érhető el.";
    }

    $isOwner = ($course && $loggedInRole === "teacher" && $loggedInUserId > 0 && (int)$course["teacher_id"] === $loggedInUserId);
    $emailHidden = ($course && !empty($course["hide_email"]));

    function formatModeLabel(string $mode): string {
        return match ($mode) {
            "online" => "Online órák",
            "szemelyes" => "Személyes oktatás",
            "mindketto" => "Online & Személyes",
            default => "Egyeztetés szerint",
        };
    }
?>
<!DOCTYPE html>
<html lang="hu">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $course ? htmlspecialchars($course["title"]) : "Kurzus profil" ?> - Magántanár kereső.hu</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            position: relative;
            background: linear-gradient(135deg, rgba(15, 14, 15, 0.72) 0%, rgba(121, 13, 112, 0.72) 100%),
                        url('https://images.unsplash.com/photo-1541339907198-e08756dedf3f?auto=format&fit=crop&w=1920&q=80') no-repeat center center fixed;
            background-blend-mode: luminosity;
            background-size: cover;
            color: #ffffff;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }
        body::before {
            content: "";
            position: fixed;
            inset: 0;
            background-color: rgba(200, 200, 200, 0.22);
            backdrop-filter: grayscale(60%) contrast(85%);
            pointer-events: none;
            z-index: -1;
        }
        header {
            padding: 18px 40px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-bottom: 1px solid rgba(255, 255, 255, 0.12);
            background: rgba(11, 28, 44, 0.88);
            backdrop-filter: blur(10px);
        }
        .brand {
            font-size: 20px;
            font-weight: bold;
            letter-spacing: 1px;
            color: #ffb703;
            text-decoration: none;
        }
        .header-actions {
            display: flex;
            align-items: center;
            gap: 12px;
        }
        .nav-link {
            color: #cbd5e1;
            text-decoration: none;
            font-size: 14px;
            padding: 8px 12px;
        }
        .nav-link:hover { color: #ffb703; }
        .profile-btn {
            background-color: #ffb703;
            color: #0b1c2c;
            padding: 9px 18px;
            border-radius: 6px;
            text-decoration: none;
            font-size: 14px;
            font-weight: bold;
        }
        .profile-btn:hover { background-color: #ffca28; }
        .container {
            max-width: 1120px;
            margin: 32px auto;
            padding: 0 20px;
            width: 100%;
            flex: 1;
        }
        .top-bar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 12px;
            margin-bottom: 20px;
        }
        .back-link {
            color: #ffb703;
            text-decoration: none;
            font-size: 14px;
            font-weight: 600;
        }
        .back-link:hover { text-decoration: underline; }
        .alert-ok {
            background: rgba(22, 163, 74, 0.28);
            border: 1px solid rgba(74, 222, 128, 0.5);
            color: #bbf7d0;
            padding: 13px 18px;
            border-radius: 8px;
            margin-bottom: 18px;
        }
        .alert-err {
            background: rgba(220, 38, 38, 0.25);
            border: 1px solid rgba(248, 113, 113, 0.5);
            color: #fecaca;
            padding: 13px 18px;
            border-radius: 8px;
            margin-bottom: 18px;
        }
        .superprof-layout {
            display: grid;
            grid-template-columns: 1fr 340px;
            gap: 28px;
            align-items: start;
        }
        .main-panel, .sidebar-card {
            background: rgba(18, 30, 49, 0.9);
            border: 1px solid rgba(255, 255, 255, 0.15);
            border-radius: 14px;
            overflow: hidden;
            box-shadow: 0 10px 36px rgba(0, 0, 0, 0.45);
            backdrop-filter: blur(12px);
        }
        .hero-img {
            width: 100%;
            height: 300px;
            object-fit: cover;
            display: block;
            background: #0b1c2c;
        }
        .main-body { padding: 30px; }
        .badges {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            margin-bottom: 14px;
        }
        .badge {
            padding: 5px 13px;
            border-radius: 999px;
            font-size: 13px;
            font-weight: 600;
            background: rgba(255, 183, 3, 0.16);
            color: #ffb703;
            border: 1px solid rgba(255, 183, 3, 0.35);
        }
        .badge-mode {
            background: rgba(56, 189, 248, 0.14);
            color: #38bdf8;
            border: 1px solid rgba(56, 189, 248, 0.35);
        }
        h1 {
            font-size: 30px;
            line-height: 1.25;
            margin-bottom: 14px;
            color: #ffffff;
        }
        .short-quote {
            font-size: 16px;
            color: #e2e8f0;
            line-height: 1.6;
            padding: 16px 18px;
            border-left: 3px solid #ffb703;
            background: rgba(11, 28, 44, 0.65);
            border-radius: 0 8px 8px 0;
            margin-bottom: 24px;
        }
        .section-heading {
            font-size: 18px;
            color: #ffb703;
            margin-bottom: 10px;
        }
        .full-details {
            font-size: 15px;
            color: #cbd5e1;
            line-height: 1.8;
            white-space: pre-line;
        }
        .sidebar-card {
            padding: 26px;
            position: sticky;
            top: 24px;
            text-align: center;
        }
        .avatar-circle {
            width: 78px;
            height: 78px;
            border-radius: 50%;
            margin: 0 auto 12px;
            background: linear-gradient(135deg, #ffb703, #fb8500);
            color: #0b1c2c;
            font-size: 30px;
            font-weight: bold;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 4px 16px rgba(255, 183, 3, 0.35);
        }
        .tutor-title {
            font-size: 20px;
            font-weight: bold;
            color: #ffffff;
        }
        .tutor-sub {
            font-size: 13px;
            color: #94a3b8;
            margin-top: 4px;
            margin-bottom: 18px;
        }
        .stat-box {
            background: rgba(11, 28, 44, 0.8);
            border: 1px solid rgba(255, 255, 255, 0.1);
            border-radius: 10px;
            padding: 14px;
            margin-bottom: 16px;
        }
        .stat-label {
            font-size: 12px;
            color: #94a3b8;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .stat-price {
            font-size: 24px;
            font-weight: bold;
            color: #ffb703;
            margin-top: 4px;
        }
        .info-list {
            text-align: left;
            font-size: 13px;
            color: #cbd5e1;
            margin-bottom: 20px;
            display: flex;
            flex-direction: column;
            gap: 8px;
        }
        .btn-block {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            width: 100%;
            padding: 12px 16px;
            border-radius: 8px;
            font-weight: bold;
            font-size: 14px;
            text-decoration: none;
            text-align: center;
            cursor: pointer;
            border: none;
            margin-bottom: 10px;
            transition: transform 0.15s ease, background-color 0.2s, border-color 0.2s;
        }
        .btn-gold {
            background: #ffb703;
            color: #0b1c2c;
        }
        .btn-gold:hover { background: #ffca28; transform: translateY(-1px); }
        .btn-toggle {
            background: rgba(15, 23, 42, 0.9);
            color: #e2e8f0;
            border: 1px solid rgba(148, 163, 184, 0.4);
        }
        .btn-toggle:hover {
            background: rgba(30, 41, 59, 0.95);
            border-color: #ffb703;
            color: #ffb703;
        }
        .btn-unavailable {
            background: rgba(100, 116, 139, 0.2);
            color: #cbd5e1;
            border: 1px solid rgba(148, 163, 184, 0.35);
            cursor: not-allowed;
            opacity: 0.92;
        }
        .btn-unavailable:hover {
            transform: none;
            background: rgba(100, 116, 139, 0.2);
        }
        .btn-enrolled {
            background: rgba(22, 163, 74, 0.24);
            color: #86efac;
            border: 1px solid rgba(74, 222, 128, 0.45);
            cursor: default;
        }
        .btn-enrolled:hover { transform: none; }
        .btn-danger {
            background: rgba(220, 38, 38, 0.85);
            color: #ffffff;
        }
        .btn-danger:hover { background: #dc2626; }
        .edit-panel {
            background: rgba(18, 30, 49, 0.92);
            border: 1px solid rgba(255, 183, 3, 0.35);
            border-radius: 14px;
            padding: 30px;
            backdrop-filter: blur(12px);
        }
        .edit-panel h2 {
            font-size: 24px;
            color: #ffb703;
            margin-bottom: 6px;
        }
        .edit-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 16px;
            margin-top: 20px;
        }
        .full-col { grid-column: span 2; }
        label {
            display: block;
            font-size: 13px;
            color: #cbd5e1;
            margin-bottom: 6px;
        }
        .checkbox-label {
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 14px;
            color: #e2e8f0;
            cursor: pointer;
            margin-bottom: 0;
        }
        .checkbox-label input[type="checkbox"] {
            width: auto;
            accent-color: #ffb703;
            cursor: pointer;
        }
        input[type="text"],
        input[type="number"],
        input[type="url"],
        input[type="file"],
        select,
        textarea {
            width: 100%;
            padding: 10px 12px;
            border-radius: 6px;
            border: 1px solid rgba(255, 255, 255, 0.2);
            background: rgba(11, 28, 44, 0.9);
            color: #ffffff;
            font-size: 14px;
            font-family: inherit;
        }
        textarea { resize: vertical; }
        input:focus, select:focus, textarea:focus {
            outline: none;
            border-color: #ffb703;
        }
        .edit-actions {
            display: flex;
            gap: 12px;
            margin-top: 22px;
            flex-wrap: wrap;
        }
        .btn-cancel {
            padding: 11px 20px;
            border-radius: 6px;
            border: 1px solid rgba(255, 255, 255, 0.25);
            color: #e2e8f0;
            text-decoration: none;
            font-size: 14px;
        }
        .btn-cancel:hover { border-color: #ffb703; color: #ffb703; }
        footer {
            text-align: center;
            padding: 18px;
            font-size: 13px;
            color: #94a3b8;
            background: rgba(11, 28, 44, 0.9);
            border-top: 1px solid rgba(255, 255, 255, 0.06);
        }
        @media (max-width: 860px) {
            .superprof-layout { grid-template-columns: 1fr; }
            .sidebar-card { position: static; }
            .edit-grid { grid-template-columns: 1fr; }
            .full-col { grid-column: auto; }
        }
    </style>
</head>
<body>

    <header>
        <a href="courses.php" class="brand">Magántanár kereső.hu</a>
        <div class="header-actions">
            <a href="courses.php" class="nav-link">Összes kurzus</a>
            <?php if ($loggedInRole === "teacher"): ?>
                <a href="manage_courses.php" class="nav-link">Saját hirdetéseim</a>
                <a href="teacher_enrollments.php" class="nav-link">Jelentkezők</a>
            <?php endif; ?>
            <a href="<?= htmlspecialchars($dashboardUrl) ?>" class="profile-btn">
                <?= htmlspecialchars($profileLabel) ?>
            </a>
        </div>
    </header>

    <main class="container">
        <div class="top-bar">
            <a href="<?= $isOwner ? 'manage_courses.php' : 'courses.php' ?>" class="back-link">
                &larr; <?= $isOwner ? 'Vissza a saját kurzusaimhoz' : 'Vissza a kurzusok listájához' ?>
            </a>
        </div>

        <?php if ($successMsg !== ""): ?>
            <div class="alert-ok"><?= $successMsg ?></div>
        <?php endif; ?>

        <?php if ($errorMsg !== "" && !$course): ?>
            <div class="alert-err"><?= $errorMsg ?></div>
        <?php elseif ($course): ?>
            <?php if ($errorMsg !== ""): ?>
                <div class="alert-err"><?= $errorMsg ?></div>
            <?php endif; ?>

            <?php
                $imgSrc = trim($course["image_url"] ?? "");
                if ($imgSrc === "") {
                    $imgSrc = "https://images.unsplash.com/photo-1513258496099-48168024aec0?auto=format&fit=crop&w=1200&q=80";
                }
                $initial = mb_strtoupper(mb_substr(trim($course["teacher_name"]), 0, 1, "UTF-8"), "UTF-8");
            ?>

            <?php if ($editMode && $isOwner): ?>
                <div class="edit-panel">
                    <h2>Kurzus és profiladatok szerkesztése</h2>
                    <p style="color:#94a3b8; font-size:14px;">Módosítsd a kurzus bármelyik adatát, képét vagy leírását, majd mentsd el.</p>

                    <form method="POST" action="course_detail.php?id=<?= $courseId ?>" enctype="multipart/form-data">
                        <div class="edit-grid">
                            <div>
                                <label for="title">Kurzus címe *</label>
                                <input type="text" id="title" name="title" value="<?= htmlspecialchars($course["title"]) ?>" required>
                            </div>

                            <div>
                                <label for="subject">Tantárgy *</label>
                                <input type="text" id="subject" name="subject" value="<?= htmlspecialchars($course["subject"]) ?>" required>
                            </div>

                            <div>
                                <label for="mode">Oktatási forma *</label>
                                <select id="mode" name="mode">
                                    <option value="online" <?= $course["mode"] === "online" ? "selected" : "" ?>>Online</option>
                                    <option value="szemelyes" <?= $course["mode"] === "szemelyes" ? "selected" : "" ?>>Személyes</option>
                                    <option value="mindketto" <?= $course["mode"] === "mindketto" ? "selected" : "" ?>>Online &amp; Személyes</option>
                                </select>
                            </div>

                            <div>
                                <label for="price_huf">Óradíj (Ft / alkalom) *</label>
                                <input type="number" id="price_huf" name="price_huf" min="0" step="500" value="<?= (int)$course["price_huf"] ?>" required>
                            </div>

                            <div>
                                <label for="image_file">Új borítókép feltöltése (opcionális)</label>
                                <input type="file" id="image_file" name="image_file" accept=".jpg,.jpeg,.png,.webp,.gif">
                            </div>

                            <div>
                                <label for="image_url">Vagy borítókép URL</label>
                                <input type="url" id="image_url" name="image_url" value="<?= htmlspecialchars($course["image_url"]) ?>">
                            </div>

                            <div class="full-col">
                                <label class="checkbox-label">
                                    <input type="checkbox" name="hide_email" value="1" <?= !empty($course["hide_email"]) ? "checked" : "" ?>>
                                    <span>E-mail letiltása / elrejtése ("Email nem elérhető")</span>
                                </label>
                            </div>

                            <div class="full-col">
                                <label for="short_description">Rövid összefoglaló *</label>
                                <textarea id="short_description" name="short_description" rows="2" required><?= htmlspecialchars($course["short_description"]) ?></textarea>
                            </div>

                            <div class="full-col">
                                <label for="full_details">Részletes bemutatkozás és tematika *</label>
                                <textarea id="full_details" name="full_details" rows="8" required><?= htmlspecialchars($course["full_details"]) ?></textarea>
                            </div>
                        </div>

                        <div class="edit-actions">
                            <button type="submit" name="save_course" class="btn-block btn-gold" style="width:auto; padding:11px 26px; margin:0;">
                                Változtatások mentése
                            </button>
                            <a href="course_detail.php?id=<?= $courseId ?>" class="btn-cancel">Mégse</a>
                        </div>
                    </form>
                </div>

            <?php else: ?>
                <div class="superprof-layout">
                    <div class="main-panel">
                        <img src="<?= htmlspecialchars($imgSrc) ?>" alt="<?= htmlspecialchars($course["title"]) ?>" class="hero-img">
                        <div class="main-body">
                            <div class="badges">
                                <span class="badge"><?= htmlspecialchars($course["subject"]) ?></span>
                                <span class="badge badge-mode"><?= htmlspecialchars(formatModeLabel($course["mode"])) ?></span>
                            </div>

                            <h1><?= htmlspecialchars($course["title"]) ?></h1>

                            <div class="short-quote">
                                <?= htmlspecialchars($course["short_description"]) ?>
                            </div>

                            <h2 class="section-heading">A kurzusról és az oktatás menetéről</h2>
                            <div class="full-details"><?= htmlspecialchars($course["full_details"]) ?></div>
                        </div>
                    </div>

                    <aside class="sidebar-card">
                        <div class="avatar-circle"><?= htmlspecialchars($initial) ?></div>
                        <div class="tutor-title"><?= htmlspecialchars($course["teacher_name"]) ?></div>
                        <div class="tutor-sub">Magántanár &bull; <?= htmlspecialchars($course["subject"]) ?></div>

                        <div class="stat-box">
                            <div class="stat-label">Óradíj</div>
                            <div class="stat-price"><?= number_format((int)$course["price_huf"], 0, ",", " ") ?> Ft</div>
                        </div>

                        <div class="info-list">
                            <div><strong>Forma:</strong> <?= htmlspecialchars(formatModeLabel($course["mode"])) ?></div>
                            <div><strong>Közzétéve:</strong> <?= htmlspecialchars(date("Y. m. d.", strtotime($course["created_at"]))) ?></div>
                            <div>
                                <strong>E-mail:</strong>
                                <?php if ($emailHidden): ?>
                                    <span style="color:#94a3b8;">Email nem elérhető</span>
                                <?php elseif (!empty($course["teacher_email"])): ?>
                                    <?= htmlspecialchars($course["teacher_email"]) ?>
                                <?php else: ?>
                                    <span style="color:#94a3b8;">Email nem elérhető</span>
                                <?php endif; ?>
                            </div>
                        </div>

                        <?php if ($isOwner): ?>
                            <a href="course_detail.php?id=<?= $courseId ?>&edit=1" class="btn-block btn-gold">
                                &#9998; Hirdetés szerkesztése
                            </a>
                            <form method="POST" action="course_detail.php?id=<?= $courseId ?>">
                                <button type="submit" name="toggle_email" class="btn-block btn-toggle">
                                    <?= $emailHidden ? "E-mail engedélyezése" : "Email nem elérhető" ?>
                                </button>
                            </form>
                            <form method="POST" action="course_detail.php?id=<?= $courseId ?>" onsubmit="return confirm('Biztosan véglegesen törlöd ezt a hirdetést?');">
                                <button type="submit" name="delete_course" class="btn-block btn-danger">
                                    Hirdetés törlése
                                </button>
                            </form>
                        <?php else: ?>
                            <?php if ($emailHidden || empty($course["teacher_email"])): ?>
                                <button type="button" class="btn-block btn-unavailable" disabled>
                                    Email nem elérhető
                                </button>
                            <?php else: ?>
                                <a href="mailto:<?= htmlspecialchars($course["teacher_email"]) ?>?subject=<?= rawurlencode('Óraegyeztetés: ' . $course['title']) ?>" class="btn-block btn-gold">
                                    Óra foglalása / Üzenet
                                </a>
                            <?php endif; ?>

                            <?php if ($isEnrolled): ?>
                                <button type="button" class="btn-block btn-enrolled" disabled>
                                    Jelentkezve &#10003;
                                </button>
                            <?php else: ?>
                                <form method="POST" action="course_detail.php?id=<?= $courseId ?>">
                                    <button type="submit" name="enroll_course" class="btn-block btn-gold">
                                        Feljelentkezés
                                    </button>
                                </form>
                            <?php endif; ?>
                        <?php endif; ?>
                    </aside>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </main>

    <footer>
        &copy; 2026 Minden jog fenntartva. | Magántanár kereső.hu
    </footer>

</body>
</html>
