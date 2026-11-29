<?php
/** BLL controller - account approvals. GET users?role=courier&status=pending */
class UserController
{
    public function index(Request $request): void
    {
        $reviewer = Auth::requireRole('staff', 'admin');
        Response::json((new UserService())->listForReviewer($reviewer, (string) $request->query('role', ''), $request->query('status')));
    }

    /** Body: { "decision": "active" | "rejected" } */
    public function review(Request $request): void
    {
        $reviewer = Auth::requireRole('staff', 'admin');
        Response::json((new UserService())->review($reviewer, $request->param('id'), (string) $request->input('decision')));
    }
}
