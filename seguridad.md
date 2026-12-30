# BANJOCO: seguridad

Práctica escolar y profesional con datos simulados, sin conexión con ningún banco. Se evaluó con OWASP ASVS 5.0.0, nivel L1.

## Entorno de ejecución
Todo se ejecuta de forma local. Para mostrarlo en otro equipo, se comparte únicamente dentro de la red wifi, mediante la dirección IP de la computadora.

## Lo que está implementado

**Acceso y contraseñas**
- Contraseñas protegidas con hash, de mínimo 8 caracteres.
- Se rechazan las contraseñas comunes, con una lista de más de 3000.
- La contraseña inicial debe cambiarse en el primer acceso.
- Tras 5 intentos fallidos, solo esa cuenta se bloquea 15 minutos.

**Sesiones y permisos**
- La sesión se cierra tras 5 minutos de inactividad.
- Solo se permite una sesión activa por usuario.
- El cliente solo accede a su propia información.

**Protección de la aplicación**
- Protección contra inyección SQL, XSS y envíos falsificados (CSRF).
- Validación de datos y límites en las operaciones de dinero.
- Usuario de base de datos con permisos limitados.

**Bitácora**
- Registra accesos, cierres de sesión, bloqueos, cambios y operaciones rechazadas.

## Recomendaciones para compartir por wifi
- Usar una red propia o de confianza, con WPA2 o WPA3 y una clave segura. Nunca una red pública.
- Compartir la dirección solo con las personas que harán la prueba.
- Permitir Apache en el firewall solo para redes privadas y no exponer MySQL.
- No abrir puertos en el router.
- Usar datos y contraseñas de prueba, distintos de los personales.
- Apagar los servidores al terminar.

## Mejoras a implementar

| Mejora | Por qué no se implementó | Para qué se implementaría |
|---|---|---|
| HTTPS, HSTS y cookie reforzada | El proyecto es local y no está alojado en la nube | Cifrar la información al alojarlo en un servidor |
| Actualizar PHP, MySQL y phpMyAdmin | Se usan las versiones del entorno local de práctica | Corregir vulnerabilidades conocidas |
| Plazos de actualización | No hay un servidor en operación que mantener | Aplicar parches a tiempo |
| Límite contra una misma contraseña en varias cuentas | El bloqueo se limitó a cada cuenta | Frenar ataques a muchas cuentas |

**Nota:** al compartir por wifi sin HTTPS, los datos viajan sin cifrar. Las recomendaciones reducen el riesgo, pero no lo eliminan.