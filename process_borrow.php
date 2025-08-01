<?php
// Include your database connection file
include 'connection.php'; // Make sure this path is correct

header('Content-Type: application/json'); // Set header to return JSON responses

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // 1. Get and Sanitize Form Data
    $student_id = trim($_POST['student_id']);
    $student_firstname = trim($_POST['student_firstname']);
    $student_lastname = trim($_POST['student_lastname']);
    $student_cys = trim($_POST['course']); // 'course' from HTML maps to 'Student_CYS'
    $email = trim($_POST['email']);
    $call_number = trim($_POST['book_id']); // 'book_id' from HTML maps to 'Book_Code'
    $date_borrowed = date('Y-m-d', strtotime($_POST['date_borrowed'])); // Format for MySQL DATE
    $due_date = date('Y-m-d', strtotime($_POST['due_date']));     // Format for MySQL DATE
    $processed_by = trim($_POST['processed_by']);
    $agreement = isset($_POST['agreement']) ? true : false;

    // Basic validation
    if (empty($student_id) || empty($student_firstname) || empty($student_lastname) || empty($student_cys) || empty($call_number) || empty($date_borrowed) || empty($due_date) || empty($processed_by) || !$agreement) {
        echo json_encode(['status' => 'Error', 'message' => 'Please fill in all required fields and agree to the terms.']);
        exit();
    }

    try {
        // Start a transaction for atomicity
        $conn->beginTransaction();

        // 2. Borrower Check and Insertion/Update
        $stmt = $conn->prepare("SELECT Student_ID, Student_Email FROM Borrowers WHERE Student_ID = :student_id");
        $stmt->bindParam(':student_id', $student_id);
        $stmt->execute();
        $borrower = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($borrower) {
            // Student_ID exists, update details if email is different (or just proceed)
            // You might want to add logic here to check if other details like first name, last name, CYS changed
            // For now, if student_ID exists, we'll assume the provided details are current.
            // However, we MUST check if the provided email conflicts with another student_ID if it's new.

            if (!empty($email) && $borrower['Student_Email'] !== $email) {
                $stmt_check_email = $conn->prepare("SELECT Student_ID FROM Borrowers WHERE Student_Email = :email AND Student_ID != :student_id");
                $stmt_check_email->bindParam(':email', $email);
                $stmt_check_email->bindParam(':student_id', $student_id);
                $stmt_check_email->execute();
                if ($stmt_check_email->fetch()) {
                    echo json_encode(['status' => 'Error', 'message' => 'The provided email is already associated with another student ID.']);
                    $conn->rollBack();
                    exit();
                }
                // Update email if it's new and doesn't conflict
                $stmt_update_borrower = $conn->prepare("UPDATE Borrowers SET Student_Email = :email, Student_FirstName = :firstname, Student_Surname = :surname, Student_CYS = :cys WHERE Student_ID = :student_id");
                $stmt_update_borrower->bindParam(':email', $email);
                $stmt_update_borrower->bindParam(':firstname', $student_firstname);
                $stmt_update_borrower->bindParam(':surname', $student_lastname);
                $stmt_update_borrower->bindParam(':cys', $student_cys);
                $stmt_update_borrower->bindParam(':student_id', $student_id);
                $stmt_update_borrower->execute();
            } else {
                 // If email is empty or same, just update other student details
                $stmt_update_borrower = $conn->prepare("UPDATE Borrowers SET Student_FirstName = :firstname, Student_Surname = :surname, Student_CYS = :cys WHERE Student_ID = :student_id");
                $stmt_update_borrower->bindParam(':firstname', $student_firstname);
                $stmt_update_borrower->bindParam(':surname', $student_lastname);
                $stmt_update_borrower->bindParam(':cys', $student_cys);
                $stmt_update_borrower->bindParam(':student_id', $student_id);
                $stmt_update_borrower->execute();
            }

        } else {
            // Student_ID does not exist, insert new borrower
            // Check if email already exists for a NEW borrower
            if (!empty($email)) {
                $stmt_check_email = $conn->prepare("SELECT Student_ID FROM Borrowers WHERE Student_Email = :email");
                $stmt_check_email->bindParam(':email', $email);
                $stmt_check_email->execute();
                if ($stmt_check_email->fetch()) {
                    echo json_encode(['status' => 'Error', 'message' => 'The provided email is already registered to another student.']);
                    $conn->rollBack();
                    exit();
                }
            }

            $stmt_insert_borrower = $conn->prepare("INSERT INTO Borrowers (Student_ID, Student_FirstName, Student_Surname, Student_CYS, Student_Email) VALUES (:student_id, :firstname, :surname, :cys, :email)");
            $stmt_insert_borrower->bindParam(':student_id', $student_id);
            $stmt_insert_borrower->bindParam(':firstname', $student_firstname);
            $stmt_insert_borrower->bindParam(':surname', $student_lastname);
            $stmt_insert_borrower->bindParam(':cys', $student_cys);
            $stmt_insert_borrower->bindParam(':email', $email);
            $stmt_insert_borrower->execute();
        }

        // --- START: MODIFIED BOOK AVAILABILITY CHECK ---

        // First, check if the Book_Code exists in Book_Codes table
        $stmt_book_code_exists = $conn->prepare("SELECT Book_ID FROM Book_Codes WHERE Book_Code = :call_number");
        $stmt_book_code_exists->bindParam(':call_number', $call_number);
        $stmt_book_code_exists->execute();
        $book_code_data = $stmt_book_code_exists->fetch(PDO::FETCH_ASSOC);

        if (!$book_code_data) {
            echo json_encode(['status' => 'Error', 'message' => 'The book with Call Number "' . htmlspecialchars($call_number) . '" does not exist in our catalog.']);
            $conn->rollBack();
            exit();
        }

        // If Book_Code exists, then check its availability in the Books table
        $book_id = $book_code_data['Book_ID'];
        $stmt_book_availability = $conn->prepare("SELECT availability FROM Books WHERE Book_ID = :book_id");
        $stmt_book_availability->bindParam(':book_id', $book_id);
        $stmt_book_availability->execute();
        $book_availability_data = $stmt_book_availability->fetch(PDO::FETCH_ASSOC);

        if (!$book_availability_data || !$book_availability_data['availability']) {
            echo json_encode(['status' => 'Error', 'message' => 'The book with Call Number "' . htmlspecialchars($call_number) . '" is currently not available for borrowing.']);
            $conn->rollBack();
            exit();
        }

        // --- END: MODIFIED BOOK AVAILABILITY CHECK ---

        // 4. Record Transaction
        $transaction_type = 'Borrowed'; // Default value
        $stmt_insert_transaction = $conn->prepare("
            INSERT INTO Transactions (Student_ID, Book_Code, Transaction_Type, Transaction_Date, Due_Date, Processed_By)
            VALUES (:student_id, :book_code, :transaction_type, :transaction_date, :due_date, :processed_by)
        ");
        $stmt_insert_transaction->bindParam(':student_id', $student_id);
        $stmt_insert_transaction->bindParam(':book_code', $call_number);
        $stmt_insert_transaction->bindParam(':transaction_type', $transaction_type);
        $stmt_insert_transaction->bindParam(':transaction_date', $date_borrowed);
        $stmt_insert_transaction->bindParam(':due_date', $due_date);
        $stmt_insert_transaction->bindParam(':processed_by', $processed_by);
        $stmt_insert_transaction->execute();

        // 5. Update Book Availability to false (0)
        $stmt_update_book_availability = $conn->prepare("UPDATE Books SET availability = 0 WHERE Book_ID = :book_id");
        $stmt_update_book_availability->bindParam(':book_id', $book_id); // Use the $book_id obtained earlier
        $stmt_update_book_availability->execute();

        // Commit the transaction
        $conn->commit();

        echo json_encode(['status' => 'Success', 'message' => 'Book borrowing transaction recorded successfully!']);

    } catch (PDOException $e) {
        $conn->rollBack(); // Rollback on error
        // Log the error for debugging
        error_log("Borrow transaction error: " . $e->getMessage());
        echo json_encode(['status' => 'Error', 'message' => 'Database error: ' . $e->getMessage()]);
    }
} else {
    echo json_encode(['status' => 'Error', 'message' => 'Invalid request method.']);
}
?>