<?php
/** BLL - Login, registration and own profile. */
class AuthService
{
    private UserDAO $users;

    public function __construct()
    {
        $this->users = new UserDAO();
    }

    /**
     * Two separate entrances:
     *   - the public login (login.html) is for clients, couriers and staff only;
     *   - the administrator signs in only through admin-login.html ($adminArea = true).
     * A user who uses the wrong entrance gets the same message as a wrong password,
     * so the public page does not even reveal which accounts are administrators.
     */
    public function login(string $username, string $password, bool $adminArea = false): array
    {
        $user = $this->users->findByUsername($username);
        // password_verify compares the typed password with the bcrypt hash saved in the DB.
        if ($user === null || !password_verify($password, $user['password_hash'])) {
            throw new ApiException('Utilizador ou palavra-passe incorretos.', 401);
        }
        $isAdmin = $user['role'] === 'admin';
        if ($isAdmin !== $adminArea) {
            throw new ApiException('Utilizador ou palavra-passe incorretos.', 401);
        }
        if ($user['account_status'] === 'pending') {
            throw new ApiException('A sua conta ainda aguarda aprovação.', 403);
        }
        if ($user['account_status'] === 'rejected') {
            throw new ApiException('O seu registo foi rejeitado.', 403);
        }
        Auth::login($user);
        unset($user['password_hash']);
        return $user;
    }

    /**
     * Clients are active immediately. Couriers wait for staff approval,
     * staff wait for admin approval. Admins can't self-register.
     */
    public function register(array $data, ?array $drivingLicense, ?array $citizenCard): array
    {
        $role = Validator::oneOf($data['role'] ?? '', ['client', 'courier', 'staff'], 'Perfil');
        $user = [
            'username' => Validator::text($data['username'] ?? '', 'Utilizador', 50),
            'email'    => Validator::email($data['email'] ?? ''),
            'name'     => Validator::text($data['name'] ?? '', 'Nome'),
            'phone'    => Validator::nineDigits($data['phone'] ?? '', 'Telefone'),
            'nif'      => Validator::nineDigits($data['nif'] ?? '', 'NIF'),
            'role'     => $role,
            'account_status' => $role === 'client' ? 'active' : 'pending',
        ];
        $password = (string) ($data['password'] ?? '');
        if (strlen($password) < 8) {
            throw new ApiException('A palavra-passe deve ter pelo menos 8 caracteres.', 422);
        }
        if ($this->users->usernameOrEmailTaken($user['username'], $user['email'])) {
            throw new ApiException('Já existe uma conta com esse utilizador ou email.', 409);
        }
        if ($role === 'courier') {
            if ($drivingLicense === null || $citizenCard === null) {
                throw new ApiException('Os estafetas devem enviar a carta de condução e o cartão de cidadão.', 422);
            }
            // Couriers also give the CC number + expiry and the driving licence number.
            $user['citizen_card_number']    = Validator::citizenCard($data['citizen_card_number'] ?? '');
            $user['citizen_card_expiry']    = Validator::futureDate($data['citizen_card_expiry'] ?? '', 'Validade do Cartão de Cidadão');
            $user['driving_license_number'] = Validator::drivingLicense($data['driving_license_number'] ?? '');
            $user['driving_license_doc'] = FileStorage::saveUpload($drivingLicense, 'docs');
            $user['citizen_card_doc'] = FileStorage::saveUpload($citizenCard, 'docs');
        }

        // Never store the password itself, only its bcrypt hash.
        $user['password_hash'] = password_hash($password, PASSWORD_DEFAULT);
        $user['id'] = $this->users->insert($user);
        unset($user['password_hash']);
        return $user;
    }

    public function updateProfile(int $userId, array $data): array
    {
        $name  = Validator::text($data['name'] ?? '', 'Nome');
        $email = Validator::email($data['email'] ?? '');
        $phone = Validator::nineDigits($data['phone'] ?? '', 'Telefone');
        $nif   = Validator::nineDigits($data['nif'] ?? '', 'NIF');
        $current = $this->users->findById($userId);
        if ($this->users->usernameOrEmailTaken($current['username'], $email, $userId)) {
            throw new ApiException('Esse email já está a ser usado por outra conta.', 409);
        }
        if ($current['role'] === 'courier') {
            // Couriers also keep their Cartão de Cidadão (number + expiry) and driving licence number up to date.
            $citizenCard    = Validator::citizenCard($data['citizen_card_number'] ?? '');
            $citizenExpiry  = Validator::futureDate($data['citizen_card_expiry'] ?? '', 'Validade do Cartão de Cidadão');
            $drivingLicense = Validator::drivingLicense($data['driving_license_number'] ?? '');
        }
        $this->users->updateProfile($userId, $name, $email, $phone, $nif);
        if ($current['role'] === 'courier') {
            $this->users->updateCourierDocuments($userId, $citizenCard, $citizenExpiry, $drivingLicense);
        }
        $_SESSION['user']['name'] = $name;
        return $this->users->findById($userId);
    }

    public function changePassword(int $userId, array $data): void
    {
        $currentPassword = $data['current_password'] ?? null;
        $newPassword = $data['new_password'] ?? null;
        $confirmPassword = $data['confirm_password'] ?? null;

        if (!is_string($currentPassword) || $currentPassword === '') {
            throw new ApiException('Introduza a palavra-passe atual.', 422);
        }
        if (!is_string($newPassword) || preg_match('/^.{8,}$/us', $newPassword) !== 1) {
            throw new ApiException('A nova palavra-passe deve ter pelo menos 8 caracteres.', 422);
        }
        if (!is_string($confirmPassword) || $newPassword !== $confirmPassword) {
            throw new ApiException('A confirmação da nova palavra-passe não corresponde.', 422);
        }

        $passwordHash = $this->users->passwordHashById($userId);
        if ($passwordHash === null || !password_verify($currentPassword, $passwordHash)) {
            throw new ApiException('A palavra-passe atual está incorreta.', 422);
        }
        if (password_verify($newPassword, $passwordHash)) {
            throw new ApiException('A nova palavra-passe deve ser diferente da atual.', 422);
        }

        $this->users->updatePasswordHash($userId, password_hash($newPassword, PASSWORD_DEFAULT));
        session_regenerate_id(true);
    }

    public function getUser(int $id): ?array
    {
        return $this->users->findById($id);
    }
}
