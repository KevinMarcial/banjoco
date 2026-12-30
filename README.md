# BanJoco - Sistema de Banca Móvil

**Tu banca, sin vueltas.** Lo esencial en una interfaz sencilla e intuitiva.

> **Proyecto de práctica escolar y profesional.** Usa datos simulados y no está ligado a ningún banco. **No ingreses datos ni contraseñas reales.**

## Descripción y funcionamiento
BanJoco es una aplicación web que simula operaciones de banca móvil. Surge ante las interfaces grandes y complejas, y se enfoca en los movimientos básicos que más necesita el usuario promedio.

Cuenta con dos perfiles:

- **Cliente:** consulta su saldo, transfiere, simula depósitos y retiros, usa apartados, compra tiempo aire simulado, solicita préstamos y genera su estado de cuenta.
- **Administrador:** gestiona usuarios, aprueba o rechaza préstamos y supervisa los estados de cuenta.

##  Capturas / Evidencias
![Inicio de sesión](capturas/login.png)
![Panel del cliente](capturas/panel_cliente.png)
![Panel del administrador](capturas/panel_admin.png)
![Estado de cuenta](capturas/estado_cuenta.png)

##  Instalación y ejecución
1. Descarga el proyecto en `C:\MAMP\htdocs\banjoco`.
2. Instala y abre **MAMP** o **MAMP PRO**, y enciende **Apache** y **MySQL**.
3. En phpMyAdmin, crea la base `banjoco` e importa `database/banjoco.sql`.
4. Crea el usuario de la aplicación:
   ```sql
   CREATE USER 'banjoco_app'@'localhost' IDENTIFIED BY 'CAMBIA_ESTA_CLAVE';
   GRANT SELECT, INSERT ON banjoco.* TO 'banjoco_app'@'localhost';
   GRANT UPDATE ON banjoco.usuario TO 'banjoco_app'@'localhost';
   GRANT UPDATE ON banjoco.sesion TO 'banjoco_app'@'localhost';
   GRANT UPDATE ON banjoco.cuenta TO 'banjoco_app'@'localhost';
   GRANT UPDATE ON banjoco.prestamo TO 'banjoco_app'@'localhost';
   ```
5. Copia `config.example.php` como `C:\MAMP\banjoco_config\config.php` y escribe tu clave.
6. En esa carpeta, crea `contrasenas_comunes.txt` (una por línea, en minúsculas).
7. Genera el hash de tu primer administrador:
   ```bat
   C:\MAMP\bin\php\php8.3.1\php.exe -r "echo password_hash('TuClaveTemporal', PASSWORD_DEFAULT);"
   ```
   Y regístralo en phpMyAdmin:
   ```sql
   INSERT INTO usuario (nombre, apellidos, correo, contrasena, rol_fk, debe_cambiar)
   VALUES ('Admin', 'Demo', 'admin@ejemplo.com', 'PEGA_EL_HASH', 1, 1);
   ```
8. Abre `http://localhost/banjoco/login.php`.

## Tecnologías implementadas
- **Backend:** PHP
- **Frontend:** HTML, CSS, JavaScript
- **Base de datos:** MySQL
- **Entorno de pruebas:** MAMP / MAMP PRO

## Seguridad
Control por roles, bloqueo de cuentas, bitácora y protección contra inyección SQL, XSS y CSRF. Evaluado con OWASP ASVS 5.0.0 (L1), con mejoras pendientes: [ver detalles](seguridad.md).

##  Autor
**Kevin Marcial Nicolás**
Ingeniería en Sistemas Computacionales · TESJo