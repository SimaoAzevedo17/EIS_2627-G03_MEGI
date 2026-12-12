<?php
/** BLL controller - auth/* and profile. */
class AuthController
{
    public function login(Request $request): void
    {
        $service = new AuthService();
        $user = $service->login((string) $request->input('username', ''), (string) $request->input('password', ''));
        $pages = ['client' => 'client.php', 'courier' => 'courier.php', 'staff' => 'staff.php'];
        Response::json(['user' => $user, 'redirect' => $pages[$user['role']]]);
    }

    /** Separate entrance for the administrator (admin-login.html). */
    public function adminLogin(Request $request): void
    {
        $user = (new AuthService())->login((string) $request->input('username', ''), (string) $request->input('password', ''), true);
        Response::json(['user' => $user, 'redirect' => 'admin.php']);
    }

    public function register(Request $request): void
    {
        $user = (new AuthService())->register($request->all(), $request->file('driving_license'), $request->file('citizen_card'));
        $message = $user['account_status'] === 'active'
            ? 'Conta criada. Já pode iniciar sessão.'
            : 'Conta criada. Aguarde a aprovação antes de iniciar sessão.';
        Response::json(['user' => $user, 'message' => $message], 201);
    }

    public function logout(Request $request): void
    {
        Auth::logout();
        Response::json(['message' => 'Sessão terminada.']);
    }

    public function me(Request $request): void
    {
        $user = Auth::requireRole('client', 'courier', 'staff', 'admin');
        Response::json((new AuthService())->getUser($user['id']));
    }

    public function updateProfile(Request $request): void
    {
        $user = Auth::requireRole('client', 'courier', 'staff', 'admin');
        Response::json((new AuthService())->updateProfile($user['id'], $request->all()));
    }

    public function changePassword(Request $request): void
    {
        $user = Auth::requireRole('client', 'courier', 'staff', 'admin');
        (new AuthService())->changePassword($user['id'], $request->all());
        Response::json(['message' => 'Palavra-passe alterada com sucesso.']);
    }
}
