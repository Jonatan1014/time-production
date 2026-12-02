<?php
// includes/Class-firmas.php
// Email signature module: one editable signature per user, stored as normalized JSON.

require_once 'conn-db.php';

class FirmaCorreo {
    private $conn;
    private $table_name = "firmas_correo";

    const MAX_LINEAS = 10;
    const MAX_REDES = 12;
    const MAX_TEXTO = 200;
    const MAX_AVISO = 1000;
    const MAX_URL = 500;

    // Social networks with a bundled PNG icon in assets/images/firmas/iconos/
    const REDES = [
        'linkedin'  => 'LinkedIn',
        'github'    => 'GitHub',
        'facebook'  => 'Facebook',
        'instagram' => 'Instagram',
        'youtube'   => 'YouTube',
        'whatsapp'  => 'WhatsApp',
        'twitter'   => 'Twitter',
        'telegram'  => 'Telegram',
        'web'       => 'Sitio web',
        'email'     => 'Correo',
        'phone'     => 'Teléfono',
        'ubicacion' => 'Ubicación',
    ];

    // Email-safe font stacks (Gmail only renders fonts installed on the reader's device)
    const FUENTES = [
        'Arial, Helvetica, sans-serif',
        'Verdana, Geneva, sans-serif',
        'Tahoma, Geneva, sans-serif',
        "'Trebuchet MS', Helvetica, sans-serif",
        'Georgia, serif',
        "'Times New Roman', Times, serif",
        "'Courier New', Courier, monospace",
    ];

    const FORMAS_FOTO = ['cuadrada', 'redondeada', 'circular'];

    // Image slots per user; uploading to a slot replaces its previous image
    const TIPOS_IMAGEN = ['foto', 'banner'];

    // Public URL of an image stored in firmas_imagenes (v only busts caches; the token identifies it)
    const PATRON_IMAGEN_BD = '#^imagen-firma\.php\?k=[0-9a-f]{32}(&v=[0-9a-f]{1,16})?$#';

    public function __construct() {
        $database = new Database();
        $this->conn = $database->getConnection();
    }

    // Get the stored signature data for a user, or null when none exists
    public function obtenerPorUsuario($usuario_id) {
        $query = "SELECT datos FROM " . $this->table_name . " WHERE usuario_id = ? LIMIT 1";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(1, $usuario_id, PDO::PARAM_INT);
        $stmt->execute();

        $fila = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$fila) {
            return null;
        }

