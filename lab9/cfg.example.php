<?php
$host = 'localhost';
$port = 3306;
$database = 'moja_strona_lab9';
$username = 'UZUPELNIJ_UZYTKOWNIKA';
$password = 'UZUPELNIJ_HASLO';

$dsn = "mysql:host=$host;port=$port;dbname=$database;charset=utf8mb4";

$pdo = new PDO($dsn, $username, $password, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
]);