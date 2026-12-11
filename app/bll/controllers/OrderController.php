<?php
/** BLL controller - client orders. */
class OrderController
{
    /** Public list of product categories (combo box of the order form). */
    public function categories(Request $request): void
    {
        Response::json(OrderService::PRODUCT_CATEGORIES);
    }

    public function listMine(Request $request): void
    {
        $client = Auth::requireRole('client');
        Response::json((new OrderService())->listForClient($client['id']));
    }

    public function create(Request $request): void
    {
        $client = Auth::requireRole('client');
        Response::json((new OrderService())->create($client['id'], $request->all()), 201);
    }

    public function show(Request $request): void
    {
        $user = Auth::requireRole('client', 'courier', 'staff', 'admin');
        Response::json((new OrderService())->getForUser($request->param('id'), $user));
    }

    public function cancelByClient(Request $request): void
    {
        $client = Auth::requireRole('client');
        Response::json((new OrderService())->cancelByClient($request->param('id'), $client['id']));
    }
}
