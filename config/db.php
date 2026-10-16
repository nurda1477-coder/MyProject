<?php

$host = "localhost";
$dbUser = "root";
$password = "";
$database = "splitbill";

$conn = new mysqli($host, $dbUser, $password, $database);

if ($conn->connect_error) {
    http_response_code(500);
    die("Ошибка подключения к базе данных: " . htmlspecialchars($conn->connect_error, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8"));
}

$conn->set_charset("utf8mb4");
