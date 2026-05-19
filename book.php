<?php
require_once __DIR__ . "/auth.php";
require_customer();

$user = current_user();
$error = "";
$success = "";
$new_tracking_id = "";

$hubs = [
    "Manila Port", "Batangas Port", "Subic Bay", "Cavite Hub",
    "Cebu Port", "Iloilo Hub", "Bacolod Station",
    "Davao Port", "Cagayan de Oro", "General Santos", "Zamboanga Port"
];

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $origin = trim($_POST["origin"] ?? "");
    $destination = trim($_POST["destination"] ?? "");
    $weight = (float)($_POST["weight"] ?? 0);
    $volume = (float)($_POST["cubic_meters"] ?? 0);
    $handling = handling_db_value($_POST["cargo_type"] ?? "standard");
    $service = service_db_value($_POST["service_type"] ?? "Hub-to-Hub");

    $sender = trim($_POST["sender"] ?? "");
    $receiver = trim($_POST["receiver"] ?? "");
    $contact = trim($_POST["contact"] ?? "");
    $address = trim($_POST["address"] ?? "");
    $instructions = trim($_POST["instructions"] ?? "");

    $payment_method = trim($_POST["payment_method"] ?? "");
    $payment_reference = "PAY-" . random_int(100000, 999999);

    if (!$origin || !$destination || !$sender || !$receiver || !$contact || !$payment_method) {
        $error = "Please complete all required fields.";
    } elseif ($origin === $destination) {
        $error = "Origin and destination cannot be the same.";
    } elseif ($weight <= 0 || $volume <= 0) {
        $error = "Weight and cubic meters must be greater than zero.";
    } elseif (!preg_match('/^09\d{9}$/', $contact)) {
        $error = "Please enter a valid PH mobile number, like 09123456789.";
    } elseif ($service === "door_to_door" && strlen($address) < 10) {
        $error = "Please enter a complete delivery address for Door-to-Door service.";
    } else {
        try {
            $amount = calculate_amount($weight, $volume, $handling, $service);
            $customer_id = get_customer_id_for_user($pdo, $user["user_id"]);
            $tracking_id = generate_tracking_id($pdo);
            $invoice_number = generate_invoice_number($pdo);

            $pdo->beginTransaction();

            $stmt = $pdo->prepare("
                INSERT INTO receivers(name, email, phone, address)
                VALUES(?, NULL, ?, ?)
            ");
            $stmt->execute([$receiver, $contact, $address]);
            $receiver_id = (int)$pdo->lastInsertId();

            $stmt = $pdo->prepare("
                INSERT INTO cargo(description, weight, volume, handling)
                VALUES(?, ?, ?, ?)
            ");
            $stmt->execute([ucfirst($handling) . " cargo", $weight, $volume, $handling]);
            $cargo_id = (int)$pdo->lastInsertId();

            $stmt = $pdo->prepare("
                INSERT INTO shipments(
                    shipment_id, customer_id, receiver_id, cargo_id,
                    origin, destination, service_type, status,
                    payment_status, instructions
                )
                VALUES(?, ?, ?, ?, ?, ?, ?, 'pending_confirmation', 'paid', ?)
            ");
            $stmt->execute([
                $tracking_id,
                $customer_id,
                $receiver_id,
                $cargo_id,
                $origin,
                $destination,
                $service,
                $instructions
            ]);

            $stmt = $pdo->prepare("
                INSERT INTO invoices(
                    shipment_id, customer_id, invoice_number,
                    total_amount, amount_paid, due_date, status, paid_at
                )
                VALUES(?, ?, ?, ?, ?, DATE_ADD(CURDATE(), INTERVAL 7 DAY), 'paid', NOW())
            ");
            $stmt->execute([$tracking_id, $customer_id, $invoice_number, $amount, $amount]);
            $invoice_id = (int)$pdo->lastInsertId();

            $stmt = $pdo->prepare("UPDATE shipments SET invoice_id = ? WHERE shipment_id = ?");
            $stmt->execute([$invoice_id, $tracking_id]);

            $stmt = $pdo->prepare("
                INSERT INTO payments(
                    shipment_id, invoice_id, user_id, amount, method, status, transaction_reference
                )
                VALUES(?, ?, ?, ?, ?, 'completed', ?)
            ");
            $stmt->execute([
                $tracking_id,
                $invoice_id,
                $user["user_id"],
                $amount,
                $payment_method,
                $payment_reference
            ]);

            $stmt = $pdo->prepare("
                INSERT INTO tracking(shipment_id, status, location, notes)
                VALUES(?, 'pending_confirmation', ?, 'Shipment booked and awaiting admin confirmation.')
            ");
            $stmt->execute([$tracking_id, $origin]);

            $stmt = $pdo->prepare("
                INSERT INTO audit_logs(entity_type, entity_id, action, changed_by, details)
                VALUES('shipment', ?, 'shipment booked', ?, ?)
            ");
            $stmt->execute([
                $tracking_id,
                $user["email"],
                "origin=$origin, destination=$destination, amount=$amount"
            ]);

            $pdo->commit();

            $success = "Payment successful. Tracking ID: " . $tracking_id;
            $new_tracking_id = $tracking_id;
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $error = "Booking failed: " . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Book Shipment | CargoConnect</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

    <style>
        :root { --primary-gold: #ffc107; --dark-bg: #000000; --light-gray: #f8f9fa; }
        body { font-family: 'Poppins', sans-serif; background-color: var(--light-gray); color: #000; padding-top: 90px; }
        .navbar-custom { background: black; padding: 15px 5%; position: fixed; width: 100%; top: 0; z-index: 1000; display: flex; justify-content: space-between; align-items: center; }
        .nav-links a { color: white; text-decoration: none; margin-left: 25px; font-weight: 400; transition: 0.3s; text-transform: uppercase; font-size: 0.85rem; }
        .nav-links a:hover, .nav-links a.active { color: var(--primary-gold); }
        .book-container { max-width: 1000px; margin: 35px auto; padding: 0 20px; }
        .section-box { background: white; padding: 35px; border-radius: 18px; box-shadow: 0 10px 30px rgba(0,0,0,0.05); border: 1px solid #eee; margin-bottom: 25px; }
        .section-box h2 { font-weight: 800; font-size: 1.3rem; margin-bottom: 22px; border-left: 5px solid var(--primary-gold); padding-left: 15px; text-transform: uppercase; }
        label { font-weight: 700; font-size: 0.78rem; color: #64748b; margin-top: 10px; text-transform: uppercase; }
        input, select, textarea { width: 100%; padding: 12px 15px; margin: 8px 0 18px; border: 1px solid #e2e8f0; border-radius: 10px; background: #fcfcfc; font-weight: 600; }
        input:focus, select:focus, textarea:focus { outline: none; border-color: var(--primary-gold); background: #fff; }
        .btn-next { padding: 15px; background: var(--dark-bg); color: white; border: none; border-radius: 12px; cursor: pointer; font-weight: 800; width: 100%; text-transform: uppercase; letter-spacing: 1px; transition: 0.3s; }
        .btn-next:hover { background: var(--primary-gold); color: var(--dark-bg); transform: translateY(-2px); }
        .alert-card { border: 2px solid #000; border-left: 8px solid var(--primary-gold); border-radius: 12px; padding: 15px; margin-bottom: 20px; font-weight: 700; background: #fff9e6; }
        .alert-card.error { background: #fff0f0; border-left-color: #dc3545; }
        .amount-box { background: #000; color: #ffc107; border-radius: 15px; padding: 20px; text-align: center; margin: 15px 0 25px; }
        .amount-box h3 { margin: 0; font-weight: 800; }
    </style>
</head>
<body>
<nav class="navbar-custom">
    <img src="PICTURES/LOGO.png" width="125" height="60" alt="CargoConnect">
    <div class="nav-links">
        <a href="home.php"><i class="fa-solid fa-house"></i> Home</a>
        <a href="tracking.php"><i class="fa-solid fa-location-dot"></i> Track</a>
        <a href="book.php" class="active"><i class="fa-solid fa-file-pen"></i> Book</a>
        <a href="profile.php"><i class="fa-solid fa-user"></i> Profile</a>
        <a href="logout.php"><i class="fa-solid fa-right-from-bracket"></i> Logout</a>
    </div>
</nav>

<main class="book-container">
    <?php if ($error): ?>
        <div class="alert-card error"><?= h($error) ?></div>
    <?php endif; ?>

    <?php if ($success): ?>
        <div class="alert-card">
            <?= h($success) ?><br>
            <a class="btn btn-warning fw-bold mt-3" href="tracking.php?id=<?= h($new_tracking_id) ?>">Track Shipment</a>
            <a class="btn btn-dark fw-bold mt-3" href="waybill.php?id=<?= h($new_tracking_id) ?>" target="_blank">Open Waybill</a>
        </div>
    <?php endif; ?>

    <form method="POST" oninput="updateEstimate()">
        <div class="section-box">
            <h2>Shipment Information</h2>

            <div class="row">
                <div class="col-md-6">
                    <label>Origin Hub</label>
                    <select name="origin" required>
                        <option value="">Select origin...</option>
                        <?php foreach ($hubs as $hub): ?>
                            <option value="<?= h($hub) ?>"><?= h($hub) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-6">
                    <label>Destination Hub</label>
                    <select name="destination" required>
                        <option value="">Select destination...</option>
                        <?php foreach ($hubs as $hub): ?>
                            <option value="<?= h($hub) ?>"><?= h($hub) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="row">
                <div class="col-md-3">
                    <label>Weight (kg)</label>
                    <input type="number" name="weight" id="weight" min="0.01" step="0.01" required>
                </div>

                <div class="col-md-3">
                    <label>Cubic Meters</label>
                    <input type="number" name="cubic_meters" id="cubicMeters" min="0.01" step="0.01" required>
                </div>

                <div class="col-md-3">
                    <label>Cargo Type</label>
                    <select name="cargo_type" id="cargoType">
                        <option value="standard">Standard</option>
                        <option value="fragile">Fragile</option>
                        <option value="perishable">Perishable</option>
                        <option value="hazardous">Hazardous</option>
                    </select>
                </div>

                <div class="col-md-3">
                    <label>Service Mode</label>
                    <select name="service_type" id="serviceType" onchange="toggleAddress(); updateEstimate();">
                        <option value="Hub-to-Hub">Pick-up at Hub</option>
                        <option value="Door-to-Door">Door-to-Door</option>
                    </select>
                </div>
            </div>
        </div>

        <div class="section-box">
            <h2>Contact Details</h2>

            <div class="row">
                <div class="col-md-6">
                    <label>Sender Name</label>
                    <input type="text" name="sender" value="<?= h($user["name"]) ?>" required>
                </div>

                <div class="col-md-6">
                    <label>Receiver Name</label>
                    <input type="text" name="receiver" required>
                </div>
            </div>

            <label>PH Mobile Number</label>
            <input type="text" name="contact" maxlength="11" placeholder="09123456789" required>

            <div id="addressSection" style="display:none;">
                <label>Full Delivery Address</label>
                <textarea name="address" rows="2"></textarea>
            </div>

            <label>Special Instructions</label>
            <textarea name="instructions" rows="2"></textarea>
        </div>

        <div class="section-box">
            <h2>Payment</h2>

            <div class="amount-box">
                <p class="small text-uppercase mb-1">Amount to Pay</p>
                <h3 id="paymentAmount">₱0</h3>
            </div>

            <label>Payment Method</label>
            <select name="payment_method" required>
                <option value="">Select payment method...</option>
                <option value="GCash">GCash</option>
                <option value="Card">Card</option>
            </select>

            <button class="btn-next" type="submit">Pay & Submit Shipment</button>
        </div>
    </form>
</main>

<script>
function calculateEstimate() {
    const weight = parseFloat(document.getElementById("weight")?.value || 0);
    const cubicMeters = parseFloat(document.getElementById("cubicMeters")?.value || 0);
    const cargoType = document.getElementById("cargoType")?.value || "standard";
    const service = document.getElementById("serviceType")?.value || "Hub-to-Hub";

    let total = 150 + weight * 25 + cubicMeters * 300;

    if (cargoType === "fragile") total += 100;
    if (cargoType === "perishable") total += 150;
    if (cargoType === "hazardous") total += 250;
    if (service === "Door-to-Door") total += 200;

    return Math.round(total);
}

function updateEstimate() {
    const amount = document.getElementById("paymentAmount");
    if (amount) amount.innerText = "PHP " + calculateEstimate().toLocaleString();
}

function toggleAddress() {
    const service = document.getElementById("serviceType")?.value || "Hub-to-Hub";
    const addressSection = document.getElementById("addressSection");
    if (addressSection) addressSection.style.display = service === "Door-to-Door" ? "block" : "none";
}

document.addEventListener("DOMContentLoaded", function () {
    ["weight", "cubicMeters", "cargoType", "serviceType"].forEach(function (id) {
        const el = document.getElementById(id);
        if (el) el.addEventListener("input", updateEstimate);
        if (el) el.addEventListener("change", function () {
            toggleAddress();
            updateEstimate();
        });
    });

    toggleAddress();
    updateEstimate();
});
</script>

</body>
</html>
