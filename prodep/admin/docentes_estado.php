<?php
// admin/docentes_estado.php
session_start();

// Verificar sesión y rol admin
if (!isset($_SESSION['usuario_id'])) {
    header("Location: ../login.php");
    exit();
}

if ($_SESSION['id_rol'] != 1) {
    header("Location: ../index.php");
    exit();
}

// Conexión a BD
try {
    $pdo = new PDO("mysql:host=localhost;dbname=prodep_bd;charset=utf8mb4", "root", "");
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch(PDOException $e) {
    die("Error de conexión: " . $e->getMessage());
}

$estado = $_GET['estado'] ?? '';

// Validar estado
$estados_validos = ['vigente', 'no vigente', 'en evaluacion', 'pendiente de renovacion', 'rechazado'];
if (!in_array($estado, $estados_validos)) {
    header("Location: dashboard.php");
    exit();
}

// Obtener docentes con este estado
$sql = "SELECT d.*, a.nombre as area_nombre, 
               pd.fecha_inicio, pd.fecha_fin,
               ep.nombre as estado_nombre
        FROM docentes d
        LEFT JOIN areas_academicas a ON d.id_area_academica = a.id_area_academica
        LEFT JOIN perfiles_deseables pd ON d.id_num_tarjeta = pd.id_num_tarjeta
        LEFT JOIN estados_perfiles ep ON pd.id_estados_perfiles = ep.id_estados_perfiles
        WHERE ep.nombre = ?
        ORDER BY d.ap_paterno, d.nombre";

$stmt = $pdo->prepare($sql);
$stmt->execute([$estado]);
$docentes = $stmt->fetchAll(PDO::FETCH_ASSOC);

$color_class = match($estado) {
    'vigente' => 'success',
    'en evaluacion' => 'warning',
    'pendiente de renovacion' => 'info',
    'no vigente' => 'secondary',
    'rechazado' => 'danger',
    default => 'primary'
};
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Docentes por Estado - ProDep</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
    body {
        background-color: #f8f9fa;
        font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
    }
    .header-bg {
        background: linear-gradient(135deg, #1a237e, #3949ab);
        color: white;
        padding: 30px 0;
        margin-bottom: 30px;
    }
    .estado-icon {
        font-size: 2.5rem;
        margin-bottom: 10px;
    }
    .table th {
        background-color: #f1f5f9;
    }
    </style>
</head>
<body>
    <!-- Sidebar similar al dashboard -->
    <div class="container-fluid">
        <div class="row">
            <!-- Sidebar (igual que dashboard) -->
            <div class="col-md-3 col-lg-2 px-0 d-none d-md-block" style="background: linear-gradient(180deg, #1a237e 0%, #3949ab 100%); min-height: 100vh;">
                <div class="sidebar-logo text-center py-4">
                    <h4 class="text-white"><i class="fas fa-graduation-cap"></i> PRODEP</h4>
                    <small class="text-white-50">Administración</small>
                </div>
                
                <nav class="nav flex-column px-3">
                    <a href="dashboard.php" class="nav-link text-white mb-2">
                        <i class="fas fa-tachometer-alt me-2"></i> Dashboard
                    </a>
                    <a href="docentes.php" class="nav-link text-white mb-2">
                        <i class="fas fa-chalkboard-teacher me-2"></i> Docentes
                    </a>
                    <a href="estados_perfil.php" class="nav-link text-white mb-2">
                        <i class="fas fa-chart-line me-2"></i> Estados Prodep
                    </a>
                    <a href="convocatorias.php" class="nav-link text-white mb-2">
                        <i class="fas fa-bullhorn me-2"></i> Convocatorias
                    </a>
                    <div class="mt-4 pt-3 border-top border-white">
                        <a href="../logout.php" class="nav-link text-warning">
                            <i class="fas fa-sign-out-alt me-2"></i> Cerrar Sesión
                        </a>
                    </div>
                </nav>
            </div>
            
            <!-- Contenido principal -->
            <div class="col-md-9 col-lg-10 px-4 py-4">
                <!-- Header -->
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <div>
                        <h2 class="mb-1">
                            <i class="fas fa-filter text-<?php echo $color_class; ?>"></i> 
                            Docentes con estado: 
                            <span class="badge bg-<?php echo $color_class; ?>"><?php echo htmlspecialchars($estado); ?></span>
                        </h2>
                        <p class="text-muted mb-0">
                            <i class="fas fa-info-circle"></i> 
                            Lista completa de docentes con este estado de perfil Prodep
                        </p>
                    </div>
                    <div>
                        <a href="dashboard.php" class="btn btn-outline-secondary">
                            <i class="fas fa-arrow-left"></i> Volver al Dashboard
                        </a>
                    </div>
                </div>
                
                <!-- Estadísticas -->
                <div class="row mb-4">
                    <div class="col-md-4">
                        <div class="card bg-light">
                            <div class="card-body text-center">
                                <h3 class="text-<?php echo $color_class; ?> mb-0"><?php echo count($docentes); ?></h3>
                                <p class="text-muted mb-0">Total de docentes</p>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="card bg-light">
                            <div class="card-body text-center">
                                <h3 class="text-<?php echo $color_class; ?> mb-0">
                                    <?php 
                                    $convocatorias = $pdo->query("SELECT COUNT(*) FROM convocatorias WHERE fecha_fin >= CURDATE()")->fetchColumn();
                                    echo $convocatorias;
                                    ?>
                                </h3>
                                <p class="text-muted mb-0">Convocatorias activas</p>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="card bg-light">
                            <div class="card-body text-center">
                                <h3 class="text-<?php echo $color_class; ?> mb-0">
                                    <?php echo date('d/m/Y'); ?>
                                </h3>
                                <p class="text-muted mb-0">Fecha actual</p>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Tabla de docentes -->
                <div class="card shadow-sm">
                    <div class="card-header bg-white">
                        <div class="d-flex justify-content-between align-items-center">
                            <h5 class="mb-0">
                                <i class="fas fa-list"></i> Listado de Docentes
                                <span class="badge bg-<?php echo $color_class; ?> ms-2"><?php echo count($docentes); ?> registros</span>
                            </h5>
                            <div>
                                <button onclick="window.print()" class="btn btn-sm btn-outline-primary">
                                    <i class="fas fa-print"></i> Imprimir
                                </button>
                                <a href="exportar_docentes.php?estado=<?php echo urlencode($estado); ?>" class="btn btn-sm btn-outline-success">
                                    <i class="fas fa-file-excel"></i> Exportar
                                </a>
                            </div>
                        </div>
                    </div>
                    <div class="card-body">
                        <?php if (!empty($docentes)): ?>
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead>
                                        <tr>
                                            <th>#</th>
                                            <th>Nombre Completo</th>
                                            <th>Correo Electrónico</th>
                                            <th>Teléfono</th>
                                            <th>Área Académica</th>
                                            <th>Fecha Registro</th>
                                            <th>Vigencia</th>
                                            <th>Acciones</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($docentes as $i => $doc): ?>
                                        <tr>
                                            <td><?php echo $i + 1; ?></td>
                                            <td>
                                                <strong>
                                                    <?php echo htmlspecialchars($doc['nombre'] . ' ' . $doc['ap_paterno'] . ' ' . $doc['ap_materno']); ?>
                                                </strong>
                                            </td>
                                            <td>
                                                <a href="mailto:<?php echo htmlspecialchars($doc['correo']); ?>" class="text-decoration-none">
                                                    <?php echo htmlspecialchars($doc['correo']); ?>
                                                </a>
                                            </td>
                                            <td><?php echo htmlspecialchars($doc['telefono']); ?></td>
                                            <td>
                                                <span class="badge bg-info"><?php echo htmlspecialchars($doc['area_nombre']); ?></span>
                                            </td>
                                            <td>
                                                <small class="text-muted">
                                                    <?php echo date('d/m/Y', strtotime($doc['fecha_registro'])); ?>
                                                </small>
                                            </td>
                                            <td>
                                                <?php if ($doc['fecha_inicio'] && $doc['fecha_fin']): ?>
                                                    <small>
                                                        <?php echo date('d/m/Y', strtotime($doc['fecha_inicio'])); ?> - 
                                                        <?php echo date('d/m/Y', strtotime($doc['fecha_fin'])); ?>
                                                    </small>
                                                <?php else: ?>
                                                    <span class="badge bg-secondary">Sin fecha</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <div class="btn-group btn-group-sm">
                                                    <a href="ver_docente.php?id=<?php echo $doc['id_num_tarjeta']; ?>" 
                                                       class="btn btn-outline-primary" title="Ver perfil">
                                                        <i class="fas fa-eye"></i>
                                                    </a>
                                                    <a href="editar_docente.php?id=<?php echo $doc['id_num_tarjeta']; ?>" 
                                                       class="btn btn-outline-warning" title="Editar">
                                                        <i class="fas fa-edit"></i>
                                                    </a>
                                                    <a href="cambiar_estado.php?id=<?php echo $doc['id_num_tarjeta']; ?>" 
                                                       class="btn btn-outline-<?php echo $color_class; ?>" title="Cambiar estado">
                                                        <i class="fas fa-exchange-alt"></i>
                                                    </a>
                                                </div>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                            
                            <!-- Resumen -->
                            <div class="alert alert-info mt-3">
                                <div class="d-flex justify-content-between">
                                    <div>
                                        <i class="fas fa-info-circle"></i>
                                        <strong>Resumen:</strong> 
                                        <?php echo count($docentes); ?> docente(s) con estado 
                                        <span class="badge bg-<?php echo $color_class; ?>"><?php echo htmlspecialchars($estado); ?></span>
                                    </div>
                                    <div>
                                        <strong>Última actualización:</strong> <?php echo date('d/m/Y H:i:s'); ?>
                                    </div>
                                </div>
                            </div>
                        <?php else: ?>
                            <div class="text-center py-5">
                                <div class="mb-3">
                                    <i class="fas fa-users-slash fa-3x text-muted"></i>
                                </div>
                                <h4 class="text-muted">No hay docentes con este estado</h4>
                                <p class="text-muted">No se encontraron docentes con el estado "<?php echo htmlspecialchars($estado); ?>"</p>
                                <a href="dashboard.php" class="btn btn-primary">
                                    <i class="fas fa-arrow-left"></i> Volver al Dashboard
                                </a>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
                
                <!-- Footer -->
                <footer class="mt-4 pt-3 border-top text-center text-muted">
                    <p class="mb-2">ProDep - Sistema de Desarrollo Profesional Docente</p>
                    <p class="small mb-0">Reporte generado el <?php echo date('d/m/Y H:i:s'); ?></p>
                </footer>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
    // Ordenar tabla
    document.addEventListener('DOMContentLoaded', function() {
        const table = document.querySelector('table');
        if (table) {
            const headers = table.querySelectorAll('th');
            headers.forEach((header, index) => {
                header.style.cursor = 'pointer';
                header.addEventListener('click', () => {
                    sortTable(index);
                });
            });
        }
    });
    
    function sortTable(column) {
        // Implementación básica de ordenación
        const table = document.querySelector('table');
        const tbody = table.querySelector('tbody');
        const rows = Array.from(tbody.querySelectorAll('tr'));
        
        rows.sort((a, b) => {
            const aText = a.children[column].textContent.trim();
            const bText = b.children[column].textContent.trim();
            return aText.localeCompare(bText);
        });
        
        rows.forEach(row => tbody.appendChild(row));
    }
    </script>
</body>
</html>