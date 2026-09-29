<?php
//Maakt verbinding met de database

//Hosting op de live
$host = "database-5021531485.webspace-host.com";
$dbname = "dbs16173638";
$username = "dbu1223801";
$password = "Roosterplanner9571!";

//hosting local
// $host = "localhost";
// $dbname = "rooster_maker";
// $username = "root";
// $password = "root";

   try {
       $conn = new mysqli($host, $username, $password, $dbname);
       $conn->set_charset("utf8mb4");
   } catch (mysqli_sql_exception $e) {
       error_log("DB-verbinding mislukt: " . $e->getMessage());
       die("Verbinding met de database mislukt.");
   }
// echo "Database verbonden!";
?>