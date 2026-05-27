<?php
include(__DIR__ . '/../db_config.php');

$queries = [
    "CREATE TABLE IF NOT EXISTS `group_milestones` (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `group_id` int(11) NOT NULL,
        `milestone_title` varchar(255) NOT NULL,
        `deadline_date` date NOT NULL,
        `status` enum('pending','completed','overdue') DEFAULT 'pending',
        `completed_at` timestamp NULL DEFAULT NULL,
        PRIMARY KEY (`id`),
        KEY `group_id` (`group_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;",

    "ALTER TABLE `group_submissions` 
     ADD COLUMN IF NOT EXISTS `version` INT(11) NOT NULL DEFAULT 1 AFTER `file_path`,
     ADD COLUMN IF NOT EXISTS `is_final` TINYINT(1) NOT NULL DEFAULT 0 AFTER `version`;",

    "CREATE TABLE IF NOT EXISTS `cron_logs` (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `task_name` varchar(100) NOT NULL,
        `last_run` date NOT NULL,
        PRIMARY KEY (`id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;"
];

foreach ($queries as $query) {
    if (mysqli_query($conn, $query)) {
        echo "Success: " . substr($query, 0, 50) . "...\n";
    } else {
        echo "Error: " . mysqli_error($conn) . "\n";
    }
}
echo "Database update complete.\n";
?>
