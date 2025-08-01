<?php
// search_books.php
require_once 'connection.php'; // Include your database connection

header('Content-Type: application/json');

$response = ['status' => 'Error', 'message' => 'An unknown error occurred.'];

try {
    $booksPerPage = 20; // Number of books to display per page

    // Get current page from GET request, default to 1
    $page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
    if ($page < 1) {
        $page = 1;
    }
    $offset = ($page - 1) * $booksPerPage;

    // Get search query from GET request
    $searchQuery = isset($_GET['query']) ? trim($_GET['query']) : '';

    // Get filter parameters from GET request
    $availability = isset($_GET['availability']) ? $_GET['availability'] : null;
    $collection_id = isset($_GET['collection_id']) ? (int)$_GET['collection_id'] : null;
    $location_id = isset($_GET['location_id']) ? (int)$_GET['location_id'] : null;

    // Base SQL query
    $sql = "SELECT
                B.Book_ID,
                B.Title,
                B.Book_Image,
                B.Author_FirstName,
                B.Author_Surname,
                B.Publication_Details,
                B.availability,
                BC.Collection_Name,
                GROUP_CONCAT(CO.Book_Code ORDER BY CO.Book_Code ASC) AS Book_Code
            FROM
                Books B
            LEFT JOIN
                Book_collections BC ON B.Collection_ID = BC.Collection_ID
            LEFT JOIN
                Book_Codes CO ON B.Book_ID = CO.Book_ID
            WHERE 1=1"; // Start with a true condition to easily append AND clauses

    $params = [];

    // Add search conditions if a query is provided
    if (!empty($searchQuery)) {
        // Use LIKE for partial matching
        $sql .= " AND (B.Title LIKE :searchTitle OR B.Author_FirstName LIKE :searchAuthorFirstName OR B.Author_Surname LIKE :searchAuthorSurname OR CO.Book_Code LIKE :searchBookCode)";
        $params[':searchTitle'] = '%' . $searchQuery . '%';
        $params[':searchAuthorFirstName'] = '%' . $searchQuery . '%';
        $params[':searchAuthorSurname'] = '%' . $searchQuery . '%';
        $params[':searchBookCode'] = '%' . $searchQuery . '%';
    }

    // Add filter conditions
    if ($availability !== null && ($availability === '1' || $availability === '0')) {
        $sql .= " AND B.availability = :availability";
        $params[':availability'] = (int)$availability;
    }
    if ($collection_id !== null) {
        $sql .= " AND B.Collection_ID = :collection_id";
        $params[':collection_id'] = $collection_id;
    }
    if ($location_id !== null) {
        $sql .= " AND B.Location_ID = :location_id";
        $params[':location_id'] = $location_id;
    }

    $sql .= " GROUP BY B.Book_ID"; // Group by Book_ID to handle multiple Book_Codes
    $sql .= " ORDER BY B.Title ASC"; // Order alphabetically by Title

    // Query for total number of results (for pagination)
    $countSql = "SELECT COUNT(DISTINCT B.Book_ID) FROM Books B
                 LEFT JOIN Book_collections BC ON B.Collection_ID = BC.Collection_ID
                 LEFT JOIN Book_Codes CO ON B.Book_ID = CO.Book_ID
                 WHERE 1=1";

    if (!empty($searchQuery)) {
        $countSql .= " AND (B.Title LIKE :searchTitle OR B.Author_FirstName LIKE :searchAuthorFirstName OR B.Author_Surname LIKE :searchAuthorSurname OR CO.Book_Code LIKE :searchBookCode)";
    }
    if ($availability !== null && ($availability === '1' || $availability === '0')) {
        $countSql .= " AND B.availability = :availability";
    }
    if ($collection_id !== null) {
        $countSql .= " AND B.Collection_ID = :collection_id";
    }
    if ($location_id !== null) {
        $countSql .= " AND B.Location_ID = :location_id";
    }


    $stmtCount = $conn->prepare($countSql);
    foreach ($params as $key => $val) {
        $stmtCount->bindValue($key, $val);
    }
    $stmtCount->execute();
    $totalBooks = $stmtCount->fetchColumn();
    $totalPages = ceil($totalBooks / $booksPerPage);

    // Add LIMIT and OFFSET for pagination
    $sql .= " LIMIT :limit OFFSET :offset";

    $stmt = $conn->prepare($sql);

    // Bind parameters
    foreach ($params as $key => $val) {
        $stmt->bindValue($key, $val);
    }
    $stmt->bindValue(':limit', $booksPerPage, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);

    $stmt->execute();
    $books = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Encode image BLOB to base64 for display in HTML
    foreach ($books as &$book) {
        if ($book['Book_Image']) {
            $book['Book_Image'] = base64_encode($book['Book_Image']);
        } else {
            // Provide a placeholder or default image if no image exists
            $book['Book_Image'] = '';
        }
    }

    $response = [
        'status' => 'Success',
        'books' => $books,
        'currentPage' => $page,
        'totalPages' => $totalPages,
        'totalResults' => $totalBooks
    ];

} catch (PDOException $e) {
    $response = ['status' => 'Error', 'message' => 'Database error: ' . $e->getMessage()];
} catch (Exception $e) {
    $response = ['status' => 'Error', 'message' => 'Server error: ' . $e->getMessage()];
}

echo json_encode($response);
?>