<?php
/** BLL controller - vehicles. */
class VehicleController
{
    public function types(Request $request): void
    {
        Response::json((new VehicleService())->types());
    }

    public function index(Request $request): void
    {
        $user = Auth::requireRole('courier', 'staff', 'admin');
        Response::json((new VehicleService())->listFor($user));
    }

    public function create(Request $request): void
    {
        $courier = Auth::requireRole('courier');
        $vehicle = (new VehicleService())->create($courier['id'], $request->all(), $request->file('insurance_doc'), $request->file('inspection_doc'));
        Response::json($vehicle, 201);
    }

    public function updateDocuments(Request $request): void
    {
        $courier = Auth::requireRole('courier');
        Response::json((new VehicleService())->updateDocuments(
            $request->param('id'), $courier['id'], $request->all(),
            $request->file('insurance_doc'), $request->file('inspection_doc')
        ));
    }

    public function remove(Request $request): void
    {
        $courier = Auth::requireRole('courier');
        (new VehicleService())->remove($request->param('id'), $courier['id']);
        Response::json(['message' => 'Veículo removido.']);
    }

    public function review(Request $request): void
    {
        Auth::requireRole('staff', 'admin');
        Response::json((new VehicleService())->review($request->param('id'), (string) $request->input('decision')));
    }

    public function alerts(Request $request): void
    {
        Auth::requireRole('staff', 'admin');
        Response::json((new VehicleService())->alerts());
    }
}
