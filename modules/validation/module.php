<?php

declare(strict_types=1);

/**
 * DENOVA Validation Module
 * Server-side rule validation returning ['valid' => bool, 'errors' => array, 'data' => array].
 */

if (!function_exists('Validate')) {
    /**
     * Validate associative input data against pipe-separated or array rules.
     *
     * Supported rules:
     * required, string, integer, numeric, boolean, email, url, min:<n>, max:<n>, in:a,b,c, regex:<pattern>
     *
     * @param array<string, mixed> $input
     * @param array<string, string|array<int, string>> $rules
     * @return array{valid: bool, errors: array<string, array<int, string>>, data: array<string, mixed>}
     */
    function Validate(array $input, array $rules): array
    {
        $errors = [];
        $validated = [];

        foreach ($rules as $field => $fieldRules) {
            $ruleList = is_array($fieldRules)
                ? $fieldRules
                : array_filter(array_map('trim', explode('|', $fieldRules)), static fn (string $r): bool => $r !== '');

            $hasValue = array_key_exists($field, $input);
            $value = $hasValue ? $input[$field] : null;
            if (is_string($value)) {
                $value = trim($value);
            }

            $isEmpty = !$hasValue || $value === null || $value === '' || $value === [];
            $isRequired = in_array('required', $ruleList, true);

            if ($isEmpty) {
                if ($isRequired) {
                    $errors[$field][] = "Field '{$field}' wajib diisi.";
                }
                continue;
            }

            $fieldValid = true;
            foreach ($ruleList as $rule) {
                if ($rule === 'required') {
                    continue;
                }

                [$name, $param] = array_pad(explode(':', $rule, 2), 2, null);
                $name = strtolower(trim($name));

                switch ($name) {
                    case 'string':
                        if (!is_string($value)) {
                            $errors[$field][] = "Field '{$field}' harus berupa teks.";
                            $fieldValid = false;
                        }
                        break;

                    case 'integer':
                        if (filter_var($value, FILTER_VALIDATE_INT) === false) {
                            $errors[$field][] = "Field '{$field}' harus berupa bilangan bulat.";
                            $fieldValid = false;
                        } else {
                            $value = (int) $value;
                        }
                        break;

                    case 'numeric':
                        if (!is_numeric($value)) {
                            $errors[$field][] = "Field '{$field}' harus berupa angka.";
                            $fieldValid = false;
                        }
                        break;

                    case 'boolean':
                        $parsed = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                        if ($parsed === null) {
                            $errors[$field][] = "Field '{$field}' harus berupa nilai boolean.";
                            $fieldValid = false;
                        } else {
                            $value = $parsed;
                        }
                        break;

                    case 'email':
                        if (!is_string($value) || filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
                            $errors[$field][] = "Field '{$field}' harus berupa alamat email yang valid.";
                            $fieldValid = false;
                        }
                        break;

                    case 'url':
                        if (!is_string($value) || filter_var($value, FILTER_VALIDATE_URL) === false) {
                            $errors[$field][] = "Field '{$field}' harus berupa URL yang valid.";
                            $fieldValid = false;
                        }
                        break;

                    case 'min':
                        $min = (float) ($param ?? 0);
                        if (is_int($value) || is_float($value)) {
                            if ($value < $min) {
                                $errors[$field][] = "Field '{$field}' minimal bernilai {$param}.";
                                $fieldValid = false;
                            }
                        } elseif (is_string($value)) {
                            $length = function_exists('mb_strlen') ? mb_strlen($value) : strlen($value);
                            if ($length < $min) {
                                $errors[$field][] = "Field '{$field}' minimal {$param} karakter.";
                                $fieldValid = false;
                            }
                        } elseif (is_array($value) && count($value) < $min) {
                            $errors[$field][] = "Field '{$field}' minimal memiliki {$param} item.";
                            $fieldValid = false;
                        }
                        break;

                    case 'max':
                        $max = (float) ($param ?? 0);
                        if (is_int($value) || is_float($value)) {
                            if ($value > $max) {
                                $errors[$field][] = "Field '{$field}' maksimal bernilai {$param}.";
                                $fieldValid = false;
                            }
                        } elseif (is_string($value)) {
                            $length = function_exists('mb_strlen') ? mb_strlen($value) : strlen($value);
                            if ($length > $max) {
                                $errors[$field][] = "Field '{$field}' maksimal {$param} karakter.";
                                $fieldValid = false;
                            }
                        } elseif (is_array($value) && count($value) > $max) {
                            $errors[$field][] = "Field '{$field}' maksimal memiliki {$param} item.";
                            $fieldValid = false;
                        }
                        break;

                    case 'in':
                        $allowed = array_map('trim', explode(',', (string) $param));
                        if (!in_array((string) $value, $allowed, true)) {
                            $errors[$field][] = "Field '{$field}' harus salah satu dari: " . implode(', ', $allowed) . '.';
                            $fieldValid = false;
                        }
                        break;

                    case 'regex':
                        if ($param === null || !is_string($value) || @preg_match($param, $value) !== 1) {
                            $errors[$field][] = "Format field '{$field}' tidak valid.";
                            $fieldValid = false;
                        }
                        break;

                    default:
                        throw new InvalidArgumentException("Unknown validation rule '{$name}' on field '{$field}'.");
                }
            }

            if ($fieldValid) {
                $validated[$field] = $value;
            }
        }

        return [
            'valid' => $errors === [],
            'errors' => $errors,
            'data' => $validated,
        ];
    }
}
