<?php
require_once __DIR__ . "/auth.php";
require_customer();

$user = current_user();
$customer_id = get_customer_id_for_user($pdo, $user["user_id"]);
$query = trim($_GET["id"] ?? $_GET["q"] ?? "");
$shipment = null;
$error = "";

if ($query !== "") {
    $stmt = $pdo->prepare("
        SELECT s.*, r.name AS receiver_name, c.weight, c.volume, c.handling, i.total_amount
        FROM shipments s
        JOIN receivers r ON s.receiver_id = r.receiver_id
        JOIN cargo c ON s.cargo_id = c.cargo_id
        LEFT JOIN invoices i ON s.invoice_id = i.invoice_id
        WHERE s.shipment_id = ?
          AND s.customer_id = ?
        LIMIT 1
    ");
    $stmt->execute([$query, $customer_id]);
    $shipment = $stmt->fetch();

    if (!$shipment) {
        $error = "Shipment not found for your account.";
    }
}

$stmt = $pdo->prepare("
    SELECT s.*, r.name AS receiver_name, i.total_amount
    FROM shipments s
    JOIN receivers r ON s.receiver_id = r.receiver_id
    LEFT JOIN invoices i ON s.invoice_id = i.invoice_id
    WHERE s.customer_id = ?
    ORDER BY s.booking_date DESC
    LIMIT 10
");
$stmt->execute([$customer_id]);
$recent = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Track Shipment | CargoConnect</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

    <style>
        :root { --primary-gold: #ffc107; --dark-bg: #000000; }
        body { font-family: 'Poppins', sans-serif; background: #f4f7f6; padding-top: 95px; }
        .navbar-custom { background: rgba(0,0,0,0.92); padding: 15px 5%; position: fixed; width: 100%; top: 0; z-index: 1000; display: flex; justify-content: space-between; align-items: center; }
        .nav-links a { color: white; text-decoration: none; margin-left: 25px; text-transform: uppercase; font-size: 0.85rem; }
        .nav-links a:hover, .nav-links a.active { color: var(--primary-gold); }
        .container-box { max-width: 1000px; margin: 35px auto; padding: 0 20px; }
        .search-panel, .result-panel { background: white; border-radius: 18px; padding: 35px; border: 1px solid #eee; box-shadow: 0 10px 30px rgba(0,0,0,0.05); margin-bottom: 25px; }
        .title { font-weight: 800; border-left: 5px solid var(--primary-gold); padding-left: 15px; text-transform: uppercase; margin-bottom: 20px; }
        .search-row { display: flex; gap: 12px; }
        .search-row input { flex: 1; border: 2px solid #000; border-radius: 12px; padding: 14px; font-weight: 700; }
        .btn-main { background: #000; color: var(--primary-gold); border: none; border-radius: 12px; padding: 14px 24px; font-weight: 800; text-decoration: none; display: inline-block; }
        .btn-main:hover { background: var(--primary-gold); color: #000; }
        .status-badge { background: #000; color: var(--primary-gold); border-radius: 50px; padding: 7px 14px; font-weight: 800; font-size: 0.75rem; text-transform: uppercase; }
        .info-grid { display: grid; grid-template-columns: repeat(2, 1fr); gap: 18px; margin-top: 20px; }
        .info-item { border-bottom: 1px solid #eee; padding-bottom: 12px; }
        .info-item label { display: block; color: #94a3b8; font-size: 0.7rem; font-weight: 800; text-transform: uppercase; }
        .info-item span { font-weight: 800; }
        .recent-table { width: 100%; border-collapse: separate; border-spacing: 0 10px; }
        .recent-table th { background: #000; color: var(--primary-gold); padding: 13px; font-size: 0.7rem; text-transform: uppercase; }
        .recent-table td { background: #fff; padding: 13px; border-top: 1px solid #eee; border-bottom: 1px solid #eee; font-weight: 600; }
        .alert-card { border: 2px solid #dc3545; border-left: 8px solid #dc3545; border-radius: 12px; padding: 14px; background: #fff0f0; font-weight: 800; margin-bottom: 20px; }
        @media (max-width: 768px) { .search-row { flex-direction: column; } .info-grid { grid-template-columns: 1fr; } .table-wrap { overflow-x: auto; } .recent-table { min-width: 720px; } }
    </style>
</head>
<body>
<nav class="navbar-custom">
    <img src="PICTURES/LOGO.png" width="125" height="60" alt="CargoConnect">
    <div class="nav-links">
        <a href="home.php"><i class="fa-solid fa-house"></i> Home</a>
        <a href="tracking.php" class="active"><i class="fa-solid fa-location-dot"></i> Track</a>
        <a href="book.php"><i class="fa-solid fa-file-pen"></i> Book</a>
        <a href="profile.php"><i class="fa-solid fa-user"></i> Profile</a>
        <a href="logout.php"><i class="fa-solid fa-right-from-bracket"></i> Logout</a>
    </div>
</nav>

<main class="container-box">
    <section class="search-panel">
        <h2 class="title">Track Shipment</h2>
        <form method="GET" class="search-row">
            <input type="text" name="q" placeholder="Enter Tracking ID like CC1234" value="<?= h($query) ?>">
            <button class="btn-main" type="submit"><i class="fa-solid fa-magnifying-glass"></i> Search</button>
        </form>
    </section>

    <?php if ($error): ?><div class="alert-card"><?= h($error) ?></div><?php endif; ?>

    <?php if ($shipment): ?>
        <section class="result-panel">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                <h2 class="title m-0"><?= h($shipment["shipment_id"]) ?></h2>
                <span class="status-badge"><?= h(status_label($shipment["status"])) ?></span>
            </div>

            <div class="info-grid">
                <div class="info-item"><label>Route</label><span><?= h($shipment["origin"]) ?> → <?= h($shipment["destination"]) ?></span></div>
                <div class="info-item"><label>Receiver</label><span><?= h($shipment["receiver_name"]) ?></span></div>
                <div class="info-item"><label>Service</label><span><?= h(service_label($shipment["service_type"])) ?></span></div>
                <div class="info-item"><label>Payment Amount</label><span><?= money_php($shipment["total_amount"] ?? 0) ?></span></div>
            </div>

            <div class="mt-4 d-flex gap-2 flex-wrap">
                <a class="btn-main" href="details.php?id=<?= urlencode($shipment["shipment_id"]) ?>">View Details</a>
                <a class="btn btn-warning fw-bold rounded-3 px-4" href="waybill.php?id=<?= urlencode($shipment["shipment_id"]) ?>" target="_blank">Waybill</a>
            </div>
        </section>
    <?php endif; ?>

    <section class="result-panel">
        <h2 class="title">Recent Bookings</h2>

        <div class="table-wrap">
            <table class="recent-table">
                <thead>
                    <tr>
                        <th>Tracking ID</th>
                        <th>Receiver</th>
                        <th>Route</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (!$recent): ?>
                    <tr><td colspan="5" class="text-center fw-bold p-4">No shipments yet.</td></tr>
                <?php endif; ?>

                <?php foreach ($recent as $r): ?>
                    <tr>
                        <td><strong><?= h($r["shipment_id"]) ?></strong></td>
                        <td><?= h($r["receiver_name"]) ?></td>
                        <td><?= h($r["origin"]) ?> → <?= h($r["destination"]) ?></td>
                        <td><span class="status-badge"><?= h(status_label($r["status"])) ?></span></td>
                        <td>
                            <a class="btn btn-dark btn-sm fw-bold" href="details.php?id=<?= urlencode($r["shipment_id"]) ?>">Details</a>
                            <a class="btn btn-warning btn-sm fw-bold" href="waybill.php?id=<?= urlencode($r["shipment_id"]) ?>" target="_blank">Waybill</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
</main>
</body>
</html>
