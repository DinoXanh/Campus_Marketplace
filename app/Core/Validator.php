<?php

namespace App\Core;

/**
 * Validator tối giản: rules dạng chuỗi "required|email|min:6|max:200".
 * Hỗ trợ: required, nullable, email, numeric, integer, min:n, max:n, between:a,b,
 * in:a,b,c, regex:/.../, same:field, confirmed, date, url, phone, boolean.
 */
final class Validator
{
    /** @var array<string, string> */
    private array $errors = [];

    /** @var array<string, mixed> */
    private array $valid = [];

    /** @param array<string, mixed> $data @param array<string, string> $rules @param array<string, string> $labels */
    private function __construct(private array $data, private array $rules, private array $labels = [])
    {
    }

    /** @param array<string, mixed> $data @param array<string, string> $rules @param array<string, string> $labels */
    public static function make(array $data, array $rules, array $labels = []): self
    {
        $validator = new self($data, $rules, $labels);
        $validator->run();

        return $validator;
    }

    /** @param array<string, mixed> $data @param array<string, string> $rules @param array<string, string> $labels */
    public static function validate(array $data, array $rules, array $labels = []): array
    {
        $validator = self::make($data, $rules, $labels);

        if ($validator->fails()) {
            throw new ValidationException($validator->errors(), $data);
        }

        return $validator->validated();
    }

    private function run(): void
    {
        foreach ($this->rules as $field => $ruleString) {
            $rules = array_filter(explode('|', $ruleString));
            $value = $this->data[$field] ?? null;
            $isEmpty = $value === null || (is_string($value) && trim($value) === '') || (is_array($value) && $value === []);

            if ($isEmpty) {
                if (in_array('required', $rules, true)) {
                    $this->addError($field, 'không được để trống');

                    continue;
                }

                if (in_array('nullable', $rules, true) || !in_array('required', $rules, true)) {
                    // Trường không bắt buộc và đang trống => bỏ qua các rule định dạng
                    continue;
                }
            }

            foreach ($rules as $rule) {
                if ($rule === 'required' || $rule === 'nullable') {
                    continue;
                }

                $this->applyRule($field, $rule, $value);
            }

            if ($this->isNumericRuleValue($field, $value)) {
                $this->valid[$field] = $value;
            } else {
                $this->valid[$field] = is_string($value) ? trim($value) : $value;
            }
        }
    }

