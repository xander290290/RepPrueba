<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\HttpException;
use RuntimeException;

/**
 * Guarda los ficheros subidos fuera de la carpeta pública.
 *
 * El tipo se detecta por el contenido (finfo), no por la extensión que envía
 * el navegador. Cada fichero se renombra con un identificador aleatorio, así
 * que el nombre original nunca forma parte de una ruta del disco.
 */
final class DocumentStorage
{
    /** Tipos MIME aceptados y la extensión con la que se guardan. */
    public const ALLOWED_TYPES = [
        'application/pdf' => 'pdf',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
        'application/vnd.oasis.opendocument.text' => 'odt',
        'application/vnd.oasis.opendocument.spreadsheet' => 'ods',
        'image/png' => 'png',
        'image/jpeg' => 'jpg',
    ];

    public function __construct(private string $directory, private int $maxBytes)
    {
    }

    /**
     * @param array<string, mixed>|null $file Entrada de $_FILES.
     * @return array{file: string, mime_type: string, size: int}
     */
    public function store(?array $file): array
    {
        if ($file === null || !isset($file['error'], $file['tmp_name']) || is_array($file['error'])) {
            throw HttpException::validation(['file' => 'Adjunta un único fichero en el campo "file".']);
        }

        if ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE) {
            throw new HttpException(413, 'El fichero supera el tamaño máximo permitido.');
        }
        if ($file['error'] !== UPLOAD_ERR_OK) {
            throw HttpException::validation(['file' => 'No se ha podido recibir el fichero.']);
        }

        $tmpPath = (string) $file['tmp_name'];
        $size = (int) filesize($tmpPath);
        if ($size < 1) {
            throw HttpException::validation(['file' => 'El fichero está vacío.']);
        }
        if ($size > $this->maxBytes) {
            throw new HttpException(413, 'El fichero supera el tamaño máximo permitido.');
        }

        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($tmpPath);
        if (!isset(self::ALLOWED_TYPES[$mime])) {
            throw new HttpException(415, 'Tipo de fichero no permitido. Se aceptan PDF, DOCX, XLSX, ODT, ODS, PNG y JPG.');
        }

        $this->ensureDirectory();
        $name = bin2hex(random_bytes(16)) . '.' . self::ALLOWED_TYPES[$mime];
        $target = $this->directory . DIRECTORY_SEPARATOR . $name;

        // En la web solo se aceptan ficheros subidos por HTTP. La copia directa
        // existe únicamente para los scripts de línea de comandos.
        $moved = is_uploaded_file($tmpPath)
            ? move_uploaded_file($tmpPath, $target)
            : PHP_SAPI === 'cli' && copy($tmpPath, $target);
        if (!$moved) {
            throw new RuntimeException('No se pudo guardar el fichero subido en el almacenamiento.');
        }

        return ['file' => $name, 'mime_type' => $mime, 'size' => $size];
    }

    public function path(string $name): string
    {
        if (!preg_match('/^[a-f0-9]{32}\.[a-z0-9]{2,5}$/', $name)) {
            throw new RuntimeException('Nombre de fichero almacenado no válido.');
        }

        $path = $this->directory . DIRECTORY_SEPARATOR . $name;
        if (!is_file($path)) {
            throw HttpException::notFound('El fichero del documento no está disponible.');
        }

        return $path;
    }

    public function delete(string $name): void
    {
        try {
            @unlink($this->path($name));
        } catch (HttpException) {
            // El fichero ya no existe: no hay nada que borrar.
        }
    }

    public static function extensionFor(string $mime): string
    {
        return self::ALLOWED_TYPES[$mime] ?? 'bin';
    }

    private function ensureDirectory(): void
    {
        if (!is_dir($this->directory) && !mkdir($this->directory, 0750, true) && !is_dir($this->directory)) {
            throw new RuntimeException("No se pudo crear el directorio de almacenamiento {$this->directory}.");
        }
        if (!is_writable($this->directory)) {
            throw new RuntimeException("El directorio de almacenamiento {$this->directory} no tiene permiso de escritura.");
        }
    }
}
