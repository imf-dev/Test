<?php
// Include your database connection file
include 'connection.php'; // Make sure this path is correct

header('Content-Type: application/json'); // Set header to return JSON responses

// Get the raw POST data
$input = file_get_contents('php://input');
$data = json_decode($input, true); // Decode JSON into an associative array

if (!isset($data['transaction_id'], $data['return_date'], $data['remarks'], $data['status'], $data['book_code'])) {
    echo json_encode(['status' => 'Error', 'message' => 'Missing required data.']);
    exit();
}

$transactionId = $data['transaction_id'];
$returnDate = $data['return_date']; // Can be empty string
$remarks = $data['remarks'];
$status = $data['status'];
$bookCode = $data['book_code']; // Call Number

// Convert empty string for return_date to NULL for database
$returnDateForDb = empty($returnDate) ? NULL : $returnDate;

try {
    $conn->beginTransaction(); // Start a transaction

    // 1. Update the Transactions table
    $stmt = $conn->prepare("
        UPDATE Transactions
        SET
            Return_Date = :return_date,
            Remarks = :remarks,
            Transaction_Type = :status
        WHERE
            Transaction_ID = :transaction_id
    ");
    $stmt->bindParam(':return_date', $returnDateForDb, PDO::PARAM_STR);
    $stmt->bindParam(':remarks', $remarks, PDO::PARAM_STR);
    $stmt->bindParam(':status', $status, PDO::PARAM_STR);
    $stmt->bindParam(':transaction_id', $transactionId, PDO::PARAM_INT);
    $stmt->execute();

    // 2. Update the Books table availability based on transaction status
    if ($status === 'Returned') {
        // Get Book_ID from Book_Codes table using the Book_Code (Call Number)
        $stmtBookCode = $conn->prepare("SELECT Book_ID FROM Book_Codes WHERE Book_Code = :book_code");
        $stmtBookCode->bindParam(':book_code', $bookCode, PDO::PARAM_STR);
        $stmtBookCode->execute();
        $bookCodeResult = $stmtBookCode->fetch(PDO::FETCH_ASSOC);

        if ($bookCodeResult) {
            $bookId = $bookCodeResult['Book_ID'];

            // Update availability in the Books table to 1 (Available)
            $stmtUpdateBook = $conn->prepare("UPDATE Books SET availability = 1 WHERE Book_ID = :book_id");
            $stmtUpdateBook->bindParam(':book_id', $bookId, PDO::PARAM_INT);
            $stmtUpdateBook->execute();
        } else {
            // This case should ideally not happen if data integrity is maintained
            throw new Exception("Book Code (Call Number) not found in Book_Codes table.");
        }
    } else {
        // If status is not 'Returned' (e.g., 'Borrowed' with remarks like LOST/DAMAGED),
        // ensure book availability is 0 (Not Available)
        $stmtBookCode = $conn->prepare("SELECT Book_ID FROM Book_Codes WHERE Book_Code = :book_code");
        $stmtBookCode->bindParam(':book_code', $bookCode, PDO::PARAM_STR);
        $stmtBookCode->execute();
        $bookCodeResult = $stmtBookCode->fetch(PDO::FETCH_ASSOC);

        if ($bookCodeResult) {
            $bookId = $bookCodeResult['Book_ID'];
            // Update availability in the Books table to 0 (Not Available)
            $stmtUpdateBook = $conn->prepare("UPDATE Books SET availability = 0 WHERE Book_ID = :book_id");
            $stmtUpdateBook->bindParam(':book_id', $bookId, PDO::PARAM_INT);
            $stmtUpdateBook->execute();
        }
    }

    $conn->commit(); // Commit the transaction
    echo json_encode(['status' => 'Success', 'message' => 'Transaction and book availability updated successfully.']);

} catch (PDOException $e) {
    $conn->rollBack(); // Rollback on error
    error_log("Update transaction PDO error: " . $e->getMessage());
    echo json_encode(['status' => 'Error', 'message' => 'Database error: ' . $e->getMessage()]);
} catch (Exception $e) {
    $conn->rollBack(); // Rollback on custom exceptions
    error_log("Update transaction error: " . $e->getMessage());
    echo json_encode(['status' => 'Error', 'message' => 'Application error: ' . $e->getMessage()]);
}
?>