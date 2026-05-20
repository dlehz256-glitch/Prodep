<?php
// models/Docente.php

class Docente {
    private $conn;
    private $table_name = "docentes";

    public $id_num_tarjeta;
    public $nombre;
    public $ap_paterno;
    public $ap_materno;
    public $correo;
    public $telefono;
    public $fecha_registro;
    public $id_area_academica;
    public $id_usuario;

    public function __construct($db) {
        $this->conn = $db;
    }

    // Crear un nuevo docente
    public function create() {
        $query = "INSERT INTO " . $this->table_name . " 
                  (id_num_tarjeta, nombre, ap_paterno, ap_materno, correo, telefono, fecha_registro, id_area_academica, id_usuario) 
                  VALUES 
                  (:id_num_tarjeta, :nombre, :ap_paterno, :ap_materno, :correo, :telefono, :fecha_registro, :id_area_academica, :id_usuario)";

        $stmt = $this->conn->prepare($query);

        // Vincular parámetros (sin htmlspecialchars aquí, eso se hace en la vista)
        $stmt->bindParam(":id_num_tarjeta", $this->id_num_tarjeta);
        $stmt->bindParam(":nombre", $this->nombre);
        $stmt->bindParam(":ap_paterno", $this->ap_paterno);
        $stmt->bindParam(":ap_materno", $this->ap_materno);
        $stmt->bindParam(":correo", $this->correo);
        $stmt->bindParam(":telefono", $this->telefono);
        $stmt->bindParam(":fecha_registro", $this->fecha_registro);
        $stmt->bindParam(":id_area_academica", $this->id_area_academica);
        $stmt->bindParam(":id_usuario", $this->id_usuario);

        return $stmt->execute();
    }

    // Leer todos los docentes
    public function read() {
        $query = "SELECT * FROM " . $this->table_name . " ORDER BY fecha_registro DESC";
        $stmt = $this->conn->prepare($query);
        $stmt->execute();
        return $stmt;
    }

    // Actualizar un docente
    public function update() {
        $query = "UPDATE " . $this->table_name . " 
                  SET 
                    nombre = :nombre,
                    ap_paterno = :ap_paterno,
                    ap_materno = :ap_materno,
                    correo = :correo,
                    telefono = :telefono,
                    id_area_academica = :id_area_academica,
                    id_usuario = :id_usuario
                  WHERE id_num_tarjeta = :id_num_tarjeta";

        $stmt = $this->conn->prepare($query);

        $stmt->bindParam(":nombre", $this->nombre);
        $stmt->bindParam(":ap_paterno", $this->ap_paterno);
        $stmt->bindParam(":ap_materno", $this->ap_materno);
        $stmt->bindParam(":correo", $this->correo);
        $stmt->bindParam(":telefono", $this->telefono);
        $stmt->bindParam(":id_area_academica", $this->id_area_academica);
        $stmt->bindParam(":id_usuario", $this->id_usuario);
        $stmt->bindParam(":id_num_tarjeta", $this->id_num_tarjeta);

        return $stmt->execute();
    }

    // Eliminar un docente
    public function delete() {
        $query = "DELETE FROM " . $this->table_name . " WHERE id_num_tarjeta = :id_num_tarjeta";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(":id_num_tarjeta", $this->id_num_tarjeta);
        return $stmt->execute();
    }
}
?>