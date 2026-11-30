
<?php

error_reporting(E_ALL);
ini_set("display_errors", 1);

$image = __DIR__ . "/../uploads/complaints/9dbe95603993e413b6ccbf66a138cf2b.png";

echo "<h2>MCCMS Image Test</h2>";

echo "<p>Image location:</p>";
echo "<p>" . htmlspecialchars($image) . "</p>";

if (file_exists($image)) {

    echo "<h3 style='color:green;'>SUCCESS: Image file exists!</h3>";

    if (is_readable($image)) {

        echo "<p>Image is readable.</p>";

        echo "<h3>Complaint Image:</h3>";

        echo '<img src="/MCCMS/uploads/complaints/9dbe95603993e413b6ccbf66a138cf2b.png" 
        style="width:400px; max-width:100%; border:2px solid green;">';

    } else {

        echo "<h3 style='color:red;'>Image is not readable.</h3>";
    }

} else {

    echo "<h3 style='color:red;'>ERROR: Image file not found!</h3>";
}

?>
