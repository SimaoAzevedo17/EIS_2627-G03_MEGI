<?php
/** BLL controller - stats/* */
class StatsController
{
    public function publicStats(Request $request): void
    {
        Response::json((new StatsService())->publicStats()); // no login needed
    }

    public function adminStats(Request $request): void
    {
        Auth::requireRole('admin');
        Response::json((new StatsService())->adminStats());
    }
}
