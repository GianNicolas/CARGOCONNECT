<?php
require_once __DIR__ . "/auth.php";
require_admin();

$admin = current_user();
$message = "";
$message_type = "success";
$email_payload = null;

function admin_redirect($params = []) {
    $query = $params ? "?" . http_build_query($params) : "";
    header("Location: shipments.php" . $query);
    exit;
}

function shipment_full(PDO $pdo, $shipment_id) {
    $stmt = $pdo->prepare("
        SELECT s.*, cu.name AS customer_name, cu.email AS customer_email,
               r.name AS receiver_name, r.phone AS receiver_phone, r.address AS receiver_address,
               c.weight, c.volume, c.handling,
               i.total_amount, p.method AS payment_method, p.transaction_reference
        FROM shipments s
        JOIN customers cu ON s.customer_id = cu.customer_id
        JOIN receivers r ON s.receiver_id = r.receiver_id
        JOIN cargo c ON s.cargo_id = c.cargo_id
        LEFT JOIN invoices i ON s.invoice_id = i.invoice_id
        LEFT JOIN payments p ON p.invoice_id = i.invoice_id
        WHERE s.shipment_id = ?
        LIMIT 1
    ");
    $stmt->execute([$shipment_id]);
    return $stmt->fetch();
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $action = $_POST["action"] ?? "";
    $shipment_id = $_POST["shipment_id"] ?? "";

    try {
        if ($action === "confirm") {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare("
                UPDATE shipments
                SET status = 'approved', confirmed_at = NOW(), row_version = row_version + 1
                WHERE shipment_id = ?
                  AND status = 'pending_confirmation'
                  AND payment_status = 'paid'
            ");
            $stmt->execute([$shipment_id]);

            if ($stmt->rowCount() === 0) {
                throw new Exception("Shipment cannot be confirmed. Check status and payment.");
            }

            $stmt = $pdo->prepare("
                INSERT INTO tracking(shipment_id, status, location, notes)
                SELECT shipment_id, 'approved', origin, 'Shipment confirmed by admin.'
                FROM shipments WHERE shipment_id = ?
            ");
            $stmt->execute([$shipment_id]);

            $stmt = $pdo->prepare("
                INSERT INTO audit_logs(entity_type, entity_id, action, changed_by, details)
                VALUES('shipment', ?, 'shipment confirmed', ?, 'status set to approved')
            ");
            $stmt->execute([$shipment_id, $admin["email"]]);

            $pdo->commit();
            admin_redirect(["confirmed" => $shipment_id]);
        }

        if ($action === "assign") {
            $fleet_id = $_POST["fleet_id"] ?? "";
            $shipment = shipment_full($pdo, $shipment_id);

            if (!$shipment || $shipment["status"] !== "approved") {
                throw new Exception("Only approved shipments can be assigned.");
            }

            $stmt = $pdo->prepare("SELECT * FROM fleet WHERE fleet_id = ? AND status = 'available' LIMIT 1");
            $stmt->execute([$fleet_id]);
            $fleet = $stmt->fetch();

            if (!$fleet) {
                throw new Exception("Fleet unit is not available.");
            }

            if (strtolower($fleet["current_hub"]) !== strtolower($shipment["origin"])) {
                throw new Exception("Fleet must be in the shipment origin hub.");
            }

            $stmt = $pdo->prepare("
                SELECT COALESCE(SUM(c.weight),0) AS used_weight, COALESCE(SUM(c.volume),0) AS used_volume
                FROM shipments s
                JOIN cargo c ON s.cargo_id = c.cargo_id
                WHERE s.fleet_id = ?
                  AND s.status IN ('assigned','in_transit','out_for_delivery')
            ");
            $stmt->execute([$fleet_id]);
            $load = $stmt->fetch();

            if ((float)$load["used_weight"] + (float)$shipment["weight"] > (float)$fleet["capacity"]) {
                throw new Exception("This fleet unit does not have enough weight capacity.");
            }

            if ((float)$fleet["volume_capacity"] > 0 && (float)$load["used_volume"] + (float)$shipment["volume"] > (float)$fleet["volume_capacity"]) {
                throw new Exception("This fleet unit does not have enough cubic meter capacity.");
            }

            $pdo->beginTransaction();

            $stmt = $pdo->prepare("
                UPDATE shipments
                SET fleet_id = ?, status = 'assigned', row_version = row_version + 1
                WHERE shipment_id = ?
            ");
            $stmt->execute([$fleet_id, $shipment_id]);

            $stmt = $pdo->prepare("
                UPDATE fleet
                SET status = 'assigned', row_version = row_version + 1
                WHERE fleet_id = ?
            ");
            $stmt->execute([$fleet_id]);

            $stmt = $pdo->prepare("
                INSERT INTO tracking(shipment_id, status, location, notes)
                VALUES(?, 'assigned', ?, ?)
            ");
            $stmt->execute([$shipment_id, $fleet["current_hub"], "Assigned to fleet " . $fleet_id]);

            $pdo->commit();
            admin_redirect(["msg" => "assigned"]);
        }
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        admin_redirect(["error" => $e->getMessage()]);
    }
}

if (isset($_GET["msg"])) {
    $message = "Shipment updated successfully.";
}
if (isset($_GET["error"])) {
    $message = $_GET["error"];
    $message_type = "error";
}
if (isset($_GET["confirmed"])) {
    $message = "Shipment " . $_GET["confirmed"] . " confirmed successfully. Sending waybill email...";
    $confirmed = shipment_full($pdo, $_GET["confirmed"]);
    if ($confirmed) {
        $email_payload = [
            "to_email" => $confirmed["customer_email"],
            "to_name" => $confirmed["customer_name"],
            "tracking_id" => $confirmed["shipment_id"],
            "status" => status_label($confirmed["status"]),
            "route" => $confirmed["origin"] . " to " . $confirmed["destination"],
            "service_type" => service_label($confirmed["service_type"]),
            "payment_amount" => money_php($confirmed["total_amount"] ?? 0),
            "waybill_url" => "http://localhost/CARGOCONNECT/waybill.php?id=" . rawurlencode($confirmed["shipment_id"])
        ];
    }
}

$search = trim($_GET["q"] ?? "");
$where = "WHERE s.status <> 'delivered'";
$params = [];
if ($search !== "") {
    $where .= " AND (s.shipment_id LIKE ? OR cu.name LIKE ? OR r.name LIKE ?)";
    $like = "%" . $search . "%";
    $params = [$like, $like, $like];
}

$stmt = $pdo->prepare("
    SELECT s.*, cu.name AS customer_name, cu.email AS customer_email,
           r.name AS receiver_name, c.weight, c.volume, c.handling,
           i.total_amount
    FROM shipments s
    JOIN customers cu ON s.customer_id = cu.customer_id
    JOIN receivers r ON s.receiver_id = r.receiver_id
    JOIN cargo c ON s.cargo_id = c.cargo_id
    LEFT JOIN invoices i ON s.invoice_id = i.invoice_id
    $where
    ORDER BY s.booking_date DESC
");
$stmt->execute($params);
$shipments = $stmt->fetchAll();

$availableFleet = $pdo->query("SELECT * FROM fleet WHERE status = 'available' ORDER BY current_hub, fleet_id")->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Shipments - CargoConnect Admin</title>
<script src="https://cdn.jsdelivr.net/npm/@emailjs/browser@4/dist/email.min.js"></script>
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
.main-content { margin-left:175px; flex:1; padding:40px; overflow-x:auto; }
.search-bar { width:100%; padding:15px; margin-bottom:22px; border-radius:10px; border:2px solid #000; font-weight:600; box-shadow:5px 5px 0 #000; outline:none; }
.shipment-table { width:100%; border-collapse:separate; border-spacing:0 10px; min-width:1100px; }
.shipment-table th { background:#000; color:#ffc107; padding:15px; font-size:11px; text-transform:uppercase; letter-spacing:1px; }
.shipment-table tr { background:#fff; box-shadow:0 4px 6px rgba(0,0,0,.05); }
.shipment-table td { padding:15px; vertical-align:middle; font-weight:600; }
.id-link { color:#000; font-weight:800; border-bottom:2px solid #ffc107; text-decoration:none; }
.validation-card { background:#fff9e6; border:2px solid #000; border-left:8px solid #ffc107; border-radius:12px; padding:14px 16px; margin-bottom:18px; font-size:13px; font-weight:700; box-shadow:4px 4px 0 #000; }
.validation-card.error { background:#fff0f0; border-left-color:#dc3545; }
.mini-select { border:2px solid #000; border-radius:8px; padding:6px; font-size:12px; font-weight:700; max-width:190px; }
.badge-admin { background:#000; color:#ffc107; border-radius:20px; padding:6px 12px; font-size:10px; font-weight:800; text-transform:uppercase; }
</style>
</head>
<body>
<div class="sidebar">
    <img src="PICTURES/LOGO.png" width="125" height="60" alt="CargoConnect">
    <br>
    <a href="dashboard.php"><i class="fa-solid fa-chart-line"></i> Dashboard</a>
    <a href="shipments.php" class="active"><i class="fa-solid fa-truck-fast"></i> Shipments</a>
    <a href="fleet.php"><i class="fa-solid fa-bus"></i> Fleet</a>
    <a href="logout.php"><i class="fa-solid fa-right-from-bracket"></i> Logout</a>
</div>

<main class="main-content">
    <h2 class="fw-bold mb-3">Shipment Management</h2>
    <?php if ($message): ?><div id="notice" class="validation-card <?= $message_type === "error" ? "error" : "" ?>"><?= h($message) ?></div><?php endif; ?>

    <form method="GET">
        <input name="q" class="search-bar" placeholder="Search Tracking ID, customer, receiver..." value="<?= h($search) ?>">
    </form>

    <table class="shipment-table">
        <thead>
            <tr>
                <th>Tracking ID</th><th>Customer</th><th>Receiver</th><th>Route</th><th>Cargo</th><th>Status</th><th>Payment</th><th>Actions</th>
            </tr>
        </thead>
        <tbody>
        <?php if (!$shipments): ?><tr><td colspan="8" class="text-center fw-bold p-4">No active shipments found.</td></tr><?php endif; ?>
        <?php foreach ($shipments as $s): ?>
            <tr>
                <td><a class="id-link" href="waybill.php?id=<?= urlencode($s["shipment_id"]) ?>" target="_blank"><?= h($s["shipment_id"]) ?></a></td>
                <td><?= h($s["customer_name"]) ?><br><small><?= h($s["customer_email"]) ?></small></td>
                <td><?= h($s["receiver_name"]) ?></td>
                <td><?= h($s["origin"]) ?> → <?= h($s["destination"]) ?></td>
                <td><?= h(ucfirst($s["handling"])) ?><br><small><?= h($s["weight"]) ?> kg / <?= h($s["volume"]) ?> m³</small></td>
                <td><span class="badge-admin"><?= h(status_label($s["status"])) ?></span></td>
                <td><?= h(status_label($s["payment_status"])) ?><br><b><?= h(money_php($s["total_amount"] ?? 0)) ?></b></td>
                <td>
                    <?php if ($s["status"] === "pending_confirmation"): ?>
                        <form method="POST" class="d-inline">
                            <input type="hidden" name="action" value="confirm">
                            <input type="hidden" name="shipment_id" value="<?= h($s["shipment_id"]) ?>">
                            <button class="btn btn-success btn-sm fw-bold" onclick="return confirm('Confirm shipment <?= h($s["shipment_id"]) ?>?')">Confirm</button>
                        </form>
                    <?php elseif ($s["status"] === "approved"): ?>
                        <form method="POST" class="d-inline-flex gap-1 align-items-center">
                            <input type="hidden" name="action" value="assign">
                            <input type="hidden" name="shipment_id" value="<?= h($s["shipment_id"]) ?>">
                            <select name="fleet_id" class="mini-select" required>
                                <option value="">Select fleet...</option>
                                <?php foreach ($availableFleet as $v): ?>
                                    <?php if (strtolower($v["current_hub"]) === strtolower($s["origin"])): ?>
                                        <option value="<?= h($v["fleet_id"]) ?>"><?= h($v["fleet_id"]) ?> - <?= h($v["type"]) ?></option>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </select>
                            <button class="btn btn-warning btn-sm fw-bold">Assign</button>
                        </form>
                    <?php else: ?>
                        <span class="badge bg-dark">Locked</span>
                    <?php endif; ?>
                    <a class="btn btn-outline-dark btn-sm fw-bold" href="waybill.php?id=<?= urlencode($s["shipment_id"]) ?>" target="_blank">Waybill</a>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</main>

<?php if ($email_payload): ?>
<script>
emailjs.init({ publicKey: "4VGsLav1IkhGx6c5j" });
const params = <?= json_encode($email_payload, JSON_UNESCAPED_SLASHES) ?>;
emailjs.send("service_ld5coia", "template_oux2nle", params)
    .then(function () {
        const notice = document.getElementById("notice");
        if (notice) notice.innerHTML = "Shipment confirmed and waybill email sent to " + params.to_email + ".";
    })
    .catch(function (error) {
        console.error("EmailJS error:", error);
        const notice = document.getElementById("notice");
        if (notice) {
            notice.className = "validation-card error";
            notice.innerHTML = "Shipment confirmed, but waybill email failed. Check EmailJS.";
        }
    });
</script>
<?php endif; ?>
</body>
</html>
