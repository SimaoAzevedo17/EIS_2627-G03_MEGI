<?php
/**
 * BLL - CSV import (seed data) and export.
 * Files use ";" as separator (Excel PT default); "," is also accepted on import.
 *
 * Import formats (first line = header with these names):
 *   users:    username;password;email;name;phone;nif;role;account_status
 *   vehicles: courier_username;type_name;license_plate;model;insurance_expiry_date;inspection_expiry_date;approval_status
 *   orders:   client_username;origin_lat;origin_long;dest_lat;dest_long;description;category;weight_kg;volume_m3;quantity;paid
 *
 * Each row is saved on its own. Rows with errors are skipped and reported.
 */
class CsvService
{
    public const ENTITIES = ['users', 'staff', 'vehicles', 'orders'];

    public function export(string $entity): array
    {
        Validator::oneOf($entity, self::ENTITIES, 'Entidade');
        return match ($entity) {
            'users'    => (new UserDAO())->listAll(),
            'staff'    => (new UserDAO())->listByRole('staff'),
            'vehicles' => array_map(fn ($v) => [
                'id' => $v['id'], 'courier' => $v['courier_name'], 'type_name' => $v['type_name'],
                'license_plate' => $v['license_plate'], 'model' => $v['model'],
                'insurance_expiry_date' => $v['insurance_expiry_date'],
                'inspection_expiry_date' => $v['inspection_expiry_date'],
                'approval_status' => $v['approval_status'], 'created_at' => $v['created_at'],
            ], (new VehicleDAO())->listAll()),
            'orders'   => (new OrderDAO())->listAll(),
        };
    }

    public function import(string $entity, ?array $file): array
    {
        Validator::oneOf($entity, ['users', 'staff', 'vehicles', 'orders'], 'Entidade');
        if ($file === null || $file['error'] !== UPLOAD_ERR_OK) {
            throw new ApiException('Escolha um ficheiro CSV.', 422);
        }
        $rows = $this->readCsv($file['tmp_name']);
        $imported = 0;
        $errors = [];
        foreach ($rows as $index => $row) {
            $line = $index + 2; // +1 header, +1 because humans count from 1
            try {
                Database::transaction(fn () => match ($entity) {
                    'users', 'staff' => $this->importUser($row, $entity === 'staff' ? 'staff' : null),
                    'vehicles'       => $this->importVehicle($row),
                    'orders'         => $this->importOrder($row),
                });
                $imported++;
            } catch (ApiException $e) {
                $errors[] = "Linha $line: " . $e->getMessage();
            } catch (PDOException $e) {
                $errors[] = "Linha $line: erro na base de dados (dados duplicados ou inválidos).";
            }
        }
        return ['imported' => $imported, 'errors' => $errors];
    }

    /** Returns the rows as ['column name' => value]. */
    private function readCsv(string $path): array
    {
        $content = file_get_contents($path);
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content); // remove Excel BOM
        $lines = preg_split('/\r\n|\n|\r/', trim($content));
        $separator = substr_count($lines[0], ';') >= substr_count($lines[0], ',') ? ';' : ',';
        $header = array_map('trim', str_getcsv(array_shift($lines), $separator));
        $rows = [];
        foreach ($lines as $line) {
            if (trim($line) === '') {
                continue;
            }
            $values = str_getcsv($line, $separator);
            if (count($values) !== count($header)) {
                $values = array_pad(array_slice($values, 0, count($header)), count($header), '');
            }
            $rows[] = array_combine($header, array_map('trim', $values));
        }
        return $rows;
    }

    private function importUser(array $row, ?string $forcedRole): void
    {
        $users = new UserDAO();
        $role = $forcedRole ?? Validator::oneOf($row['role'] ?? '', ['client', 'courier', 'staff', 'admin'], 'role');
        $user = [
            'username' => Validator::text($row['username'] ?? '', 'username', 50),
            'email'    => Validator::email($row['email'] ?? ''),
            'name'     => Validator::text($row['name'] ?? '', 'name'),
            'phone'    => Validator::nineDigits($row['phone'] ?? '', 'phone'),
            'nif'      => Validator::nineDigits($row['nif'] ?? '', 'nif'),
            'role'     => $role,
            'account_status' => Validator::oneOf($row['account_status'] ?? 'active', ['pending', 'active', 'rejected'], 'account_status'),
        ];
        $password = $row['password'] ?? '';
        if (strlen($password) < 8) {
            throw new ApiException('password com menos de 8 caracteres.');
        }
        if ($users->usernameOrEmailTaken($user['username'], $user['email'])) {
            throw new ApiException("utilizador ou email já existe ({$user['username']}).");
        }
        $user['password_hash'] = password_hash($password, PASSWORD_DEFAULT);
        $users->insert($user);
    }

    private function importVehicle(array $row): void
    {
        $courier = (new UserDAO())->findByUsername($row['courier_username'] ?? '');
        if ($courier === null || $courier['role'] !== 'courier') {
            throw new ApiException('courier_username não é um estafeta.');
        }
        $vehicles = new VehicleDAO();
        $type = $vehicles->findTypeByName($row['type_name'] ?? '');
        if ($type === null) {
            throw new ApiException('type_name desconhecido (use Bicicleta, Motociclo, Carrinha ou Camião).');
        }
        $plate = strtoupper(Validator::text($row['license_plate'] ?? '', 'license_plate', 20));
        if ($vehicles->plateTaken($plate)) {
            throw new ApiException("matrícula $plate já existe.");
        }
        $vehicles->insert([
            'courier_id'             => $courier['id'],
            'vehicle_type_id'        => $type['id'],
            'license_plate'          => $plate,
            'model'                  => Validator::text($row['model'] ?? '', 'model', 80),
            'insurance_expiry_date'  => Validator::date($row['insurance_expiry_date'] ?? '', 'insurance_expiry_date'),
            'inspection_expiry_date' => Validator::date($row['inspection_expiry_date'] ?? '', 'inspection_expiry_date'),
            'approval_status'        => Validator::oneOf($row['approval_status'] ?? 'pending', ['pending', 'approved', 'rejected'], 'approval_status'),
        ]);
    }

    private function importOrder(array $row): void
    {
        $client = (new UserDAO())->findByUsername($row['client_username'] ?? '');
        if ($client === null || $client['role'] !== 'client') {
            throw new ApiException('client_username não é um cliente.');
        }
        $orderData = $row;
        $orderData['products'] = [[
            'description' => $row['description'] ?? '', 'category' => $row['category'] ?? '',
            'weight_kg' => $row['weight_kg'] ?? null, 'volume_m3' => $row['volume_m3'] ?? null,
            'quantity' => $row['quantity'] ?? 1,
        ]];
        $orderId = (new OrderService())->createInsideTransaction((int) $client['id'], $orderData);

        if (strtolower($row['paid'] ?? '') === 'yes' || ($row['paid'] ?? '') === '1') {
            $order = (new OrderDAO())->findById($orderId);
            $payments = new PaymentDAO();
            $paymentId = $payments->insert($orderId, 'order', (float) $order['price']);
            $payments->setGatewayRef($paymentId, 'csv_import');
            $payments->markPaid($paymentId);
            (new OrderDAO())->markPaid($orderId);
        }
    }
}
