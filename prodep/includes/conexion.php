<?php
// includes/conexion.php
class Conexion {
    private $host = "localhost";
    private $dbname = "prodep_bd";
    private $username = "root";
    private $password = "";
    private $conn;
    
    public function getConexion() {
        try {
            $this->conn = new PDO(
                "mysql:host={$this->host};dbname={$this->dbname};charset=utf8",
                $this->username,
                $this->password
            );
            $this->conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            return $this->conn;
        } catch (PDOException $e) {
            die("Error de conexión: " . $e->getMessage());
        }
    }
    
    public function cerrar() {
        $this->conn = null;
    }
}
?>