<?php
session_start();
require_once 'config/database.php';

if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] != 'docente') {
    header("Location: login.php?tipo=docente");
    exit();
}

$docente_id = $_SESSION['docente_id'];
$pagina_actual = $_GET['pagina'] ?? 'inicio';

// Obtener datos del docente
$sql_docente = "SELECT u.nombre, u.correo_institucional, d.especialidad 
                FROM usuarios u 
                LEFT JOIN docentes d ON u.id_usuario = d.id_usuario 
                WHERE u.id_usuario = ?";
$stmt_docente = $pdo->prepare($sql_docente);
$stmt_docente->execute([$_SESSION['user_id']]);
$docente = $stmt_docente->fetch(PDO::FETCH_ASSOC);

// Obtener alumnos asignados como tutor
if ($pagina_actual == 'mis_alumnos') {
    $sql_alumnos_tutor = "SELECT a.id_alumno, u.matricula, u.nombre, a.carrera, a.semestre, a.grupo
                         FROM alumnos a
                         LEFT JOIN usuarios u ON a.id_usuario = u.id_usuario
                         WHERE u.activo = 1
                         ORDER BY a.semestre, u.nombre";
    $alumnos_tutor = $pdo->query($sql_alumnos_tutor)->fetchAll(PDO::FETCH_ASSOC);
}

// Obtener materias del docente
$materias_docente = [
    ['id' => 1, 'nombre' => 'Matemáticas Avanzadas'],
    ['id' => 2, 'nombre' => 'Programación Orientada a Objetos'],
    ['id' => 3, 'nombre' => 'Base de Datos'],
    ['id' => 4, 'nombre' => 'Ingeniería de Software']
];

// Obtener alumnos para registrar calificaciones
if ($pagina_actual == 'registrar_calificaciones') {
    $sql_alumnos = "SELECT a.id_alumno, u.matricula, u.nombre, a.carrera, a.semestre, a.grupo
                   FROM alumnos a
                   LEFT JOIN usuarios u ON a.id_usuario = u.id_usuario
                   WHERE u.activo = 1
                   ORDER BY a.semestre, a.grupo, u.nombre";
    $alumnos = $pdo->query($sql_alumnos)->fetchAll(PDO::FETCH_ASSOC);

    // Procesar registro de calificación individual
    if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['registrar_calificacion_individual'])) {
        $id_alumno = $_POST['id_alumno'];
        $id_materia = $_POST['id_materia'];
        $calificacion = $_POST['calificacion'];
        $periodo = $_POST['periodo'];
        $observaciones = $_POST['observaciones'];

        // Verificar si ya existe calificación para este alumno, materia y periodo
        $sql_check = "SELECT id_calificacion FROM calificaciones_materias 
                     WHERE id_alumno = ? AND id_materia = ? AND periodo = ?";
        $stmt_check = $pdo->prepare($sql_check);
        $stmt_check->execute([$id_alumno, $id_materia, $periodo]);
        $existe = $stmt_check->fetch();

        if ($existe) {
            // Actualizar calificación existente
            $sql_update = "UPDATE calificaciones_materias SET 
                          calificacion = ?, observaciones = ?, fecha_actualizacion = NOW()
                          WHERE id_alumno = ? AND id_materia = ? AND periodo = ?";
            $stmt_update = $pdo->prepare($sql_update);
            if ($stmt_update->execute([$calificacion, $observaciones, $id_alumno, $id_materia, $periodo])) {
                $mensaje_exito = "Calificación actualizada exitosamente";
                
                // Calcular y actualizar promedio grupal automáticamente
                calcularPromedioGrupal($pdo, $id_materia, $periodo);
            } else {
                $mensaje_error = "Error al actualizar la calificación";
            }
        } else {
            // Insertar nueva calificación
            $sql_insert = "INSERT INTO calificaciones_materias (id_alumno, id_materia, id_docente, calificacion, periodo, observaciones) 
                          VALUES (?, ?, ?, ?, ?, ?)";
            $stmt_insert = $pdo->prepare($sql_insert);
            if ($stmt_insert->execute([$id_alumno, $id_materia, $docente_id, $calificacion, $periodo, $observaciones])) {
                $mensaje_exito = "Calificación registrada exitosamente";
                
                // Calcular y actualizar promedio grupal automáticamente
                calcularPromedioGrupal($pdo, $id_materia, $periodo);
            } else {
                $mensaje_error = "Error al registrar la calificación";
            }
        }
    }
}

