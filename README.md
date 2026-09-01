# Backend API - Gestión Académica (PHP)

API RESTful desarrollada en PHP nativo orientada a la gestión de alumnos y autenticación. El proyecto destaca por utilizar una arquitectura de software limpia (Controller-Service-Repository) sin depender de frameworks pesados, implementando su propio sistema de enrutamiento y manejo de tokens.

## Arquitectura y Patrones (Clean Architecture)
* **Controladores (`app/controllers/`)**: Manejo de peticiones HTTP (Ej. `AlumnosController`, `AuthController`).
* **Servicios (`app/services/`)**: Lógica de negocio aislada (`AlumnosService`, `AuthService`).
* **Repositorios (`app/repositories/`)**: Capa de abstracción para la base de datos (`AlumnosRepository`).

## Características Técnicas (`app/utils/`)
* **Enrutador Personalizado (`Router.php`)**: Sistema propio para el mapeo de rutas REST (`routes/api.php`).
* **Autenticación JWT Nativa (`Jwt.php`)**: Generación y validación de JSON Web Tokens sin dependencias externas, protegido mediante `AuthMiddleware.php`.
* **Manejo Estandarizado de HTTP**: Clases propias para procesar peticiones (`Request.php`) y estructurar respuestas JSON (`Response.php`, `AppError.php`).
* **Integración con Firebase (`config/firebase.php`)**: Configuración preparada para integraciones con servicios en la nube.

## Despliegue Local
1. Clona el repositorio y ubícalo en tu servidor web (Apache/XAMPP/Laragon).
2. El archivo `.htaccess` en la carpeta `public/` redirigirá el tráfico al *Front Controller*.
3. Configura tus variables de entorno en `config/env.php`.
