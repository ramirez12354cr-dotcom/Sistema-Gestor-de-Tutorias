<?php
session_start();
require_once 'config/database.php';

if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] != 'alumno') {
    header("Location: login.php?tipo=alumno");
    exit();
}

$alumno_id = $_SESSION['alumno_id'];
$pagina_actual = $_GET['pagina'] ?? 'inicio';

// Obtener datos del alumno
$sql_alumno = "SELECT u.nombre, u.matricula, u.correo_institucional, a.carrera, a.semestre 
               FROM usuarios u 
               LEFT JOIN alumnos a ON u.id_usuario = a.id_usuario 
               WHERE u.id_usuario = ?";
$stmt_alumno = $pdo->prepare($sql_alumno);
$stmt_alumno->execute([$_SESSION['user_id']]);
$alumno = $stmt_alumno->fetch(PDO::FETCH_ASSOC);

// Obtener puntos del alumno
$sql_puntos = "SELECT 
        SUM(CASE WHEN pa.tipo = 'academico' THEN c.puntos_obtenidos ELSE 0 END) as puntos_academicos,
        SUM(CASE WHEN pa.tipo = 'tutoria' THEN c.puntos_obtenidos ELSE 0 END) as puntos_tutorias
        FROM calificaciones c
        LEFT JOIN puntos_academicos pa ON c.id_punto = pa.id_punto
        WHERE c.id_alumno = ?";
$stmt_puntos = $pdo->prepare($sql_puntos);
$stmt_puntos->execute([$alumno_id]);
$puntos = $stmt_puntos->fetch(PDO::FETCH_ASSOC);

// Metas
$meta_academicos = 2000;  // Para actividades extracurriculares
$meta_tutorias = 1000;    // Para sesiones de tutoría
$puntos_academicos = $puntos['puntos_academicos'] ?? 0;
$puntos_tutorias = $puntos['puntos_tutorias'] ?? 0;

// Calcular porcentajes
$porcentaje_academicos = min(($puntos_academicos / $meta_academicos) * 100, 100);
$porcentaje_tutorias = min(($puntos_tutorias / $meta_tutorias) * 100, 100);

// Obtener actividades académicas disponibles
if ($pagina_actual == 'puntos_academicos') {
    // Historial de puntos académicos
    $sql_historial_academicos = "SELECT c.fecha_registro, pa.nombre_punto, pa.descripcion, c.puntos_obtenidos, c.observaciones
                               FROM calificaciones c
                               LEFT JOIN puntos_academicos pa ON c.id_punto = pa.id_punto
                               WHERE c.id_alumno = ? AND pa.tipo = 'academico'
                               ORDER BY c.fecha_registro DESC";
    $stmt_historial_academicos = $pdo->prepare($sql_historial_academicos);
    $stmt_historial_academicos->execute([$alumno_id]);
    $historial_academicos = $stmt_historial_academicos->fetchAll(PDO::FETCH_ASSOC);
    
    // Actividades académicas disponibles
    $sql_actividades_academicas = "SELECT * FROM puntos_academicos WHERE tipo = 'academico' AND activo = 1";
    $actividades_academicas = $pdo->query($sql_actividades_academicas)->fetchAll(PDO::FETCH_ASSOC);
}

