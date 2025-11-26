<?php
session_start();
require_once 'config/database.php';

if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] != 'coordinadora') {
    header("Location: login.php?tipo=coordinador");
    exit();
}

$pagina_actual = $_GET['pagina'] ?? 'inicio';

// Obtener datos de la coordinadora
$sql_coordinador = "SELECT nombre, correo_institucional FROM usuarios WHERE id_usuario = ?";
$stmt_coordinador = $pdo->prepare($sql_coordinador);
$stmt_coordinador->execute([$_SESSION['user_id']]);
$coordinador = $stmt_coordinador->fetch(PDO::FETCH_ASSOC);

// Actualizar nombre de la coordinadora a Yasmin Veronica Tut
if ($coordinador['nombre'] != 'Yasmin Veronica Tut') {
    $sql_update_nombre = "UPDATE usuarios SET nombre = 'Yasmin Veronica Tut' WHERE id_usuario = ?";
    $stmt_update = $pdo->prepare($sql_update_nombre);
    $stmt_update->execute([$_SESSION['user_id']]);
    $coordinador['nombre'] = 'Yasmin Veronica Tut';
}

// OBTENER O CREAR REGISTRO DE DOCENTE PARA LA COORDINADORA
$sql_docente_coordinador = "SELECT d.id_docente 
                           FROM docentes d 
                           LEFT JOIN usuarios u ON d.id_usuario = u.id_usuario 
                           WHERE u.id_usuario = ?";
$stmt_docente = $pdo->prepare($sql_docente_coordinador);
$stmt_docente->execute([$_SESSION['user_id']]);
$docente_coordinador = $stmt_docente->fetch(PDO::FETCH_ASSOC);

if (!$docente_coordinador) {
    // Crear un registro de docente para la coordinadora
    $sql_insert_docente = "INSERT INTO docentes (id_usuario, especialidad, telefono) VALUES (?, 'Coordinación Académica', 'N/A')";
    $stmt_insert = $pdo->prepare($sql_insert_docente);
    $stmt_insert->execute([$_SESSION['user_id']]);
    $id_docente_coordinador = $pdo->lastInsertId();
} else {
    $id_docente_coordinador = $docente_coordinador['id_docente'];
}

// Estadísticas generales para el dashboard
if ($pagina_actual == 'inicio') {
    // Total de alumnos
    $sql_total_alumnos = "SELECT COUNT(*) as total FROM alumnos a 
                         LEFT JOIN usuarios u ON a.id_usuario = u.id_usuario 
                         WHERE u.activo = 1";
    $total_alumnos = $pdo->query($sql_total_alumnos)->fetch(PDO::FETCH_ASSOC);

    // Total de docentes
    $sql_total_docentes = "SELECT COUNT(*) as total FROM docentes d 
                          LEFT JOIN usuarios u ON d.id_usuario = u.id_usuario 
                          WHERE u.activo = 1";
    $total_docentes = $pdo->query($sql_total_docentes)->fetch(PDO::FETCH_ASSOC);

    // Total de materias
    $sql_total_materias = "SELECT COUNT(*) as total FROM materias WHERE activa = 1";
    $total_materias = $pdo->query($sql_total_materias)->fetch(PDO::FETCH_ASSOC);

    // Alumnos liberados en tutorías (1000 pts)
    $sql_tutorias_liberados = "SELECT COUNT(*) as total FROM (
        SELECT a.id_alumno,
               COALESCE(SUM(CASE WHEN pa.tipo = 'tutoria' THEN c.puntos_obtenidos ELSE 0 END), 0) as puntos_tutorias
        FROM alumnos a
        LEFT JOIN calificaciones c ON a.id_alumno = c.id_alumno
        LEFT JOIN puntos_academicos pa ON c.id_punto = pa.id_punto
        GROUP BY a.id_alumno
        HAVING puntos_tutorias >= 1000
    ) as alumnos_tutorias_liberados";
    $tutorias_liberados_result = $pdo->query($sql_tutorias_liberados)->fetch(PDO::FETCH_ASSOC);
    $tutorias_liberados = $tutorias_liberados_result['total'];

    // Alumnos liberados en académicos (2000 pts)
    $sql_academicos_liberados = "SELECT COUNT(*) as total FROM (
        SELECT a.id_alumno,
               COALESCE(SUM(CASE WHEN pa.tipo = 'academico' THEN c.puntos_obtenidos ELSE 0 END), 0) as puntos_academicos
        FROM alumnos a
        LEFT JOIN calificaciones c ON a.id_alumno = c.id_alumno
        LEFT JOIN puntos_academicos pa ON c.id_punto = pa.id_punto
        GROUP BY a.id_alumno
        HAVING puntos_academicos >= 2000
    ) as alumnos_academicos_liberados";
    $academicos_liberados_result = $pdo->query($sql_academicos_liberados)->fetch(PDO::FETCH_ASSOC);
    $academicos_liberados = $academicos_liberados_result['total'];
}

// Gestión de Alumnos
if ($pagina_actual == 'gestion_alumnos') {
    // Obtener lista de alumnos
    $sql_alumnos = "SELECT a.id_alumno, u.matricula, u.nombre, u.correo_institucional, 
                   a.carrera, a.semestre, a.grupo, a.telefono, u.activo,
                   (SELECT SUM(puntos_obtenidos) FROM calificaciones WHERE id_alumno = a.id_alumno AND id_punto IN (SELECT id_punto FROM puntos_academicos WHERE tipo = 'academico')) as puntos_academicos,
                   (SELECT SUM(puntos_obtenidos) FROM calificaciones WHERE id_alumno = a.id_alumno AND id_punto IN (SELECT id_punto FROM puntos_academicos WHERE tipo = 'tutoria')) as puntos_tutorias
                   FROM alumnos a
                   LEFT JOIN usuarios u ON a.id_usuario = u.id_usuario
                   ORDER BY u.nombre";
    $alumnos = $pdo->query($sql_alumnos)->fetchAll(PDO::FETCH_ASSOC);

    // Identificar alumnos liberados por categoría
    $alumnos_liberados = [];
    $total_tutorias_liberados = 0;
    $total_academicos_liberados = 0;
    
    foreach ($alumnos as $alumno) {
        $puntos_academicos = $alumno['puntos_academicos'] ?? 0;
        $puntos_tutorias = $alumno['puntos_tutorias'] ?? 0;
        
        // Verificar liberación en tutorías
        $alumno['liberado_tutorias'] = $puntos_tutorias >= 1000;
        $alumno['liberado_academicos'] = $puntos_academicos >= 2000;
        
        if ($alumno['liberado_tutorias']) $total_tutorias_liberados++;
        if ($alumno['liberado_academicos']) $total_academicos_liberados++;
        
        $alumnos_liberados[] = $alumno;
    }
    
    $alumnos = $alumnos_liberados;

    // Agregar nuevo alumno
    if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['agregar_alumno'])) {
        $matricula = trim($_POST['matricula']);
        $nombre = trim($_POST['nombre']);
        $correo = trim($_POST['correo']);
        $carrera = trim($_POST['carrera']);
        $semestre = $_POST['semestre'];
        $grupo = trim($_POST['grupo']);
        $telefono = trim($_POST['telefono']);
        $contrasena_plana = $_POST['contrasena'];
        
        if (empty($contrasena_plana)) {
            $mensaje_error = "La contraseña no puede estar vacía";
        } else {
            $contrasena_hash = password_hash($contrasena_plana, PASSWORD_DEFAULT);

            try {
                // Verificar si la matrícula ya existe
                $sql_check_matricula = "SELECT id_usuario FROM usuarios WHERE matricula = ?";
                $stmt_check_matricula = $pdo->prepare($sql_check_matricula);
                $stmt_check_matricula->execute([$matricula]);
                $existe_matricula = $stmt_check_matricula->fetch();

                // Verificar si el correo ya existe
                $sql_check_correo = "SELECT id_usuario FROM usuarios WHERE correo_institucional = ?";
                $stmt_check_correo = $pdo->prepare($sql_check_correo);
                $stmt_check_correo->execute([$correo]);
                $existe_correo = $stmt_check_correo->fetch();

                if ($existe_matricula) {
                    $mensaje_error = "La matrícula ya está registrada en el sistema";
                } elseif ($existe_correo) {
                    $mensaje_error = "El correo electrónico ya está registrado en el sistema";
                } else {
                    // Insertar en usuarios
                    $sql_usuario = "INSERT INTO usuarios (matricula, nombre, correo_institucional, contrasena, tipo_usuario, activo) 
                                   VALUES (?, ?, ?, ?, 'alumno', 1)";
                    $stmt_usuario = $pdo->prepare($sql_usuario);
                    $stmt_usuario->execute([$matricula, $nombre, $correo, $contrasena_hash]);
                    
                    $id_usuario = $pdo->lastInsertId();
                    
                    // Insertar en alumnos
                    $sql_alumno = "INSERT INTO alumnos (id_usuario, carrera, semestre, grupo, telefono) 
                                  VALUES (?, ?, ?, ?, ?)";
                    $stmt_alumno = $pdo->prepare($sql_alumno);
                    $stmt_alumno->execute([$id_usuario, $carrera, $semestre, $grupo, $telefono]);
                    
                    $mensaje_exito = "Alumno agregado exitosamente";
                    // Recargar la lista de alumnos
                    header("Location: ?pagina=gestion_alumnos");
                    exit();
                }
            } catch (PDOException $e) {
                $mensaje_error = "Error al agregar alumno: " . $e->getMessage();
            }
        }
    }

    // Eliminar alumno
    if (isset($_GET['eliminar_alumno'])) {
        $id_alumno = $_GET['eliminar_alumno'];
        
        try {
            // Primero obtener el id_usuario del alumno
            $sql_get_user = "SELECT id_usuario FROM alumnos WHERE id_alumno = ?";
            $stmt_get_user = $pdo->prepare($sql_get_user);
            $stmt_get_user->execute([$id_alumno]);
            $alumno_data = $stmt_get_user->fetch(PDO::FETCH_ASSOC);
            
            if ($alumno_data) {
                $id_usuario = $alumno_data['id_usuario'];
                
                // Eliminar calificaciones del alumno
                $sql_delete_calificaciones = "DELETE FROM calificaciones WHERE id_alumno = ?";
                $stmt_calificaciones = $pdo->prepare($sql_delete_calificaciones);
                $stmt_calificaciones->execute([$id_alumno]);
                
                // Eliminar calificaciones de materias del alumno
                $sql_delete_calificaciones_materias = "DELETE FROM calificaciones_materias WHERE id_alumno = ?";
                $stmt_calif_materias = $pdo->prepare($sql_delete_calificaciones_materias);
                $stmt_calif_materias->execute([$id_alumno]);
                
                // Eliminar el registro de alumno
                $sql_delete_alumno = "DELETE FROM alumnos WHERE id_alumno = ?";
                $stmt_alumno = $pdo->prepare($sql_delete_alumno);
                $stmt_alumno->execute([$id_alumno]);
                
                // Finalmente eliminar el usuario
                $sql_delete_usuario = "DELETE FROM usuarios WHERE id_usuario = ?";
                $stmt_usuario = $pdo->prepare($sql_delete_usuario);
                $stmt_usuario->execute([$id_usuario]);
                
                $mensaje_exito = "Alumno y todos sus datos eliminados exitosamente";
                // Recargar la lista de alumnos
                header("Location: ?pagina=gestion_alumnos");
                exit();
            } else {
                $mensaje_error = "No se encontró el alumno a eliminar";
            }
        } catch (PDOException $e) {
            $mensaje_error = "Error al eliminar alumno: " . $e->getMessage();
        }
    }
}