        $datos = json_decode($fila['datos'], true);
        return is_array($datos) ? $this->normalizarDatos($datos) : null;
    }

    // Create or replace the user's signature; returns the normalized data that was stored
    public function guardar($usuario_id, array $datos) {
        $normalizados = $this->normalizarDatos($datos);
        $json = json_encode($normalizados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $query = "INSERT INTO " . $this->table_name . " (usuario_id, datos)
                  VALUES (:usuario_id, :datos)
                  ON DUPLICATE KEY UPDATE datos = VALUES(datos)";

        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':usuario_id', $usuario_id, PDO::PARAM_INT);
        $stmt->bindParam(':datos', $json);

        if ($stmt->execute()) {
            $this->eliminarImagenesNoUsadas($usuario_id, $normalizados);
            return $normalizados;
        }
        return false;
    }

    // Delete the user's signature and its images so the editor falls back to profile defaults
    public function eliminar($usuario_id) {
        $query = "DELETE FROM " . $this->table_name . " WHERE usuario_id = ?";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(1, $usuario_id, PDO::PARAM_INT);
        $resultado = $stmt->execute();

        $this->eliminarImagenesNoUsadas($usuario_id, []);
        return $resultado;
    }

    // Store an image in the user's slot, replacing the previous one.
    // Returns the public relative URL (stable token + content version).
    public function guardarImagen($usuario_id, $tipo, $mime, $contenido) {
        if (!in_array($tipo, self::TIPOS_IMAGEN, true)) {
            throw new InvalidArgumentException('Tipo de imagen inválido.');
        }

        // The token is only used on insert; replacing keeps the existing one
        $token = bin2hex(random_bytes(16));

        $query = "INSERT INTO firmas_imagenes (usuario_id, tipo, token, mime, contenido)
                  VALUES (:usuario_id, :tipo, :token, :mime, :contenido)
                  ON DUPLICATE KEY UPDATE mime = VALUES(mime), contenido = VALUES(contenido)";

        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':usuario_id', $usuario_id, PDO::PARAM_INT);
        $stmt->bindParam(':tipo', $tipo);
        $stmt->bindParam(':token', $token);
        $stmt->bindParam(':mime', $mime);
        $stmt->bindParam(':contenido', $contenido, PDO::PARAM_LOB);

        if (!$stmt->execute()) {
            return false;
        }

        $stmt = $this->conn->prepare("SELECT token FROM firmas_imagenes WHERE usuario_id = ? AND tipo = ? LIMIT 1");
        $stmt->execute([$usuario_id, $tipo]);
        $token = $stmt->fetchColumn();

        return 'imagen-firma.php?k=' . $token . '&v=' . substr(md5($contenido), 0, 12);
    }

    // Public lookup used by imagen-firma.php
    public function obtenerImagenPorToken($token) {
        if (!preg_match('/^[0-9a-f]{32}$/', $token)) {
            return null;
        }

        $stmt = $this->conn->prepare("SELECT mime, contenido, updated_at FROM firmas_imagenes WHERE token = ? LIMIT 1");
        $stmt->execute([$token]);
        $imagen = $stmt->fetch(PDO::FETCH_ASSOC);

        return $imagen ?: null;
    }

    // Remove the user's stored images that the given signature data no longer references
    private function eliminarImagenesNoUsadas($usuario_id, array $datos) {
        $tokens_usados = [];
        foreach ([$datos['foto']['url'] ?? '', $datos['banner']['url'] ?? ''] as $url) {
            if (preg_match('/\?k=([0-9a-f]{32})/', $url, $coincidencia)) {
                $tokens_usados[] = $coincidencia[1];
            }
        }

        $query = "DELETE FROM firmas_imagenes WHERE usuario_id = ?";
        $parametros = [$usuario_id];
        if ($tokens_usados) {
            $query .= " AND token NOT IN (" . implode(',', array_fill(0, count($tokens_usados), '?')) . ")";
            $parametros = array_merge($parametros, $tokens_usados);
        }

        $stmt = $this->conn->prepare($query);
        return $stmt->execute($parametros);
    }

    // Initial signature built from the user's profile
    public function datosPorDefecto(array $usuario) {
        $lineas = [];
        if (!empty($usuario['cargo'])) {
            $lineas[] = ['etiqueta' => '', 'texto' => $usuario['cargo'], 'enlace' => ''];
        }
        if (!empty($usuario['departamento'])) {
            $lineas[] = ['etiqueta' => '', 'texto' => $usuario['departamento'], 'enlace' => ''];
        }
        if (!empty($usuario['email'])) {
            $lineas[] = ['etiqueta' => 'Correo', 'texto' => $usuario['email'], 'enlace' => 'mailto:' . $usuario['email']];
        }

        $foto = '';
        // Skip the generic placeholder: a signature without photo looks better than a default avatar
        if (!empty($usuario['imagen_perfil'])
            && basename($usuario['imagen_perfil']) !== 'user-default.png'
            && $this->esImagenValida($usuario['imagen_perfil'])) {
            $foto = $usuario['imagen_perfil'];
        }

        return $this->normalizarDatos([
            'foto' => ['url' => $foto, 'ancho' => 110, 'forma' => 'cuadrada'],
            'nombre' => $usuario['nombre_completo'] ?? '',
            'lineas' => $lineas,
            'redes' => [],
            'banner' => ['url' => '', 'enlace' => '', 'ancho' => 400],
            'aviso' => '',
            'estilo' => [],
        ]);
    }

    // Whitelist every field so only safe, bounded values are stored and rendered
    public function normalizarDatos(array $datos) {
        $foto = is_array($datos['foto'] ?? null) ? $datos['foto'] : [];
        $banner = is_array($datos['banner'] ?? null) ? $datos['banner'] : [];
        $estilo = is_array($datos['estilo'] ?? null) ? $datos['estilo'] : [];

        $lineas = [];
        foreach (array_slice($this->lista($datos['lineas'] ?? []), 0, self::MAX_LINEAS) as $linea) {
            $texto = $this->texto($linea['texto'] ?? '', self::MAX_TEXTO);
            $etiqueta = $this->texto($linea['etiqueta'] ?? '', 50);
            if ($texto === '' && $etiqueta === '') {
                continue;
            }
            $lineas[] = [
                'etiqueta' => $etiqueta,
                'texto' => $texto,
                'enlace' => $this->enlace($linea['enlace'] ?? ''),
            ];
        }

        $redes = [];
        foreach (array_slice($this->lista($datos['redes'] ?? []), 0, self::MAX_REDES) as $red) {
            $tipo = is_string($red['red'] ?? null) ? $red['red'] : '';
            $url = $this->enlace($red['url'] ?? '');
            if (!isset(self::REDES[$tipo]) || $url === '') {
                continue;
            }
            $redes[] = ['red' => $tipo, 'url' => $url];
        }

        $fuente = $estilo['fuente'] ?? '';

        return [
            'foto' => [
                'url' => $this->imagen($foto['url'] ?? ''),
                'ancho' => $this->entero($foto['ancho'] ?? 110, 40, 200),
                'forma' => in_array($foto['forma'] ?? '', self::FORMAS_FOTO, true) ? $foto['forma'] : 'cuadrada',
            ],
            'nombre' => $this->texto($datos['nombre'] ?? '', 100),
            'lineas' => $lineas,
            'redes' => $redes,
            'banner' => [
                'url' => $this->imagen($banner['url'] ?? ''),
                'enlace' => $this->enlace($banner['enlace'] ?? ''),
                'ancho' => $this->entero($banner['ancho'] ?? 400, 100, 600),
            ],
            'aviso' => $this->texto($datos['aviso'] ?? '', self::MAX_AVISO, true),
            'estilo' => [
                'fuente' => in_array($fuente, self::FUENTES, true) ? $fuente : self::FUENTES[0],
                'color_nombre' => $this->color($estilo['color_nombre'] ?? '', '#000000'),
                'color_texto' => $this->color($estilo['color_texto'] ?? '', '#000000'),
                'color_etiqueta' => $this->color($estilo['color_etiqueta'] ?? '', '#4CAF50'),
                'color_enlace' => $this->color($estilo['color_enlace'] ?? '', '#1155CC'),
                'tamano_nombre' => $this->entero($estilo['tamano_nombre'] ?? 20, 12, 32),
                'tamano_texto' => $this->entero($estilo['tamano_texto'] ?? 14, 10, 20),
                'tamano_icono' => $this->entero($estilo['tamano_icono'] ?? 32, 16, 48),
            ],
        ];
    }

    // Image sources: absolute http(s) URLs, images stored in the database, or files inside assets/images/
    public function esImagenValida($url) {
        if (preg_match('#^https?://#i', $url)) {
            return $this->esUrlHttp($url);
        }
        if (preg_match(self::PATRON_IMAGEN_BD, $url)) {
            return true;
        }
        return (bool) preg_match('#^assets/images/[A-Za-z0-9_./-]+\.(png|jpe?g|gif)$#i', $url)
            && strpos($url, '..') === false;
    }

    // http(s) URL with a host and no whitespace, quotes or angle brackets.
    // Kept in sync with URL_HTTP in mi-firma.php; accepts non-ASCII paths that FILTER_VALIDATE_URL rejects.
    private function esUrlHttp($url) {
        return (bool) preg_match('#^https?://[^\s<>"\'`]+$#iu', $url)
            && (string) parse_url($url, PHP_URL_HOST) !== '';
    }

    private function lista($valor) {
        return is_array($valor) ? array_values(array_filter($valor, 'is_array')) : [];
    }

    private function texto($valor, $max, $multilinea = false) {
        if (!is_scalar($valor)) {
            return '';
        }
        $valor = (string) $valor;
        // Drop control characters; keep line breaks only when allowed
        $valor = preg_replace($multilinea ? '/[^\P{C}\n]/u' : '/\p{C}/u', '', $valor) ?? '';
        return mb_substr(trim($valor), 0, $max);
    }

    // Links: http(s), mailto: and tel: only
    private function enlace($valor) {
        $valor = $this->texto($valor, self::MAX_URL);
        if ($valor === '') {
            return '';
        }
        if (preg_match('#^https?://#i', $valor)) {
            return $this->esUrlHttp($valor) ? $valor : '';
        }
        if (preg_match('#^mailto:[^\s<>"]+@[^\s<>"]+$#i', $valor)) {
            return $valor;
        }
        if (preg_match('#^tel:\+?[0-9 ()-]{3,30}$#i', $valor)) {
            return $valor;
        }
        return '';
    }

    private function imagen($valor) {
        $valor = $this->texto($valor, self::MAX_URL);
        return ($valor !== '' && $this->esImagenValida($valor)) ? $valor : '';
    }

    private function color($valor, $defecto) {
        return (is_string($valor) && preg_match('/^#[0-9A-Fa-f]{6}$/', $valor)) ? strtoupper($valor) : $defecto;
    }

    private function entero($valor, $min, $max) {
        $valor = is_numeric($valor) ? (int) $valor : $min;
        return max($min, min($max, $valor));
    }
}
?>
