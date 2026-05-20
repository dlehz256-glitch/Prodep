<?php
// index.php - Página principal (RAÍZ DEL PROYECTO)
session_start();

// Si ya está logueado, ir al dashboard según su rol
if (isset($_SESSION['usuario_id'])) {
    switch ($_SESSION['id_rol']) {
        case 1: // Admin
            header('Location: admin/dashboard.php');
            break;
        case 2: // Docente
            // CORRECCIÓN: Redirigir a docente/index.php (que es el dashboard del docente)
            header('Location: docente/index.php');
            break;
        default:
            header('Location: login.php');
    }
    exit();
} else {
    // Si no está logueado, ir al login
    header('Location: login.php');
    exit();
}
?>