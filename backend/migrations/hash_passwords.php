<?php
$conn = new mysqli("127.0.0.1", "root", "", "cpmmis_db");
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

echo "Hashing admin passwords...\n";
$admin_result = $conn->query("SELECT id, password FROM admin");
while ($row = $admin_result->fetch_assoc()) {
    if (strlen($row['password']) < 20 || strpos($row['password'], '$2y$') !== 0) {
        $hash = password_hash($row['password'], PASSWORD_BCRYPT);
        $stmt = $conn->prepare("UPDATE admin SET password = ? WHERE id = ?");
        $stmt->bind_param("si", $hash, $row['id']);
        $stmt->execute();
        echo "  Hashed admin id={$row['id']}\n";
    }
}

echo "Hashing adviser passwords...\n";
$adv_result = $conn->query("SELECT id, password FROM adviser");
while ($row = $adv_result->fetch_assoc()) {
    if (strlen($row['password']) < 20 || strpos($row['password'], '$2y$') !== 0) {
        $hash = password_hash($row['password'], PASSWORD_BCRYPT);
        $stmt = $conn->prepare("UPDATE adviser SET password = ? WHERE id = ?");
        $stmt->bind_param("si", $hash, $row['id']);
        $stmt->execute();
        echo "  Hashed adviser id={$row['id']}\n";
    }
}

echo "Migration complete.\n";
?>