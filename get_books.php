<?php
// Enable error reporting to display any errors
error_reporting(E_ALL);
ini_set('display_errors', 1);

include('connection.php'); // Include the database connection file

// Number of records per page
$limit = 20;

// Get the current page, default is 1
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;

// Sanitize the page variable to prevent SQL injection
$page = max(1, $page); // Ensure page is at least 1

// Calculate the starting point (offset)
$offset = ($page - 1) * $limit;

// SQL query to get the books with pagination and required details
$sql = "
    SELECT 
        b.Book_ID, 
        b.Title, 
        b.Author_FirstName, 
        b.Author_Surname, 
        b.Publication_Details, 
        b.availability, 
        bc.Book_Code, 
        b.Book_Image, 
        b.Collection_ID
    FROM Books b
    LEFT JOIN Book_Codes bc ON b.Book_ID = bc.Book_ID
    ORDER BY b.Title ASC
    LIMIT :limit OFFSET :offset
";

// Prepare the statement to prevent SQL injection
$stmt = $conn->prepare($sql);
$stmt->bindParam(':limit', $limit, PDO::PARAM_INT);
$stmt->bindParam(':offset', $offset, PDO::PARAM_INT);

// Execute the query
$stmt->execute();

// Fetch the results as an associative array
$books = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get the total number of books to calculate total pages
$total_books_query = "SELECT COUNT(*) as total FROM Books";
$total_books_result = $conn->query($total_books_query);
$total_books_row = $total_books_result->fetch(PDO::FETCH_ASSOC);
$total_books = $total_books_row['total'];
$total_pages = ceil($total_books / $limit);

// Check if there are books found
if (count($books) > 0) {
    // Iterate through each book and format the output
    foreach ($books as &$book) {
        // Convert the image to base64 if it's not null
        if ($book['Book_Image'] != null) {
            $book['Book_Image'] = base64_encode($book['Book_Image']);
        }

        // Determine literary form based on Collection_ID
        switch ($book['Collection_ID']) {
            case 1:
                $book['Literary_Form'] = 'Fiction';
                break;
            case 2:
                $book['Literary_Form'] = 'Non-Fiction';
                break;
            case 3:
                $book['Literary_Form'] = 'Reference';
                break;
            default:
                $book['Literary_Form'] = 'Unknown';
                break;
        }
    }

    // Return results as JSON
    echo json_encode([
        'status' => 'Success',
        'books' => $books,
        'totalPages' => $total_pages,
        'currentPage' => $page
    ]);
} else {
    echo json_encode([
        'status' => 'Error',
        'message' => 'No books found'
    ]);
}

// Close the connection
$conn = null;
?>
