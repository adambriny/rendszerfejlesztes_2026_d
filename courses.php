<?php
    session_start();
    require_once("dbconnect.php");

    $dashboardUrl = "index.php";
    $profileLabel = "Főoldal / Belépés";

    if (!empty($_SESSION["user"])) {
        $role = $_SESSION["user"]["role"] ?? "";
        if ($role === "teacher") {
            $dashboardUrl = "teacher_dashboard.php";
            $profileLabel = "Oktatói profil";
        } elseif ($role === "student") {
            $dashboardUrl = "student_dashboard.php";
            $profileLabel = "Hallgatói profil";
        }
    }

    $search = trim($_GET["q"] ?? "");
    $subject = trim($_GET["subject"] ?? "");
    $mode = trim($_GET["mode"] ?? "");
    $maxPrice = trim($_GET["max_price"] ?? "");

    $courses = [];
    $subjects = [];
    $dbError = "";

    if (!empty($dbConn)) {
        try {
            $subjStmt = $dbConn->query("SELECT DISTINCT subject FROM courses WHERE subject <> '' ORDER BY subject ASC");
            $subjects = $subjStmt->fetchAll(PDO::FETCH_COLUMN);

            $sql = "SELECT id, title, subject, teacher_name, mode, price_huf, image_url, short_description
                    FROM courses
                    WHERE 1=1";
            $params = [];

            if ($search !== "") {
                $sql .= " AND (title LIKE :q OR short_description LIKE :q OR teacher_name LIKE :q OR subject LIKE :q)";
                $params[":q"] = "%" . $search . "%";
            }

            if ($subject !== "") {
                $sql .= " AND subject = :subject";
                $params[":subject"] = $subject;
            }

            if ($mode !== "" && in_array($mode, ["online", "szemelyes", "mindketto"], true)) {
                $sql .= " AND mode = :mode";
                $params[":mode"] = $mode;
            }

            if ($maxPrice !== "" && ctype_digit($maxPrice)) {
                $sql .= " AND price_huf <= :max_price";
                $params[":max_price"] = (int)$maxPrice;
            }

            $sql .= " ORDER BY created_at DESC, id DESC";

            $stmt = $dbConn->prepare($sql);
            foreach ($params as $key => $val) {
                $stmt->bindValue($key, $val, is_int($val) ? PDO::PARAM_INT : PDO::PARAM_STR);
            }
            $stmt->execute();
            $courses = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            $dbError = "Hiba a kurzusok betöltésekor: " . htmlspecialchars($e->getMessage());
        }
    } else {
        $dbError = "Az adatbázis-kapcsolat nem érhető el.";
    }

    function formatModeLabel(string $mode): string {
        return match ($mode) {
            "online" => "Online",
            "szemelyes" => "Személyes",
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
    <title>Magántanárok és Kurzusok - Oktatási Portál</title>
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
            gap: 16px;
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
            gap: 14px;
            flex-wrap: wrap;
        }
        .user-badge {
            font-size: 13px;
            color: #cbd5e1;
        }
        .profile-btn {
            background-color: #ffb703;
            color: #0b1c2c;
            padding: 9px 18px;
            border-radius: 6px;
            text-decoration: none;
            font-size: 14px;
            font-weight: bold;
            transition: background-color 0.2s, transform 0.2s;
        }
        .profile-btn:hover {
            background-color: #ffca28;
            transform: translateY(-1px);
        }
        .container {
            max-width: 1140px;
            margin: 36px auto;
            padding: 0 20px;
            width: 100%;
            flex: 1;
        }
        .page-head { margin-bottom: 24px; }
        .page-head h1 {
            font-size: 32px;
            margin-bottom: 6px;
            text-shadow: 0 2px 4px rgba(0,0,0,0.35);
        }
        .page-head p { color: #cbd5e1; font-size: 15px; }
        .filter-panel {
            background: rgba(18, 30, 49, 0.88);
            border: 1px solid rgba(255, 255, 255, 0.15);
            border-radius: 12px;
            padding: 20px;
            margin-bottom: 28px;
            backdrop-filter: blur(12px);
            box-shadow: 0 8px 28px rgba(0, 0, 0, 0.35);
        }
        .filter-grid {
            display: grid;
            grid-template-columns: 2fr 1fr 1fr 1fr auto;
            gap: 12px;
            align-items: end;
        }
        .field label {
            display: block;
            font-size: 12px;
            color: #cbd5e1;
            margin-bottom: 6px;
        }
        .field input,
        .field select {
            width: 100%;
            padding: 10px 12px;
            border-radius: 6px;
            border: 1px solid rgba(255, 255, 255, 0.2);
            background: rgba(11, 28, 44, 0.85);
            color: #ffffff;
            font-size: 14px;
        }
        .field input:focus,
        .field select:focus {
            outline: none;
            border-color: #ffb703;
        }
        .filter-actions { display: flex; gap: 8px; }
        .btn-filter {
            padding: 10px 18px;
            border: none;
            border-radius: 6px;
            background: #ffb703;
            color: #0b1c2c;
            font-weight: bold;
            font-size: 14px;
            cursor: pointer;
        }
        .btn-filter:hover { background: #ffca28; }
        .btn-reset {
            padding: 10px 14px;
            border-radius: 6px;
            border: 1px solid rgba(255, 255, 255, 0.2);
            color: #e2e8f0;
            text-decoration: none;
            font-size: 13px;
            display: inline-flex;
            align-items: center;
        }
        .btn-reset:hover { border-color: #ffb703; color: #ffb703; }
        .cards-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(320px, 1fr));
            gap: 24px;
        }
        .course-card {
            background: rgba(18, 30, 49, 0.88);
            border: 1px solid rgba(255, 255, 255, 0.15);
            border-radius: 12px;
            overflow: hidden;
            display: flex;
            flex-direction: column;
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.4);
            backdrop-filter: blur(12px);
            transition: transform 0.25s ease, border-color 0.25s ease;
        }
        .course-card:hover {
            transform: translateY(-4px);
            border-color: #ffb703;
        }
        .course-img {
            width: 100%;
            height: 180px;
            object-fit: cover;
            background: #0b1c2c;
        }
        .course-body {
            padding: 20px;
            display: flex;
            flex-direction: column;
            flex: 1;
        }
        .meta-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 8px;
            margin-bottom: 10px;
            font-size: 12px;
        }
        .tag {
            background: rgba(255, 183, 3, 0.16);
            color: #ffb703;
            border: 1px solid rgba(255, 183, 3, 0.35);
            padding: 3px 9px;
            border-radius: 999px;
            font-weight: 600;
        }
        .mode-label { color: #94a3b8; }
        .course-title {
            font-size: 20px;
            color: #ffffff;
            margin-bottom: 6px;
        }
        .teacher-name {
            font-size: 13px;
            color: #38bdf8;
            margin-bottom: 12px;
        }
        .course-desc {
            font-size: 14px;
            color: #cbd5e1;
            line-height: 1.5;
            margin-bottom: 18px;
            flex: 1;
        }
        .card-footer {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding-top: 14px;
            border-top: 1px solid rgba(255, 255, 255, 0.1);
        }
        .price {
            font-weight: bold;
            font-size: 15px;
            color: #ffb703;
        }
        .details-link {
            background: #ffb703;
            color: #0b1c2c;
            text-decoration: none;
            padding: 8px 14px;
            border-radius: 6px;
            font-weight: bold;
            font-size: 13px;
        }
        .details-link:hover { background: #ffca28; }
        .empty-box {
            background: rgba(18, 30, 49, 0.85);
            border: 1px solid rgba(255, 255, 255, 0.15);
            border-radius: 12px;
            padding: 36px;
            text-align: center;
            color: #cbd5e1;
        }
        .error-box {
            background: rgba(220, 38, 38, 0.22);
            border: 1px solid rgba(248, 113, 113, 0.45);
            color: #fecaca;
            padding: 14px 18px;
            border-radius: 8px;
            margin-bottom: 20px;
        }
        footer {
            text-align: center;
            padding: 18px;
            font-size: 13px;
            color: #94a3b8;
            background: rgba(11, 28, 44, 0.9);
            border-top: 1px solid rgba(255, 255, 255, 0.06);
        }
        @media (max-width: 900px) {
            .filter-grid { grid-template-columns: 1fr 1fr; }
            .filter-actions { grid-column: span 2; }
        }
        @media (max-width: 560px) {
            header { padding: 16px 20px; }
            .filter-grid { grid-template-columns: 1fr; }
            .filter-actions { grid-column: auto; }
        }
    </style>
</head>
<body>

    <header>
        <a href="courses.php" class="brand">Magántanár kereső.hu</a>
        <div class="header-actions">
            <?php if (!empty($_SESSION["user"])): ?>
                <span class="user-badge">
                    <strong><?= htmlspecialchars($_SESSION["user"]["display_name"]) ?></strong>
                </span>
            <?php endif; ?>
            <a href="<?= htmlspecialchars($dashboardUrl) ?>" class="profile-btn">
                <?= htmlspecialchars($profileLabel) ?>
            </a>
        </div>
    </header>

    <main class="container">
        <div class="page-head">
            <h1>Elérhető Kurzusok és Magántanárok</h1>
            <p>Keress tantárgy, kulcsszó, oktatási forma vagy óradíj alapján, és nyisd meg a kiválasztott kurzus adatlapját.</p>
        </div>

        <?php if ($dbError !== ""): ?>
            <div class="error-box"><?= $dbError ?></div>
        <?php endif; ?>

        <form method="GET" action="courses.php" class="filter-panel">
            <div class="filter-grid">
                <div class="field">
                    <label for="q">Keresés (kurzus, tanár, leírás)</label>
                    <input type="text" id="q" name="q" value="<?= htmlspecialchars($search) ?>" placeholder="pl. német C1, SQL, matematika...">
                </div>

                <div class="field">
                    <label for="subject">Tantárgy</label>
                    <select id="subject" name="subject">
                        <option value="">Összes tantárgy</option>
                        <?php foreach ($subjects as $subj): ?>
                            <option value="<?= htmlspecialchars($subj) ?>" <?= $subject === $subj ? "selected" : "" ?>>
                                <?= htmlspecialchars($subj) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="field">
                    <label for="mode">Forma</label>
                    <select id="mode" name="mode">
                        <option value="">Mindegy</option>
                        <option value="online" <?= $mode === "online" ? "selected" : "" ?>>Online</option>
                        <option value="szemelyes" <?= $mode === "szemelyes" ? "selected" : "" ?>>Személyes</option>
                        <option value="mindketto" <?= $mode === "mindketto" ? "selected" : "" ?>>Online &amp; Személyes</option>
                    </select>
                </div>

                <div class="field">
                    <label for="max_price">Max. óradíj (Ft)</label>
                    <input type="number" id="max_price" name="max_price" min="0" step="500" value="<?= htmlspecialchars($maxPrice) ?>" placeholder="pl. 6000">
                </div>

                <div class="filter-actions">
                    <button type="submit" class="btn-filter">Szűrés</button>
                    <a href="courses.php" class="btn-reset">Törlés</a>
                </div>
            </div>
        </form>

        <?php if (empty($courses) && $dbError === ""): ?>
            <div class="empty-box">
                <p>Jelenleg nincs a szűrési feltételeknek megfelelő kurzus az adatbázisban.</p>
            </div>
        <?php else: ?>
            <div class="cards-grid">
                <?php foreach ($courses as $course): ?>
                    <?php
                        $imgSrc = trim($course["image_url"] ?? "");
                        if ($imgSrc === "") {
                            $imgSrc = "https://images.unsplash.com/photo-1513258496099-48168024aec0?auto=format&fit=crop&w=800&q=80";
                        }
                    ?>
                    <article class="course-card">
                        <img src="<?= htmlspecialchars($imgSrc) ?>" alt="<?= htmlspecialchars($course["title"]) ?>" class="course-img">
                        <div class="course-body">
                            <div class="meta-row">
                                <span class="tag"><?= htmlspecialchars($course["subject"]) ?></span>
                                <span class="mode-label"><?= htmlspecialchars(formatModeLabel($course["mode"])) ?></span>
                            </div>
                            <h2 class="course-title"><?= htmlspecialchars($course["title"]) ?></h2>
                            <div class="teacher-name">Oktató: <?= htmlspecialchars($course["teacher_name"]) ?></div>
                            <p class="course-desc"><?= htmlspecialchars($course["short_description"]) ?></p>
                            <div class="card-footer">
                                <span class="price"><?= number_format((int)$course["price_huf"], 0, ",", " ") ?> Ft / alkalom</span>
                                <a href="course_detail.php?id=<?= (int)$course["id"] ?>" class="details-link">Részletek &rarr;</a>
                            </div>
                        </div>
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
