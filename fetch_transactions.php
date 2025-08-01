<?php
include 'connection.php'; 

header('Content-Type: application/json'); 

try {
    $stmt = $conn->prepare("
        SELECT
            T.Transaction_ID,
            T.Student_ID,
            B.Student_FirstName,
            B.Student_Surname,
            B.Student_CYS,
            B.Student_Email,
            T.Book_Code,
            T.Transaction_Type,
            T.Transaction_Date,
            T.Due_Date,
            T.Return_Date,
            T.Processed_By,
            T.Remarks
        FROM
            Transactions AS T
        JOIN
            Borrowers AS B ON T.Student_ID = B.Student_ID
        JOIN
            Book_Codes AS BC ON T.Book_Code = BC.Book_Code -- Still join Book_Codes if needed for validation or future use, even if not displaying title
        ORDER BY
            T.Transaction_ID DESC
    ");
    $stmt->execute();
    $transactions = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $formatted_transactions = [];
    foreach ($transactions as $transaction) {
        $formatted_transactions[] = [
            'id' => $transaction['Transaction_ID'],
            'student_id' => $transaction['Student_ID'],
            'student_name' => $transaction['Student_FirstName'] . ' ' . $transaction['Student_Surname'],
            'course_year_sec' => $transaction['Student_CYS'],
            'email' => $transaction['Student_Email'],
            'book_id' => $transaction['Book_Code'], 
            'date_borrowed' => $transaction['Transaction_Date'],    
            'due_date' => $transaction['Due_Date'],
            'return_date' => $transaction['Return_Date'],
            'processed_by' => $transaction['Processed_By'],
            'remarks' => $transaction['Remarks'],
            'status' => $transaction['Transaction_Type'] 
        ];
    }

    echo json_encode(['status' => 'Success', 'data' => $formatted_transactions]);

} catch (PDOException $e) {
    error_log("Fetch transactions error: " . $e->getMessage()); // Log error for debugging
    echo json_encode(['status' => 'Error', 'message' => 'Database error: ' . $e->getMessage()]);
}
?>