// Función para calcular promedio grupal automáticamente
function calcularPromedioGrupal($pdo, $id_materia, $periodo) {
    // Obtener el semestre del primer alumno con calificación en esta materia y periodo
    $sql_semestre = "SELECT a.semestre 
                    FROM calificaciones_materias cm
                    LEFT JOIN alumnos a ON cm.id_alumno = a.id_alumno
                    WHERE cm.id_materia = ? AND cm.periodo = ?
                    LIMIT 1";
    $stmt_semestre = $pdo->prepare($sql_semestre);
    $stmt_semestre->execute([$id_materia, $periodo]);
    $semestre_data = $stmt_semestre->fetch(PDO::FETCH_ASSOC);
    
    if ($semestre_data) {
        $semestre = $semestre_data['semestre'];
        
        // Calcular promedio grupal
        $sql_promedio = "SELECT AVG(cm.calificacion) as promedio
                        FROM calificaciones_materias cm
                        WHERE cm.id_materia = ? AND cm.periodo = ?";
        $stmt_promedio = $pdo->prepare($sql_promedio);
        $stmt_promedio->execute([$id_materia, $periodo]);
        $promedio_data = $stmt_promedio->fetch(PDO::FETCH_ASSOC);
        
        $promedio = round($promedio_data['promedio'], 2);
        
        // Verificar si ya existe promedio grupal para esta materia, periodo y semestre
        $sql_check_promedio = "SELECT id_promedio FROM promedios_grupo 
                              WHERE id_materia = ? AND periodo = ? AND semestre = ?";
        $stmt_check = $pdo->prepare($sql_check_promedio);
        $stmt_check->execute([$id_materia, $periodo, $semestre]);
        $existe_promedio = $stmt_check->fetch();
        
        if ($existe_promedio) {
            // Actualizar promedio existente
            $sql_update = "UPDATE promedios_grupo SET promedio = ?, fecha_registro = NOW()
                          WHERE id_materia = ? AND periodo = ? AND semestre = ?";
            $stmt_update = $pdo->prepare($sql_update);
            $stmt_update->execute([$promedio, $id_materia, $periodo, $semestre]);
        } else {
            // Insertar nuevo promedio
            // Obtener id_docente del primer registro de calificación
            $sql_docente = "SELECT id_docente FROM calificaciones_materias 
                           WHERE id_materia = ? AND periodo = ? 
                           LIMIT 1";
            $stmt_docente = $pdo->prepare($sql_docente);
            $stmt_docente->execute([$id_materia, $periodo]);
            $docente_data = $stmt_docente->fetch(PDO::FETCH_ASSOC);
            
            if ($docente_data) {
                $id_docente = $docente_data['id_docente'];
                $sql_insert = "INSERT INTO promedios_grupo (id_materia, id_docente, promedio, semestre, periodo) 
                              VALUES (?, ?, ?, ?, ?)";
                $stmt_insert = $pdo->prepare($sql_insert);
                $stmt_insert->execute([$id_materia, $id_docente, $promedio, $semestre, $periodo]);
            }
        }
    }
}

