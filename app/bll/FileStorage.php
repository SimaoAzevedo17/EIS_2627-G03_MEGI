<?php
/**
 * BLL - Saves uploaded files (vehicle documents, ID documents, e-POD) in public_html/uploads.
 * Returns the path relative to public_html, which is what we store in the database.
 */
class FileStorage
{
    private const MAX_BYTES = 2 * 1024 * 1024; // 2 MB
    private const ALLOWED = [
        'application/pdf' => 'pdf',
        'image/jpeg'      => 'jpg',
        'image/png'       => 'png',
        'image/webp'      => 'webp',
    ];

    /** $imagesOnly = true for the e-POD photo (a PDF is not a photo). */
    public static function saveUpload(array $file, string $folder, bool $imagesOnly = false): string
    {
        if ($file['error'] !== UPLOAD_ERR_OK) {
            throw new ApiException('Falha no envio do ficheiro.', 422);
        }
        if ($file['size'] > self::MAX_BYTES) {
            throw new ApiException('O ficheiro deve ter no máximo 2 MB.', 422);
        }
        // Check the real content type, not the name the user gave the file.
        $mime = mime_content_type($file['tmp_name']);
        if (!isset(self::ALLOWED[$mime])) {
            throw new ApiException('Só são aceites ficheiros PDF ou imagens.', 422);
        }
        if ($imagesOnly && !str_starts_with($mime, 'image/')) {
            throw new ApiException('A fotografia do e-POD tem de ser uma imagem (JPG, PNG ou WebP).', 422);
        }
        $name = $folder . '/' . bin2hex(random_bytes(8)) . '.' . self::ALLOWED[$mime];
        self::ensureFolder($folder);
        if (!move_uploaded_file($file['tmp_name'], UPLOAD_DIR . '/' . $name)) {
            throw new ApiException('Não foi possível guardar o ficheiro.', 500);
        }
        return 'uploads/' . $name;
    }

    /** Saves the signature drawn on the <canvas> (sent as "data:image/png;base64,..."). */
    public static function saveSignature(string $dataUrl): string
    {
        if (!preg_match('#^data:image/png;base64,([A-Za-z0-9+/=]+)$#', $dataUrl, $m)) {
            throw new ApiException('Assinatura inválida.', 422);
        }
        $bytes = base64_decode($m[1]);
        if (strlen($bytes) > self::MAX_BYTES) {
            throw new ApiException('A assinatura é demasiado grande.', 422);
        }
        $name = 'epod/' . bin2hex(random_bytes(8)) . '.png';
        self::ensureFolder('epod');
        file_put_contents(UPLOAD_DIR . '/' . $name, $bytes);
        return 'uploads/' . $name;
    }

    private static function ensureFolder(string $folder): void
    {
        if (!is_dir(UPLOAD_DIR . '/' . $folder)) {
            mkdir(UPLOAD_DIR . '/' . $folder, 0775, true);
        }
    }
}
