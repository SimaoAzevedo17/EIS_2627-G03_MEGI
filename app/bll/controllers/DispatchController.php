<?php
/** BLL controller - WP3 delivery proposals. */
class DispatchController
{
    public function current(Request $request): void
    {
        $courier = Auth::requireRole('courier');
        Response::json(['offer' => (new DispatchService())->currentOffer($courier['id'])]);
    }

    public function accept(Request $request): void
    {
        $courier = Auth::requireRole('courier');
        $route = (new DispatchService())->accept($request->param('id'), $courier['id'], (int) $request->input('vehicle_id', 0));
        Response::json($route);
    }

    public function decline(Request $request): void
    {
        $courier = Auth::requireRole('courier');
        (new DispatchService())->decline($request->param('id'), $courier['id']);
        Response::json(['message' => 'Proposta recusada.']);
    }
}
