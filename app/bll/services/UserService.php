<?php
/**
 * BLL - Account approvals.
 *   staff approves couriers
 *   admin approves staff
 */
class UserService
{
    private const WHO_REVIEWS = ['courier' => 'staff', 'staff' => 'admin'];

    private UserDAO $users;

    public function __construct()
    {
        $this->users = new UserDAO();
    }

    public function listForReviewer(array $reviewer, string $role, ?string $status): array
    {
        $this->checkReviewer($reviewer, $role);
        if ($status !== null) {
            Validator::oneOf($status, ['pending', 'active', 'rejected'], 'Estado');
        }
        return $this->users->listByRole($role, $status);
    }

    public function review(array $reviewer, int $userId, string $decision): array
    {
        $decision = Validator::oneOf($decision, ['active', 'rejected'], 'Decisão');
        $user = $this->users->findById($userId);
        if ($user === null) {
            throw new ApiException('Utilizador não encontrado.', 404);
        }
        $this->checkReviewer($reviewer, $user['role']);
        $this->users->setStatus($userId, $decision);
        return $this->users->findById($userId);
    }

    private function checkReviewer(array $reviewer, string $role): void
    {
        $expected = self::WHO_REVIEWS[$role] ?? null;
        // The admin can also review couriers.
        if ($expected === null || ($reviewer['role'] !== $expected && $reviewer['role'] !== 'admin')) {
            throw new ApiException('Não pode gerir contas deste perfil.', 403);
        }
    }
}
