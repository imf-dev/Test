<?php
include 'connection.php'; 

header('Content-Type: application/json'); 

$input = file_get_contents('php://input');
$data = json_decode($input, true); 

if (!isset($data['book_ids']) || !is_array($data['book_ids']) || empty($data['book_ids'])) {
    echo json_encode(['status' => 'Error', 'message' => 'No book IDs provided for deletion.']);
    exit();
}

$bookIds = $data['book_ids'];

try {
    $conn->beginTransaction(); 

    $placeholders = implode(',', array_fill(0, count($bookIds), '?'));

    $stmtDeleteBookCodes = $conn->prepare("DELETE FROM Book_Codes WHERE Book_ID IN ($placeholders)");
    $stmtDeleteBookCodes->execute($bookIds);

    $stmtDeleteBooks = $conn->prepare("DELETE FROM Books WHERE Book_ID IN ($placeholders)");
    $stmtDeleteBooks->execute($bookIds);

    $conn->commit(); 
    echo json_encode(['status' => 'Success', 'message' => 'Selected book(s) and their associated entries deleted successfully.']);

} catch (PDOException $e) {
    $conn->rollBack(); 
    error_log("Delete books PDO error: " . $e->getMessage());
    echo json_encode(['status' => 'Error', 'message' => 'Database error: ' . $e->getMessage()]);
} catch (Exception $e) {
    $conn->rollBack(); 
    error_log("Delete books application error: " . $e->getMessage());
    echo json_encode(['status' => 'Error', 'message' => 'Application error: ' . $e->getMessage()]);
}
?>