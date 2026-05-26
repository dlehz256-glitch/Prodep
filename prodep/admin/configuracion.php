<?php
// admin/configuracion.php - Configuración del Sistema (Light Tech / Minimalist)
session_start();

// Verificar sesión y rol admin
if (!isset($_SESSION['usuario_id']) || $_SESSION['id_rol'] != 1) {
    header("Location: ../login.php");
    exit();
}

// Configuración de conexión PDO
$config = [
    'host' => 'localhost',
    'dbname' => 'prodep_bd',
    'charset' => 'utf8mb4',
    'username' => 'root',
    'password' => ''
];

// Conexión a BD
try {
    $dsn = "mysql:host={$config['host']};dbname={$config['dbname']};charset={$config['charset']}";
    $pdo = new PDO($dsn, $config['username'], $config['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false
    ]);
} catch(PDOException $e) {
    error_log("Error de conexión: " . $e->getMessage());
    die("<div class='alert alert-danger'>Error de conexión con la base de datos.</div>");
}

// Directorio para fotos de perfil
$upload_dir_abs = dirname(__DIR__) . '/uploads/perfiles/';
$upload_dir_url = '../uploads/perfiles/';
if (!is_dir($upload_dir_abs)) {
    mkdir($upload_dir_abs, 0777, true);
}

$foto_nombre = $_SESSION['foto_perfil_nombre'] ?? '';
$foto_url = '';
if ($foto_nombre && file_exists($upload_dir_abs . $foto_nombre)) {
    $foto_url = $upload_dir_url . $foto_nombre;
}

// ==============================================
// CREAR TABLA DE HISTORIAL SI NO EXISTE
// ==============================================
$pdo->exec("CREATE TABLE IF NOT EXISTS `historial_acciones` (
    `id_historial` int(11) NOT NULL AUTO_INCREMENT,
    `id_usuario` int(11) NOT NULL,
    `usuario` varchar(50) NOT NULL,
    `accion` varchar(100) NOT NULL,
    `detalles` text,
    `ip` varchar(45) DEFAULT NULL,
    `fecha` datetime NOT NULL,
    PRIMARY KEY (`id_historial`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// Función para registrar acciones en el historial
function registrarHistorial($pdo, $id_usuario, $usuario, $accion, $detalles = null) {
    $sql = "INSERT INTO historial_acciones (id_usuario, usuario, accion, detalles, ip, fecha) VALUES (?, ?, ?, ?, ?, NOW())";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$id_usuario, $usuario, $accion, $detalles, $_SERVER['REMOTE_ADDR'] ?? 'Desconocida']);
}

// Obtener estadísticas del sistema
$stats = [];
$stats['total_usuarios'] = $pdo->query("SELECT COUNT(*) FROM usuarios")->fetchColumn();
$stats['total_docentes'] = $pdo->query("SELECT COUNT(*) FROM docentes")->fetchColumn();
$stats['total_convocatorias'] = $pdo->query("SELECT COUNT(*) FROM convocatorias")->fetchColumn();
$stats['total_postulaciones'] = $pdo->query("SELECT COUNT(*) FROM participacion_convocatoria")->fetchColumn();

// Obtener datos del admin actual
$admin_id = $_SESSION['usuario_id'];
$stmt = $pdo->prepare("SELECT u.*, r.nombre as rol_nombre FROM usuarios u JOIN roles r ON u.id_rol = r.id_rol WHERE u.id_usuario = ?");
$stmt->execute([$admin_id]);
$admin = $stmt->fetch();

// Mensajes de notificación
$mensaje = '';
$mensaje_tipo = 'success';

// Obtener historial de acciones
$historial = $pdo->query("SELECT * FROM historial_acciones ORDER BY fecha DESC LIMIT 20")->fetchAll();

