<?php
/**
 * BLL - Session helpers. After login, $_SESSION['user'] = ['id', 'name', 'role'].
 */
class Auth
{
    public static function login(array $user): void
    {
        session_regenerate_id(true); // new session id after login (prevents session fixation)
        $_SESSION['user'] = ['id' => (int) $user['id'], 'name' => $user['name'], 'role' => $user['role']];
    }

    public static function logout(): void
    {
        $_SESSION = [];
        session_destroy();
    }

    public static function user(): ?array
    {
        return $_SESSION['user'] ?? null;
    }

    public static function id(): int
    {
        return self::user()['id'];
    }

    /** Used by the API: stops with 401/403 when the user is not allowed. */
    public static function requireRole(string ...$roles): array
    {
        $user = self::user();
        if ($user === null) {
            throw new ApiException('Sessão expirada. Inicie sessão novamente.', 401);
        }
        if (!in_array($user['role'], $roles, true)) {
            throw new ApiException('Não tem permissão para esta operação.', 403);
        }
        return $user;
    }

    /** Used at the top of the protected pages: redirects to the login page. */
    public static function requirePageRole(string $role): array
    {
        $user = self::user();
        if ($user === null || $user['role'] !== $role) {
            header('Location: ' . ($role === 'admin' ? 'admin-login.html' : 'login.html'));
            exit;
        }
        return $user;
    }
}
