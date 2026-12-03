<?php
/** DAL - tables "vehicle" and "vehicle_type". */
class VehicleDAO extends BaseDAO
{
    // Every vehicle query joins its type, because the capacity lives in vehicle_type.
    private const SELECT = 'SELECT v.*, t.type_name, t.max_weight_kg, t.max_volume_m3, u.name AS courier_name, u.username AS courier_username
                            FROM vehicle v
                            JOIN vehicle_type t ON t.id = v.vehicle_type_id
                            JOIN user u ON u.id = v.courier_id';

    public function listTypes(): array
    {
        return $this->fetchAll('SELECT * FROM vehicle_type ORDER BY max_weight_kg');
    }

    public function findTypeById(int $id): ?array
    {
        return $this->fetchOne('SELECT * FROM vehicle_type WHERE id = ?', [$id]);
    }

    public function findTypeByName(string $name): ?array
    {
        return $this->fetchOne('SELECT * FROM vehicle_type WHERE type_name = ?', [$name]);
    }

    public function findById(int $id): ?array
    {
        return $this->fetchOne(self::SELECT . ' WHERE v.id = ?', [$id]);
    }

    public function listByCourier(int $courierId): array
    {
        return $this->fetchAll(self::SELECT . ' WHERE v.courier_id = ? ORDER BY v.created_at DESC', [$courierId]);
    }

    public function listAll(): array
    {
        return $this->fetchAll(self::SELECT . ' ORDER BY v.approval_status = \'pending\' DESC, v.created_at DESC');
    }

    /** Approved vehicles whose insurance and inspection are still valid today. */
    public function listUsableByCourier(int $courierId): array
    {
        return $this->fetchAll(
            self::SELECT . " WHERE v.courier_id = ?
                               AND v.approval_status = 'approved'
                               AND v.insurance_expiry_date >= CURDATE()
                               AND v.inspection_expiry_date >= CURDATE()
                             ORDER BY t.max_weight_kg",
            [$courierId]
        );
    }

    public function plateTaken(string $plate, int $exceptId = 0): bool
    {
        return $this->fetchOne('SELECT id FROM vehicle WHERE license_plate = ? AND id <> ?', [$plate, $exceptId]) !== null;
    }

    public function insert(array $v): int
    {
        $this->execute(
            'INSERT INTO vehicle (courier_id, vehicle_type_id, license_plate, model,
                                  insurance_expiry_date, inspection_expiry_date, insurance_doc, inspection_doc, approval_status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$v['courier_id'], $v['vehicle_type_id'], $v['license_plate'], $v['model'],
             $v['insurance_expiry_date'], $v['inspection_expiry_date'],
             $v['insurance_doc'] ?? null, $v['inspection_doc'] ?? null, $v['approval_status'] ?? 'pending']
        );
        return (int) $this->db->lastInsertId();
    }

    /** New documents/dates go back to staff for approval (status "pending"). */
    public function updateDocuments(int $id, string $insuranceDate, string $inspectionDate,
                                    ?string $insuranceDoc, ?string $inspectionDoc): void
    {
        $this->execute(
            "UPDATE vehicle
             SET insurance_expiry_date = ?, inspection_expiry_date = ?,
                 insurance_doc  = COALESCE(?, insurance_doc),
                 inspection_doc = COALESCE(?, inspection_doc),
                 approval_status = 'pending'
             WHERE id = ?",
            [$insuranceDate, $inspectionDate, $insuranceDoc, $inspectionDoc, $id]
        );
    }

    public function setApproval(int $id, string $status): void
    {
        $this->execute('UPDATE vehicle SET approval_status = ? WHERE id = ?', [$status, $id]);
    }

    /** Staff alerts: documents expired or expiring in the next 30 days. */
    public function listExpiringDocuments(): array
    {
        return $this->fetchAll(
            self::SELECT . ' WHERE v.insurance_expiry_date  <= DATE_ADD(CURDATE(), INTERVAL 30 DAY)
                              OR v.inspection_expiry_date <= DATE_ADD(CURDATE(), INTERVAL 30 DAY)
                             ORDER BY LEAST(v.insurance_expiry_date, v.inspection_expiry_date)'
        );
    }
}
