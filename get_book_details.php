<?php
require_once 'connection.php';

header('Content-Type: application/json');

if (isset($_GET['Book_ID']) && !empty($_GET['Book_ID'])) {
    $bookId = $_GET['Book_ID'];

    try {
        // Prepare SQL query to fetch book details with joins
        $stmt = $conn->prepare("
            SELECT 
                b.Book_ID,
                b.ISBN,
                b.Title,
                b.Book_Image,
                b.Author_FirstName,
                b.Author_Surname,
                b.Year_of_Publication,
                b.Publication_Details,
                b.Book_Description,
                b.Book_Summary,
                b.availability,
                bc.Collection_Name,
                bl.Location_Name,
                GROUP_CONCAT(bcode.Book_Code ORDER BY bcode.Book_Code ASC) AS Book_Code -- Concatenate all book codes for this book
            FROM 
                Books b
            LEFT JOIN 
                Book_collections bc ON b.Collection_ID = bc.Collection_ID
            LEFT JOIN 
                Book_locations bl ON b.Location_ID = bl.Location_ID
            LEFT JOIN
                Book_Codes bcode ON b.Book_ID = bcode.Book_ID
            WHERE 
                b.Book_ID = :book_id
            GROUP BY
                b.Book_ID
        ");
        $stmt->bindParam(':book_id', $bookId, PDO::PARAM_INT);
        $stmt->execute();
        $book = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($book) {
            // Encode image data to base64 if it exists
            if (!empty($book['Book_Image'])) {
                $book['Book_Image'] = 'data:image/jpeg;base64,' . base64_encode($book['Book_Image']);
            } else {
                $book['Book_Image'] = null; // Ensure it's null if no image
            }

            echo json_encode(['status' => 'success', 'book' => $book]);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Book not found.']);
        }
    } catch (PDOException $e) {
        echo json_encode(['status' => 'error', 'message' => 'Database query failed: ' . $e->getMessage()]);
    }
} else {
    echo json_encode(['status' => 'error', 'message' => 'No Book ID provided.']);
}
?>