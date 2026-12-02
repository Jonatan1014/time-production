<?php
// action/guardar-firma.php
session_start();
require_once '../includes/Class-usuario.php';
require_once '../includes/Class-firmas.php';

$Usuario_class = new Usuario();

if (!$Usuario_class->usuarioLogueado()) {
    header("Location: ../login.php");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: ../mi-firma.php");
    exit;
}

$usuario_id = (int) $_SESSION['user_id'];
$Firma_class = new FirmaCorreo();

try {
    if (isset($_POST['restablecer'])) {
        $Firma_class->eliminar($usuario_id);
        $_SESSION['exito'] = 'La firma se restableció con los datos de tu perfil.';
    } else {
        $datos = json_decode($_POST['datos'] ?? '', true);

        if (!is_array($datos)) {
            $_SESSION['error'] = 'No se recibieron datos válidos de la firma.';
        } elseif ($Firma_class->guardar($usuario_id, $datos) !== false) {
            $_SESSION['exito'] = 'Firma guardada correctamente.';
        } else {
            $_SESSION['error'] = 'No se pudo guardar la firma.';
        }
    }
} catch (Throwable $e) {
    error_log("Error al guardar firma: " . $e->getMessage());
    $_SESSION['error'] = 'Ocurrió un error al guardar la firma.';
}

header("Location: ../mi-firma.php");
exit;
?>
