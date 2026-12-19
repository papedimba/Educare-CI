<?php
declare(strict_types=1);

namespace App\Validators;

/** Validation stricte. Règles : required, email, max:n, min:n, int, date, in:a,b, regex:/.../ , uuid */
final class Validator
{
    /**
     * @param array<string,mixed> $data
     * @param array<string,string> $rules champ => "required|max:190"
     * @param array<string,string> $labels
     * @return array<string,string> erreurs par champ
     */
    public static function validate(array $data, array $rules, array $labels = []): array
    {
        $errors = [];
        foreach ($rules as $field => $ruleStr) {
            $label = $labels[$field] ?? $field;
            $value = $data[$field] ?? null;
            $value = is_string($value) ? trim($value) : $value;
            $rulesArr = explode('|', $ruleStr);
            $required = in_array('required', $rulesArr, true);
            $empty = $value === null || $value === '';
            if ($empty) {
                if ($required) {
                    $errors[$field] = "Le champ « $label » est obligatoire.";
                }
                continue;
            }
            foreach ($rulesArr as $rule) {
                [$name, $arg] = array_pad(explode(':', $rule, 2), 2, '');
                $msg = match ($name) {
                    'email' => filter_var($value, FILTER_VALIDATE_EMAIL) ? null : "« $label » n'est pas une adresse e-mail valide.",
                    'max' => (is_string($value) && mb_strlen($value) > (int) $arg) ? "« $label » ne doit pas dépasser $arg caractères." : null,
                    'min' => (is_string($value) && mb_strlen($value) < (int) $arg) ? "« $label » doit contenir au moins $arg caractères." : null,
                    'int' => (filter_var($value, FILTER_VALIDATE_INT) !== false && (int) $value >= 0) ? null : "« $label » doit être un nombre entier positif.",
                    'date' => self::isDate((string) $value) ? null : "« $label » doit être une date valide (AAAA-MM-JJ).",
                    'in' => in_array((string) $value, explode(',', $arg), true) ? null : "« $label » a une valeur non autorisée.",
                    'uuid' => preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', (string) $value) ? null : "« $label » est invalide.",
                    'regex' => preg_match($arg, (string) $value) === 1 ? null : "« $label » a un format invalide.",
                    default => null,
                };
                if ($msg !== null) {
                    $errors[$field] = $msg;
                    break;
                }
            }
        }
        return $errors;
    }

    private static function isDate(string $v): bool
    {
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $v);
        return $d !== false && $d->format('Y-m-d') === $v;
    }
}
