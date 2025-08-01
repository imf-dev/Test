<?php
include 'connection.php'; 

header('Content-Type: application/json'); 

$input = file_get_contents('php://input');
$data = json_decode($input, true); 

if (!isset($data['transaction_id'], $data['book_code'])) {
    echo json_encode(['status' => 'Error', 'message' => 'Missing required data for deletion.']);
    exit();
}

$transactionId = $data['transaction_id'];
$bookCode = $data['book_code'];

try {
    $conn->beginTransaction();

    $stmtCheckStatus = $conn->prepare("SELECT Transaction_Type FROM Transactions WHERE Transaction_ID = :transaction_id");
    $stmtCheckStatus->bindParam(':transaction_id', $transactionId, PDO::PARAM_INT);
    $stmtCheckStatus->execute();
    $transaction = $stmtCheckStatus->fetch(PDO::FETCH_ASSOC);

    $stmtDelete = $conn->prepare("DELETE FROM Transactions WHERE Transaction_ID = :transaction_id");
    $stmtDelete->bindParam(':transaction_id', $transactionId, PDO::PARAM_INT);
    $stmtDelete->execute();

    $stmtBookCode = $conn->prepare("SELECT Book_ID FROM Book_Codes WHERE Book_Code = :book_code");
    $stmtBookCode->bindParam(':book_code', $bookCode, PDO::PARAM_STR);
    $stmtBookCode->execute();
    $bookCodeResult = $stmtBookCode->fetch(PDO::FETCH_ASSOC);

    if ($bookCodeResult) {
        $bookId = $bookCodeResult['Book_ID'];

        $stmtUpdateBook = $conn->prepare("UPDATE Books SET availability = 1 WHERE Book_ID = :book_id");
        $stmtUpdateBook->bindParam(':book_id', $bookId, PDO::PARAM_INT);
        $stmtUpdateBook->execute();
    } else {
        error_log("Attempted to delete transaction with unknown Book_Code: " . $bookCode);
    }

    $conn->commit();
    echo json_encode(['status' => 'Success', 'message' => 'Transaction deleted and book availability updated.']);

} catch (PDOException $e) {
    $conn->rollBack(); 
    error_log("Delete transaction PDO error: " . $e->getMessage());
    echo json_encode(['status' => 'Error', 'message' => 'Database error: ' . $e->getMessage()]);
} catch (Exception $e) {
    $conn->rollBack();
    error_log("Delete transaction application error: " . $e->getMessage());
    echo json_encode(['status' => 'Error', 'message' => 'Application error: ' . $e->getMessage()]);
}
?>