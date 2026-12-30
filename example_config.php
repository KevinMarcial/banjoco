<?php
// Esta es la pnatillade donde se conectan todos los codigos anteriores, este config debe estar aislado 
// en la variable clave debes de establecer una contrsela y sustituir "cambia esta clave"
// Ejemplo de configuración.
// Copiar a C:/MAMP/banjoco_config/config.php -- esta es la estructura en donde se debe de guardar en codigo 
return [
    'host'    => 'localhost',
    'puerto'  => 3306,
    'base'    => 'banjoco',
    'usuario' => 'banjoco_app',
    'clave'   => 'CAMBIA_ESTA_CLAVE',
];

// posteriomente debes de crear un archivo dentro de este folder un archivo .txt con el nombre de 
// contrasenas_comunes.txt con un mimimo de 3000 claves en minusculas y mayusculas incluyendo numeros letras y simbolos 
// cada contrsela debe de ser una linea