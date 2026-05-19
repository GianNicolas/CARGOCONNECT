<?php
require_once __DIR__ . "/auth.php";
require_admin();

$admin = current_user();
$fleet_id = trim($_GET["id"] ?? "");
$message = "";
$message_type = "success";

function vehicle_redirect($fleet_id, $params = []) {
    $params = array_merge(["id" => $fleet_id], $params);
    header("Location: vehicle-details.php?" . http_build_query($params));
    exit;
}

$stmt = $pdo->prepare("SELECT * FROM fleet WHERE fleet_id = ? LIMIT 1");
$stmt->execute([$fleet_id]);
$vehicle = $stmt->fetch();

if (!$vehicle) {
    die("Vehicle not found.");
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $action = $_POST["action"] ?? "";
    $shipment_id = $_POST["shipment_id"] ?? "";

    try {
        if ($action === "out_for_delivery") {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare("
                UPDATE shipments
                SET status = 'out_for_delivery', out_for_delivery_at = NOW(), row_version = row_version + 1
                WHERE shipment_id = ?
                  AND fleet_id = ?
                  AND service_type = 'door_to_door'
                  AND status = 'in_transit'
            ");
            $stmt->execute([$shipment_id, $fleet_id]);
            if ($stmt->rowCount() === 0) throw new Exception("Shipment cannot be moved to Out for Delivery.");

            $stmt = $pdo->prepare("
                INSERT INTO tracking(shipment_id, status, location, notes)
                SELECT shipment_id, 'out_for_delivery', destination, 'Shipment arrived at hub and is out for delivery.'
                FROM shipments WHERE shipment_id = ?
            ");
            $stmt->execute([$shipment_id]);

            $pdo->commit();
            vehicle_redirect($fleet_id, ["msg" => "Shipment is now out for delivery."]);
        }

        if ($action === "deliver") {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare("
                SELECT * FROM shipments
                WHERE shipment_id = ? AND fleet_id = ?
                LIMIT 1
            ");
            $stmt->execute([$shipment_id, $fleet_id]);
            $shipment = $stmt->fetch();

            if (!$shipment) throw new Exception("Shipment not found.");
            $canDeliver = ($shipment["service_type"] === "hub_to_hub" && $shipment["status"] === "in_transit")
                || ($shipment["service_type"] === "door_to_door" && $shipment["status"] === "out_for_delivery");
            if (!$canDeliver) throw new Exception("Shipment cannot be delivered from its current status.");

            $stmt = $pdo->prepare("
                UPDATE shipments
                SET status = 'delivered', delivered_date = NOW(), row_version = row_version + 1
                WHERE shipment_id = ?
            ");
            $stmt->execute([$shipment_id]);

            $stmt = $pdo->prepare("
                INSERT INTO tracking(shipment_id, status, location, notes)
                SELECT shipment_id, 'delivered', destination, 'Shipment delivered successfully.'
                FROM shipments WHERE shipment_id = ?
            ");
            $stmt->execute([$shipment_id]);

            $stmt = $pdo->prepare("
                SELECT COUNT(*) FROM shipments
                WHERE fleet_id = ?
                  AND status IN ('assigned','in_transit','out_for_delivery')
            ");
            $stmt->execute([$fleet_id]);
            if ((int)$stmt->fetchColumn() === 0) {
                $stmt = $pdo->prepare("
                    UPDATE fleet
                    SET status = 'available',
                        current_hub = ?,
                        next_destination = NULL,
                        row_version = row_version + 1
                    WHERE fleet_id = ?
                ");
                $stmt->execute([$shipment["destination"], $fleet_id]);
            }

            $pdo->commit();
            vehicle_redirect($fleet_id, ["msg" => "Shipment delivered successfully."]);
        }

        if ($action === "deliver_all") {
            $stmt = $pdo->prepare("
                SELECT shipment_id, service_type, status FROM shipments
                WHERE fleet_id = ? AND status IN ('in_transit','out_for_delivery')
            ");
            $stmt->execute([$fleet_id]);
            $items = $stmt->fetchAll();

            foreach ($items as $item) {
                if ($item["service_type"] === "door_to_door" && $item["status"] !== "out_for_delivery") {
                    throw new Exception("Door-to-Door shipments must be Out for Delivery before delivery.");
                }
            }

            $pdo->beginTransaction();
            foreach ($items as $item) {
                $stmt = $pdo->prepare("UPDATE shipments SET status='delivered', delivered_date=NOW(), row_version=row_version+1 WHERE shipment_id=?");
                $stmt->execute([$item["shipment_id"]]);

                $stmt = $pdo->prepare("
                    INSERT INTO tracking(shipment_id, status, location, notes)
                    SELECT shipment_id, 'delivered', destination, 'Shipment delivered successfully.'
                    FROM shipments WHERE shipment_id=?
                ");
                $stmt->execute([$item["shipment_id"]]);
            }

            $stmt = $pdo->prepare("
                SELECT destination FROM shipments
                WHERE fleet_id = ?
                ORDER BY delivered_date DESC
                LIMIT 1
            ");
            $stmt->execute([$fleet_id]);
            $lastDestination = $stmt->fetchColumn() ?: $vehicle["current_hub"];

            $stmt = $pdo->prepare("UPDATE fleet SET status='available', current_hub=?, next_destination=NULL, row_version=row_version+1 WHERE fleet_id=?");
            $stmt->execute([$lastDestination, $fleet_id]);

            $pdo->commit();
            vehicle_redirect($fleet_id, ["msg" => "Eligible shipments delivered."]);
        }
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        vehicle_redirect($fleet_id, ["error" => $e->getMessage()]);
    }
}

if (isset($_GET["msg"])) $message = $_GET["msg"];
if (isset($_GET["error"])) { $message = $_GET["error"]; $message_type = "error"; }

$stmt = $pdo->prepare("SELECT * FROM fleet WHERE fleet_id = ? LIMIT 1");
$stmt->execute([$fleet_id]);
$vehicle = $stmt->fetch();

$stmt = $pdo->prepare("
    SELECT s.*, r.name AS receiver_name, r.phone AS receiver_phone, r.address AS receiver_address,
           c.weight, c.volume, c.handling
    FROM shipments s
    JOIN receivers r ON s.receiver_id = r.receiver_id
    JOIN cargo c ON s.cargo_id = c.cargo_id
    WHERE s.fleet_id = ?
      AND s.status <> 'delivered'
    ORDER BY s.booking_date ASC
");
$stmt->execute([$fleet_id]);
$shipments = $stmt->fetchAll();

$totalWeight = 0;
$totalVolume = 0;
foreach ($shipments as $s) {
    $totalWeight += (float)$s["weight"];
    $totalVolume += (float)$s["volume"];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Vehicle Manifest | CargoConnect</title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;600;700;800&display=swap" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<style>
:root { --primary-gold:#ffc107; --dark-bg:#000; --sidebar-width:175px; }
body { font-family:'Poppins',sans-serif; background:#f4f7f6; margin:0; display:flex; }
.sidebar { width:var(--sidebar-width); height:100vh; background:#000; color:white; position:fixed; padding:30px 20px; display:flex; flex-direction:column; border-right:3px solid #ffc107; }
.sidebar a { color:white; text-decoration:none; font-weight:600; padding:12px 15px; border-radius:10px; background:rgba(255,255,255,.05); transition:.3s; }
.sidebar a:hover { background:#ffc107; color:#000; }
.main-content { margin-left:var(--sidebar-width); width:calc(100% - var(--sidebar-width)); padding:50px; }
.manifest-container { background:white; border-radius:20px; padding:40px; box-shadow:0 15px 35px rgba(0,0,0,.1); border-top:12px solid #000; }
.header-section { display:flex; justify-content:space-between; align-items:flex-end; margin-bottom:30px; border-bottom:2px solid #eee; padding-bottom:20px; }
.vhc-info h1 { font-weight:800; margin:0; color:#000; text-transform:uppercase; font-size:2.8rem; }
.hub-label { background:#000; color:#ffc107; padding:5px 15px; border-radius:5px; font-weight:700; text-transform:uppercase; }
.validation-card { background:#fff9e6; border:2px solid #000; border-left:8px solid #ffc107; border-radius:12px; padding:14px 16px; margin-bottom:18px; font-size:13px; font-weight:700; box-shadow:4px 4px 0 #000; }
.validation-card.error { background:#fff0f0; border-left-color:#dc3545; }
.table-hover tbody tr:hover { background-color:rgba(255,193,7,.05)!important; }
.badge-manifest { background:#000; color:#ffc107; border:1px solid #ffc107; border-radius:20px; padding:6px 12px; font-weight:800; font-size:10px; text-transform:uppercase; }
</style>
</head>
<body>
<div class="sidebar">
    <img src="PICTURES/LOGO.png" width="125" height="60" alt="CargoConnect">
    <br>
    <a href="fleet.php">← BACK TO FLEET</a>
</div>

<main class="main-content">
    <div class="manifest-container">
        <div class="header-section">
            <div class="vhc-info">
                <small class="text-muted fw-bold">VEHICLE LOGISTICS MANIFEST</small>
                <h1><?= h($vehicle["fleet_id"]) ?></h1>
                <p class="m-0 mt-3 text-muted fw-bold">CURRENT HUB: <span class="hub-label"><?= h($vehicle["current_hub"]) ?></span></p>
            </div>
            <div>
                <span class="badge <?= $vehicle["status"] === "dispatched" ? "bg-dark" : "bg-warning text-dark" ?> fw-bold p-2"><?= h(status_label($vehicle["status"])) ?></span>
                <div class="mt-2"><strong>Load:</strong> <?= h(number_format($totalWeight, 2)) ?> / <?= h(number_format((float)$vehicle["capacity"], 2)) ?> kg</div>
                <div><strong>Volume:</strong> <?= h(number_format($totalVolume, 2)) ?> / <?= h(number_format((float)$vehicle["volume_capacity"], 2)) ?> m³</div>
            </div>
        </div>

        <?php if ($message): ?><div class="validation-card <?= $message_type === "error" ? "error" : "" ?>"><?= h($message) ?></div><?php endif; ?>

        <div class="d-flex justify-content-between align-items-center bg-light p-3 rounded border mb-4">
            <div><h6 class="m-0 fw-bold">Unit Controls</h6></div>
            <form method="POST">
                <input type="hidden" name="action" value="deliver_all">
                <button class="btn btn-warning fw-bold btn-sm px-4" onclick="return confirm('Deliver all eligible shipments?')">DELIVER ALL ELIGIBLE</button>
            </form>
        </div>

        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead class="table-dark">
                    <tr><th>TRACKING ID</th><th>DESTINATION</th><th>RECIPIENT</th><th>SERVICE</th><th>STATUS</th><th class="text-end">ACTION</th></tr>
                </thead>
                <tbody>
                <?php if (!$shipments): ?><tr><td colspan="6" class="text-center p-4 fw-bold">No active shipments.</td></tr><?php endif; ?>
                <?php foreach ($shipments as $s): ?>
                    <tr>
                        <td style="font-weight:bold;">#<?= h($s["shipment_id"]) ?></td>
                        <td><?= h($s["destination"]) ?></td>
                        <td><?= h($s["receiver_name"]) ?></td>
                        <td><?= h(service_label($s["service_type"])) ?></td>
                        <td><span class="badge-manifest"><?= h(status_label($s["status"])) ?></span></td>
                        <td class="text-end">
                            <?php if ($s["status"] === "in_transit" && $s["service_type"] === "door_to_door"): ?>
                                <form method="POST" class="d-inline">
                                    <input type="hidden" name="action" value="out_for_delivery">
                                    <input type="hidden" name="shipment_id" value="<?= h($s["shipment_id"]) ?>">
                                    <button class="btn btn-dark btn-sm fw-bold" onclick="return confirm('Mark <?= h($s["shipment_id"]) ?> out for delivery?')">ARRIVE HUB</button>
                                </form>
                            <?php endif; ?>
                            <?php if (($s["status"] === "in_transit" && $s["service_type"] === "hub_to_hub") || ($s["status"] === "out_for_delivery" && $s["service_type"] === "door_to_door")): ?>
                                <form method="POST" class="d-inline">
                                    <input type="hidden" name="action" value="deliver">
                                    <input type="hidden" name="shipment_id" value="<?= h($s["shipment_id"]) ?>">
                                    <button class="btn btn-warning btn-sm fw-bold" onclick="return confirm('Deliver <?= h($s["shipment_id"]) ?>?')">DELIVER</button>
                                </form>
                            <?php endif; ?>
                            <a class="btn btn-outline-dark btn-sm fw-bold" href="waybill.php?id=<?= urlencode($s["shipment_id"]) ?>" target="_blank">WAYBILL</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</main>
</body>
</html>
