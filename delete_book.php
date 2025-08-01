<?php
require_once 'connection.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $bookId = $_POST['Book_ID'] ?? null;

    if (empty($bookId)) {
        echo json_encode(['status' => 'error', 'message' => 'Book ID is missing.']);
        exit();
    }

    try {
        $conn->beginTransaction();

        $stmtGetImage = $conn->prepare("SELECT Book_Image FROM Books WHERE Book_ID = :book_id");
        $stmtGetImage->bindParam(':book_id', $bookId, PDO::PARAM_INT);
        $stmtGetImage->execute();
        $bookImagePath = $stmtGetImage->fetchColumn();

        $stmtDeleteCode = $conn->prepare("DELETE FROM Book_Codes WHERE Book_ID = :book_id");
        $stmtDeleteCode->bindParam(':book_id', $bookId, PDO::PARAM_INT);
        $stmtDeleteCode->execute();

        $stmtDeleteBook = $conn->prepare("DELETE FROM Books WHERE Book_ID = :book_id");
        $stmtDeleteBook->bindParam(':book_id', $bookId, PDO::PARAM_INT);
        $stmtDeleteBook->execute();

        if ($stmtDeleteBook->rowCount() > 0) {
            $conn->commit();

            if ($bookImagePath && file_exists($bookImagePath) && !is_dir($bookImagePath)) {
                unlink($bookImagePath); 
            }

            echo json_encode(['status' => 'success', 'message' => 'Book deleted successfully!']);
        } else {
            $conn->rollBack(); 
            echo json_encode(['status' => 'error', 'message' => 'Book not found or could not be deleted.']);
        }

    } catch (PDOException $e) {
        $conn->rollBack(); 
        echo json_encode(['status' => 'error', 'message' => 'Database deletion failed: ' . $e->getMessage()]);
    } catch (Exception $e) {
        $conn->rollBack(); 
        echo json_encode(['status' => 'error', 'message' => 'An unexpected error occurred: ' . $e->getMessage()]);
    }

} else {
    echo json_encode(['status' => 'error', 'message' => 'Invalid request method.']);
}
?>