<?php
// includes/funciones.php - VERSIÓN MODIFICADA PARA INCLUIR CONVOCATORIAS PUBLICADAS

/**
 * Obtiene el color CSS para un estado de postulación
 */
function getColorEstadoPostulacion($estado_nombre) {
    $colores = [
        'En revisión' => 'badge-en-revision',
        'Aceptada' => 'badge-aceptada',
        'Rechazada' => 'badge-rechazada',
        'En apelación' => 'badge-en-apelacion',
        'Finalizada' => 'badge-finalizada',
        'Cancelada' => 'badge-cancelada'
    ];
    
    return $colores[$estado_nombre] ?? 'badge-en-revision';
}

/**
 * Verifica si un docente puede postularse en general (no a una convocatoria específica)
 * MODIFICADA: Permitir postulaciones aún con algunas pendientes
 */
function puedePostularseGeneral($id_num_tarjeta, $pdo) {
    // Verificar si tiene demasiadas postulaciones pendientes (más de 5)
    $sql_pendientes = "SELECT COUNT(*) as cuenta 
                       FROM participacion_convocatoria pc
                       LEFT JOIN estado_convocatoria_docente ecd ON pc.id_estado_convocatoria_docente = ecd.id_estado_convocatoria_docente
                       WHERE pc.id_num_tarjeta = ? 
                       AND ecd.nombre IN ('En revisión', 'En apelación')";
    
    $stmt = $pdo->prepare($sql_pendientes);
    $stmt->execute([$id_num_tarjeta]);
    $pendientes = $stmt->fetch(PDO::FETCH_ASSOC);
    
    // Solo bloquear si tiene más de 5 postulaciones pendientes
    if ($pendientes && $pendientes['cuenta'] > 5) {
        return [
            'puede_postular' => false,
            'razon' => 'Tienes muchas postulaciones pendientes de revisión'
        ];
    }
    
    return [
        'puede_postular' => true,
        'razon' => 'Puedes postularte a convocatorias activas'
    ];
}

/**
 * Verifica si un docente puede postularse a una convocatoria específica
 * MODIFICADA: Eliminar verificación de estado del perfil
 */
function puedePostularse($id_num_tarjeta, $id_convocatoria, $pdo) {
    // Primero verificar si puede postularse en general
    $general = puedePostularseGeneral($id_num_tarjeta, $pdo);
    if (!$general['puede_postular']) {
        return $general;
    }
    
    // 2. Verificar si ya está postulado a esta convocatoria específica
    $sql_postulado = "SELECT COUNT(*) as cuenta FROM participacion_convocatoria 
                      WHERE id_num_tarjeta = ? AND id_convocatoria = ?";
    $stmt = $pdo->prepare($sql_postulado);
    $stmt->execute([$id_num_tarjeta, $id_convocatoria]);
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($result['cuenta'] > 0) {
        return [
            'puede_postular' => false,
            'razon' => 'Ya te has postulado a esta convocatoria'
        ];
    }
    
    // 3. Verificar si la convocatoria está activa y en fecha
    $sql_convocatoria = "SELECT fecha_inicio, fecha_fin, id_estatus_convocatoria 
                         FROM convocatorias 
                         WHERE id_convocatoria = ?";
    $stmt = $pdo->prepare($sql_convocatoria);
    $stmt->execute([$id_convocatoria]);
    $convocatoria = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$convocatoria) {
        return [
            'puede_postular' => false,
            'razon' => 'La convocatoria no existe'
        ];
    }
    
    // IMPORTANTE: Solo permitir postulación a convocatorias ACTIVAS (id: 201)
    if ($convocatoria['id_estatus_convocatoria'] != 201) {
        return [
            'puede_postular' => false,
            'razon' => 'La convocatoria no está activa'
        ];
    }
    
    $hoy = date('Y-m-d');
    if ($hoy < $convocatoria['fecha_inicio']) {
        return [
            'puede_postular' => false,
            'razon' => 'La convocatoria aún no ha iniciado'
        ];
    }
    
    if ($hoy > $convocatoria['fecha_fin']) {
        return [
            'puede_postular' => false,
            'razon' => 'La convocatoria ha finalizado'
        ];
    }
    
    return [
        'puede_postular' => true,
        'razon' => 'Puedes postularte a esta convocatoria'
    ];
}

/**
 * Obtiene el estado actual del perfil de un docente
 */
function getEstadoPerfilDocente($id_num_tarjeta, $pdo) {
    $sql = "SELECT ep.nombre 
            FROM perfiles_deseables pd
            LEFT JOIN estados_perfiles ep ON pd.id_estados_perfiles = ep.id_estados_perfiles
            WHERE pd.id_num_tarjeta = ? 
            ORDER BY pd.fecha_inicio DESC 
            LIMIT 1";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$id_num_tarjeta]);
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    
    return $result ? $result['nombre'] : 'Sin perfil';
}

/**
 * Obtiene las convocatorias activas y publicadas disponibles para un docente
 * MODIFICADA: Incluir convocatorias Publicadas (204) y Activas (201)
 */
