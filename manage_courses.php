<?php
    session_start();
    require_once("dbconnect.php");

    if (!isset($_SESSION["user"]) || $_SESSION["user"]["role"] !== "teacher") {
        header("location: login_teacher.php");
        exit();
    }

    $teacherId = (int)$_SESSION["user"]["id"];
    $teacherDisplayName = $_SESSION["user"]["display_name"];
    $success = "";
    $error = "";

    // Saját kurzus törlése
    if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["delete_course_id"]) && !empty($dbConn)) {
        $delId = (int)$_POST["delete_course_id"];
        try {
            $delStmt = $dbConn->prepare("DELETE FROM courses WHERE id = :id AND teacher_id = :tid");
            $delStmt->bindValue(":id", $delId, PDO::PARAM_INT);
            $delStmt->bindValue(":tid", $teacherId, PDO::PARAM_INT);
            $delStmt->execute();
            $success = "A kurzushirdetés sikeresen törölve lett.";
        } catch (PDOException $e) {
            $error = "Törlési hiba: " . htmlspecialchars($e->getMessage());
        }
    }

    // Új kurzushirdetés feladása
    if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["create_course"]) && !empty($dbConn)) {
        $title = trim($_POST["title"] ?? "");
        $subject = trim($_POST["subject"] ?? "");
        $mode = $_POST["mode"] ?? "online";
        $priceHuf = trim($_POST["price_huf"] ?? "0");
        $hideEmail = isset($_POST["hide_email"]) ? 1 : 0;
        $imageUrlInput = trim($_POST["image_url"] ?? "");
        $shortDesc = trim($_POST["short_description"] ?? "");
        $fullDetails = trim($_POST["full_details"] ?? "");

        if ($title === "" || $subject === "" || $shortDesc === "" || $fullDetails === "") {
            $error = "A cím, tantárgy, rövid leírás és részletes leírás megadása kötelező!";
        } elseif (!in_array($mode, ["online", "szemelyes", "mindketto"], true)) {
            $error = "Érvénytelen oktatási forma.";
        } elseif (!ctype_digit($priceHuf)) {
            $error = "Az óradíj csak pozitív egész szám lehet.";
        } else {
            $finalImageUrl = $imageUrlInput;

            if (isset($_FILES["image_file"]) && $_FILES["image_file"]["error"] === UPLOAD_ERR_OK) {
                $allowedExt = ["jpg", "jpeg", "png", "webp", "gif"];
                $ext = strtolower(pathinfo($_FILES["image_file"]["name"], PATHINFO_EXTENSION));

                if (!in_array($ext, $allowedExt, true)) {
                    $error = "Csak JPG, PNG, WEBP vagy GIF kép tölthető fel.";
                } else {
                    $uploadDir = __DIR__ . "/uploads";
                    if (!is_dir($uploadDir)) {
                        mkdir($uploadDir, 0755, true);
                    }
                    $newFileName = "course_" . $teacherId . "_" . time() . "_" . bin2hex(random_bytes(4)) . "." . $ext;
                    $targetPath = $uploadDir . "/" . $newFileName;

                    if (move_uploaded_file($_FILES["image_file"]["tmp_name"], $targetPath)) {
                        $finalImageUrl = "uploads/" . $newFileName;
                    } else {
                        $error = "Nem sikerült elmenteni a feltöltött képet.";
                    }
                }
            }

            if ($error === "") {
                if ($finalImageUrl === "") {
                    $finalImageUrl = "https://images.unsplash.com/photo-1513258496099-48168024aec0?auto=format&fit=crop&w=800&q=80";
                }

                try {
                    $ins = $dbConn->prepare(
                        "INSERT INTO courses (teacher_id, title, subject, teacher_name, mode, price_huf, hide_email, image_url, short_description, full_details)
                         VALUES (:teacher_id, :title, :subject, :teacher_name, :mode, :price_huf, :hide_email, :image_url, :short_description, :full_details)"
                    );
                    $ins->bindValue(":teacher_id", $teacherId, PDO::PARAM_INT);
                    $ins->bindValue(":title", $title, PDO::PARAM_STR);
                    $ins->bindValue(":subject", $subject, PDO::PARAM_STR);
                    $ins->bindValue(":teacher_name", $teacherDisplayName, PDO::PARAM_STR);
                    $ins->bindValue(":mode", $mode, PDO::PARAM_STR);
                    $ins->bindValue(":price_huf", (int)$priceHuf, PDO::PARAM_INT);
                    $ins->bindValue(":hide_email", $hideEmail, PDO::PARAM_INT);
                    $ins->bindValue(":image_url", $finalImageUrl, PDO::PARAM_STR);
                    $ins->bindValue(":short_description", $shortDesc, PDO::PARAM_STR);
                    $ins->bindValue(":full_details", $fullDetails, PDO::PARAM_STR);
                    $ins->execute();

                    $success = "A kurzushirdetés sikeresen közzétéve!";
                } catch (PDOException $e) {
                    $error = "Adatbázis mentési hiba: " . htmlspecialchars($e->getMessage());
                }
            }
        }
    }

    $myCourses = [];
    if (!empty($dbConn)) {
        $stmt = $dbConn->prepare("SELECT * FROM courses WHERE teacher_id = :tid ORDER BY created_at DESC, id DESC");
        $stmt->bindValue(":tid", $teacherId, PDO::PARAM_INT);
        $stmt->execute();
        $myCourses = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
?>
<!DOCTYPE html>
<html lang="hu">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kurzusok Hirdetése és Kezelése - Oktatói Portál</title>
    <link rel="stylesheet" href="style/main.css">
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
            color: #ffb703;
            text-decoration: none;
        }
        .header-links {
            display: flex;
            gap: 12px;
            align-items: center;
        }
        .btn-outline {
            border: 1px solid rgba(255, 255, 255, 0.25);
            color: #ffffff;
            padding: 8px 14px;
            border-radius: 6px;
            text-decoration: none;
            font-size: 13px;
        }
        .btn-outline:hover { border-color: #ffb703; color: #ffb703; }
        .btn-gold {
            background: #ffb703;
            color: #0b1c2c;
            padding: 8px 16px;
            border-radius: 6px;
            text-decoration: none;
            font-size: 13px;
            font-weight: bold;
        }
        .container {
            max-width: 1040px;
            margin: 34px auto;
            padding: 0 20px;
            width: 100%;
            flex: 1;
        }
        h1 { font-size: 28px; margin-bottom: 6px; }
        .sub { color: #cbd5e1; font-size: 14px; margin-bottom: 24px; }
        .panel {
            background: rgba(18, 30, 49, 0.88);
            border: 1px solid rgba(255, 255, 255, 0.15);
            border-radius: 12px;
            padding: 26px;
            margin-bottom: 30px;
            backdrop-filter: blur(12px);
        }
        .panel h2 {
            font-size: 20px;
            color: #ffb703;
            margin-bottom: 18px;
        }
        .form-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 16px;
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
            background: rgba(11, 28, 44, 0.88);
            color: #ffffff;
            font-size: 14px;
            font-family: inherit;
        }
        textarea { resize: vertical; }
        input:focus, select:focus, textarea:focus {
            outline: none;
            border-color: #ffb703;
        }
        .submit-btn {
            margin-top: 18px;
            background: #ffb703;
            color: #0b1c2c;
            border: none;
            padding: 12px 24px;
            border-radius: 6px;
            font-weight: bold;
            font-size: 15px;
            cursor: pointer;
        }
        .submit-btn:hover { background: #ffca28; }
        .alert-ok {
            background: rgba(22, 163, 74, 0.25);
            border: 1px solid rgba(74, 222, 128, 0.45);
            color: #bbf7d0;
            padding: 12px 16px;
            border-radius: 8px;
            margin-bottom: 18px;
        }
        .alert-err {
            background: rgba(220, 38, 38, 0.25);
            border: 1px solid rgba(248, 113, 113, 0.45);
            color: #fecaca;
            padding: 12px 16px;
            border-radius: 8px;
            margin-bottom: 18px;
        }
        .course-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 16px;
            padding: 14px 0;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
        }
        .course-item:last-child { border-bottom: none; }
        .item-actions { display: flex; gap: 10px; }
        .del-btn {
            background: #dc2626;
            color: #fff;
            border: none;
            padding: 7px 13px;
            border-radius: 6px;
            font-size: 13px;
            font-weight: bold;
            cursor: pointer;
        }
        .del-btn:hover { background: #b91c1c; }
        footer {
            text-align: center;
            padding: 18px;
            font-size: 13px;
            color: #94a3b8;
            background: rgba(11, 28, 44, 0.9);
        }
        .enrollments-cta-wrap {
            display: flex;
            justify-content: center;
            margin: 8px 0 28px;
        }
        .btn-enrollments-big {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 14px 32px;
            border-radius: 10px;
            background: rgba(18, 30, 49, 0.92);
            border: 2px solid #ffb703;
            color: #ffb703;
            font-size: 16px;
            font-weight: bold;
            text-decoration: none;
            box-shadow: 0 8px 24px rgba(0, 0, 0, 0.35);
            transition: transform 0.15s ease, background-color 0.2s, color 0.2s;
        }
        .btn-enrollments-big:hover {
            background: #ffb703;
            color: #0b1c2c;
            transform: translateY(-2px);
        }
        @media (max-width: 700px) {
            .form-grid { grid-template-columns: 1fr; }
            .full-col { grid-column: auto; }
        }
    </style>
</head>
<body>

    <header>
        <a href="teacher_dashboard.php" class="brand">Oktatói Kurzuskezelő</a>
        <div class="header-links">
            <a href="courses.php" class="btn-outline">Publikus hirdetések megtekintése</a>
            <a href="teacher_dashboard.php" class="btn-gold">Vissza a vezérlőpultra</a>
        </div>
    </header>

    <main class="container">
        <h1>Kurzusok Hirdetése</h1>
        <p class="sub">Hirdető oktató: <strong><?= htmlspecialchars($teacherDisplayName) ?></strong></p>

        <?php if ($success !== ""): ?>
            <div class="alert-ok"><?= $success ?></div>
        <?php endif; ?>
        <?php if ($error !== ""): ?>
            <div class="alert-err"><?= $error ?></div>
        <?php endif; ?>

        <div class="panel">
            <h2>Új kurzushirdetés feladása</h2>
            <form method="POST" action="manage_courses.php" enctype="multipart/form-data">
                <div class="form-grid">
                    <div>
                        <label for="title">Kurzus címe *</label>
                        <input type="text" id="title" name="title" required placeholder="pl. Intenzív Német C1 Nyelvvizsga Felkészítő">
                    </div>

                    <div>
                        <label for="subject">Tantárgy / Kategória *</label>
                        <input type="text" id="subject" name="subject" required placeholder="pl. Német nyelv, Programozás, Matematika">
                    </div>

                    <div>
                        <label for="mode">Oktatási forma *</label>
                        <select id="mode" name="mode">
                            <option value="online">Online</option>
                            <option value="szemelyes">Személyes</option>
                            <option value="mindketto">Online &amp; Személyes</option>
                        </select>
                    </div>

                    <div>
                        <label for="price_huf">Óradíj (Ft / alkalom) *</label>
                        <input type="number" id="price_huf" name="price_huf" min="0" step="500" value="5000" required>
                    </div>

                    <div>
                        <label for="image_file">Borítókép feltöltése (opcionális)</label>
                        <input type="file" id="image_file" name="image_file" accept=".jpg,.jpeg,.png,.webp,.gif">
                    </div>

                    <div>
                        <label for="image_url">Vagy borítókép URL (opcionális)</label>
                        <input type="url" id="image_url" name="image_url" placeholder="https://...">
                    </div>

                    <div class="full-col">
                        <label class="checkbox-label">
                            <input type="checkbox" name="hide_email" value="1">
                            <span>Regisztrációs e-mail cím elrejtése a publikus profilon</span>
                        </label>
                    </div>

                    <div class="full-col">
                        <label for="short_description">Rövid leírás (a kártyán jelenik meg) *</label>
                        <textarea id="short_description" name="short_description" rows="2" required placeholder="2-3 mondatos összefoglaló a kurzusról..."></textarea>
                    </div>

                    <div class="full-col">
                        <label for="full_details">Részletes kurzusleírás (a részletek oldalon jelenik meg) *</label>
                        <textarea id="full_details" name="full_details" rows="6" required placeholder="Tematika, órák hossza, kiknek ajánlott, időpont-egyeztetés..."></textarea>
                    </div>
                </div>

                <button type="submit" name="create_course" class="submit-btn">Hirdetés közzététele</button>
            </form>
        </div>

        <div class="panel">
            
            <div class="enrollments-cta-wrap">
                <a href="teacher_enrollments.php" class="btn-enrollments-big">
                    Feljelentkezett diákok
                </a>
            </div>

            <h2>Saját közzétett kurzusaim (<?= count($myCourses) ?>)</h2>
            <?php if (empty($myCourses)): ?>
                <p style="color:#94a3b8; font-size:14px;">Még nem tettél közzé egyetlen kurzust sem.</p>
            <?php else: ?>
                <?php foreach ($myCourses as $c): ?>
                    <div class="course-item">
                        <div>
                            <a href="course_detail.php?id=<?= (int)$c["id"] ?>" style="color:#ffffff; text-decoration:none;">
                                <strong><?= htmlspecialchars($c["title"]) ?></strong>
                            </a>
                            <div style="font-size:13px; color:#94a3b8; margin-top:3px;">
                                <?= htmlspecialchars($c["subject"]) ?> &bull; <?= number_format((int)$c["price_huf"], 0, ",", " ") ?> Ft
                            </div>
                        </div>
                        <div class="item-actions">
                            <a href="course_detail.php?id=<?= (int)$c["id"] ?>" class="btn-outline">Megnyitás</a>
                            <form method="POST" action="manage_courses.php" onsubmit="return confirm('Biztosan törlöd ezt a hirdetést?');">
                                <input type="hidden" name="delete_course_id" value="<?= (int)$c["id"] ?>">
                                <button type="submit" class="del-btn">Törlés</button>
                            </form>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </main>

    <footer>
        &copy; 2026 Minden jog fenntartva. | Magántanár kereső.hu
    </footer>

</body>
</html>