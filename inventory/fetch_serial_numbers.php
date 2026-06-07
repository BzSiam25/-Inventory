<?php
// Include the database connection
require_once 'config.php';

// Check if the table parameter is provided
if (isset($_GET['table']) && !empty($_GET['table'])) {
    $table = htmlspecialchars($_GET['table']); // Sanitize the input

    try {
        // Prepare the SQL query to fetch serial numbers
        $stmt = $pdo->prepare("SELECT serial_no FROM `$table`");
        $stmt->execute();

        // Fetch the results
        $serialNumbers = $stmt->fetchAll(PDO::FETCH_COLUMN);

        // Return the result as JSON
        echo json_encode($serialNumbers);
    } catch (PDOException $e) {
        // Handle query errors
        http_response_code(500); // Internal Server Error
        echo json_encode(["error" => "Database query failed: " . $e->getMessage()]);
    }
} else {
    // Handle missing or invalid table parameter
    http_response_code(400); // Bad Request
    echo json_encode(["error" => "Invalid or missing table parameter"]);
}
?>
