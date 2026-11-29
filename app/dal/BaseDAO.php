<?php
/**
 * DAL - Parent class of all DAOs. Gives each DAO the PDO connection
 * and two small helpers so the queries stay short and readable.
 */
abstract class BaseDAO
{
    protected PDO $db;

    public function __construct()
    {
        $this->db = Database::getConnection();
    }

    /** Runs a SELECT and returns all rows. */
    protected function fetchAll(string $sql, array $params = []): array
    {
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /** Runs a SELECT and returns the first row, or null. */
    protected function fetchOne(string $sql, array $params = []): ?array
    {
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /** Runs INSERT/UPDATE/DELETE and returns the number of affected rows. */
    protected function execute(string $sql, array $params = []): int
    {
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->rowCount();
    }
}