// Obtener actividades de tutoría disponibles
if ($pagina_actual == 'puntos_tutorias') {
    // Historial de puntos de tutoría
    $sql_historial_tutorias = "SELECT c.fecha_registro, pa.nombre_punto, pa.descripcion, c.puntos_obtenidos, c.observaciones
                             FROM calificaciones c
                             LEFT JOIN puntos_academicos pa ON c.id_punto = pa.id_punto
                             WHERE c.id_alumno = ? AND pa.tipo = 'tutoria'
                             ORDER BY c.fecha_registro DESC";
    $stmt_historial_tutorias = $pdo->prepare($sql_historial_tutorias);
    $stmt_historial_tutorias->execute([$alumno_id]);
    $historial_tutorias = $stmt_historial_tutorias->fetchAll(PDO::FETCH_ASSOC);
    
    // Actividades de tutoría disponibles
    $sql_actividades_tutorias = "SELECT * FROM puntos_academicos WHERE tipo = 'tutoria' AND activo = 1";
    $actividades_tutorias = $pdo->query($sql_actividades_tutorias)->fetchAll(PDO::FETCH_ASSOC);
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <title>Panel del Alumno</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <style>
    :root {
      --azul-primario: #1e3c72;
      --azul-secundario: #2c5aa0;
      --azul-claro: #4a7fd4;
      --azul-hover: #3a6dc8;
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

    .card-stat {
      background: linear-gradient(135deg, var(--blanco) 0%, #f8f9fa 100%);
      border: none;
      border-radius: 15px;
      box-shadow: 0 4px 15px rgba(0,0,0,0.1);
      transition: all 0.3s ease;
      border-left: 4px solid var(--azul-claro);
    }

    .card-stat:hover {
      transform: translateY(-5px);
      box-shadow: 0 8px 25px rgba(0,0,0,0.15);
    }

    .card-stat .card-body {
      padding: 25px 20px;
    }

    .card-stat h3 {
      color: var(--azul-primario);
      font-weight: 700;
      font-size: 2.5rem;
      margin-bottom: 0.5rem;
    }

    .card-stat p {
      color: var(--gris-medio);
      font-weight: 500;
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

    .progress {
      height: 20px;
      border-radius: 10px;
      background-color: var(--gris-fondo);
      overflow: hidden;
    }

    .progress-bar {
      border-radius: 10px;
      font-weight: 600;
      font-size: 0.8rem;
      transition: width 0.6s ease;
    }

    .actividad-card {
      border: none;
      border-radius: 12px;
      box-shadow: 0 3px 10px rgba(0,0,0,0.08);
      transition: all 0.3s ease;
      border-left: 4px solid var(--azul-claro);
    }

    .actividad-card:hover {
      transform: translateY(-3px);
      box-shadow: 0 5px 20px rgba(0,0,0,0.12);
    }

    .actividad-academica {
      border-left-color: var(--azul-primario);
    }

    .actividad-tutoria {
      border-left-color: var(--verde);
    }

    .meta-alcanzada {
      background: linear-gradient(135deg, rgba(39, 174, 96, 0.05) 0%, rgba(46, 204, 113, 0.02) 100%);
      border: 2px solid var(--verde);
    }

    h1, h2, h3, h4, h5, h6 {
      color: var(--azul-primario);
      font-weight: 600;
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

    .resumen-progreso {
      border-radius: 15px;
      padding: 25px;
      color: var(--blanco);
      text-align: center;
      box-shadow: 0 4px 15px rgba(0,0,0,0.1);
      transition: all 0.3s ease;
    }

    .resumen-progreso:hover {
      transform: translateY(-3px);
      box-shadow: 0 6px 20px rgba(0,0,0,0.15);
    }

    .resumen-academicos {
      background: linear-gradient(135deg, var(--azul-primario) 0%, var(--azul-secundario) 100%);
    }

    .resumen-tutorias {
      background: linear-gradient(135deg, var(--verde) 0%, #2ecc71 100%);
    }

    .resumen-progreso h3 {
      font-size: 2.5rem;
      font-weight: 700;
      margin-bottom: 0.5rem;
      color: var(--blanco);
    }
  </style>
</head>
<body>

<div class="d-flex">
  <!-- Sidebar -->
  <div class="sidebar p-3">
    <h4 class="text-center mb-4"><i class="fas fa-user-graduate me-2"></i>Panel Alumno</h4>
    <a href="?pagina=inicio" class="<?php echo $pagina_actual == 'inicio' ? 'active' : ''; ?>">
      <i class="fas fa-home me-2"></i>Inicio
    </a>
    <a href="?pagina=puntos_academicos" class="<?php echo $pagina_actual == 'puntos_academicos' ? 'active' : ''; ?>">
      <i class="fas fa-book me-2"></i>Actividades Académicas
    </a>
    <a href="?pagina=puntos_tutorias" class="<?php echo $pagina_actual == 'puntos_tutorias' ? 'active' : ''; ?>">
      <i class="fas fa-chalkboard me-2"></i>Sesiones de Tutoría
    </a>
    <a href="?pagina=progreso" class="<?php echo $pagina_actual == 'progreso' ? 'active' : ''; ?>">
      <i class="fas fa-chart-line me-2"></i>Mi Progreso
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
        <h3 class="mb-1">Bienvenido, <span class="text-primary"><?php echo $alumno['nombre']; ?></span></h3>
        <p class="text-muted mb-0"><i class="fas fa-user-graduate me-2"></i>Alumno - <?php echo $alumno['carrera']; ?></p>
      </div>
      <div class="text-end">
        <!-- Se quitó el calendario de la esquina -->
      </div>
    </div>

    <hr class="my-4">

    <?php if ($pagina_actual == 'inicio'): ?>
      <!-- Página de Inicio -->
      <div class="row mb-4">
        <div class="col-md-6 mb-4">
          <div class="resumen-progreso resumen-academicos">
            <i class="fas fa-graduation-cap fa-3x mb-3"></i>
            <h3><?php echo $puntos_academicos; ?>/<?php echo $meta_academicos; ?></h3>
            <p class="mb-2">Puntos Académicos</p>
            <div class="progress bg-white bg-opacity-25">
              <div class="progress-bar bg-white" style="width: <?php echo $porcentaje_academicos; ?>%">
                <?php echo number_format($porcentaje_academicos, 1); ?>%
              </div>
            </div>
            <?php if ($puntos_academicos >= $meta_academicos): ?>
              <span class="badge bg-white text-success mt-2"><i class="fas fa-check me-1"></i>Meta Alcanzada</span>
            <?php else: ?>
              <small class="mt-2 opacity-75">Faltan <?php echo $meta_academicos - $puntos_academicos; ?> puntos</small>
            <?php endif; ?>
          </div>
        </div>
        <div class="col-md-6 mb-4">
          <div class="resumen-progreso resumen-tutorias">
            <i class="fas fa-users fa-3x mb-3"></i>
            <h3><?php echo $puntos_tutorias; ?>/<?php echo $meta_tutorias; ?></h3>
            <p class="mb-2">Puntos de Tutoría</p>
            <div class="progress bg-white bg-opacity-25">
              <div class="progress-bar bg-white" style="width: <?php echo $porcentaje_tutorias; ?>%">
                <?php echo number_format($porcentaje_tutorias, 1); ?>%
              </div>
            </div>
            <?php if ($puntos_tutorias >= $meta_tutorias): ?>
              <span class="badge bg-white text-success mt-2"><i class="fas fa-check me-1"></i>Meta Alcanzada</span>
            <?php else: ?>
              <small class="mt-2 opacity-75">Faltan <?php echo $meta_tutorias - $puntos_tutorias; ?> puntos</small>
            <?php endif; ?>
          </div>
        </div>
      </div>

      <div class="row">
        <div class="col-md-8">
          <div class="card info-card">
            <div class="card-header">
              <h6 class="mb-0 text-white"><i class="fas fa-info-circle me-2"></i>Información del Alumno</h6>
            </div>
            <div class="card-body">
              <div class="row">
                <div class="col-md-6">
                  <p><strong><i class="fas fa-id-card me-2 text-primary"></i>Matrícula:</strong> <?php echo $alumno['matricula']; ?></p>
                  <p><strong><i class="fas fa-graduation-cap me-2 text-primary"></i>Carrera:</strong> <?php echo $alumno['carrera']; ?></p>
                </div>
                <div class="col-md-6">
                  <p><strong><i class="fas fa-calendar-alt me-2 text-primary"></i>Semestre:</strong> <?php echo $alumno['semestre']; ?></p>
                  <p><strong><i class="fas fa-envelope me-2 text-primary"></i>Correo:</strong> <?php echo $alumno['correo_institucional']; ?></p>
                </div>
              </div>
            </div>
          </div>
        </div>
        <div class="col-md-4">
          <div class="card info-card">
            <div class="card-header">
              <h6 class="mb-0 text-white"><i class="fas fa-bullseye me-2"></i>Metas del Sistema</h6>
            </div>
            <div class="card-body">
              <p><strong>Actividades Académicas:</strong> 2000 puntos</p>
              <p><strong>Sesiones de Tutoría:</strong> 1000 puntos</p>
              
            </div>
          </div>
        </div>
      </div>

    <?php elseif ($pagina_actual == 'puntos_academicos'): ?>
      <!-- Página de Actividades Académicas -->
      <div class="card">
        <div class="card-header">
          <h5 class="mb-0 text-white"><i class="fas fa-book me-2"></i>Actividades Académicas Extracurriculares</h5>
        </div>
        <div class="card-body">
          <!-- Resumen -->
          <div class="row mb-4">
            <div class="col-md-6">
              <div class="resumen-progreso resumen-academicos">
                <i class="fas fa-graduation-cap fa-2x mb-3"></i>
                <h3 class="mb-1"><?php echo $puntos_academicos; ?>/<?php echo $meta_academicos; ?></h3>
                <p class="mb-2">Puntos Académicos</p>
                <div class="progress bg-white bg-opacity-25">
                  <div class="progress-bar bg-white" style="width: <?php echo $porcentaje_academicos; ?>%">
                    <?php echo number_format($porcentaje_academicos, 1); ?>%
                  </div>
                </div>
                <?php if ($puntos_academicos >= $meta_academicos): ?>
                  <span class="badge bg-white text-success mt-2"><i class="fas fa-check me-1"></i>Meta Alcanzada</span>
                <?php else: ?>
                  <small class="mt-2 opacity-75">Faltan <?php echo $meta_academicos - $puntos_academicos; ?> puntos</small>
                <?php endif; ?>
              </div>
            </div>
          </div>

          <!-- Actividades Disponibles -->
          <h6 class="mb-3"><i class="fas fa-list me-2"></i>Actividades Disponibles</h6>
          <div class="row">
            <?php foreach ($actividades_academicas as $actividad): ?>
              <div class="col-md-6 mb-3">
                <div class="card actividad-card actividad-academica">
                  <div class="card-body">
                    <h6 class="card-title text-primary"><?php echo $actividad['nombre_punto']; ?></h6>
                    <p class="card-text text-muted small mb-2"><?php echo $actividad['descripcion']; ?></p>
                    <div class="d-flex justify-content-between align-items-center">
                      <span class="badge badge-primary"><?php echo $actividad['puntos']; ?> puntos</span>
                      <small class="text-muted">Actividad extracurricular</small>
                    </div>
                  </div>
                </div>
              </div>
            <?php endforeach; ?>
          </div>

          <!-- Historial -->
          <h6 class="mt-4 mb-3"><i class="fas fa-history me-2"></i>Historial de Actividades Realizadas</h6>
          <?php if (!empty($historial_academicos)): ?>
            <div class="table-responsive">
              <table class="table table-hover">
                <thead>
                  <tr>
                    <th>Fecha</th>
                    <th>Actividad</th>
                    <th>Descripción</th>
                    <th>Puntos</th>
                    <th>Observaciones</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($historial_academicos as $registro): ?>
                    <tr>
                      <td><?php echo date('d/m/Y', strtotime($registro['fecha_registro'])); ?></td>
                      <td><?php echo $registro['nombre_punto']; ?></td>
                      <td><small class="text-muted"><?php echo $registro['descripcion']; ?></small></td>
                      <td><span class="badge badge-primary">+<?php echo $registro['puntos_obtenidos']; ?></span></td>
                      <td><?php echo $registro['observaciones'] ?: '---'; ?></td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php else: ?>
            <div class="alert alert-info">
              <i class="fas fa-info-circle me-2"></i>
              <p class="mb-0">Aún no has participado en actividades académicas extracurriculares.</p>
            </div>
          <?php endif; ?>
        </div>
      </div>

    <?php elseif ($pagina_actual == 'puntos_tutorias'): ?>
      <!-- Página de Sesiones de Tutoría -->
      <div class="card">
        <div class="card-header">
          <h5 class="mb-0 text-white"><i class="fas fa-chalkboard me-2"></i>Sesiones de Tutoría</h5>
        </div>
        <div class="card-body">
          <!-- Resumen -->
          <div class="row mb-4">
            <div class="col-md-6">
              <div class="resumen-progreso resumen-tutorias">
                <i class="fas fa-users fa-2x mb-3"></i>
                <h3 class="mb-1"><?php echo $puntos_tutorias; ?>/<?php echo $meta_tutorias; ?></h3>
                <p class="mb-2">Puntos de Tutoría</p>
                <div class="progress bg-white bg-opacity-25">
                  <div class="progress-bar bg-white" style="width: <?php echo $porcentaje_tutorias; ?>%">
                    <?php echo number_format($porcentaje_tutorias, 1); ?>%
                  </div>
                </div>
                <?php if ($puntos_tutorias >= $meta_tutorias): ?>
                  <span class="badge bg-white text-success mt-2"><i class="fas fa-check me-1"></i>Meta Alcanzada</span>
                <?php else: ?>
                  <small class="mt-2 opacity-75">Faltan <?php echo $meta_tutorias - $puntos_tutorias; ?> puntos</small>
                <?php endif; ?>
              </div>
            </div>
          </div>

          <!-- Actividades de Tutoría Disponibles -->
          <h6 class="mb-3"><i class="fas fa-list me-2"></i>Actividades de Tutoría Disponibles</h6>
          <div class="row">
            <?php foreach ($actividades_tutorias as $actividad): ?>
              <div class="col-md-6 mb-3">
                <div class="card actividad-card actividad-tutoria">
                  <div class="card-body">
                    <h6 class="card-title text-success"><?php echo $actividad['nombre_punto']; ?></h6>
                    <p class="card-text text-muted small mb-2"><?php echo $actividad['descripcion']; ?></p>
                    <div class="d-flex justify-content-between align-items-center">
                      <span class="badge badge-success"><?php echo $actividad['puntos']; ?> puntos</span>
                      <small class="text-muted">Sesión de tutoría</small>
                    </div>
                  </div>
                </div>
              </div>
            <?php endforeach; ?>
          </div>

          <!-- Historial -->
          <h6 class="mt-4 mb-3"><i class="fas fa-history me-2"></i>Historial de Sesiones de Tutoría</h6>
          <?php if (!empty($historial_tutorias)): ?>
            <div class="table-responsive">
              <table class="table table-hover">
                <thead>
                  <tr>
                    <th>Fecha</th>
                    <th>Sesión</th>
                    <th>Descripción</th>
                    <th>Puntos</th>
                    <th>Observaciones</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($historial_tutorias as $registro): ?>
                    <tr>
                      <td><?php echo date('d/m/Y', strtotime($registro['fecha_registro'])); ?></td>
                      <td><?php echo $registro['nombre_punto']; ?></td>
                      <td><small class="text-muted"><?php echo $registro['descripcion']; ?></small></td>
                      <td><span class="badge badge-success">+<?php echo $registro['puntos_obtenidos']; ?></span></td>
                      <td><?php echo $registro['observaciones'] ?: '---'; ?></td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php else: ?>
            <div class="alert alert-info">
              <i class="fas fa-info-circle me-2"></i>
              <p class="mb-0">Aún no has asistido a sesiones de tutoría.</p>
            </div>
          <?php endif; ?>
        </div>
      </div>

    <?php elseif ($pagina_actual == 'progreso'): ?>
      <!-- Página de Progreso -->
      <div class="card">
        <div class="card-header">
          <h5 class="mb-0 text-white"><i class="fas fa-chart-line me-2"></i>Mi Progreso General</h5>
        </div>
        <div class="card-body">
          <div class="row">
            <div class="col-md-6 mb-4">
              <div class="card card-stat text-center">
                <div class="card-body">
                  <i class="fas fa-graduation-cap fa-2x text-primary mb-3"></i>
                  <h3 class="text-primary"><?php echo $puntos_academicos; ?>/<?php echo $meta_academicos; ?></h3>
                  <p class="text-muted mb-3">Actividades Académicas</p>
                  <div class="progress mb-3">
                    <div class="progress-bar bg-primary" style="width: <?php echo $porcentaje_academicos; ?>%">
                      <?php echo number_format($porcentaje_academicos, 1); ?>%
                    </div>
                  </div>
                  <?php if ($puntos_academicos >= $meta_academicos): ?>
                    <span class="badge badge-success"><i class="fas fa-check me-1"></i>Meta Alcanzada</span>
                  <?php else: ?>
                    <small class="text-muted">Faltan <?php echo $meta_academicos - $puntos_academicos; ?> puntos</small>
                  <?php endif; ?>
                </div>
              </div>
            </div>
            <div class="col-md-6 mb-4">
              <div class="card card-stat text-center">
                <div class="card-body">
                  <i class="fas fa-users fa-2x text-success mb-3"></i>
                  <h3 class="text-success"><?php echo $puntos_tutorias; ?>/<?php echo $meta_tutorias; ?></h3>
                  <p class="text-muted mb-3">Sesiones de Tutoría</p>
                  <div class="progress mb-3">
                    <div class="progress-bar bg-success" style="width: <?php echo $porcentaje_tutorias; ?>%">
                      <?php echo number_format($porcentaje_tutorias, 1); ?>%
                    </div>
                  </div>
                  <?php if ($puntos_tutorias >= $meta_tutorias): ?>
                    <span class="badge badge-success"><i class="fas fa-check me-1"></i>Meta Alcanzada</span>
                  <?php else: ?>
                    <small class="text-muted">Faltan <?php echo $meta_tutorias - $puntos_tutorias; ?> puntos</small>
                  <?php endif; ?>
                </div>
              </div>
            </div>
          </div>

          <div class="alert alert-info">
            <h6><i class="fas fa-info-circle me-2"></i>Información Importante</h6>
            <p class="mb-2"><strong>Actividades Académicas:</strong> Conferencias, eventos, semana académica, talleres, etc.</p>
            <p class="mb-0"><strong>Sesiones de Tutoría:</strong> Sesiones individuales, grupales, orientación, planes de carrera</p>
          </div>
        </div>
      </div>

    <?php endif; ?>
  </div>
</div>

</body>
</html>