    private function applyRule(string $field, string $rule, mixed $value): void
    {
        [$name, $parameter] = array_pad(explode(':', $rule, 2), 2, null);

        switch ($name) {
            case 'email':
                if (!is_string($value) || !filter_var($value, FILTER_VALIDATE_EMAIL)) {
                    $this->addError($field, 'không phải email hợp lệ');
                }

                break;

            case 'numeric':
                if (!is_numeric($value)) {
                    $this->addError($field, 'phải là số');
                }

                break;

            case 'integer':
                if ((string) (int) $value !== (string) $value) {
                    $this->addError($field, 'phải là số nguyên');
                }

                break;

            case 'boolean':
                if (!in_array((string) $value, ['0', '1', 'true', 'false', 'on', 'off'], true)) {
                    $this->addError($field, 'phải là đúng/sai');
                }

                break;

            case 'min':
                if (!$this->hasMinLength($field, $value, (float) $parameter)) {
                    $this->addError($field, 'phải có ít nhất ' . $parameter . ' ký tự/số');
                }

                break;

            case 'max':
                if (!$this->hasMaxLength($field, $value, (float) $parameter)) {
                    $this->addError($field, 'không được vượt quá ' . $parameter . ' ký tự/số');
                }

                break;

            case 'between':
                [$low, $high] = array_pad(explode(',', (string) $parameter), 2, null);

                if (!$this->hasMinLength($field, $value, (float) $low) || !$this->hasMaxLength($field, $value, (float) $high)) {
                    $this->addError($field, 'phải trong khoảng từ ' . $low . ' đến ' . $high);
                }

                break;

            case 'in':
                $allowed = explode(',', (string) $parameter);

                if (!in_array((string) $value, $allowed, true)) {
                    $this->addError($field, 'không nằm trong giá trị cho phép (' . implode(', ', $allowed) . ')');
                }

                break;

            case 'regex':
                if (!is_string($value) || preg_match((string) $parameter, $value) !== 1) {
                    $this->addError($field, 'định dạng không hợp lệ');
                }

                break;

            case 'same':
                if ((string) $value !== (string) ($this->data[(string) $parameter] ?? '')) {
                    $this->addError($field, 'không khớp với trường ' . $this->label((string) $parameter));
                }

                break;

            case 'confirmed':
                if ((string) $value !== (string) ($this->data[$field . '_confirmation'] ?? '')) {
                    $this->addError($field, 'xác nhận không khớp');
                }

                break;

            case 'date':
                if (strtotime((string) $value) === false) {
                    $this->addError($field, 'không phải ngày hợp lệ');
                }

                break;

            case 'url':
                if (!filter_var((string) $value, FILTER_VALIDATE_URL)) {
                    $this->addError($field, 'không phải URL hợp lệ');
                }

                break;

            case 'phone':
                if (preg_match('/^\+?[0-9]{9,15}$/', (string) $value) !== 1) {
                    $this->addError($field, 'không phải số điện thoại hợp lệ');
                }

                break;

            case 'password':
                // Quy tắc đề tài: tối thiểu 8 ký tự, có cả chữ và số
                if (!is_string($value) || preg_match('/^(?=.*[^\W\d_])(?=.*\d).{8,}$/u', $value) !== 1) {
                    $this->addError($field, 'phải có ít nhất 8 ký tự và gồm cả chữ lẫn số');
                }

                break;

            default:
                Logger::warning('Rule chưa được hỗ trợ: ' . $name);
        }
    }

    /**
     * So sánh theo số nếu field khai báo numeric/integer, ngược lại theo độ dài chuỗi.
     * Nhờ vậy các mã dạng số nhưng bản chất là chuỗi (số điện thoại, mã bưu chính) không bị
     * rule max: hiểu sai thành so sánh giá trị.
     */
    private function hasMinLength(string $field, mixed $value, float $min): bool
    {
        if ($this->isNumericRuleValue($field, $value)) {
            return (float) $value >= $min;
        }

        if (is_array($value)) {
            return count($value) >= $min;
        }

        return mb_strlen((string) $value) >= $min;
    }

    private function hasMaxLength(string $field, mixed $value, float $max): bool
    {
        if ($this->isNumericRuleValue($field, $value)) {
            return (float) $value <= $max;
        }

        if (is_array($value)) {
            return count($value) <= $max;
        }

        return mb_strlen((string) $value) <= $max;
    }

    private function isNumericRuleValue(string $field, mixed $value): bool
    {
        $rules = $this->rules[$field] ?? '';

        return (str_contains($rules, 'numeric') || str_contains($rules, 'integer')) && is_numeric($value);
    }

    private function label(string $field): string
    {
        return $this->labels[$field] ?? ucwords(str_replace('_', ' ', $field));
    }

    private function addError(string $field, string $problem): void
    {
        if (isset($this->errors[$field])) {
            return;
        }

        $this->errors[$field] = 'Trường ' . $this->label($field) . ' ' . $problem . '.';
    }

    public function passes(): bool
    {
        return $this->errors === [];
    }

    public function fails(): bool
    {
        return !$this->passes();
    }

    /** @return array<string, string> */
    public function errors(): array
    {
        return $this->errors;
    }

    public function firstError(): string
    {
        return $this->errors === [] ? '' : (string) reset($this->errors);
    }

    /** @return array<string, mixed> */
    public function validated(): array
    {
        return $this->valid;
    }

    /** Dữ liệu đã trim, dùng cho Controller khi không muốn ném exception. */
    public function data(): array
    {
        return $this->data;
    }
}
