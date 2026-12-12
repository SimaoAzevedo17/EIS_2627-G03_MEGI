<?php
/** DAL - table "user". */
class UserDAO extends BaseDAO
{
    private const PUBLIC_COLUMNS = 'id, username, email, name, phone, nif, role, account_status,
                                    driving_license_doc, citizen_card_doc,
                                    citizen_card_number, citizen_card_expiry, driving_license_number, created_at';

    public function findById(int $id): ?array
    {
        return $this->fetchOne('SELECT ' . self::PUBLIC_COLUMNS . ' FROM user WHERE id = ?', [$id]);
    }

    public function passwordHashById(int $id): ?string
    {
        $row = $this->fetchOne('SELECT password_hash FROM user WHERE id = ?', [$id]);
        return $row['password_hash'] ?? null;
    }

    /** Includes password_hash: only used by the login. */
    public function findByUsername(string $username): ?array
    {
        return $this->fetchOne('SELECT * FROM user WHERE username = ?', [$username]);
    }

    public function usernameOrEmailTaken(string $username, string $email, int $exceptId = 0): bool
    {
        $row = $this->fetchOne(
            'SELECT id FROM user WHERE (username = ? OR email = ?) AND id <> ?',
            [$username, $email, $exceptId]
        );
        return $row !== null;
    }

    public function insert(array $u): int
    {
        $this->execute(
            'INSERT INTO user (username, password_hash, email, name, phone, nif, role, account_status,
                               driving_license_doc, citizen_card_doc,
                               citizen_card_number, citizen_card_expiry, driving_license_number)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$u['username'], $u['password_hash'], $u['email'], $u['name'], $u['phone'], $u['nif'],
             $u['role'], $u['account_status'], $u['driving_license_doc'] ?? null, $u['citizen_card_doc'] ?? null,
             $u['citizen_card_number'] ?? null, $u['citizen_card_expiry'] ?? null, $u['driving_license_number'] ?? null]
        );
        return (int) $this->db->lastInsertId();
    }

    public function updateProfile(int $id, string $name, string $email, string $phone, string $nif): void
    {
        $this->execute(
            'UPDATE user SET name = ?, email = ?, phone = ?, nif = ? WHERE id = ?',
            [$name, $email, $phone, $nif, $id]
        );
    }

    public function updatePasswordHash(int $id, string $passwordHash): void
    {
        $this->execute('UPDATE user SET password_hash = ? WHERE id = ?', [$passwordHash, $id]);
    }

    public function updateCourierDocuments(int $id, string $citizenCard, string $citizenExpiry, string $drivingLicense): void
    {
        $this->execute(
            'UPDATE user SET citizen_card_number = ?, citizen_card_expiry = ?, driving_license_number = ? WHERE id = ?',
            [$citizenCard, $citizenExpiry, $drivingLicense, $id]
        );
    }

    public function listByRole(string $role, ?string $status = null): array
    {
        if ($status === null) {
            return $this->fetchAll('SELECT ' . self::PUBLIC_COLUMNS . ' FROM user WHERE role = ? ORDER BY created_at DESC', [$role]);
        }
        return $this->fetchAll(
            'SELECT ' . self::PUBLIC_COLUMNS . ' FROM user WHERE role = ? AND account_status = ? ORDER BY created_at DESC',
            [$role, $status]
        );
    }

    public function setStatus(int $id, string $status): void
    {
        $this->execute('UPDATE user SET account_status = ? WHERE id = ?', [$status, $id]);
    }

    /** For CSV export. */
    public function listAll(): array
    {
        return $this->fetchAll('SELECT ' . self::PUBLIC_COLUMNS . ' FROM user ORDER BY id');
    }

    /**
     * CSV export in the same format as the import. Passwords are only stored encrypted (bcrypt),
     * so the hash is exported; the import accepts it in the "password_hash" column.
     */
    public function listForExport(?string $role = null): array
    {
        return $this->fetchAll(
            'SELECT username, password_hash, email, name, phone, nif, role, account_status,
                    citizen_card_number, citizen_card_expiry, driving_license_number
             FROM user WHERE (? IS NULL OR role = ?) ORDER BY id',
            [$role, $role]
        );
    }
}
