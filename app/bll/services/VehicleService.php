<?php
/** BLL - Courier vehicles and their approval by staff. */
class VehicleService
{
    private VehicleDAO $vehicles;

    public function __construct()
    {
        $this->vehicles = new VehicleDAO();
    }

    public function types(): array
    {
        return $this->vehicles->listTypes();
    }

    /** Courier sees his own vehicles, staff/admin see all. */
    public function listFor(array $user): array
    {
        $list = $user['role'] === 'courier'
            ? $this->vehicles->listByCourier($user['id'])
            : $this->vehicles->listAll();
        return array_map([$this, 'addDocumentState'], $list);
    }

    public function usableFor(int $courierId): array
    {
        return $this->vehicles->listUsableByCourier($courierId);
    }

    public function create(int $courierId, array $data, ?array $insuranceDoc, ?array $inspectionDoc): array
    {
        $plate = strtoupper(Validator::text($data['license_plate'] ?? '', 'Matrícula', 20));
        if ($this->vehicles->plateTaken($plate)) {
            throw new ApiException('Já existe um veículo com esta matrícula.', 409);
        }
        if ($insuranceDoc === null || $inspectionDoc === null) {
            throw new ApiException('Envie o documento do seguro e o da inspeção.', 422);
        }
        $typeId = Validator::integer($data['vehicle_type_id'] ?? null, 'Tipo de veículo');
        if ($this->vehicles->findTypeById($typeId) === null) {
            throw new ApiException('Escolha um tipo de veículo válido.', 422);
        }
        $id = $this->vehicles->insert([
            'courier_id'             => $courierId,
            'vehicle_type_id'        => $typeId,
            'license_plate'          => $plate,
            'model'                  => Validator::text($data['model'] ?? '', 'Modelo', 80),
            'insurance_expiry_date'  => $this->validUntil($data['insurance_expiry_date'] ?? '', 'Validade do seguro'),
            'inspection_expiry_date' => $this->validUntil($data['inspection_expiry_date'] ?? '', 'Validade da inspeção'),
            'insurance_doc'          => FileStorage::saveUpload($insuranceDoc, 'docs'),
            'inspection_doc'         => FileStorage::saveUpload($inspectionDoc, 'docs'),
        ]);
        return $this->vehicles->findById($id);
    }

    /** New certificates: vehicle goes back to "pending" and staff gets an alert. */
    public function updateDocuments(int $vehicleId, int $courierId, array $data, ?array $insuranceDoc, ?array $inspectionDoc): array
    {
        $vehicle = $this->vehicles->findById($vehicleId);
        if ($vehicle === null || (int) $vehicle['courier_id'] !== $courierId || $vehicle['removed_at'] !== null) {
            throw new ApiException('Veículo não encontrado.', 404);
        }
        if ($insuranceDoc === null && $inspectionDoc === null) {
            throw new ApiException('Envie pelo menos um documento novo.', 422);
        }
        $this->vehicles->updateDocuments(
            $vehicleId,
            $this->validUntil($data['insurance_expiry_date'] ?? '', 'Validade do seguro'),
            $this->validUntil($data['inspection_expiry_date'] ?? '', 'Validade da inspeção'),
            $insuranceDoc ? FileStorage::saveUpload($insuranceDoc, 'docs') : null,
            $inspectionDoc ? FileStorage::saveUpload($inspectionDoc, 'docs') : null
        );
        return $this->vehicles->findById($vehicleId);
    }

    /**
     * Courier removes a vehicle. A vehicle never used in a route is deleted;
     * one used in old routes is only hidden, so the order history keeps its plate and model.
     */
    public function remove(int $vehicleId, int $courierId): void
    {
        $this->ownVehicle($vehicleId, $courierId);
        if ($this->vehicles->hasRoutes($vehicleId)) {
            $this->vehicles->markRemoved($vehicleId);
        } else {
            $this->vehicles->delete($vehicleId);
        }
    }

    /** The courier's own vehicle, not removed and not in use by an active route (needed to remove it). */
    private function ownVehicle(int $vehicleId, int $courierId): array
    {
        $vehicle = $this->vehicles->findById($vehicleId);
        if ($vehicle === null || (int) $vehicle['courier_id'] !== $courierId || $vehicle['removed_at'] !== null) {
            throw new ApiException('Veículo não encontrado.', 404);
        }
        if ($this->vehicles->isInActiveRoute($vehicleId)) {
            throw new ApiException('Este veículo está a ser usado na sua rota ativa. Conclua ou cancele as encomendas da rota primeiro.', 409);
        }
        return $vehicle;
    }

    /** Expiry date sent by the courier: a valid date that has not passed yet. */
    private function validUntil(mixed $value, string $label): string
    {
        $date = Validator::date($value, $label);
        if ($date < date('Y-m-d')) {
            throw new ApiException("O campo \"$label\" não pode ser uma data já passada.", 422);
        }
        return $date;
    }

    public function review(int $vehicleId, string $decision): array
    {
        $decision = Validator::oneOf($decision, ['approved', 'rejected'], 'Decisão');
        if ($this->vehicles->findById($vehicleId) === null) {
            throw new ApiException('Veículo não encontrado.', 404);
        }
        $this->vehicles->setApproval($vehicleId, $decision);
        return $this->vehicles->findById($vehicleId);
    }

    /** Staff alerts: pending documents + expired/expiring certificates. */
    public function alerts(): array
    {
        return array_map([$this, 'addDocumentState'], $this->vehicles->listExpiringDocuments());
    }

    /** Adds "ok" / "expiring" / "expired" for the insurance and the inspection. */
    private function addDocumentState(array $vehicle): array
    {
        $today = new DateTime('today');
        $limit = (new DateTime('today'))->modify('+30 days');
        foreach (['insurance', 'inspection'] as $doc) {
            $date = new DateTime($vehicle[$doc . '_expiry_date']);
            $vehicle[$doc . '_state'] = $date < $today ? 'expired' : ($date <= $limit ? 'expiring' : 'ok');
        }
        return $vehicle;
    }
}
