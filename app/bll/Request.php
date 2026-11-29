<?php
/**
 * BLL - Wraps the HTTP request: method, path parameters, JSON body / form fields and files.
 */
class Request
{
    public string $method;
    public array $params = [];   // values taken from the URL, e.g. {id} in orders/{id}
    private array $body;

    public function __construct()
    {
        $this->method = $_SERVER['REQUEST_METHOD'];
        $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
        if (str_contains($contentType, 'application/json')) {
            $this->body = json_decode(file_get_contents('php://input'), true) ?? [];
        } else {
            $this->body = $_POST; // normal forms and file uploads (multipart/form-data)
        }
    }

    /** Value from the body, or $default when missing. Strings are trimmed. */
    public function input(string $key, mixed $default = null): mixed
    {
        $value = $this->body[$key] ?? $default;
        return is_string($value) ? trim($value) : $value;
    }

    public function all(): array
    {
        return $this->body;
    }

    public function query(string $key, mixed $default = null): mixed
    {
        return $_GET[$key] ?? $default;
    }

    public function param(string $key): int
    {
        return (int) $this->params[$key];
    }

    public function file(string $key): ?array
    {
        if (!isset($_FILES[$key]) || $_FILES[$key]['error'] === UPLOAD_ERR_NO_FILE) {
            return null;
        }
        return $_FILES[$key];
    }

    /** Address of public_html, e.g. http://localhost/EIS_2627-G03_MEGI/public_html */
    public static function baseUrl(): string
    {
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $folder = dirname($_SERVER['SCRIPT_NAME'], 2); // .../public_html/api/index.php -> .../public_html
        return $scheme . '://' . $_SERVER['HTTP_HOST'] . rtrim($folder, '/');
    }
}
