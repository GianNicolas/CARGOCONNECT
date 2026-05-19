<?php
require_once __DIR__ . "/auth.php";
require_login();

$user = current_user();
$id = trim($_GET["id"] ?? "");

$sql = "
    SELECT
        s.*,
        cu.name AS customer_name,
        cu.email AS customer_email,
        cu.phone AS customer_phone,
        cu.address AS customer_address,
        r.name AS receiver_name,
        r.phone AS receiver_phone,
        r.address AS receiver_address,
        c.weight,
        c.volume,
        c.handling,
        i.invoice_number,
        i.total_amount,
        i.amount_paid,
        i.status AS invoice_status,
        i.paid_at,
        p.method AS payment_method,
        p.transaction_reference
    FROM shipments s
    JOIN customers cu ON s.customer_id = cu.customer_id
    JOIN receivers r ON s.receiver_id = r.receiver_id
    JOIN cargo c ON s.cargo_id = c.cargo_id
    LEFT JOIN invoices i ON s.invoice_id = i.invoice_id
    LEFT JOIN payments p ON p.invoice_id = i.invoice_id
    WHERE s.shipment_id = ?
";

$params = [$id];

if (!is_admin()) {
    $customer_id = get_customer_id_for_user($pdo, $user["user_id"]);
    $sql .= " AND s.customer_id = ?";
    $params[] = $customer_id;
}

$sql .= " LIMIT 1";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$data = $stmt->fetch();

if (!$data) {
    die("Shipment waybill was not found.");
}

function wb_dt($value) {
    if (!$value) return "---";
    return date("M d, Y h:i A", strtotime($value));
}

