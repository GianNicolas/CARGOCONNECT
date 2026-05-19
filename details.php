<?php
require_once __DIR__ . "/auth.php";
require_customer();

$user = current_user();
$customer_id = get_customer_id_for_user($pdo, $user["user_id"]);
$id = trim($_GET["id"] ?? "");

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
        i.invoice_number,
        i.status AS invoice_status,
        p.method AS payment_method,
        p.transaction_reference
    FROM shipments s
    JOIN receivers r ON s.receiver_id = r.receiver_id
    JOIN cargo c ON s.cargo_id = c.cargo_id
    LEFT JOIN invoices i ON s.invoice_id = i.invoice_id
    LEFT JOIN payments p ON p.invoice_id = i.invoice_id
    WHERE s.shipment_id = ?
      AND s.customer_id = ?
    LIMIT 1
");
$stmt->execute([$id, $customer_id]);
$data = $stmt->fetch();

if (!$data) {
    die("Shipment details were not found.");
}

$isDoor = $data["service_type"] === "door_to_door";

function active_step($data, $step) {
    $order = [
        "pending_confirmation" => 1,
        "approved" => 2,
        "assigned" => 2,
        "in_transit" => 2,
        "out_for_delivery" => 3,
        "delivered" => 4
    ];

    $current = $order[$data["status"]] ?? 1;
    return $current >= $step ? "active" : "";
}

