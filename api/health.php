<?php
// Check if the 'name' parameter is present in the URL
if (isset($_GET['name'])) {
    // Sanitize and output the greeting
    $name = htmlspecialchars($_GET['name']);
    echo "Hello, " . $name . "!";
} else {
    echo "Hello, Guest!";
}
?>
