<?php
require_once __DIR__ . "/auth.php";

if (is_logged_in()) {
    header(is_admin() ? "Location: dashboard.php" : "Location: home.php");
    exit;
}

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $name = trim($_POST["name"] ?? "");
    $email = strtolower(trim($_POST["email"] ?? ""));
    $phone = trim($_POST["phone"] ?? "");
    $address = trim($_POST["address"] ?? "");
    $password = $_POST["password"] ?? "";
    $confirm_password = $_POST["confirm_password"] ?? "";

    if (!$name || !$email || !$phone || !$address || !$password || !$confirm_password) {
        $error = "Please fill in all fields.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Please enter a valid email address.";
    } elseif (!preg_match('/^09\d{9}$/', $phone)) {
        $error = "Please enter a valid PH mobile number, like 09123456789.";
    } elseif (strlen($password) < 6) {
        $error = "Password must be at least 6 characters.";
    } elseif ($password !== $confirm_password) {
        $error = "Passwords do not match.";
    } else {
        try {
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE email = ?");
            $stmt->execute([$email]);

            if ((int)$stmt->fetchColumn() > 0) {
                $error = "An account with that email already exists.";
            } else {
                $hash = password_hash($password, PASSWORD_DEFAULT);

                $pdo->beginTransaction();

                $stmt = $pdo->prepare("
                    INSERT INTO users(name, email, password_hash, role, status, phone, address)
                    VALUES(?, ?, ?, 'customer', 'active', ?, ?)
                ");
                $stmt->execute([$name, $email, $hash, $phone, $address]);

                $user_id = (int)$pdo->lastInsertId();

                $stmt = $pdo->prepare("
                    INSERT INTO customers(user_id, name, email, phone, address)
                    VALUES(?, ?, ?, ?, ?)
                ");
                $stmt->execute([$user_id, $name, $email, $phone, $address]);

                $pdo->commit();

                header("Location: login.php?registered=1");
                exit;
            }
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $error = "Registration failed: " . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register | CargoConnect</title>

    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

    <style>
        :root { --primary-gold: #ffc107; --dark-bg: #000000; }
        body { font-family: 'Poppins', sans-serif; background-color: #0e0e0e; margin: 0; min-height: 100vh; display: flex; align-items: center; }
        .login-container { width: 100%; display: flex; align-items: center; justify-content: center; padding: 20px; }
        .login-card { width: 1050px; min-height: 650px; display: flex; background: #fff; border-radius: 15px; overflow: hidden; border: 4px solid var(--dark-bg); box-shadow: 20px 20px 0 rgba(255, 193, 7, 0.15); }
        .brand-side { flex: 0 0 400px; background: var(--dark-bg); color: white; padding: 60px; display: flex; flex-direction: column; justify-content: center; position: relative; border-right: 8px solid var(--primary-gold); }
        .brand-side h1 { font-size: 2.5rem; font-weight: 800; color: var(--primary-gold); margin-bottom: 20px; line-height: 1.1; }
        .brand-side p { font-size: 0.9rem; opacity: 0.8; font-weight: 300; }
        .stat-tag { position: absolute; bottom: 40px; left: 60px; font-size: 10px; font-weight: 800; letter-spacing: 2px; color: var(--primary-gold); text-transform: uppercase; border: 1px solid rgba(255,193,7,0.3); padding: 5px 15px; border-radius: 50px; }
        .form-side { flex: 1; padding: 50px 60px; display: flex; flex-direction: column; justify-content: center; }
        .form-header h2 { font-weight: 800; text-transform: uppercase; color: var(--dark-bg); margin-bottom: 5px; }
        .form-header p { font-size: 0.8rem; color: #777; margin-bottom: 25px; }
        .form-label { font-size: 10px; font-weight: 800; letter-spacing: 1px; color: var(--dark-bg); margin-bottom: 6px; }
        .form-control { border: 2px solid #eee; padding: 10px 15px; font-size: 13px; font-weight: 600; border-radius: 8px; transition: 0.3s; }
        .form-control:focus { border-color: var(--primary-gold); box-shadow: none; background: #fffdf5; }
        .btn-register { background: var(--dark-bg); color: var(--primary-gold); border: none; padding: 14px; font-weight: 800; letter-spacing: 1px; border-radius: 8px; margin-top: 15px; transition: 0.3s; text-transform: uppercase; }
        .btn-register:hover { background: var(--primary-gold); color: var(--dark-bg); transform: translateY(-2px); }
        .back-link { text-align: center; margin-top: 25px; font-size: 13px; }
        .back-link a { color: var(--dark-bg); font-weight: 800; text-decoration: none; border-bottom: 2px solid var(--primary-gold); }
        .alert-box { background: #fff0f0; border: 2px solid #dc3545; border-left: 8px solid #dc3545; padding: 12px; border-radius: 10px; font-weight: 700; font-size: 13px; margin-bottom: 15px; }
    </style>
</head>
<body>
<div class="login-container">
    <div class="login-card">
        <div class="brand-side d-none d-md-flex">
            <h1>JOIN THE<br>CARGO<br>NETWORK</h1>
            <p>Register as a customer to begin booking shipments and tracking deliveries.</p>
            <div class="stat-tag">Verified Customer Access</div>
        </div>

        <div class="form-side">
            <div class="form-header">
                <h2>Register</h2>
                <p>Enter your details to create a new profile.</p>
            </div>

            <?php if ($error): ?>
                <div class="alert-box"><?= h($error) ?></div>
            <?php endif; ?>

            <form method="POST" class="row g-3">
                <div class="col-12">
                    <label class="form-label">FULL NAME</label>
                    <input type="text" name="name" class="form-control" value="<?= h($_POST["name"] ?? "") ?>" required>
                </div>

                <div class="col-12">
                    <label class="form-label">EMAIL ADDRESS</label>
                    <input type="email" name="email" class="form-control" value="<?= h($_POST["email"] ?? "") ?>" required>
                </div>

                <div class="col-12">
                    <label class="form-label">CONTACT NUMBER</label>
                    <input type="tel" name="phone" class="form-control" value="<?= h($_POST["phone"] ?? "") ?>" required>
                </div>

                <div class="col-12">
                    <label class="form-label">COMPLETE ADDRESS</label>
                    <input type="text" name="address" class="form-control" value="<?= h($_POST["address"] ?? "") ?>" required>
                </div>

                <div class="col-md-6">
                    <label class="form-label">SET PASSWORD</label>
                    <input type="password" name="password" class="form-control" required>
                    <button type="button"
                        onclick="togglePassword()"
                        style="position:absolute; right:10px; top:50%; transform:translateY(-50%); border:none; background:transparent; color:#000; cursor:pointer;">
                        <i id="passwordIcon" class="fa-solid fa-eye"></i>
                    </button>
                </div>

                <div class="col-md-6">
                    <label class="form-label">CONFIRM PASSWORD</label>
                    <input type="password" name="confirm_password" class="form-control" required>
                    <button type="button"
                        onclick="togglePassword()"
                        style="position:absolute; right:10px; top:50%; transform:translateY(-50%); border:none; background:transparent; color:#000; cursor:pointer;">
                        <i id="passwordIcon" class="fa-solid fa-eye"></i>
                    </button>
                </div>

                <div class="col-12">
                    <button type="submit" class="btn btn-register w-100">REGISTER</button>
                </div>
            </form>

            <div class="back-link">
                <span class="text-muted">Existing Member?</span>
                <a href="login.php">RETURN TO LOGIN</a>
            </div>
        </div>
    </div>
</div>

<script>
function toggleRegisterPassword(inputId, iconId) {
    const input = document.getElementById(inputId);
    const icon = document.getElementById(iconId);

    if (input.type === "password") {
        input.type = "text";
        icon.className = "fa-solid fa-eye-slash";
    } else {
        input.type = "password";
        icon.className = "fa-solid fa-eye";
    }
}
</script>

</body>
</html>