// Gestión de Docentes
if ($pagina_actual == 'gestion_docentes') {
    // Obtener lista de docentes
    $sql_docentes = "SELECT d.id_docente, u.matricula, u.nombre, u.correo_institucional, d.especialidad, d.telefono, u.activo
                    FROM docentes d
                    LEFT JOIN usuarios u ON d.id_usuario = u.id_usuario
                    ORDER BY u.nombre";
    $docentes = $pdo->query($sql_docentes)->fetchAll(PDO::FETCH_ASSOC);

    // Agregar nuevo docente
    if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['agregar_docente'])) {
        $nombre = trim($_POST['nombre']);
        $correo = trim($_POST['correo']);
        $especialidad = trim($_POST['especialidad']);
        $telefono = trim($_POST['telefono']);
        $contrasena_plana = $_POST['contrasena'];
        
        if (empty($contrasena_plana)) {
            $mensaje_error = "La contraseña no puede estar vacía";
        } else {
            $contrasena_hash = password_hash($contrasena_plana, PASSWORD_DEFAULT);

            try {
                // Verificar si el correo ya existe
                $sql_check = "SELECT id_usuario FROM usuarios WHERE correo_institucional = ?";
                $stmt_check = $pdo->prepare($sql_check);
                $stmt_check->execute([$correo]);
                $existe = $stmt_check->fetch();

                if ($existe) {
                    $mensaje_error = "El correo electrónico ya está registrado en el sistema";
                } else {
                    // Generar matrícula única para docente
                    $matricula_docente = 'DOC' . date('YmdHis') . rand(100, 999);
                    
                    // Insertar en usuarios
                    $sql_usuario = "INSERT INTO usuarios (matricula, nombre, correo_institucional, contrasena, tipo_usuario, activo) 
                                   VALUES (?, ?, ?, ?, 'docente', 1)";
                    $stmt_usuario = $pdo->prepare($sql_usuario);
                    $stmt_usuario->execute([$matricula_docente, $nombre, $correo, $contrasena_hash]);
                    
                    $id_usuario = $pdo->lastInsertId();
                    
                    // Insertar en docentes
                    $sql_docente = "INSERT INTO docentes (id_usuario, especialidad, telefono) 
                                   VALUES (?, ?, ?)";
                    $stmt_docente = $pdo->prepare($sql_docente);
                    $stmt_docente->execute([$id_usuario, $especialidad, $telefono]);
                    
                    $mensaje_exito = "Docente agregado exitosamente";
                }
            } catch (PDOException $e) {
                $mensaje_error = "Error al agregar docente: " . $e->getMessage();
            }
        }
    }

    // Eliminar docente
    if (isset($_GET['eliminar_docente'])) {
        $id_docente = $_GET['eliminar_docente'];
        
        try {
            // Primero obtener el id_usuario del docente
            $sql_get_user = "SELECT id_usuario FROM docentes WHERE id_docente = ?";
            $stmt_get_user = $pdo->prepare($sql_get_user);
            $stmt_get_user->execute([$id_docente]);
            $docente_data = $stmt_get_user->fetch(PDO::FETCH_ASSOC);
            
            if ($docente_data) {
                $id_usuario = $docente_data['id_usuario'];
                
                // Eliminar calificaciones asignadas por este docente
                $sql_delete_calificaciones = "DELETE FROM calificaciones WHERE id_docente = ?";
                $stmt_calificaciones = $pdo->prepare($sql_delete_calificaciones);
                $stmt_calificaciones->execute([$id_docente]);
                
                // Eliminar promedios grupales asignados por este docente
                $sql_delete_promedios = "DELETE FROM promedios_grupo WHERE id_docente = ?";
                $stmt_promedios = $pdo->prepare($sql_delete_promedios);
                $stmt_promedios->execute([$id_docente]);
                
                // Eliminar calificaciones de materias asignadas por este docente
                $sql_delete_calif_materias = "DELETE FROM calificaciones_materias WHERE id_docente = ?";
                $stmt_calif_materias = $pdo->prepare($sql_delete_calif_materias);
                $stmt_calif_materias->execute([$id_docente]);
                
                // Eliminar el registro de docente
                $sql_delete_docente = "DELETE FROM docentes WHERE id_docente = ?";
                $stmt_docente = $pdo->prepare($sql_delete_docente);
                $stmt_docente->execute([$id_docente]);
                
                // Finalmente eliminar el usuario
                $sql_delete_usuario = "DELETE FROM usuarios WHERE id_usuario = ?";
                $stmt_usuario = $pdo->prepare($sql_delete_usuario);
                $stmt_usuario->execute([$id_usuario]);
                
                $mensaje_exito = "Docente y todos sus datos eliminados exitosamente";
            } else {
                $mensaje_error = "No se encontró el docente a eliminar";
            }
        } catch (PDOException $e) {
            $mensaje_error = "Error al eliminar docente: " . $e->getMessage();
        }
    }
}

