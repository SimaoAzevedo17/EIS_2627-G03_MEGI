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
