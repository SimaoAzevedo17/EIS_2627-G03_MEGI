<?php
/** BLL controller - courier work: available orders, route (WP2), status changes, re-weighing (WP4). */
class CourierController
{
    public function availableOrders(Request $request): void
    {
        $courier = Auth::requireRole('courier');
        Response::json((new RouteService())->availableOrders($courier['id']));
    }

    public function activeRoute(Request $request): void
    {
        $courier = Auth::requireRole('courier');
        Response::json([
            'route'    => (new RouteService())->getActiveRoute($courier['id']),
            'vehicles' => (new VehicleService())->usableFor($courier['id']),
        ]);
    }

    /** Body: { "vehicle_id": 1, "order_ids": [3, 5, 8] } */
    public function addOrdersToRoute(Request $request): void
    {
        $courier = Auth::requireRole('courier');
        $orderIds = $request->input('order_ids', []);
        if (!is_array($orderIds)) {
            throw new ApiException('order_ids deve ser uma lista.', 422);
        }
        $route = (new RouteService())->addOrders($courier['id'], (int) $request->input('vehicle_id', 0), $orderIds);
        Response::json($route);
    }

    public function history(Request $request): void
    {
        $courier = Auth::requireRole('courier');
        Response::json((new RouteService())->history($courier['id']));
    }

    public function startDelivery(Request $request): void
    {
        $courier = Auth::requireRole('courier');
        (new RouteService())->startDelivery($request->param('id'), $courier['id']);
        Response::json(['message' => 'Entrega iniciada.']);
    }

    public function releaseOrder(Request $request): void
    {
        $courier = Auth::requireRole('courier');
        (new RouteService())->release($request->param('id'), $courier['id']);
        Response::json(['message' => 'Encomenda devolvida à lista de encomendas disponíveis.']);
    }

    public function weigh(Request $request): void
    {
        $courier = Auth::requireRole('courier');
        Response::json((new RtoService())->weigh($request->param('id'), $courier['id'], $request->input('real_weight_kg')));
    }

    /** multipart/form-data: signature (data URL text) and/or photo (file). */
    public function complete(Request $request): void
    {
        $courier = Auth::requireRole('courier');
        $status = (new RouteService())->complete($request->param('id'), $courier['id'], $request->input('signature'), $request->file('photo'));
        Response::json([
            'status'  => $status,
            'message' => $status === 'returned' ? 'Encomenda devolvida à origem (RTO) com e-POD.' : 'Entrega concluída com e-POD.',
        ]);
    }
}
