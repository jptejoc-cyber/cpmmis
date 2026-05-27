<?php
function addNotification($conn, $message) {
    $msg = mysqli_real_escape_string($conn, $message);
    mysqli_query($conn, "INSERT INTO notifications (message) VALUES ('$msg')");
}
?>