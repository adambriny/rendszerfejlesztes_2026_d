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
    <link rel="stylesheet" href="css/style.css">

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