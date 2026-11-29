<?php
/**
 * BLL - Thrown by services when a business rule fails.
 * The Router turns it into a JSON error with the given HTTP status code.
 */
class ApiException extends Exception
{
    public function __construct(string $message, private int $httpStatus = 400)
    {
        parent::__construct($message);
    }

    public function getHttpStatus(): int
    {
        return $this->httpStatus;
    }
}
