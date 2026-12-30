/**
 * Valida los datos del formulario administrativo antes de enviarlos a PHP
 */
function validarFormulario() {
    const nombre = document.getElementById("nombre").value.trim();
    const apellidos = document.getElementById("apellidos").value.trim();
    const correo = document.getElementById("correo").value.trim();
    const telefono = document.getElementById("telefono").value.trim();
    const contrasena = document.getElementById("contrasena").value;
    const num_cuenta = document.getElementById("num_cuenta").value.trim();
    const saldoTexto = document.getElementById("saldo").value.trim();
    const saldo = parseFloat(saldoTexto);

    if (nombre === "" || apellidos === "") {
        alert(" Error de validación: El nombre y apellidos son obligatorios.");
        return false;
    }

    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(correo)) {
        alert(" Erroro de validación: El correo no es válido.");
        return false;
    }

    // El teléfono es opcional, pero si se escribe debe tener 10 dígitos
    if (telefono !== "" && !/^\d{10}$/.test(telefono)) {
        alert(" Error de validación: El teléfono debe tener 10 dígitos.");
        return false;
    }

    if (contrasena.length < 8 || new TextEncoder().encode(contrasena).length > 72) {
        alert("Error de validación: La contraseña debe tener mínimo 8 caracteres.");
        return false;
    }

    if (!/^[A-Za-z0-9-]{4,20}$/.test(num_cuenta)) {
        alert("Error de validación: El número de cuenta debe tener de 4 a 20 letras, números o guiones.");
        return false;
    }

    if (isNaN(saldo) || saldo < 0) {
        alert("Error de validación: El saldo inicial es obligatorio y no puede ser negativo.");
        return false;
    }

    if (!/^\d{1,9}(\.\d{1,2})?$/.test(saldoTexto)) {
        alert("Error de validación: El saldo admite máximo 9 dígitos y 2 decimales.");
        return false;
    }

    return true;
}