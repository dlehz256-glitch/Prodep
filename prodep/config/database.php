<?php
// config/database.php

class Database {
    private $host = "localhost";
    private $db_name = "prodep_bd";  // ← ¡CORREGIDO! Nombre correcto según tu diseño
    private $username = "root";
    private $password = "";
    public $conn;

    public function getConnection() {
        $this->conn = null;
        try {
            $this->conn = new PDO(
                "mysql:host=" . $this->host . ";dbname=" . $this->db_name,
                $this->username,
                $this->password,
                array(PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8")  // ← UTF-8 forzado
            );
            $this->conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        } catch(PDOException $exception) {
            die("Error de conexión: " . $exception->getMessage());  // ← Usar die() para parar
        }
        return $this->conn;
    }
}
?>