<?php
// includes/Class-firmas.php
// Email signature module: one signature per user (generator form data), stored as normalized JSON.

require_once 'conn-db.php';

class FirmaCorreo {
    private $conn;
    private $table_name = "firmas_correo";

    const MAX_TEXTO = 200;
    const MAX_URL = 500;

    // Public folder that hosts the signature images (logo, GIFs, contact and social icons)
    const BASE_IMAGENES = 'https://jonatan1014.github.io/firmas/talleres/';

    // Social networks offered by the generator: key => [label, link placeholder]
    const REDES = [
        'linkedin'  => ['LinkedIn', 'https://www.linkedin.com/company/'],
        'instagram' => ['Instagram', 'https://www.instagram.com/'],
        'facebook'  => ['Facebook', 'https://www.facebook.com/'],
        'github'    => ['GitHub', 'https://github.com/'],
        'x'         => ['X', 'https://x.com/'],
        'youtube'   => ['YouTube', 'https://www.youtube.com/@'],
        'tiktok'    => ['TikTok', 'https://www.tiktok.com/@'],
        'whatsapp'  => ['WhatsApp', 'https://wa.me/57'],
    ];

    // Company profiles shown by default
    const REDES_EMPRESA = [
        'linkedin'  => 'https://www.linkedin.com/company/talleres-unidos-ltda/home/',
        'instagram' => 'https://www.instagram.com/talleresunidosltda/',
        'facebook'  => 'https://www.facebook.com/TalleresUnidosColombia/',
    ];

    const WEB_EMPRESA = 'talleresunidosltda.com';
    const DIRECCION_EMPRESA = 'Avenida 33 No. 59-16, Barrancabermeja, Colombia';

    const CAMPOS = ['name', 'role', 'phone', 'email', 'website', 'address'];

    public function __construct() {
        $database = new Database();
        $this->conn = $database->getConnection();
    }

    // Get the stored signature data for a user, or null when none exists
    public function obtenerPorUsuario($usuario_id, array $defecto = []) {
        $query = "SELECT datos FROM " . $this->table_name . " WHERE usuario_id = ? LIMIT 1";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(1, $usuario_id, PDO::PARAM_INT);
        $stmt->execute();

        $fila = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$fila) {
            return null;
        }

        $datos = json_decode($fila['datos'], true);
        // Signatures saved by the previous editor lack the generator fields; fill them from the defaults
        return is_array($datos) ? $this->normalizarDatos($datos + $defecto) : null;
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
            return $normalizados;
        }
        return false;
    }

    // Delete the user's signature so the generator falls back to profile defaults.
    // Stored images are kept: signatures already pasted in Gmail may still load them.
    public function eliminar($usuario_id) {
        $query = "DELETE FROM " . $this->table_name . " WHERE usuario_id = ?";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(1, $usuario_id, PDO::PARAM_INT);
        return $stmt->execute();
    }

    // Public lookup used by imagen-firma.php (images uploaded by the previous editor stay reachable)
    public function obtenerImagenPorToken($token) {
        if (!preg_match('/^[0-9a-f]{32}$/', $token)) {
            return null;
        }

        $stmt = $this->conn->prepare("SELECT mime, contenido, updated_at FROM firmas_imagenes WHERE token = ? LIMIT 1");
        $stmt->execute([$token]);
        $imagen = $stmt->fetch(PDO::FETCH_ASSOC);

        return $imagen ?: null;
    }

    // Initial signature built from the user's profile and the company data
    public function datosPorDefecto(array $usuario) {
        $redes = [];
        foreach (array_keys(self::REDES) as $clave) {
            $redes[$clave] = [
                'on' => isset(self::REDES_EMPRESA[$clave]),
                'url' => self::REDES_EMPRESA[$clave] ?? '',
            ];
        }

        return $this->normalizarDatos([
            'name' => $usuario['nombre_completo'] ?? '',
            'role' => $usuario['cargo'] ?? '',
            'phone' => '',
            'email' => $usuario['email'] ?? '',
            'website' => self::WEB_EMPRESA,
            'address' => self::DIRECCION_EMPRESA,
            'base' => self::BASE_IMAGENES,
            'redes' => $redes,
        ]);
    }

    // Whitelist every field so only safe, bounded values are stored and rendered
    public function normalizarDatos(array $datos) {
        $normalizados = [];
        foreach (self::CAMPOS as $campo) {
            $normalizados[$campo] = $this->texto($datos[$campo] ?? '', self::MAX_TEXTO);
        }

        $base = $this->texto($datos['base'] ?? '', self::MAX_URL);
        $normalizados['base'] = ($base !== '' && $this->esUrlHttp($base)) ? $base : self::BASE_IMAGENES;

        $entrada = is_array($datos['redes'] ?? null) ? $datos['redes'] : [];
        $normalizados['redes'] = [];
        foreach (array_keys(self::REDES) as $clave) {
            $red = is_array($entrada[$clave] ?? null) ? $entrada[$clave] : [];
            $url = $this->texto($red['url'] ?? '', self::MAX_URL);
            $normalizados['redes'][$clave] = [
                'on' => !empty($red['on']),
                // Same rule as url() in mi-firma.php: a bare domain is completed with https://
                'url' => ($url === '' || $this->esUrlHttp(preg_match('#^https?://#i', $url) ? $url : 'https://' . $url)) ? $url : '',
            ];
        }

        return $normalizados;
    }

    // http(s) URL with a host and no whitespace, quotes or angle brackets.
    // Accepts non-ASCII paths that FILTER_VALIDATE_URL rejects.
    private function esUrlHttp($url) {
        return (bool) preg_match('#^https?://[^\s<>"\'`]+$#iu', $url)
            && (string) parse_url($url, PHP_URL_HOST) !== '';
    }

    private function texto($valor, $max) {
        if (!is_scalar($valor)) {
            return '';
        }
        $valor = (string) $valor;
        // Drop control characters
        $valor = preg_replace('/\p{C}/u', '', $valor) ?? '';
        return mb_substr(trim($valor), 0, $max);
    }
}
?>