function getConvocatoriasActivas($pdo, $id_num_tarjeta = null) {
    $hoy = date('Y-m-d');
    
    // MODIFICADO: Incluir convocatorias "Publicadas" (204) y "Activas" (201)
    $sql = "SELECT c.*, t.nombre as tipo_convocatoria, s.nombre as estatus,
                   s.id_estatus_convocatoria
            FROM convocatorias c
            LEFT JOIN tipos_convocatorias t ON c.id_tipo_convocatoria = t.id_tipo_convocatoria
            LEFT JOIN estatus_convocatoria s ON c.id_estatus_convocatoria = s.id_estatus_convocatoria
            WHERE c.id_estatus_convocatoria IN (201, 204)  -- Activa (201) y Publicada (204)
            AND c.fecha_inicio <= ? 
            AND c.fecha_fin >= ?
            ORDER BY 
                CASE 
                    WHEN s.id_estatus_convocatoria = 201 THEN 1  -- Activas primero
                    WHEN s.id_estatus_convocatoria = 204 THEN 2  -- Publicadas después
                END,
                c.fecha_inicio DESC";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$hoy, $hoy]);
    $convocatorias = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Si se proporciona ID de docente, marcar si ya está postulado
    if ($id_num_tarjeta) {
        foreach ($convocatorias as &$conv) {
            $sql_check = "SELECT COUNT(*) as cuenta FROM participacion_convocatoria 
                         WHERE id_num_tarjeta = ? AND id_convocatoria = ?";
            $stmt_check = $pdo->prepare($sql_check);
            $stmt_check->execute([$id_num_tarjeta, $conv['id_convocatoria']]);
            $check = $stmt_check->fetch(PDO::FETCH_ASSOC);
            $conv['ya_postulado'] = ($check['cuenta'] > 0);
        }
    }
    
    return $convocatorias;
}

/**
 * Obtiene las áreas académicas
 */
function getAreasAcademicas($pdo) {
    $sql = "SELECT * FROM areas_academicas ORDER BY nombre";
    $stmt = $pdo->query($sql);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Obtiene los tipos de convocatorias
 */
function getTiposConvocatorias($pdo) {
    $sql = "SELECT * FROM tipos_convocatorias ORDER BY nombre";
    $stmt = $pdo->query($sql);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Obtiene los estados de perfiles
 */
function getEstadosPerfiles($pdo) {
    $sql = "SELECT * FROM estados_perfiles ORDER BY nombre";
    $stmt = $pdo->query($sql);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Obtiene los cuerpos académicos
 */
function getCuerposAcademicos($pdo) {
    $sql = "SELECT * FROM cuerpos_academicos ORDER BY nombre";
    $stmt = $pdo->query($sql);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Obtiene las líneas de investigación
 */
function getLineasInvestigacion($pdo) {
    $sql = "SELECT * FROM lineas_investigacion ORDER BY nombre";
    $stmt = $pdo->query($sql);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Valida si un usuario tiene acceso a una sección
 */
function validarAcceso($id_rol, $roles_permitidos = []) {
    if (empty($roles_permitidos)) {
        return true;
    }
    
    return in_array($id_rol, $roles_permitidos);
}

/**
 * Muestra un mensaje de alerta
 */
function mostrarAlerta($tipo, $mensaje) {
    $clases = [
        'success' => 'alert-success',
        'danger' => 'alert-danger',
        'warning' => 'alert-warning',
        'info' => 'alert-info'
    ];
    
    $clase = $clases[$tipo] ?? 'alert-info';
    
    return <<<HTML
    <div class="alert $clase alert-dismissible fade show" role="alert">
        $mensaje
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
HTML;
}

/**
 * Obtiene todos los docentes
 */
function getDocentes($pdo) {
    $sql = "SELECT d.*, a.nombre as area_academica, u.usuario
            FROM docentes d
            LEFT JOIN areas_academicas a ON d.id_area_academica = a.id_area_academica
            LEFT JOIN usuarios u ON d.id_usuario = u.id_usuario
            ORDER BY d.nombre";
    $stmt = $pdo->query($sql);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Obtiene un docente por su ID de tarjeta
 */
function getDocenteByTarjeta($id_num_tarjeta, $pdo) {
    $sql = "SELECT d.*, a.nombre as area_academica, u.usuario
            FROM docentes d
            LEFT JOIN areas_academicas a ON d.id_area_academica = a.id_area_academica
            LEFT JOIN usuarios u ON d.id_usuario = u.id_usuario
            WHERE d.id_num_tarjeta = ?";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$id_num_tarjeta]);
    return $stmt->fetch(PDO::FETCH_ASSOC);
}

/**
 * Obtiene las postulaciones de un docente
 */
function getPostulacionesDocente($id_num_tarjeta, $pdo) {
    $sql = "SELECT pc.*, c.descripcion, c.fecha_inicio, c.fecha_fin, 
                   ecd.nombre as estado_nombre, t.nombre as tipo_convocatoria
            FROM participacion_convocatoria pc
            LEFT JOIN convocatorias c ON pc.id_convocatoria = c.id_convocatoria
            LEFT JOIN estado_convocatoria_docente ecd ON pc.id_estado_convocatoria_docente = ecd.id_estado_convocatoria_docente
            LEFT JOIN tipos_convocatorias t ON c.id_tipo_convocatoria = t.id_tipo_convocatoria
            WHERE pc.id_num_tarjeta = ?
            ORDER BY pc.fecha_registro DESC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$id_num_tarjeta]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}
?>