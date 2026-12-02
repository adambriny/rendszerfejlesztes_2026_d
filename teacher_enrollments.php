<?php
    session_start();
    require_once("dbconnect.php");

    if (!isset($_SESSION["user"]) || $_SESSION["user"]["role"] !== "teacher") {
        header("location: login_teacher.php");
        exit();
    }

    $teacherId = (int)$_SESSION["user"]["id"];
    $teacherDisplayName = $_SESSION["user"]["display_name"] ?? "Oktató";
    $success = "";
    $error = "";
    $notice = "";

    // Házi feladat kiosztása a kiválasztott jelentkező diákra
    if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["assign_homework"]) && !empty($dbConn)) {
        $targetCourseId = (int)($_POST["course_id"] ?? 0);
        $targetStudentId = (int)($_POST["student_id"] ?? 0);
        $hwTitle = trim($_POST["hw_title"] ?? "");
        $hwDesc = trim($_POST["hw_description"] ?? "");
        $hwDue = trim($_POST["hw_due_date"] ?? "");

        if ($targetCourseId <= 0 || $targetStudentId <= 0 || $hwTitle === "" || $hwDesc === "") {
            $error = "A házi feladat címe és leírása kötelező!";
        } else {
            try {
                // Ellenőrizzük, hogy a kurzus a bejelentkezett oktatóé-e és a diák valóban feljelentkezett-e rá
                $ver = $dbConn->prepare(
                    "SELECT 1
                     FROM course_enrollments ce
                     INNER JOIN courses c ON ce.course_id = c.id
                     WHERE ce.course_id = :cid AND ce.student_id = :sid AND c.teacher_id = :tid
                     LIMIT 1"
                );
                $ver->bindValue(":cid", $targetCourseId, PDO::PARAM_INT);
                $ver->bindValue(":sid", $targetStudentId, PDO::PARAM_INT);
                $ver->bindValue(":tid", $teacherId, PDO::PARAM_INT);
                $ver->execute();

                if (!$ver->fetchColumn()) {
                    $error = "Érvénytelen kurzus vagy diák jelentkezés.";
                } else {
                    $insHw = $dbConn->prepare(
                        "INSERT INTO homework_assignments (course_id, teacher_id, student_id, title, description, due_date)
                         VALUES (:cid, :tid, :sid, :title, :descr, :due)"
                    );
                    $insHw->bindValue(":cid", $targetCourseId, PDO::PARAM_INT);
                    $insHw->bindValue(":tid", $teacherId, PDO::PARAM_INT);
                    $insHw->bindValue(":sid", $targetStudentId, PDO::PARAM_INT);
                    $insHw->bindValue(":title", $hwTitle, PDO::PARAM_STR);
                    $insHw->bindValue(":descr", $hwDesc, PDO::PARAM_STR);
                    if ($hwDue !== "" && preg_match('/^\d{4}-\d{2}-\d{2}$/', $hwDue)) {
                        $insHw->bindValue(":due", $hwDue, PDO::PARAM_STR);
                    } else {
                        $insHw->bindValue(":due", null, PDO::PARAM_NULL);
                    }
                    $insHw->execute();
                    $success = "A házi feladat sikeresen kiadva a diák számára!";
                }
            } catch (PDOException $e) {
                $error = "Hiba a házi feladat mentésekor: " . htmlspecialchars($e->getMessage());
            }
        }
    }

    $applicants = [];
    if (!empty($dbConn)) {
        $q = $dbConn->prepare(
            "SELECT ce.id AS enrollment_id,
                    ce.course_id,
                    ce.student_id,
                    ce.created_at AS applied_at,
                    c.title AS course_title,
                    c.subject AS course_subject,
                    u.username,
                    u.email
             FROM course_enrollments ce
             INNER JOIN courses c ON ce.course_id = c.id
             INNER JOIN users u ON ce.student_id = u.id
             WHERE c.teacher_id = :tid
             ORDER BY ce.created_at DESC, ce.id DESC"
        );
        $q->bindValue(":tid", $teacherId, PDO::PARAM_INT);
        $q->execute();
        $applicants = $q->fetchAll(PDO::FETCH_ASSOC);
    }

    $activeHwFormKey = isset($_POST["open_hw_key"]) ? (string)$_POST["open_hw_key"] : "";