// ==============================================
// PROCESAMIENTO DE ACCIONES POST
// ==============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    try {
        // 1. Cambiar contraseña
        if ($action === 'cambiar_password') {
            $password_actual = $_POST['password_actual'] ?? '';
            $password_nueva = $_POST['password_nueva'] ?? '';
            $password_confirmar = $_POST['password_confirmar'] ?? '';
            
            if ($password_actual !== $admin['contrasena']) {
                throw new Exception("❌ Contraseña actual incorrecta");
            }
            if (strlen($password_nueva) < 6) {
                throw new Exception("❌ La nueva contraseña debe tener al menos 6 caracteres");
            }
            if ($password_nueva !== $password_confirmar) {
                throw new Exception("❌ Las contraseñas nuevas no coinciden");
            }
            
            $stmt = $pdo->prepare("UPDATE usuarios SET contrasena = ? WHERE id_usuario = ?");
            $stmt->execute([$password_nueva, $admin_id]);
            
            registrarHistorial($pdo, $admin_id, $admin['usuario'], 'Cambio de contraseña', 'Contraseña actualizada correctamente');
            $mensaje = "✅ Contraseña actualizada correctamente";
        }
        
        // 2. Exportar datos
        elseif ($action === 'exportar_datos') {
            $tipo_exportacion = $_POST['tipo_exportacion'] ?? '';
            $formato = $_POST['formato'] ?? 'excel';
            
            if (empty($tipo_exportacion)) {
                throw new Exception("❌ Selecciona un tipo de datos para exportar");
            }
            
            // Obtener datos según el tipo
            $datos = [];
            $nombre_archivo = "exportacion_{$tipo_exportacion}_" . date('Y-m-d');
            
            switch($tipo_exportacion) {
                case 'docentes':
                    $datos = $pdo->query("SELECT d.id_num_tarjeta, d.nombre, d.ap_paterno, d.ap_materno, d.correo, d.telefono, a.nombre as area, ep.nombre as estado_perfil 
                                          FROM docentes d 
                                          LEFT JOIN areas_academicas a ON d.id_area_academica = a.id_area_academica
                                          LEFT JOIN perfiles_deseables pd ON d.id_num_tarjeta = pd.id_num_tarjeta
                                          LEFT JOIN estados_perfiles ep ON pd.id_estados_perfiles = ep.id_estados_perfiles
                                          ORDER BY d.ap_paterno")->fetchAll();
                    break;
                case 'convocatorias':
                    $datos = $pdo->query("SELECT c.id_convocatoria, c.descripcion, c.fecha_inicio, c.fecha_fin, tc.nombre as tipo, ec.nombre as estatus 
                                          FROM convocatorias c
                                          LEFT JOIN tipos_convocatorias tc ON c.id_tipo_convocatoria = tc.id_tipo_convocatoria
                                          LEFT JOIN estatus_convocatoria ec ON c.id_estatus_convocatoria = ec.id_estatus_convocatoria
                                          ORDER BY c.fecha_inicio DESC")->fetchAll();
                    break;
                case 'postulaciones':
                    $datos = $pdo->query("SELECT pc.id_participacion, d.id_num_tarjeta, CONCAT(d.nombre, ' ', d.ap_paterno) as docente, c.descripcion as convocatoria, pc.fecha_registro, ecd.nombre as estado
                                          FROM participacion_convocatoria pc
                                          LEFT JOIN docentes d ON pc.id_num_tarjeta = d.id_num_tarjeta
                                          LEFT JOIN convocatorias c ON pc.id_convocatoria = c.id_convocatoria
                                          LEFT JOIN estado_convocatoria_docente ecd ON pc.id_estado_convocatoria_docente = ecd.id_estado_convocatoria_docente
                                          ORDER BY pc.fecha_registro DESC")->fetchAll();
                    break;
                case 'cuerpos_academicos':
                    $datos = $pdo->query("SELECT ca.id_cuerpo, ca.nombre, ca.clave, li.nombre as linea, a.nombre as area, ca.fecha_asignacion
                                          FROM cuerpos_academicos ca
                                          LEFT JOIN linea_investigacion li ON ca.id_linea_investigacion = li.id_linea_investigacion
                                          LEFT JOIN areas_academicas a ON ca.id_area_academica = a.id_area_academica
                                          ORDER BY ca.nombre")->fetchAll();
                    break;
                default:
                    throw new Exception("❌ Tipo de exportación no válido");
            }
            
            if ($formato === 'excel') {
                header('Content-Type: application/vnd.ms-excel');
                header('Content-Disposition: attachment; filename="' . $nombre_archivo . '.xls"');
                
                echo '<table border="1">';
                if (!empty($datos)) {
                    echo '<thead><tr>';
                    foreach (array_keys($datos[0]) as $columna) {
                        echo '<th>' . htmlspecialchars($columna) . '</th>';
                    }
                    echo '</table></thead><tbody>';
                    foreach ($datos as $fila) {
                        echo '<tr>';
                        foreach ($fila as $valor) {
                            echo '<td>' . htmlspecialchars($valor ?? '') . '</td>';
                        }
                        echo '</tr>';
                    }
                    echo '</tbody>';
                }
                echo '</table>';
                exit();
            } elseif ($formato === 'word') {
                header('Content-Type: application/msword');
                header('Content-Disposition: attachment; filename="' . $nombre_archivo . '.doc"');
                ?>
                <html>
                <head><title>Exportación <?= ucfirst($tipo_exportacion) ?></title></head>
                <body>
                    <h1>Exportación de <?= ucfirst($tipo_exportacion) ?></h1>
                    <p>Fecha de generación: <?= date('d/m/Y H:i:s') ?></p>
                    <table border="1" cellpadding="5" cellspacing="0">
                        <thead>
                            <tr>
                                <?php if (!empty($datos)): ?>
                                    <?php foreach (array_keys($datos[0]) as $columna): ?>
                                        <th><?= htmlspecialchars($columna) ?></th>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($datos as $fila): ?>
                            <tr>
                                <?php foreach ($fila as $valor): ?>
                                    <td><?= htmlspecialchars($valor ?? '') ?></td>
                                <?php endforeach; ?>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </body>
                </html>
                <?php
                exit();
            } elseif ($formato === 'pdf') {
                // Generar HTML para PDF
                $html_content = '<h1>Exportación de ' . ucfirst($tipo_exportacion) . '</h1>';
                $html_content .= '<p>Fecha: ' . date('d/m/Y H:i:s') . '</p>';
                $html_content .= '<table border="1" cellpadding="5" cellspacing="0">';
                if (!empty($datos)) {
                    $html_content .= '<thead></tr>';
                    foreach (array_keys($datos[0]) as $columna) {
                        $html_content .= '<th>' . htmlspecialchars($columna) . '</th>';
                    }
                    $html_content .= '</thead><tbody>';
                    foreach ($datos as $fila) {
                        $html_content .= '<tr>';
                        foreach ($fila as $valor) {
                            $html_content .= '<td>' . htmlspecialchars($valor ?? '') . '</td>';
                        }
                        $html_content .= '</tr>';
                    }
                    $html_content .= '</tbody>';
                }
                $html_content .= '</table>';
                
                $_SESSION['pdf_content'] = $html_content;
                $_SESSION['pdf_filename'] = $nombre_archivo;
                header("Location: generar_pdf.php");
                exit();
            }
            
            registrarHistorial($pdo, $admin_id, $admin['usuario'], 'Exportación de datos', "Exportó $tipo_exportacion en formato $formato");
            $mensaje = "✅ Datos exportados correctamente";
        }
        
        // 3. Limpiar historial
        elseif ($action === 'limpiar_historial') {
            $pdo->exec("DELETE FROM historial_acciones");
            registrarHistorial($pdo, $admin_id, $admin['usuario'], 'Limpieza de historial', 'Se limpió el historial de acciones');
            $mensaje = "✅ Historial limpiado correctamente";
        }
        
        // 4. Limpiar caché del sistema
        elseif ($action === 'limpiar_cache') {
            $carpeta_cache = __DIR__ . '/../cache/';
            if (is_dir($carpeta_cache)) {
                $archivos = glob($carpeta_cache . '*');
                foreach ($archivos as $archivo) {
                    if (is_file($archivo)) {
                        unlink($archivo);
                    }
                }
                registrarHistorial($pdo, $admin_id, $admin['usuario'], 'Limpieza de caché', 'Se limpió la caché del sistema');
                $mensaje = "✅ Caché del sistema limpiado correctamente";
            } else {
                $mensaje = "ℹ️ No se encontró carpeta de caché";
            }
        }
        
        // 5. Auto-destrucción del sistema (BOTÓN SECRETO)
        elseif ($action === 'auto_destruccion') {
            $password_admin = $_POST['password_admin'] ?? '';
            $clave_vinalay = $_POST['clave_vinalay'] ?? '';
            
            if ($password_admin !== $admin['contrasena']) {
                throw new Exception("❌ Contraseña de administrador incorrecta");
            }
            if ($clave_vinalay !== 'vinalay') {
                throw new Exception("❌ Clave de destrucción incorrecta");
            }
            
            $pdo->beginTransaction();
            try {
                $tablas = [
                    'participacion_convocatoria',
                    'docentes_cuerpos',
                    'perfiles_deseables',
                    'convocatorias',
                    'docentes',
                    'usuarios',
                    'cuerpos_academicos',
                    'areas_academicas',
                    'linea_investigacion',
                    'tipos_integrantes',
                    'estados_perfiles',
                    'tipos_convocatorias',
                    'estatus_convocatoria',
                    'estado_convocatoria_docente',
                    'historial_acciones',
                    'roles'
                ];
                
                foreach ($tablas as $tabla) {
                    $pdo->exec("TRUNCATE TABLE `$tabla`");
                }
                
                $pdo->exec("INSERT INTO roles (id_rol, nombre, descripcion) VALUES 
                    (1, 'Admin', 'Administrador del sistema'),
                    (2, 'Docente', 'Docente regular')");
                $pdo->exec("ALTER TABLE roles AUTO_INCREMENT = 3");
                $pdo->exec("INSERT INTO usuarios (id_usuario, usuario, contrasena, id_rol) VALUES (1, 'admin', 'admin123', 1)");
                $pdo->exec("ALTER TABLE usuarios AUTO_INCREMENT = 2");
                $pdo->exec("INSERT INTO estados_perfiles (id_estados_perfiles, nombre) VALUES (1, 'Vigente')");
                $pdo->exec("ALTER TABLE estados_perfiles AUTO_INCREMENT = 2");
                $pdo->exec("INSERT INTO estatus_convocatoria (id_estatus_convocatoria, nombre) VALUES (1, 'Publicada'), (2, 'Activa'), (3, 'Cerrada'), (4, 'Cancelada'), (5, 'Finalizada')");
                $pdo->exec("ALTER TABLE estatus_convocatoria AUTO_INCREMENT = 6");
                $pdo->exec("INSERT INTO tipos_convocatorias (id_tipo_convocatoria, nombre) VALUES (1, 'General')");
                $pdo->exec("ALTER TABLE tipos_convocatorias AUTO_INCREMENT = 2");
                
                $pdo->commit();
                registrarHistorial($pdo, $admin_id, $admin['usuario'], 'DESTRUCCIÓN TOTAL', 'Se vació toda la base de datos');
                session_destroy();
                header("Location: ../login.php?msg=sistema_reiniciado");
                exit();
            } catch (Exception $e) {
                $pdo->rollBack();
                throw new Exception("❌ Error durante la destrucción: " . $e->getMessage());
            }
        }
        
    } catch(Exception $e) {
        $mensaje = $e->getMessage();
        $mensaje_tipo = 'danger';
    }
}

// Obtener mensajes de sesión
if (isset($_SESSION['mensaje'])) {
    $mensaje = $_SESSION['mensaje'];
    $mensaje_tipo = $_SESSION['tipo_mensaje'] ?? 'success';
    unset($_SESSION['mensaje'], $_SESSION['tipo_mensaje']);
}

// Datos del usuario para sidebar
$user_info = [
    'usuario' => $_SESSION['usuario'] ?? 'Admin',
    'nombre_completo' => $_SESSION['nombre_completo'] ?? $_SESSION['usuario'] ?? 'Administrador',
    'rol_nombre' => $_SESSION['nombre_rol'] ?? 'Admin',
    'iniciales' => strtoupper(substr($_SESSION['usuario'] ?? 'A', 0, 1))
];

function e($string) {
    return htmlspecialchars($string ?? '', ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="es" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Configuración — ProDep</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <!-- Fuentes disponibles para cambio de letra -->
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:ital,wght@0,300;0,400;0,500;0,600;1,300&family=Inter:opsz,wght@14..32,300;14..32,400;14..32,500;14..32,600&family=Roboto:wght@300;400;500;700&family=Poppins:wght@300;400;500;600&family=Sora:wght@300;400;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
    /* ── TOKENS ──────────────────────────────────────────── */
    :root {
        --blue-950: #0c1a3a;
        --blue-900: #0f2452;
        --blue-800: #163380;
        --blue-700: #1d44b8;
        --blue-600: #2563eb;
        --blue-500: #3b82f6;
        --blue-400: #60a5fa;
        --blue-300: #93c5fd;
        --teal:     #0ea5e9;
        --emerald:  #10b981;
        --amber:    #f59e0b;
        --violet:   #7c3aed;
        --rose:     #f43f5e;
        --bg-canvas:   #f0f4fc;
        --surface:     #ffffff;
        --surface-2:   #f8faff;
        --border:      rgba(37, 99, 235, 0.12);
        --border-med:  rgba(37, 99, 235, 0.22);
        --text-primary:#0f172a;
        --text-body:   #334155;
        --text-muted:  #64748b;
        --text-faint:  #94a3b8;
        --sidebar-bg:  var(--blue-900);
        --sidebar-text:rgba(255,255,255,0.75);
        --sidebar-active:rgba(255,255,255,0.12);
        --shadow-sm:   0 1px 4px rgba(15,36,92,.06), 0 4px 16px rgba(15,36,92,.06);
        --shadow-md:   0 2px 8px rgba(15,36,92,.08), 0 8px 32px rgba(15,36,92,.08);
        --shadow-card: 0 0 0 1px var(--border), var(--shadow-sm);
        --radius:      14px;
        --radius-sm:   8px;
    }

    [data-theme="dark"] {
        --bg-canvas:   #080f1f;
        --surface:     #111f3c;
        --surface-2:   #162347;
        --border:      rgba(96,165,250,0.12);
        --border-med:  rgba(96,165,250,0.22);
        --text-primary:#e8f0fe;
        --text-body:   #b8cef0;
        --text-muted:  #7b9cc4;
        --text-faint:  #4a6fa5;
        --sidebar-bg:  #07101f;
        --sidebar-text:rgba(255,255,255,0.65);
        --sidebar-active:rgba(96,165,250,0.14);
        --shadow-sm:   0 1px 4px rgba(0,0,0,.3), 0 4px 16px rgba(0,0,0,.25);
        --shadow-md:   0 2px 8px rgba(0,0,0,.35), 0 8px 32px rgba(0,0,0,.3);
        --shadow-card: 0 0 0 1px var(--border), var(--shadow-sm);
    }

    /* Clases para cambio de fuente dinámico */
    body.font-dm-sans { font-family: 'DM Sans', sans-serif; }
    body.font-inter { font-family: 'Inter', sans-serif; }
    body.font-roboto { font-family: 'Roboto', sans-serif; }
    body.font-poppins { font-family: 'Poppins', sans-serif; }
    body.font-sora { font-family: 'Sora', sans-serif; }

    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

    body {
        font-family: 'DM Sans', sans-serif;
        background: var(--bg-canvas);
        color: var(--text-body);
        min-height: 100vh;
        display: flex;
        transition: background .3s, color .3s, font-family .2s ease;
        line-height: 1.6;
    }

    body::before {
        content: '';
        position: fixed;
        inset: 0;
        background-image: radial-gradient(circle, var(--border-med) 1px, transparent 1px);
        background-size: 28px 28px;
        pointer-events: none;
        z-index: 0;
        opacity: .5;
    }

    body::after {
        content: '';
        position: fixed;
        inset: 0;
        background:
            radial-gradient(ellipse 60% 40% at 80% 0%, rgba(37,99,235,.07) 0%, transparent 60%),
            radial-gradient(ellipse 50% 50% at 0% 100%, rgba(14,165,233,.05) 0%, transparent 55%);
        pointer-events: none;
        z-index: 0;
    }

    .layout { display: flex; width: 100%; position: relative; z-index: 1; }

    /* Sidebar */
    .sidebar {
        width: 260px;
        flex-shrink: 0;
        background: var(--sidebar-bg);
        min-height: 100vh;
        display: flex;
        flex-direction: column;
        position: sticky;
        top: 0;
        height: 100vh;
        overflow-y: auto;
        transition: background .3s;
    }

    .sidebar::-webkit-scrollbar { width: 4px; }
    .sidebar::-webkit-scrollbar-track { background: transparent; }
    .sidebar::-webkit-scrollbar-thumb { background: rgba(255,255,255,.15); border-radius: 4px; }

    .sidebar::after {
        content: '';
        position: absolute;
        top: 0; right: 0; bottom: 0;
        width: 1px;
        background: linear-gradient(180deg, transparent, rgba(96,165,250,.25) 30%, rgba(96,165,250,.25) 70%, transparent);
    }

    .sidebar-logo {
        padding: 28px 24px 20px;
        border-bottom: 1px solid rgba(255,255,255,.07);
    }

    .logo-mark {
        display: flex;
        align-items: center;
        gap: 12px;
    }

    .logo-icon {
        width: 38px;
        height: 38px;
        background: var(--blue-600);
        border-radius: 10px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.1rem;
        color: #fff;
        flex-shrink: 0;
        box-shadow: 0 4px 14px rgba(37,99,235,.45);
    }

    .logo-text {
        font-family: 'Sora', sans-serif;
        font-weight: 700;
        font-size: 1.1rem;
        color: #fff;
        letter-spacing: .03em;
    }

    .logo-sub {
        font-size: .72rem;
        color: rgba(255,255,255,.4);
        margin-top: 1px;
        letter-spacing: .04em;
        text-transform: uppercase;
    }

    /* Admin Card */
    .admin-card {
        margin: 18px 16px;
        background: rgba(255,255,255,.05);
        border: 1px solid rgba(255,255,255,.08);
        border-radius: var(--radius);
        padding: 16px;
        display: flex;
        align-items: center;
        gap: 12px;
        position: relative;
        overflow: hidden;
    }

    .admin-card::before {
        content: '';
        position: absolute;
        top: -20px; right: -20px;
        width: 80px; height: 80px;
        border-radius: 50%;
        background: radial-gradient(circle, rgba(96,165,250,.2), transparent 70%);
        pointer-events: none;
    }

    .admin-avatar-wrap {
        position: relative;
        flex-shrink: 0;
    }

    .admin-avatar {
        width: 46px;
        height: 46px;
        border-radius: 50%;
        object-fit: cover;
        background: linear-gradient(135deg, var(--blue-600), var(--blue-500));
        transition: transform .2s;
    }

    .admin-avatar-svg {
        width: 46px;
        height: 46px;
    }

    .admin-status-dot {
        position: absolute;
        bottom: 1px; right: 1px;
        width: 10px; height: 10px;
        background: var(--emerald);
        border-radius: 50%;
        border: 2px solid var(--sidebar-bg);
        box-shadow: 0 0 6px var(--emerald);
    }

    .admin-info { min-width: 0; }

    .admin-name {
        font-family: 'Sora', sans-serif;
        font-size: .85rem;
        font-weight: 600;
        color: #fff;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    .admin-role-badge {
        display: inline-flex;
        align-items: center;
        gap: 4px;
        background: rgba(37,99,235,.35);
        border: 1px solid rgba(96,165,250,.3);
        border-radius: 20px;
        padding: 2px 9px;
        font-size: .68rem;
        font-weight: 500;
        color: var(--blue-300);
        margin-top: 3px;
        letter-spacing: .03em;
    }

    /* Nav */
    .sidebar-nav {
        flex: 1;
        padding: 8px 12px;
        display: flex;
        flex-direction: column;
        gap: 2px;
    }

    .nav-section-label {
        font-size: .65rem;
        font-weight: 600;
        letter-spacing: .1em;
        text-transform: uppercase;
        color: rgba(255,255,255,.25);
        padding: 10px 12px 6px;
    }

    .nav-item {
        display: flex;
        align-items: center;
        gap: 11px;
        padding: 10px 13px;
        border-radius: var(--radius-sm);
        color: var(--sidebar-text);
        text-decoration: none;
        font-size: .88rem;
        font-weight: 500;
        transition: background .18s, color .18s;
        position: relative;
    }

    .nav-item i {
        width: 18px;
        text-align: center;
        font-size: .9rem;
        opacity: .75;
        transition: opacity .18s;
    }

    .nav-item:hover {
        background: var(--sidebar-active);
        color: #fff;
    }

    .nav-item:hover i { opacity: 1; }

    .nav-item.active {
        background: var(--sidebar-active);
        color: #fff;
    }

    .nav-item.active i { opacity: 1; }

    .nav-item.active::before {
        content: '';
        position: absolute;
        left: 0; top: 25%; bottom: 25%;
        width: 3px;
        background: var(--blue-400);
        border-radius: 0 3px 3px 0;
    }

    .sidebar-footer {
        padding: 16px 12px;
        border-top: 1px solid rgba(255,255,255,.07);
    }

    .logout-btn {
        display: flex;
        align-items: center;
        gap: 10px;
        padding: 10px 13px;
        border-radius: var(--radius-sm);
        color: rgba(255,100,100,.7);
        text-decoration: none;
        font-size: .88rem;
        font-weight: 500;
        transition: background .18s, color .18s;
    }

    .logout-btn:hover {
        background: rgba(244,63,94,.1);
        color: #fca5a5;
    }

    /* Main Content */
    .main-content {
        flex: 1;
        min-width: 0;
        padding: 28px 32px 48px;
        display: flex;
        flex-direction: column;
        gap: 24px;
    }

    /* Topbar */
    .topbar {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 16px;
        flex-wrap: wrap;
    }

    .topbar-title h1 {
        font-family: 'Sora', sans-serif;
        font-size: 1.5rem;
        font-weight: 700;
        color: var(--text-primary);
        letter-spacing: -.02em;
        line-height: 1.2;
    }

    .topbar-title p {
        font-size: .85rem;
        color: var(--text-muted);
        margin-top: 3px;
    }

    .topbar-actions {
        display: flex;
        align-items: center;
        gap: 10px;
    }

    .dark-toggle {
        width: 40px;
        height: 40px;
        border-radius: var(--radius-sm);
        background: var(--surface);
        border: 1px solid var(--border);
        color: var(--text-muted);
        cursor: pointer;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: .95rem;
        transition: all .2s;
        box-shadow: var(--shadow-sm);
    }

    .dark-toggle:hover {
        background: var(--blue-600);
        border-color: var(--blue-600);
        color: #fff;
        transform: rotate(15deg);
        box-shadow: 0 4px 14px rgba(37,99,235,.35);
    }

    .date-chip {
        display: flex;
        align-items: center;
        gap: 7px;
        padding: 8px 14px;
        background: var(--surface);
        border: 1px solid var(--border);
        border-radius: var(--radius-sm);
        font-size: .82rem;
        color: var(--text-muted);
        box-shadow: var(--shadow-sm);
    }

    .date-chip i { color: var(--blue-500); }

    /* Stats Grid */
    .stats-grid {
        display: grid;
        grid-template-columns: repeat(4, 1fr);
        gap: 16px;
        transition: all 0.2s ease;
    }
    
    /* Tamaños de tarjetas de estadísticas */
    .stats-grid.card-sm .stat-card { padding: 12px; }
    .stats-grid.card-sm .stat-number { font-size: 1.5rem; }
    .stats-grid.card-sm .stat-label { font-size: 0.65rem; }
    
    .stats-grid.card-md .stat-card { padding: 20px; }
    .stats-grid.card-md .stat-number { font-size: 2rem; }
    .stats-grid.card-md .stat-label { font-size: 0.7rem; }
    
    .stats-grid.card-lg .stat-card { padding: 28px; }
    .stats-grid.card-lg .stat-number { font-size: 2.5rem; }
    .stats-grid.card-lg .stat-label { font-size: 0.75rem; }

    .stat-card {
        background: var(--surface);
        border-radius: var(--radius);
        padding: 20px;
        border: 1px solid var(--border);
        transition: all .35s cubic-bezier(0.22,1,0.36,1);
        animation: fadeInUp .5s both;
        position: relative;
        overflow: hidden;
        text-align: center;
    }

    .stat-card::after {
        content: '';
        position: absolute; top: 0; left: 0; width: 100%; height: 3px;
        transform: scaleX(0); transform-origin: left; transition: transform .3s;
    }
    .stat-card:nth-child(1)::after { background: var(--blue-500); }
    .stat-card:nth-child(2)::after { background: var(--emerald); }
    .stat-card:nth-child(3)::after { background: var(--amber); }
    .stat-card:nth-child(4)::after { background: var(--teal); }

    .stat-card:hover {
        transform: translateY(-4px);
        box-shadow: var(--shadow-md);
    }
    .stat-card:hover::after { transform: scaleX(1); }

    .stat-number {
        font-family: 'Sora', sans-serif;
        font-size: 2rem;
        font-weight: 700;
        color: var(--text-primary);
        line-height: 1;
    }
    .stat-label {
        font-size: .7rem;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: .07em;
        color: var(--text-muted);
        margin-top: 6px;
    }

    /* Animaciones opcionales */
    .no-animations .stat-card,
    .no-animations .config-card {
        animation: none !important;
        transition: none !important;
    }
    
    .no-animations .stat-card:hover,
    .no-animations .config-card:hover {
        transform: none !important;
    }

    @keyframes fadeInUp {
        from { opacity: 0; transform: translateY(24px); }
        to { opacity: 1; transform: translateY(0); }
    }

    /* Config Grid */
    .config-grid {
        display: grid;
        grid-template-columns: repeat(2, 1fr);
        gap: 24px;
    }

    .config-card {
        background: var(--surface);
        border-radius: var(--radius);
        border: 1px solid var(--border);
        box-shadow: var(--shadow-card);
        overflow: hidden;
        transition: all .3s ease;
        animation: fadeInUp .5s both;
    }

    .config-card:hover {
        transform: translateY(-2px);
        box-shadow: var(--shadow-md);
    }

    .card-header {
        padding: 16px 20px;
        border-bottom: 1px solid var(--border);
        display: flex;
        align-items: center;
        gap: 10px;
        background: var(--surface-2);
    }

    .card-header-icon {
        width: 34px;
        height: 34px;
        border-radius: var(--radius-sm);
        background: rgba(37,99,235,.1);
        display: flex;
        align-items: center;
        justify-content: center;
        color: var(--blue-500);
        font-size: .9rem;
    }

    .card-title {
        font-family: 'Sora', sans-serif;
        font-size: .9rem;
        font-weight: 600;
        color: var(--text-primary);
    }

    .card-subtitle {
        font-size: .72rem;
        color: var(--text-muted);
        margin-top: 1px;
    }

    .card-body {
        padding: 20px;
    }

    /* Formularios */
    .form-group {
        margin-bottom: 20px;
    }

    .form-group label {
        display: block;
        font-size: .7rem;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: .07em;
        color: var(--text-muted);
        margin-bottom: 8px;
    }

    .form-group label.required::after {
        content: '*';
        color: var(--rose);
        margin-left: 4px;
    }

    .form-control, .form-select {
        width: 100%;
        padding: 10px 12px;
        border: 1px solid var(--border);
        border-radius: var(--radius-sm);
        background: var(--surface);
        color: var(--text-body);
        font-size: .85rem;
        transition: all .2s;
    }

    .form-control:focus, .form-select:focus {
        outline: none;
        border-color: var(--blue-500);
        box-shadow: 0 0 0 3px rgba(59,130,246,.1);
    }

    .form-text {
        font-size: .7rem;
        color: var(--text-faint);
        margin-top: 6px;
    }
    
    /* Input con ícono de ojito */
    .password-wrapper {
        position: relative;
        display: flex;
        align-items: center;
    }
    
    .password-wrapper .form-control {
        padding-right: 40px;
    }
    
    .password-toggle {
        position: absolute;
        right: 12px;
        background: transparent;
        border: none;
        color: var(--text-muted);
        cursor: pointer;
        font-size: 1rem;
        padding: 0;
        display: flex;
        align-items: center;
        justify-content: center;
        transition: color 0.2s;
    }
    
    .password-toggle:hover {
        color: var(--blue-500);
    }

    /* Buttons */
    .btn-primary-custom {
        background: var(--blue-500);
        border: none;
        padding: 10px 20px;
        border-radius: var(--radius-sm);
        font-size: .8rem;
        font-weight: 600;
        color: white;
        cursor: pointer;
        transition: all .2s;
        display: inline-flex;
        align-items: center;
        gap: 8px;
    }

    .btn-primary-custom:hover {
        background: var(--blue-600);
        transform: translateY(-1px);
    }

    .btn-outline-custom {
        background: transparent;
        border: 1px solid var(--border);
        padding: 10px 20px;
        border-radius: var(--radius-sm);
        font-size: .8rem;
        font-weight: 500;
        color: var(--text-body);
        text-decoration: none;
        display: inline-flex;
        align-items: center;
        gap: 8px;
        transition: all .2s;
        cursor: pointer;
    }

    .btn-outline-custom:hover {
        background: var(--surface-2);
        border-color: var(--border-med);
    }

    .btn-danger-custom {
        background: var(--rose);
        border: none;
        padding: 10px 20px;
        border-radius: var(--radius-sm);
        font-size: .8rem;
        font-weight: 600;
        color: white;
        cursor: pointer;
        transition: all .2s;
        display: inline-flex;
        align-items: center;
        gap: 8px;
    }

    .btn-danger-custom:hover {
        background: #e11d48;
        transform: translateY(-1px);
    }

    .action-buttons {
        display: flex;
        gap: 12px;
        flex-wrap: wrap;
    }
    
    /* Selector de fuente */
    .font-selector {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
        margin-top: 8px;
    }
    
    .font-option {
        padding: 6px 12px;
        border-radius: var(--radius-sm);
        border: 1px solid var(--border);
        background: var(--surface);
        cursor: pointer;
        transition: all 0.2s;
        font-size: 0.8rem;
    }
    
    .font-option:hover {
        border-color: var(--blue-500);
        background: rgba(59,130,246,0.1);
    }
    
    .font-option.active {
        background: var(--blue-500);
        color: white;
        border-color: var(--blue-500);
    }
    
    /* Selector de tamaño de tarjetas */
    .card-size-selector {
        display: flex;
        gap: 8px;
        margin-top: 8px;
    }
    
    .size-option {
        padding: 6px 12px;
        border-radius: var(--radius-sm);
        border: 1px solid var(--border);
        background: var(--surface);
        cursor: pointer;
        transition: all 0.2s;
        font-size: 0.8rem;
    }
    
    .size-option:hover {
        border-color: var(--blue-500);
        background: rgba(59,130,246,0.1);
    }
    
    .size-option.active {
        background: var(--blue-500);
        color: white;
        border-color: var(--blue-500);
    }
    
    /* Switch para animaciones */
    .switch-toggle {
        display: flex;
        align-items: center;
        justify-content: space-between;
        margin-bottom: 15px;
    }
    
    .switch-label {
        font-size: 0.8rem;
        color: var(--text-body);
    }
    
    .switch {
        position: relative;
        display: inline-block;
        width: 50px;
        height: 24px;
    }
    
    .switch input {
        opacity: 0;
        width: 0;
        height: 0;
    }
    
    .slider {
        position: absolute;
        cursor: pointer;
        top: 0;
        left: 0;
        right: 0;
        bottom: 0;
        background-color: var(--border-med);
        transition: .3s;
        border-radius: 34px;
    }
    
    .slider:before {
        position: absolute;
        content: "";
        height: 18px;
        width: 18px;
        left: 3px;
        bottom: 3px;
        background-color: white;
        transition: .3s;
        border-radius: 50%;
    }
    
    input:checked + .slider {
        background-color: var(--blue-500);
    }
    
    input:checked + .slider:before {
        transform: translateX(26px);
    }

    /* Tabla de historial */
    .table-wrapper {
        overflow-x: auto;
    }

    .history-table {
        width: 100%;
        border-collapse: collapse;
    }

    .history-table th {
        padding: 12px 14px;
        font-size: .7rem;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: .07em;
        color: var(--text-faint);
        border-bottom: 1px solid var(--border);
        text-align: left;
    }

    .history-table td {
        padding: 12px 14px;
        font-size: .8rem;
        color: var(--text-body);
        border-bottom: 1px solid var(--border);
        vertical-align: middle;
    }

    .history-table tr:hover {
        background: var(--surface-2);
    }

    .info-list {
        display: flex;
        flex-direction: column;
        gap: 14px;
    }

    .info-item {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding-bottom: 10px;
        border-bottom: 1px solid var(--border);
    }

    .info-item:last-child {
        border-bottom: none;
        padding-bottom: 0;
    }

    .info-label {
        font-size: .7rem;
        color: var(--text-muted);
    }

    .info-value {
        font-size: .8rem;
        font-weight: 500;
        color: var(--text-primary);
    }

    /* Alert Fixed */
    .alert-fixed {
        position: fixed;
        top: 20px;
        right: 20px;
        z-index: 1050;
        max-width: 380px;
        padding: 14px 20px;
        border-radius: var(--radius);
        background: var(--surface);
        border-left: 3px solid;
        box-shadow: var(--shadow-md);
        animation: slideIn .3s ease;
        display: flex;
        align-items: center;
        gap: 10px;
        font-size: .84rem;
    }

    @keyframes slideIn {
        from { opacity: 0; transform: translateX(20px); }
        to { opacity: 1; transform: translateX(0); }
    }

    .alert-success { border-left-color: var(--emerald); color: var(--emerald); }
    .alert-danger { border-left-color: var(--rose); color: var(--rose); }

    /* Footer */
    .page-footer {
        margin-top: auto;
        padding-top: 8px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        font-size: .78rem;
        color: var(--text-faint);
    }

    .footer-dot {
        display: inline-block;
        width: 5px;
        height: 5px;
        border-radius: 50%;
        background: var(--emerald);
        margin-right: 6px;
        animation: blink 2s ease-in-out infinite;
    }

    @keyframes blink {
        0%,100% { opacity: 1; }
        50% { opacity: .3; }
    }

    .back-link {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 6px 12px;
        border-radius: var(--radius-sm);
        font-size: .75rem;
        font-weight: 500;
        color: var(--text-muted);
        text-decoration: none;
        transition: all .2s ease;
        background: transparent;
        border: 1px solid transparent;
    }

    .back-link:hover {
        background: var(--surface-2);
        border-color: var(--border-med);
        color: var(--blue-500);
        transform: translateX(-2px);
    }

    /* ===== BOTÓN SECRETO DE DESTRUCCIÓN (CASI INVISIBLE) ===== */
    .secret-destroy {
        position: fixed;
        bottom: 16px;
        left: 16px;
        width: 24px;
        height: 24px;
        background: transparent;
        border: none;
        cursor: pointer;
        z-index: 999;
        opacity: 0.05;
        transition: opacity 0.3s ease;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
    }

    .secret-destroy:hover {
        opacity: 0.4;
    }

    .secret-destroy i {
        font-size: 0.75rem;
        color: var(--rose);
    }

    /* Modal de destrucción */
    .modal {
        display: none;
        position: fixed;
        top: 0;
        left: 0;
        right: 0;
        bottom: 0;
        background: rgba(0, 0, 0, 0.8);
        backdrop-filter: blur(8px);
        z-index: 2000;
        align-items: center;
        justify-content: center;
    }

    .modal.active {
        display: flex;
    }

    .modal-content {
        background: var(--surface);
        border-radius: var(--radius);
        max-width: 450px;
        width: 90%;
        padding: 32px;
        border: 1px solid var(--border);
        animation: modalIn 0.3s ease;
    }

    @keyframes modalIn {
        from { opacity: 0; transform: scale(0.95); }
        to { opacity: 1; transform: scale(1); }
    }

    .modal-header {
        text-align: center;
        margin-bottom: 24px;
    }

    .modal-header i {
        font-size: 3rem;
        color: var(--danger);
        margin-bottom: 12px;
    }

    .modal-header h2 {
        color: var(--danger);
        font-size: 1.25rem;
    }

    .warning-text {
        background: rgba(244,63,94,.1);
        padding: 12px;
        border-radius: var(--radius-sm);
        color: var(--danger);
        font-size: 0.8rem;
        text-align: center;
        margin: 16px 0;
    }

    .modal-footer {
        display: flex;
        gap: 12px;
        justify-content: flex-end;
        margin-top: 24px;
    }

    /* Responsive */
    @media (max-width: 1000px) {
        .stats-grid { grid-template-columns: repeat(2, 1fr); }
        .config-grid { grid-template-columns: 1fr; }
    }

    @media (max-width: 900px) {
        .sidebar { width: 220px; }
        .main-content { padding: 20px; }
    }

    @media (max-width: 768px) {
        body { flex-direction: column; }
        .sidebar { width: 100%; min-height: auto; height: auto; position: relative; }
        .main-content { padding: 16px; }
        .stats-grid { grid-template-columns: 1fr; }
        .config-grid { grid-template-columns: 1fr; }
        .topbar { flex-direction: column; align-items: flex-start; }
        .action-buttons { flex-direction: column; }
    }
    </style>
</head>
<body>
<div class="layout">

    <!-- Sidebar -->
    <aside class="sidebar">
        <div class="sidebar-logo">
            <div class="logo-mark">
                <div class="logo-icon"><i class="fas fa-graduation-cap"></i></div>
                <div>
                    <div class="logo-text">PRODEP</div>
                    <div class="logo-sub">Administración</div>
                </div>
            </div>
        </div>

        <div class="admin-card">
            <div class="admin-avatar-wrap">
                <?php if ($foto_url): ?>
                    <img class="admin-avatar" src="<?= e($foto_url) ?>?v=<?= time() ?>" alt="Foto de perfil">
                <?php else: ?>
                    <svg class="admin-avatar-svg" viewBox="0 0 46 46" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <circle cx="23" cy="23" r="23" fill="#1d44b8"/>
                        <circle cx="23" cy="23" r="23" fill="url(#avatarGrad)" opacity=".5"/>
                        <rect x="14" y="30" width="18" height="10" rx="5" fill="#3b82f6"/>
                        <rect x="20" y="26" width="6" height="5" rx="2" fill="#fbbf24"/>
                        <ellipse cx="23" cy="21" rx="7" ry="8" fill="#fbbf24"/>
                        <circle cx="20.5" cy="20" r="1.2" fill="#1e293b"/>
                        <circle cx="25.5" cy="20" r="1.2" fill="#1e293b"/>
                        <path d="M20.5 23.5 Q23 25.5 25.5 23.5" stroke="#1e293b" stroke-width="1" stroke-linecap="round" fill="none"/>
                        <path d="M16.5 19 Q17 13 23 13 Q29 13 29.5 19 Q28 15 23 15.5 Q18 15 16.5 19Z" fill="#1e293b"/>
                        <circle cx="23" cy="35" r="2" fill="#60a5fa" opacity=".8"/>
                        <defs>
                            <radialGradient id="avatarGrad" cx="30%" cy="20%" r="70%">
                                <stop offset="0%" stop-color="#60a5fa" stop-opacity=".6"/>
                                <stop offset="100%" stop-color="#1d44b8" stop-opacity="0"/>
                            </radialGradient>
                        </defs>
                    </svg>
                <?php endif; ?>
                <div class="admin-status-dot"></div>
            </div>
            <div class="admin-info">
                <div class="admin-name"><?= e($user_info['usuario']) ?></div>
                <div class="admin-role-badge">
                    <i class="fas fa-shield-halved" style="font-size:.6rem;"></i>
                    <?= e($user_info['rol_nombre']) ?>
                </div>
            </div>
        </div>

        <nav class="sidebar-nav">
            <div class="nav-section-label">Menú principal</div>
            <a href="dashboard.php" class="nav-item"><i class="fas fa-chart-pie"></i> Dashboard</a>
            <a href="docentes.php" class="nav-item"><i class="fas fa-chalkboard-teacher"></i> Docentes</a>
            <a href="areas.php" class="nav-item"><i class="fas fa-book-open"></i> Áreas Académicas</a>
            <a href="convocatorias.php" class="nav-item"><i class="fas fa-bullhorn"></i> Convocatorias</a>
            <a href="cuerpos_academicos.php" class="nav-item"><i class="fas fa-people-arrows"></i> Cuerpos Académicos</a>
            <a href="lineas_investigacion.php" class="nav-item"><i class="fas fa-diagram-project"></i> Líneas de Investigación</a>
            <a href="configuracion.php" class="nav-item active"><i class="fas fa-sliders-h"></i> Configuración</a>
        </nav>

        <div class="sidebar-footer">
            <a href="../logout.php" class="logout-btn"><i class="fas fa-arrow-right-from-bracket"></i> Cerrar Sesión</a>
        </div>
    </aside>

    <!-- Main Content -->
    <main class="main-content">

        <!-- Topbar -->
        <div class="topbar">
            <div class="topbar-title">
                <h1>Configuración</h1>
                <p>Personaliza la apariencia y administra tu cuenta</p>
            </div>
            <div class="topbar-actions">
                <div class="date-chip"><i class="fas fa-calendar-days"></i> <?= date('d M Y') ?></div>
                <button class="dark-toggle" id="darkToggle" title="Cambiar modo"><i class="fas fa-moon" id="darkIcon"></i></button>
            </div>
        </div>

        <!-- Mensajes flotantes -->
        <?php if ($mensaje): ?>
        <div class="alert-fixed alert-<?= $mensaje_tipo ?>" id="alertMessage">
            <i class="fas fa-<?= $mensaje_tipo === 'success' ? 'check-circle' : 'exclamation-circle' ?>"></i>
            <?= $mensaje ?>
        </div>
        <?php endif; ?>

        <!-- Estadísticas del Sistema -->
        <div class="stats-grid" id="statsGrid">
            <div class="stat-card"><div class="stat-number"><?= $stats['total_usuarios'] ?></div><div class="stat-label">Usuarios Registrados</div></div>
            <div class="stat-card"><div class="stat-number"><?= $stats['total_docentes'] ?></div><div class="stat-label">Docentes</div></div>
            <div class="stat-card"><div class="stat-number"><?= $stats['total_convocatorias'] ?></div><div class="stat-label">Convocatorias</div></div>
            <div class="stat-card"><div class="stat-number"><?= $stats['total_postulaciones'] ?></div><div class="stat-label">Postulaciones</div></div>
        </div>

        <!-- Grid de Configuración -->
        <div class="config-grid">
            <!-- Tarjeta: Seguridad con Ojito -->
            <div class="config-card">
                <div class="card-header">
                    <div class="card-header-icon"><i class="fas fa-lock"></i></div>
                    <div><div class="card-title">Seguridad</div><div class="card-subtitle">Cambia tu contraseña de acceso</div></div>
                </div>
                <div class="card-body">
                    <form method="POST" id="passwordForm">
                        <input type="hidden" name="action" value="cambiar_password">
                        <div class="form-group">
                            <label class="required">Contraseña actual</label>
                            <div class="password-wrapper">
                                <input type="password" name="password_actual" id="password_actual" class="form-control" placeholder="••••••••" required>
                                <button type="button" class="password-toggle" data-target="password_actual">
                                    <i class="far fa-eye-slash"></i>
                                </button>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="required">Nueva contraseña</label>
                            <div class="password-wrapper">
                                <input type="password" name="password_nueva" id="password_nueva" class="form-control" placeholder="Mínimo 6 caracteres" required>
                                <button type="button" class="password-toggle" data-target="password_nueva">
                                    <i class="far fa-eye-slash"></i>
                                </button>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="required">Confirmar nueva contraseña</label>
                            <div class="password-wrapper">
                                <input type="password" name="password_confirmar" id="password_confirmar" class="form-control" placeholder="••••••••" required>
                                <button type="button" class="password-toggle" data-target="password_confirmar">
                                    <i class="far fa-eye-slash"></i>
                                </button>
                            </div>
                        </div>
                        <button type="submit" class="btn-primary-custom"><i class="fas fa-key"></i> Cambiar Contraseña</button>
                    </form>
                </div>
            </div>

            <!-- Tarjeta: Apariencia (Fuente + Tema) -->
            <div class="config-card">
                <div class="card-header">
                    <div class="card-header-icon"><i class="fas fa-palette"></i></div>
                    <div><div class="card-title">Apariencia</div><div class="card-subtitle">Cambia la fuente y el tema del sistema</div></div>
                </div>
                <div class="card-body">
                    <div class="form-group">
                        <label>Fuente del sistema</label>
                        <div class="font-selector" id="fontSelector">
                            <div class="font-option" data-font="dm-sans" style="font-family: 'DM Sans', sans-serif;">DM Sans</div>
                            <div class="font-option" data-font="inter" style="font-family: 'Inter', sans-serif;">Inter</div>
                            <div class="font-option" data-font="roboto" style="font-family: 'Roboto', sans-serif;">Roboto</div>
                            <div class="font-option" data-font="poppins" style="font-family: 'Poppins', sans-serif;">Poppins</div>
                            <div class="font-option" data-font="sora" style="font-family: 'Sora', sans-serif;">Sora</div>
                        </div>
                        <div class="form-text">Selecciona la tipografía que prefieras</div>
                    </div>
                </div>
            </div>

            <!-- Tarjeta: Preferencias del Sistema -->
            <div class="config-card">
                <div class="card-header">
                    <div class="card-header-icon"><i class="fas fa-cog"></i></div>
                    <div><div class="card-title">Preferencias</div><div class="card-subtitle">Ajustes visuales adicionales</div></div>
                </div>
                <div class="card-body">
                    <div class="form-group">
                        <label>Tamaño de tarjetas de estadísticas</label>
                        <div class="card-size-selector" id="cardSizeSelector">
                            <div class="size-option" data-size="sm">Pequeño</div>
                            <div class="size-option" data-size="md" class="active">Mediano</div>
                            <div class="size-option" data-size="lg">Grande</div>
                        </div>
                        <div class="form-text">Ajusta el tamaño de las tarjetas informativas</div>
                    </div>
                    <div class="switch-toggle">
                        <span class="switch-label"><i class="fas fa-film"></i> Animaciones del sistema</span>
                        <label class="switch">
                            <input type="checkbox" id="animationsToggle" checked>
                            <span class="slider"></span>
                        </label>
                    </div>
                </div>
            </div>

            <!-- Tarjeta: Exportación de Datos -->
            <div class="config-card">
                <div class="card-header">
                    <div class="card-header-icon"><i class="fas fa-download"></i></div>
                    <div><div class="card-title">Exportación de Datos</div><div class="card-subtitle">Genera reportes en múltiples formatos</div></div>
                </div>
                <div class="card-body">
                    <form method="POST" id="exportForm">
                        <input type="hidden" name="action" value="exportar_datos">
                        <div class="form-group">
                            <label>Tipo de datos</label>
                            <select name="tipo_exportacion" class="form-select" required>
                                <option value="">-- Seleccionar --</option>
                                <option value="docentes">Docentes</option>
                                <option value="convocatorias">Convocatorias</option>
                                <option value="postulaciones">Postulaciones</option>
                                <option value="cuerpos_academicos">Cuerpos Académicos</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Formato de exportación</label>
                            <div class="action-buttons">
                                <button type="submit" name="formato" value="excel" class="btn-outline-custom" style="flex:1; justify-content:center;"><i class="fas fa-file-excel"></i> Excel</button>
                                <button type="submit" name="formato" value="word" class="btn-outline-custom" style="flex:1; justify-content:center;"><i class="fas fa-file-word"></i> Word</button>
                            </div>
                            <input type="hidden" name="formato" id="formato_exportacion" value="excel">
                        </div>
                    </form>
                </div>
            </div>

            <!-- Tarjeta: Mantenimiento -->
            <div class="config-card">
                <div class="card-header">
                    <div class="card-header-icon"><i class="fas fa-tools"></i></div>
                    <div><div class="card-title">Mantenimiento</div><div class="card-subtitle">Herramientas de administración</div></div>
                </div>
                <div class="card-body">
                    <div class="action-buttons">
                        <form method="POST" style="flex:1;"><input type="hidden" name="action" value="limpiar_cache"><button type="submit" class="btn-outline-custom" style="width:100%; justify-content:center;"><i class="fas fa-broom"></i> Limpiar Caché</button></form>
                        <form method="POST" style="flex:1;"><input type="hidden" name="action" value="limpiar_historial"><button type="submit" class="btn-outline-custom" style="width:100%; justify-content:center;"><i class="fas fa-trash-alt"></i> Limpiar Historial</button></form>
                    </div>
                </div>
            </div>

            <!-- Tarjeta: Información del Sistema -->
            <div class="config-card">
                <div class="card-header">
                    <div class="card-header-icon"><i class="fas fa-info-circle"></i></div>
                    <div><div class="card-title">Información del Sistema</div><div class="card-subtitle">Detalles técnicos y versión</div></div>
                </div>
                <div class="card-body">
                    <div class="info-list">
                        <div class="info-item"><span class="info-label">Versión</span><span class="info-value">ProDep v2.1.0</span></div>
                        <div class="info-item"><span class="info-label">Último acceso</span><span class="info-value"><?= date('d/m/Y H:i:s') ?></span></div>
                        <div class="info-item"><span class="info-label">IP del dispositivo</span><span class="info-value"><?= $_SERVER['REMOTE_ADDR'] ?? 'Desconocida' ?></span></div>
                        <div class="info-item"><span class="info-label">PHP Version</span><span class="info-value"><?= phpversion() ?></span></div>
                        <div class="info-item"><span class="info-label">Base de Datos</span><span class="info-value">MySQL / MariaDB</span></div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Historial de Acciones -->
        <div class="config-card" style="margin-top: 0;">
            <div class="card-header">
                <div class="card-header-icon"><i class="fas fa-history"></i></div>
                <div><div class="card-title">Historial de Acciones</div><div class="card-subtitle">Registro de actividades recientes</div></div>
            </div>
            <div class="card-body">
                <?php if (!empty($historial)): ?>
                <div class="table-wrapper">
                    <table class="history-table">
                        <thead><tr><th>Fecha</th><th>Usuario</th><th>Acción</th><th>IP</th></tr></thead>
                        <tbody>
                            <?php foreach ($historial as $h): ?>
                            <tr>
                                <td><?= date('d/m/Y H:i:s', strtotime($h['fecha'])) ?></td>
                                <td><?= e($h['usuario']) ?></td>
                                <td><?= e($h['accion']) ?></td>
                                <td><?= e($h['ip']) ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php else: ?>
                <div style="text-align:center; padding:24px; color:var(--text-faint);"><i class="fas fa-history fa-2x mb-2" style="opacity:0.4;"></i><p>No hay registros de acciones recientes.</p></div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Footer -->
        <footer class="page-footer">
            <span><span class="footer-dot"></span> ProDep — Sistema de Desarrollo Profesional Docente &copy; <?= date('Y') ?></span>
            <a href="dashboard.php" class="back-link"><i class="fas fa-arrow-left"></i> Volver al Dashboard</a>
        </footer>

    </main>
</div>

<!-- ===== BOTÓN SECRETO DE AUTO-DESTRUCCIÓN (CASI INVISIBLE) ===== -->
<button class="secret-destroy" id="secretDestroyBtn" title=""><i class="fas fa-skull-crossbones"></i></button>

<!-- MODAL DE DESTRUCCIÓN -->
<div id="destroyModal" class="modal">
    <div class="modal-content">
        <div class="modal-header"><i class="fas fa-skull"></i><h2>⚠️ DESTRUCCIÓN TOTAL ⚠️</h2></div>
        <div class="modal-body">
            <p>Esta acción <strong>VACIARÁ COMPLETAMENTE</strong> la base de datos.</p>
            <div class="warning-text"><i class="fas fa-exclamation-triangle"></i> ESTA ACCIÓN NO SE PUEDE DESHACER</div>
            <div class="form-group"><label>Contraseña de Administrador</label><input type="password" id="admin_password_destroy" class="form-control" placeholder="••••••••"></div>
            <div class="form-group"><label>Clave de Destrucción</label><input type="password" id="vinalay_key" class="form-control" placeholder="Clave especial"><small class="form-text">Ingresa la clave especial de destrucción</small></div>
        </div>
        <div class="modal-footer"><button class="btn-outline-custom" id="cancelDestroy">Cancelar</button><button class="btn-danger-custom" id="confirmDestroy">🗲 Ejecutar Destrucción 🗲</button></div>
    </div>
</div>

<script>
    // Dark Mode
    const html = document.documentElement;
    const btn = document.getElementById('darkToggle');
    const icon = document.getElementById('darkIcon');
    const saved = localStorage.getItem('prodep-theme');
    if (saved) applyTheme(saved);
    btn.addEventListener('click', () => {
        const next = html.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
        applyTheme(next);
        localStorage.setItem('prodep-theme', next);
    });
    function applyTheme(theme) {
        html.setAttribute('data-theme', theme);
        if (theme === 'dark') { icon.classList.replace('fa-moon', 'fa-sun'); btn.title = 'Modo claro'; }
        else { icon.classList.replace('fa-sun', 'fa-moon'); btn.title = 'Modo oscuro'; }
    }

    // Cambio de fuente del sistema
    const fontOptions = document.querySelectorAll('.font-option');
    const savedFont = localStorage.getItem('prodep-font') || 'dm-sans';
    
    function applyFont(font) {
        document.body.classList.remove('font-dm-sans', 'font-inter', 'font-roboto', 'font-poppins', 'font-sora');
        document.body.classList.add(`font-${font}`);
    }
    
    applyFont(savedFont);
    
    fontOptions.forEach(option => {
        if (option.dataset.font === savedFont) {
            option.classList.add('active');
        }
        option.addEventListener('click', () => {
            const font = option.dataset.font;
            applyFont(font);
            localStorage.setItem('prodep-font', font);
            fontOptions.forEach(opt => opt.classList.remove('active'));
            option.classList.add('active');
        });
    });
    
    // Cambio de tamaño de tarjetas de estadísticas
    const statsGrid = document.getElementById('statsGrid');
    const sizeOptions = document.querySelectorAll('.size-option');
    const savedSize = localStorage.getItem('prodep-card-size') || 'md';
    
    function applyCardSize(size) {
        statsGrid.classList.remove('card-sm', 'card-md', 'card-lg');
        statsGrid.classList.add(`card-${size}`);
    }
    
    applyCardSize(savedSize);
    
    sizeOptions.forEach(option => {
        if (option.dataset.size === savedSize) {
            option.classList.add('active');
        }
        option.addEventListener('click', () => {
            const size = option.dataset.size;
            applyCardSize(size);
            localStorage.setItem('prodep-card-size', size);
            sizeOptions.forEach(opt => opt.classList.remove('active'));
            option.classList.add('active');
        });
    });
    
    // Animaciones del sistema
    const animationsToggle = document.getElementById('animationsToggle');
    const savedAnimations = localStorage.getItem('prodep-animations');
    
    if (savedAnimations === 'false') {
        animationsToggle.checked = false;
        document.body.classList.add('no-animations');
    }
    
    animationsToggle.addEventListener('change', () => {
        if (animationsToggle.checked) {
            document.body.classList.remove('no-animations');
            localStorage.setItem('prodep-animations', 'true');
        } else {
            document.body.classList.add('no-animations');
            localStorage.setItem('prodep-animations', 'false');
        }
    });

    // Función para toggle de contraseña (ojito)
    function setupPasswordToggles() {
        const toggles = document.querySelectorAll('.password-toggle');
        toggles.forEach(toggle => {
            toggle.addEventListener('click', function() {
                const targetId = this.dataset.target;
                const input = document.getElementById(targetId);
                const icon = this.querySelector('i');
                
                if (input.type === 'password') {
                    input.type = 'text';
                    icon.classList.remove('fa-eye-slash');
                    icon.classList.add('fa-eye');
                } else {
                    input.type = 'password';
                    icon.classList.remove('fa-eye');
                    icon.classList.add('fa-eye-slash');
                }
            });
        });
    }
    
    setupPasswordToggles();

    // Auto-cerrar alerta
    const alertMsg = document.getElementById('alertMessage');
    if (alertMsg) {
        setTimeout(() => { alertMsg.style.transition = 'opacity .4s'; alertMsg.style.opacity = '0'; setTimeout(() => alertMsg.remove(), 400); }, 4000);
    }

    // Manejar formato de exportación
    document.querySelectorAll('#exportForm button[name="formato"]').forEach(btn => {
        btn.addEventListener('click', function(e) {
            e.preventDefault();
            const form = this.closest('form');
            const hiddenInput = form.querySelector('#formato_exportacion');
            hiddenInput.value = this.value;
            form.submit();
        });
    });

    // Modal de destrucción
    const modal = document.getElementById('destroyModal');
    const secretBtn = document.getElementById('secretDestroyBtn');
    const cancelBtn = document.getElementById('cancelDestroy');
    const confirmBtn = document.getElementById('confirmDestroy');

    secretBtn.addEventListener('click', () => modal.classList.add('active'));
    cancelBtn.addEventListener('click', () => { modal.classList.remove('active'); document.getElementById('admin_password_destroy').value = ''; document.getElementById('vinalay_key').value = ''; });
    confirmBtn.addEventListener('click', () => {
        const adminPass = document.getElementById('admin_password_destroy').value;
        const vinalayKey = document.getElementById('vinalay_key').value;
        if (!adminPass || !vinalayKey) { alert('❌ Debes ingresar ambos campos'); return; }
        if (confirm('⚠️ ¿ESTÁS ABSOLUTAMENTE SEGURO? ⚠️\n\nEsto ELIMINARÁ TODOS LOS DATOS del sistema.\n\nEsta acción es IRREVERSIBLE.')) {
            const form = document.createElement('form'); form.method = 'POST'; form.innerHTML = `<input type="hidden" name="action" value="auto_destruccion"><input type="hidden" name="password_admin" value="${adminPass}"><input type="hidden" name="clave_vinalay" value="${vinalayKey}">`;
            document.body.appendChild(form); form.submit();
        }
    });
    modal.addEventListener('click', (e) => { if (e.target === modal) modal.classList.remove('active'); });

    // Animación de entrada
    document.querySelectorAll('.config-card, .stat-card').forEach((card, i) => { card.style.animationDelay = `${i * 0.05}s`; });
</script>
</body>
</html>
