<?php
require_once 'connection.php'; // Your database connection file

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Get data from the form
    $bookId = $_POST['bookId'] ?? null;
    $title = $_POST['title'] ?? null;
    $authorFirstName = $_POST['authorFirstName'] ?? null;
    $authorSurname = $_POST['authorSurname'] ?? null;
    $yearOfPublication = $_POST['yearOfPublication'] ?? null;
    $publicationDetails = $_POST['publicationDetails'] ?? null;
    $bookDescription = $_POST['bookDescription'] ?? null;
    $isbn = $_POST['isbn'] ?? null;
    // Removed $genre as it's redundant with $collectionName now
    $bookSummary = $_POST['bookSummary'] ?? null;
    $locationCode = $_POST['locationCode'] ?? null; // This is Location_Code
    $collectionName = $_POST['collectionName'] ?? null; // This is Collection_Name, now the sole source
    $callNumber = $_POST['callNumber'] ?? null;
    $availability = isset($_POST['availability']) ? (int)$_POST['availability'] : 0; // 0 or 1

    // Validate essential data - removed $genre from validation list
    if (empty($bookId) || empty($title) || empty($authorFirstName) || empty($authorSurname) || empty($isbn) || empty($yearOfPublication) || empty($publicationDetails) || empty($bookDescription) || empty($bookSummary) || empty($locationCode) || empty($collectionName) || empty($callNumber)) {
        echo json_encode(['status' => 'error', 'message' => 'Missing required fields.']);
        exit();
    }

    // Initialize variables for image path
    $bookImagePath = null;
    $newImageUploaded = false;

    // Handle book cover image upload
    if (isset($_FILES['book_image']) && $_FILES['book_image']['error'] === UPLOAD_ERR_OK) {
        $newImageUploaded = true;
        $fileTmpPath = $_FILES['book_image']['tmp_name'];
        $fileName = $_FILES['book_image']['name'];
        $fileSize = $_FILES['book_image']['size'];
        $fileType = $_FILES['book_image']['type'];
        $fileNameCmps = explode(".", $fileName);
        $fileExtension = strtolower(end($fileNameCmps));

        $allowedfileExtensions = ['jpg', 'gif', 'png', 'jpeg'];
        if (in_array($fileExtension, $allowedfileExtensions)) {
            $uploadFileDir = 'assets/img/book_covers/'; // Make sure this directory exists and is writable
            $newFileName = md5(time() . $fileName) . '.' . $fileExtension;
            $destPath = $uploadFileDir . $newFileName;

            if(move_uploaded_file($fileTmpPath, $destPath)) {
                $bookImagePath = $destPath;
            } else {
                echo json_encode(['status' => 'error', 'message' => 'Failed to move uploaded file. Check directory permissions.']);
                exit();
            }
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Invalid image file type. Allowed types: jpg, gif, png, jpeg.']);
            exit();
        }
    }

    try {
        // Start a transaction
        $conn->beginTransaction();

        // Get Collection_ID using $collectionName
        $stmtCollection = $conn->prepare("SELECT Collection_ID FROM Book_collections WHERE Collection_Name = :collection_name");
        $stmtCollection->bindParam(':collection_name', $collectionName, PDO::PARAM_STR);
        $stmtCollection->execute();
        $collectionId = $stmtCollection->fetchColumn();

        if (!$collectionId) {
            echo json_encode(['status' => 'error', 'message' => 'Invalid Collection Name.']);
            $conn->rollBack();
            exit();
        }

        // Get Location_ID
        $stmtLocation = $conn->prepare("SELECT Location_ID FROM Book_locations WHERE Location_Code = :location_code");
        $stmtLocation->bindParam(':location_code', $locationCode, PDO::PARAM_STR);
        $stmtLocation->execute();
        $locationId = $stmtLocation->fetchColumn();

        if (!$locationId) {
            echo json_encode(['status' => 'error', 'message' => 'Invalid Location Code.']);
            $conn->rollBack();
            exit();
        }

        // Prepare SQL for updating the Books table
        $sql = "UPDATE Books SET 
                    Title = :title, 
                    Author_FirstName = :author_firstname, 
                    Author_Surname = :author_surname, 
                    Year_of_Publication = :year_of_publication,
                    Publication_Details = :publication_details, 
                    Book_Description = :book_description, 
                    ISBN = :isbn, 
                    Book_Summary = :book_summary, 
                    availability = :availability, 
                    Location_ID = :location_id, 
                    Collection_ID = :collection_id"; // Uses collection_id from $collectionName
        
        if ($newImageUploaded && $bookImagePath) {
            $sql .= ", Book_Image = :book_image_path";
        }
        $sql .= " WHERE Book_ID = :book_id";

        $stmt = $conn->prepare($sql);

        // Bind parameters for Books table update
        $stmt->bindParam(':title', $title, PDO::PARAM_STR);
        $stmt->bindParam(':author_firstname', $authorFirstName, PDO::PARAM_STR);
        $stmt->bindParam(':author_surname', $authorSurname, PDO::PARAM_STR);
        $stmt->bindParam(':year_of_publication', $yearOfPublication, PDO::PARAM_INT);
        $stmt->bindParam(':publication_details', $publicationDetails, PDO::PARAM_STR);
        $stmt->bindParam(':book_description', $bookDescription, PDO::PARAM_STR);
        $stmt->bindParam(':isbn', $isbn, PDO::PARAM_STR);
        $stmt->bindParam(':book_summary', $bookSummary, PDO::PARAM_STR);
        $stmt->bindParam(':availability', $availability, PDO::PARAM_BOOL); 
        $stmt->bindParam(':location_id', $locationId, PDO::PARAM_INT);
        $stmt->bindParam(':collection_id', $collectionId, PDO::PARAM_INT); // This is correct, uses the fetched ID
        $stmt->bindParam(':book_id', $bookId, PDO::PARAM_INT);
        
        if ($newImageUploaded && $bookImagePath) {
            $stmt->bindParam(':book_image_path', $bookImagePath, PDO::PARAM_STR); 
        }

        $stmt->execute();

        // Update or Insert into Book_Codes table (for call number)
        // Check if a record already exists for this Book_ID in Book_Codes
        $stmtCheckCode = $conn->prepare("SELECT COUNT(*) FROM Book_Codes WHERE Book_ID = :book_id");
        $stmtCheckCode->bindParam(':book_id', $bookId, PDO::PARAM_INT);
        $stmtCheckCode->execute();
        $codeExists = $stmtCheckCode->fetchColumn();

        if ($codeExists > 0) {
            // Update existing Book_Code
            $stmtUpdateCode = $conn->prepare("UPDATE Book_Codes SET Book_Code = :book_code WHERE Book_ID = :book_id");
            $stmtUpdateCode->bindParam(':book_code', $callNumber, PDO::PARAM_STR);
            $stmtUpdateCode->bindParam(':book_id', $bookId, PDO::PARAM_INT);
            $stmtUpdateCode->execute();
        } else {
            // Insert new Book_Code if it doesn't exist (this case should ideally not happen if every book has a code)
            $stmtInsertCode = $conn->prepare("INSERT INTO Book_Codes (Book_ID, Book_Code) VALUES (:book_id, :book_code)");
            $stmtInsertCode->bindParam(':book_id', $bookId, PDO::PARAM_INT);
            $stmtInsertCode->bindParam(':book_code', $callNumber, PDO::PARAM_STR);
            $stmtInsertCode->execute();
        }

        $conn->commit(); // Commit the transaction

        echo json_encode(['status' => 'success', 'message' => 'Book details updated successfully!', 'image_path' => $bookImagePath]);

    } catch (PDOException $e) {
        $conn->rollBack(); // Rollback on error
        echo json_encode(['status' => 'error', 'message' => 'Database update failed: ' . $e->getMessage()]);
    } catch (Exception $e) {
        $conn->rollBack(); // Rollback on any other error
        echo json_encode(['status' => 'error', 'message' => 'An unexpected error occurred: ' . $e->getMessage()]);
    }

} else {
    echo json_encode(['status' => 'error', 'message' => 'Invalid request method.']);
}
?>