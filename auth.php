<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . "/db.php";

function current_user() {
    return $_SESSION["user"] ?? null;
}

function is_logged_in() {
    return isset($_SESSION["user"]);
}

function is_admin() {
    return is_logged_in() && ($_SESSION["user"]["role"] ?? "") === "admin";
}

function require_login() {
    if (!is_logged_in()) {
        header("Location: login.php");
        exit;
    }
}

function require_admin() {
    require_login();

    if (!is_admin()) {
        header("Location: home.php");
        exit;
    }
}

function require_customer() {
    require_login();

    if (is_admin()) {
        header("Location: dashboard.php");
        exit;
    }
}

function h($value) {
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

function money_php($value) {
    return "PHP " . number_format((float)$value, 0);
}

function status_label($status) {
    $map = [
        "pending_confirmation" => "Pending Confirmation",
        "approved" => "Approved",
        "assigned" => "Assigned",
        "in_transit" => "In Transit",
        "out_for_delivery" => "Out for Delivery",
        "delivered" => "Delivered",
        "cancelled" => "Cancelled",
        "cancellation_requested" => "Cancellation Requested",
        "paid" => "Paid",
        "unpaid" => "Unpaid",
        "partial" => "Partial"
    ];

    return $map[$status] ?? ucwords(str_replace("_", " ", (string)$status));
}

function service_db_value($service) {
    return $service === "Door-to-Door" ? "door_to_door" : "hub_to_hub";
}

function service_label($service) {
    return $service === "door_to_door" ? "Door-to-Door" : "Hub-to-Hub";
}

function handling_db_value($handling) {
    $value = strtolower(trim((string)$handling));

    if (in_array($value, ["fragile", "perishable", "hazardous", "standard"], true)) {
        return $value;
    }

    return "standard";
}

function calculate_amount($weight, $volume, $handling, $service) {
    $total = 150 + ((float)$weight * 25) + ((float)$volume * 300);

    if ($service === "door_to_door") {
        $total += 200;
    }

    if ($handling === "fragile") {
        $total += 100;
    }

    if ($handling === "perishable") {
        $total += 150;
    }

    if ($handling === "hazardous") {
        $total += 250;
    }

    return round($total);
}

function generate_tracking_id(PDO $pdo) {
    for ($i = 0; $i < 50; $i++) {
        $id = "CC" . random_int(1000, 9999);
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM shipments WHERE shipment_id = ?");
        $stmt->execute([$id]);

        if ((int)$stmt->fetchColumn() === 0) {
            return $id;
        }
    }

    throw new Exception("Could not generate tracking ID.");
}

function generate_invoice_number(PDO $pdo) {
    for ($i = 0; $i < 50; $i++) {
        $invoice = "INV-" . date("Ymd") . "-" . random_int(10000, 99999);
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM invoices WHERE invoice_number = ?");
        $stmt->execute([$invoice]);

        if ((int)$stmt->fetchColumn() === 0) {
            return $invoice;
        }
    }

    throw new Exception("Could not generate invoice number.");
}

function get_customer_id_for_user(PDO $pdo, $user_id) {
    $stmt = $pdo->prepare("SELECT customer_id FROM customers WHERE user_id = ? LIMIT 1");
    $stmt->execute([$user_id]);
    $customer_id = $stmt->fetchColumn();

    if ($customer_id) {
        return (int)$customer_id;
    }

    $stmt = $pdo->prepare("SELECT * FROM users WHERE user_id = ? LIMIT 1");
    $stmt->execute([$user_id]);
    $user = $stmt->fetch();

    if (!$user) {
        throw new Exception("User record was not found.");
    }

    $stmt = $pdo->prepare("
        INSERT INTO customers(user_id, name, email, phone, address)
        VALUES(?, ?, ?, ?, ?)
    ");
    $stmt->execute([
        $user["user_id"],
        $user["name"],
        $user["email"],
        $user["phone"],
        $user["address"]
    ]);

    return (int)$pdo->lastInsertId();
}
?>
