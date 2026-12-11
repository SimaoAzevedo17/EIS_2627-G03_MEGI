<?php
/**
 * BLL - CSV import (seed data) and export.
 * Files use ";" as separator (Excel PT default); "," is also accepted on import.
 *
 * Import and export use the same formats (first line = header with these names):
 *   users:    username;password;email;name;phone;nif;role;account_status;citizen_card_number;citizen_card_expiry;driving_license_number
 *             (the last three are required for couriers and ignored for the other roles)
 *             (the export writes "password_hash" instead of "password": passwords are only stored encrypted;
 *              the import accepts either column)
 *   staff:    same as users (role is always staff)
 *   vehicles: courier_username;type_name;license_plate;model;insurance_expiry_date;inspection_expiry_date;approval_status
 *   orders:   order_ref;client_username;origin_lat;origin_long;dest_lat;dest_long;description;category;weight_kg;volume_m3;quantity;paid
 *             one line per product; lines with the same order_ref are one order (order_ref is optional)
 *             category must be one of OrderService::PRODUCT_CATEGORIES (Documentos, Eletrónica, Alimentação e bebidas, ...)
 *
 * Each row (or order) is saved on its own. Rows with errors are skipped and reported.
 */
class CsvService
{
    public const ENTITIES = ['users', 'staff', 'vehicles', 'orders'];

    public function export(string $entity): array
    {
        Validator::oneOf($entity, self::ENTITIES, 'Entidade');
        // Same columns as the import, so an exported file can be imported again.
        return match ($entity) {
            'users'    => (new UserDAO())->listForExport(),
            'staff'    => (new UserDAO())->listForExport('staff'),
            'vehicles' => array_map(fn ($v) => [
                'courier_username' => $v['courier_username'], 'type_name' => $v['type_name'],
                'license_plate' => $v['license_plate'], 'model' => $v['model'],
                'insurance_expiry_date' => $v['insurance_expiry_date'],
                'inspection_expiry_date' => $v['inspection_expiry_date'],
                'approval_status' => $v['approval_status'],
            ], (new VehicleDAO())->listAll()),
            'orders'   => (new OrderDAO())->listForExport(),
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
        // Orders: lines with the same order_ref become one order with several products.
        $items = $entity === 'orders' ? $this->groupOrderLines($rows) : array_map(fn ($row) => [$row], $rows);
        foreach ($items as $index => $group) {
            $line = $index + 2; // +1 header, +1 because humans count from 1 (first line of the group)
            $row = $group[0];
            try {
                Database::transaction(fn () => match ($entity) {
                    'users', 'staff' => $this->importUser($row, $entity === 'staff' ? 'staff' : null),
                    'vehicles'       => $this->importVehicle($row),
                    'orders'         => $this->importOrder($group),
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

    /** Groups order lines by order_ref (keeps the index of the first line, for error messages). */
    private function groupOrderLines(array $rows): array
    {
        $groups = [];
        $firstIndex = [];
        foreach ($rows as $index => $row) {
            $ref = trim((string) ($row['order_ref'] ?? ''));
            $key = $ref === '' ? 'line' . $index : 'ref' . $ref;
            if (!isset($firstIndex[$key])) {
                $firstIndex[$key] = $index;
            }
            $groups[$firstIndex[$key]][] = $row;
        }
        return $groups;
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
        if ($role === 'courier') {
            $user['citizen_card_number']    = Validator::citizenCard($row['citizen_card_number'] ?? '');
            $user['citizen_card_expiry']    = Validator::date($row['citizen_card_expiry'] ?? '', 'citizen_card_expiry');
            $user['driving_license_number'] = Validator::drivingLicense($row['driving_license_number'] ?? '');
        }
        if ($users->usernameOrEmailTaken($user['username'], $user['email'])) {
            throw new ApiException("utilizador ou email já existe ({$user['username']}).");
        }
        $hash = $row['password_hash'] ?? '';
        if (($row['password'] ?? '') === '' && $hash !== '') {
            // File exported by this application: the password is already encrypted (bcrypt).
            if (password_get_info($hash)['algoName'] === 'unknown') {
                throw new ApiException('password_hash inválido.');
            }
            $user['password_hash'] = $hash;
        } else {
            $password = $row['password'] ?? '';
            if (strlen($password) < 8) {
                throw new ApiException('palavra-passe com menos de 8 caracteres.');
            }
            $user['password_hash'] = password_hash($password, PASSWORD_DEFAULT);
        }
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

    /** $lines = the CSV lines of one order (one per product); the order fields come from the first line. */
    private function importOrder(array $lines): void
    {
        $row = $lines[0];
        $client = (new UserDAO())->findByUsername($row['client_username'] ?? '');
        if ($client === null || $client['role'] !== 'client') {
            throw new ApiException('client_username não é um cliente.');
        }
        $orderData = $row;
        $orderData['products'] = array_map(fn ($line) => [
            'description' => $line['description'] ?? '', 'category' => $line['category'] ?? '',
            'weight_kg' => $line['weight_kg'] ?? null, 'volume_m3' => $line['volume_m3'] ?? null,
            'quantity' => ($line['quantity'] ?? '') === '' ? 1 : $line['quantity'],
        ], $lines);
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
