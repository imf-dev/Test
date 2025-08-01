<?php
include 'connection.php'; // Include your database connection

header('Content-Type: application/json');

if (isset($_GET['student_id'])) {
    $student_id = trim($_GET['student_id']);

    try {
        $stmt = $conn->prepare("SELECT Student_FirstName, Student_Surname, Student_CYS, Student_Email FROM Borrowers WHERE Student_ID = :student_id");
        $stmt->bindParam(':student_id', $student_id);
        $stmt->execute();
        $student_data = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($student_data) {
            echo json_encode([
                'status' => 'Success',
                'firstname' => $student_data['Student_FirstName'],
                'lastname' => $student_data['Student_Surname'],
                'cys' => $student_data['Student_CYS'],
                'email' => $student_data['Student_Email']
            ]);
        } else {
            echo json_encode(['status' => 'Error', 'message' => 'Student ID not found.']);
        }
    } catch (PDOException $e) {
        error_log("Error fetching student details: " . $e->getMessage());
        echo json_encode(['status' => 'Error', 'message' => 'Database error.']);
    }
} else {
    echo json_encode(['status' => 'Error', 'message' => 'Student ID not provided.']);
}
?>
