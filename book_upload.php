<?php
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, GET, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization"); 

require_once 'connection.php'; 

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $conn->beginTransaction(); 

    try {
        $bookTitle = $_POST['bookTitle'] ?? '';
        $authorFirstName = $_POST['authorFirstName'] ?? '';
        $authorSurname = $_POST['authorSurname'] ?? '';
        $isbn = $_POST['isbn'] ?? '';
        $yearOfPublication = $_POST['yearOfPublication'] ?? '';
        $publicationDetails = $_POST['publicationDetails'] ?? '';
        $bookPhysicalDescription = $_POST['bookDescription'] ?? ''; 
        $bookSummary = $_POST['description'] ?? ''; 
        $collectionCode = $_POST['Collection_Code'] ?? '';
        $locationCode = $_POST['Location_Code'] ?? '';
        $callNumber = $_POST['callNumber'] ?? '';
        $bookCoverFile = $_FILES['bookCover'] ?? null; 

        // Basic validation
        if (empty($bookTitle) || empty($authorFirstName) || empty($authorSurname) || empty($isbn) ||
            empty($yearOfPublication) || empty($publicationDetails) || empty($bookPhysicalDescription) ||
            empty($bookSummary) || empty($collectionCode) || empty($locationCode) || empty($callNumber) || !$bookCoverFile) {
            throw new Exception("All required fields must be filled.");
        }

        $bookImageBlob = null;
        if ($bookCoverFile && $bookCoverFile['error'] === UPLOAD_ERR_OK) {
            $allowedMimeTypes = ['image/jpeg', 'image/png', 'image/gif'];
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mimeType = $finfo->file($bookCoverFile['tmp_name']);

            if (!in_array($mimeType, $allowedMimeTypes)) {
                throw new Exception("Invalid file type. Only JPEG, PNG, GIF images are allowed.");
            }

            $bookImageBlob = file_get_contents($bookCoverFile['tmp_name']);
            if ($bookImageBlob === false) {
                throw new Exception("Failed to read uploaded image file.");
            }
        } else if ($bookCoverFile['error'] !== UPLOAD_ERR_NO_FILE) {
            throw new Exception("Error uploading book cover: " . $bookCoverFile['error']);
        }

        $stmt = $conn->prepare("SELECT Collection_ID FROM Book_collections WHERE Collection_Name = :collectionName");
        $stmt->bindParam(':collectionName', $collectionCode); 
        $stmt->execute();
        $collectionResult = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$collectionResult) {
            throw new Exception("Invalid Collection selected.");
        }
        $collectionId = $collectionResult['Collection_ID'];

        $stmt = $conn->prepare("SELECT Location_ID FROM Book_locations WHERE Location_Code = :locationCode");
        $stmt->bindParam(':locationCode', $locationCode);
        $stmt->execute();
        $locationResult = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$locationResult) {
            throw new Exception("Invalid Location selected.");
        }
        $locationId = $locationResult['Location_ID'];

        $sql = "INSERT INTO Books (ISBN, Title, Book_Image, Author_FirstName, Author_Surname, Year_of_Publication, Publication_Details, Book_Description, Book_Summary, availability, Location_ID, Collection_ID)
                VALUES (:isbn, :title, :bookImage, :authorFirstName, :authorSurname, :yearOfPublication, :publicationDetails, :bookPhysicalDescription, :bookSummary, :availability, :locationId, :collectionId)";
        $stmt = $conn->prepare($sql);

        $stmt->bindParam(':isbn', $isbn);
        $stmt->bindParam(':title', $bookTitle);
        $stmt->bindParam(':bookImage', $bookImageBlob, PDO::PARAM_LOB); 
        $stmt->bindParam(':authorFirstName', $authorFirstName);
        $stmt->bindParam(':authorSurname', $authorSurname);
        $stmt->bindParam(':yearOfPublication', $yearOfPublication, PDO::PARAM_INT);
        $stmt->bindParam(':publicationDetails', $publicationDetails);
        $stmt->bindParam(':bookPhysicalDescription', $bookPhysicalDescription);
        $stmt->bindParam(':bookSummary', $bookSummary);
        $availability = true; // New books are usually available by default
        $stmt->bindParam(':availability', $availability, PDO::PARAM_BOOL);
        $stmt->bindParam(':locationId', $locationId, PDO::PARAM_INT);
        $stmt->bindParam(':collectionId', $collectionId, PDO::PARAM_INT);

        $stmt->execute();

        $bookId = $conn->lastInsertId();

        $sql = "INSERT INTO Book_Codes (Book_ID, Book_Code) VALUES (:bookId, :bookCode)";
        $stmt = $conn->prepare($sql);
        $stmt->bindParam(':bookId', $bookId, PDO::PARAM_INT);
        $stmt->bindParam(':bookCode', $callNumber);
        $stmt->execute();

        $conn->commit();
        echo json_encode(['success' => true, 'message' => 'Book uploaded successfully!']);

    } catch (Exception $e) {
        $conn->rollBack();
        error_log("Book upload error: " . $e->getMessage() . " - Trace: " . $e->getTraceAsString());
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Invalid request method.']);
}
?>