// Obtener calificaciones registradas
if ($pagina_actual == 'calificaciones_registradas') {
    // Calificaciones individuales
    $sql_calificaciones = "SELECT cm.*, u.nombre as alumno_nombre, u.matricula, m.nombre as materia_nombre,
                          a.carrera, a.semestre, a.grupo
                          FROM calificaciones_materias cm
                          LEFT JOIN alumnos a ON cm.id_alumno = a.id_alumno
                          LEFT JOIN usuarios u ON a.id_usuario = u.id_usuario
                          LEFT JOIN materias m ON cm.id_materia = m.id_materia
                          WHERE cm.id_docente = ?
                          ORDER BY cm.periodo DESC, cm.fecha_registro DESC";
    $stmt_calificaciones = $pdo->prepare($sql_calificaciones);
    $stmt_calificaciones->execute([$docente_id]);
    $calificaciones = $stmt_calificaciones->fetchAll(PDO::FETCH_ASSOC);

    // Promedios grupales (calculados automáticamente)
    $sql_promedios_grupo = "SELECT pg.*, m.nombre as materia_nombre
                           FROM promedios_grupo pg
                           LEFT JOIN materias m ON pg.id_materia = m.id_materia
                           WHERE pg.id_docente = ?
                           ORDER BY pg.periodo DESC, pg.fecha_registro DESC";
    $stmt_promedios = $pdo->prepare($sql_promedios_grupo);
    $stmt_promedios->execute([$docente_id]);
    $promedios_grupo = $stmt_promedios->fetchAll(PDO::FETCH_ASSOC);
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <title>Panel del Docente</title>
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

    .nav-tabs .nav-link.active {
      color: var(--azul-claro);
      border-bottom: 3px solid var(--azul-claro);
      background: transparent;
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

    .info-card {
      background: linear-gradient(135deg, var(--blanco) 0%, #f8f9fa 100%);
      border-left: 4px solid var(--azul-claro);
    }

    .quick-actions .btn {
      margin-bottom: 10px;
      transition: all 0.3s ease;
    }

    .quick-actions .btn:hover {
      transform: translateY(-2px);
    }
  </style>
</head>
<body>

<div class="d-flex">
  <!-- Sidebar -->
  <div class="sidebar p-3">
    <h4 class="text-center mb-4"><i class="fas fa-chalkboard-teacher me-2"></i>Panel Docente</h4>
    <a href="?pagina=inicio" class="<?php echo $pagina_actual == 'inicio' ? 'active' : ''; ?>">
      <i class="fas fa-home me-2"></i>Inicio
    </a>
    <a href="?pagina=registrar_calificaciones" class="<?php echo $pagina_actual == 'registrar_calificaciones' ? 'active' : ''; ?>">
      <i class="fas fa-edit me-2"></i>Registrar Calificaciones
    </a>
    <a href="?pagina=calificaciones_registradas" class="<?php echo $pagina_actual == 'calificaciones_registradas' ? 'active' : ''; ?>">
      <i class="fas fa-list-check me-2"></i>Calificaciones Registradas
    </a>
    <a href="?pagina=mis_alumnos" class="<?php echo $pagina_actual == 'mis_alumnos' ? 'active' : ''; ?>">
      <i class="fas fa-user-graduate me-2"></i>Mis Alumnos (Tutor)
    </a>
    <a href="logout.php" class="mt-5 text-warning">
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
        <h3 class="mb-1">Bienvenido, <span class="text-primary"><?php echo $docente['nombre']; ?></span></h3>
        <p class="text-muted mb-0"><i class="fas fa-chalkboard-teacher me-2"></i>Docente - <?php echo $docente['especialidad']; ?></p>
      </div>
      <div class="text-end">
        <!-- Se quitó el calendario de la esquina -->
      </div>
    </div>

    <hr class="my-4">

    <?php if ($pagina_actual == 'inicio'): ?>
      <!-- Página de Inicio -->
      <div class="row">
        <div class="col-md-6">
          <div class="card info-card">
            <div class="card-header">
              <h6 class="mb-0 text-white"><i class="fas fa-user-tie me-2"></i>Información del Docente</h6>
            </div>
            <div class="card-body">
              <p><strong><i class="fas fa-user me-2 text-primary"></i>Nombre:</strong> <?php echo $docente['nombre']; ?></p>
              <p><strong><i class="fas fa-graduation-cap me-2 text-primary"></i>Especialidad:</strong> <?php echo $docente['especialidad']; ?></p>
              <p><strong><i class="fas fa-envelope me-2 text-primary"></i>Correo:</strong> <?php echo $docente['correo_institucional']; ?></p>
            </div>
          </div>
        </div>
        <div class="col-md-6">
          <div class="card info-card">
            <div class="card-header">
              <h6 class="mb-0 text-white"><i class="fas fa-bolt me-2"></i>Acciones Rápidas</h6>
            </div>
            <div class="card-body quick-actions">
              <div class="d-grid gap-2">
                <a href="?pagina=registrar_calificaciones" class="btn btn-primary">
                  <i class="fas fa-edit me-2"></i>Registrar Calificaciones
                </a>
                <a href="?pagina=calificaciones_registradas" class="btn btn-outline-primary">
                  <i class="fas fa-list-check me-2"></i>Ver Calificaciones
                </a>
                <a href="?pagina=mis_alumnos" class="btn btn-outline-primary">
                  <i class="fas fa-user-graduate me-2"></i>Mis Alumnos Tutor
                </a>
              </div>
            </div>
          </div>
        </div>
      </div>

    <?php elseif ($pagina_actual == 'registrar_calificaciones'): ?>
      <!-- Página de Registrar Calificaciones -->
      <div class="card">
        <div class="card-header">
          <h5 class="mb-0 text-white"><i class="fas fa-edit me-2"></i>Registro de Calificaciones</h5>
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

          <form method="POST">
            <div class="row">
              <div class="col-md-6">
                <div class="mb-3">
                  <label class="form-label"><strong>Seleccionar Alumno</strong></label>
                  <select name="id_alumno" class="form-select" required>
                    <option value="">-- Seleccionar alumno --</option>
                    <?php foreach ($alumnos as $alumno): ?>
                      <option value="<?php echo $alumno['id_alumno']; ?>">
                        <?php echo $alumno['matricula'] . ' - ' . $alumno['nombre'] . ' (' . $alumno['carrera'] . ' Sem ' . $alumno['semestre'] . ')'; ?>
                      </option>
                    <?php endforeach; ?>
                  </select>
                </div>
              </div>
              <div class="col-md-6">
                <div class="mb-3">
                  <label class="form-label"><strong>Materia</strong></label>
                  <select name="id_materia" class="form-select" required>
                    <option value="">-- Seleccionar materia --</option>
                    <?php foreach ($materias_docente as $materia): ?>
                      <option value="<?php echo $materia['id']; ?>"><?php echo $materia['nombre']; ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>
              </div>
            </div>

            <div class="row">
              <div class="col-md-4">
                <div class="mb-3">
                  <label class="form-label"><strong>Calificación (0-100)</strong></label>
                  <input type="number" name="calificacion" class="form-control" required min="0" max="100" step="0.1">
                  <small class="text-muted">Calificación del 0 al 100</small>
                </div>
              </div>
              <div class="col-md-4">
                <div class="mb-3">
                  <label class="form-label"><strong>Periodo</strong></label>
                  <select name="periodo" class="form-select" required>
                    <option value="">-- Seleccionar periodo --</option>
                    <option value="2024-1">2024-1 (Enero-Junio 2024)</option>
                    <option value="2024-2">2024-2 (Agosto-Diciembre 2024)</option>
                    <option value="2025-1">2025-1 (Enero-Junio 2025)</option>
                    <option value="2025-2">2025-2 (Agosto-Diciembre 2025)</option>
                  </select>
                </div>
              </div>
              <div class="col-md-4">
                <div class="mb-3">
                  <label class="form-label"><strong>Observaciones</strong></label>
                  <input type="text" name="observaciones" class="form-control" placeholder="Ej: Excelente desempeño...">
                </div>
              </div>
            </div>

            <div class="d-grid">
              <button type="submit" name="registrar_calificacion_individual" class="btn btn-primary btn-lg">
                <i class="fas fa-save me-2"></i>Guardar Calificación
              </button>
            </div>
          </form>

          <div class="alert alert-info mt-4">
            <h6><i class="fas fa-info-circle me-2"></i>Nota:</h6>
            <p class="mb-0">El promedio grupal se calculará automáticamente cuando registres calificaciones individuales. No es necesario ingresarlo manualmente.</p>
          </div>
        </div>
      </div>

    <?php elseif ($pagina_actual == 'calificaciones_registradas'): ?>
      <!-- Página de Calificaciones Registradas -->
      <div class="card">
        <div class="card-header">
          <h5 class="mb-0 text-white"><i class="fas fa-list-check me-2"></i>Calificaciones Registradas</h5>
        </div>
        <div class="card-body">
          <ul class="nav nav-tabs mb-4" id="registrosTab" role="tablist">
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

          <div class="tab-content" id="registrosTabContent">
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
                        <th>Calificación</th>
                        <th>Periodo</th>
                        <th>Fecha Registro</th>
                        <th>Observaciones</th>
                      </tr>
                    </thead>
                    <tbody>
                      <?php foreach ($calificaciones as $calif): ?>
                        <tr>
                          <td><?php echo $calif['alumno_nombre']; ?></td>
                          <td><strong><?php echo $calif['matricula']; ?></strong></td>
                          <td><?php echo $calif['materia_nombre']; ?></td>
                          <td>
                            <span class="badge <?php echo $calif['calificacion'] >= 60 ? 'badge-success' : 'badge-danger'; ?>">
                              <?php echo $calif['calificacion']; ?>
                            </span>
                          </td>
                          <td><?php echo $calif['periodo']; ?></td>
                          <td><?php echo date('d/m/Y H:i', strtotime($calif['fecha_registro'])); ?></td>
                          <td><?php echo $calif['observaciones'] ?: '---'; ?></td>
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
                        <th>Promedio Grupal</th>
                        <th>Semestre</th>
                        <th>Periodo</th>
                        <th>Fecha Registro</th>
                        <th>Estado</th>
                      </tr>
                    </thead>
                    <tbody>
                      <?php foreach ($promedios_grupo as $promedio): ?>
                        <tr>
                          <td><?php echo $promedio['materia_nombre']; ?></td>
                          <td>
                            <span class="badge <?php echo $promedio['promedio'] >= 60 ? 'badge-success' : 'badge-danger'; ?>">
                              <?php echo $promedio['promedio']; ?>
                            </span>
                          </td>
                          <td><?php echo $promedio['semestre']; ?> Semestre</td>
                          <td><?php echo $promedio['periodo']; ?></td>
                          <td><?php echo date('d/m/Y H:i', strtotime($promedio['fecha_registro'])); ?></td>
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
                  <p class="mb-0">No hay promedios grupales registrados. Se calcularán automáticamente al registrar calificaciones individuales.</p>
                </div>
              <?php endif; ?>
            </div>
          </div>
        </div>
      </div>

    <?php elseif ($pagina_actual == 'mis_alumnos'): ?>
      <!-- Página de Mis Alumnos (Tutor) -->
      <div class="card">
        <div class="card-header">
          <h5 class="mb-0 text-white"><i class="fas fa-user-graduate me-2"></i>Mis Alumnos Asignados como Tutor</h5>
        </div>
        <div class="card-body">
          <?php if (!empty($alumnos_tutor)): ?>
            <div class="table-responsive">
              <table class="table table-hover">
                <thead>
                  <tr>
                    <th>Matrícula</th>
                    <th>Nombre</th>
                    <th>Carrera</th>
                    <th>Semestre</th>
                    <th>Grupo</th>
                    <th>Acciones</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($alumnos_tutor as $alumno): ?>
                    <tr>
                      <td><strong><?php echo $alumno['matricula']; ?></strong></td>
                      <td><?php echo $alumno['nombre']; ?></td>
                      <td><?php echo $alumno['carrera']; ?></td>
                      <td><?php echo $alumno['semestre']; ?></td>
                      <td><?php echo $alumno['grupo'] ?: 'N/A'; ?></td>
                      <td>
                        <a href="?pagina=registrar_calificaciones" class="btn btn-sm btn-outline-primary">
                          <i class="fas fa-edit me-1"></i>Asignar Calificación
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
              <p class="mb-0">No tienes alumnos asignados como tutor.</p>
            </div>
          <?php endif; ?>
        </div>
      </div>

    <?php endif; ?>
  </div>
</div>

<!-- Bootstrap JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>