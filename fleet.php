<?php
require_once __DIR__ . "/auth.php";
require_admin();

$admin = current_user();
$message = "";
$message_type = "success";

$hubs = [
    "Manila Port", "Batangas Port", "Subic Bay", "Cavite Hub",
    "Cebu Port", "Iloilo Hub", "Bacolod Station",
    "Davao Port", "Cagayan de Oro", "General Santos", "Zamboanga Port"
];

function default_capacity($type) {
    $map = [
        "Motorcycle" => [25, 0.50],
        "Pickup" => [1000, 8.00],
        "Van" => [1200, 12.00],
        "Small Truck" => [3000, 25.00],
        "Medium Truck" => [7000, 45.00],
        "Large Truck" => [14000, 75.00],
        "Container Truck" => [28000, 120.00],
        "Cargo Ship" => [500000, 5000.00]
    ];
    return $map[$type] ?? [1000, 8.00];
}

function fleet_redirect($params = []) {
    header("Location: fleet.php" . ($params ? "?" . http_build_query($params) : ""));
    exit;
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $action = $_POST["action"] ?? "";
    try {
        if ($action === "add") {
            $type = trim($_POST["type"] ?? "");
            $hub = trim($_POST["hub"] ?? "");

            if (!$type || !$hub) throw new Exception("Please select vehicle type and hub.");
            [$capacity, $volume] = default_capacity($type);

            do {
                $fleet_id = "VHC-" . random_int(1000, 9999);
                $stmt = $pdo->prepare("SELECT COUNT(*) FROM fleet WHERE fleet_id = ?");
                $stmt->execute([$fleet_id]);
            } while ((int)$stmt->fetchColumn() > 0);

            $stmt = $pdo->prepare("
                INSERT INTO fleet(fleet_id, type, capacity, volume_capacity, current_hub, status)
                VALUES(?, ?, ?, ?, ?, 'available')
            ");
            $stmt->execute([$fleet_id, $type, $capacity, $volume, $hub]);
            fleet_redirect(["msg" => "$fleet_id added successfully."]);
        }

        if ($action === "remove") {
            $fleet_id = $_POST["fleet_id"] ?? "";
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM shipments WHERE fleet_id = ? AND status IN ('assigned','in_transit','out_for_delivery')");
            $stmt->execute([$fleet_id]);
            if ((int)$stmt->fetchColumn() > 0) throw new Exception("You cannot remove a fleet unit with active shipments.");

            $stmt = $pdo->prepare("DELETE FROM fleet WHERE fleet_id = ?");
            $stmt->execute([$fleet_id]);
            fleet_redirect(["msg" => "$fleet_id removed successfully."]);
        }

        if ($action === "dispatch") {
            $fleet_id = $_POST["fleet_id"] ?? "";
            $pdo->beginTransaction();

            $stmt = $pdo->prepare("UPDATE fleet SET status = 'dispatched', row_version = row_version + 1 WHERE fleet_id = ? AND status = 'assigned'");
            $stmt->execute([$fleet_id]);
            if ($stmt->rowCount() === 0) throw new Exception("Fleet must have assigned shipments before dispatch.");

            $stmt = $pdo->prepare("
                UPDATE shipments
                SET status = 'in_transit', in_transit_at = IFNULL(in_transit_at, NOW()), row_version = row_version + 1
                WHERE fleet_id = ? AND status = 'assigned'
            ");
            $stmt->execute([$fleet_id]);

            $stmt = $pdo->prepare("
                INSERT INTO tracking(shipment_id, status, location, notes)
                SELECT shipment_id, 'in_transit', origin, ?
                FROM shipments
                WHERE fleet_id = ? AND status = 'in_transit'
            ");
            $stmt->execute(["Fleet $fleet_id dispatched.", $fleet_id]);

            $pdo->commit();
            fleet_redirect(["msg" => "$fleet_id dispatched successfully."]);
        }
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        fleet_redirect(["error" => $e->getMessage()]);
    }
}

if (isset($_GET["msg"])) $message = $_GET["msg"];
if (isset($_GET["error"])) { $message = $_GET["error"]; $message_type = "error"; }

$search = strtolower(trim($_GET["q"] ?? ""));
$stmt = $pdo->query("
    SELECT f.*,
           COUNT(s.shipment_id) AS load_count,
           COALESCE(SUM(CASE WHEN s.status IN ('assigned','in_transit','out_for_delivery') THEN c.weight ELSE 0 END),0) AS used_weight,
           COALESCE(SUM(CASE WHEN s.status IN ('assigned','in_transit','out_for_delivery') THEN c.volume ELSE 0 END),0) AS used_volume
    FROM fleet f
    LEFT JOIN shipments s ON s.fleet_id = f.fleet_id AND s.status IN ('assigned','in_transit','out_for_delivery')
    LEFT JOIN cargo c ON s.cargo_id = c.cargo_id
    GROUP BY f.fleet_id
    ORDER BY f.fleet_id ASC
");
$vehicles = $stmt->fetchAll();
if ($search !== "") {
    $vehicles = array_values(array_filter($vehicles, function($v) use ($search) {
        return str_contains(strtolower($v["fleet_id"] . " " . $v["type"] . " " . $v["current_hub"]), $search);
    }));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<title>Fleet - CargoConnect Admin</title>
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
.admin-card { background:#fff; border:none; border-radius:15px; box-shadow:0 10px 20px rgba(0,0,0,.05); border-bottom:5px solid #000; padding:25px; margin-bottom:25px; }
.form-label { font-size:11px; font-weight:800; text-transform:uppercase; color:#777; }
.form-control,.form-select { border:2px solid #000; border-radius:10px; font-weight:600; padding:12px; }
.fleet-search { width:100%; padding:15px; margin-bottom:25px; border-radius:10px; border:2px solid #000; font-weight:600; box-shadow:5px 5px 0 #000; outline:none; }
.fleet-table { width:100%; border-collapse:separate; border-spacing:0 10px; min-width:900px; }
.fleet-table th { background:#000; color:#ffc107; padding:15px; font-size:11px; text-transform:uppercase; letter-spacing:1px; }
.fleet-table tr { background:#fff; box-shadow:0 4px 6px rgba(0,0,0,.05); }
.fleet-table td { padding:15px; vertical-align:middle; font-weight:600; }
.vhc-id-link { color:#000; font-weight:800; text-decoration:none; border-bottom:2px solid #ffc107; }
.validation-card { border:2px solid #000; border-left:8px solid #ffc107; background:#fff9e6; border-radius:12px; padding:15px; margin-bottom:20px; font-weight:700; }
.validation-card.error { border-left-color:#dc3545; background:#fff0f0; }
</style>
</head>
<body>
<div class="sidebar">
    <img src="PICTURES/LOGO.png" width="125" height="60" alt="CargoConnect">
    <br>
    <a href="dashboard.php"><i class="fa-solid fa-chart-line"></i> Dashboard</a>
    <a href="shipments.php"><i class="fa-solid fa-truck-fast"></i> Shipments</a>
    <a href="fleet.php" class="active"><i class="fa-solid fa-bus"></i> Fleet</a>
    <a href="logout.php"><i class="fa-solid fa-right-from-bracket"></i> Logout</a>
</div>

<main class="main-content">
    <h1 class="fw-bold mb-0">Fleet Management</h1>
    <p class="text-muted small">Assign, dispatch, and monitor CargoConnect vehicles</p>
    <?php if ($message): ?><div class="validation-card <?= $message_type === "error" ? "error" : "" ?>"><?= h($message) ?></div><?php endif; ?>

    <div class="admin-card">
        <h2 class="h5 fw-bold mb-3">Add Vehicle</h2>
        <form method="POST" class="row g-3 align-items-end">
            <input type="hidden" name="action" value="add">
            <div class="col-md-5">
                <label class="form-label">Vehicle Type</label>
                <select name="type" class="form-select" required>
                    <option value="">Select vehicle type...</option>
                    <option>Motorcycle</option><option>Pickup</option><option>Van</option><option>Small Truck</option>
                    <option>Medium Truck</option><option>Large Truck</option><option>Container Truck</option><option>Cargo Ship</option>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label">Current Hub</label>
                <select name="hub" class="form-select" required>
                    <option value="">Select a hub...</option>
                    <?php foreach ($hubs as $hub): ?><option><?= h($hub) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <button class="btn btn-warning fw-bold w-100"><i class="fa-solid fa-plus"></i> Add Vehicle</button>
            </div>
        </form>
    </div>

    <div class="admin-card">
        <h2 class="h5 fw-bold mb-3">Fleet List</h2>
        <form method="GET"><input name="q" class="fleet-search" placeholder="Search Vehicle ID, Type, Hub..." value="<?= h($_GET["q"] ?? "") ?>"></form>
        <table class="fleet-table">
            <thead><tr><th>Vehicle ID</th><th>Type</th><th>Current Hub</th><th>Load</th><th>Status</th><th>Action</th></tr></thead>
            <tbody>
            <?php if (!$vehicles): ?><tr><td colspan="6" class="text-center fw-bold p-4">No fleet vehicles found.</td></tr><?php endif; ?>
            <?php foreach ($vehicles as $v): ?>
                <tr>
                    <td><a class="vhc-id-link" href="vehicle-details.php?id=<?= urlencode($v["fleet_id"]) ?>"><?= h($v["fleet_id"]) ?></a></td>
                    <td><?= h($v["type"]) ?></td>
                    <td><?= h($v["current_hub"]) ?></td>
                    <td><?= h(number_format((float)$v["used_weight"], 2)) ?> / <?= h(number_format((float)$v["capacity"], 2)) ?> kg<br><small><?= h(number_format((float)$v["used_volume"], 2)) ?> / <?= h(number_format((float)$v["volume_capacity"], 2)) ?> m³</small></td>
                    <td><span class="badge <?= $v["status"] === "dispatched" ? "bg-dark" : "bg-warning text-dark" ?>"><?= h(status_label($v["status"])) ?></span></td>
                    <td>
                        <?php if ($v["status"] === "assigned"): ?>
                            <form method="POST" class="d-inline">
                                <input type="hidden" name="action" value="dispatch">
                                <input type="hidden" name="fleet_id" value="<?= h($v["fleet_id"]) ?>">
                                <button class="btn btn-warning btn-sm fw-bold" onclick="return confirm('Dispatch <?= h($v["fleet_id"]) ?>?')">DISPATCH</button>
                            </form>
                        <?php else: ?>
                            <a class="btn btn-dark btn-sm fw-bold" href="vehicle-details.php?id=<?= urlencode($v["fleet_id"]) ?>">OPEN</a>
                        <?php endif; ?>
                        <form method="POST" class="d-inline">
                            <input type="hidden" name="action" value="remove">
                            <input type="hidden" name="fleet_id" value="<?= h($v["fleet_id"]) ?>">
                            <button class="btn btn-outline-danger btn-sm fw-bold" onclick="return confirm('Remove <?= h($v["fleet_id"]) ?>?')">REMOVE</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</main>
</body>
</html>
