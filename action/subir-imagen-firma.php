<?php
// action/subir-imagen-firma.php
// Upload an image (photo, banner) for the logged-in user's email signature. Responds JSON.
session_start();
require_once '../includes/Class-usuario.php';

header('Content-Type: application/json; charset=utf-8');

function responder_json($codigo, $payload) {
    http_response_code($codigo);
    echo json_encode($payload);
    exit;
}

$Usuario_class = new Usuario();

if (!$Usuario_class->usuarioLogueado()) {
    responder_json(401, ['success' => false, 'message' => 'Tu sesión expiró. Inicia sesión de nuevo.']);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_FILES['imagen'])) {
    responder_json(400, ['success' => false, 'message' => 'No se recibió ninguna imagen.']);
}

$file = $_FILES['imagen'];
$max_size = 2 * 1024 * 1024; // 2MB
$max_lado = 600; // px; signatures never need larger images

if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
    responder_json(400, ['success' => false, 'message' => 'Error al recibir la imagen.']);
}

if ($file['size'] > $max_size) {
    responder_json(400, ['success' => false, 'message' => 'La imagen es demasiado grande. Máximo 2MB.']);
}

// Detect the real type from the file contents, never from the client-provided name or MIME
$mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
$tipos = [
    'image/jpeg' => 'jpg',
    'image/png'  => 'png',
    'image/gif'  => 'gif',
];

$dimensiones = isset($tipos[$mime]) ? @getimagesize($file['tmp_name']) : false;
if ($dimensiones === false) {
    responder_json(400, ['success' => false, 'message' => 'Formato no permitido. Usa JPG, PNG o GIF (Gmail no muestra SVG ni WebP).']);
}

// Reject huge dimensions before decoding: GD allocates outside memory_limit
if ($dimensiones[0] > 5000 || $dimensiones[1] > 5000) {
    responder_json(400, ['success' => false, 'message' => 'La imagen es demasiado grande. Máximo 5000 x 5000 px.']);
}

$origen = @imagecreatefromstring(file_get_contents($file['tmp_name']));
if ($origen === false) {
    responder_json(400, ['success' => false, 'message' => 'No se pudo leer la imagen.']);
}

// Re-encode (and downscale) so the stored file contains only image data
$ancho = imagesx($origen);
$alto = imagesy($origen);
$escala = min(1, $max_lado / max($ancho, $alto));
$nuevo_ancho = max(1, (int) round($ancho * $escala));
$nuevo_alto = max(1, (int) round($alto * $escala));

$destino = imagecreatetruecolor($nuevo_ancho, $nuevo_alto);
if ($mime !== 'image/jpeg') {
    imagealphablending($destino, false);
    imagesavealpha($destino, true);
    imagefill($destino, 0, 0, imagecolorallocatealpha($destino, 0, 0, 0, 127));
}
imagecopyresampled($destino, $origen, 0, 0, 0, 0, $nuevo_ancho, $nuevo_alto, $ancho, $alto);

$upload_dir = '../assets/images/firmas/usuarios/';
if (!is_dir($upload_dir) && !mkdir($upload_dir, 0755, true)) {
    responder_json(500, ['success' => false, 'message' => 'No se pudo preparar la carpeta de imágenes.']);
}

$extension = $tipos[$mime];
$filename = 'firma_' . (int) $_SESSION['user_id'] . '_' . bin2hex(random_bytes(8)) . '.' . $extension;
$filepath = $upload_dir . $filename;

switch ($extension) {
    case 'jpg':
        $guardado = imagejpeg($destino, $filepath, 90);
        break;
    case 'png':
        $guardado = imagepng($destino, $filepath, 9);
        break;
    default:
        $guardado = imagegif($destino, $filepath);
}

if (!$guardado) {
    responder_json(500, ['success' => false, 'message' => 'No se pudo guardar la imagen.']);
}

responder_json(200, [
    'success' => true,
    'ruta' => 'assets/images/firmas/usuarios/' . $filename,
]);
?>