?>
<!DOCTYPE html>
<html lang="hu">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Feljelentkezett Diákok - Oktatói Portál</title>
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
            flex-wrap: wrap;
        }
        .btn-outline {
            border: 1px solid rgba(255, 255, 255, 0.25);
            color: #ffffff;
            padding: 8px 14px;
            border-radius: 6px;
            text-decoration: none;
            font-size: 13px;
        }
        .btn-outline:hover, .btn-outline.active {
            border-color: #ffb703;
            color: #ffb703;
        }
        .btn-gold {
            background: #ffb703;
            color: #0b1c2c;
            padding: 8px 16px;
            border-radius: 6px;
            text-decoration: none;
            font-size: 13px;
            font-weight: bold;
            border: none;
            cursor: pointer;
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
        .tab-bar {
            display: flex;
            gap: 10px;
            margin-bottom: 20px;
            flex-wrap: wrap;
        }
        .tab-link {
            padding: 10px 18px;
            border-radius: 8px;
            text-decoration: none;
            font-size: 14px;
            font-weight: bold;
            background: rgba(18, 30, 49, 0.85);
            color: #cbd5e1;
            border: 1px solid rgba(255, 255, 255, 0.15);
        }
        .tab-link:hover { border-color: #ffb703; color: #ffb703; }
        .tab-link.active {
            background: #ffb703;
            color: #0b1c2c;
            border-color: #ffb703;
        }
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
        .alert-info {
            background: rgba(56, 189, 248, 0.18);
            border: 1px solid rgba(56, 189, 248, 0.45);
            color: #bae6fd;
            padding: 12px 16px;
            border-radius: 8px;
            margin-bottom: 18px;
        }
        .applicant-row {
            padding: 16px 0;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
        }
        .applicant-row:last-child { border-bottom: none; }
        .applicant-top {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 16px;
            flex-wrap: wrap;
        }
        .student-name {
            font-size: 16px;
            font-weight: bold;
            color: #ffffff;
        }
        .applicant-meta {
            font-size: 13px;
            color: #94a3b8;
            margin-top: 4px;
        }
        .row-actions {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }
        .btn-msg {
            background: rgba(56, 189, 248, 0.16);
            color: #7dd3fc;
            border: 1px solid rgba(56, 189, 248, 0.45);
            padding: 8px 14px;
            border-radius: 6px;
            font-size: 13px;
            font-weight: bold;
            cursor: pointer;
        }
        .btn-msg:hover { background: rgba(56, 189, 248, 0.28); }
        .btn-hw {
            background: #ffb703;
            color: #0b1c2c;
            border: none;
            padding: 8px 14px;
            border-radius: 6px;
            font-size: 13px;
            font-weight: bold;
            cursor: pointer;
        }
        .btn-hw:hover { background: #ffca28; }
        .hw-box {
            margin-top: 14px;
            padding: 16px;
            border-radius: 8px;
            background: rgba(11, 28, 44, 0.85);
            border: 1px solid rgba(255, 183, 3, 0.35);
            display: none;
        }
        .hw-box.open { display: block; }
        .hw-box label {
            display: block;
            font-size: 12px;
            color: #cbd5e1;
            margin-bottom: 5px;
            margin-top: 10px;
        }
        .hw-box label:first-child { margin-top: 0; }
        .hw-box input[type="text"],
        .hw-box input[type="date"],
        .hw-box textarea {
            width: 100%;
            padding: 9px 11px;
            border-radius: 6px;
            border: 1px solid rgba(255, 255, 255, 0.2);
            background: rgba(18, 30, 49, 0.95);
            color: #ffffff;
            font-size: 13px;
            font-family: inherit;
        }
        footer {
            text-align: center;
            padding: 18px;
            font-size: 13px;
            color: #94a3b8;
            background: rgba(11, 28, 44, 0.9);
        }
    </style>
</head>
<body>

    <header>
        <a href="teacher_dashboard.php" class="brand">Oktatói Kurzuskezelő</a>
        <div class="header-links">
            <a href="courses.php" class="btn-outline">Publikus hirdetések</a>
            <a href="teacher_dashboard.php" class="btn-gold">Vissza a vezérlőpultra</a>
        </div>
    </header>

    <main class="container">
        <h1>Feljelentkezett Diákok</h1>
        <p class="sub">Oktató: <strong><?= htmlspecialchars($teacherDisplayName) ?></strong></p>

        <div class="tab-bar">
            <a href="manage_courses.php" class="tab-link">Kurzusaim kezelése</a>
            <a href="teacher_enrollments.php" class="tab-link active">Feljelentkezett diákok (<?= count($applicants) ?>)</a>
        </div>

        <?php if ($success !== ""): ?>
            <div class="alert-ok"><?= $success ?></div>
        <?php endif; ?>
        <?php if ($error !== ""): ?>
            <div class="alert-err"><?= $error ?></div>
        <?php endif; ?>
        <div id="msgPlaceholderNotice" class="alert-info" style="display:none;"></div>

        <div class="panel">
            <h2>Kurzusaidra feljelentkezett hallgatók</h2>

            <?php if (empty($applicants)): ?>
                <p style="color:#94a3b8; font-size:14px;">Még egyetlen diák sem jelentkezett fel a kurzusaidra.</p>
            <?php else: ?>
                <?php foreach ($applicants as $app): ?>
                    <?php $rowKey = (int)$app["course_id"] . "_" . (int)$app["student_id"]; ?>
                    <div class="applicant-row">
                        <div class="applicant-top">
                            <div>
                                <div class="student-name"><?= htmlspecialchars($app["username"]) ?></div>
                                <div class="applicant-meta">
                                    Kurzus: <strong><?= htmlspecialchars($app["course_title"]) ?></strong> (<?= htmlspecialchars($app["course_subject"]) ?>)
                                    &bull; <?= htmlspecialchars($app["email"]) ?>
                                    &bull; Jelentkezve: <?= htmlspecialchars(date("Y. m. d.", strtotime($app["applied_at"]))) ?>
                                </div>
                            </div>
                            <div class="row-actions">
                                <button type="button" class="btn-msg" onclick="showMsgPlaceholder('<?= htmlspecialchars($app['username'], ENT_QUOTES) ?>')">
                                    Üzenet írása
                                </button>
                                <button type="button" class="btn-hw" onclick="toggleHwBox('hw_<?= $rowKey ?>')">
                                    Házi feladat adása
                                </button>
                            </div>
                        </div>

                        <div id="hw_<?= $rowKey ?>" class="hw-box <?= $activeHwFormKey === $rowKey ? 'open' : '' ?>">
                            <form method="POST" action="teacher_enrollments.php">
                                <input type="hidden" name="course_id" value="<?= (int)$app["course_id"] ?>">
                                <input type="hidden" name="student_id" value="<?= (int)$app["student_id"] ?>">
                                <input type="hidden" name="open_hw_key" value="<?= $rowKey ?>">

                                <label>Házi feladat címe *</label>
                                <input type="text" name="hw_title" required placeholder="pl. 3. fejezet gyakorló feladatok">

                                <label>Feladat leírása *</label>
                                <textarea name="hw_description" rows="3" required placeholder="Írd le a feladat részleteit..."></textarea>

                                <label>Határidő (opcionális)</label>
                                <input type="date" name="hw_due_date">

                                <div style="margin-top:12px;">
                                    <button type="submit" name="assign_homework" class="btn-gold">Házi feladat elküldése</button>
                                </div>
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

    <script>
        function toggleHwBox(id) {
            const el = document.getElementById(id);
            if (el) {
                el.classList.toggle("open");
            }
        }
        function showMsgPlaceholder(studentName) {
            const box = document.getElementById("msgPlaceholderNotice");
            if (box) {
                box.style.display = "block";
                box.textContent = "Üzenetküldés (" + studentName + "): a belső üzenetmodul hamarosan kerül kidolgozásra.";
            }
        }
    </script>

</body>
</html>