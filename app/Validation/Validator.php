<?php
declare(strict_types=1);

namespace App\Validation;

/**
 * Small declarative server-side validator. Each rule both validates and
 * normalises (trims strings, casts integers); validate() returns the clean
 * values or throws ValidationException with one message per failing field.
 *
 * Rules: required, nullable, string:max, int:min:max, email, in:a,b,c,
 *        time (HH:MM -> minutes), ids (list of positive ints), bool, regex:/.../
 */
final class Validator
{
    /**
     * @param array<string,mixed> $input
     * @param array<string,string|list<string>> $rules
     * @param array<string,string> $labels
     * @return array<string,mixed>
     */
    public static function validate(array $input, array $rules, array $labels = []): array
    {
        $clean = [];
        $errors = [];
        foreach ($rules as $field => $spec) {
            $list = is_array($spec) ? $spec : explode('|', $spec);
            $label = $labels[$field] ?? ucfirst(str_replace('_', ' ', $field));
            $value = $input[$field] ?? null;
            $nullable = in_array('nullable', $list, true);
            $required = in_array('required', $list, true);

            if (is_string($value)) {
                $value = trim($value);
                // reject control characters except tab/newline
                if (preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value)) {
                    $errors[$field] = "$label contains invalid characters.";
                    continue;
                }
            }
            $isEmpty = $value === null || $value === '' || $value === [];
            if ($isEmpty) {
                if ($required) {
                    $errors[$field] = "$label is required.";
                } else {
                    $clean[$field] = in_array('ids', $list, true) ? [] : (in_array('bool', $list, true) ? false : null);
                }
                continue;
            }
            foreach ($list as $rule) {
                [$name, $arg] = array_pad(explode(':', $rule, 2), 2, null);
                $error = null;
                switch ($name) {
                    case 'required':
                    case 'nullable':
                        break;
                    case 'string':
                        if (!is_string($value)) {
                            $error = "$label must be text.";
                        } elseif ($arg !== null && mb_strlen($value) > (int) $arg) {
                            $error = "$label must be at most $arg characters.";
                        }
                        break;
                    case 'int':
                        $parts = $arg !== null ? explode(':', $arg) : [];
                        if (!is_int($value) && !(is_string($value) && preg_match('/^-?\d{1,9}$/', $value))) {
                            $error = "$label must be a whole number.";
                            break;
                        }
                        $value = (int) $value;
                        if (isset($parts[0]) && $parts[0] !== '' && $value < (int) $parts[0]) {
                            $error = "$label must be at least {$parts[0]}.";
                        } elseif (isset($parts[1]) && $parts[1] !== '' && $value > (int) $parts[1]) {
                            $error = "$label must be at most {$parts[1]}.";
                        }
                        break;
                    case 'email':
                        if (!is_string($value) || !filter_var($value, FILTER_VALIDATE_EMAIL) || strlen($value) > 190) {
                            $error = "$label must be a valid e-mail address.";
                        } else {
                            $value = strtolower($value);
                        }
                        break;
                    case 'in':
                        if (!is_string($value) || !in_array($value, explode(',', (string) $arg), true)) {
                            $error = "$label has an invalid value.";
                        }
                        break;
                    case 'time':
                        if (!is_string($value) || ($m = time_to_minutes($value)) === null) {
                            $error = "$label must be a time like 08:30.";
                        } else {
                            $value = $m;
                        }
                        break;
                    case 'ids':
                        $value = is_array($value) ? $value : [$value];
                        $ids = [];
                        foreach ($value as $x) {
                            if (!is_string($x) && !is_int($x) || !preg_match('/^[1-9]\d{0,9}$/', (string) $x)) {
                                $error = "$label contains an invalid selection.";
                                break;
                            }
                            $ids[] = (int) $x;
                        }
                        $value = array_values(array_unique($ids));
                        if ($required && !$value) {
                            $error = "$label is required.";
                        }
                        break;
                    case 'bool':
                        $value = in_array($value, ['1', 'on', 'true', 'yes', 1, true], true);
                        break;
                    case 'regex':
                        if (!is_string($value) || !preg_match((string) $arg, $value)) {
                            $error = "$label has an invalid format.";
                        }
                        break;
                    default:
                        throw new \InvalidArgumentException("Unknown validation rule $name");
                }
                if ($error !== null) {
                    $errors[$field] = $error;
                    break;
                }
            }
            if (!isset($errors[$field])) {
                $clean[$field] = $value;
            }
        }
        if ($errors) {
            throw new ValidationException($errors);
        }
        return $clean;
    }
}
