<?php
require_once __DIR__ . "/db.php";

$name = "ADMIN";
$email = "admin@gmail.com";
$password = "@dmin123";
$hash = password_hash($password, PASSWORD_DEFAULT);

$stmt = $pdo->prepare("SELECT user_id FROM users WHERE email = ? LIMIT 1");
$stmt->execute([$email]);
$user_id = $stmt->fetchColumn();

if ($user_id) {
    $stmt = $pdo->prepare("
        UPDATE users
        SET name = ?, password_hash = ?, role = 'admin', status = 'active'
        WHERE user_id = ?
    ");
    $stmt->execute([$name, $hash, $user_id]);
    echo "Admin updated. Email: admin@gmail.com Password: @dmin123";
} else {
    $stmt = $pdo->prepare("
        INSERT INTO users(name, email, password_hash, role, status)
        VALUES(?, ?, ?, 'admin', 'active')
    ");
    $stmt->execute([$name, $email, $hash]);
    echo "Admin created. Email: admin@gmail.com Password: @dmin123";
}
?>
