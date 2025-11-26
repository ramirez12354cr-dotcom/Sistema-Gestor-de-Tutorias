<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sistema de Gestión de Tutorías</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        :root {
            --azul-oscuro: #1e3c72;
            --azul-medio: #2c5aa0;
            --azul-claro: #4a7fd4;
            --azul-muy-claro: #6ba1e8;
            --gris-oscuro: #2c3e50;
            --gris-medio: #7f8c8d;
            --gris-claro: #bdc3c7;
            --gris-fondo: #ecf0f1;
            --blanco: #ffffff;
        }   

        body {
            background: linear-gradient(135deg, var(--azul-oscuro) 0%, var(--azul-medio) 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            margin: 0;
            padding: 20px;
            position: relative;
            overflow: hidden;
        }
        
        /* Fondo sutil */
        body::before {
            content: '';
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            width: 300px;
            height: 300px;
            background-image: url('assets/images/TecNM_Azteca.png');
            background-size: contain;
            background-repeat: no-repeat;
            background-position: center;
            opacity: 0.05;
            z-index: -1;
        }
        
        .welcome-container {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            border-radius: 15px;
            padding: 2rem;
            box-shadow: 0 15px 35px rgba(0, 0, 0, 0.15);
            text-align: center;
            max-width: 800px;
            width: 100%;
            border: 1px solid rgba(255, 255, 255, 0.2);
            max-height: 90vh;
            overflow: hidden;
            position: relative;
        }
        
        /* Logo del equipo en esquina */
        .team-logo-container {
            position: absolute;
            top: 20px;
            right: 20px;
            text-align: center;
            z-index: 10;
        }

        .team-logo {
            width: 80px;
            height: auto;
            object-fit: contain;
            transition: all 0.3s ease;
            filter: drop-shadow(0 2px 4px rgba(0,0,0,0.1));
            border-radius: 8px;
        }

        .team-logo:hover {
            transform: scale(1.1) rotate(5deg);
            filter: drop-shadow(0 4px 8px rgba(0,0,0,0.2));
        }

        .team-label {
            font-size: 0.65rem;
            color: var(--gris-medio);
            margin-top: 5px;
            font-weight: 500;
            line-height: 1.2;
        }
        
        .header-section {
            margin-bottom: 1.5rem;
            padding-bottom: 1rem;
            border-bottom: 2px solid var(--gris-fondo);
            position: relative;
            padding-top: 10px;
        }

        .header-section::after {
            content: '';
            position: absolute;
            bottom: -2px;
            left: 50%;
            transform: translateX(-50%);
            width: 80px;
            height: 3px;
            background: linear-gradient(90deg, var(--azul-oscuro), var(--azul-claro));
            border-radius: 2px;
        }
        
        .logo-container {
            margin-bottom: 1rem;
        }
        
        .main-logo {
            width: 120px;
            height: auto;
            object-fit: contain;
            transition: transform 0.3s ease;
        }

        .main-logo:hover {
            transform: scale(1.05) rotate(2deg);
        }
        
        .institutional-name {
            color: var(--azul-oscuro);
            font-weight: 700;
            font-size: 1.4rem;
            margin-bottom: 0.3rem;
        }
        
        .institutional-subtitle {
            color: var(--azul-medio);
            font-weight: 600;
            font-size: 1rem;
            margin-bottom: 0.8rem;
        }
        
        .system-title {
            color: var(--azul-oscuro);
            font-size: 1.5rem;
            font-weight: 700;
            margin: 0.5rem 0;
            position: relative;
            display: inline-block;
        }

        .system-title::after {
            content: '';
            position: absolute;
            bottom: -5px;
            left: 0;
            width: 0;
            height: 2px;
            background: var(--azul-claro);
            transition: width 0.3s ease;
        }

        .welcome-container:hover .system-title::after {
            width: 100%;
        }
        
        .system-description {
            color: var(--gris-medio);
            font-size: 0.9rem;
            line-height: 1.4;
            margin-bottom: 0;
        }
        
        .login-options {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 1rem;
            margin: 1.5rem 0;
        }
        
        .login-option {
            padding: 1.2rem 0.8rem;
            border-radius: 12px;
            background: var(--blanco);
            border: 2px solid transparent;
            transition: all 0.4s cubic-bezier(0.175, 0.885, 0.32, 1.275);
            cursor: pointer;
            text-decoration: none;
            color: inherit;
            min-height: 140px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            position: relative;
            overflow: hidden;
        }

        .login-option::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255,255,255,0.4), transparent);
            transition: left 0.6s ease;
        }

        .login-option:hover::before {
            left: 100%;
        }

        .login-option::after {
            content: '';
            position: absolute;
            bottom: 0;
            left: 0;
            width: 0;
            height: 3px;
            background: linear-gradient(90deg, var(--azul-oscuro), var(--azul-claro));
            transition: width 0.3s ease 0.1s;
        }

        .login-option:hover::after {
            width: 100%;
        }
        
        .login-option:hover {
            background: var(--blanco);
            transform: translateY(-8px) scale(1.02);
            box-shadow: 0 12px 25px rgba(30, 60, 114, 0.2);
            text-decoration: none;
            color: inherit;
            border-color: var(--gris-fondo);
        }

        .alumno-option:hover {
            border-top-color: var(--azul-oscuro);
            box-shadow: 0 12px 25px rgba(30, 60, 114, 0.25);
        }

        .docente-option:hover {
            border-top-color: var(--azul-medio);
            box-shadow: 0 12px 25px rgba(44, 90, 160, 0.25);
        }

        .coordinador-option:hover {
            border-top-color: var(--azul-claro);
            box-shadow: 0 12px 25px rgba(74, 127, 212, 0.25);
        }
        
        .option-icon {
            font-size: 2rem;
            margin-bottom: 0.8rem;
            height: 40px;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.4s cubic-bezier(0.175, 0.885, 0.32, 1.275);
            position: relative;
        }

        .login-option:hover .option-icon {
            transform: scale(1.3) translateY(-5px);
        }

        .alumno-option:hover .option-icon {
            color: var(--azul-oscuro);
            text-shadow: 0 0 15px rgba(30, 60, 114, 0.4);
        }

        .docente-option:hover .option-icon {
            color: var(--azul-medio);
            text-shadow: 0 0 15px rgba(44, 90, 160, 0.4);
        }

        .coordinador-option:hover .option-icon {
            color: var(--azul-claro);
            text-shadow: 0 0 15px rgba(74, 127, 212, 0.4);
        }
        
        .alumno-icon { color: var(--azul-oscuro); }
        .docente-icon { color: var(--azul-medio); }
        .coordinador-icon { color: var(--azul-claro); }
        
        .option-title {
            font-weight: 600;
            font-size: 0.95rem;
            color: var(--azul-oscuro);
            margin-bottom: 0.4rem;
            transition: all 0.3s ease;
            position: relative;
        }

        .login-option:hover .option-title {
            transform: translateY(-2px);
            color: var(--azul-medio);
        }

        .alumno-option:hover .option-title {
            color: var(--azul-oscuro);
        }

        .coordinador-option:hover .option-title {
            color: var(--azul-claro);
        }
        
        .option-description {
            font-size: 0.75rem;
            color: var(--gris-medio);
            line-height: 1.3;
            transition: all 0.3s ease;
        }

        .login-option:hover .option-description {
            color: var(--gris-oscuro);
            transform: translateY(2px);
        }
        
        .footer-text {
            margin-top: 1rem;
            color: var(--gris-medio);
            font-size: 0.75rem;
            padding-top: 1rem;
            border-top: 1px solid var(--gris-fondo);
            line-height: 1.4;
            transition: all 0.3s ease;
        }

        .welcome-container:hover .footer-text {
            color: var(--azul-medio);
        }

        .footer-acronym {
            color: var(--azul-medio);
            font-weight: 600;
            transition: all 0.3s ease;
        }

        .welcome-container:hover .footer-acronym {
            color: var(--azul-claro);
            transform: scale(1.05);
        }
        
        @media (max-width: 768px) {
            body {
                padding: 15px;
            }
            
            .welcome-container {
                padding: 1.5rem;
                max-height: 95vh;
            }

            .team-logo-container {
                top: 15px;
                right: 15px;
            }

            .team-logo {
                width: 60px;
            }

            .team-label {
                font-size: 0.6rem;
            }
            
            .login-options {
                grid-template-columns: 1fr;
                gap: 0.8rem;
                margin: 1rem 0;
            }
            
            .system-title {
                font-size: 1.3rem;
            }
            
            .institutional-name {
                font-size: 1.2rem;
            }

            .institutional-subtitle {
                font-size: 0.9rem;
            }
            
            .main-logo {
                width: 100px;
            }
            
            body::before {
                width: 200px;
                height: 200px;
            }

            .option-icon {
                font-size: 1.8rem;
                height: 35px;
            }
            
            .login-option {
                padding: 1rem 0.6rem;
                min-height: 120px;
            }

            .login-option:hover {
                transform: translateY(-5px) scale(1.01);
            }

            .login-option:hover .option-icon {
                transform: scale(1.2) translateY(-3px);
            }
        }
        
        @media (max-height: 600px) {
            .welcome-container {
                padding: 1rem;
            }

            .team-logo-container {
                top: 10px;
                right: 10px;
            }

            .team-logo {
                width: 50px;
            }
            
            .header-section {
                margin-bottom: 1rem;
            }
            
            .login-options {
                margin: 1rem 0;
            }
            
            .main-logo {
                width: 80px;
            }
            
            .logo-container {
                margin-bottom: 0.5rem;
            }
        }

        /* Asegurar que no haya scroll */
        html, body {
            overflow: hidden;
        }

        /* Efecto de pulso sutil en el contenedor principal */
        @keyframes subtlePulse {
            0%, 100% { transform: scale(1); }
            50% { transform: scale(1.005); }
        }

        .welcome-container {
            animation: subtlePulse 8s ease-in-out infinite;
        }
    </style>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
