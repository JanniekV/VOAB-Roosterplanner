<?php
//Maakt verbinding met de database

$host = "localhost";
$dbname = "rooster_maker";
$username = "root";
$password = "root";

$conn = new mysqli(
    $host,
    $username,
    $password,
    $dbname
);

if ($conn->connect_error) {
    die("Verbinding mislukt: " . $conn->connect_error);
}

$conn->set_charset("utf8mb4");

// echo "Database verbonden!";
?>