<?php
/** BLL controller - CSV import/export (admin). */
class CsvController
{
    public function export(Request $request): void
    {
        Auth::requireRole('admin');
        $entity = (string) $request->query('entity', '');
        $rows = (new CsvService())->export($entity);
        Response::csv("pandaexpress_{$entity}_" . date('Ymd') . '.csv', $rows);
    }

    public function import(Request $request): void
    {
        Auth::requireRole('admin');
        Response::json((new CsvService())->import((string) $request->input('entity'), $request->file('file')));
    }
}
