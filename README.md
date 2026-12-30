# BanJoco - Sistema de Banca Móvil

**Tu banca, sin vueltas.** Lo esencial en una interfaz sencilla e intuitiva.

> **Proyecto de práctica escolar y profesional.** Usa datos simulados y no está ligado a ningún banco. **No ingreses datos ni contraseñas reales.**

## Descripción y funcionamiento
BanJoco es una aplicación web que simula operaciones de banca móvil. Surge ante las interfaces grandes y complejas, y se enfoca en los movimientos básicos que más necesita el usuario promedio.

Cuenta con dos perfiles:

- **Cliente:** consulta su saldo, transfiere, simula depósitos y retiros, usa apartados, compra tiempo aire simulado, solicita préstamos y genera su estado de cuenta.
- **Administrador:** gestiona usuarios, aprueba o rechaza préstamos y supervisa los estados de cuenta.

## Capturas / Evidencias de funcionamiento
![Inicio de sesión](Capturas/Login.png)
![Panel del cliente](Capturas/panel_cliente.png)
![Panel del administrador](Capturas/panel_admin.png)
![Estado de cuenta](Capturas/estado_de_cuenta.png)

## Tecnologías y herramientas
- **Backend:** PHP
- **Frontend:** HTML, CSS, JavaScript
- **Base de datos:** MySQL
- **Editor de código:** Visual Studio Code
- **Entorno de pruebas:** MAMP / MAMP PRO

## Instalación y ejecución

### 1. Preparar el proyecto
1. Descarga el proyecto en `C:\MAMP\htdocs\banjoco`.
2. Abre la carpeta en **Visual Studio Code**.
3. Abre **MAMP** o **MAMP PRO** y enciende **Apache** y **MySQL**.

### 2. Crear la base de datos
En phpMyAdmin, crea la base `banjoco`, selecciónala e importa `database/banjoco.sql`.

Después, en la pestaña **SQL**, ejecuta el siguiente bloque. Crea `banjoco_app`, el usuario con el que la aplicación se conecta a la base en lugar de usar `root`. Puede consultar, registrar y actualizar lo necesario, pero **no borrar datos ni tablas**.

**Antes de ejecutarlo, inventa una contraseña** y escríbela en lugar de `CAMBIA_ESTA_CLAVE`. No hay una contraseña predeterminada.

```sql
CREATE USER 'banjoco_app'@'localhost' IDENTIFIED BY 'CAMBIA_ESTA_CLAVE';
GRANT SELECT, INSERT ON banjoco.* TO 'banjoco_app'@'localhost';
GRANT UPDATE ON banjoco.usuario TO 'banjoco_app'@'localhost';
GRANT UPDATE ON banjoco.sesion TO 'banjoco_app'@'localhost';
GRANT UPDATE ON banjoco.cuenta TO 'banjoco_app'@'localhost';
GRANT UPDATE ON banjoco.prestamo TO 'banjoco_app'@'localhost';
```

### 3. Configurar la conexión
1. Crea la carpeta `C:\MAMP\banjoco_config`. Debe estar **fuera de `htdocs`**, para que no se pueda abrir desde el navegador.
2. Copia ahí `config.example.php` (está en la raíz del proyecto) y cámbiale el nombre a `config.php`.
3. En `config.php`, reemplaza `CAMBIA_ESTA_CLAVE` por **la misma contraseña que creaste** en el paso 2.
4. En esa carpeta, crea `contrasenas_comunes.txt`, con una contraseña por línea en minúsculas.

```text
C:\MAMP\
├── banjoco_config\        ← configuración privada
│   ├── config.php
│   └── contrasenas_comunes.txt
└── htdocs\
    └── banjoco\           ← proyecto
```

### 4. Crear el primer administrador
La base no tiene usuarios, así que el primero se crea a mano.

**1 Genera el hash.** Abre el **Símbolo del sistema (CMD)**: presiona la tecla **Windows**, escribe `cmd` y presiona **Enter**. Puedes hacerlo desde cualquier carpeta. Ahí pega el comando y cambia `Temporal2026demo` por tu contraseña temporal (mínimo 8 caracteres). Ajusta la ruta si tu versión de PHP es otra.

```bat
C:\MAMP\bin\php\php8.3.1\php.exe -r "echo password_hash('Temporal2026demo', PASSWORD_DEFAULT);"
```

Copia el resultado completo, que empieza con `$2y$`.

**2 Registra al administrador** en phpMyAdmin, pegando el hash:

```sql
INSERT INTO usuario (nombre, apellidos, correo, contrasena, fecha_registro, rol_fk, debe_cambiar)
VALUES ('Admin', 'Demo', 'admin@ejemplo.com', 'PEGA_EL_HASH', CURDATE(), 1, 1);
```

**3 Inicia sesión** en `http://localhost/banjoco/login.php` con el correo y la contraseña temporal, **no con el hash**.

**4 Cambia la contraseña** cuando el sistema lo pida y vuelve a entrar.

### 5. Crear los clientes
1. En el panel del administrador, llena el formulario de alta con datos inventados no usar datos reales.
2. Elige el rol de cliente y asigna número de cuenta, tipo y saldo inicial.
3. Entrega al cliente su contraseña temporal. Deberá cambiarla en su primer acceso.

## Seguridad
Control por roles, bloqueo de cuentas, bitácora y protección contra inyección SQL, XSS y CSRF. Evaluado con OWASP ASVS 5.0.0 (L1), con mejoras pendientes: [ver detalles](SEGURIDAD.md).

## Autor
**Kevin Marcial Nicolás**
Ingeniería en Sistemas Computacionales · TESJo