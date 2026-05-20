<?php
session_start();
require_once '../includes/conexion.php';
require_once '../includes/funciones.php';

// Verificar admin
if (!isset($_SESSION['usuario_id']) || $_SESSION['id_rol'] != 1) {
    header('Location: ../login.php');
    exit();
}

$id = $_GET['id'] ?? 0;

if ($id) {
    $conexionObj = new Conexion();
    $conn = $conexionObj->getConexion();
    
    try {
        // Verificar si hay docentes usando esta área
        $sql_check = "SELECT COUNT(*) as total FROM docentes WHERE id_area_academica = ?";
        $stmt_check = $conn->prepare($sql_check);
        $stmt_check->execute([$id]);
        $result = $stmt_check->fetch(PDO::FETCH_ASSOC);
        
        if ($result['total'] > 0) {
            $_SESSION['mensaje'] = "❌ No se puede eliminar: Hay docentes asignados a esta área";
            $_SESSION['tipo_mensaje'] = "error";
        } else {
            $sql = "DELETE FROM areas_academicas WHERE id_area_academica = ?";
            $stmt = $conn->prepare($sql);
            $stmt->execute([$id]);
            
            $_SESSION['mensaje'] = "✅ Área eliminada correctamente";
            $_SESSION['tipo_mensaje'] = "success";
        }
    } catch (PDOException $e) {
        $_SESSION['mensaje'] = "❌ Error: " . $e->getMessage();
        $_SESSION['tipo_mensaje'] = "error";
    }
    
    $conexionObj->cerrar();
}

header('Location: areas.php');
exit();
?>