<?php
/**
 * BLL - Server-side validation of the payload (never trust the browser).
 * Each method returns the clean value or throws ApiException (HTTP 422).
 */
class Validator
{
    public static function text(mixed $value, string $label, int $maxLength = 120): string
    {
        $value = trim((string) $value);
        if ($value === '') {
            throw new ApiException("O campo \"$label\" é obrigatório.", 422);
        }
        if (mb_strlen($value) > $maxLength) {
            throw new ApiException("O campo \"$label\" tem mais de $maxLength caracteres.", 422);
        }
        return $value;
    }

    public static function number(mixed $value, string $label, float $min, float $max = PHP_FLOAT_MAX): float
    {
        if (!is_numeric($value) || $value < $min || $value > $max) {
            throw new ApiException("O campo \"$label\" deve ser um número entre $min e $max.", 422);
        }
        return (float) $value;
    }

    public static function integer(mixed $value, string $label, int $min = 1): int
    {
        if (filter_var($value, FILTER_VALIDATE_INT) === false || (int) $value < $min) {
            throw new ApiException("O campo \"$label\" deve ser um número inteiro maior ou igual a $min.", 422);
        }
        return (int) $value;
    }

    public static function latitude(mixed $value, string $label): float
    {
        return self::number($value, $label, -90, 90);
    }

    public static function longitude(mixed $value, string $label): float
    {
        return self::number($value, $label, -180, 180);
    }

    public static function email(mixed $value): string
    {
        $value = self::text($value, 'Email');
        if (!filter_var($value, FILTER_VALIDATE_EMAIL)) {
            throw new ApiException('Introduza um email válido.', 422);
        }
        return $value;
    }

    /** Portuguese phone number / NIF: exactly 9 digits. */
    public static function nineDigits(mixed $value, string $label): string
    {
        $value = trim((string) $value);
        if (!preg_match('/^\d{9}$/', $value)) {
            throw new ApiException("O campo \"$label\" deve ter 9 dígitos.", 422);
        }
        return $value;
    }

    /**
     * Cartão de Cidadão number, e.g. "12345678 9 ZZ1" (the 8-digit civil ID number alone is also accepted).
     * Saved in upper case with single spaces.
     */
    public static function citizenCard(mixed $value): string
    {
        $value = strtoupper(preg_replace('/\s+/', '', (string) $value));
        // 8 digits, optionally followed by the check digit and the version (e.g. ZZ1)
        if (!preg_match('/^(\d{8})(?:(\d)([A-Z0-9]{2}\d)?)?$/', $value, $m)) {
            throw new ApiException('O número do Cartão de Cidadão deve ter o formato 12345678 9 ZZ1.', 422);
        }
        return implode(' ', array_filter(array_slice($m, 1), fn ($part) => $part !== ''));
    }

    /** Portuguese driving licence number, e.g. "P-1234567 8" (letters, digits, "-" and spaces). */
    public static function drivingLicense(mixed $value): string
    {
        $value = strtoupper(trim(preg_replace('/\s+/', ' ', (string) $value)));
        if (!preg_match('/^[A-Z]{1,3}-?\s?\d{5,9}(\s?\d)?$/', $value)) {
            throw new ApiException('O número da carta de condução deve ter o formato P-1234567 8.', 422);
        }
        return $value;
    }

    /** Expiry date of a document: a valid date that has not passed yet. */
    public static function futureDate(mixed $value, string $label): string
    {
        $date = self::date($value, $label);
        if ($date < date('Y-m-d')) {
            throw new ApiException("O campo \"$label\" não pode ser uma data já passada.", 422);
        }
        return $date;
    }

    public static function date(mixed $value, string $label): string
    {
        $date = DateTime::createFromFormat('Y-m-d', (string) $value);
        if (!$date || $date->format('Y-m-d') !== $value) {
            throw new ApiException("O campo \"$label\" deve ser uma data válida.", 422);
        }
        return $value;
    }

    public static function oneOf(mixed $value, array $allowed, string $label): string
    {
        if (!in_array($value, $allowed, true)) {
            throw new ApiException("Valor inválido para \"$label\".", 422);
        }
        return $value;
    }
}
