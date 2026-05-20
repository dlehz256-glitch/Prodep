<?php
session_start();
require_once '../includes/conexion.php';
require_once '../includes/funciones.php';

if (!isset($_SESSION['usuario_id']) || $_SESSION['id_rol'] != 1) {
    header('Location: ../login.php');
    exit();
}

$conexionObj = new Conexion();
$conn = $conexionObj->getConexion();

// Solo SELECT, sin formularios POST
$areas = [];
try {
    $sql = "SELECT * FROM areas_academicas ORDER BY nombre";
    $stmt = $conn->query($sql);
    $areas = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $error = "Error: " . $e->getMessage();
}

$conexionObj->cerrar();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ver Áreas - ProDep</title>
    <link rel="stylesheet" href="../css/estilo.css">
</head>
<body>
    <div class="header">
        <h1>📚 Listado de Áreas</h1>
        <a href="dashboard.php">← Volver</a>
    </div>
    
    <div class="container">
        <h2>Áreas Académicas Registradas</h2>
        
        <table>
            <thead>
                <tr><th>ID</th><th>Nombre</th></tr>
            </thead>
            <tbody>
                <?php foreach ($areas as $area): ?>
                <tr>
                    <td>#<?php echo $area['id_area_academica']; ?></td>
                    <td><?php echo htmlspecialchars($area['nombre']); ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        
        <p style="margin-top: 20px;">
            <a href="areas.php">⚙️ Ir a Gestión Completa</a>
        </p>
    </div>
</body>
</html>