</head>
<body>
    <div class="welcome-container">
        <!-- Logo del equipo en esquina superior derecha -->
        <div class="team-logo-container">
            <img src="assets/images/logoequip.png" alt="Equipo de Desarrollo" class="team-logo">
            <div class="team-label">Equipo RGFPTec</div>
        </div>
        
        <div class="header-section">
            <div class="logo-container">
                <img src="assets/images/tecnm.png" alt="Tecnológico Nacional de México" class="main-logo">
            </div>
            
            <div class="institutional-name">Tecnológico Nacional de México</div>
            <div class="institutional-subtitle">Instituto Tecnológico de Tizimín</div>
            
            <h2 class="system-title">Sistema Gestor de Tutorías</h2>
            <p class="system-description">
                Plataforma integral para seguimiento académico
            </p>
        </div>
        
        <div class="login-options">
            <a href="login.php?tipo=alumno" class="login-option alumno-option">
                <div class="option-icon alumno-icon">
                    <i class="fas fa-user-graduate"></i>
                </div>
                <div class="option-title">Alumnos</div>
                <div class="option-description">
                    Seguimiento académico y tutorías
                </div>
            </a>
            
            <a href="login.php?tipo=docente" class="login-option docente-option">
                <div class="option-icon docente-icon">
                    <i class="fas fa-chalkboard-teacher"></i>
                </div>
                <div class="option-title">Docentes</div>
                <div class="option-description">
                    Gestión de tutorías y estudiantes
                </div>
            </a>
            
            <a href="login.php?tipo=coordinador" class="login-option coordinador-option">
                <div class="option-icon coordinador-icon">
                    <i class="fas fa-user-tie"></i>
                </div>
                <div class="option-title">Coordinadores</div>
                <div class="option-description">
                    Administración del sistema
                </div>
            </a>
        </div>
        
        <div class="footer-text">
            © 2025 Tecnológico Nacional de México - Instituto Tecnológico de Tizimín 
            <div class="footer-acronym">RGFPTec</div>
        </div>
    </div>
</body>
</html>