function dt($value) {
    if (!$value) return "---";
    return date("M d, Y h:i A", strtotime($value));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Shipment Details | CargoConnect</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

    <style>
        :root { --primary-gold: #ffc107; --dark-bg: #000000; }
        body { font-family: 'Poppins', sans-serif; background-color: #f4f7f6; padding-top: 100px; }
        .navbar-custom { background: rgba(0,0,0,0.9); backdrop-filter: blur(10px); padding: 15px 5%; position: fixed; width: 100%; top: 0; z-index: 1000; display: flex; justify-content: space-between; align-items: center; }
        .nav-links a { color: white; text-decoration: none; margin-left: 25px; text-transform: uppercase; font-size: 0.85rem; }
        .nav-links a:hover { color: var(--primary-gold); }
        .details-container { max-width: 950px; margin: 20px auto; padding: 20px; }
        .tag-badge { background: var(--primary-gold); color: var(--dark-bg); padding: 6px 14px; border-radius: 50px; font-weight: 800; font-size: 0.8rem; text-transform: uppercase; }
        .status-container { background: white; padding: 40px; border-radius: 20px; box-shadow: 0 10px 30px rgba(0,0,0,0.05); margin-bottom: 30px; }
        .progress-track { display: flex; justify-content: space-between; position: relative; margin-bottom: 30px; }
        .progress-track::before { content: ''; position: absolute; top: 15px; left: 0; width: 100%; height: 3px; background: #eee; z-index: 0; }
        .step { position: relative; z-index: 1; text-align: center; flex: 1; }
        .step .dot { width: 30px; height: 30px; background: white; border: 3px solid #eee; border-radius: 50%; margin: 0 auto 10px; transition: 0.3s; }
        .step.active .dot { border-color: var(--primary-gold); background: var(--dark-bg); }
        .step.active label { color: var(--dark-bg); font-weight: 800; }
        .step label { font-size: 0.7rem; text-transform: uppercase; color: #bbb; }
        .info-grid { display: grid; grid-template-columns: 2fr 1fr; gap: 20px; }
        .main-info { background: white; padding: 30px; border-radius: 20px; border-left: 5px solid var(--dark-bg); }
        .side-info { background: var(--dark-bg); color: white; padding: 30px; border-radius: 20px; display: flex; flex-direction: column; justify-content: center; text-align: center; }
        .info-row { margin-bottom: 15px; border-bottom: 1px solid #f0f0f0; padding-bottom: 10px; }
        .info-row label { display: block; font-size: 0.7rem; color: #999; text-transform: uppercase; font-weight: 800; }
        .info-row span { font-weight: 700; color: #333; }
        .btn-main { background: #000; color: var(--primary-gold); border: none; border-radius: 10px; padding: 12px 18px; font-weight: 800; text-decoration: none; display: inline-block; }
        .btn-main:hover { background: var(--primary-gold); color: #000; }
        @media (max-width: 768px) { .info-grid { grid-template-columns: 1fr; } .step label { font-size: 0.58rem; } }
    </style>
</head>
<body>
<nav class="navbar-custom">
    <img src="PICTURES/LOGO.png" width="125" height="60" alt="CargoConnect">
    <div class="nav-links">
        <a href="home.php"><i class="fa-solid fa-house"></i> Home</a>
        <a href="tracking.php"><i class="fa-solid fa-location-dot"></i> Track</a>
        <a href="book.php"><i class="fa-solid fa-file-pen"></i> Book</a>
        <a href="profile.php"><i class="fa-solid fa-user"></i> Profile</a>
        <a href="logout.php"><i class="fa-solid fa-right-from-bracket"></i> Logout</a>
    </div>
</nav>

<div class="details-container">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h4 class="fw-bold m-0">TRACKING: <?= h($data["shipment_id"]) ?></h4>
        <span class="tag-badge"><?= h(status_label($data["status"])) ?></span>
    </div>

    <div class="status-container">
        <div class="progress-track">
            <div class="step <?= active_step($data, 1) ?>"><div class="dot"></div><label>Booked</label></div>
            <div class="step <?= active_step($data, 2) ?>"><div class="dot"></div><label>In Transit</label></div>
            <?php if ($isDoor): ?>
                <div class="step <?= active_step($data, 3) ?>"><div class="dot"></div><label>Out for Delivery</label></div>
            <?php endif; ?>
            <div class="step <?= active_step($data, 4) ?>"><div class="dot"></div><label>Delivered</label></div>
        </div>
    </div>

    <div class="info-grid">
        <div class="main-info">
            <div class="info-row"><label>Route</label><span><?= h($data["origin"]) ?> → <?= h($data["destination"]) ?></span></div>
            <div class="info-row"><label>Booked At</label><span><?= h(dt($data["booking_date"])) ?></span></div>
            <div class="info-row"><label>Confirmed At</label><span><?= h(dt($data["confirmed_at"])) ?></span></div>
            <div class="info-row"><label>In Transit At</label><span><?= h(dt($data["in_transit_at"])) ?></span></div>
            <?php if ($isDoor): ?><div class="info-row"><label>Out for Delivery At</label><span><?= h(dt($data["out_for_delivery_at"])) ?></span></div><?php endif; ?>
            <div class="info-row"><label>Delivered At</label><span><?= h(dt($data["delivered_date"])) ?></span></div>
            <div class="info-row"><label>Sender</label><span><?= h($user["name"]) ?></span></div>
            <div class="info-row"><label>Receiver</label><span><?= h($data["receiver_name"]) ?></span></div>
            <div class="info-row"><label>Cargo Type</label><span><?= h(ucfirst($data["handling"])) ?> - <?= h($data["weight"]) ?> kg / <?= h($data["volume"]) ?> m³</span></div>
            <div class="info-row"><label>Service</label><span><?= h(service_label($data["service_type"])) ?></span></div>
            <?php if ($isDoor): ?><div class="info-row"><label>Delivery Address</label><span><?= h($data["receiver_address"]) ?></span></div><?php endif; ?>
            <div class="info-row"><label>Instructions</label><span><?= h($data["instructions"] ?: "No special instructions.") ?></span></div>

            <a class="btn-main mt-2" href="waybill.php?id=<?= urlencode($data["shipment_id"]) ?>" target="_blank">Open Waybill</a>
        </div>

        <div class="side-info">
            <p class="small text-uppercase mb-1" style="color:#aaa;">Payment Amount</p>
            <h3 style="color: var(--primary-gold); font-weight:800;"><?= h(money_php($data["total_amount"] ?? 0)) ?></h3>
            <hr style="border-color:#333;">
            <p class="small">Unit: <b><?= h($data["fleet_id"] ?: "Pending Assignment") ?></b></p>
            <p class="small">Payment: <b><?= h(status_label($data["payment_status"])) ?></b></p>
        </div>
    </div>
</div>

</body>
</html>
