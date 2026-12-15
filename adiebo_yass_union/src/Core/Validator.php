<?php
declare(strict_types=1);

namespace Ayu\Core;

/**
 * Small fluent validator. Each check records a readable message; call
 * validate() to throw a ValidationException when anything failed.
 */
final class Validator
{
    private array $errors = [];
    private array $clean = [];

    public function __construct(private readonly Request $request)
    {
    }

    public function required(string $key, string $label, int $max = 255): self
    {
        $value = $this->request->input($key);
        if ($value === '') {
            $this->errors[$key] = "$label is required.";
        } elseif (mb_strlen($value) > $max) {
            $this->errors[$key] = "$label must be at most $max characters.";
        }
        $this->clean[$key] = $value;
        return $this;
    }

    public function optional(string $key, string $label, int $max = 255): self
    {
        $value = $this->request->input($key);
        if (mb_strlen($value) > $max) {
            $this->errors[$key] = "$label must be at most $max characters.";
        }
        $this->clean[$key] = $value === '' ? null : $value;
        return $this;
    }

    public function text(string $key, string $label, bool $required = false, int $max = 20000): self
    {
        return $required ? $this->required($key, $label, $max) : $this->optional($key, $label, $max);
    }

    public function date(string $key, string $label, bool $required = true): self
    {
        $value = $this->request->input($key);
        if ($value === '') {
            if ($required) {
                $this->errors[$key] = "$label is required.";
            }
            $this->clean[$key] = null;
            return $this;
        }
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if (!$d || $d->format('Y-m-d') !== $value) {
            $this->errors[$key] = "$label must be a valid date.";
        }
        $this->clean[$key] = $value;
        return $this;
    }

    public function datetime(string $key, string $label): self
    {
        $value = str_replace('T', ' ', $this->request->input($key));
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d H:i', substr($value, 0, 16));
        if (!$d) {
            $this->errors[$key] = "$label must be a valid date and time.";
            $this->clean[$key] = null;
        } else {
            $this->clean[$key] = $d->format('Y-m-d H:i:00');
        }
        return $this;
    }

    public function month(string $key, string $label, bool $required = true): self
    {
        $value = $this->request->input($key);
        if ($value === '' && !$required) {
            $this->clean[$key] = null;
            return $this;
        }
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $value)) {
            $this->errors[$key] = "$label must be a month (YYYY-MM).";
        }
        $this->clean[$key] = $value;
        return $this;
    }

    /** Positive money amount, stored as pesewas in the clean data. */
    public function money(string $key, string $label, bool $allowZero = false): self
    {
        $p = Money::parse($this->request->input($key));
        if ($p === null || (!$allowZero && $p <= 0)) {
            $this->errors[$key] = "$label must be a valid amount" . ($allowZero ? '.' : ' greater than zero.');
        }
        $this->clean[$key] = $p ?? 0;
        return $this;
    }

    public function in(string $key, string $label, array $allowed): self
    {
        $value = $this->request->input($key);
        if (!in_array($value, $allowed, true)) {
            $this->errors[$key] = "Choose a valid $label.";
        }
        $this->clean[$key] = $value;
        return $this;
    }

    public function id(string $key, string $label, bool $required = true): self
    {
        $id = $this->request->int($key);
        if ($required && $id <= 0) {
            $this->errors[$key] = "Choose a $label.";
        }
        $this->clean[$key] = $id > 0 ? $id : null;
        return $this;
    }

    public function phone(string $key, string $label): self
    {
        $value = $this->request->input($key);
        if ($value !== '' && !preg_match('/^\+?[0-9 ()-]{7,20}$/', $value)) {
            $this->errors[$key] = "$label must be a valid phone number.";
        }
        $this->clean[$key] = $value === '' ? null : $value;
        return $this;
    }

    public function email(string $key, string $label): self
    {
        $value = $this->request->input($key);
        if ($value !== '' && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
            $this->errors[$key] = "$label must be a valid email address.";
        }
        $this->clean[$key] = $value === '' ? null : $value;
        return $this;
    }

    public function pattern(string $key, string $label, string $regex, string $hint, bool $required = true): self
    {
        $value = $this->request->input($key);
        if ($value === '' && !$required) {
            $this->clean[$key] = null;
            return $this;
        }
        if (!preg_match($regex, $value)) {
            $this->errors[$key] = "$label $hint";
        }
        $this->clean[$key] = $value;
        return $this;
    }

    public function bool(string $key): self
    {
        $this->clean[$key] = $this->request->bool($key) ? 1 : 0;
        return $this;
    }

    public function check(bool $condition, string $key, string $message): self
    {
        if (!$condition) {
            $this->errors[$key] = $message;
        }
        return $this;
    }

    /** @return array<string,mixed> */
    public function validate(): array
    {
        if ($this->errors) {
            throw new ValidationException($this->errors);
        }
        return $this->clean;
    }
}
