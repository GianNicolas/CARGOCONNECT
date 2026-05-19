<?php
require_once __DIR__ . "/auth.php";
require_customer();

$user = current_user();
$error = "";
$success = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $name = trim($_POST["name"] ?? "");
    $email = strtolower(trim($_POST["email"] ?? ""));
    $phone = trim($_POST["phone"] ?? "");
    $address = trim($_POST["address"] ?? "");

    if (!$name || !$email || !$phone || !$address) {
        $error = "Please fill in all profile fields.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Please enter a valid email address.";
    } elseif (!preg_match('/^09\d{9}$/', $phone)) {
        $error = "Please enter a valid PH mobile number, like 09123456789.";
    } else {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE email = ? AND user_id <> ?");
        $stmt->execute([$email, $user["user_id"]]);

        if ((int)$stmt->fetchColumn() > 0) {
            $error = "Another account already uses that email address.";
        } else {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare("
                UPDATE users
                SET name = ?, email = ?, phone = ?, address = ?
                WHERE user_id = ?
            ");
            $stmt->execute([$name, $email, $phone, $address, $user["user_id"]]);

            $stmt = $pdo->prepare("
                UPDATE customers
                SET name = ?, email = ?, phone = ?, address = ?
                WHERE user_id = ?
            ");
            $stmt->execute([$name, $email, $phone, $address, $user["user_id"]]);

            $pdo->commit();

            $_SESSION["user"]["name"] = $name;
            $_SESSION["user"]["email"] = $email;
            $_SESSION["user"]["phone"] = $phone;
            $_SESSION["user"]["address"] = $address;

            $user = current_user();
            $success = "Profile updated successfully.";
        }
    }
}

$customer_id = get_customer_id_for_user($pdo, $user["user_id"]);

$stmt = $pdo->prepare("
    SELECT
        s.*,
        r.name AS receiver_name,
        r.phone AS receiver_phone,
        r.address AS receiver_address,
        c.weight,
        c.volume,
        c.handling,
        i.total_amount,
        i.amount_paid,
        i.status AS invoice_status
    FROM shipments s
    JOIN receivers r ON s.receiver_id = r.receiver_id
    JOIN cargo c ON s.cargo_id = c.cargo_id
    LEFT JOIN invoices i ON s.invoice_id = i.invoice_id
    WHERE s.customer_id = ?
    ORDER BY s.booking_date DESC
");
$stmt->execute([$customer_id]);
$bookings = $stmt->fetchAll();

$total = count($bookings);
$delivered = 0;
$active = 0;
$total_paid = 0;

foreach ($bookings as $booking) {
    if ($booking["status"] === "delivered") {
        $delivered++;
    } else {
        $active++;
    }

    $total_paid += (float)($booking["amount_paid"] ?? 0);
}

function initials($name) {
    $parts = preg_split('/\s+/', trim($name));
    $a = strtoupper(substr($parts[0] ?? "C", 0, 1));
    $b = strtoupper(substr($parts[1] ?? "C", 0, 1));
    return $a . $b;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Profile | CargoConnect</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

    <style>
        :root { --primary-gold: #ffc107; --dark-bg: #000000; --light-bg: #f4f7f6; }
        body { font-family: 'Poppins', sans-serif; background-color: var(--light-bg); color: #000; padding-top: 95px; }
        .navbar-custom { background: rgba(0,0,0,0.92); backdrop-filter: blur(10px); padding: 15px 5%; position: fixed; width: 100%; top: 0; z-index: 1000; display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid rgba(255,255,255,0.1); }
        .nav-links a { color: white; text-decoration: none; margin-left: 25px; font-weight: 400; transition: 0.3s; text-transform: uppercase; font-size: 0.85rem; }
        .nav-links a:hover, .nav-links a.active { color: var(--primary-gold); }
        .profile-container { max-width: 1180px; margin: 30px auto; padding: 0 20px 50px; }
        .profile-header { background: #000; color: white; border-radius: 18px; padding: 35px; display: flex; justify-content: space-between; align-items: center; border-bottom: 6px solid var(--primary-gold); box-shadow: 0 12px 30px rgba(0,0,0,0.12); }
        .avatar { width: 82px; height: 82px; border-radius: 50%; background: var(--primary-gold); color: #000; display: flex; align-items: center; justify-content: center; font-size: 2rem; font-weight: 800; border: 3px solid #fff; flex-shrink: 0; }
        .profile-name h1 { font-size: 2rem; font-weight: 800; margin: 0; text-transform: uppercase; }
        .profile-name p { margin: 5px 0 0; color: #cbd5e1; font-size: 0.9rem; }
        .status-pill { background: var(--primary-gold); color: #000; padding: 8px 18px; border-radius: 50px; font-weight: 800; font-size: 0.75rem; text-transform: uppercase; }
        .stats-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 18px; margin: 25px 0; }
        .stat-card { background: white; padding: 22px; border-radius: 14px; border: 1px solid #eee; border-bottom: 5px solid #000; box-shadow: 0 8px 20px rgba(0,0,0,0.04); }
        .stat-card label { display: block; color: #64748b; font-size: 0.7rem; text-transform: uppercase; font-weight: 800; margin-bottom: 5px; }
        .stat-card span { font-size: 1.8rem; font-weight: 800; color: #000; }
        .content-grid { display: grid; grid-template-columns: 360px 1fr; gap: 25px; }
        .panel { background: white; border-radius: 16px; padding: 28px; border: 1px solid #eee; box-shadow: 0 8px 20px rgba(0,0,0,0.04); }
        .panel-title { font-size: 1rem; font-weight: 800; text-transform: uppercase; border-left: 5px solid var(--primary-gold); padding-left: 12px; margin-bottom: 22px; }
        .info-row { border-bottom: 1px solid #f0f0f0; padding-bottom: 13px; margin-bottom: 13px; }
        .info-row label { display: block; font-size: 0.68rem; font-weight: 800; color: #94a3b8; text-transform: uppercase; }
        .info-row span { font-weight: 700; color: #111827; word-break: break-word; }
        .form-label { font-size: 0.7rem; font-weight: 800; text-transform: uppercase; color: #64748b; }
        .form-control { border: 2px solid #e5e7eb; border-radius: 10px; padding: 12px 14px; font-weight: 600; font-size: 0.9rem; }
        .form-control:focus { border-color: var(--primary-gold); box-shadow: none; }
        .btn-main { background: #000; color: var(--primary-gold); border: none; border-radius: 10px; padding: 12px 18px; font-weight: 800; text-transform: uppercase; font-size: 0.78rem; transition: 0.3s; text-decoration: none; display: inline-block; }
        .btn-main:hover { background: var(--primary-gold); color: #000; }
        .booking-table { width: 100%; border-collapse: separate; border-spacing: 0 10px; }
        .booking-table th { background: #000; color: var(--primary-gold); padding: 14px; font-size: 0.68rem; text-transform: uppercase; letter-spacing: 1px; }
        .booking-table td { background: #fff; padding: 14px; vertical-align: middle; border-top: 1px solid #eee; border-bottom: 1px solid #eee; font-size: 0.85rem; font-weight: 600; }
        .tracking-id { font-weight: 800; color: #000; border-bottom: 2px solid var(--primary-gold); }
        .badge-status { background: #000; color: var(--primary-gold); border: 1px solid #000; padding: 6px 10px; border-radius: 50px; font-size: 0.65rem; font-weight: 800; text-transform: uppercase; white-space: nowrap; }
        .badge-delivered { background: #198754; color: #fff; }
        .badge-pending { background: var(--primary-gold); color: #000; }
        .validation-card { border: 2px solid #000; border-left: 8px solid var(--primary-gold); border-radius: 12px; padding: 14px 16px; margin-bottom: 20px; font-size: 13px; font-weight: 700; box-shadow: 4px 4px 0 #000; background: #fff9e6; }
        .validation-card.success { background: #effaf3; border-left-color: #198754; }
        .validation-card.error { background: #fff0f0; border-left-color: #dc3545; }
        @media (max-width: 992px) { .content-grid, .stats-grid { grid-template-columns: 1fr; } .profile-header { align-items: flex-start; flex-direction: column; gap: 18px; } .table-wrap { overflow-x: auto; } .booking-table { min-width: 760px; } }
    </style>
</head>

<body>
<nav class="navbar-custom">
    <img src="PICTURES/LOGO.png" width="125" height="60" alt="CargoConnect">

    <div class="nav-links">
        <a href="home.php"><i class="fa-solid fa-house"></i> Home</a>
        <a href="tracking.php"><i class="fa-solid fa-location-dot"></i> Track</a>
        <a href="book.php"><i class="fa-solid fa-file-pen"></i> Book</a>
        <a href="profile.php" class="active"><i class="fa-solid fa-user"></i> Profile</a>
        <a href="logout.php"><i class="fa-solid fa-right-from-bracket"></i> Logout</a>
    </div>
</nav>

<main class="profile-container">
    <?php if ($success): ?><div class="validation-card success"><?= h($success) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="validation-card error"><?= h($error) ?></div><?php endif; ?>

    <section class="profile-header">
        <div class="d-flex align-items-center gap-4">
            <div class="avatar"><?= h(initials($user["name"])) ?></div>
            <div class="profile-name">
                <h1><?= h($user["name"]) ?></h1>
                <p><?= h($user["email"]) ?></p>
            </div>
        </div>

        <div class="status-pill"><i class="fa-solid fa-circle-check"></i> Verified Customer</div>
    </section>

    <section class="stats-grid">
        <div class="stat-card"><label>Total Bookings</label><span><?= $total ?></span></div>
        <div class="stat-card"><label>Active Shipments</label><span><?= $active ?></span></div>
        <div class="stat-card"><label>Delivered</label><span><?= $delivered ?></span></div>
        <div class="stat-card"><label>Total Paid</label><span><?= money_php($total_paid) ?></span></div>
    </section>

    <section class="content-grid">
        <aside class="panel">
            <h2 class="panel-title">Account Details</h2>

            <div class="info-row"><label>Full Name</label><span><?= h($user["name"]) ?></span></div>
            <div class="info-row"><label>Email Address</label><span><?= h($user["email"]) ?></span></div>
            <div class="info-row"><label>Contact Number</label><span><?= h($user["phone"]) ?></span></div>
            <div class="info-row"><label>Complete Address</label><span><?= h($user["address"]) ?></span></div>

            <h2 class="panel-title mt-4">Edit Profile</h2>

            <form method="POST">
                <label class="form-label">Full Name</label>
                <input type="text" name="name" class="form-control mb-3" value="<?= h($user["name"]) ?>">

                <label class="form-label">Email Address</label>
                <input type="email" name="email" class="form-control mb-3" value="<?= h($user["email"]) ?>">

                <label class="form-label">Contact Number</label>
                <input type="text" name="phone" class="form-control mb-3" maxlength="11" value="<?= h($user["phone"]) ?>">

                <label class="form-label">Complete Address</label>
                <textarea name="address" class="form-control mb-3" rows="3"><?= h($user["address"]) ?></textarea>

                <button class="btn-main w-100" type="submit"><i class="fa-solid fa-floppy-disk"></i> Save Profile</button>
            </form>
        </aside>

        <section class="panel">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                <h2 class="panel-title m-0">Booking History</h2>
                <a class="btn-main" href="book.php"><i class="fa-solid fa-plus"></i> New Booking</a>
            </div>

            <div class="table-wrap">
                <table class="booking-table">
                    <thead>
                        <tr>
                            <th>Tracking ID</th>
                            <th>Route</th>
                            <th>Receiver</th>
                            <th>Status</th>
                            <th>Payment</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (!$bookings): ?>
                        <tr><td colspan="6" class="text-center fw-bold p-4">No bookings found for this profile.</td></tr>
                    <?php endif; ?>

                    <?php foreach ($bookings as $b): ?>
                        <?php
                            $badgeClass = "";
                            if ($b["status"] === "delivered") $badgeClass = "badge-delivered";
                            if ($b["status"] === "pending_confirmation") $badgeClass = "badge-pending";
                        ?>
                        <tr>
                            <td><span class="tracking-id"><?= h($b["shipment_id"]) ?></span></td>
                            <td><?= h($b["origin"]) ?> → <?= h($b["destination"]) ?></td>
                            <td><?= h($b["receiver_name"]) ?></td>
                            <td><span class="badge-status <?= $badgeClass ?>"><?= h(status_label($b["status"])) ?></span></td>
                            <td>
                                <strong><?= money_php($b["total_amount"] ?? 0) ?></strong><br>
                                <small class="text-muted"><?= h(status_label($b["payment_status"])) ?></small>
                            </td>
                            <td>
                                <a class="btn btn-dark btn-sm fw-bold" href="details.php?id=<?= urlencode($b["shipment_id"]) ?>">Details</a>
                                <a class="btn btn-warning btn-sm fw-bold" href="waybill.php?id=<?= urlencode($b["shipment_id"]) ?>" target="_blank">Waybill</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </section>
</main>
</body>
</html>
