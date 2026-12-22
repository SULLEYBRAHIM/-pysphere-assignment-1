<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Server-side form validation. Collects one message per field and throws a
 * RuleException with all of them, so the form can mark every bad field at once.
 */
final class Validator
{
    private array $errors = [];
    private array $clean = [];

    public function text(string $key, string $label, int $max = 255, bool $required = true, int $min = 0): self
    {
        $value = Request::str($key);
        if ($value === '' && $required) {
            $this->errors[$key] = "$label is required.";
        } elseif (mb_strlen($value) > $max) {
            $this->errors[$key] = "$label can have at most $max characters.";
        } elseif ($value !== '' && mb_strlen($value) < $min) {
            $this->errors[$key] = "$label needs at least $min characters.";
        }
        $this->clean[$key] = $value;
        return $this;
    }

    public function email(string $key, string $label = 'Email address', bool $required = false): self
    {
        $value = mb_strtolower(Request::str($key));
        if ($value === '') {
            if ($required) {
                $this->errors[$key] = "$label is required.";
            }
        } elseif (mb_strlen($value) > 150 || !filter_var($value, FILTER_VALIDATE_EMAIL)) {
            $this->errors[$key] = "Enter a valid email address, like ama@example.com.";
        }
        $this->clean[$key] = $value === '' ? null : $value;
        return $this;
    }

    /** Accepts 024 123 4567, +233241234567 or another country's +number; stores +233241234567. */
    public function phone(string $key, string $label, bool $required = true): self
    {
        $value = Request::str($key);
        $normal = self::normalPhone($value);
        if ($value === '') {
            if ($required) {
                $this->errors[$key] = "$label is required.";
            }
            $normal = null;
        } elseif ($normal === null) {
            $this->errors[$key] = "Enter a valid number, like 024 123 4567.";
        }
        $this->clean[$key] = $normal;
        return $this;
    }

    public static function normalPhone(string $value): ?string
    {
        $digits = preg_replace('/[\s().\-]/', '', $value);
        if (preg_match('/^0(\d{9})$/', $digits, $m)) {
            return '+233' . $m[1];
        }
        if (preg_match('/^233\d{9}$/', $digits)) {
            return '+' . $digits;
        }
        return preg_match('/^\+\d{9,15}$/', $digits) ? $digits : null;
    }

    public function date(string $key, string $label, ?string $min = null, ?string $max = null, bool $required = true): self
    {
        $value = Request::str($key);
        if ($value === '') {
            if ($required) {
                $this->errors[$key] = "$label is required.";
            }
            $this->clean[$key] = null;
            return $this;
        }
        if (!Dates::valid($value)) {
            $this->errors[$key] = "$label is not a valid date.";
        } elseif ($min !== null && $value < $min) {
            $this->errors[$key] = "$label cannot be before " . fdate($min) . '.';
        } elseif ($max !== null && $value > $max) {
            $this->errors[$key] = "$label cannot be after " . fdate($max) . '.';
        }
        $this->clean[$key] = $value;
        return $this;
    }

    /** Stores the amount as pesewas. */
    public function money(string $key, string $label, int $minMinor = 1, bool $required = true, int $maxMinor = 100000000): self
    {
        $value = Request::str($key);
        if ($value === '' && !$required) {
            $this->clean[$key] = 0;
            return $this;
        }
        $minor = Money::parse($value);
        if ($minor === null) {
            $this->errors[$key] = "Enter $label as an amount, like 50 or 12.50.";
        } elseif ($minor < $minMinor) {
            $this->errors[$key] = "$label must be at least " . Money::format($minMinor) . '.';
        } elseif ($minor > $maxMinor) {
            $this->errors[$key] = "$label cannot be more than " . Money::format($maxMinor) . '.';
        }
        $this->clean[$key] = $minor;
        return $this;
    }

    public function number(string $key, string $label, int $min, int $max): self
    {
        $value = Request::str($key);
        if (!preg_match('/^\d{1,9}$/', $value) || (int) $value < $min || (int) $value > $max) {
            $this->errors[$key] = "$label must be a whole number from $min to $max.";
        }
        $this->clean[$key] = (int) $value;
        return $this;
    }

    public function choice(string $key, string $label, array $allowed, bool $required = true): self
    {
        $value = Request::str($key);
        if ($value === '' && !$required) {
            $this->clean[$key] = null;
            return $this;
        }
        if (!in_array($value, array_map('strval', $allowed), true)) {
            $this->errors[$key] = "Choose $label from the list.";
        }
        $this->clean[$key] = $value;
        return $this;
    }

    public function password(string $key, string $confirmKey): self
    {
        // Read raw: passwords are never trimmed.
        $value = is_string($_POST[$key] ?? null) ? $_POST[$key] : '';
        $problem = self::passwordProblem($value);
        if ($problem !== null) {
            $this->errors[$key] = $problem;
        } elseif ($value !== ($_POST[$confirmKey] ?? null)) {
            $this->errors[$confirmKey] = 'The two passwords do not match.';
        }
        $this->clean[$key] = $value;
        return $this;
    }

    public static function passwordProblem(string $value): ?string
    {
        if (mb_strlen($value) < 10) {
            return 'Use at least 10 characters.';
        }
        if (strlen($value) > 72) {
            return 'Use at most 72 characters.'; // bcrypt ignores anything longer
        }
        if (!preg_match('/\p{L}/u', $value) || !preg_match('/\d/', $value)) {
            return 'Use letters and at least one number.';
        }
        return null;
    }

    public function fail(string $key, string $message): self
    {
        $this->errors[$key] ??= $message;
        return $this;
    }

    public function has(string $key): bool
    {
        return isset($this->errors[$key]);
    }

    /** @return array cleaned values. @throws RuleException when anything failed */
    public function done(): array
    {
        if ($this->errors) {
            throw new RuleException(count($this->errors) === 1 ? reset($this->errors) : 'Please correct the marked fields.', $this->errors);
        }
        return $this->clean;
    }
}