// Configurar Puntos
if ($pagina_actual == 'configurar_puntos') {
    // Obtener puntos académicos existentes
    $sql_puntos = "SELECT * FROM puntos_academicos WHERE activo = 1 ORDER BY tipo, nombre_punto";
    $puntos_academicos = $pdo->query($sql_puntos)->fetchAll(PDO::FETCH_ASSOC);

    // Agregar nuevo punto académico
    if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['agregar_punto'])) {
        $nombre = $_POST['nombre'];
        $descripcion = $_POST['descripcion'];
        $puntos = $_POST['puntos'];
        $tipo = $_POST['tipo'];

        $sql_insert = "INSERT INTO puntos_academicos (nombre_punto, descripcion, puntos, tipo) 
                      VALUES (?, ?, ?, ?)";
        $stmt_insert = $pdo->prepare($sql_insert);
        if ($stmt_insert->execute([$nombre, $descripcion, $puntos, $tipo])) {
            $mensaje_exito = "Punto académico agregado exitosamente";
        } else {
            $mensaje_error = "Error al agregar punto académico";
        }
    }

    // Eliminar punto académico
    if (isset($_GET['eliminar_punto'])) {
        $id_punto = $_GET['eliminar_punto'];
        
        $sql_eliminar = "UPDATE puntos_academicos SET activo = 0 WHERE id_punto = ?";
        $stmt_eliminar = $pdo->prepare($sql_eliminar);
        if ($stmt_eliminar->execute([$id_punto])) {
            $mensaje_exito = "Punto académico eliminado exitosamente";
        } else {
            $mensaje_error = "Error al eliminar punto académico";
        }
    }
}

// Asignar Puntos Individuales
if ($pagina_actual == 'asignar_puntos') {
    // Obtener lista de alumnos
    $sql_alumnos = "SELECT a.id_alumno, u.matricula, u.nombre, a.carrera, a.semestre, a.grupo
                   FROM alumnos a
                   LEFT JOIN usuarios u ON a.id_usuario = u.id_usuario
                   WHERE u.activo = 1
                   ORDER BY u.nombre";
    $alumnos = $pdo->query($sql_alumnos)->fetchAll(PDO::FETCH_ASSOC);

    // Obtener puntos académicos disponibles
    $sql_puntos = "SELECT * FROM puntos_academicos WHERE activo = 1 ORDER BY tipo, nombre_punto";
    $puntos_academicos = $pdo->query($sql_puntos)->fetchAll(PDO::FETCH_ASSOC);

    // Asignar puntos a alumno
    if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['asignar_puntos'])) {
        $id_alumno = $_POST['id_alumno'];
        $id_punto = $_POST['id_punto'];
        $fecha_asignacion = $_POST['fecha_asignacion'];
        $comentarios = trim($_POST['comentarios']);

        try {
            // Obtener los puntos del punto académico seleccionado
            $sql_punto_info = "SELECT puntos FROM puntos_academicos WHERE id_punto = ?";
            $stmt_punto_info = $pdo->prepare($sql_punto_info);
            $stmt_punto_info->execute([$id_punto]);
            $punto_info = $stmt_punto_info->fetch(PDO::FETCH_ASSOC);

            if ($punto_info) {
                $puntos_obtenidos = $punto_info['puntos'];

                // Primero verificar la estructura real de la tabla calificaciones
                $sql_check_columns = "SHOW COLUMNS FROM calificaciones";
                $columnas = $pdo->query($sql_check_columns)->fetchAll(PDO::FETCH_COLUMN);
                
                // Insertar en calificaciones - USANDO EL ID_DOCENTE CORRECTO DE LA COORDINADORA
                if (in_array('comentarios', $columnas)) {
                    // Si existe la columna comentarios
                    $sql_insert = "INSERT INTO calificaciones (id_alumno, id_punto, puntos_obtenidos, fecha_registro, comentarios, id_docente) 
                                  VALUES (?, ?, ?, ?, ?, ?)";
                    $stmt_insert = $pdo->prepare($sql_insert);
                    $stmt_insert->execute([$id_alumno, $id_punto, $puntos_obtenidos, $fecha_asignacion, $comentarios, $id_docente_coordinador]);
                } else {
                    // Si no existe la columna comentarios
                    $sql_insert = "INSERT INTO calificaciones (id_alumno, id_punto, puntos_obtenidos, fecha_registro, id_docente) 
                                  VALUES (?, ?, ?, ?, ?)";
                    $stmt_insert = $pdo->prepare($sql_insert);
                    $stmt_insert->execute([$id_alumno, $id_punto, $puntos_obtenidos, $fecha_asignacion, $id_docente_coordinador]);
                }

                $mensaje_exito = "Puntos asignados exitosamente al alumno";
            } else {
                $mensaje_error = "Error: No se encontró el punto académico seleccionado";
            }
        } catch (PDOException $e) {
            $mensaje_error = "Error al asignar puntos: " . $e->getMessage();
        }
    }

    // Obtener historial de puntos asignados - versión sin comentarios
    $sql_historial = "SELECT c.*, u.nombre as alumno_nombre, u.matricula, pa.nombre_punto, pa.tipo, pa.puntos as puntos_posibles
                     FROM calificaciones c
                     LEFT JOIN alumnos a ON c.id_alumno = a.id_alumno
                     LEFT JOIN usuarios u ON a.id_usuario = u.id_usuario
                     LEFT JOIN puntos_academicos pa ON c.id_punto = pa.id_punto
                     ORDER BY c.fecha_registro DESC";
    $historial_puntos = $pdo->query($sql_historial)->fetchAll(PDO::FETCH_ASSOC);
}

