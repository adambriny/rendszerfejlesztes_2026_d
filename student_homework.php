<?php
    session_start();
    require_once("dbconnect.php");

    if (empty($_SESSION["user"]) || ($_SESSION["user"]["role"] ?? "") !== "student") {
        header("Location: login_student.php");
        exit();
    }

    $studentId = (int)($_SESSION["user"]["id"] ?? 0);
    $studentName = $_SESSION["user"]["display_name"] ?? $_SESSION["user"]["username"] ?? "Hallgató";
    $assignments = [];
    $errorMsg = "";

    if (!empty($dbConn) && $studentId > 0) {
        try {
            $stmt = $dbConn->prepare(
                "SELECT ha.id, ha.course_id, ha.title, ha.description, ha.due_date, ha.created_at,
                        c.title AS course_title, c.subject AS course_subject,
                        u.display_name AS teacher_display_name, u.username AS teacher_username, c.teacher_name
                 FROM homework_assignments ha
                 LEFT JOIN courses c ON ha.course_id = c.id
                 LEFT JOIN users u ON ha.teacher_id = u.id
                 WHERE ha.student_id = :sid
                 ORDER BY (ha.due_date IS NULL) ASC, ha.due_date ASC, ha.created_at DESC, ha.id DESC"
            );
            $stmt->bindValue(":sid", $studentId, PDO::PARAM_INT);
            $stmt->execute();
            $assignments = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            $errorMsg = "Hiba a feladatok betöltésekor: " . htmlspecialchars($e->getMessage());
        }
    } else {
        $errorMsg = "Az adatbázis-kapcsolat nem érhető el.";
    }
?>
<!DOCTYPE html>
<html lang="hu">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Feladatok listája - Magántanár kereső.hu</title>
    <link rel="stylesheet" href="style/main.css">
</head>
<body>

    <?php if (file_exists(__DIR__ . "/header.php")): ?>
        <?php require_once("header.php"); ?>
    <?php else: ?>
        <header class="site-header">
            <a href="courses.php" class="brand">Magántanár kereső.hu</a>
            <nav class="header-actions" aria-label="Fő navigáció">
                <a href="courses.php" class="hdr-btn hdr-btn-ghost">Összes kurzus</a>
                <a href="student_homework.php" class="hdr-btn hdr-btn-ghost">Feladatok</a>
                <a href="student_dashboard.php" class="hdr-btn hdr-btn-primary">Hallgatói profil</a>
            </nav>
        </header>
    <?php endif; ?>

    <main class="container">
        <div class="page-head">
            <h1>Feladatok listája</h1>
            <p>Hallgató: <strong><?= htmlspecialchars($studentName) ?></strong> &mdash; A kurzusaidhoz kiadott házi és gyakorló feladatok.</p>
        </div>

        <?php if ($errorMsg !== ""): ?>
            <div class="alert-err"><?= $errorMsg ?></div>
        <?php elseif (empty($assignments)): ?>
            <div class="empty-box">
                <p>Jelenleg nincs hozzád rendelt feladat.</p>
            </div>
        <?php else: ?>
            <div class="panel">
                <h2>Kiadott feladatok (<?= count($assignments) ?>)</h2>
                <?php foreach ($assignments as $task): ?>
                    <?php
                        $teacherLabel = $task["teacher_display_name"]
                            ?? $task["teacher_name"]
                            ?? $task["teacher_username"]
                            ?? "Oktató";
                        $dueFormatted = !empty($task["due_date"])
                            ? date("Y. m. d.", strtotime($task["due_date"]))
                            : "Nincs megadva";
                    ?>
                    <article class="course-item" style="align-items:flex-start;">
                        <div style="flex:1;">
                            <div style="display:flex; flex-wrap:wrap; align-items:center; gap:8px; margin-bottom:6px;">
                                <strong><?= htmlspecialchars($task["title"]) ?></strong>
                                <?php if (!empty($task["course_title"])): ?>
                                    <span class="tag"><?= htmlspecialchars($task["course_title"]) ?></span>
                                <?php endif; ?>
                            </div>
                            <p style="color:#cbd5e1; font-size:14px; line-height:1.6; white-space:pre-line; margin-bottom:8px;">
                                <?= htmlspecialchars($task["description"]) ?>
                            </p>
                            <div style="font-size:12.5px; color:#94a3b8;">
                                Oktató: <strong><?= htmlspecialchars($teacherLabel) ?></strong>
                                &bull; Határidő: <strong><?= htmlspecialchars($dueFormatted) ?></strong>
                                &bull; Kiadva: <?= htmlspecialchars(date("Y. m. d.", strtotime($task["created_at"]))) ?>
                            </div>
                        </div>
                        <?php if (!empty($task["course_id"])): ?>
                            <div class="item-actions">
                                <a href="course_detail.php?id=<?= (int)$task["course_id"] ?>" class="btn-outline">Kurzus</a>
                            </div>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </main>

    <footer>
        &copy; 2026 Minden jog fenntartva. | Magántanár kereső.hu
    </footer>

</body>
</html>
