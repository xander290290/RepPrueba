<?php
declare(strict_types=1);

namespace App\Core;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Validación de los datos de entrada. Acumula todos los errores y, al final,
 * lanza un único 422 con la lista de campos incorrectos.
 */
final class Validator
{
    /** @var array<string, string> */
    private array $errors = [];

    /** @var array<string, mixed> */
    private array $clean = [];

    /**
     * @param array<string, mixed> $data
     * @param bool $partial true en las actualizaciones: solo se validan los campos presentes.
     */
    public function __construct(private array $data, private bool $partial = false)
    {
    }

    private function skip(string $field, bool $required): bool
    {
        if (array_key_exists($field, $this->data)) {
            return false;
        }
        if ($required && !$this->partial) {
            $this->errors[$field] = 'Campo obligatorio.';
        }

        return true;
    }

    public function string(string $field, int $min = 1, int $max = 255, bool $required = true, bool $nullable = false): self
    {
        if ($this->skip($field, $required)) {
            return $this;
        }

        $value = $this->data[$field];
        if ($value === null && $nullable) {
            $this->clean[$field] = null;

            return $this;
        }
        if (!is_string($value)) {
            $this->errors[$field] = 'Debe ser un texto.';

            return $this;
        }

        $value = trim($value);
        if ($value === '' && $nullable) {
            $this->clean[$field] = null;

            return $this;
        }

        $length = mb_strlen($value);
        if ($length < $min || $length > $max) {
            $this->errors[$field] = "Debe tener entre {$min} y {$max} caracteres.";

            return $this;
        }

        $this->clean[$field] = $value;

        return $this;
    }

    public function email(string $field, bool $required = true): self
    {
        $this->string($field, 3, 254, $required);
        if (isset($this->clean[$field])) {
            $email = strtolower($this->clean[$field]);
            if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                $this->errors[$field] = 'Debe ser un correo electrónico válido.';
                unset($this->clean[$field]);
            } else {
                $this->clean[$field] = $email;
            }
        }

        return $this;
    }

    /** @param list<string> $allowed */
    public function in(string $field, array $allowed, bool $required = true): self
    {
        if ($this->skip($field, $required)) {
            return $this;
        }

        $value = $this->data[$field];
        if (!is_string($value) || !in_array($value, $allowed, true)) {
            $this->errors[$field] = 'Valor no permitido. Opciones: ' . implode(', ', $allowed) . '.';

            return $this;
        }

        $this->clean[$field] = $value;

        return $this;
    }

    public function bool(string $field, bool $required = true): self
    {
        if ($this->skip($field, $required)) {
            return $this;
        }

        if (!is_bool($this->data[$field])) {
            $this->errors[$field] = 'Debe ser true o false.';

            return $this;
        }

        $this->clean[$field] = $this->data[$field];

        return $this;
    }

    public function int(string $field, int $min = 0, int $max = PHP_INT_MAX, bool $required = true): self
    {
        if ($this->skip($field, $required)) {
            return $this;
        }

        $value = $this->data[$field];
        if (!is_int($value) || $value < $min || $value > $max) {
            $this->errors[$field] = "Debe ser un entero entre {$min} y {$max}.";

            return $this;
        }

        $this->clean[$field] = $value;

        return $this;
    }

    /** Lista de identificadores enteros positivos, sin duplicados. */
    public function idList(string $field, bool $required = false): self
    {
        if ($this->skip($field, $required)) {
            return $this;
        }

        $value = $this->data[$field];
        if (!is_array($value) || !array_is_list($value) || count($value) > 200) {
            $this->errors[$field] = 'Debe ser una lista de identificadores.';

            return $this;
        }
        foreach ($value as $id) {
            if (!is_int($id) || $id < 1) {
                $this->errors[$field] = 'Debe ser una lista de identificadores enteros positivos.';

                return $this;
            }
        }

        $this->clean[$field] = array_values(array_unique($value));

        return $this;
    }

    /** Fecha ISO 8601; se normaliza a 'Y-m-d H:i:s' en UTC. */
    public function dateTime(string $field, bool $required = false): self
    {
        if ($this->skip($field, $required)) {
            return $this;
        }

        $value = $this->data[$field];
        if ($value === null) {
            $this->clean[$field] = null;

            return $this;
        }
        if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2})?(\.\d+)?(Z|[+-]\d{2}:\d{2})$/', $value)) {
            $this->errors[$field] = 'Debe ser una fecha ISO 8601 con zona horaria, por ejemplo 2026-09-15T10:00:00Z.';

            return $this;
        }

        try {
            $date = new DateTimeImmutable($value);
        } catch (\Exception) {
            $this->errors[$field] = 'Fecha no válida.';

            return $this;
        }

        $this->clean[$field] = $date->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');

        return $this;
    }

    /** Añade un error de una regla específica que el validador no cubre. */
    public function addError(string $field, string $message): self
    {
        $this->errors[$field] = $message;

        return $this;
    }

    /**
     * @return array<string, mixed> Solo los campos validados.
     * @throws HttpException 422 si hay errores.
     */
    public function validated(): array
    {
        if ($this->errors !== []) {
            throw HttpException::validation($this->errors);
        }

        return $this->clean;
    }
}
