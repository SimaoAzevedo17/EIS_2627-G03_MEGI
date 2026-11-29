<?php
/** BLL controller - pricing/* */
class PricingController
{
    public function show(Request $request): void
    {
        Response::json((new PricingService())->getRates());
    }

    public function update(Request $request): void
    {
        $admin = Auth::requireRole('admin');
        Response::json((new PricingService())->updateRates($request->all(), $admin['id']));
    }

    /** Price preview for the order form. */
    public function quote(Request $request): void
    {
        Auth::requireRole('client');
        Response::json((new OrderService())->quote($request->all()));
    }
}
