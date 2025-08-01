<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

include('connection.php'); 

$limit = 20;

$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$page = max(1, $page); 

$offset = ($page - 1) * $limit;

$availability = isset($_GET['availability']) ? $_GET['availability'] : null;
$collection_id = isset($_GET['collection_id']) ? (int)$_GET['collection_id'] : null;
$location_id = isset($_GET['location_id']) ? (int)$_GET['location_id'] : null;

$sql = "
    SELECT
        b.Book_ID,
        b.Title,
        b.Author_FirstName,
        b.Author_Surname,
        b.Publication_Details,
        b.availability,
        bcodes.Book_Code,
        b.Book_Image,
        bcoll.Collection_Name,
        bl.Location_Name
    FROM Books b
    LEFT JOIN Book_Codes bcodes ON b.Book_ID = bcodes.Book_ID
    LEFT JOIN Book_collections bcoll ON b.Collection_ID = bcoll.Collection_ID
    LEFT JOIN Book_locations bl ON b.Location_ID = bl.Location_ID
";

$whereClauses = [];
$params = [];

if ($availability !== null && ($availability === '1' || $availability === '0')) {
    $whereClauses[] = "b.availability = :availability";
    $params[':availability'] = (int)$availability;
}
if ($collection_id !== null) {
    $whereClauses[] = "b.Collection_ID = :collection_id";
    $params[':collection_id'] = $collection_id;
}
if ($location_id !== null) {
    $whereClauses[] = "b.Location_ID = :location_id";
    $params[':location_id'] = $location_id;
}

if (!empty($whereClauses)) {
    $sql .= " WHERE " . implode(" AND ", $whereClauses);
}

$sql .= " ORDER BY b.Title ASC";

$sql .= " LIMIT :limit OFFSET :offset";

$stmt = $conn->prepare($sql);

$stmt->bindParam(':limit', $limit, PDO::PARAM_INT);
$stmt->bindParam(':offset', $offset, PDO::PARAM_INT);
foreach ($params as $key => $value) {
    $stmt->bindValue($key, $value);
}

$stmt->execute();

$books = $stmt->fetchAll(PDO::FETCH_ASSOC);

$total_books_sql = "SELECT COUNT(*) as total FROM Books b";
if (!empty($whereClauses)) {
    $total_books_sql .= " WHERE " . implode(" AND ", $whereClauses);
}

$total_books_stmt = $conn->prepare($total_books_sql);
foreach ($params as $key => $value) {
    $total_books_stmt->bindValue($key, $value);
}
$total_books_stmt->execute();
$total_books_row = $total_books_stmt->fetch(PDO::FETCH_ASSOC);
$total_books = $total_books_row['total'];
$total_pages = ceil($total_books / $limit);

// Process book images
foreach ($books as &$book) {
    if ($book['Book_Image'] != null) {
        $book['Book_Image'] = base64_encode($book['Book_Image']);
    }
}

echo json_encode([
    'status' => 'Success',
    'books' => $books,
    'totalPages' => $total_pages,
    'currentPage' => $page,
    'totalBooks' => $total_books 
]);

$conn = null;
?>