$isDoor = $data["service_type"] === "door_to_door";
?>
<!DOCTYPE html>
<html>
<head>
    <title>Shipment Waybill - CargoConnect</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { background: #f5f5f5; font-family: 'Courier New', Courier, monospace; padding: 20px; }
        .waybill-container { max-width: 800px; margin: auto; background: #fff; border: 2px solid #000; padding: 40px; box-shadow: 0 0 10px rgba(0,0,0,0.1); }
        .header { border-bottom: 4px solid #000; padding-bottom: 10px; margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center; }
        .header h1 { margin: 0; font-weight: bold; letter-spacing: 2px; }
        .section-title { background: #000; color: #fff; padding: 5px 10px; text-transform: uppercase; font-size: 14px; margin-top: 20px; }
        .info-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; padding: 15px 0; }
        .info-item label { display: block; font-size: 12px; font-weight: bold; color: #666; text-transform: uppercase; }
        .info-item span { font-size: 18px; font-weight: bold; color: #000; }
        .payment-box { border: 2px solid #000; padding: 18px; margin-top: 15px; background: #fff9e6; }
        .payment-box .amount { font-size: 30px; font-weight: bold; }
        .barcode-area { border: 2px dashed #ccc; padding: 20px; text-align: center; margin-top: 30px; font-size: 12px; color: #999; }
        @media print { .no-print { display: none; } body { background: #fff; padding: 0; } .waybill-container { border: none; box-shadow: none; width: 100%; } }
    </style>
</head>
<body>

<div class="no-print text-center mb-4">
    <button onclick="window.print()" class="btn btn-dark px-5 rounded-0">PRINT WAYBILL</button>
    <button onclick="window.history.back()" class="btn btn-outline-dark px-4 rounded-0">BACK</button>
</div>

<div class="waybill-container">
    <div class="header">
        <h1>CARGOCONNECT</h1>
        <div class="text-end">
            <div style="font-size: 24px; font-weight: bold;">ID: <?= h($data["shipment_id"]) ?></div>
            <div style="font-size: 12px;">GENERATED: <?= date("m/d/Y") ?></div>
        </div>
    </div>

    <div class="section-title">Logistics Details</div>
    <div class="info-grid">
        <div class="info-item"><label>Service Type</label><span><?= h(service_label($data["service_type"])) ?></span></div>
        <div class="info-item"><label>Vehicle ID</label><span><?= h($data["fleet_id"] ?: "Pending Assignment") ?></span></div>
        <div class="info-item"><label>Origin</label><span><?= h($data["origin"]) ?></span></div>
        <div class="info-item"><label>Destination</label><span><?= h($data["destination"]) ?></span></div>
        <div class="info-item"><label>Cargo Weight</label><span><?= h($data["weight"]) ?> KG</span></div>
        <div class="info-item"><label>Cubic Meters</label><span><?= h($data["volume"]) ?> m³</span></div>
        <div class="info-item"><label>Cargo Type</label><span><?= h(ucfirst($data["handling"])) ?></span></div>
        <div class="info-item"><label>Current Status</label><span><?= h(status_label($data["status"])) ?></span></div>
    </div>

    <div class="section-title">Payment Details</div>
    <div class="payment-box">
        <div class="info-grid" style="padding:0;">
            <div class="info-item"><label>Payment Status</label><span><?= h(status_label($data["payment_status"])) ?></span></div>
            <div class="info-item"><label>Payment Method</label><span><?= h($data["payment_method"] ?: "---") ?></span></div>
            <div class="info-item"><label>Payment Reference</label><span><?= h($data["transaction_reference"] ?: "---") ?></span></div>
            <div class="info-item"><label>Paid At</label><span><?= h(wb_dt($data["paid_at"])) ?></span></div>
        </div>
        <div class="mt-3">
            <label style="font-size:12px;font-weight:bold;color:#666;text-transform:uppercase;">Total Amount Paid</label>
            <div class="amount"><?= h(money_php($data["amount_paid"] ?? $data["total_amount"] ?? 0)) ?></div>
        </div>
    </div>

    <div class="section-title">Sender & Receiver</div>
    <div class="info-grid">
        <div class="info-item"><label>Sender Name</label><span><?= h($data["customer_name"]) ?></span></div>
        <div class="info-item"><label>Receiver Name</label><span><?= h($data["receiver_name"]) ?></span></div>
        <div class="info-item"><label>Contact Number</label><span><?= h($data["receiver_phone"] ?: $data["customer_phone"]) ?></span></div>
        <div class="info-item"><label>Customer Email</label><span><?= h($data["customer_email"]) ?></span></div>
    </div>

    <?php if ($isDoor || $data["receiver_address"]): ?>
        <div class="section-title">Delivery Address</div>
        <div style="padding: 15px 0;">
            <div class="info-item"><label>Full Address</label><span><?= h($data["receiver_address"] ?: "---") ?></span></div>
        </div>
    <?php endif; ?>

    <div class="section-title">Shipment Timeline</div>
    <div class="info-grid">
        <div class="info-item"><label>Booked At</label><span><?= h(wb_dt($data["booking_date"])) ?></span></div>
        <div class="info-item"><label>Confirmed At</label><span><?= h(wb_dt($data["confirmed_at"])) ?></span></div>
        <div class="info-item"><label>In Transit At</label><span><?= h(wb_dt($data["in_transit_at"])) ?></span></div>
        <div class="info-item"><label>Out for Delivery At</label><span><?= h(wb_dt($data["out_for_delivery_at"])) ?></span></div>
        <div class="info-item"><label>Delivered At</label><span><?= h(wb_dt($data["delivered_date"])) ?></span></div>
    </div>

    <div class="section-title">Instructions</div>
    <div style="padding: 15px 0;">
        <p style="font-style: italic;"><?= h($data["instructions"] ?: "No special instructions.") ?></p>
    </div>

    <div class="barcode-area">
        [ SYSTEM GENERATED BARCODE ]<br>
        <strong><?= h($data["shipment_id"]) ?></strong><br>
        INTERNAL USE ONLY - CARGOCONNECT PHILIPPINES
    </div>
</div>

</body>
</html>
