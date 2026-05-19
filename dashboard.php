<?php
require_once __DIR__ . "/auth.php";
require_admin();

$stats = [
    "shipments" => 0,
    "pending" => 0,
    "active" => 0,
    "delivered" => 0,
    "fleet" => 0,
    "revenue" => 0
];

$stats["shipments"] = (int)$pdo->query("SELECT COUNT(*) FROM shipments")->fetchColumn();
$stats["pending"] = (int)$pdo->query("SELECT COUNT(*) FROM shipments WHERE status = 'pending_confirmation'")->fetchColumn();
$stats["active"] = (int)$pdo->query("SELECT COUNT(*) FROM shipments WHERE status IN ('approved','assigned','in_transit','out_for_delivery')")->fetchColumn();
$stats["delivered"] = (int)$pdo->query("SELECT COUNT(*) FROM shipments WHERE status = 'delivered'")->fetchColumn();
$stats["fleet"] = (int)$pdo->query("SELECT COUNT(*) FROM fleet")->fetchColumn();
$stats["revenue"] = (float)$pdo->query("SELECT COALESCE(SUM(amount_paid), 0) FROM invoices WHERE status IN ('paid','partial')")->fetchColumn();

$recent = $pdo->query("
    SELECT s.shipment_id, s.origin, s.destination, s.status, s.booking_date,
           cu.name AS customer_name, r.name AS receiver_name, i.total_amount
    FROM shipments s
    JOIN customers cu ON s.customer_id = cu.customer_id
    JOIN receivers r ON s.receiver_id = r.receiver_id
    LEFT JOIN invoices i ON s.invoice_id = i.invoice_id
    ORDER BY s.booking_date DESC
    LIMIT 8
")->fetchAll();

$fleet = $pdo->query("
    SELECT fleet_id, type, current_hub, status, capacity, volume_capacity
    FROM fleet
    ORDER BY fleet_id ASC
    LIMIT 8
")->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - CargoConnect Admin</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root { --gold:#ffc107; --black:#000; --bg:#f4f7f6; }
        body { background:var(--bg); font-family:'Poppins',sans-serif; display:flex; min-height:100vh; margin:0; }
        .sidebar { width:175px; background:#000; color:#fff; display:flex; flex-direction:column; padding:20px; flex-shrink:0; position:fixed; height:100vh; }
        .sidebar a { color:#fff; text-decoration:none; padding:12px 15px; margin-bottom:10px; border-radius:8px; font-size:.9rem; font-weight:600; }
        .sidebar a:hover { background:rgba(255,255,255,.1); }
        .sidebar a.active { background:var(--gold); color:#000; }
        .main-content { margin-left:175px; flex:1; padding:40px; }
        .stat-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(180px,1fr)); gap:18px; margin:25px 0; }
        .stat-card, .admin-card { background:#fff; border-radius:15px; box-shadow:0 10px 20px rgba(0,0,0,.05); border-bottom:5px solid #000; padding:24px; }
        .stat-card label { font-size:11px; font-weight:800; color:#777; text-transform:uppercase; }
        .stat-card h2 { font-weight:800; margin:8px 0 0; }
        .admin-table { width:100%; border-collapse:separate; border-spacing:0 10px; }
        .admin-table th { background:#000; color:#ffc107; padding:14px; font-size:11px; text-transform:uppercase; }
        .admin-table td { background:#fff; padding:14px; vertical-align:middle; font-weight:600; }
        .badge-admin { background:#000; color:#ffc107; border:1px solid #000; border-radius:20px; padding:6px 12px; font-size:10px; font-weight:800; text-transform:uppercase; }
    </style>
</head>
<body>
<div class="sidebar">
    <img src="PICTURES/LOGO.png" width="125" height="60" alt="CargoConnect">
    <br>
    <a href="dashboard.php" class="active"><i class="fa-solid fa-chart-line"></i> Dashboard</a>
    <a href="shipments.php"><i class="fa-solid fa-truck-fast"></i> Shipments</a>
    <a href="fleet.php"><i class="fa-solid fa-bus"></i> Fleet</a>
    <a href="logout.php"><i class="fa-solid fa-right-from-bracket"></i> Logout</a>
</div>

<main class="main-content">
    <h1 class="fw-bold mb-0">Admin Dashboard</h1>
    <p class="text-muted small">CargoConnect operations overview</p>

    <section class="stat-grid">
        <div class="stat-card"><label>Total Shipments</label><h2><?= h($stats["shipments"]) ?></h2></div>
        <div class="stat-card"><label>Pending</label><h2><?= h($stats["pending"]) ?></h2></div>
        <div class="stat-card"><label>Active</label><h2><?= h($stats["active"]) ?></h2></div>
        <div class="stat-card"><label>Delivered</label><h2><?= h($stats["delivered"]) ?></h2></div>
        <div class="stat-card"><label>Fleet Units</label><h2><?= h($stats["fleet"]) ?></h2></div>
        <div class="stat-card"><label>Revenue</label><h2><?= h(money_php($stats["revenue"])) ?></h2></div>
    </section>

    <div class="row g-4">
        <div class="col-lg-8">
            <div class="admin-card">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h2 class="h5 fw-bold mb-0">Recent Shipments</h2>
                    <a class="btn btn-dark btn-sm fw-bold" href="shipments.php">Manage</a>
                </div>
                <table class="admin-table">
                    <thead><tr><th>ID</th><th>Customer</th><th>Route</th><th>Status</th><th>Amount</th></tr></thead>
                    <tbody>
                    <?php if (!$recent): ?><tr><td colspan="5" class="text-center">No shipments yet.</td></tr><?php endif; ?>
                    <?php foreach ($recent as $s): ?>
                        <tr>
                            <td><b><?= h($s["shipment_id"]) ?></b></td>
                            <td><?= h($s["customer_name"]) ?></td>
                            <td><?= h($s["origin"]) ?> → <?= h($s["destination"]) ?></td>
                            <td><span class="badge-admin"><?= h(status_label($s["status"])) ?></span></td>
                            <td><?= h(money_php($s["total_amount"] ?? 0)) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <div class="col-lg-4">
            <div class="admin-card">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h2 class="h5 fw-bold mb-0">Fleet Snapshot</h2>
                    <a class="btn btn-warning btn-sm fw-bold" href="fleet.php">Open</a>
                </div>
                <?php foreach ($fleet as $v): ?>
                    <div class="border-bottom py-2">
                        <b><?= h($v["fleet_id"]) ?></b> <?= h($v["type"]) ?><br>
                        <small><?= h($v["current_hub"]) ?> - <?= h(status_label($v["status"])) ?></small>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</main>
</body>
</html>