// Ver Calificaciones (para coordinación)
if ($pagina_actual == 'ver_calificaciones') {
    // Calificaciones individuales de todos los alumnos
    $sql_calificaciones = "SELECT cm.*, u.nombre as alumno_nombre, u.matricula, m.nombre as materia_nombre,
                          d.nombre as docente_nombre, a.carrera, a.semestre, a.grupo
                          FROM calificaciones_materias cm
                          LEFT JOIN alumnos a ON cm.id_alumno = a.id_alumno
                          LEFT JOIN usuarios u ON a.id_usuario = u.id_usuario
                          LEFT JOIN materias m ON cm.id_materia = m.id_materia
                          LEFT JOIN docentes doc ON cm.id_docente = doc.id_docente
                          LEFT JOIN usuarios d ON doc.id_usuario = d.id_usuario
                          ORDER BY cm.periodo DESC, cm.fecha_registro DESC";
    $calificaciones = $pdo->query($sql_calificaciones)->fetchAll(PDO::FETCH_ASSOC);

    // Promedios grupales
    $sql_promedios = "SELECT pg.*, m.nombre as materia_nombre, d.nombre as docente_nombre
                     FROM promedios_grupo pg
                     LEFT JOIN materias m ON pg.id_materia = m.id_materia
                     LEFT JOIN docentes doc ON pg.id_docente = doc.id_docente
                     LEFT JOIN usuarios d ON doc.id_usuario = d.id_usuario
                     ORDER BY pg.periodo DESC, pg.fecha_registro DESC";
    $promedios_grupo = $pdo->query($sql_promedios)->fetchAll(PDO::FETCH_ASSOC);
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <title>Panel del Coordinador</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <style>
    :root {
      --azul-primario: #2c3e50;
      --azul-secundario: #34495e;
      --azul-claro: #3498db;
      --azul-hover: #2980b9;
      --gris-oscuro: #2c3e50;
      --gris-medio: #7f8c8d;
      --gris-claro: #bdc3c7;
      --gris-fondo: #ecf0f1;
      --blanco: #ffffff;
      --verde: #27ae60;
      --rojo: #e74c3c;
      --naranja: #f39c12;
    }

    body {
      background: linear-gradient(135deg, var(--gris-fondo) 0%, var(--blanco) 100%);
      font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
      min-height: 100vh;
    }

    .sidebar {
      background: linear-gradient(180deg, var(--azul-primario) 0%, var(--azul-secundario) 100%);
      min-height: 100vh;
      color: var(--blanco);
      box-shadow: 2px 0 10px rgba(0,0,0,0.1);
    }


    .sidebar a {
      color: var(--blanco);
      text-decoration: none;
      display: block;
      padding: 12px 20px;
      border-radius: 8px;
      margin-bottom: 8px;
      transition: all 0.3s ease;
      border-left: 3px solid transparent;
    }

    .sidebar a:hover, .sidebar a.active {
      background-color: rgba(255,255,255,0.1);
      border-left: 3px solid var(--azul-claro);
      transform: translateX(5px);
    }

    .sidebar h4 {
      color: var(--blanco);
      font-weight: 600;
      padding: 20px 0;
      border-bottom: 1px solid rgba(255,255,255,0.1);
    }

    .content {
      padding: 30px;
      background-color: var(--gris-fondo);
      position: relative;
    }

    .logos-container {
      position: absolute;
      top: 20px;
      right: 30px;
      display: flex;
      gap: 15px;
      align-items: center;
      z-index: 1000;
    }

    .logo {
      height: 60px;
      width: auto;
      transition: transform 0.3s ease;
    }

    .logo:hover {
      transform: scale(1.05);
    }

    .card-stat {
      background: linear-gradient(135deg, var(--blanco) 0%, #f8f9fa 100%);
      border: none;
      border-radius: 15px;
      box-shadow: 0 4px 15px rgba(0,0,0,0.1);
      transition: all 0.3s ease;
      border-left: 4px solid var(--azul-claro);
      height: 100%;
    }

    .card-stat:hover {
      transform: translateY(-5px);
      box-shadow: 0 8px 25px rgba(0,0,0,0.15);
    }

    .card-stat .card-body {
      padding: 20px 15px;
    }

    .card-stat h3 {
      color: var(--azul-primario);
      font-weight: 700;
      font-size: 1.8rem;
      margin-bottom: 0.5rem;
    }

    .card-stat p {
      color: var(--gris-medio);
      font-weight: 500;
      font-size: 0.9rem;
      margin-bottom: 0;
    }

    .card {
      border: none;
      border-radius: 12px;
      box-shadow: 0 4px 15px rgba(0,0,0,0.08);
      margin-bottom: 25px;
      background: var(--blanco);
    }

    .card-header {
      background: linear-gradient(135deg, var(--azul-primario) 0%, var(--azul-secundario) 100%);
      color: var(--blanco);
      border-radius: 12px 12px 0 0 !important;
      padding: 20px 25px;
      border: none;
    }

    .card-header h5, .card-header h6 {
      margin: 0;
      font-weight: 600;
    }

    .btn-primary {
      background: linear-gradient(135deg, var(--azul-claro) 0%, var(--azul-hover) 100%);
      border: none;
      border-radius: 8px;
      padding: 10px 25px;
      font-weight: 600;
      transition: all 0.3s ease;
    }

    .btn-primary:hover {
      transform: translateY(-2px);
      box-shadow: 0 5px 15px rgba(52, 152, 219, 0.4);
    }

    .btn-outline-primary {
      border: 2px solid var(--azul-claro);
      color: var(--azul-claro);
      border-radius: 8px;
      padding: 8px 20px;
      font-weight: 600;
      transition: all 0.3s ease;
    }

    .btn-outline-primary:hover {
      background-color: var(--azul-claro);
      color: var(--blanco);
      transform: translateY(-2px);
    }

    .table {
      background: var(--blanco);
      border-radius: 10px;
      overflow: hidden;
      box-shadow: 0 2px 10px rgba(0,0,0,0.05);
    }

    .table thead {
      background: linear-gradient(135deg, var(--azul-primario) 0%, var(--azul-secundario) 100%);
      color: var(--blanco);
    }

    .table th {
      border: none;
      padding: 15px 12px;
      font-weight: 600;
    }

    .table td {
      padding: 12px;
      border-color: #f1f2f6;
      vertical-align: middle;
    }

    .table-hover tbody tr:hover {
      background-color: rgba(52, 152, 219, 0.05);
      transform: scale(1.01);
      transition: all 0.2s ease;
    }

    .badge {
      padding: 8px 12px;
      border-radius: 6px;
      font-weight: 600;
    }

    .badge-success {
      background: linear-gradient(135deg, var(--verde) 0%, #2ecc71 100%);
    }

    .badge-danger {
      background: linear-gradient(135deg, var(--rojo) 0%, #c0392b 100%);
    }

    .badge-warning {
      background: linear-gradient(135deg, var(--naranja) 0%, #f1c40f 100%);
      color: var(--blanco);
    }

    .badge-primary {
      background: linear-gradient(135deg, var(--azul-claro) 0%, var(--azul-hover) 100%);
    }

    .badge-info {
      background: linear-gradient(135deg, #1abc9c 0%, #16a085 100%);
    }

    .resumen-liberacion {
      border-radius: 15px;
      padding: 25px;
      color: var(--blanco);
      text-align: center;
      box-shadow: 0 4px 15px rgba(0,0,0,0.1);
      transition: all 0.3s ease;
    }

    .resumen-liberacion:hover {
      transform: translateY(-3px);
      box-shadow: 0 6px 20px rgba(0,0,0,0.15);
    }

    .resumen-tutorias {
      background: linear-gradient(135deg, var(--verde) 0%, #2ecc71 100%);
    }

    .resumen-academicos {
      background: linear-gradient(135deg, var(--azul-claro) 0%, var(--azul-hover) 100%);
    }

    .resumen-liberacion h3 {
      font-size: 2.5rem;
      font-weight: 700;
      margin-bottom: 0.5rem;
    }

    .modal-header {
      background: linear-gradient(135deg, var(--azul-primario) 0%, var(--azul-secundario) 100%);
      color: var(--blanco);
      border-radius: 12px 12px 0 0;
    }

    .modal-title {
      font-weight: 600;
    }

    .form-control, .form-select {
      border: 2px solid #e9ecef;
      border-radius: 8px;
      padding: 10px 15px;
      transition: all 0.3s ease;
    }

    .form-control:focus, .form-select:focus {
      border-color: var(--azul-claro);
      box-shadow: 0 0 0 0.2rem rgba(52, 152, 219, 0.25);
    }

    .nav-tabs .nav-link {
      color: var(--gris-medio);
      font-weight: 600;
      border: none;
      padding: 12px 25px;
    }
    .logos-container {
  position: absolute;
  top: 20px;
  right: 30px;
  display: flex;
  gap: 20px;
  align-items: center;
  z-index: 1000;
}

.logo-tecnm {
  height: 80px;
  width: auto;
  transition: transform 0.3s ease;
  filter: drop-shadow(0 2px 4px rgba(0,0,0,0.1));
}

.logo-equip {
  height: 50px;
  width: auto;
  transition: transform 0.3s ease;
  opacity: 0.8;
}

.logo-tecnm:hover, .logo-equip:hover {
  transform: scale(1.05);
}

    .nav-tabs .nav-link.active {
      color: var(--azul-claro);
      border-bottom: 3px solid var(--azul-claro);
      background: transparent;
    }

    .password-toggle {
      border: 2px solid #e9ecef;
      border-left: none;
      border-radius: 0 8px 8px 0;
    }

    .alumno-liberado-tutorias {
      background: linear-gradient(135deg, rgba(39, 174, 96, 0.1) 0%, rgba(46, 204, 113, 0.05) 100%) !important;
    }

    .alumno-liberado-academicos {
      background: linear-gradient(135deg, rgba(52, 152, 219, 0.1) 0%, rgba(41, 128, 185, 0.05) 100%) !important;
    }

    .alumno-liberado-ambos {
      background: linear-gradient(135deg, rgba(155, 89, 182, 0.1) 0%, rgba(142, 68, 173, 0.05) 100%) !important;
    }

    h1, h2, h3, h4, h5, h6 {
      color: var(--azul-primario);
      font-weight: 600;
    }

    .text-warning {
      color: var(--naranja) !important;
    }

    .text-primary {
      color: var(--azul-claro) !important;
    }

    .text-success {
      color: var(--verde) !important;
    }

    .text-danger {
      color: var(--rojo) !important;
    }
  </style>
</head>
<body>

<div class="d-flex">
  <!-- Sidebar -->
  <div class="sidebar p-3">
    <h4 class="text-center mb-4"><i class="fas fa-user-shield me-2"></i>Panel Coordinador</h4>
    <a href="?pagina=inicio" class="<?php echo $pagina_actual == 'inicio' ? 'active' : ''; ?>">
      <i class="fas fa-home me-2"></i>Inicio
    </a>
    <a href="?pagina=gestion_alumnos" class="<?php echo $pagina_actual == 'gestion_alumnos' ? 'active' : ''; ?>">
      <i class="fas fa-user-graduate me-2"></i>Gestión de Alumnos
    </a>
    <a href="?pagina=gestion_docentes" class="<?php echo $pagina_actual == 'gestion_docentes' ? 'active' : ''; ?>">
      <i class="fas fa-chalkboard-teacher me-2"></i>Gestión de Docentes
    </a>
    <a href="?pagina=asignar_puntos" class="<?php echo $pagina_actual == 'asignar_puntos' ? 'active' : ''; ?>">
      <i class="fas fa-star me-2"></i>Asignar Puntos
    </a>
    <a href="?pagina=ver_calificaciones" class="<?php echo $pagina_actual == 'ver_calificaciones' ? 'active' : ''; ?>">
      <i class="fas fa-chart-bar me-2"></i>Ver Calificaciones
    </a>
    <a href="?pagina=configurar_puntos" class="<?php echo $pagina_actual == 'configurar_puntos' ? 'active' : ''; ?>">
      <i class="fas fa-cog me-2"></i>Configurar Puntos
    </a>
    <a href="logout.php" class="mt-5 text-danger">
      <i class="fas fa-sign-out-alt me-2"></i>Cerrar sesión
    </a>
  </div>

  <!-- Contenido principal -->
 <div class="content flex-grow-1">
    <!-- Logos en la esquina superior derecha -->
    <div class="logos-container">
      <img src="assets/images/tecnm.png" alt="TecNM" class="logo-tecnm">
      <img src="assets/images/logoequip.png" alt="Equipo" class="logo-equip">
    </div>

    <div class="d-flex justify-content-between align-items-center mb-4">
      <div>
        <h3 class="mb-1">Bienvenida, <span class="text-primary"><?php echo $coordinador['nombre']; ?></span></h3>
        <p class="text-muted mb-0"><i class="fas fa-user-tie me-2"></i>Coordinadora del Sistema</p>
      </div>
    </div>

    <hr class="my-4">

    <?php if ($pagina_actual == 'inicio'): ?>
      <!-- Página de Inicio -->
      <div class="row mb-4">
        <div class="col-md-2 mb-4">
          <div class="card card-stat text-center">
            <div class="card-body">
              <i class="fas fa-user-graduate fa-2x text-primary mb-3"></i>
              <h3 class="text-primary"><?php echo $total_alumnos['total']; ?></h3>
              <p class="text-muted mb-0">Total Alumnos</p>
            </div>
          </div>
        </div>
        <div class="col-md-2 mb-4">
          <div class="card card-stat text-center">
            <div class="card-body">
              <i class="fas fa-chalkboard-teacher fa-2x text-success mb-3"></i>
              <h3 class="text-success"><?php echo $total_docentes['total']; ?></h3>
              <p class="text-muted mb-0">Total Docentes</p>
            </div>
          </div>
        </div>
        <div class="col-md-2 mb-4">
          <div class="card card-stat text-center">
            <div class="card-body">
              <i class="fas fa-book fa-2x text-info mb-3"></i>
              <h3 class="text-info"><?php echo $total_materias['total']; ?></h3>
              <p class="text-muted mb-0">Total Materias</p>
            </div>
          </div>
        </div>
        <div class="col-md-2 mb-4">
          <div class="card card-stat text-center">
            <div class="card-body">
              <i class="fas fa-check-circle fa-2x text-success mb-3"></i>
              <h3 class="text-success"><?php echo $tutorias_liberados; ?></h3>
              <p class="text-muted mb-0">Liberados Tutorías</p>
            </div>
          </div>
        </div>
        <div class="col-md-2 mb-4">
          <div class="card card-stat text-center">
            <div class="card-body">
              <i class="fas fa-graduation-cap fa-2x text-primary mb-3"></i>
              <h3 class="text-primary"><?php echo $academicos_liberados; ?></h3>
              <p class="text-muted mb-0">Liberados Académicos</p>
            </div>
          </div>
        </div>
        <div class="col-md-2 mb-4">
          <div class="card card-stat text-center">
            <div class="card-body">
              <i class="fas fa-check-circle fa-2x text-success mb-3"></i>
              <h3 class="text-success"><?php echo $total_materias['total']; ?></h3>
              <p class="text-muted mb-0">Total Materias</p>
            </div>
          </div>
        </div>
      </div>

      <div class="row">
        <div class="col-md-6 mb-4">
          <div class="card">
            <div class="card-header">
              <h6 class="mb-0 text-white"><i class="fas fa-bolt me-2"></i>Acciones Rápidas</h6>
            </div>
            <div class="card-body">
              <div class="d-grid gap-2">
                <a href="?pagina=gestion_alumnos" class="btn btn-primary btn-lg">
                  <i class="fas fa-user-graduate me-2"></i>Gestionar Alumnos
                </a>
                <a href="?pagina=gestion_docentes" class="btn btn-outline-primary btn-lg">
                  <i class="fas fa-chalkboard-teacher me-2"></i>Gestionar Docentes
                </a>
                <a href="?pagina=asignar_puntos" class="btn btn-outline-primary btn-lg">
                  <i class="fas fa-star me-2"></i>Asignar Puntos
                </a>
                <a href="?pagina=ver_calificaciones" class="btn btn-outline-primary btn-lg">
                  <i class="fas fa-chart-bar me-2"></i>Ver Calificaciones
                </a>
                <a href="?pagina=configurar_puntos" class="btn btn-outline-primary btn-lg">
                  <i class="fas fa-cog me-2"></i>Configurar Puntos
                </a>
              </div>
            </div>
          </div>
        </div>
        <div class="col-md-6 mb-4">
          <div class="card">
            <div class="card-header">
              <h6 class="mb-0 text-white"><i class="fas fa-info-circle me-2"></i>Información del Sistema</h6>
            </div>
            <div class="card-body">
              <p><strong><i class="fas fa-user-tie me-2 text-primary"></i>Coordinadora:</strong> <?php echo $coordinador['nombre']; ?></p>
              <p><strong><i class="fas fa-envelope me-2 text-primary"></i>Correo:</strong> <?php echo $coordinador['correo_institucional']; ?></p>
              <p><strong><i class="fas fa-cogs me-2 text-primary"></i>Sistema:</strong> Tutorías Académicas</p>
              <p><strong><i class="fas fa-bullseye me-2 text-primary"></i>Metas de Liberación:</strong></p>
              <ul class="mb-0">
                <li><span class="text-success">●</span> Tutorías: 1000 puntos</li>
                <li><span class="text-primary">●</span> Académicos: 2000 puntos</li>
              </ul>
            </div>
          </div>
        </div>
      </div>

    <?php elseif ($pagina_actual == 'gestion_alumnos'): ?>
      <!-- Gestión de Alumnos -->
      <div class="card">
        <div class="card-header">
          <h5 class="mb-0 text-white"><i class="fas fa-user-graduate me-2"></i>Gestión de Alumnos</h5>
        </div>
        <div class="card-body">
          <?php if (isset($mensaje_exito)): ?>
            <div class="alert alert-success d-flex align-items-center">
              <i class="fas fa-check-circle me-2"></i>
              <?php echo $mensaje_exito; ?>
            </div>
          <?php endif; ?>
          <?php if (isset($mensaje_error)): ?>
            <div class="alert alert-danger d-flex align-items-center">
              <i class="fas fa-exclamation-circle me-2"></i>
              <?php echo $mensaje_error; ?>
            </div>
          <?php endif; ?>

          <!-- Resumen de Liberación -->
          <div class="row mb-4">
            <div class="col-md-6">
              <div class="resumen-liberacion resumen-tutorias">
                <i class="fas fa-check-circle fa-3x mb-3"></i>
                <h3 class="mb-1"><?php echo $total_tutorias_liberados; ?></h3>
                <p class="mb-0">Alumnos Liberados en Tutorías</p>
                <small>Meta: 1000 puntos</small>
              </div>
            </div>
            <div class="col-md-6">
              <div class="resumen-liberacion resumen-academicos">
                <i class="fas fa-graduation-cap fa-3x mb-3"></i>
                <h3 class="mb-1"><?php echo $total_academicos_liberados; ?></h3>
                <p class="mb-0">Alumnos Liberados en Académicos</p>
                <small>Meta: 2000 puntos</small>
              </div>
            </div>
          </div>

          <!-- Botón para abrir modal de agregar alumno -->
          <div class="mb-4">
            <button type="button" class="btn btn-primary btn-lg" data-bs-toggle="modal" data-bs-target="#modalAgregarAlumno">
              <i class="fas fa-plus-circle me-2"></i>Agregar Nuevo Alumno
            </button>
          </div>

          <!-- Lista de alumnos -->
          <h6 class="mb-3"><i class="fas fa-list me-2"></i>Lista de Alumnos Registrados</h6>
          <?php if (!empty($alumnos)): ?>
            <div class="table-responsive">
              <table class="table table-hover">
                <thead>
                  <tr>
                    <th>Matrícula</th>
                    <th>Nombre</th>
                    <th>Correo</th>
                    <th>Carrera</th>
                    <th>Semestre</th>
                    <th>Puntos Académicos</th>
                    <th>Puntos Tutorías</th>
                    <th>Estado</th>
                    <th>Liberación</th>
                    <th>Acciones</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($alumnos as $alumno): ?>
                    <?php
                    $clase_fila = '';
                    if ($alumno['liberado_tutorias'] && $alumno['liberado_academicos']) {
                        $clase_fila = 'alumno-liberado-ambos';
                    } elseif ($alumno['liberado_tutorias']) {
                        $clase_fila = 'alumno-liberado-tutorias';
                    } elseif ($alumno['liberado_academicos']) {
                        $clase_fila = 'alumno-liberado-academicos';
                    }
                    ?>
                    <tr class="<?php echo $clase_fila; ?>">
                      <td><strong><?php echo $alumno['matricula']; ?></strong></td>
                      <td><?php echo $alumno['nombre']; ?></td>
                      <td><?php echo $alumno['correo_institucional']; ?></td>
                      <td><?php echo $alumno['carrera']; ?></td>
                      <td><?php echo $alumno['semestre']; ?></td>
                      <td>
                        <span class="badge <?php echo $alumno['liberado_academicos'] ? 'badge-success' : 'badge-primary'; ?>">
                          <?php echo $alumno['puntos_academicos'] ?? 0; ?>
                          <?php if ($alumno['liberado_academicos']): ?>
                            <i class="fas fa-check ms-1"></i>
                          <?php endif; ?>
                        </span>
                      </td>
                      <td>
                        <span class="badge <?php echo $alumno['liberado_tutorias'] ? 'badge-success' : 'badge-success'; ?>">
                          <?php echo $alumno['puntos_tutorias'] ?? 0; ?>
                          <?php if ($alumno['liberado_tutorias']): ?>
                            <i class="fas fa-check ms-1"></i>
                          <?php endif; ?>
                        </span>
                      </td>
                      <td>
                        <?php if ($alumno['activo']): ?>
                          <span class="badge badge-success">Activo</span>
                        <?php else: ?>
                          <span class="badge badge-danger">Inactivo</span>
                        <?php endif; ?>
                      </td>
                      <td>
                        <div class="d-flex flex-column gap-1">
                          <!-- Estado Tutorías -->
                          <?php if ($alumno['liberado_tutorias']): ?>
                            <span class="badge badge-success">
                              <small><i class="fas fa-check me-1"></i>Tutorías: LIBERADO</small>
                            </span>
                          <?php else: ?>
                            <span class="badge badge-warning">
                              <small><i class="fas fa-clock me-1"></i>Tutorías: PENDIENTE</small>
                              <?php 
                              $faltan_tutorias = max(0, 1000 - ($alumno['puntos_tutorias'] ?? 0));
                              if ($faltan_tutorias > 0) {
                                echo "<br><small>Faltan: T{$faltan_tutorias}</small>";
                              }
                              ?>
                            </span>
                          <?php endif; ?>

                          <!-- Estado Académicos -->
                          <?php if ($alumno['liberado_academicos']): ?>
                            <span class="badge badge-success">
                              <small><i class="fas fa-check me-1"></i>Académicos: LIBERADO</small>
                            </span>
                          <?php else: ?>
                            <span class="badge badge-warning">
                              <small><i class="fas fa-clock me-1"></i>Académicos: PENDIENTE</small>
                              <?php 
                              $faltan_academicos = max(0, 2000 - ($alumno['puntos_academicos'] ?? 0));
                              if ($faltan_academicos > 0) {
                                echo "<br><small>Faltan: A{$faltan_academicos}</small>";
                              }
                              ?>
                            </span>
                          <?php endif; ?>
                        </div>
                      </td>
                      <td>
                        <?php if ($alumno['activo']): ?>
                          <a href="?pagina=gestion_alumnos&eliminar_alumno=<?php echo $alumno['id_alumno']; ?>" 
                             class="btn btn-sm btn-outline-danger" 
                             onclick="return confirm('¿Estás seguro de eliminar este alumno?')">
                            <i class="fas fa-trash me-1"></i>Eliminar
                          </a>
                        <?php endif; ?>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php else: ?>
            <div class="alert alert-info">
              <i class="fas fa-info-circle me-2"></i>
              <p class="mb-0">No hay alumnos registrados.</p>
            </div>
          <?php endif; ?>
        </div>
      </div>

    <?php elseif ($pagina_actual == 'gestion_docentes'): ?>
      <!-- Gestión de Docentes -->
      <div class="card">
        <div class="card-header">
          <h5 class="mb-0 text-white"><i class="fas fa-chalkboard-teacher me-2"></i>Gestión de Docentes</h5>
        </div>
        <div class="card-body">
          <?php if (isset($mensaje_exito)): ?>
            <div class="alert alert-success d-flex align-items-center">
              <i class="fas fa-check-circle me-2"></i>
              <?php echo $mensaje_exito; ?>
            </div>
          <?php endif; ?>
          <?php if (isset($mensaje_error)): ?>
            <div class="alert alert-danger d-flex align-items-center">
              <i class="fas fa-exclamation-circle me-2"></i>
              <?php echo $mensaje_error; ?>
            </div>
          <?php endif; ?>

          <!-- Botón para abrir modal de agregar docente -->
          <div class="mb-4">
            <button type="button" class="btn btn-primary btn-lg" data-bs-toggle="modal" data-bs-target="#modalAgregarDocente">
              <i class="fas fa-plus-circle me-2"></i>Agregar Nuevo Docente
            </button>
          </div>

          <!-- Lista de docentes -->
          <h6 class="mb-3"><i class="fas fa-list me-2"></i>Lista de Docentes Registrados</h6>
          <?php if (!empty($docentes)): ?>
            <div class="table-responsive">
              <table class="table table-hover">
                <thead>
                  <tr>
                    <th>Nombre</th>
                    <th>Correo</th>
                    <th>Especialidad</th>
                    <th>Teléfono</th>
                    <th>Estado</th>
                    <th>Acciones</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($docentes as $docente): ?>
                    <tr>
                      <td><?php echo $docente['nombre']; ?></td>
                      <td><?php echo $docente['correo_institucional']; ?></td>
                      <td><?php echo $docente['especialidad']; ?></td>
                      <td><?php echo $docente['telefono'] ?: 'N/A'; ?></td>
                      <td>
                        <?php if ($docente['activo']): ?>
                          <span class="badge badge-success">Activo</span>
                        <?php else: ?>
                          <span class="badge badge-danger">Inactivo</span>
                        <?php endif; ?>
                      </td>
                      <td>
                        <?php if ($docente['activo']): ?>
                          <a href="?pagina=gestion_docentes&eliminar_docente=<?php echo $docente['id_docente']; ?>" 
                             class="btn btn-sm btn-outline-danger" 
                             onclick="return confirm('¿Estás seguro de eliminar este docente?')">
                            <i class="fas fa-trash me-1"></i>Eliminar
                          </a>
                        <?php endif; ?>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php else: ?>
            <div class="alert alert-info">
              <i class="fas fa-info-circle me-2"></i>
              <p class="mb-0">No hay docentes registrados.</p>
            </div>
          <?php endif; ?>
        </div>
      </div>

    <?php elseif ($pagina_actual == 'asignar_puntos'): ?>
      <!-- Asignar Puntos Individuales -->
      <div class="card">
        <div class="card-header">
          <h5 class="mb-0 text-white"><i class="fas fa-star me-2"></i>Asignar Puntos Individuales a Alumnos</h5>
        </div>
        <div class="card-body">
          <?php if (isset($mensaje_exito)): ?>
            <div class="alert alert-success d-flex align-items-center">
              <i class="fas fa-check-circle me-2"></i>
              <?php echo $mensaje_exito; ?>
            </div>
          <?php endif; ?>
          <?php if (isset($mensaje_error)): ?>
            <div class="alert alert-danger d-flex align-items-center">
              <i class="fas fa-exclamation-circle me-2"></i>
              <?php echo $mensaje_error; ?>
            </div>
          <?php endif; ?>

          <!-- Formulario para asignar puntos -->
          <div class="card mb-4">
            <div class="card-header bg-light">
              <h6 class="mb-0 text-white"><i class="fas fa-plus-circle me-2"></i>Asignar Puntos a Alumno</h6>
            </div>
            <div class="card-body">
              <form method="POST">
                <div class="row">
                  <div class="col-md-4">
                    <div class="mb-3">
                      <label class="form-label">Seleccionar Alumno</label>
                      <select name="id_alumno" class="form-select" required>
                        <option value="">Seleccionar alumno...</option>
                        <?php foreach ($alumnos as $alumno): ?>
                          <option value="<?php echo $alumno['id_alumno']; ?>">
                            <?php echo $alumno['nombre'] . ' - ' . $alumno['matricula'] . ' (' . $alumno['carrera'] . ' ' . $alumno['semestre'] . '°)' . ' - Grupo: ' . $alumno['grupo']; ?>
                          </option>
                        <?php endforeach; ?>
                      </select>
                    </div>
                  </div>
                  <div class="col-md-4">
                    <div class="mb-3">
                      <label class="form-label">Tipo de Punto</label>
                      <select name="id_punto" class="form-select" required>
                        <option value="">Seleccionar punto...</option>
                        <?php foreach ($puntos_academicos as $punto): ?>
                          <option value="<?php echo $punto['id_punto']; ?>" data-puntos="<?php echo $punto['puntos']; ?>">
                            <?php echo $punto['nombre_punto'] . ' (' . $punto['puntos'] . ' pts) - ' . ucfirst($punto['tipo']); ?>
                          </option>
                        <?php endforeach; ?>
                      </select>
                    </div>
                  </div>
                  <div class="col-md-4">
                    <div class="mb-3">
                      <label class="form-label">Fecha de Asignación</label>
                      <input type="date" name="fecha_asignacion" class="form-control" value="<?php echo date('Y-m-d'); ?>" required>
                    </div>
                  </div>
                </div>
                <div class="row">
                  <div class="col-md-12">
                    <div class="mb-3">
                      <label class="form-label">Comentarios (Opcional)</label>
                      <textarea name="comentarios" class="form-control" rows="3" placeholder="Observaciones sobre la asignación de puntos..."></textarea>
                      <small class="text-muted">Nota: Los comentarios se guardarán solo si la base de datos los soporta</small>
                    </div>
                  </div>
                </div>
                <button type="submit" name="asignar_puntos" class="btn btn-primary">
                  <i class="fas fa-star me-2"></i>Asignar Puntos
                </button>
              </form>
            </div>
          </div>

          <!-- Historial de puntos asignados -->
          <h6 class="mb-3"><i class="fas fa-history me-2"></i>Historial de Puntos Asignados</h6>
          <?php if (!empty($historial_puntos)): ?>
            <div class="table-responsive">
              <table class="table table-hover">
                <thead>
                  <tr>
                    <th>Alumno</th>
                    <th>Matrícula</th>
                    <th>Punto</th>
                    <th>Tipo</th>
                    <th>Puntos Asignados</th>
                    <th>Fecha</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($historial_puntos as $historial): ?>
                    <tr>
                      <td><?php echo $historial['alumno_nombre']; ?></td>
                      <td><strong><?php echo $historial['matricula']; ?></strong></td>
                      <td><?php echo $historial['nombre_punto']; ?></td>
                      <td>
                        <span class="badge <?php echo $historial['tipo'] == 'academico' ? 'badge-info' : 'badge-success'; ?>">
                          <?php echo ucfirst($historial['tipo']); ?>
                        </span>
                      </td>
                      <td>
                        <span class="badge badge-primary"><?php echo $historial['puntos_obtenidos']; ?> pts</span>
                      </td>
                      <td><?php echo date('d/m/Y', strtotime($historial['fecha_registro'])); ?></td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php else: ?>
            <div class="alert alert-info">
              <i class="fas fa-info-circle me-2"></i>
              <p class="mb-0">No hay historial de puntos asignados.</p>
            </div>
          <?php endif; ?>
        </div>
      </div>

    <?php elseif ($pagina_actual == 'ver_calificaciones'): ?>
      <!-- Ver Calificaciones -->
      <div class="card">
        <div class="card-header">
          <h5 class="mb-0 text-white"><i class="fas fa-chart-bar me-2"></i>Calificaciones del Sistema</h5>
        </div>
        <div class="card-body">
          <ul class="nav nav-tabs mb-4" id="calificacionesTab" role="tablist">
            <li class="nav-item" role="presentation">
              <button class="nav-link active" id="individuales-tab" data-bs-toggle="tab" data-bs-target="#individuales" type="button" role="tab">
                <i class="fas fa-user me-2"></i>Calificaciones Individuales
              </button>
            </li>
            <li class="nav-item" role="presentation">
              <button class="nav-link" id="grupales-tab" data-bs-toggle="tab" data-bs-target="#grupales" type="button" role="tab">
                <i class="fas fa-users me-2"></i>Promedios Grupales
              </button>
            </li>
          </ul>

          <div class="tab-content" id="calificacionesTabContent">
            <!-- Tab Individuales -->
            <div class="tab-pane fade show active" id="individuales" role="tabpanel">
              <?php if (!empty($calificaciones)): ?>
                <div class="table-responsive">
                  <table class="table table-hover">
                    <thead>
                      <tr>
                        <th>Alumno</th>
                        <th>Matrícula</th>
                        <th>Materia</th>
                        <th>Docente</th>
                        <th>Calificación</th>
                        <th>Periodo</th>
                        <th>Fecha</th>
                      </tr>
                    </thead>
                    <tbody>
                      <?php foreach ($calificaciones as $calif): ?>
                        <tr>
                          <td><?php echo $calif['alumno_nombre']; ?></td>
                          <td><strong><?php echo $calif['matricula']; ?></strong></td>
                          <td><?php echo $calif['materia_nombre']; ?></td>
                          <td><?php echo $calif['docente_nombre']; ?></td>
                          <td>
                            <span class="badge <?php echo $calif['calificacion'] >= 60 ? 'badge-success' : 'badge-danger'; ?>">
                              <?php echo $calif['calificacion']; ?>
                            </span>
                          </td>
                          <td><?php echo $calif['periodo']; ?></td>
                          <td><?php echo date('d/m/Y', strtotime($calif['fecha_registro'])); ?></td>
                        </tr>
                      <?php endforeach; ?>
                    </tbody>
                  </table>
                </div>
              <?php else: ?>
                <div class="alert alert-info">
                  <i class="fas fa-info-circle me-2"></i>
                  <p class="mb-0">No hay calificaciones individuales registradas.</p>
                </div>
              <?php endif; ?>
            </div>

            <!-- Tab Grupales -->
            <div class="tab-pane fade" id="grupales" role="tabpanel">
              <?php if (!empty($promedios_grupo)): ?>
                <div class="table-responsive">
                  <table class="table table-hover">
                    <thead>
                      <tr>
                        <th>Materia</th>
                        <th>Docente</th>
                        <th>Promedio</th>
                        <th>Semestre</th>
                        <th>Periodo</th>
                        <th>Estado</th>
                      </tr>
                    </thead>
                    <tbody>
                      <?php foreach ($promedios_grupo as $promedio): ?>
                        <tr>
                          <td><?php echo $promedio['materia_nombre']; ?></td>
                          <td><?php echo $promedio['docente_nombre']; ?></td>
                          <td>
                            <span class="badge <?php echo $promedio['promedio'] >= 60 ? 'badge-success' : 'badge-danger'; ?>">
                              <?php echo $promedio['promedio']; ?>
                            </span>
                          </td>
                          <td><?php echo $promedio['semestre']; ?> Semestre</td>
                          <td><?php echo $promedio['periodo']; ?></td>
                          <td>
                            <?php if ($promedio['promedio'] >= 60): ?>
                              <span class="text-success">Aprobado</span>
                            <?php else: ?>
                              <span class="text-danger">Reprobado</span>
                            <?php endif; ?>
                          </td>
                        </tr>
                      <?php endforeach; ?>
                    </tbody>
                  </table>
                </div>
              <?php else: ?>
                <div class="alert alert-info">
                  <i class="fas fa-info-circle me-2"></i>
                  <p class="mb-0">No hay promedios grupales registrados.</p>
                </div>
              <?php endif; ?>
            </div>
          </div>
        </div>
      </div>

    <?php elseif ($pagina_actual == 'configurar_puntos'): ?>
      <!-- Configurar Puntos -->
      <div class="card">
        <div class="card-header">
          <h5 class="mb-0 text-white"><i class="fas fa-cog me-2"></i>Configurar Puntos Académicos y de Tutorías</h5>
        </div>
        <div class="card-body">
          <?php if (isset($mensaje_exito)): ?>
            <div class="alert alert-success d-flex align-items-center">
              <i class="fas fa-check-circle me-2"></i>
              <?php echo $mensaje_exito; ?>
            </div>
          <?php endif; ?>
          <?php if (isset($mensaje_error)): ?>
            <div class="alert alert-danger d-flex align-items-center">
              <i class="fas fa-exclamation-circle me-2"></i>
              <?php echo $mensaje_error; ?></div>
          <?php endif; ?>

          <!-- Formulario para agregar punto -->
          <div class="card mb-4">
            <div class="card-header bg-light">
              <h6 class="mb-0 text-white"><i class="fas fa-plus-circle me-2"></i>Agregar Nuevo Punto</h6>
            </div>
            <div class="card-body">
              <form method="POST">
                <div class="row">
                  <div class="col-md-4">
                    <div class="mb-3">
                      <label class="form-label">Nombre del Punto</label>
                      <input type="text" name="nombre" class="form-control" required placeholder="Ej: Asistencia a conferencia">
                    </div>
                  </div>
                  <div class="col-md-4">
                    <div class="mb-3">
                      <label class="form-label">Descripción</label>
                      <input type="text" name="descripcion" class="form-control" required placeholder="Ej: Participación en conferencia institucional">
                    </div>
                  </div>
                  <div class="col-md-2">
                    <div class="mb-3">
                      <label class="form-label">Puntos</label>
                      <input type="number" name="puntos" class="form-control" required min="1" max="100">
                    </div>
                  </div>
                  <div class="col-md-2">
                    <div class="mb-3">
                      <label class="form-label">Tipo</label>
                      <select name="tipo" class="form-select" required>
                        <option value="academico">Académico</option>
                        <option value="tutoria">Tutoría</option>
                      </select>
                    </div>
                  </div>
                </div>
                <button type="submit" name="agregar_punto" class="btn btn-primary">
                  <i class="fas fa-plus-circle me-2"></i>Agregar Punto
                </button>
              </form>
            </div>
          </div>

          <!-- Lista de puntos -->
          <h6 class="mb-3"><i class="fas fa-list me-2"></i>Puntos Configurados</h6>
          <?php if (!empty($puntos_academicos)): ?>
            <div class="table-responsive">
              <table class="table table-hover">
                <thead>
                  <tr>
                    <th>Nombre</th>
                    <th>Descripción</th>
                    <th>Puntos</th>
                    <th>Tipo</th>
                    <th>Acciones</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($puntos_academicos as $punto): ?>
                    <tr>
                      <td><?php echo $punto['nombre_punto']; ?></td>
                      <td><?php echo $punto['descripcion']; ?></td>
                      <td>
                        <span class="badge badge-primary"><?php echo $punto['puntos']; ?> pts</span>
                      </td>
                      <td>
                        <span class="badge <?php echo $punto['tipo'] == 'academico' ? 'badge-info' : 'badge-success'; ?>">
                          <?php echo ucfirst($punto['tipo']); ?>
                        </span>
                      </td>
                      <td>
                        <a href="?pagina=configurar_puntos&eliminar_punto=<?php echo $punto['id_punto']; ?>" 
                           class="btn btn-sm btn-outline-danger" 
                           onclick="return confirm('¿Estás seguro de eliminar este punto?')">
                          <i class="fas fa-trash me-1"></i>Eliminar
                        </a>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php else: ?>
            <div class="alert alert-info">
              <i class="fas fa-info-circle me-2"></i>
              <p class="mb-0">No hay puntos configurados.</p>
            </div>
          <?php endif; ?>
        </div>
      </div>

    <?php endif; ?>
  </div>
</div>

<!-- Modal para Agregar Alumno -->
<div class="modal fade" id="modalAgregarAlumno" tabindex="-1" aria-labelledby="modalAgregarAlumnoLabel" aria-hidden="true">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="modalAgregarAlumnoLabel"><i class="fas fa-user-plus me-2"></i>Agregar Nuevo Alumno</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <form method="POST">
        <div class="modal-body">
          <div class="row">
            <div class="col-md-6">
              <div class="mb-3">
                <label class="form-label">Matrícula</label>
                <input type="text" name="matricula" class="form-control" required>
              </div>
            </div>
            <div class="col-md-6">
              <div class="mb-3">
                <label class="form-label">Nombre Completo</label>
                <input type="text" name="nombre" class="form-control" required>
              </div>
            </div>
          </div>
          <div class="row">
            <div class="col-md-6">
              <div class="mb-3">
                <label class="form-label">Correo Institucional</label>
                <input type="email" name="correo" class="form-control" required>
              </div>
            </div>
            <div class="col-md-6">
              <div class="mb-3">
                <label class="form-label">Contraseña</label>
                <div class="input-group">
                  <input type="password" name="contrasena" class="form-control" required placeholder="Ingresar contraseña">
                  <button type="button" class="btn btn-outline-secondary password-toggle" onclick="togglePassword(this)">
                    <i class="fas fa-eye"></i>
                  </button>
                </div>
                <small class="text-muted">Contraseña inicial para el alumno</small>
              </div>
            </div>
          </div>
          <div class="row">
            <div class="col-md-6">
              <div class="mb-3">
                <label class="form-label">Carrera</label>
                <input type="text" name="carrera" class="form-control" required>
              </div>
            </div>
            <div class="col-md-6">
              <div class="mb-3">
                <label class="form-label">Semestre</label>
                <select name="semestre" class="form-select" required>
                  <?php for ($i = 1; $i <= 8; $i++): ?>
                    <option value="<?php echo $i; ?>"><?php echo $i; ?> Semestre</option>
                  <?php endfor; ?>
                </select>
              </div>
            </div>
          </div>
          <div class="row">
            <div class="col-md-6">
              <div class="mb-3">
                <label class="form-label">Grupo</label>
                <input type="text" name="grupo" class="form-control">
              </div>
            </div>
            <div class="col-md-6">
              <div class="mb-3">
                <label class="form-label">Teléfono</label>
                <input type="text" name="telefono" class="form-control">
              </div>
            </div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
            <i class="fas fa-times me-2"></i>Cancelar
          </button>
          <button type="submit" name="agregar_alumno" class="btn btn-primary">
            <i class="fas fa-save me-2"></i>Agregar Alumno
          </button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- Modal para Agregar Docente -->
<div class="modal fade" id="modalAgregarDocente" tabindex="-1" aria-labelledby="modalAgregarDocenteLabel" aria-hidden="true">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="modalAgregarDocenteLabel"><i class="fas fa-user-plus me-2"></i>Agregar Nuevo Docente</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <form method="POST">
        <div class="modal-body">
          <div class="row">
            <div class="col-md-6">
              <div class="mb-3">
                <label class="form-label">Nombre Completo</label>
                <input type="text" name="nombre" class="form-control" required>
              </div>
            </div>
            <div class="col-md-6">
              <div class="mb-3">
                <label class="form-label">Correo Institucional</label>
                <input type="email" name="correo" class="form-control" required>
              </div>
            </div>
          </div>
          <div class="row">
            <div class="col-md-6">
              <div class="mb-3">
                <label class="form-label">Especialidad</label>
                <input type="text" name="especialidad" class="form-control" required>
              </div>
            </div>
            <div class="col-md-6">
              <div class="mb-3">
                <label class="form-label">Contraseña</label>
                <div class="input-group">
                  <input type="password" name="contrasena" class="form-control" required placeholder="Ingresar contraseña">
                  <button type="button" class="btn btn-outline-secondary password-toggle" onclick="togglePassword(this)">
                    <i class="fas fa-eye"></i>
                  </button>
                </div>
                <small class="text-muted">Contraseña inicial para el docente</small>
              </div>
            </div>
          </div>
          <div class="row">
            <div class="col-md-6">
              <div class="mb-3">
                <label class="form-label">Teléfono</label>
                <input type="text" name="telefono" class="form-control">
              </div>
            </div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
            <i class="fas fa-times me-2"></i>Cancelar
          </button>
          <button type="submit" name="agregar_docente" class="btn btn-primary">
            <i class="fas fa-save me-2"></i>Agregar Docente
          </button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- Bootstrap JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<script>
// Función para mostrar/ocultar contraseña
function togglePassword(button) {
    const input = button.parentElement.querySelector('input');
    const icon = button.querySelector('i');
    if (input.type === 'password') {
        input.type = 'text';
        icon.className = 'fas fa-eye-slash';
    } else {
        input.type = 'password';
        icon.className = 'fas fa-eye';
    }
}

// Mostrar puntos al seleccionar un tipo de punto
document.addEventListener('DOMContentLoaded', function() {
    const selectPunto = document.querySelector('select[name="id_punto"]');
    if (selectPunto) {
        selectPunto.addEventListener('change', function() {
            const selectedOption = this.options[this.selectedIndex];
            const puntos = selectedOption.getAttribute('data-puntos');
            if (puntos) {
                // Aquí podrías mostrar los puntos en algún lugar si es necesario
                console.log('Puntos seleccionados:', puntos);
            }
        });
    }
});
</script>

</body>
</html>