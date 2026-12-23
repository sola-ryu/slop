<?php

declare(strict_types=1);

namespace Slop;

/**
 * Rule-string validation: 'required|email|min:18'. Returns a
 * field => first-error-message bag; empty means valid. Null/empty values
 * pass every rule except required.
 */
class Validator
{
    /**
     * @param array<string, mixed>  $data
     * @param array<string, string> $rules field => 'required|email|min:18'
     * @return array<string, string> field => first error message
     */
    public static function validate(array $data, array $rules): array
    {
        $errors = [];

        foreach ($rules as $field => $ruleString) {
            $value = $data[$field] ?? null;

            foreach (explode('|', $ruleString) as $rule) {
                $error = self::check($field, $value, $rule);
                if ($error !== null) {
                    $errors[$field] = $error;
                    break;
                }
            }
        }

        return $errors;
    }

    private static function check(string $field, mixed $value, string $rule): ?string
    {
        [$name, $arg] = array_pad(explode(':', $rule, 2), 2, null);

        return match ($name) {
            'required' => ($value === null || $value === '')
                ? "The {$field} field is required."
                : null,
            'email' => ($value === null || $value === '' || filter_var($value, FILTER_VALIDATE_EMAIL) !== false)
                ? null
                : "The {$field} field must be a valid email address.",
            'int' => ($value === null || $value === '' || filter_var($value, FILTER_VALIDATE_INT) !== false)
                ? null
                : "The {$field} field must be an integer.",
            'numeric' => ($value === null || $value === '' || is_numeric($value))
                ? null
                : "The {$field} field must be numeric.",
            'min' => self::min($field, $value, (string) $arg),
            'max' => self::max($field, $value, (string) $arg),
            'in' => in_array((string) $value, explode(',', (string) $arg), true)
                ? null
                : "The selected {$field} is invalid.",
            default => throw new \RuntimeException("Unknown validation rule: {$rule}"),
        };
    }

    private static function min(string $field, mixed $value, string $arg): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_numeric($arg)) {
            throw new \RuntimeException("min rule needs a numeric argument, got: min:{$arg}");
        }

        if (is_numeric($value)) {
            return $value >= $arg ? null : "The {$field} field must be at least {$arg}.";
        }

        return is_string($value) && strlen($value) >= (int) $arg
            ? null
            : "The {$field} field must be at least {$arg} characters.";
    }

    private static function max(string $field, mixed $value, string $arg): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_numeric($arg)) {
            throw new \RuntimeException("max rule needs a numeric argument, got: max:{$arg}");
        }

        if (is_numeric($value)) {
            return $value <= $arg ? null : "The {$field} field must be at most {$arg}.";
        }

        return is_string($value) && strlen($value) <= (int) $arg
            ? null
            : "The {$field} field must be at most {$arg} characters.";
    }
}
