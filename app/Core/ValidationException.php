<?php

namespace App\Core;

/**
 * Lỗi validate form: giữ lại dữ liệu nhập và danh sách lỗi theo trường.
 */
class ValidationException extends \RuntimeException
{
    /** @var array<string, string> */
    private array $errors;

    /** @var array<string, mixed> */
    private array $input;

    /**
     * @param array<string, string> $errors
     * @param array<string, mixed> $input
     */
    public function __construct(array $errors, array $input = [])
    {
        $this->errors = $errors;
        $this->input = $input;

        parent::__construct('Dữ liệu nhập vào chưa hợp lệ.', 422);
    }

    /** @return array<string, string> */
    public function errors(): array
    {
        return $this->errors;
    }

    /** @return array<string, mixed> */
    public function input(): array
    {
        return $this->input;
    }

    public function firstMessage(): string
    {
        return $this->errors === [] ? 'Dữ liệu nhập vào chưa hợp lệ.' : (string) reset($this->errors);
    }
}
