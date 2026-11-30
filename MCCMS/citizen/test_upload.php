<?php

$uploadDir = "C:/xampp/htdocs/MCCMS/uploads/complaints/";

echo "Folder writable: ";
var_dump(is_writable($uploadDir));

$testFile = $uploadDir . "test.txt";

if (file_put_contents($testFile, "MCCMS upload test") !== false) {
    echo "<br>SUCCESS: PHP can write files!";
    unlink($testFile);
    echo "<br>Test file removed successfully.";
} else {
    echo "<br>ERROR: PHP cannot write files!";
}
?>