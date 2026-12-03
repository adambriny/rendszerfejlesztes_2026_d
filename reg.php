<?php
    $error = "";
    $msg = "";
    require_once("dbconnect.php");  
    class UserException extends Exception {};

    if (!empty($dbConn) && $_SERVER["REQUEST_METHOD"]=="POST" && isset($_POST["submitReg"])){
        try {
            $username = htmlspecialchars(trim($_POST["username"]));
            $displayName = htmlspecialchars(trim($_POST["displayName"]));
            $email = htmlspecialchars(trim($_POST["email"]));
            $pw = trim($_POST["password"]);
            $pw2 = trim($_POST["password2"]);
            $role = $_POST["role"] ?? "student";

            if (empty($username) || empty($displayName) || empty($email) || empty($pw) || empty($pw2)){
                throw new UserException("Minden adatot kötelező megadni!");
            }
            if ($pw !== $pw2){
                throw new UserException("A két jelszó nem egyezik!");
            }
            $allowed_roles = ['student', 'teacher'];
            if (!in_array($role, $allowed_roles)){
                throw new UserException("Érvénytelen szerepkör!");
            }

            $sqlReg = "INSERT INTO users (username, display_name, email, password, role) VALUES (:username, :display_name, :email, :password, :role)";
            $queryReg = $dbConn->prepare($sqlReg);
            $queryReg->bindValue("username", $username, PDO::PARAM_STR);
            $queryReg->bindValue("display_name", $displayName, PDO::PARAM_STR);
            $queryReg->bindValue("email", $email, PDO::PARAM_STR);
            
            $pwhash = password_hash($pw, PASSWORD_DEFAULT);     
            $queryReg->bindValue("password", $pwhash, PDO::PARAM_STR);
            
            $queryReg->bindValue("role", $role, PDO::PARAM_STR);
            $queryReg->execute();

            $loginUrl = ($role === 'teacher') ? 'login_teacher.php' : 'login_student.php';
            $safeUrl = htmlspecialchars($loginUrl, ENT_QUOTES, 'UTF-8');
            $msg = "Sikeres regisztráció! Most már <a href='{$safeUrl}' style='color:#38bdf8;'>bejelentkezhetsz</a>.";
        } 
        catch (UserException $e){
            $error = "Regisztrációs hiba: {$e->getMessage()}";
        }
        catch (PDOException $e){
            if ($e->errorInfo[1] == 1062) {
                $error = "Adatbázis hiba: A felhasználónév vagy az e-mail cím már foglalt.";
            } else {
                $error = "Adatbázis mentési hiba: {$e->getMessage()}";
            }
        }
    }
?>
<!DOCTYPE html>
<html lang="hu">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Regisztráció</title>
    <link rel="stylesheet" href="css/reg.css">
</head>
<body>
    <main class="auth-container">
        <section class="auth-panel">
            <h1>Regisztráció</h1>

            <?= !empty($error) ? "<p class=\"error\">$error</p>\n" : ""; ?>
            <?= !empty($msg) ? "<p class=\"msg\">$msg</p>\n" : ""; ?>

            <form action="<?= htmlspecialchars($_SERVER["PHP_SELF"])?>" method="post">
                <fieldset>
                    <legend>Regisztráció</legend>

                    <div class="form-group">
                        <label for="usernameReg">Felhasználónév</label>
                        <input type="text" name="username" id="usernameReg" required>
                    </div>

                    <div class="form-group">
                        <label for="displayNameReg">Megjelenítendő név</label>
                        <input type="text" name="displayName" id="displayNameReg" required>
                    </div>

                    <div class="form-group">
                        <label for="emailReg">E-mail cím</label>
                        <input type="email" name="email" id="emailReg" required>
                    </div>

                    <div class="form-group">
                        <label for="passwordReg">Jelszó</label>
                        <input type="password" name="password" id="passwordReg" required>
                    </div>

                    <div class="form-group">
                        <label for="password2Reg">Jelszó újra</label>
                        <input type="password" name="password2" id="password2Reg" required>
                    </div>

                    <div class="form-group">
                        <label>Regisztráció mint:</label>
                        <div class="radio-group">
                            <label><input type="radio" name="role" value="student" checked> Diák</label>
                            <label><input type="radio" name="role" value="teacher"> Tanár</label>
                        </div>
                    </div>

                    <div class="form-actions">
                        <input type="submit" value="Regisztráció" name="submitReg" class="btn">
                    </div>
                </fieldset>
                <div class="auth-footer-links">
                    Már van fiókod? <a href="login.php">Bejelentkezés</a>
                </div>
            </form>
        </section>
    </main>
</body>
</html>
